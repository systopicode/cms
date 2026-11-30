<?php
/**
 * The settings file format (Systopic\Cms\Settings\Files\Document), no database.
 *
 *   php tests/setting-files-document.php
 *
 * The export from a database is checked by hand against the local DEV
 * databases (settings-files.plan.md, step 2).
 */
declare(strict_types=1);
require dirname(__DIR__, 2) . '/system/tests/bootstrap.php';

use Systopic\Cms\Queries\SettingTree\SettingTree;
use Systopic\Cms\Settings\Files\Document;

$file = <<<'JSON'
{
  "format": 1,
  "tree": "mediaSetting",
  "settings": [
    { "name": "duration", "kind": "decimal", "label": "Duration", "visibleIn": ["main"], "forKinds": ["image"] },
    { "name": "motion", "kind": "choice", "label": "Motion",
      "options": [ { "name": "still", "label": "Still", "value": "1" }, { "name": "zoom", "value": " 1 1.2 " } ] },
    { "name": "layout", "kind": "group", "label": "Layout",
      "fields": [ { "name": "columns", "kind": "number", "default": 3 }, { "name": "dark", "kind": "switch" } ] },
    { "name": "legacy", "type": "div", "datatype": "bool",
      "children": [ { "name": "a", "type": "input", "datatype": "bool" }, { "name": null, "type": "input" } ] }
  ]
}
JSON;

$doc = Document::fromJson($file);
check('reads a file', $doc->tree === SettingTree::MEDIA && count($doc->settings) === 4);
check('round-trips through its own text', Document::fromJson($doc->toJson())->toJson() === $doc->toJson());
check('trims an option value', $doc->settings[1]['options'][1]['value'] === '1 1.2');
check('keeps the raw form and unnamed children', $doc->settings[3]['type'] === 'div' && $doc->settings[3]['children'][1]['name'] === null);
check('a number default is an int', $doc->settings[2]['fields'][0]['default'] === 3);
check('writes LF and ends with one', str_ends_with($doc->toJson(), "}\n") && !str_contains($doc->toJson(), "\r"));
check('short entries stay on one line', str_contains($doc->toJson(), '{ "name": "still", "label": "Still", "value": "1" }'));

$same = Document::fromJson('{"format":1,"tree":"setting","settings":[{"name":"a","kind":"decimal","default":6,"label":" A ","visibleIn":[]}]}');
$also = Document::fromJson('{"format":1,"tree":"setting","settings":[{"kind":"decimal","name":"a","label":"A","default":6.0}]}');
check('one normal form: key order, trimmed text, empty lists, 6 = 6.0', $same->equals($also));

$bad = [
    'an unknown key' => '{"format":1,"tree":"mediaSetting","settings":[{"name":"a","kind":"text","lable":"A"}]}',
    'an unknown kind' => '{"format":1,"tree":"mediaSetting","settings":[{"name":"a","kind":"slider"}]}',
    'a default on a choice' => '{"format":1,"tree":"setting","settings":[{"name":"a","kind":"choice","default":"x"}]}',
    'options on a text' => '{"format":1,"tree":"setting","settings":[{"name":"a","kind":"text","options":[]}]}',
    'a group in a group' => '{"format":1,"tree":"setting","settings":[{"name":"a","kind":"group","fields":[{"name":"b","kind":"group"}]}]}',
    'text as a number default' => '{"format":1,"tree":"setting","settings":[{"name":"a","kind":"decimal","default":"six"}]}',
    'an unknown tree' => '{"format":1,"tree":"pages","settings":[]}',
    'another format' => '{"format":2,"tree":"setting","settings":[]}',
    'a semicolon in visibleIn' => '{"format":1,"tree":"setting","settings":[{"name":"a","kind":"text","visibleIn":["x;y"]}]}',
    'an empty name' => '{"format":1,"tree":"setting","settings":[{"name":"","kind":"text"}]}',
    'broken JSON' => '{"format":1,',
];
foreach ($bad as $label => $json) {
    rejects("refuses $label", static fn() => Document::fromJson($json, 'test'));
}
echo "PASS\n";
