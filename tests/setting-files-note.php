<?php
/**
 * The note above admin/settings/page|media (Systopic\Cms\Settings\Files\Note::lines), no database.
 *
 *   php tests/setting-files-note.php
 */
declare(strict_types=1);
require dirname(__DIR__, 2) . '/system/tests/bootstrap.php';

use Systopic\Cms\Settings\Files\Merge;
use Systopic\Cms\Settings\Files\Note;
use Systopic\Cms\Settings\Files\Reconciler;

$file = 'config/settings/media.json';
$report = static fn(array $notes, array $extra = []): array => $extra + ['at' => '2026-11-30T21:19:20+00:00', 'instance' => 'DEV.ojhome', 'trigger' => Reconciler::FILE, 'fileWritten' => false, 'notes' => $notes];
$n = static fn(string $what, string $path, ?string $property = null, mixed $db = null): array => ['what' => $what, 'path' => $path] + ($property === null ? [] : ['property' => $property, 'file' => 'f', 'db' => $db]);

check('nothing to say: no lines', Note::lines($report([]), true, $file) === []);

$six = array_map(static fn($p) => $n(Merge::CREATED, $p), ['duration', 'start_time', 'play_time', 'blend', 'blend_time', 'motion']);
check('created: one line with every name', Note::lines($report($six), true, $file) === ['Created from the file: duration, start_time, play_time, blend, blend_time, motion.']);

$many = array_map(static fn($i) => $n(Merge::CREATED, "s$i"), range(1, 11));
check('a long list is cut', Note::lines($report($many), true, $file) === ['Created from the file: s1, s2, s3, s4, s5, s6, s7, s8 and 3 more.']);

$mixed = [$n(Merge::ADDED_HERE, 'motion/drift'), $n(Merge::CREATED, 'duration'), $n(Merge::REMOVED_FROM_FILE, 'blur')];
check('one line per kind, in a fixed order', Note::lines($report($mixed), true, $file) === [
    'Created from the file: duration.',
    'Only in the database, added to the file: motion/drift.',
    'Removed from the file, still in the database — delete them here if they are no longer needed: blur.',
]);
check('the words depend on who writes the file', Note::lines($report([$n(Merge::ADDED_HERE, 'motion/drift')]), false, $file)
    === ['Only on this installation — the file takes them once a backup of it reaches DEV: motion/drift.']);

check('a property is named', Note::lines($report([$n(Merge::CHANGED_HERE, 'duration', 'label'), $n(Merge::CHANGED_HERE, 'duration', 'description')]), true, $file)
    === ['Changed in the database, taken into the file: duration (label), duration (description).']);
check('a conflict names what the database had', Note::lines($report([$n(Merge::CONFLICT, 'duration', 'label', 'Seconds')]), true, $file)
    === ['Changed in the file and in the database, the file won: duration (label, the database had “Seconds”).']);
check('an order is said as one', Note::lines($report([$n(Merge::CHANGED_IN_FILE, '', 'order', []), $n(Merge::CHANGED_IN_FILE, 'motion', 'order', [])]), true, $file)
    === ['Changed in the file, taken over: order of the top level, order in motion.']);
check('a written file is said', Note::lines($report([$n(Merge::ADDED_HERE, 'x')], ['fileWritten' => true]), true, $file)
    === ['Only in the database, added to the file: x.', 'config/settings/media.json was updated.']);
check('a bootstrap is said once', Note::lines($report([], ['trigger' => Reconciler::BOOTSTRAP, 'fileWritten' => true]), true, $file)
    === ['Written from the database: config/settings/media.json.']);

echo "PASS\n";
