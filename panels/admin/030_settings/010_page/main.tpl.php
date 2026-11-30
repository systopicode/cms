<?php
/** @var \Systopic\Cms\Panels\Root\Admin\Settings\Page\Panel $this */
use Systopic\Cms\Queries\SettingTree\SettingTree;
$e = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES);
$base = $this->href;
$open = array_map('intval', (array) ($this->state->openFolds ?? []));
$render = function(array $rows, int $depth = 0) use (&$render, $e, $base, $open): void {
 foreach ($rows as $row) {
  $id = $row->nodeId; $group = $row->type === 'group'; $expanded = in_array($id,$open,true);
  $icon = $group ? 'folder' : 'sliders';
 ?>
 <tr data-setting-row="<?= $id ?>" data-setting-parent="<?= $row->parent?->nodeId ?? 0 ?>" data-setting-kind="<?= $group ? 'group' : 'field' ?>" class="<?= $depth ? 'settingChild' : '' ?> <?= $group ? ('settingGroup' . ($expanded ? ' is-expanded' : '')) : '' ?>" style="--setting-depth:<?= $depth ?>">
  <td class="pageSettingDrag"><i class="cmsIcon cmsIcon-grip-dots-vertical" aria-label="Drag to reorder" data-drag_type="setting" data-id="<?= $id ?>"></i><div class="sort v insertBefore" data-drop_accept="setting" data-on_drop="placeSetting" data-position="before" data-id="<?= $id ?>"></div><div class="sort v insertAfter" data-drop_accept="setting" data-on_drop="placeSetting" data-position="after" data-id="<?= $id ?>"></div><?php if ($group) { ?><div class="sort v insertInto" data-drop_accept="setting" data-on_drop="placeSetting" data-position="inside" data-id="<?= $id ?>"></div><?php } ?></td>
  <td class="settingType" data-table-inline><i class="cmsIcon cmsIcon-<?= $icon ?>" role="img" aria-label="<?= $group ? 'Group' : 'Setting' ?>"></i></td>
  <td class="settingName" data-table-subject><span class="settingRowLabel"><?= $e($row->label) ?></span></td>
  <td data-table-summary data-table-preview-only><?= $e($row->setting->description ?? '') ?></td>
  <td class="icons"><ul><li><a class="ajax button icononly" aria-label="Edit <?= $e($row->label) ?>" data-focus-id="setting-edit-<?= $id ?>" href="<?= $e($base) ?>edit/?id=<?= $id ?><?= $row->parent ? '&amp;from=list' : '' ?>"><i class="cmsIcon cmsIcon-pen"></i></a></li><?php if ($group) { ?><li><button type="button" class="button icononly" data-focus-id="setting-fold-<?= $id ?>" data-on_click="toggleGroup" data-id="<?= $id ?>" aria-expanded="<?= $expanded ? 'true' : 'false' ?>" aria-label="<?= $expanded ? 'Collapse' : 'Expand' ?> <?= $e($row->label) ?>"><i class="cmsIcon cmsIcon-chevron-<?= $expanded ? 'up' : 'down' ?>"></i></button></li><?php } else { ?><li class="settingFoldSpace" aria-hidden="true"></li><?php } ?></ul></td>
 </tr>
 <?php if ($group && $expanded) { ?>
 <tr class="settingChildrenRow"><td colspan="5"><div class="tableScroll settingChildrenTable"><table><thead><tr><th></th><th aria-label="Type"></th><th>Label</th><th>Description</th><th></th></tr></thead><tbody><?php $render($row->options,0); ?></tbody></table><?php if (!$row->options) { ?><p class="tagsHint">This group is empty. Drop a setting here or <a class="ajax" href="<?= $e($base) ?>edit/?parent_id=<?= $id ?>">add a setting</a>.</p><?php } ?></div></td></tr>
 <?php } }

};
?>
<h1><?= $e($this->label) ?></h1>
<p class="tagsHint"><?= $e($this->intro) ?></p>
<?php if ($note = $this->fileNote) { ?>
<section class="widget settingFileNote<?= $note['error'] !== NULL ? ' is-error' : '' ?>" role="status" data-focus-id="settings-file-note">
 <header>
  <i class="cmsIcon cmsIcon-<?= $note['error'] !== NULL ? 'triangle-exclamation' : 'file-lines' ?>" aria-hidden="true"></i>
  <div class="settingFileNoteTitle">
   <h2>Settings file <code><?= $e($note['file']) ?></code></h2>
   <?php if ($note['at'] !== NULL) { ?><small>Reconciled <?= $e(\Systopic\System\Sys\LocalTime::format($note['at'])) ?><?= $note['instance'] ? ' on ' . $e($note['instance']) : '' ?></small><?php } ?>
  </div>
  <button type="button" class="button icononly" data-on_click="dismissFileNote" aria-label="Dismiss this note"><i class="cmsIcon cmsIcon-xmark"></i></button>
 </header>
 <?php if ($note['error'] !== NULL) { ?><p class="settingFileNoteError">The file could not be applied, the database is unchanged: <?= $e($note['error']) ?></p><?php } ?>
 <?php if ($note['lines']) { ?><ul><?php foreach ($note['lines'] as $line) { ?><li><?= $e($line) ?></li><?php } ?></ul><?php } ?>
 <?php if ($note['unknown']) { ?>
 <p>Asked for in the code, but not declared here — the code gets nothing:</p>
 <ul class="settingFileNoteUnknown"><?php foreach ($note['unknown'] as $name => $info) { ?><li><code><?= $e($name) ?></code><?php if (!empty($info['where'])) { ?> <small><?= $e($info['where']) ?></small><?php } ?></li><?php } ?></ul>
 <?php } ?>
</section>
<?php } ?>
<section class="widget pageSettings">
 <header class="settingCreateActions"><a class="ajax button" href="<?= $e($base) ?>edit/?kind=group" data-focus-id="template-group-add"><i class="cmsIcon cmsIcon-folder"></i><span>Add group</span></a><a class="ajax button submit" href="<?= $e($base) ?>edit/?parent_id=0" data-focus-id="template-setting-add"><i class="cmsIcon cmsIcon-plus"></i><span>Add setting</span></a></header>
 <div class="tableScroll"><table><thead><tr><th></th><th aria-label="Type"></th><th>Label</th><th>Description</th><th></th></tr></thead><tbody><?php $render(SettingTree::load($this->scope, $this->nodeType)); ?></tbody></table></div>

</section>
