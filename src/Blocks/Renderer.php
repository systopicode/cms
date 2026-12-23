<?php

declare(strict_types=1);

namespace Systopic\Cms\Blocks;

use Systopic\Cms\Pages\Fields\FieldOutput;
use Systopic\Cms\Pages\Route\RouteNode;
use Systopic\Cms\Queries\BlockTree\BlockTree;
use Systopic\Db\Scope;

/**
 * Renders the block tree of a page: `RouteNode::content()`.
 *
 * Each entry includes the `main.tpl.php` of its definition with a
 * `BlockNode` as `$this`. Hidden entries are left out on the site; in the CMS
 * they render, marked `data-block-hidden`. An entry whose definition no root
 * ships any more shows a note in the CMS and nothing on the site.
 */
final class Renderer
{
    public static function page(RouteNode $route): void
    {
        $page = $route->page;
        if ($page === null) {
            return;
        }
        self::items($route, self::tree($route)->roots);
    }

    public static function tree(RouteNode $route): BlockTree
    {
        return BlockTree::of(Scope::default(), (int) $route->page?->id, $route->lang);
    }

    /** @param list<BlockItem> $items */
    public static function items(RouteNode $route, array $items): void
    {
        $editing = FieldOutput::editing();
        foreach ($items as $item) {
            if ($item->isHidden && !$editing) {
                continue;
            }
            $definition = $item->definition;
            if ($definition === null || !is_file($definition->templateFile)) {
                if ($editing) {
                    echo '<div class="cmsBlockMissing" data-block="' . $item->id . '">Unknown element: '
                        . htmlspecialchars($item->template, ENT_QUOTES) . '</div>';
                }
                continue;
            }
            $node = new BlockNode($item, $route);
            $file = $definition->templateFile;
            (function () use ($file): void {
                include $file;
            })->call($node);
        }
    }
}
