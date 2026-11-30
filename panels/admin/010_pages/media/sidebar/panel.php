<?php
declare(strict_types=1);

namespace Systopic\Cms\Panels\Root\Admin\Pages\Media\Sidebar;

use Systopic\System\Panels\Root\Admin\Panel as CmsPanel;
use Systopic\System\Tables\Medias\Model as MediaRow;

/**
 * admin/pages/media/sidebar — the properties of the medium selected in the
 * Media Library list.
 *
 * Its sections (the folds) are the folders below it, in folder order, and
 * share this class (`bequests`): file/, tags/, permissions/. A media panel of its
 * own (a format, an embed …) is one more folder with a main.tpl.php. No tabs
 * yet - with more sections they come the way the page sidebar has them.
 *
 * Width and collapsed are the page sidebar's (one sidebar on screen, one
 * width); the requests are this panel's (`media/sidebar/<action>`).
 */
class Panel extends CmsPanel {

	/** Sections share this class. */
	public bool $bequests = true;

	/** Section labels that are not just the name. */
	public const LABELS = [];

	/** The sidebar itself - from a section, too. */
	public function sidebar(): self {
		$panel = $this;
		while ($panel->parent instanceof self) {
			$panel = $panel->parent;
		}
		return $panel;
	}

	/** The list panel (media/). */
	public function media(): \Systopic\Cms\Panels\Root\Admin\Pages\Media\Panel {
		return $this->sidebar()->parent;
	}

	/** The pages panel: scope, page, the medium by node id. */
	public function pages(): \Systopic\Cms\Panels\Root\Admin\Pages\Panel {
		return $this->media()->pages();
	}

	/** The page sidebar: width and collapsed are shared, its tag and permission actions too. */
	public function pageSidebar(): ?\Systopic\System\Panels\PanelNode {
		return $this->pages()->child('sidebar');
	}

	/** The medium the sidebar is about. */
	public ?MediaRow $selected {
		get => $this->media()->selected;
	}

	public function onBuild() {
		parent::onBuild();
		if ($this->parent instanceof self) {
			$this->label = self::LABELS[$this->name] ?? $this->label;
		}
	}

	/**
	 * The folds, in folder order.
	 *
	 * @return list<self>
	 */
	public function sections(): array {
		$sections = [];
		for ($child = $this->sidebar()->firstChild; $child !== null; $child = $child->next) {
			$sections[] = $child;
		}
		return $sections;
	}
}
