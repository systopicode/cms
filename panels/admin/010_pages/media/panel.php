<?php
declare(strict_types=1);

namespace Systopic\Cms\Panels\Root\Admin\Pages\Media;

use Systopic\Cms\Queries\SettingTree\SettingTree;
use Systopic\System\Panels\Root\Admin\Panel as CmsPanel;
use Systopic\System\Tables\Medias\Model as MediaRow;

/**
 * admin/pages/media — the Media Library of a page as a list, in main.
 *
 * Its own panel: the list (main.tpl.php), the head (controls.tpl.php), a
 * sidebar of its own for the medium selected in the list (sidebar/ — tags,
 * permissions; more media panels can join as folders there), and the
 * requests of all of it (`media/<action>`, `media/sidebar/<action>`).
 *
 * The address stays the page's: `admin/pages/?id=<page>&media=<group>`
 * (Pages\Panel::checkMediaView()). The pylon beside it - tree, library,
 * uploads - sends its requests relative to that address; under
 * admin/pages/media/ they would miss their panels. So Pages draws this
 * panel's views while the list is open (main, controls, sidebar), the way it
 * draws mml/ and upload/, and the requests here go to absolute addresses.
 */
class Panel extends CmsPanel {

	function getDefaultState() {
		return (object) ['selectedId' => 0]; // the media node chosen in the list
	}

	/** The pages panel: page, scope, library. */
	public function pages(): \Systopic\Cms\Panels\Root\Admin\Pages\Panel {
		return $this->parent;
	}

	/** The group on screen — NULL while main shows the preview. */
	public ?string $group {
		get => $this->pages()->mediaViewGroup();
	}

	/**
	 * The entries of the group that the user may see, in library order.
	 *
	 * @return list<array{node: \Systopic\System\Tables\Nodes\Model, media: ?MediaRow, alias: bool, originalParentId: ?int}>
	 */
	public function entries(): array {
		$group = $this->group;
		if ($group === null) {
			return [];
		}
		return array_values(array_filter(
			$this->pages()->library[$group] ?? [],
			static fn(array $entry): bool => \Systopic\System\Auth\ContentAccess::mayRead($entry['media']?->node ?? $entry['node']),
		));
	}

	/** The medium selected in the list — only one of the group on screen, and not an alias. */
	public ?MediaRow $selected {
		get {
			$id = (int) ($this->state->selectedId ?? 0);
			if ($id < 1) {
				return NULL;
			}
			foreach ($this->entries() as $entry) {
				if (!$entry['alias'] && (int) ($entry['media']?->node?->id ?? 0) === $id) {
					return $entry['media'];
				}
			}
			return NULL;
		}
	}

	/**
	 * The media settings a group shows: the top-level declarations visible
	 * there (admin/settings/media).
	 *
	 * @return list<\Systopic\Cms\Queries\SettingTree\Definition>
	 */
	public function settingsFor(string $group): array {
		$tree = SettingTree::load($this->pages()->scope, SettingTree::MEDIA);
		return array_values(array_filter($tree, static fn($definition): bool =>
			$definition->name !== NULL && $definition->isVisibleIn($group)
			&& in_array($definition->type, ['input', 'checkbox', 'select', 'group'], true)));
	}

	/** List and sidebar show something else: draw them again (through Pages, which hosts them). */
	public function redraw(bool $list = true): void {
		$pages = $this->pages();
		if ($list) {
			$pages->updateView('main');
		}
		$pages->updateView('sidebar');
		$this->child('sidebar')?->updateView('main');
	}
}
