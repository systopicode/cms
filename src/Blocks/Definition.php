<?php

declare(strict_types=1);

namespace Systopic\Cms\Blocks;

/**
 * What a section, layout or block is — read from its `block.json`.
 *
 *     {
 *         "label": "Quote box",
 *         "kind": "block",
 *         "icon": "quote-left",
 *         "fields": { "quote": { "kind": "html", "label": "Quote" } },
 *         "props":  { "frame": { "kind": "choice", "label": "Frame", "options": ["left", "right"], "default": "left" } },
 *         "place":  { … only layouts: what a child of this layout carries … },
 *         "parents": ["page", "section", "layout"]
 *     }
 *
 * The name is the folder below a blocks root (`layout/grid`, `quote_box`).
 * Field kinds: `text`, `html`. Property kinds: `text`, `number`, `decimal`,
 * `switch`, `choice`, `page` (the node id of a page).
 *
 * `parents` lists where the definition may be placed: `page` (top level of a
 * page), a kind (`section`, `layout`) or a definition name (`layout/grid`).
 */
final class Definition
{
    public const KINDS = ['section', 'layout', 'block'];

    public const FIELD_KINDS = ['text', 'html'];

    public const PROP_KINDS = ['text', 'number', 'decimal', 'switch', 'choice', 'page'];

    /**
     * @param array<string, array<string, mixed>> $fields
     * @param array<string, array<string, mixed>> $props
     * @param array<string, array<string, mixed>> $place
     * @param list<string> $parents
     */
    public function __construct(
        public readonly string $name,
        public readonly string $kind,
        public readonly string $label,
        public readonly string $icon,
        public readonly array $fields,
        public readonly array $props,
        public readonly array $place,
        public readonly array $parents,
        /** Folder of `block.json` and `main.tpl.php`. */
        public readonly string $dir,
        /** `cms` or `project`: who ships it. */
        public readonly string $origin,
    ) {}

    /**
     * From a decoded `block.json`. A broken file throws, naming the file: a
     * block that silently disappeared from the chooser would be worse.
     *
     * @param array<string, mixed> $json
     */
    public static function fromJson(string $name, array $json, string $dir, string $origin): self
    {
        $where = "$dir/block.json";
        $kind = (string) ($json['kind'] ?? 'block');
        if (!in_array($kind, self::KINDS, true)) {
            throw new \UnexpectedValueException("$where: unknown kind '$kind'.");
        }
        $fields = self::entries($json['fields'] ?? [], self::FIELD_KINDS, $where, 'field');
        $props = self::entries($json['props'] ?? [], self::PROP_KINDS, $where, 'property');
        $place = self::entries($json['place'] ?? [], self::PROP_KINDS, $where, 'place');
        $parents = array_values(array_map('strval', (array) ($json['parents'] ?? match ($kind) {
            'section' => ['page', 'section'],
            default => ['page', 'section', 'layout'],
        })));
        $icon = (string) ($json['icon'] ?? match ($kind) {
            'section' => 'hashtag',
            'layout' => 'table-layout',
            default => 'square',
        });
        return new self($name, $kind, (string) ($json['label'] ?? $name), $icon, $fields, $props, $place, $parents, $dir, $origin);
    }

    /**
     * @param mixed $entries
     * @param list<string> $kinds
     * @return array<string, array<string, mixed>>
     */
    private static function entries(mixed $entries, array $kinds, string $where, string $what): array
    {
        if (!is_array($entries)) {
            throw new \UnexpectedValueException("$where: the {$what}s must be an object.");
        }
        $clean = [];
        foreach ($entries as $key => $entry) {
            if (!is_string($key) || preg_match('~^[a-z][a-zA-Z0-9_]*$~', $key) !== 1 || !is_array($entry)) {
                throw new \UnexpectedValueException("$where: $what '$key' is not a name with an object.");
            }
            $entry['kind'] = (string) ($entry['kind'] ?? 'text');
            if (!in_array($entry['kind'], $kinds, true)) {
                throw new \UnexpectedValueException("$where: $what '$key' has the unknown kind '{$entry['kind']}'.");
            }
            $entry['label'] = (string) ($entry['label'] ?? $key);
            $clean[$key] = $entry;
        }
        return $clean;
    }

    /** Can this definition hold children? */
    public bool $isContainer {
        get => $this->kind !== 'block';
    }

    /** The template file. */
    public string $templateFile {
        get => $this->dir . '/main.tpl.php';
    }

    /** May it be placed under a page (null) or under an entry of that definition? */
    public function fitsUnder(?self $parent): bool
    {
        if ($parent === null) {
            return in_array('page', $this->parents, true);
        }
        if (!$parent->isContainer) {
            return false;
        }
        return in_array($parent->kind, $this->parents, true) || in_array($parent->name, $this->parents, true);
    }

    /**
     * The options of a `choice`: value => label. `["left","right"]` and
     * `[{"name":"left","label":"Left"}]` both work.
     *
     * @param array<string, mixed> $spec
     * @return array<string, string>
     */
    public static function options(array $spec): array
    {
        $options = [];
        $list = (array) ($spec['options'] ?? []);
        $isList = array_is_list($list);
        foreach ($list as $key => $option) {
            if (is_array($option)) {
                $value = (string) ($option['name'] ?? $option['value'] ?? $key);
                $options[$value] = (string) ($option['label'] ?? $value);
            } elseif ($isList) {
                $options[(string) $option] = (string) $option;   // ["left", "right"]
            } else {
                $options[(string) $key] = (string) $option;      // {"s": "Small"}, {"1": "H1"}
            }
        }
        return $options;
    }

    /**
     * A value from the form as the kind wants it; NULL is "not set" (the
     * default applies). A value that does not fit is NULL too.
     *
     * @param array<string, mixed> $spec
     */
    public static function typed(array $spec, mixed $value): mixed
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }
        $value = is_string($value) ? trim($value) : $value;
        $typed = match ($spec['kind']) {
            'number', 'page' => filter_var($value, FILTER_VALIDATE_INT) === false ? null : (int) $value,
            'decimal' => is_numeric(str_replace(',', '.', (string) $value)) ? (float) str_replace(',', '.', (string) $value) : null,
            'switch' => filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE),
            'choice' => array_key_exists((string) $value, self::options($spec)) ? (string) $value : null,
            default => (string) $value,
        };
        if (is_int($typed) || is_float($typed)) {
            if (isset($spec['min']) && $typed < $spec['min']) return null;
            if (isset($spec['max']) && $typed > $spec['max']) return null;
        }
        return $typed;
    }
}
