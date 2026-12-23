<?php

declare(strict_types=1);

namespace Systopic\Cms\Blocks;

/** Project values the layouts read: `packages.cms.layout` in the config. */
final class Layout
{
    /** Columns of a grid without its own number (config `layout.columns`, else 12). */
    public static function columns(): int
    {
        $config = \Systopic\System\Config\Config::current()?->package('cms') ?? [];
        $columns = (int) ($config['layout']['columns'] ?? 0);
        return $columns > 0 ? $columns : 12;
    }
}
