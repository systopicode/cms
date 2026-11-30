<?php

declare(strict_types=1);

namespace Systopic\Cms\Queries\SettingFiles;

use Systopic\Cms\Tables\SettingFiles\Model as SettingFile;
use Systopic\Db\Schema\Provisioner;
use Systopic\Db\Schema\Registry;
use Systopic\Db\Scope;

/**
 * The agreement rows of the settings files — one per tree.
 *
 * Not cached in the scope: the row is read once per request and tree at most,
 * right before deciding whether to reconcile, and must not be stale then.
 * The table comes into being on the first read (1146 → CREATE TABLE).
 */
final class SettingFiles
{
    public static function of(Scope $scope, string $tree): ?SettingFile
    {
        Registry::register(SettingFile::class);
        return $scope->rows(__DIR__ . '/SettingFiles.sql', ['tree' => $tree], cache: false,
            provisioner: new Provisioner($scope->connection))->first(SettingFile::class);
    }

    /** The row of `$tree`, a new unsaved one when there is none yet. */
    public static function forTree(Scope $scope, string $tree): SettingFile
    {
        $row = self::of($scope, $tree);
        if ($row === null) {
            $row = new SettingFile();
            $row->tree = $tree;
        }
        return $row;
    }
}
