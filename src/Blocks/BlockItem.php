<?php

declare(strict_types=1);

namespace Systopic\Cms\Blocks;

use Systopic\Cms\Tables\Blocks\Model as Block;
use Systopic\System\Tables\Nodes\Model as Node;
use Systopic\System\Tables\Texts\Model as NodeText;

/**
 * One entry of a page's block tree: the node, its `cms_blocks` row, its
 * definition (null when no root ships the template any more), its texts in
 * the language of the tree, and its place among the others.
 */
final class BlockItem
{
    /** @var list<BlockItem> */
    public array $children = [];

    public ?BlockItem $parent = null;

    /**
     * @param array<string, NodeText> $texts field name => text row
     */
    public function __construct(
        public readonly Node $node,
        public readonly Block $block,
        public readonly ?Definition $definition,
        public array $texts = [],
    ) {}

    public int $id { get => (int) $this->node->id; }

    /** `section`, `layout` or `block`, from the node. */
    public string $kind { get => (string) $this->node->type; }

    public string $template { get => $this->block->template; }

    public ?string $name { get => $this->block->name; }

    public bool $isHidden { get => $this->block->isHidden; }

    /** @var array<string, mixed> */
    public array $props { get => self::decode($this->block->props); }

    /** @var array<string, mixed> */
    public array $place { get => self::decode($this->block->place); }

    /** The stored text of a field, '' when there is none. */
    public function text(string $field): string
    {
        return isset($this->texts[$field]) ? (string) $this->texts[$field]->content : '';
    }

    /**
     * What the outline and the tree call it: the label field, else the first
     * text field with content, else the definition's label.
     */
    public string $title {
        get {
            foreach (['label', ...array_keys($this->definition?->fields ?? [])] as $field) {
                $plain = trim(html_entity_decode(strip_tags($this->text($field)), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if ($plain !== '') {
                    return mb_strimwidth(preg_replace('~\s+~u', ' ', $plain) ?? $plain, 0, 60, '…');
                }
            }
            return $this->definition?->label ?? $this->template;
        }
    }

    /** A property, or the definition's default. */
    public function prop(string $name, mixed $default = null): mixed
    {
        return $this->props[$name] ?? $this->definition?->props[$name]['default'] ?? $default;
    }

    /**
     * A placement value, as the parent layout defines it (its `place`), or
     * that definition's default. What the parent does not define is NULL even
     * if it is stored: it belongs to a former parent.
     */
    public function placeValue(string $name, mixed $default = null): mixed
    {
        $spec = $this->parent?->definition?->place[$name] ?? null;
        if ($spec === null) {
            return $default;
        }
        return $this->place[$name] ?? $spec['default'] ?? $default;
    }

    /** Is it this item or below it? */
    public function contains(BlockItem $other): bool
    {
        for ($at = $other; $at !== null; $at = $at->parent) {
            if ($at === $this) {
                return true;
            }
        }
        return false;
    }

    /** @return array<string, mixed> */
    public static function decode(mixed $json): array
    {
        $value = json_decode((string) $json, true);
        return is_array($value) ? $value : [];
    }
}
