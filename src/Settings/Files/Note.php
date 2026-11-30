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
 * The note above admin/settings/page|media: what the last reconcile of the
 * settings file did (E6: no question, only information) and which names the
 * code asked for without a declaration (E9).
 *
 * It stays until the next reconcile or until it is dismissed. Changes made in
 * the admin itself are no news and never show here.
 */
final class Note
{
    /** How many paths a line names before "and n more". */
    private const LIST = 8;

    /**
     * @return array{file: string, at: ?string, instance: ?string, error: ?string, lines: list<string>, unknown: array<string, array>}|null
     *         NULL when there is nothing to say
     */
    public static function forTree(Scope $scope, string $tree): ?array
    {
        // Loading the tree is what reconciles it: a file that changed is
        // reported in the same request, not the one after.
        SettingTree::load($scope, $tree);
        $row = SettingFiles::of($scope, $tree);
        if ($row === null) {
            return null;
        }
        $stage = Config::current()?->instance->stage ?? '';
        $report = self::reportOf($row);
        $said = $report !== null && empty($report['dismissed']) ? self::lines($report, $stage === 'DEV', 'config/settings/' . Document::FILES[$tree]) : [];
        $unknown = UnknownNames::stillUnknown($scope, $tree, $row);
        $error = $report !== null && empty($report['dismissed']) ? ($report['error'] ?? null) : null;
        if ($said === [] && $unknown === [] && $error === null) {
            return null;
        }
        return [
            'file' => 'config/settings/' . Document::FILES[$tree],
            'at' => $said !== [] || $error !== null ? ($report['at'] ?? null) : null,
            'instance' => $report['instance'] ?? null,
            'error' => $error,
            'lines' => $said,
            'unknown' => $unknown,
        ];
    }

    /** Away until the next reconcile; the names asked for are forgotten. */
    public static function dismiss(Scope $scope, string $tree): void
    {
        $row = SettingFiles::of($scope, $tree);
        if ($row === null) {
            return;
        }
        $report = self::reportOf($row);
        if ($report !== null) {
            $report['dismissed'] = true;
            $row->report = new Text(json_encode($report, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        }
        $row->unknown = null;
        $scope->save($row);
    }

    /**
     * The report in sentences, one per kind of note.
     *
     * The words depend on who writes the file: on DEV what came from the
     * database went into the file; elsewhere it stays in this database until
     * its backup reaches DEV.
     *
     * @param array<string, mixed> $report Reconciler's report
     * @return list<string>
     */
    public static function lines(array $report, bool $writesFile, string $file): array
    {
        $words = $writesFile ? [
            Merge::CREATED => 'Created from the file',
            Merge::CHANGED_IN_FILE => 'Changed in the file, taken over',
            Merge::ADDED_HERE => 'Only in the database, added to the file',
            Merge::CHANGED_HERE => 'Changed in the database, taken into the file',
            Merge::DELETED_HERE => 'Deleted in the database, taken out of the file',
            Merge::REMOVED_FROM_FILE => 'Removed from the file, still in the database — delete them here if they are no longer needed',
            Merge::CONFLICT => 'Changed in the file and in the database, the file won',
        ] : [
            Merge::CREATED => 'Created from the file',
            Merge::CHANGED_IN_FILE => 'Changed in the file, taken over',
            Merge::ADDED_HERE => 'Only on this installation — the file takes them once a backup of it reaches DEV',
            Merge::CHANGED_HERE => 'Changed on this installation — the file takes it once a backup reaches DEV',
            Merge::DELETED_HERE => 'Deleted on this installation, still in the file',
            Merge::REMOVED_FROM_FILE => 'Removed from the file, still in the database — delete them here if they are no longer needed',
            Merge::CONFLICT => 'Changed in the file and here, the file won',
        ];
        $lines = [];
        if (($report['trigger'] ?? null) === Reconciler::BOOTSTRAP) {
            $lines[] = "Written from the database: $file.";
        }
        $items = [];
        foreach ($report['notes'] ?? [] as $note) {
            $items[$note['what']][] = self::item($note);
        }
        foreach ($words as $what => $text) {
            if (!isset($items[$what])) {
                continue;
            }
            $list = array_values(array_unique($items[$what]));
            $more = count($list) - self::LIST;
            $lines[] = $text . ': ' . implode(', ', array_slice($list, 0, self::LIST)) . ($more > 0 ? " and $more more" : '') . '.';
        }
        if (!empty($report['fileWritten']) && ($report['trigger'] ?? null) !== Reconciler::BOOTSTRAP) {
            $lines[] = "$file was updated.";
        }
        return $lines;
    }

    /** `motion/zoom (label)`, `order of the top level` */
    private static function item(array $note): string
    {
        $path = (string) $note['path'];
        $property = $note['property'] ?? null;
        if ($property === 'order') {
            return $path === '' ? 'order of the top level' : "order in $path";
        }
        if ($property === null || $property === 'entry') {
            return $path;
        }
        if (($note['what'] ?? null) === Merge::CONFLICT && is_scalar($note['db'] ?? null)) {
            return "$path ($property, the database had “{$note['db']}”)";
        }
        return "$path ($property)";
    }

    private static function reportOf(SettingFile $row): ?array
    {
        $report = json_decode((string) $row->report?->value, true);
        return is_array($report) ? $report : null;
    }
}
