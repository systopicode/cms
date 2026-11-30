<?php
/**
 * Media settings against a configured DEV database; every fixture is rolled back.
 *
 *   FLUXO_TEMPLATE_TEST_CONFIG=<DEV.*.json with a "db" block> php tests/media-settings.php
 *
 * Two trees in one table, values on media nodes, nullable, and the poster
 * rule of Systopic\Cms\Media\Gallery.
 */
declare(strict_types=1);
require dirname(__DIR__, 2) . '/system/tests/bootstrap.php';

use Systopic\Cms\Media\Gallery;
use Systopic\Cms\Queries\SettingTree\SettingTree;
use Systopic\Cms\Queries\SettingValues\SettingValues;
use Systopic\Cms\Settings\NodeSettings;
use Systopic\Cms\Settings\TemplateEditor;
use Systopic\Db\Connection;
use Systopic\Db\Scope;

$config = getenv('FLUXO_TEMPLATE_TEST_CONFIG');
if (!$config || !str_starts_with(basename($config), 'DEV.')) throw new RuntimeException('Supply a DEV config through FLUXO_TEMPLATE_TEST_CONFIG.');
$settings = json_decode(file_get_contents($config), true, flags: JSON_THROW_ON_ERROR);
$connection = Connection::open($settings['db']);
$scope = new Scope($connection);
$pdo = $connection->pdo();
$pdo->beginTransaction();
try {
    $prefix = 'QA_' . bin2hex(random_bytes(4)) . '_';
    $group = $prefix . 'group';

    $duration = TemplateEditor::create($scope, null, 'decimal', $prefix . 'duration', '', SettingTree::MEDIA);
    $blend = TemplateEditor::create($scope, null, 'choice', $prefix . 'blend', '', SettingTree::MEDIA);
    $fade = TemplateEditor::create($scope, $blend, 'text', 'Fade');
    $cut = TemplateEditor::create($scope, $blend, 'text', 'Cut');
    $label = TemplateEditor::create($scope, null, 'text', $prefix . 'label', '', SettingTree::MEDIA);
    foreach ([$duration, $blend, $label] as $definition) {
        $definition->setting->showInTemplates = $group;
        $scope->save($definition->setting);
    }
    // the duration is for pictures only
    $duration->setting->showForTypes = 'image';
    $scope->save($duration->setting);

    // an option may stand for a value (a motion preset), stored as its default
    $scope->save(\Systopic\Cms\Tables\Settings\Operator::assignDefault($fade, ['varchar' => '1 1.2, 0 0.5 1 0.5']));

    $fresh = new Scope($connection);
    check('an option carries its value', SettingTree::byNodeId($fresh, $fade->nodeId, SettingTree::MEDIA)?->optionValue === '1 1.2, 0 0.5 1 0.5'
        && SettingTree::byNodeId($fresh, $cut->nodeId, SettingTree::MEDIA)?->optionValue === null);
    check('media settings are nodes of their own type', SettingTree::byNodeId($fresh, $duration->nodeId, SettingTree::MEDIA)?->nodeType === SettingTree::MEDIA);
    check('options inherit the tree of their select', SettingTree::byNodeId($fresh, $fade->nodeId, SettingTree::MEDIA)?->nodeType === SettingTree::MEDIA);
    check('page settings do not list media settings', SettingTree::byNodeId($fresh, $duration->nodeId) === null
        && !array_filter(SettingTree::load($fresh), static fn($d) => $d->nodeId === $duration->nodeId));
    check('media settings do not list page settings', !array_filter(SettingTree::load($fresh, SettingTree::MEDIA), static fn($d) => $d->nodeType !== SettingTree::MEDIA));
    $freshDuration = SettingTree::byNodeId($fresh, $duration->nodeId, SettingTree::MEDIA);
    check('a field for pictures only', $freshDuration->isVisibleForKind('image') && !$freshDuration->isVisibleForKind('video')
        && $freshDuration->options[0]->isVisibleForKind('image'));
    check('a field for every kind', SettingTree::byNodeId($fresh, $blend->nodeId, SettingTree::MEDIA)->isVisibleForKind('video'));
    check('fields of a group by kind', !in_array($duration->nodeId, array_map(static fn($f) => $f->nodeId, Gallery::fieldsFor($fresh, $group, 'video')), true)
        && in_array($duration->nodeId, array_map(static fn($f) => $f->nodeId, Gallery::fieldsFor($fresh, $group, 'image')), true));
    check('the kind of a medium', Gallery::kindOf('video', 'video/mp4') === 'video' && Gallery::kindOf(null, 'image/jpeg') === 'image' && Gallery::kindOf('pdf', 'application/pdf') === 'file');
    check('visibility per media group', SettingTree::byNodeId($fresh, $duration->nodeId, SettingTree::MEDIA)->isVisibleIn($group)
        && !SettingTree::byNodeId($fresh, $duration->nodeId, SettingTree::MEDIA)->isVisibleIn('other'));

    // two media nodes below node 1 - only their node ids matter here
    $nodeIds = [];
    foreach ([1, 2] as $n) {
        $connection->run("INSERT INTO cms_nodes (node_parent_node_id, node_type, node_ordering) VALUES (1, 'media', ?)", [$n * 2]);
        $nodeIds[] = (int) $pdo->lastInsertId();
    }
    [$poster, $item] = $nodeIds;
    $durationValue = $duration->options[0];
    $scope = new Scope($connection);
    $blendFresh = SettingTree::byNodeId($scope, $blend->nodeId, SettingTree::MEDIA);

    NodeSettings::store($scope, $poster, $durationValue, '2,5');
    NodeSettings::choose($scope, $poster, $blendFresh, $fade->nodeId);
    NodeSettings::choose($scope, $item, $blendFresh, $cut->nodeId);
    rejects('a number field refuses text', fn() => NodeSettings::store($scope, $item, $durationValue, 'abc'));

    $fields = Gallery::fieldsFor(new Scope($connection), $group);
    $values = SettingValues::forNodes(new Scope($connection), $nodeIds, SettingTree::MEDIA);
    $byName = static function (array $fields, SettingValues $values): array {
        $out = [];
        foreach ($fields as $field) $out[$field->name] = Gallery::valueOf($values, $field);
        return $out;
    };
    $posterOwn = $byName($fields, $values[$poster]);
    $itemOwn = $byName($fields, $values[$item]);
    check('a comma decimal is stored as a number', $posterOwn[$duration->name] === 2.5);
    check('a choice reads as the key of its option', $posterOwn[$blend->name] === $fade->name && $itemOwn[$blend->name] === $cut->name);
    check('nothing set is NULL, not a default', $itemOwn[$duration->name] === null && $itemOwn[$label->name] === null);
    check('values are found by name in the media tree', SettingValues::of(new Scope($connection), $item, SettingTree::MEDIA)->key($blend->name) === $cut->name);

    // the poster rule, as the gallery applies it
    $resolved = static function (string $name) use ($posterOwn, $itemOwn) {
        return $itemOwn[$name] ?? $posterOwn[$name];
    };
    check('an item inherits what the poster sets', $resolved($duration->name) === 2.5);
    check('an item\'s own value wins over the poster', $resolved($blend->name) === $cut->name);

    $scope = new Scope($connection);
    NodeSettings::store($scope, $poster, $durationValue, '');
    check('an emptied field removes the value', Gallery::valueOf(SettingValues::of(new Scope($connection), $poster, SettingTree::MEDIA), $duration) === null);
    NodeSettings::choose($scope, $item, SettingTree::byNodeId($scope, $blend->nodeId, SettingTree::MEDIA), 0);
    check('choosing nothing removes the choice', Gallery::valueOf(SettingValues::of(new Scope($connection), $item, SettingTree::MEDIA), SettingTree::byNodeId(new Scope($connection), $blend->nodeId, SettingTree::MEDIA)) === null);
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
}
echo "PASS: all DEV test rows rolled back\n";
