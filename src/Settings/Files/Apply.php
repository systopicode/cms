<?php

declare(strict_types=1);

namespace Systopic\Cms\Settings\Files;

use Systopic\Cms\Queries\SettingTree\Definition;
use Systopic\Cms\Queries\SettingTree\SettingTree;
use Systopic\Cms\Settings\TemplateEditor;
use Systopic\Cms\Tables\Settings\Model as Setting;
use Systopic\Cms\Tables\Settings\Operator;
use Systopic\Db\Schema\Schema;
use Systopic\Db\Scope;
use Systopic\Db\Type\Text;
use Systopic\System\Tables\Junctions\Model as NodeJunction;
use Systopic\System\Tables\Nodes\Model as Node;

/**
 * The actions of a reconcile (`Merge::$actions`) carried out on the
 * database — all of them or none, in one transaction.
 *
 * Rows are written the way the settings panel writes them: `Settings\Operator`
 * for declarations and defaults, `TemplateEditor::valueChild()` for the hidden
 * value child of a field. What differs from the panel is the name: it comes
 * from the file, not from the label.
 *
 * An action names its rows by key path (`motion/zoom_right`, `#1`, `x~2`,
 * `Merge::keys()`); every step looks them up afresh, because every save
 * throws the loaded tree away.
 *
 * There is no delete: a reconcile never removes a declaration (E7).
 */
final class Apply
{
    /** The tables a reconcile writes. */
    public const TABLES = [Setting::class, Node::class, NodeJunction::class];

    /** The kinds whose values sit on a hidden child. */
    private const FIELDS = ['text', 'number', 'decimal', 'switch'];

    /** kind => [type, datatype], as `TemplateEditor::KINDS` stores them. */
    private const STORAGE = [
        'text'    => ['input', 'varchar'],
        'number'  => ['input', 'int'],
        'decimal' => ['input', 'decimal'],
        'switch'  => ['checkbox', 'int'],
        'choice'  => ['select', 'varchar'],
        'group'   => ['group', 'varchar'],
    ];

    /**
     * @param list<array<string, mixed>> $actions Merge::$actions
     * @throws \RuntimeException when an action cannot be carried out — nothing is written then
     */
    public static function actions(Scope $scope, string $tree, array $actions): void
    {
        if ($actions === []) {
            return;
        }
        try {
            $scope->connection->transactional(static function () use ($scope, $tree, $actions): void {
                foreach ($actions as $action) {
                    match ($action['op']) {
                        'create' => self::create($scope, $tree, self::parent($scope, $tree, $action['parent']), $action['entry'], false),
                        'update' => self::update($scope, $tree, self::find($scope, $tree, $action['path']), $action['props'], $action['path']),
                        'order'  => self::order($scope, $tree, $action['parent'], $action['keys']),
                    };
                }
            });
        } catch (\Throwable $error) {
            // The saves inside the transaction have told the scope about rows
            // that were rolled back: what it built on them must go.
            $scope->forget(array_map(Schema::tableNameOf(...), self::TABLES));
            throw $error instanceof \RuntimeException ? $error : new \RuntimeException($error->getMessage(), 0, $error);
        }
    }

    // ------------------------------------------------------------ create

    /**
     * An entry with its whole subtree below `$parent` (NULL: the top level),
     * after its siblings.
     *
     * @param array<string, mixed> $entry in the file form
     * @param bool $isOption an option of a choice — neither kind nor type
     */
    private static function create(Scope $scope, string $tree, ?Definition $parent, array $entry, bool $isOption): void
    {
        $row = Operator::create($parent, self::children($scope, $tree, $parent), $tree);
        $kind = $entry['kind'] ?? null;
        if ($isOption) {
            [$row->type, $row->datatype] = ['option', 'varchar'];
        } elseif ($kind !== null) {
            [$row->type, $row->datatype] = self::STORAGE[$kind];
        } else {
            $row->type = $entry['type'] ?? null;
            $row->datatype = $entry['datatype'] ?? null;
        }
        $row->name = $entry['name'] ?? null;
        Operator::assign($row, [
            'label' => $entry['label'] ?? '',
            'description' => $entry['description'] ?? '',
            'showInTemplates' => implode(';', $entry['visibleIn'] ?? []),
            'showForTypes' => implode(';', $entry['forKinds'] ?? []),
        ]);
        $scope->save($row);

        $definition = self::fresh($scope, $tree, (int) $row->node->id);
        if (!$isOption && in_array($kind, self::FIELDS, true)) {
            TemplateEditor::valueChild($scope, $definition);
        }
        if (isset($entry['default'])) {
            $scope->save(Operator::assignDefault($definition, [self::column($row->datatype) => $entry['default']]));
        }
        if (isset($entry['value'])) {
            $scope->save(Operator::assignDefault($definition, ['varchar' => $entry['value']]));
        }
        foreach (['options' => true, 'fields' => false, 'children' => false] as $container => $options) {
            foreach ($entry[$container] ?? [] as $child) {
                self::create($scope, $tree, self::fresh($scope, $tree, $definition->nodeId), $child, $options);
            }
        }
    }

    // ------------------------------------------------------------ update

    /**
     * Properties onto an existing declaration; NULL removes one.
     *
     * A field may change between text, number, decimal and switch — the row
     * and its hidden child follow. Any other change of shape (a field
     * becoming a choice, a raw entry becoming a field …) would leave children
     * that no longer fit: it is refused, to be done in the admin.
     *
     * @param array<string, mixed> $props
     */
    private static function update(Scope $scope, string $tree, Definition $definition, array $props, string $path): void
    {
        $setting = $definition->setting;
        if (array_key_exists('kind', $props)) {
            self::rekind($scope, $definition, $props['kind'], $props, $path);
        } else {
            foreach (['type', 'datatype'] as $raw) {
                if (array_key_exists($raw, $props)) {
                    $setting->{$raw} = $props[$raw];
                }
            }
        }
        $assign = [];
        foreach (['label' => 'label', 'description' => 'description'] as $prop => $column) {
            if (array_key_exists($prop, $props)) {
                $assign[$column] = $props[$prop] ?? '';
            }
        }
        foreach (['visibleIn' => 'showInTemplates', 'forKinds' => 'showForTypes'] as $prop => $column) {
            if (array_key_exists($prop, $props)) {
                $assign[$column] = implode(';', $props[$prop] ?? []);
            }
        }
        $scope->save(Operator::assign($setting, $assign));

        $definition = self::fresh($scope, $tree, $definition->nodeId);
        foreach (['default' => self::column($setting->datatype), 'value' => 'varchar'] as $prop => $column) {
            if (!array_key_exists($prop, $props) || ($props[$prop] === null && $definition->defaultJunction === null)) {
                continue;
            }
            $scope->save(Operator::assignDefault($definition, [$column => $props[$prop]]));
        }
    }

    /** @param array<string, mixed> $props */
    private static function rekind(Scope $scope, Definition $definition, ?string $kind, array $props, string $path): void
    {
        $from = count($definition->options) === 1 && in_array($definition->type, ['input', 'checkbox'], true)
            ? TemplateEditor::kind($definition) : null;
        if ($kind === null || $from === null || !in_array($kind, self::FIELDS, true)
            || array_key_exists('type', $props) || array_key_exists('datatype', $props)) {
            throw new \RuntimeException("$path: the file changes the shape of this setting (to " . ($kind ?? 'a raw entry')
                . '). The database keeps it as it is; change it in the admin.');
        }
        [$type, $datatype] = self::STORAGE[$kind];
        $setting = $definition->setting;
        $setting->type = $type;
        $setting->datatype = $datatype;
        $value = $definition->options[0]->setting;
        $value->type = 'input';
        $value->name = $type === 'checkbox' ? 'true' : 'value';
        $value->datatype = $datatype;
        $scope->save($setting, $value);
    }

    // ------------------------------------------------------------ order

    /** @param list<string> $keys every sibling, in the order to have */
    private static function order(Scope $scope, string $tree, ?string $parentPath, array $keys): void
    {
        $siblings = self::keyed(self::children($scope, $tree, self::parent($scope, $tree, $parentPath)));
        $have = array_map('strval', array_keys($siblings));
        $want = array_map('strval', $keys);
        sort($have);
        sort($want);
        if ($have !== $want) {
            throw new \RuntimeException(($parentPath ?? 'top level') . ': the order names other entries than the database has.');
        }
        $nodes = [];
        foreach (array_values($keys) as $index => $key) {
            $node = $siblings[$key]->node;
            if ((int) $node->ordering !== ($index + 1) * 2) {
                $node->ordering = ($index + 1) * 2;
                $nodes[] = $node;
            }
        }
        $scope->save(...$nodes);
    }

    // ------------------------------------------------------------ finding rows

    private static function parent(Scope $scope, string $tree, ?string $path): ?Definition
    {
        return $path === null ? null : self::find($scope, $tree, $path);
    }

    private static function find(Scope $scope, string $tree, string $path): Definition
    {
        $level = SettingTree::load($scope, $tree);
        $found = null;
        foreach (explode('/', $path) as $key) {
            $found = self::keyed($level)[$key] ?? throw new \RuntimeException("$path: not in the database.");
            $level = $found->options;
        }
        return $found;
    }

    /** @return list<Definition> the children of `$parent` as the database has them now */
    private static function children(Scope $scope, string $tree, ?Definition $parent): array
    {
        return $parent === null ? SettingTree::load($scope, $tree) : self::fresh($scope, $tree, $parent->nodeId)->options;
    }

    private static function fresh(Scope $scope, string $tree, int $nodeId): Definition
    {
        return SettingTree::byNodeId($scope, $nodeId, $tree) ?? throw new \RuntimeException("Setting node $nodeId is gone.");
    }

    /**
     * @param list<Definition> $definitions
     * @return array<string, Definition>
     */
    private static function keyed(array $definitions): array
    {
        $keys = Merge::keys(array_map(static fn(Definition $d): ?string => $d->name, $definitions));
        return array_combine($keys, $definitions) ?: [];
    }

    /**
     * The junction column a default goes into — the one `Definition::valueIn()`
     * reads it back from: `int`, `decimal`, anything else `varchar`.
     */
    private static function column(?string $datatype): string
    {
        return in_array($datatype, ['int', 'decimal'], true) ? $datatype : 'varchar';
    }
}
