<?php
/**
 * The media library of admin/pages — order, groups, moving, deleting.
 *
 * Dispatch only: the medium comes from the page panel (`mediaOfNode()`), the
 * rows from `Tables\Medias\Operator`, deleting from `Tables\Medias\Removal`.
 *
 * Dropped with the ORM round: `moveMediaAliasToPage` (it returned before its
 * own code — the drop target stays and does nothing, as before) and
 * `loadAllMMLAttatchments` (empty).
 *
 * @var \Systopic\Cms\Panels\Root\Admin\Pages\Mml\Panel|\Systopic\System\Panels\PanelNode $this
 */

use Systopic\System\Media\GroupPolicy;
use Systopic\Cms\Pages\PageAccess;
use Systopic\System\Tables\Medias\Operator as MediaOperator;
use Systopic\System\Tables\Medias\Removal as MediaRemoval;
use Systopic\System\Tables\Medias\Duplicate as MediaDuplicate;

/** @var \Systopic\Cms\Panels\Root\Admin\Pages\Panel $pages */
$pages = $this->parent;

/** Save what an operator returned, stamp the medium, redraw library and preview. */
$save = static function (array $rows, ?\Systopic\System\Tables\Medias\Model $media) use ($pages): void {
	if ($media !== NULL) {
		MediaOperator::touch($media, $pages->userId());
		$rows[] = $media;
	}
	$uow = $pages->uow();
	foreach ($rows as $row) {
		$uow->persist($row);
	}
	$uow->commit();
	$pages->updateView('mml');
	$pages->updateView('main');
};

switch ($this->action) {
	case 'updateMediaGroup':     // dropped on a group title: to the end of it
	case 'insertMediaBefore':    // dropped on the left edge of another medium
	case 'insertMediaAfter':     // … on its right edge
		$draggedId = (int) http::dragdata('node_id');
		$sourceTileId = (int) http::dragdata('mml_node_id');
		$media = $pages->mediaOfNode($draggedId);
		$libraryPage = (int) http::dataset('node_parent_node_id');
		// An alias carries the original's reference for insertion in the
		// editor. Sorting it must never relocate that original.
		if ($media === NULL || ($sourceTileId > 0 && $sourceTileId !== $draggedId)
			|| ($libraryPage > 0 && $media->node?->relationId('parentNode') !== $libraryPage)) {
			break;
		}
		$targetNode = (int) http::dataset('node_id');
		// Onto the same medium: not a place, and not a new parent.
		if ($targetNode > 0 && $targetNode === $draggedId) {
			break;
		}
		$target = $this->action === 'updateMediaGroup' ? NULL : $pages->mediaOfNode($targetNode);
		$targetTileId = (int) http::dataset('mml_node_id');
		if ($this->action !== 'updateMediaGroup' && ($target === NULL || ($targetTileId > 0 && $targetTileId !== $targetNode))) {
			break;
		}
		// parent and group of the drop: the target medium's, else the dataset's, else the page on screen
		$parentId = (int) ($target?->node?->relationId('parentNode') ?? http::dataset('node_parent_node_id') ?: ($pages->state->id ?? 0));
		$group = (string) ($target?->group ?? http::dataset('media_group') ?: 'main');
		if ($parentId <= 0 || ($libraryPage > 0 && $parentId !== $libraryPage) || PageAccess::refuses($media->node, $pages->nodeFor($parentId))) {
			$pages->updateView('mml');
			break;
		}
		$sameGroup = $target !== NULL
			&& (int) $media->node?->relationId('parentNode') === $parentId
			&& (string) $media->group === $group;
		if (!$sameGroup && ($error = GroupPolicy::error($pages->mediaGroups, $group, (string) $media->filename))) {
			message::error($error);
			$pages->updateView('mml');
			break;
		}
		$rows = MediaOperator::placed(
			$pages->scope, $media, $parentId, $group,
			$this->action === 'insertMediaBefore' ? $targetNode : NULL,
			$this->action === 'insertMediaAfter' ? $targetNode : NULL,
		);
		$save($rows, $media);
		break;

	case 'moveMediaToPage':      // dropped on a page in the tree: to the end of its group
		$media = $pages->mediaOfNode((int) http::dragdata('node_id'));
		$pageId = (int) http::dataset('node_id');
		if ($media === NULL || $pageId <= 0) {
			break;
		}
		if (PageAccess::refuses($media->node, $pages->nodeFor($pageId))) {
			$pages->updateView('mml');
			break;
		}
		if ($error = GroupPolicy::error($pages->mediaGroups, (string) ($media->group ?: 'main'), (string) $media->filename)) {
			message::error($error);
			break;
		}
		$save(MediaOperator::placed($pages->scope, $media, $pageId, (string) ($media->group ?: 'main')), $media);
		$pages->updateView('tree');
		break;

	case 'deleteMedia':
		$media = $pages->mediaOfNode((int) http::get('node_id'));
		if ($media !== NULL && !PageAccess::refuses($media->node)) {
			MediaRemoval::remove($pages->scope, $media);
		}
		client::callFunction('closeAllMenus');
		$pages->updateView('mml');
		$pages->updateView('main');
		break;

	case 'duplicateMedia':       // a 1:1 copy, right after the medium (Tables\Medias\Duplicate)
		$media = $pages->mediaOfNode((int) http::get('node_id'));
		$parentId = (int) ($media?->node?->relationId('parentNode') ?? 0);
		client::callFunction('closeAllMenus');
		if ($media === NULL || $parentId < 1 || PageAccess::refuses($media->node, $pages->nodeFor($parentId))) {
			break;
		}
		MediaDuplicate::of($pages->scope, $media, $pages->userId());
		$pages->updateView('mml');
		$pages->updateView('main');
		break;

	case 'getMmlContextmenu':
		$nodeId = (int) http::dataset('node_id');
		$media = $pages->mediaOfNode($nodeId);
		if ($media !== NULL) {
			ob_start();
			include __DIR__ . '/contextmenu.tpl.php';
			client::contextmenu((string) ob_get_clean());
		}
		break;

	case 'loadMMLAttatchments':
		$pages->updateView('mml');
		$pages->updateView('main');
		client::callFunction('closeAllMenus');
		break;

	case 'updateFooterHeight':
		$height = (int) http::put()->height;
		if ($height >= 60) {
			$pages->state->pylonFooterHeight = $height;
		}
		break;
}
