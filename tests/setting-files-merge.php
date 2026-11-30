<?php
/**
 * The three-way reconcile of settings files (Systopic\Cms\Settings\Files\Merge), no database.
 *
 *   php tests/setting-files-merge.php
 *
 * One case per row of the table in settings-files.plan.md ("Abgleich").
 */
declare(strict_types=1);
require dirname(__DIR__, 2) . '/system/tests/bootstrap.php';

use Systopic\Cms\Settings\Files\Document;
use Systopic\Cms\Settings\Files\Merge;

/** A media document from entries. */
function doc(array ...$settings): Document
{
    return Document::of('mediaSetting', $settings);
}

function motion(array $options, array $extra = []): array
{
    return ['name' => 'motion', 'kind' => 'choice', 'label' => 'Motion', ...$extra,
        'options' => array_map(static fn($o) => is_array($o) ? $o : ['name' => $o], $options)];
}

$duration = ['name' => 'duration', 'kind' => 'decimal', 'label' => 'Duration', 'forKinds' => ['image']];
$blend = ['name' => 'blend', 'kind' => 'choice', 'label' => 'Blend', 'options' => [['name' => 'crossfade'], ['name' => 'cut']]];

/** @return list<string> "what path[.property]" */
function said(Merge $m): array
{
    return array_map(static fn($r) => $r['what'] . ' ' . $r['path'] . (isset($r['property']) ? '.' . $r['property'] : ''), $m->report);
}
/** said(), order of the notes left aside */
function saidSorted(Merge $m): array
{
    $said = said($m);
    sort($said);
    return $said;
}
function ops(Merge $m): array
{
    return array_map(static fn($a) => $a['op'] . ' ' . ($a['path'] ?? ($a['parent'] ?? '<root>')), $m->actions);
}

// --- no base yet (today's case: an empty database meets media.json)
$file = doc($duration, $blend);
$m = Merge::of(null, $file, doc());
check('no base, empty db: everything is created', ops($m) === ['create duration', 'create blend'] && said($m) === ['created duration', 'created blend']);
check('no base, empty db: the file stays as it is', !$m->changesFile($file));
check('a create carries the whole subtree', $m->actions[1]['entry']['options'][1]['name'] === 'cut');

$m = Merge::of(null, doc($duration), doc(['name' => 'legacy', 'kind' => 'text']));
check('no base: what only the db has was added here', said($m) === ['created duration', 'addedHere legacy'] && ops($m) === ['create duration']);
check('no base: it goes into the file at its place in the db (first here)', array_column($m->file->settings, 'name') === ['legacy', 'duration']);

// --- added on a stage: an option made on LIVE
$base = doc(motion(['still', 'zoom']));
$m = Merge::of($base, $base, doc(motion(['still', 'drift', 'zoom'])));
check('a new option on a stage is kept and reported', said($m) === ['addedHere motion/drift'] && $m->isClean());
check('it goes into the file at its place', array_column($m->file->settings[0]['options'], 'name') === ['still', 'drift', 'zoom']);
// the same database after a deploy of an unchanged file: still local, still no action (LIVE)
$again = Merge::of($base, $base, doc(motion(['still', 'drift', 'zoom'])));
check('on a stage that does not write the file, it stays local without actions', $again->isClean());
// after the backup on DEV the file has it: base (LIVE) without, file with, db with
$m = Merge::of($base, $m->file, doc(motion(['still', 'drift', 'zoom'])));
check('once the file has it, nothing is left to say', $m->isClean() && $m->report === [] && !$m->changesFile($m->file));

// --- removed from the file
$m = Merge::of(doc($duration, $blend), doc($duration), doc($duration, $blend));
check('removed from the file: reported, never deleted', said($m) === ['removedFromFile blend'] && $m->isClean());
check('removed from the file: not back in the file', array_column($m->file->settings, 'name') === ['duration']);

// --- deleted on a stage
$m = Merge::of(doc($duration, $blend), doc($duration, $blend), doc($duration));
check('deleted on a stage: not created again', said($m) === ['deletedHere blend'] && $m->isClean());
check('deleted on a stage: out of the file', array_column($m->file->settings, 'name') === ['duration']);
$changed = ['label' => 'Transition'] + $blend;
$m = Merge::of(doc($duration, $blend), doc($duration, $changed), doc($duration));
check('deleted on a stage, changed in the file: the file wins, created again', ops($m) === ['create blend'] && said($m) === ['conflict blend.entry']);

// --- properties
$m = Merge::of(doc($duration), doc(['label' => 'Seconds'] + $duration), doc($duration));
check('changed in the file: the db takes it', ops($m) === ['update duration'] && $m->actions[0]['props'] === ['label' => 'Seconds']);
$m = Merge::of(doc($duration), doc($duration), doc(['label' => 'Seconds'] + $duration));
check('changed on a stage: the file takes it, no action', $m->isClean() && $m->file->settings[0]['label'] === 'Seconds' && said($m) === ['changedHere duration.label']);
$m = Merge::of(doc($duration), doc(['label' => 'File'] + $duration), doc(['label' => 'Db'] + $duration));
check('both changed: the file wins and the db value is reported', $m->actions[0]['props'] === ['label' => 'File']
    && $m->report[0]['what'] === Merge::CONFLICT && $m->report[0]['db'] === 'Db' && $m->file->settings[0]['label'] === 'File');
$m = Merge::of(doc($duration), doc(['description' => 'x'] + $duration), doc(['description' => 'x'] + $duration));
check('both changed the same way: nothing to do or say', $m->isClean() && $m->report === []);
$noKinds = $duration;
unset($noKinds['forKinds']);
$m = Merge::of(doc($duration), doc($noKinds), doc($duration));
check('a property removed in the file is removed in the db (NULL)', $m->actions[0]['props'] === ['forKinds' => null]);
$m = Merge::of(doc(motion([['name' => 'zoom', 'value' => '1 1.2']])), doc(motion([['name' => 'zoom', 'value' => '1 1.3']])), doc(motion([['name' => 'zoom', 'value' => '1 1.2']])));
check('an option value changed in the file reaches the db', ops($m) === ['update motion/zoom'] && $m->actions[0]['props'] === ['value' => '1 1.3']);

// --- order
$m = Merge::of(doc($duration, $blend), doc($blend, $duration), doc($duration, $blend));
check('reordered in the file: the db is reordered', ops($m) === ['order <root>'] && $m->actions[0]['keys'] === ['blend', 'duration']);
$m = Merge::of(doc($duration, $blend), doc($duration, $blend), doc($blend, $duration));
check('reordered on a stage: the file follows, no action', $m->isClean() && array_column($m->file->settings, 'name') === ['blend', 'duration']);
$m = Merge::of(doc(motion(['a', 'c'])), doc(motion(['a', 'b', 'c'])), doc(motion(['a', 'c'])));
check('a new option in the middle of the file is created and put there', ops($m) === ['create motion/b', 'order motion']
    && $m->actions[1]['keys'] === ['a', 'b', 'c']);
$m = Merge::of(doc(motion(['a', 'b', 'c'])), doc(motion(['a', 'c'])), doc(motion(['a', 'b', 'c'])));
check('an entry kept against the file keeps its place, no reorder', $m->isClean());

// --- keys
$m = Merge::of(null, doc(['name' => null, 'type' => 'div', 'children' => [['name' => 'x', 'type' => 'input'], ['name' => 'x', 'type' => 'input']]]),
    doc(['name' => null, 'type' => 'div', 'children' => [['name' => 'x', 'type' => 'input'], ['name' => 'x', 'type' => 'input', 'label' => 'Two']]]));
check('unnamed and repeated names have keys of their own', said($m) === ['changedHere #1/x~2.label']);
$m = Merge::of(null, doc(motion(['1', '2'])), doc(motion(['1', '2', '3'])));
check('numeric names stay names', said($m) === ['addedHere motion/3'] && array_column($m->file->settings[0]['options'], 'name') === ['1', '2', '3']);

// --- stable: a merged result merged with itself says nothing
$m = Merge::of(doc($duration), doc(['label' => 'X'] + $duration, $blend), doc($duration, motion(['a'])));
$after = $m->file;
$again = Merge::of($after, $after, $after);
check('the merged file merged with itself is clean and silent', $again->isClean() && $again->report === [] && !$again->changesFile($after));

// --- several rounds: what the stored base has to remember
// DEV removed blend from the file; the db keeps it. The next round must not take it for new.
$m = Merge::of(doc($duration, $blend), doc($duration), doc($duration, $blend));
$next = Merge::of($m->baseAfter(true), $m->file, doc($duration, $blend));
check('DEV, next round: a removed entry is still removed, not added here', said($next) === ['removedFromFile blend']
    && array_column($next->file->settings, 'name') === ['duration'] && $next->isClean());

// The same file is deployed to LIVE. LIVE keeps blend, and adds an option of its own.
$deployed = doc($duration, motion(['still']));
$live = Merge::of(doc($duration, $blend, motion(['still'])), $deployed, doc($duration, $blend, motion(['still'])));
check('LIVE after the deploy: blend removed from the file, kept', said($live) === ['removedFromFile blend'] && $live->isClean());
$liveBase = $live->baseAfter(false);
check('LIVE stores the file plus what it keeps', array_column($liveBase->settings, 'name') === ['duration', 'blend', 'motion']);
$liveDb = doc($duration, $blend, motion(['still', 'drift']));
$live2 = Merge::of($liveBase, $deployed, $liveDb);
check('LIVE, a new option: added here, nothing to do', saidSorted($live2) === ['addedHere motion/drift', 'removedFromFile blend'] && $live2->isClean());
check('LIVE does not store its own addition in the base', array_column($live2->baseAfter(false)->settings[2]['options'], 'name') === ['still']);

// The LIVE backup reaches DEV: LIVE's base and LIVE's db, DEV's own file.
$dev = Merge::of($live2->baseAfter(false), $deployed, $liveDb);
check('DEV after the backup: the option goes into the file', array_column($dev->file->settings[1]['options'], 'name') === ['still', 'drift']);
check('DEV after the backup: blend stays out of the file', array_column($dev->file->settings, 'name') === ['duration', 'motion']);
check('DEV after the backup: nothing to do to the db', $dev->isClean() && saidSorted($dev) === ['addedHere motion/drift', 'removedFromFile blend']);

// LIVE deleted duration; after the backup DEV takes it out of the file.
$liveDeleted = Merge::of(doc($duration, motion(['still'])), $deployed, doc(motion(['still'])));
check('LIVE deleted a field: reported, not created again', said($liveDeleted) === ['deletedHere duration'] && $liveDeleted->isClean());
$dev = Merge::of($liveDeleted->baseAfter(false), $deployed, doc(motion(['still'])));
check('DEV after the backup: the deleted field leaves the file', array_column($dev->file->settings, 'name') === ['motion'] && $dev->isClean());

rejects('three trees must match', static fn() => Merge::of(null, doc(), Document::of('setting', [])));
echo "PASS\n";
