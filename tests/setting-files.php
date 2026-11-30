<?php
/**
 * Settings files against a configured DEV database; everything is rolled back.
 *
 *   FLUXO_TEMPLATE_TEST_CONFIG=<DEV.*.json with a "db" block> php tests/setting-files.php
 *
 * Systopic\Cms\Settings\Files\Reconciler and Apply on the media settings tree:
 * create from a file, fingerprint, the file following the database on DEV,
 * a stage that only reads the file, a broken file, a refused change of shape.
 * The project folder is a temporary one; it is removed at the end.
 */
declare(strict_types=1);
require dirname(__DIR__, 2) . '/system/tests/bootstrap.php';

use Systopic\Cms\Queries\SettingFiles\SettingFiles;
use Systopic\Cms\Queries\SettingTree\SettingTree;
use Systopic\Cms\Queries\SettingValues\SettingValues;
use Systopic\Cms\Settings\Files\Document;
use Systopic\Cms\Settings\Files\Note;
use Systopic\Cms\Settings\Files\Reconciler;
use Systopic\Cms\Settings\Files\UnknownNames;
use Systopic\Cms\Tables\Settings\Operator;
use Systopic\Db\Connection;
use Systopic\Db\Scope;

$config = getenv('FLUXO_TEMPLATE_TEST_CONFIG');
if (!$config || !str_starts_with(basename($config), 'DEV.')) throw new RuntimeException('Supply a DEV config through FLUXO_TEMPLATE_TEST_CONFIG.');
$settings = json_decode(file_get_contents($config), true, flags: JSON_THROW_ON_ERROR);
$connection = Connection::open($settings['db']);
$scope = new Scope($connection);
SettingFiles::of($scope, SettingTree::MEDIA);   // the table, before the transaction (DDL commits)

$project = sys_get_temp_dir() . '/setting-files-' . bin2hex(random_bytes(4));
mkdir($project . '/config/settings', 0775, true);
$path = Document::pathIn($project, SettingTree::MEDIA);
$tree = SettingTree::MEDIA;

/** The media tree as a document, read afresh. */
function dbDoc(Connection $connection): Document
{
    return Document::fromTree(SettingTree::load(new Scope($connection), SettingTree::MEDIA), SettingTree::MEDIA);
}
/** @return list<string> */
function names(Document $doc): array
{
    return array_column($doc->settings, 'name');
}
function entry(Document $doc, string $name): ?array
{
    foreach ($doc->settings as $entry) if ($entry['name'] === $name) return $entry;
    return null;
}
/** Write a file and make sure its mtime is not the one seen before. */
function put(string $path, string $json): void
{
    static $tick = 0;
    file_put_contents($path, $json);
    touch($path, time() + (++$tick));
    clearstatcache(true, $path);
}
$what = static fn(?array $report): array => array_map(static fn($n) => $n['what'] . ' ' . $n['path'], $report['notes'] ?? []);

// Names asked for without a declaration are kept outside any transaction —
// this part writes to the row for real and puts it back afterwards.
$rowBefore = $connection->one('SELECT setting_file_unknown FROM cms_setting_files WHERE setting_file_tree = ?', [$tree]);
$unknownName = 'qa_unknown_' . bin2hex(random_bytes(3));
try {
    UnknownNames::$enabled = true;
    check('an unknown name still answers NULL', SettingValues::of(new Scope($connection), 1, $tree)->value($unknownName) === null); $askedAt = __LINE__;
    $kept = json_decode((string) $connection->value('SELECT setting_file_unknown FROM cms_setting_files WHERE setting_file_tree = ?', [$tree]), true);
    check('an unknown name is kept with the place that asked', str_ends_with((string) ($kept[$unknownName]['where'] ?? ''), 'tests/setting-files.php:' . $askedAt));
    check('the note names it', array_key_exists($unknownName, Note::forTree(new Scope($connection), $tree)['unknown'] ?? []));
    check('a declared name is not noted', SettingValues::of(new Scope($connection), 1, $tree)->key('duration') === null
        && !array_key_exists('duration', json_decode((string) $connection->value('SELECT setting_file_unknown FROM cms_setting_files WHERE setting_file_tree = ?', [$tree]), true) ?? []));
} finally {
    UnknownNames::$enabled = null;
    if ($rowBefore === null) {
        $connection->run('DELETE FROM cms_setting_files WHERE setting_file_tree = ?', [$tree]);
    } else {
        $connection->run('UPDATE cms_setting_files SET setting_file_unknown = ? WHERE setting_file_tree = ?', [$rowBefore['setting_file_unknown'], $tree]);
    }
}

$pdo = $connection->pdo();
$pdo->beginTransaction();
try {
    // as if this database had never been reconciled (the rollback brings the row back)
    $connection->run('DELETE FROM cms_setting_files WHERE setting_file_tree = ?', [$tree]);
    $existing = names(dbDoc($connection));
    $prefix = 'qa_' . bin2hex(random_bytes(3)) . '_';
    $file = static fn(array ...$settings) => Document::of($tree, $settings)->toJson();
    $motion = ['name' => $prefix . 'motion', 'kind' => 'choice', 'label' => 'Motion', 'visibleIn' => ['main'], 'options' => [
        ['name' => 'still', 'label' => 'Still', 'value' => '1'],
        ['name' => 'zoom', 'label' => 'Zoom', 'value' => '1 1.2'],
    ]];
    $duration = ['name' => $prefix . 'duration', 'kind' => 'decimal', 'label' => 'Duration', 'visibleIn' => ['main'], 'forKinds' => ['image'], 'default' => 6.5];
    $layout = ['name' => $prefix . 'layout', 'kind' => 'group', 'label' => 'Layout', 'fields' => [
        ['name' => 'columns', 'kind' => 'number', 'label' => 'Columns', 'default' => 3],
        ['name' => 'loop', 'kind' => 'switch', 'label' => 'Loop'],
    ]];

    // --- no file
    check('no file on LIVE: nothing happens', Reconciler::run($scope, $tree, $project, 'LIVE') === null && !is_file($path));

    // --- a new file: everything in it is created
    put($path, $file($duration, $motion, $layout));
    $report = Reconciler::run($scope, $tree, $project, 'DEV.test');
    $db = dbDoc($connection);
    check('created from the file', array_slice($what($report), 0, 3) === ["created {$prefix}duration", "created {$prefix}motion", "created {$prefix}layout"]);
    check('what the database had before is added here', array_slice($what($report), 3) === array_map(static fn($n) => "addedHere $n", $existing));
    check('the database says what the file says', entry($db, $prefix . 'duration') === Document::of($tree, [$duration])->settings[0]
        && entry($db, $prefix . 'motion') === Document::of($tree, [$motion])->settings[0]
        && entry($db, $prefix . 'layout') === Document::of($tree, [$layout])->settings[0]);
    $fresh = new Scope($connection);
    $d = SettingTree::byName($fresh, $prefix . 'duration', $tree);
    check('a field has its hidden value child', count($d->options) === 1 && $d->options[0]->name === 'value' && $d->options[0]->datatype === 'decimal');
    check('a switch in a group: checkbox with a child named true', SettingTree::byName($fresh, $prefix . 'layout.loop', $tree)?->options[0]->name === 'true');
    check('an option carries its value', SettingTree::byName($fresh, $prefix . 'motion', $tree)->option('zoom')?->optionValue === '1 1.2');
    check('the default is in the decimal column', (float) (string) $d->default === 6.5);
    $inFile = names(Document::fromFile($path));
    sort($inFile);
    $all = [...$existing, $prefix . 'duration', $prefix . 'motion', $prefix . 'layout'];
    sort($all);
    check('DEV writes what the database had before into the file', $inFile === $all);
    $row = SettingFiles::of($scope, $tree);
    check('fingerprint and base are stored', $row->hash === sha1_file($path) && $row->size === filesize($path)
        && Document::fromJson($row->base->value)->equals(Document::fromFile($path)));

    // --- unchanged, touched
    check('the same file again: nothing runs', Reconciler::run($scope, $tree, $project, 'DEV.test') === null);
    touch($path, time() + 100);
    clearstatcache(true, $path);
    check('touched, not changed: nothing runs', Reconciler::run($scope, $tree, $project, 'DEV.test') === null);
    check('… and the new mtime is stored', SettingFiles::of($scope, $tree)->mtime === filemtime($path));

    // --- changed in the file: a label, a new option, a new order of options
    $motion2 = $motion;
    $motion2['label'] = 'Movement';
    $motion2['options'] = [['name' => 'zoom', 'label' => 'Zoom', 'value' => '1 1.3'], ['name' => 'drift', 'label' => 'Drift'], ['name' => 'still', 'label' => 'Still', 'value' => '1']];
    $current = Document::fromFile($path)->settings;
    $current = array_map(static fn($e) => $e['name'] === $prefix . 'motion' ? Document::of($tree, [$motion2])->settings[0] : $e, $current);
    put($path, Document::of($tree, $current)->toJson());
    $report = Reconciler::run($scope, $tree, $project, 'DEV.test');
    $db = dbDoc($connection);
    check('changed in the file: reaches the database', entry($db, $prefix . 'motion') === Document::of($tree, [$motion2])->settings[0]);
    check('… reported', in_array("changedInFile {$prefix}motion", $what($report), true) && in_array("created {$prefix}motion/drift", $what($report), true));

    // --- the admin on DEV: the file follows, the note stays
    $before = $report;
    $s = new Scope($connection);
    $s->save(Operator::assign(SettingTree::byName($s, $prefix . 'duration', $tree)->setting, ['label' => 'Seconds']));
    $kept = Reconciler::run($s, $tree, $project, 'DEV.test', Reconciler::ADMIN);
    check('admin on DEV: the file takes the change', entry(Document::fromFile($path), $prefix . 'duration')['label'] === 'Seconds');
    check('… the note of the last reconcile stays', $kept === $before);
    check('… and nothing runs afterwards', Reconciler::run($s, $tree, $project, 'DEV.test') === null);

    // --- LIVE: a deployed file, an option of its own
    $deployed = file_get_contents($path);
    $s = new Scope($connection);
    $parent = SettingTree::byName($s, $prefix . 'motion', $tree);
    $row = Operator::create($parent, $parent->options);
    $row->type = 'option';
    $row->name = 'pan';
    $row->label = 'Pan';
    $s->save($row);
    $layoutFile = array_map(static fn($e) => $e['name'] === $prefix . 'layout' ? ['label' => 'Layout and loop'] + $e : $e, Document::fromFile($path)->settings);
    put($path, Document::of($tree, $layoutFile)->toJson());   // a deploy with a change
    $report = Reconciler::run($s, $tree, $project, 'LIVE');
    $db = dbDoc($connection);
    check('LIVE takes the deployed change', entry($db, $prefix . 'layout')['label'] === 'Layout and loop');
    check('LIVE keeps its option and does not write the file', in_array('pan', array_column(entry($db, $prefix . 'motion')['options'], 'name'), true)
        && !str_contains(file_get_contents($path), '"pan"') && in_array("addedHere {$prefix}motion/pan", $what($report), true));
    $liveBase = Document::fromJson(SettingFiles::of($scope, $tree)->base->value);
    check('LIVE does not store its option in the base', !in_array('pan', array_column(entry($liveBase, $prefix . 'motion')['options'], 'name'), true));

    // The backup reaches DEV: LIVE's database and row, DEV's own file — the
    // same file LIVE reconciled with, so the fingerprint matches.
    $report = Reconciler::run($s, $tree, $project, 'DEV.test');
    check('DEV after the backup: a row of another installation is reconciled', $report !== null);
    check('… the option goes into the file', in_array('pan', array_column(entry(Document::fromFile($path), $prefix . 'motion')['options'], 'name'), true)
        && in_array("addedHere {$prefix}motion/pan", $what($report), true));
    check('… and then nothing runs', Reconciler::run($s, $tree, $project, 'DEV.test') === null);

    // --- a broken file: nothing changes, said once
    $good = file_get_contents($path);
    put($path, '{"format": 1, "tree": "mediaSetting", "settings": [{"name": "x", "kind": "slider"}]}');
    $dbBefore = dbDoc($connection)->toJson();
    $report = Reconciler::run($scope, $tree, $project, 'DEV.test');
    check('a broken file is reported, the database untouched', str_contains($report['error'] ?? '', 'kind must be one of') && dbDoc($connection)->toJson() === $dbBefore);
    check('… and not tried again', Reconciler::run($scope, $tree, $project, 'DEV.test') === null);

    // --- a change of shape is refused
    $refused = array_map(static fn($e) => $e['name'] === $prefix . 'duration' ? ['name' => $e['name'], 'kind' => 'choice', 'label' => 'Seconds'] : $e, Document::fromJson($good)->settings);
    put($path, Document::of($tree, $refused)->toJson());
    $report = Reconciler::run($scope, $tree, $project, 'DEV.test');
    check('a field cannot become a choice through the file', str_contains($report['error'] ?? '', 'changes the shape') && dbDoc($connection)->toJson() === $dbBefore);

    // --- a kind within the fields: decimal -> number, hidden child follows
    $number = array_map(static fn($e) => $e['name'] === $prefix . 'duration' ? ['kind' => 'number', 'default' => 7] + $e : $e, Document::fromJson($good)->settings);
    put($path, Document::of($tree, $number)->toJson());
    $report = Reconciler::run($scope, $tree, $project, 'DEV.test');
    $d = SettingTree::byName(new Scope($connection), $prefix . 'duration', $tree);
    check('decimal becomes number: row and hidden child', !isset($report['error']) && $d->datatype === 'int' && $d->options[0]->datatype === 'int' && $d->default === 7);

    // --- the admin deletes on DEV: out of the file, never deleted by a reconcile
    $s = new Scope($connection);
    $loop = SettingTree::byName($s, $prefix . 'layout.loop', $tree);
    $s->remove($loop->options[0]->setting, $loop->setting, $loop->options[0]->node, $loop->node);
    Reconciler::run($s, $tree, $project, 'DEV.test', Reconciler::ADMIN);
    check('deleted in the admin: out of the file', array_column(entry(Document::fromFile($path), $prefix . 'layout')['fields'] ?? [], 'name') === ['columns']);

    // --- bootstrap: DEV without a file writes the database
    unlink($path);
    $report = Reconciler::run(new Scope($connection), $tree, $project, 'DEV.test');
    check('DEV without a file: written from the database', ($report['trigger'] ?? null) === Reconciler::BOOTSTRAP && Document::fromFile($path)->equals(dbDoc($connection)));

    // --- the note in the admin
    check('the note says what the last reconcile did', (Note::forTree(new Scope($connection), $tree)['lines'] ?? []) === ['Written from the database: config/settings/media.json.']);
    Note::dismiss(new Scope($connection), $tree);
    check('dismissed: nothing left to say', Note::forTree(new Scope($connection), $tree) === null);
    put($path, Document::of($tree, [...Document::fromFile($path)->settings, ['name' => $prefix . 'extra', 'kind' => 'text']])->toJson());
    Reconciler::run(new Scope($connection), $tree, $project, 'DEV.test');
    check('the next reconcile speaks again', (Note::forTree(new Scope($connection), $tree)['lines'] ?? []) === ["Created from the file: {$prefix}extra."]);

    // --- the trigger stays out of transactions
    Reconciler::check($scope, $tree);
    check('check() inside a transaction does nothing', true);
} finally {
    $pdo->rollBack();
    foreach (glob($project . '/config/settings/*') ?: [] as $f) unlink($f);
    @rmdir($project . '/config/settings');
    @rmdir($project . '/config');
    @rmdir($project);
}
echo "PASS\n";
