<?php
/**
 * admin/pages/media — the requests of the Media Library list.
 *
 *   selectMedia         a row was chosen: the sidebar shows that medium
 *   moveMedia           ↑ / ↓ within the group
 *   updateMediaValue    a text, number or switch setting of a medium
 *   updateMediaSelect   a choice setting of a medium
 *
 * Dragging a row uses the drop targets of the pylon library (mml/).
 *
 * @var \Systopic\Cms\Panels\Root\Admin\Pages\Media\Panel $this
 */

use Systopic\Cms\Pages\PageAccess;
use Systopic\Cms\Queries\SettingTree\SettingTree;
use Systopic\Cms\Settings\NodeSettings;
use Systopic\System\Tables\Medias\Operator as MediaOperator;

$pages = $this->pages();

/** The media of a group below a page that people see — trashed ones keep their number, but are no place. */
$visibleGroup = static fn(int $parentId, string $group): array => array_values(array_filter(
	MediaOperator::groupOf($pages->scope, $parentId, $group),
	static fn($m): bool => !$m->node?->isTrashed,
));

switch ($this->action) {
	case 'selectMedia':
		$media = $pages->mediaOfNode((int) http::dataset('node_id'));
		$this->state->selectedId = $media === NULL ? 0 : (int) $media->node->id;
		$this->redraw();
		break;

	case 'moveMedia':
		$media = $pages->mediaOfNode((int) http::dataset('node_id'));
		$direction = (int) http::dataset('direction') < 0 ? -1 : 1;
		$parentId = (int) ($media?->node?->relationId('parentNode') ?? 0);
		if ($media === NULL || $parentId <= 0 || PageAccess::refuses($media->node)) {
			break;
		}
		$group = (string) $media->group;
		$siblings = $visibleGroup($parentId, $group);
		$ownId = (int) $media->node->id;
		$at = NULL;
		foreach ($siblings as $i => $sibling) {
			if ((int) $sibling->relationId('node') === $ownId) {
				$at = $i;
			}
		}
		$neighbour = $at === NULL ? NULL : ($siblings[$at + $direction] ?? NULL);
		if ($neighbour === NULL) {
			break;
		}
		$neighbourId = (int) $neighbour->relationId('node');
		$rows = MediaOperator::placed(
			$pages->scope, $media, $parentId, $group,
			$direction < 0 ? $neighbourId : NULL,
			$direction > 0 ? $neighbourId : NULL,
		);
		MediaOperator::touch($media, $pages->userId());
		$uow = $pages->uow();
		foreach ([...$rows, $media] as $row) {
			$uow->persist($row);
		}
		$uow->commit();
		$pages->updateView('mml');
		$pages->updateView('main');
		break;

	case 'updateMediaValue':
	case 'updateMediaSelect':
		$media = $pages->mediaOfNode((int) http::dataset('node_id'));
		$setting = SettingTree::byNodeId($pages->scope, (int) http::dataset('setting_node_id'), SettingTree::MEDIA);
		if ($media === NULL || $setting === NULL) {
			message::error('This setting is not available. Reload the page and try again.');
			break;
		}
		if (PageAccess::refuses($media->node)) {
			break;
		}
		try {
			if ($this->action === 'updateMediaSelect') {
				NodeSettings::choose($pages->scope, (int) $media->node->id, $setting, (int) http::values('item_node_id'));
			} else {
				NodeSettings::store($pages->scope, (int) $media->node->id, $setting, http::values('value'));
			}
		} catch (\InvalidArgumentException $error) {
			message::error($error->getMessage());
			break;
		}
		// The field shows what was typed: no redraw — except for the poster,
		// the first medium of its group. What it sets is the placeholder of
		// every other row (Gallery). The fields carry data-focus-id, so the
		// focus stays where it went.
		$first = $visibleGroup((int) ($media->node->relationId('parentNode') ?? 0), (string) $media->group)[0] ?? NULL;
		if ($first !== NULL && (int) $first->relationId('node') === (int) $media->node->id) {
			$pages->updateView('main');
		}
		break;
}
