<?php
/**
 * Status unten rechts: letzte Änderung und Veröffentlichungsstand.
 *
 * @var \Systopic\Cms\Panels\Root\Admin\Pages\Panel $this
 */
$page = $this->page;
$row = $page?->row;
if ($row === null) {
	return;
}
$publishing = \Systopic\Cms\Pages\PublishingState::of(true, (bool) $page->node->isTrashed, (bool) $row->isPublished, $row->startPublishing, $row->endPublishing);
$modified = \Systopic\Cms\Pages\FieldVersion::editorModified($this);
?>
<div class="cmsStatusInfo">
	<span class="modified" data-page-modified="<?= $modified['id'] ?>" data-modified-at="<?= $modified['at'] ?>"<?= $modified['label'] === '' ? ' hidden' : '' ?>>Modified <span><?= htmlspecialchars($modified['label'], ENT_QUOTES, 'UTF-8') ?></span></span>
	<span title="<?= htmlspecialchars($publishing['reason'], ENT_QUOTES, 'UTF-8') ?>" class="publishState <?= $publishing['key'] ?>"><?= htmlspecialchars($publishing['label'], ENT_QUOTES, 'UTF-8') ?></span>
</div>
