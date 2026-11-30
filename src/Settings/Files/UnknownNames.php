<?php

declare(strict_types=1);

namespace Systopic\Cms\Settings\Files;

use Systopic\Cms\Queries\SettingFiles\SettingFiles;
use Systopic\Cms\Queries\SettingTree\SettingTree;
use Systopic\Cms\Tables\SettingFiles\Model as SettingFile;
use Systopic\Db\Scope;
use Systopic\Db\Type\Text;
use Systopic\System\Config\Config;

/**
 * Names code asks for that the tree does not declare (E9) — DEV only.
 *
 * The code asks for settings by name only; a missing declaration answers
 * NULL and nobody notices. That is how the gallery settings went missing.
 * Here such a question leaves a line in the log, once per request and name,
 * and the name with the place that asked is kept in `cms_setting_files`
 * for the note in admin/settings/page|media until it is declared or the
 * note is dismissed.
 *
 * Asked by `SettingValues` (every name lookup of page and media values) and
 * `Gallery::choices()`. What a template reads out of the array of
 * `Gallery::settings()` cannot be seen here: that array only ever holds the
 * fields of the group and the kind of medium.
 */
final class UnknownNames
{
    /** @var array<string, true> connection:tree:name noted in this request */
    private static array $seen = [];

    /** Tests switch it on outside DEV; NULL: the stage decides. */
    public static ?bool $enabled = null;

    public static function note(Scope $scope, string $tree, string $name): void
    {
        $key = spl_object_id($scope->connection) . ':' . $tree . ':' . $name;
        if (isset(self::$seen[$key])) {
            return;
        }
        self::$seen[$key] = true;
        if (!(self::$enabled ?? Config::current()?->instance->stage === 'DEV')) {
            return;
        }
        $where = self::caller();
        error_log("[settings-files] $tree: '$name' is asked for but not declared" . ($where !== null ? " ($where)" : ''));
        // Not inside a transaction: the row may have to be created (DDL), and a
        // rollback of somebody else's work should not take the note along.
        if ($scope->connection->inTransaction()) {
            return;
        }
        try {
            // A scope of its own: a commit on the request's scope would throw
            // away everything a page has built so far, in the middle of rendering.
            $own = new Scope($scope->connection);
            $row = SettingFiles::forTree($own, $tree);
            $list = self::listOf($row);
            if (isset($list[$name])) {
                return;
            }
            $list[$name] = ['where' => $where, 'at' => (new \DateTimeImmutable())->format(DATE_ATOM)];
            $row->unknown = new Text(json_encode($list, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
            $own->save($row);
        } catch (\Throwable $error) {
            error_log("[settings-files] $tree: noting '$name' failed: " . $error->getMessage());
        }
    }

    /**
     * The names of a row that are still not declared.
     *
     * @return array<string, array{where: ?string, at: string}>
     */
    public static function stillUnknown(Scope $scope, string $tree, ?SettingFile $row): array
    {
        if ($row === null) {
            return [];
        }
        return array_filter(self::listOf($row), static fn(string $name): bool => SettingTree::byName($scope, $name, $tree) === null, ARRAY_FILTER_USE_KEY);
    }

    /** @return array<string, array{where: ?string, at: string}> */
    private static function listOf(SettingFile $row): array
    {
        $list = json_decode((string) $row->unknown?->value, true);
        return is_array($list) ? $list : [];
    }

    /** The first place outside the CMS classes that asked: `templates/components/gallery.tpl.php:26`. */
    private static function caller(): ?string
    {
        $src = str_replace('\\', '/', dirname(__DIR__, 2)) . '/';
        $projectFile = Config::current()?->files[0] ?? null;
        $project = $projectFile !== null ? str_replace('\\', '/', dirname($projectFile, 2)) . '/' : null;
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 16) as $frame) {
            $file = str_replace('\\', '/', $frame['file'] ?? '');
            if ($file === '' || str_starts_with($file, $src)) {
                continue;
            }
            if ($project !== null && str_starts_with($file, $project)) {
                $file = substr($file, strlen($project));
            }
            return $file . ':' . ($frame['line'] ?? 0);
        }
        return null;
    }
}
