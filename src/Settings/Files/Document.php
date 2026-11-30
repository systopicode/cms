<?php

declare(strict_types=1);

namespace Systopic\Cms\Settings\Files;

use Systopic\Cms\Queries\SettingTree\Definition;
use Systopic\Cms\Queries\SettingTree\SettingTree;
use Systopic\Db\Type\Decimal;
use Systopic\System\Tables\Junctions\Model as NodeJunction;

/**
 * The declarations of one settings tree as a file — `config/settings/page.json`,
 * `config/settings/media.json` (plan: SYS/.cursor/plans/settings-files.plan.md).
 *
 * One form for both directions: what a file says and what the database holds
 * are brought into the same normalized entries, so two documents are equal
 * exactly when their JSON is. Node ids never appear; an entry is known by its
 * name below its parent.
 *
 * **Two ways to write an entry.**
 *
 * - `kind` — the shapes the settings GUI makes (`TemplateEditor::KINDS`):
 *   `text`, `number`, `decimal`, `switch` (their hidden value child is left
 *   out, it is read by position only), `choice` with `options`, `group` with
 *   `fields`. Storage details the code never reads are not part of it: the
 *   datatype of a choice or a group, the type of an option, the name and label
 *   of a hidden value child.
 * - raw — everything else the legacy data holds (`div`, `bool`, a checkbox
 *   whose value child carries another value, an input without one …):
 *   `type`, `datatype` and every child under `children`, as stored.
 *
 * Exporting picks `kind` wherever the shape fits and raw otherwise, so nothing
 * the code can tell apart is lost.
 *
 * Entry keys, in this order: `name` (always, may be null), `kind` | `type` +
 * `datatype`, `label`, `description`, `visibleIn`, `forKinds`, `default`,
 * `value` (options), `options` | `fields` | `children`. Empty ones are left out.
 */
final class Document
{
    public const FORMAT = 1;

    /** File name per tree, below `config/settings/`. */
    public const FILES = [SettingTree::PAGE => 'page.json', SettingTree::MEDIA => 'media.json'];

    /** kind => [type, datatype that must match (null: not significant)] */
    private const SHAPES = [
        'text'    => ['input', 'varchar'],
        'number'  => ['input', 'int'],
        'decimal' => ['input', 'decimal'],
        'switch'  => ['checkbox', 'int'],
        'choice'  => ['select', null],
        'group'   => ['group', null],
    ];

    private const KEYS_KIND   = ['name', 'kind', 'label', 'description', 'visibleIn', 'forKinds', 'default', 'options', 'fields'];
    private const KEYS_RAW    = ['name', 'type', 'datatype', 'label', 'description', 'visibleIn', 'forKinds', 'default', 'children'];
    private const KEYS_OPTION = ['name', 'label', 'description', 'value'];

    /**
     * @param list<array<string, mixed>> $settings normalized entries, in tree order
     */
    private function __construct(
        public readonly string $tree,
        public readonly array $settings,
    ) {}

    // ------------------------------------------------------------ reading

    /** Parse and check a file's text. Throws \InvalidArgumentException naming the entry at fault. */
    public static function fromJson(string $json, string $source = 'settings file'): self
    {
        try {
            $data = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException $error) {
            throw new \InvalidArgumentException("$source: not valid JSON ({$error->getMessage()})");
        }
        if (!is_array($data) || array_is_list($data)) {
            throw new \InvalidArgumentException("$source: expected an object");
        }
        self::onlyKeys($data, ['format', 'tree', 'settings'], $source);
        if (($data['format'] ?? null) !== self::FORMAT) {
            throw new \InvalidArgumentException("$source: format must be " . self::FORMAT);
        }
        $tree = $data['tree'] ?? null;
        if (!in_array($tree, SettingTree::NODE_TYPES, true)) {
            throw new \InvalidArgumentException("$source: tree must be one of " . implode(', ', SettingTree::NODE_TYPES));
        }
        return new self($tree, self::readList($data['settings'] ?? [], $source . ': settings'));
    }

    /**
     * A document from entries in the file form — checked and normalized like a
     * file, so a merge cannot produce what a file could not say.
     *
     * @param list<array<string, mixed>> $settings
     */
    public static function of(string $tree, array $settings, string $source = 'settings'): self
    {
        return self::fromJson(Json::encode(['format' => self::FORMAT, 'tree' => $tree, 'settings' => $settings]), $source);
    }

    public static function fromFile(string $path): self
    {
        $json = @file_get_contents($path);
        if ($json === false) {
            throw new \InvalidArgumentException("$path: cannot be read");
        }
        return self::fromJson($json, $path);
    }

    /**
     * What the database holds, as a document.
     *
     * @param list<Definition> $roots SettingTree::load($scope, $tree)
     */
    public static function fromTree(array $roots, string $tree): self
    {
        if (!in_array($tree, SettingTree::NODE_TYPES, true)) {
            throw new \InvalidArgumentException("Unknown setting tree $tree.");
        }
        return new self($tree, array_map(self::export(...), $roots));
    }

    // ------------------------------------------------------------ writing

    /** The file's text: fixed key order, two spaces, short parts on one line, LF. */
    public function toJson(): string
    {
        return Json::encode(['format' => self::FORMAT, 'tree' => $this->tree, 'settings' => $this->settings]) . "\n";
    }

    public function equals(self $other): bool
    {
        return $this->toJson() === $other->toJson();
    }

    /** Where the file of `$tree` lies in a project: <project>/config/settings/<file>. */
    public static function pathIn(string $projectDir, string $tree): string
    {
        return rtrim(str_replace('\\', '/', $projectDir), '/') . '/config/settings/' . self::FILES[$tree];
    }

    // ------------------------------------------------------------ export

    /** @return array<string, mixed> */
    private static function export(Definition $d): array
    {
        $kind = self::kindOf($d);
        $entry = ['name' => $d->name];
        if ($kind !== null) {
            $entry['kind'] = $kind;
        } else {
            $entry['type'] = $d->type;
            $entry['datatype'] = $d->setting->datatype;
        }
        $entry['label'] = $d->setting->label;
        $entry['description'] = $d->setting->description?->value;
        $entry['visibleIn'] = self::split($d->setting->showInTemplates);
        $entry['forKinds'] = self::split($d->setting->showForTypes);
        if ($kind !== 'choice' && $kind !== 'group') {
            $entry['default'] = Definition::valueIn($d->defaultJunction, $kind !== null ? self::SHAPES[$kind][1] : $d->datatype);
        }
        match ($kind) {
            'choice' => $entry['options'] = array_map(static fn(Definition $o): array => [
                'name' => $o->name,
                'label' => $o->setting->label,
                'description' => $o->setting->description?->value,
                'value' => $o->optionValue,
            ], $d->options),
            'group' => $entry['fields'] = array_map(self::export(...), $d->options),
            'text', 'number', 'decimal', 'switch' => null,
            default => $entry['children'] = array_map(self::export(...), $d->options),
        };
        return self::normalize($entry, $kind, $d->setting->datatype);
    }

    /** The GUI kind this declaration is, or NULL when only the raw form says it all. */
    private static function kindOf(Definition $d): ?string
    {
        foreach (self::SHAPES as $kind => [$type, $datatype]) {
            if ($d->type !== $type || ($datatype !== null && $d->datatype !== $datatype)) {
                continue;
            }
            return match ($kind) {
                'choice' => self::allPlainOptions($d) ? $kind : null,
                'group' => self::isEmpty($d->defaultJunction) ? $kind : null,
                default => count($d->options) === 1 && self::isHiddenValue($d->options[0]) ? $kind : null,
            };
        }
        return null;
    }

    /** The one child a field stores its values on, carrying nothing of its own. */
    private static function isHiddenValue(Definition $child): bool
    {
        return $child->options === [] && self::isEmpty($child->defaultJunction)
            && self::split($child->setting->showInTemplates) === [] && self::split($child->setting->showForTypes) === [];
    }

    /** Options of a choice: no children, no visibility, a value only as text. */
    private static function allPlainOptions(Definition $select): bool
    {
        if (!self::isEmpty($select->defaultJunction)) {
            return false;
        }
        foreach ($select->options as $option) {
            $j = $option->defaultJunction;
            if ($option->options !== [] || ($j !== null && ($j->int !== null || $j->decimal !== null))
                || self::split($option->setting->showInTemplates) !== [] || self::split($option->setting->showForTypes) !== []) {
                return false;
            }
        }
        return true;
    }

    private static function isEmpty(?NodeJunction $junction): bool
    {
        return $junction === null || ($junction->varchar === null && $junction->int === null && $junction->decimal === null);
    }

    /** @return list<string> */
    private static function split(?string $list): array
    {
        return array_values(array_filter(array_map('trim', explode(';', (string) $list)), static fn(string $s): bool => $s !== ''));
    }

    // ------------------------------------------------------------ reading entries

    /** @return list<array<string, mixed>> */
    private static function readList(mixed $list, string $where): array
    {
        if (!is_array($list) || !array_is_list($list)) {
            throw new \InvalidArgumentException("$where: expected a list");
        }
        $out = [];
        foreach ($list as $index => $entry) {
            $out[] = self::readEntry($entry, $where . '[' . $index . ']');
        }
        return $out;
    }

    /** @return array<string, mixed> */
    private static function readEntry(mixed $entry, string $where): array
    {
        if (!is_array($entry) || array_is_list($entry)) {
            throw new \InvalidArgumentException("$where: expected an object");
        }
        $name = $entry['name'] ?? null;
        if ($name !== null && (!is_string($name) || $name === '')) {
            throw new \InvalidArgumentException("$where: name must be a text or null");
        }
        $where .= $name !== null ? " ($name)" : '';
        $kind = $entry['kind'] ?? null;
        if ($kind !== null) {
            if (!isset(self::SHAPES[$kind])) {
                throw new \InvalidArgumentException("$where: kind must be one of " . implode(', ', array_keys(self::SHAPES)));
            }
            self::onlyKeys($entry, self::KEYS_KIND, $where);
            if (isset($entry['options']) && $kind !== 'choice') {
                throw new \InvalidArgumentException("$where: only a choice has options");
            }
            if (isset($entry['fields']) && $kind !== 'group') {
                throw new \InvalidArgumentException("$where: only a group has fields");
            }
            if (array_key_exists('default', $entry) && in_array($kind, ['choice', 'group'], true)) {
                throw new \InvalidArgumentException("$where: a $kind has no default");
            }
            if ($kind === 'choice') {
                $entry['options'] = self::readOptions($entry['options'] ?? [], $where . ': options');
            }
            if ($kind === 'group') {
                $entry['fields'] = self::readList($entry['fields'] ?? [], $where . ': fields');
                foreach ($entry['fields'] as $field) {
                    if (($field['kind'] ?? null) === 'group') {
                        throw new \InvalidArgumentException("$where: groups must stay at the top level");
                    }
                }
            }
        } else {
            self::onlyKeys($entry, self::KEYS_RAW, $where);
            foreach (['type', 'datatype'] as $key) {
                if (isset($entry[$key]) && !is_string($entry[$key])) {
                    throw new \InvalidArgumentException("$where: $key must be a text");
                }
            }
            $entry['children'] = self::readList($entry['children'] ?? [], $where . ': children');
        }
        foreach (['label', 'description'] as $key) {
            if (isset($entry[$key]) && !is_string($entry[$key])) {
                throw new \InvalidArgumentException("$where: $key must be a text");
            }
        }
        foreach (['visibleIn', 'forKinds'] as $key) {
            $list = $entry[$key] ?? [];
            if (!is_array($list) || !array_is_list($list) || array_filter($list, static fn($s) => !is_string($s) || $s === '' || str_contains($s, ';'))) {
                throw new \InvalidArgumentException("$where: $key must be a list of names");
            }
        }
        $datatype = $kind !== null ? self::SHAPES[$kind][1] : ($entry['datatype'] ?? null);
        if (isset($entry['default'])) {
            $default = $entry['default'];
            $ok = match ($datatype) {
                'int' => is_int($default) || (is_bool($default)),
                'decimal' => is_int($default) || is_float($default),
                default => is_string($default) || is_int($default) || is_float($default),
            };
            if (!$ok) {
                throw new \InvalidArgumentException("$where: default does not fit the datatype " . ($datatype ?? 'varchar'));
            }
        }
        return self::normalize($entry, $kind, $datatype);
    }

    /** @return list<array<string, mixed>> */
    private static function readOptions(mixed $list, string $where): array
    {
        if (!is_array($list) || !array_is_list($list)) {
            throw new \InvalidArgumentException("$where: expected a list");
        }
        $out = [];
        foreach ($list as $index => $option) {
            $at = $where . '[' . $index . ']';
            if (!is_array($option) || array_is_list($option)) {
                throw new \InvalidArgumentException("$at: expected an object");
            }
            self::onlyKeys($option, self::KEYS_OPTION, $at);
            foreach (self::KEYS_OPTION as $key) {
                if (isset($option[$key]) && !is_string($option[$key])) {
                    throw new \InvalidArgumentException("$at: $key must be a text");
                }
            }
            $out[] = self::normalizeOption($option);
        }
        return $out;
    }

    /** @param array<mixed> $data */
    private static function onlyKeys(array $data, array $allowed, string $where): void
    {
        $unknown = array_diff(array_keys($data), $allowed);
        if ($unknown !== []) {
            throw new \InvalidArgumentException("$where: unknown key " . implode(', ', $unknown) . ' (allowed: ' . implode(', ', $allowed) . ')');
        }
    }

    // ------------------------------------------------------------ normal form

    /**
     * Fixed key order, empty parts left out, values in the type their datatype
     * says — the one form both directions end in.
     *
     * @param array<string, mixed> $entry
     * @return array<string, mixed>
     */
    private static function normalize(array $entry, ?string $kind, ?string $datatype): array
    {
        $out = ['name' => $entry['name'] ?? null];
        if ($kind !== null) {
            $out['kind'] = $kind;
        } else {
            foreach (['type', 'datatype'] as $key) {
                if (($entry[$key] ?? null) !== null) {
                    $out[$key] = (string) $entry[$key];
                }
            }
        }
        foreach (['label', 'description'] as $key) {
            $text = trim((string) ($entry[$key] ?? ''));
            if ($text !== '') {
                $out[$key] = $text;
            }
        }
        foreach (['visibleIn', 'forKinds'] as $key) {
            if (($entry[$key] ?? []) !== []) {
                $out[$key] = array_values($entry[$key]);
            }
        }
        $default = self::typed($entry['default'] ?? null, $datatype);
        if ($default !== null) {
            $out['default'] = $default;
        }
        if (($entry['options'] ?? []) !== []) {
            $out['options'] = array_map(self::normalizeOption(...), $entry['options']);
        }
        // fields and children are entries already, normalized on their way in
        foreach (['fields', 'children'] as $key) {
            if (($entry[$key] ?? []) !== []) {
                $out[$key] = $entry[$key];
            }
        }
        return $out;
    }

    /** @param array<string, mixed> $option */
    private static function normalizeOption(array $option): array
    {
        $out = ['name' => $option['name'] ?? null];
        foreach (['label', 'description', 'value'] as $key) {
            $text = trim((string) ($option[$key] ?? ''));
            if ($text !== '') {
                $out[$key] = $text;
            }
        }
        return $out;
    }

    /** A default in the type its column holds: int, float (decimal) or text. Empty text is none. */
    private static function typed(mixed $value, ?string $datatype): int|float|string|null
    {
        if ($value === null) {
            return null;
        }
        return match ($datatype) {
            'int' => (int) $value,
            'decimal' => $value instanceof Decimal ? $value->toFloat() : (float) $value,
            default => ($text = (string) $value) === '' ? null : $text,
        };
    }
}
