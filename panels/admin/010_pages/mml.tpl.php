<?php
/**
 * The media library below the tree — one list per media group of the
 * project, the uploads of the page in it (Panel::$library). Successor of
 * lib/class/mml (mmlGroup, mmlItem): the markup is theirs, the data and
 * the drop targets (mml/actions.php) are the same.
 *
 * @var \Systopic\Cms\Panels\Root\Admin\Pages\Panel $this
 */

use Systopic\System\Media\GroupPolicy;

$e = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES);
$groupInfo = $this->mediaGroups;
$listedGroup = $this->mediaViewGroup();
?>
<ul data-all-media-accept="<?= $e(GroupPolicy::accept([], 'text')) ?>" data-node_parent_node_id='<?= (int) ($this->state->id ?? 0) ?>'>
<?php foreach ($this->library as $groupName => $entries) {
	$label = $groupInfo[$groupName]['label'] ?? match ($groupName) {
		'unassigned' => 'unassigned (not displayed)',
		$this::TEXT_GROUP => 'In text',
		default => $groupName,
	};
	?>
	<li class='title notselectable' <?= html::arrayToDataAttr(['media_group' => $groupName, 'drop_accept' => 'media', 'on_drop' => 'mml/updateMediaGroup', 'media-accept' => GroupPolicy::accept($groupInfo, $groupName)]) ?>>
		<h4><span><?= $e($label) ?></span><a class="ajax button transparent icononly small mediaGroupList<?= $listedGroup === $groupName ? ' is-current' : '' ?>" href="<?= $e($this->mediaViewHref((string) $groupName)) ?>" title="Show as list: settings, tags, order" aria-label="Show <?= $e($label) ?> as list"<?= $listedGroup === $groupName ? ' aria-current="true"' : '' ?>><i class="cmsIcon cmsIcon-list"></i></a><a class="ajax button transparent icononly small mediaGroupInfo" data-history="false" href="<?= $e($this->href . 'mml/groupInfo/?group=' . rawurlencode($groupName)) ?>" title="Allowed file types" aria-label="Allowed file types for <?= $e($label) ?>"><i class="cmsIcon cmsIcon-circle-info"></i></a></h4>
		<ul>
			<li class="upload" data-upload-many>
				<button type="button" class="mmlUploadButton" aria-label="Add files to <?= $e($label) ?>" title="Add files to <?= $e($label) ?>"><i class='cmsIcon cmsIcon-plus' aria-hidden="true"></i></button>
			</li>
			<?php foreach ($entries as $entry) {
				$media = $entry['media'];
				$node = $entry['node'];
				if (!\Systopic\System\Auth\ContentAccess::mayRead($media?->node ?? $node)) continue;
				// an alias stands for its original: the library speaks of that one
				$id = $entry['alias'] ? (int) $node->relationId('originalNode') : (int) $node->id;
				$filename = (string) ($media?->filename ?? '');
                $mediaLabel = trim((string) ($media?->label ?? '')) ?: ($filename !== '' ? $filename : 'Untitled file');
				$mime = (string) ($media?->mimetype ?? '');
				$type = (string) ($media?->type ?? '');
				?>
				<?php
				$face = $this->tileFace($media);
				$src = ($media !== null && ($entry['alias'] || !$face['mark'])) ? $this->thumbOf($media) : '';
				$svgOriginal = in_array($mime, ['image/svg+xml', 'image/svg'], true) && str_contains($src, '/var/original/');
				?>
				<li class="<?= !$entry['alias'] && $face['mark'] ? 'is-mark' : '' ?><?= $svgOriginal ? ' is-svg-original' : '' ?>" <?= html::arrayToDataAttr([
					'drag_type' => 'media', 'node_id' => $id, 'mml_node_id' => (int) $node->id,
					// without a medium these stay off, as in the legacy markup
					'media-extension' => GroupPolicy::extension($filename),
					'media-share-image' => GroupPolicy::shareImageAllowed($filename, $mime) ? '1' : '0',
                    'media_id' => $media?->id, 'type' => $media?->type, 'value' => $media?->label,
					'on_contextmenu' => 'mml/getMmlContextmenu',
				]) ?>>
					<?php if ($entry['alias']) { ?>
					<input type=file title="Replace file: <?= $e($mediaLabel) ?>" aria-label="Replace file: <?= $e($mediaLabel) ?>" accept="<?= $e(GroupPolicy::accept($groupInfo, $groupName)) ?>" data-on_change='upload/open'>
					<?php } ?>
					<?php if ($entry['alias']) {
						?>
						<a class='ajax' href='./?id=<?= (int) $entry['originalParentId'] ?>' title='Show original page: <?= $e($mediaLabel) ?>' aria-label='Show original page: <?= $e($mediaLabel) ?>'>
							<img alt='<?= $e($mediaLabel) ?>' src='<?= $e($src) ?>' data-broken='<?= $e($this->brokenIcon($media)) ?>'>
							<i class='cmsIcon cmsIcon-file-import'></i>
						</a>
					<?php } else { ?>
						<?php if (!$face['mark']) { ?>
						<img alt='<?= $e($mediaLabel) ?>' src='<?= $e($src) ?>' data-broken='<?= $e($this->brokenIcon($media)) ?>'>
						<?php } ?>
						<i class='cmsIcon cmsIcon-<?= $e($face['icon']) ?> thumbType'></i>
						<div class='thumbActions'>
							<div class='thumbTools'>
								<span class='thumbGrip' title='Drag'><span></span><span></span><span></span><span></span><span></span><span></span></span>
								<button type='button' class='thumbMenu' data-cms-action data-on_click='mml/getMmlContextmenu' title='Actions: <?= $e($mediaLabel) ?>' aria-label='Actions: <?= $e($mediaLabel) ?>' aria-haspopup='menu' onmousedown='event.stopPropagation()' onpointerdown='event.stopPropagation()'><i class='cmsIcon cmsIcon-ellipsis' aria-hidden='true'></i></button>
							</div>
							<div class='thumbButtons'>
								<a class='ajax' href='<?= $e($this->href . \Systopic\System\Media\Presentation::editorPath((int) $id, (string) ($media?->mimetype ?? ''), (string) ($media?->filename ?? ''), (string) ($media?->type ?? ''))) ?>' title='Edit: <?= $e($mediaLabel) ?>' aria-label='Edit: <?= $e($mediaLabel) ?>' onmousedown='event.stopPropagation()' onpointerdown='event.stopPropagation()'><i class='cmsIcon cmsIcon-pen'></i></a>
								<label title='Replace' onmousedown='event.stopPropagation()' onpointerdown='event.stopPropagation()'>
									<i class='cmsIcon cmsIcon-arrows-rotate'></i>
									<input type=file title="Replace file: <?= $e($mediaLabel) ?>" aria-label="Replace file: <?= $e($mediaLabel) ?>" accept="<?= $e(GroupPolicy::accept($groupInfo, $groupName)) ?>" data-on_change='upload/open'>
								</label>
							</div>
						</div>
					<?php } ?>
					<div class='sort h insertBefore' data-drop_accept='media' data-on_drop='mml/insertMediaBefore'></div>
					<div class='sort h insertAfter' data-drop_accept='media' data-on_drop='mml/insertMediaAfter'></div>
				</li>
			<?php } ?>
		</ul>
	</li>
<?php } ?>
</ul>
<p class="sharePickerEmpty">No suitable images in this page’s Media Library.</p>
