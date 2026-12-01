<?php
/**
 * The Media Library of a page as a list (`admin/pages/?id=<page>&media=<group>`).
 *
 * One row per medium of the group: order (drag or ↑/↓), preview with kind
 * and label, the media settings the group shows (admin/settings/media) in
 * four columns. A click on preview or label selects the medium; the sidebar
 * of this panel (sidebar/) shows its file details, tags and permissions.
 *
 * The first medium is the poster: its settings apply to the others
 * (Systopic\Cms\Media\Gallery), whose empty fields show them as placeholder.
 * Group switch and crumbs: controls.tpl.php. Requests: actions.php here, the
 * drop targets are those of the pylon library (mml/).
 *
 * @var \Systopic\Cms\Panels\Root\Admin\Pages\Media\Panel $this
 */

use Systopic\Cms\Media\Gallery;
use Systopic\Cms\Pages\PageAccess;
use Systopic\Cms\Queries\SettingTree\Definition;
use Systopic\Cms\Queries\SettingTree\SettingTree;
use Systopic\Cms\Queries\SettingValues\SettingValues;
use Systopic\System\Media\GroupPolicy;
use Systopic\System\Media\Presentation;
use Systopic\System\Media\VideoDuration;

$pages = $this->pages();
$mediaGroup = $this->group;
if ($mediaGroup === null) {
	return;
}
$e = static fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$scope = $pages->scope;
$pageId = (int) $pages->page->id;
$entries = $this->entries();
$selectedId = (int) ($this->selected?->node?->id ?? 0);
$definitions = $this->settingsFor($mediaGroup);
$mediaNodeIds = array_values(array_filter(array_map(static fn(array $entry): int => (int) ($entry['media']?->node?->id ?? 0), $entries)));
$valuesByNode = SettingValues::forNodes($scope, $mediaNodeIds, SettingTree::MEDIA);
$settingsHref = \http::$root . 'admin/settings/media/';
$action = $this->href;          // media/<action>
$library = $pages->href . 'mml/'; // the drop targets of the pylon library

/** A decimal as people write it: 1.5, not 1.50. */
$plain = static function (mixed $value): string {
	$value = (string) ($value ?? '');
	return str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value;
};
$kindLabel = static fn(?string $type, string $mime): string => match (true) {
	$type === 'image' || str_starts_with($mime, 'image/') => 'Image',
	$type === 'video' || str_starts_with($mime, 'video/') => 'Video',
	str_starts_with($mime, 'audio/') => 'Audio',
	$mime === 'application/pdf' => 'PDF',
	\Systopic\System\Tables\Medias\External::is((string) $type) => \Systopic\System\Tables\Medias\External::label((string) $type),
	default => 'File',
};

// The first medium is the poster: what it sets applies to every other medium
// of the group that sets nothing itself (Systopic\Cms\Media\Gallery).
$posterNodeId = (int) ($entries[0]['media']?->node?->id ?? 0);
$inherited = [];
if ($posterNodeId > 0 && !$entries[0]['alias']) {
	$posterValues = $valuesByNode[$posterNodeId] ?? SettingValues::of($scope, $posterNodeId, SettingTree::MEDIA);
	foreach (Gallery::fieldsFor($scope, $mediaGroup) as $field) {
		$inherited[$field->nodeId] = Gallery::valueOf($posterValues, $field);
	}
}

/**
 * One field of a medium. The value is what the medium carries itself. Every
 * field is nullable: empty means "not set". The placeholder says what
 * applies then — the poster's value, else the declared default.
 *
 * `$kind` is the medium's kind: only fields for it are drawn. The poster
 * draws every field (NULL) - it sets them for the whole gallery - and names
 * the kind on those that are for one kind only.
 */
$kindWords = ['image' => 'images', 'video' => 'videos'];
$renderField = function (Definition $definition, SettingValues $values, int $nodeId, bool $writable, array $inherit, ?string $kind) use (&$renderField, $e, $plain, $action, $kindWords): void {
	if ($kind !== null && !$definition->isVisibleForKind($kind)) {
		return;
	}
	$label = $e($definition->label);
	if ($kind === null && $definition->forKinds !== [] && $definition->type !== 'group') {
		$label .= ' <small class="mediaSettingKind">' . $e(implode(', ', array_map(static fn(string $k): string => $kindWords[$k] ?? $k, $definition->forKinds))) . '</small>';
	}
	$hint = trim((string) $definition->setting->description);
	$title = $hint !== '' ? ' title="' . $e($hint) . '"' : '';
	$disabled = $writable ? '' : ' disabled';
	$fieldId = 'media-' . $nodeId . '-setting-' . $definition->nodeId;
	$data = ' data-node_id="' . $nodeId . '"';
	switch ($definition->type) {
		case 'group':
			$children = array_filter($definition->options, static fn(Definition $child): bool => in_array($child->type, ['input', 'checkbox', 'select'], true));
			if (!$children) return;
			echo '<fieldset class="mediaSettingGroup"><legend' . $title . '>' . $label . '</legend>';
			foreach ($children as $child) $renderField($child, $values, $nodeId, $writable, $inherit, $kind);
			echo '</fieldset>';
			return;
		case 'select':
			$selected = null;
			foreach ($definition->options as $option) if ($values->has($option->nodeId)) { $selected = $option->nodeId; break; }
			echo '<label class="mediaSetting" for="' . $fieldId . '"' . $title . '><span>' . $label . '</span>';
			echo '<select id="' . $fieldId . '" data-focus-id="' . $fieldId . '" name="item_node_id" data-on_change="' . $e($action . 'updateMediaSelect') . '"' . $data . ' data-setting_node_id="' . $definition->nodeId . '"' . $disabled . '>';
			$fromPoster = $definition->option((string) ($inherit[$definition->nodeId] ?? ''));
			echo '<option value="">' . ($fromPoster !== null ? 'As poster: ' . $e($fromPoster->label) : 'Not set') . '</option>';
			foreach ($definition->options as $option) {
				echo '<option value="' . $option->nodeId . '"' . ($selected === $option->nodeId ? ' selected' : '') . '>' . $e($option->label) . '</option>';
			}
			echo '</select></label>';
			return;
		case 'checkbox':
			$option = $definition->options[0] ?? null;
			if ($option === null) return;
			$stored = $values->junction($option->nodeId);
			$on = $stored !== null ? (bool) $stored->int : (bool) ($inherit[$definition->nodeId] ?? $definition->default);
			echo '<label class="checkbox mediaSetting"' . $title . '><span>' . $label . '</span>';
			echo '<input type="checkbox" data-focus-id="' . $fieldId . '" class="switch tinyswitch" name="value" data-on_change="' . $e($action . 'updateMediaValue') . '"' . $data . ' data-setting_node_id="' . $option->nodeId . '"' . ($on ? ' checked' : '') . $disabled . '>';
			echo '<div><div></div></div></label>';
			return;
		case 'input':
			$option = $definition->options[0] ?? $definition;
			$stored = $values->junction($option->nodeId);
			$value = $stored === null ? '' : $plain(Definition::valueIn($stored, $option->datatype));
			$default = $plain($inherit[$definition->nodeId] ?? $definition->default);
			$numeric = $definition->datatype !== 'varchar';
			echo '<label class="mediaSetting" for="' . $fieldId . '"' . $title . '><span>' . $label . '</span>';
			echo '<input id="' . $fieldId . '" data-focus-id="' . $fieldId . '" type="text" name="value" autocomplete="off"' . ($numeric ? ' inputmode="decimal" class="is-number"' : '')
				. ' value="' . $e($value) . '" placeholder="' . $e($default) . '"'
				. ' data-on_change="' . $e($action . 'updateMediaValue') . '"' . $data . ' data-setting_node_id="' . $option->nodeId . '"' . $disabled . '>';
			echo '</label>';
			return;
	}
};
?>
<div class="mediaListView" data-media-list="<?= $e($mediaGroup) ?>">
	<?= \message::flush(['mediaList']) ?>
	<?php if (!$definitions) { ?>
		<p class="tagsHint">This group has no media settings yet. Create them in <a href="<?= $e($settingsHref) ?>">Settings › Media Settings</a> and choose the group “<?= $e($pages->mediaGroupLabel($mediaGroup)) ?>”.</p>
	<?php } ?>
	<?php if ($entries) { ?>
	<section class="widget mediaList">
		<div class="tableScroll">
			<table data-node_parent_node_id="<?= $pageId ?>" data-media_group="<?= $e($mediaGroup) ?>">
				<thead><tr>
					<th aria-label="Order"></th>
					<th>File</th>
					<th>Settings</th>
				</tr></thead>
				<tbody>
				<?php foreach ($entries as $index => $entry) {
					$media = $entry['media'];
					$node = $entry['node'];
					$alias = $entry['alias'];
					$tileId = (int) $node->id;
					$nodeId = $alias ? (int) $node->relationId('originalNode') : $tileId;
					$mediaNodeId = (int) ($media?->node?->id ?? $nodeId);
					$filename = (string) ($media?->filename ?? '');
					$mime = (string) ($media?->mimetype ?? '');
					$label = trim((string) ($media?->label ?? '')) ?: ($filename !== '' ? $filename : 'Untitled file');
					$writable = !$alias && $media !== null && PageAccess::mayWrite($media->node);
					$face = $media === null || $alias ? ['mark' => true, 'icon' => 'file-import'] : $pages->tileFace($media);
					$values = $valuesByNode[$mediaNodeId] ?? SettingValues::of($scope, $mediaNodeId, SettingTree::MEDIA);
					$isPoster = $index === 0 && !$alias;
					$kind = Gallery::kindOf($media?->type, $mime);
					$isSelected = !$alias && $mediaNodeId === $selectedId;
					$edit = $media === null ? null : $pages->href . Presentation::editorPath($nodeId, $mime, $filename, (string) $media->type);
					$drop = ['node_id' => $nodeId, 'mml_node_id' => $tileId, 'node_parent_node_id' => $pageId, 'media_group' => $mediaGroup];
					?>
					<tr data-media-row="<?= $nodeId ?>" class="<?= $alias ? 'is-alias' : '' ?><?= $isPoster ? ' is-poster' : '' ?><?= $isSelected ? ' is-selected' : '' ?>"<?= $isSelected ? ' aria-selected="true"' : '' ?>>
						<td class="mediaOrder">
							<?php if ($writable) { ?>
								<button type="button" class="button transparent icononly small" data-on_click="<?= $e($action . 'moveMedia') ?>" data-node_id="<?= $nodeId ?>" data-direction="-1" aria-label="Move up: <?= $e($label) ?>" title="Move up"<?= $index === 0 ? ' disabled' : '' ?>><i class="cmsIcon cmsIcon-chevron-up"></i></button>
								<i class="cmsIcon cmsIcon-grip-dots-vertical mediaGrip" title="Drag to reorder" aria-hidden="true" <?= html::arrayToDataAttr(['drag_type' => 'media'] + $drop) ?>></i>
								<button type="button" class="button transparent icononly small" data-on_click="<?= $e($action . 'moveMedia') ?>" data-node_id="<?= $nodeId ?>" data-direction="1" aria-label="Move down: <?= $e($label) ?>" title="Move down"<?= $index === count($entries) - 1 ? ' disabled' : '' ?>><i class="cmsIcon cmsIcon-chevron-down"></i></button>
							<?php } ?>
							<div class="sort v insertBefore" <?= html::arrayToDataAttr(['drop_accept' => 'media', 'on_drop' => $library . 'insertMediaBefore'] + $drop) ?>></div>
							<div class="sort v insertAfter" <?= html::arrayToDataAttr(['drop_accept' => 'media', 'on_drop' => $library . 'insertMediaAfter'] + $drop) ?>></div>
						</td>
						<td class="mediaFile">
							<div class="mediaFileCell"<?php if (!$alias && $media !== null) { ?> data-on_click="<?= $e($action . 'selectMedia') ?>" data-node_id="<?= $mediaNodeId ?>" title="Select: <?= $e($label) ?>"<?php } ?>>
								<span class="mediaThumb">
									<?php if (!$face['mark']) { ?>
										<img alt="" loading="lazy" src="<?= $e($pages->thumbOf($media)) ?>" data-broken="<?= $e($pages->brokenIcon($media)) ?>">
									<?php } ?>
									<i class="cmsIcon cmsIcon-<?= $e($face['icon']) ?>" aria-hidden="true"></i>
								</span>
								<div class="mediaFacts">
									<b><span class="mediaKind"><?= $e($kindLabel($media?->type, $mime)) ?>:</span> <?= $e($label) ?></b>
									<?php if ($media !== null && !$alias && ($duration = (new \Systopic\System\Tables\Medias\Media($media))->duration) !== null) { ?><small class="mediaDuration" title="<?= $e(round($duration, 2)) ?> s">Duration <?= $e(VideoDuration::format($duration)) ?><?= $duration < 60 ? ' s' : '' ?></small><?php } ?>
									<?php if ($isPoster && count($entries) > 1) { ?><small class="mediaPosterNote"><b>Poster</b> · its settings apply to all media below that leave a field empty</small><?php } ?>
									<?php if ($isPoster && $kind !== 'image') { ?><small class="mediaPosterWarning"><i class="cmsIcon cmsIcon-triangle-exclamation" aria-hidden="true"></i> The poster should be an image: it is the teaser of the gallery. Move an image to the top.</small><?php } ?>
									<?php if ($alias) { ?><small>Alias of a file on another page — <a class="ajax" href="./?id=<?= (int) $entry['originalParentId'] ?>">edit it there</a>.</small><?php } ?>
								</div>
								<?php if ($edit !== null && !$alias) { ?>
									<a class="ajax button transparent icononly small mediaEdit" href="<?= $e($edit) ?>" title="Edit: <?= $e($label) ?>" aria-label="Edit: <?= $e($label) ?>"><i class="cmsIcon cmsIcon-pen"></i></a>
								<?php } ?>
							</div>
						</td>
						<td class="mediaSettings">
							<?php if ($alias || $media === null) { ?>
								<small class="tagsHint">—</small>
							<?php } elseif ($definitions) { ?>
								<div class="mediaSettingFields"><?php foreach ($definitions as $definition) $renderField($definition, $values, $mediaNodeId, $writable, $isPoster ? [] : $inherited, $isPoster ? null : $kind); ?></div>
							<?php } ?>
						</td>
					</tr>
				<?php } ?>
				</tbody>
			</table>
		</div>
	</section>
	<?php } ?>
	<?php
	// The plus of the pylon library, at the end of the list: the same markup
	// (li.title with group and accept, li.upload[data-upload-many] below a
	// [data-node_parent_node_id]), so upload/panel.js serves it unchanged.
	$groupLabel = $pages->mediaGroupLabel($mediaGroup);
	?>
	<ul class="mediaListUpload" data-node_parent_node_id="<?= $pageId ?>">
		<li class="title" data-media_group="<?= $e($mediaGroup) ?>" data-media-accept="<?= $e(GroupPolicy::accept($pages->mediaGroups, $mediaGroup)) ?>">
			<ul>
				<li class="upload" data-upload-many>
					<button type="button" class="mmlUploadButton" aria-label="Add files to <?= $e($groupLabel) ?>" title="Add files to <?= $e($groupLabel) ?>"><i class="cmsIcon cmsIcon-plus" aria-hidden="true"></i><span><?= $entries ? 'Add files' : 'No files in “' . $e($groupLabel) . '” yet — add files' ?></span></button>
				</li>
			</ul>
		</li>
	</ul>
</div>
