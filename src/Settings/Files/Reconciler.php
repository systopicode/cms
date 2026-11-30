<?php

declare(strict_types=1);

namespace Systopic\Cms\Settings\Files;

use Systopic\Cms\Queries\SettingFiles\SettingFiles;
use Systopic\Cms\Queries\SettingTree\SettingTree;
use Systopic\Cms\Tables\SettingFiles\Model as SettingFile;
use Systopic\Db\Scope;
use Systopic\Db\Type\Text;
use Systopic\System\Config\Config;
use Systopic\System\Config\Instance;

/**
 * Keeps a settings tree and its file in agreement
 * (settings-files.plan.md, "Prüfen", "Abgleich", "Schreiben aus dem Admin").
 *
 * - `check()` — the first `SettingTree::load()` of a tree in a request. Mostly
 *   one `stat` against the fingerprint in `cms_setting_files`; only a file
 *   that really changed is reconciled.
 * - `afterAdminWrite()` — a settings panel committed something (DEV only):
 *   the file follows the database at once.
 * - `run()` — both, and the bootstrap: on DEV a missing file is written from
 *   the database once.
 *
 * Only DEV writes the file (E4). Elsewhere the database is brought up to the
 * file and the base remembers what was deployed, so what that stage adds or
 * changes reaches the file on DEV after its backup (E6).
 *
 * The row also names the installation that reconciled last. A row of another
 * one — a database restored from LIVE on DEV, a DEV dump put on LIVE — is
 * reconciled once even when the fingerprint matches: the file may be the same,
 * the database is not.
 *
 * Reconciling runs under `GET_LOCK`; who does not get it reads the tree as
 * it is. Every failure — a broken file, an action the database cannot take —
 * leaves the database as it was, is logged and stored as the report, and the
 * fingerprint is stored with it: the same file is not tried again on every
 * request.
 */
final class Reconciler
{
    /** What started a run, in the report. */
    public const FILE = 'file';
    public const ADMIN = 'admin';
    public const BOOTSTRAP = 'bootstrap';

    /** @var array<string, true> connection:tree checked in this request */
    private static array $checked = [];

    /**
     * Once per request and tree: is the file still the one reconciled last?
     *
     * Not inside a transaction — the first read may create the table (DDL
     * commits implicitly) and a reconcile is a transaction of its own. A load
     * inside one is skipped and checked at the next load outside.
     */
    public static function check(Scope $scope, string $tree): void
    {
        $key = spl_object_id($scope->connection) . ':' . $tree;
        if (isset(self::$checked[$key]) || $scope->connection->inTransaction()) {
            return;
        }
        self::$checked[$key] = true;
        [$projectDir, $instance] = self::place();
        if ($projectDir === null) {
            return;
        }
        try {
            self::run($scope, $tree, $projectDir, $instance, self::FILE);
        } catch (\Throwable $error) {
            self::log($tree, 'check failed: ' . $error->getMessage());
        }
    }

    /**
     * A settings panel wrote: on DEV the file follows (a reconcile that does
     * not ask the fingerprint first). Elsewhere nothing — the change stays in
     * the database until its backup reaches DEV.
     */
    public static function afterAdminWrite(Scope $scope, string $tree): void
    {
        [$projectDir, $instance] = self::place();
        if ($projectDir === null || (new Instance($instance))->stage !== 'DEV') {
            return;
        }
        try {
            self::run($scope, $tree, $projectDir, $instance, self::ADMIN);
        } catch (\Throwable $error) {
            self::log($tree, 'writing the file failed: ' . $error->getMessage());
        }
    }

    /**
     * Reconcile `$tree` with `<project>/config/settings/<file>`.
     *
     * @param string $instance the installation (`DEV.ojhome`, `LIVE`); its stage decides who writes the file
     * @param string $trigger  self::FILE: only when the fingerprint differs or the
     *                         row is another installation's; self::ADMIN: always
     * @return array<string, mixed>|null the stored report; NULL when nothing ran
     */
    public static function run(Scope $scope, string $tree, string $projectDir, string $instance, string $trigger = self::FILE): ?array
    {
        $path = Document::pathIn($projectDir, $tree);
        $stage = (new Instance($instance))->stage;
        $dev = $stage === 'DEV';
        if (!self::lock($scope, $tree, $trigger === self::ADMIN ? 5 : 0)) {
            return null;
        }
        try {
            $row = SettingFiles::forTree($scope, $tree);
            clearstatcache(true, $path);

            if (!is_file($path)) {
                return $dev ? self::bootstrap($scope, $row, $tree, $path, $instance) : null;
            }
            [$mtime, $size] = [(int) filemtime($path), (int) filesize($path)];
            $hash = (string) sha1_file($path);
            if ($trigger === self::FILE && $row->instance === $instance) {
                if ($row->mtime === $mtime && $row->size === $size) {
                    return null;                               // the normal case
                }
                if ($row->hash === $hash) {                     // touched, not changed
                    $row->mtime = $mtime;
                    $row->size = $size;
                    $scope->save($row);
                    return null;
                }
            }
            $fileChanged = $row->hash !== $hash;

            try {
                $file = Document::fromFile($path);
            } catch (\InvalidArgumentException $error) {
                return self::failed($scope, $row, $tree, $path, $instance, $trigger, $error->getMessage());
            }
            $base = self::storedBase($row, $tree);
            $merge = Merge::of($base, $file, Document::fromTree(SettingTree::load($scope, $tree), $tree));
            try {
                Apply::actions($scope, $tree, $merge->actions);
            } catch (\RuntimeException $error) {
                return self::failed($scope, $row, $tree, $path, $instance, $trigger, $error->getMessage());
            }

            $written = false;
            if ($dev && $merge->changesFile($file)) {
                $written = self::write($path, $merge->file->toJson());
                if (!$written) {
                    self::log($tree, "$path cannot be written; the database has what the file lacks");
                }
            }
            // The database agrees with the file on disk only if it was written
            // or did not need to be: then the base is the written one.
            $agrees = $dev && ($written || !$merge->changesFile($file));
            $base = $merge->baseAfter($agrees);
            self::verify($scope, $tree, $base, $agrees ? $merge->file : $file);

            // A change made in the admin is no news. The note stays what the
            // last reconcile of a changed file said.
            if ($trigger === self::ADMIN && !$fileChanged && $row->instance === $instance) {
                return self::store($scope, $row, $path, $instance, $base, self::reportOf($row));
            }
            $report = self::report($instance, $trigger, $merge->report, $written);
            if ($merge->report !== []) {
                self::log($tree, self::summary($merge->report) . ($written ? '; file written' : ''));
            }
            return self::store($scope, $row, $path, $instance, $base, $report);
        } finally {
            self::unlock($scope, $tree);
        }
    }

    /**
     * The report as one line: "6 created, 1 added here".
     *
     * @param list<array<string, mixed>> $notes
     */
    public static function summary(array $notes): string
    {
        $words = [
            Merge::CREATED => 'created', Merge::ADDED_HERE => 'added here', Merge::REMOVED_FROM_FILE => 'removed from the file, kept',
            Merge::DELETED_HERE => 'deleted here', Merge::CHANGED_IN_FILE => 'changed in the file', Merge::CHANGED_HERE => 'changed here',
            Merge::CONFLICT => 'conflict',
        ];
        $count = [];
        foreach ($notes as $note) {
            $count[$note['what']] = ($count[$note['what']] ?? 0) + 1;
        }
        $parts = [];
        foreach ($count as $what => $n) {
            $parts[] = $n . ' ' . ($words[$what] ?? $what);
        }
        return implode(', ', $parts);
    }

    // ------------------------------------------------------------ steps

    /** DEV without a file: the database becomes the file — once, when it has something. */
    private static function bootstrap(Scope $scope, SettingFile $row, string $tree, string $path, string $instance): ?array
    {
        $db = Document::fromTree(SettingTree::load($scope, $tree), $tree);
        if ($db->settings === []) {
            return null;
        }
        if (!self::write($path, $db->toJson())) {
            self::log($tree, "$path cannot be written");
            return null;
        }
        self::log($tree, "$path written from the database (" . count($db->settings) . ' settings)');
        return self::store($scope, $row, $path, $instance, $db, self::report($instance, self::BOOTSTRAP, [], true));
    }

    /** Nothing was changed: store the fingerprint (no retry until the file changes) and why. */
    private static function failed(Scope $scope, SettingFile $row, string $tree, string $path, string $instance, string $trigger, string $why): array
    {
        self::log($tree, $why);
        $report = self::report($instance, $trigger, [], false) + ['error' => $why];
        // The base stays. The fingerprint and the installation are this run's,
        // or every request would try the same file again; the next change of
        // the file (or an admin write on DEV) reconciles.
        return self::store($scope, $row, $path, $instance, self::storedBase($row, $tree), $report);
    }

    /**
     * After applying, the database and the file must be in agreement with
     * the new base. If not, `Apply` did something other than `Merge` meant —
     * worth a line in the log; the next reconcile sees the difference anyway.
     */
    private static function verify(Scope $scope, string $tree, Document $base, Document $file): void
    {
        $again = Merge::of($base, $file, Document::fromTree(SettingTree::load($scope, $tree), $tree));
        if (!$again->isClean()) {
            self::log($tree, 'after reconciling the database still differs: ' . json_encode($again->actions, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        }
    }

    /** @param array<string, mixed>|null $report */
    private static function store(Scope $scope, SettingFile $row, string $path, ?string $instance, ?Document $base, ?array $report): ?array
    {
        clearstatcache(true, $path);
        $row->instance = $instance;
        $row->hash = (string) sha1_file($path);
        $row->mtime = (int) filemtime($path);
        $row->size = (int) filesize($path);
        $row->base = $base === null ? null : new Text($base->toJson());
        $row->report = $report === null ? null : new Text(json_encode($report, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        $row->reconciledAt = new \DateTimeImmutable();
        $scope->save($row);
        return $report;
    }

    // ------------------------------------------------------------ helpers

    /** @return array{?string, string} project folder (NULL: no project to keep a file in), installation */
    private static function place(): array
    {
        // config.json lies in <project>/config — the folder the settings files sit in, too
        $config = Config::current();
        $projectFile = $config?->files[0] ?? null;
        if ($projectFile === null) {
            return [null, ''];
        }
        return [dirname($projectFile, 2), $config->instance->name];
    }

    private static function storedBase(SettingFile $row, string $tree): ?Document
    {
        $json = $row->base?->value;
        if ($json === null || $json === '') {
            return null;
        }
        try {
            $base = Document::fromJson($json, 'stored base');
            return $base->tree === $tree ? $base : null;
        } catch (\InvalidArgumentException) {
            return null;   // as if never reconciled: what only the database has counts as added here
        }
    }

    /** @param list<array<string, mixed>> $notes */
    private static function report(string $instance, string $trigger, array $notes, bool $written): array
    {
        return ['at' => (new \DateTimeImmutable())->format(DATE_ATOM), 'instance' => $instance, 'trigger' => $trigger, 'fileWritten' => $written, 'notes' => $notes];
    }

    private static function reportOf(SettingFile $row): ?array
    {
        $json = $row->report?->value;
        $report = $json === null || $json === '' ? null : json_decode($json, true);
        return is_array($report) ? $report : null;
    }

    /** Whole or not at all: a temporary file renamed over the old one. */
    private static function write(string $path, string $json): bool
    {
        $dir = dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return false;
        }
        $tmp = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmp, $json) === false) {
            return false;
        }
        if (!@rename($tmp, $path)) {
            @unlink($tmp);
            return false;
        }
        return true;
    }

    /** A server-wide lock, per database and tree. */
    private static function lock(Scope $scope, string $tree, int $wait): bool
    {
        return (int) $scope->connection->value('SELECT GET_LOCK(CONCAT(LEFT(DATABASE(), 40), :name), :wait)', ['name' => ':cms_settings_' . $tree, 'wait' => $wait]) === 1;
    }

    private static function unlock(Scope $scope, string $tree): void
    {
        $scope->connection->value('SELECT RELEASE_LOCK(CONCAT(LEFT(DATABASE(), 40), :name))', ['name' => ':cms_settings_' . $tree]);
    }

    private static function log(string $tree, string $message): void
    {
        error_log("[settings-files] $tree: $message");
    }
}
