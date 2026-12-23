<?php

declare(strict_types=1);

namespace Systopic\Cms\Blocks;

use Systopic\Cms\Pages\Fields\FieldOutput;
use Systopic\Cms\Pages\Route\RouteNode;

/**
 * `$this` in the template of a section, layout or block.
 *
 *   $this->field('quote')          a text field (BlockField): value on the site
 *   $this->prop('frame')           a property, or its default
 *   $this->place('span')           its placement in the parent layout
 *   $this->attributes()            id, placement and CMS marks for its outer element
 *   $this->children()              a section or layout: render what is inside
 *   $this->media('images')         its media (nodes below it), all or of a group
 *   $this->item                    the entry (node, row, definition, texts)
 *   $this->route                   the page it is on (RouteNode): withPage(), lang …
 *
 * Templates write neutral markup: no inline styles, values as `data-*`.
 */
final class BlockNode
{
    public function __construct(
        public readonly BlockItem $item,
        public readonly RouteNode $route,
    ) {}

    public ?string $name { get => $this->item->name; }

    public string $lang { get => $this->route->lang; }

    public function field(string $name): BlockField
    {
        return new BlockField($this->item, $name, $this->route->lang);
    }

    public function prop(string $name, mixed $default = null): mixed
    {
        return $this->item->prop($name, $default);
    }

    public function place(string $name, mixed $default = null): mixed
    {
        return $this->item->placeValue($name, $default);
    }

    /**
     * The attributes of the outer element: `id` (the name), every placement
     * value the parent layout defines as `data-<name>`, `$extra` as given
     * (NULL and false are left out), and in the CMS `data-block` with the
     * node id and `data-block-hidden`.
     *
     * @param array<string, scalar|null> $extra
     */
    public function attributes(array $extra = []): string
    {
        $attributes = [];
        if ($this->item->name !== null) {
            $attributes['id'] = $this->item->name;
        }
        foreach (array_keys($this->item->parent?->definition?->place ?? []) as $name) {
            $attributes['data-' . strtolower((string) preg_replace('~[A-Z]~', '-$0', $name))] = $this->place($name);
        }
        foreach ($extra as $name => $value) {
            $attributes[$name] = $value;
        }
        if (FieldOutput::editing()) {
            $attributes['data-block'] = $this->item->id;
            $attributes['data-block-hidden'] = $this->item->isHidden ? 'true' : null;
        }
        $html = '';
        foreach ($attributes as $name => $value) {
            if ($value === null || $value === false || $value === '') {
                continue;
            }
            $html .= ' ' . $name . ($value === true ? '' : '="' . htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"');
        }
        return $html;
    }

    /** Render the entries inside this one. */
    public function children(): void
    {
        Renderer::items($this->route, $this->item->children);
    }

    /**
     * The media below this entry, in their order; with `$group` only those
     * of that group.
     *
     * @return list<\Systopic\System\Tables\Medias\Media>
     */
    public function media(?string $group = null): array
    {
        $tree = \Systopic\Cms\Queries\BlockTree\BlockTree::of(
            \Systopic\Db\Scope::default(),
            (int) $this->item->block->relationId('pageNode'),
            $this->route->lang,
        );
        $media = $tree->mediaOf($this->item->id);
        return $group === null ? $media : array_values(array_filter($media, static fn($m): bool => $m->group === $group));
    }

    /** The `page` property as a node id, for a teaser. */
    public function pageId(string $prop = 'page'): ?int
    {
        $id = (int) $this->prop($prop);
        return $id > 1 ? $id : null;
    }
}
