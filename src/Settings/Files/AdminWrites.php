<?php

declare(strict_types=1);

namespace Systopic\Cms\Settings\Files;

use Systopic\Cms\Tables\Settings\Model as Setting;
use Systopic\Db\Observer;
use Systopic\Db\Rows;
use Systopic\Db\Scope;
use Systopic\System\Tables\Junctions\Model as NodeJunction;
use Systopic\System\Tables\Nodes\Model as Node;

/**
 * For the settings panels (list, edit and delete lightbox of
 * admin/settings/page|media): whatever an action commits to the declarations,
 * the file follows — on DEV (`Reconciler::afterAdminWrite()`).
 *
 * One hook instead of one call per action: while the actions run, an observer
 * listens to the commits. At the first one that touches settings, nodes or
 * junctions, the file is written at the end of the request — a shutdown
 * function, because an action may end the request itself (`http::redirect`).
 *
 * The panel provides `$scope` and `$nodeType`.
 */
trait AdminWrites
{
    public function runActions(string $file = 'actions.php'): void
    {
        $stop = Scope::addObserver(new class ($this->scope, $this->nodeType) implements Observer {
            /** @var array<string, true> scope:tree already registered for the end of the request */
            private static array $registered = [];

            public function __construct(private readonly Scope $scope, private readonly string $tree) {}

            public function read(string $key, Rows $rows): void {}

            public function committed(array $written, array $removed): void
            {
                $key = spl_object_id($this->scope) . ':' . $this->tree;
                if (isset(self::$registered[$key])) {
                    return;
                }
                foreach ([...$written, ...$removed] as $row) {
                    if ($row instanceof Setting || $row instanceof Node || $row instanceof NodeJunction) {
                        self::$registered[$key] = true;
                        $scope = $this->scope;
                        $tree = $this->tree;
                        register_shutdown_function(static fn() => Reconciler::afterAdminWrite($scope, $tree));
                        return;
                    }
                }
            }
        });
        try {
            parent::runActions($file);
        } finally {
            $stop();
        }
    }
}
