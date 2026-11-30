<?php
declare(strict_types=1);

namespace Systopic\Cms\Panels\Root\Admin\Settings\Page;

use Systopic\System\Panels\Root\Admin\Settings\Panel as SettingsPanel;
use Systopic\Cms\Queries\SettingTree\Definition;
use Systopic\Cms\Queries\SettingTree\SettingTree;

/**
 * admin/settings/page — the declarations of page settings, as a tree.
 *
 * Node ids address everything: `?id=` is the declaration on screen (1 or none
 * is the root, which is the list of all), `data-id` on a row the one an
 * action works on.
 */
class Panel extends SettingsPanel {

	use \Systopic\Cms\Settings\Files\AdminWrites;

	public $icon = 'cmsIcon cmsIcon-duotone cmsIcon-files';

	/**
	 * Which declarations this panel edits — the page settings here, the
	 * media settings in admin/settings/media (a subclass that changes this
	 * and where a setting shows, nothing else).
	 */
	public string $nodeType = SettingTree::PAGE;

	public function __construct($name, $parent = NULL) {
		parent::__construct($name, $parent);
		$this->label = 'Page Settings';
	}

	/** The line under the title of the list. */
	public string $intro {
		get => 'Create fields for the Settings area in Pages. Groups keep related fields together. Your templates decide how these values affect the website.';
	}

	/**
	 * Where a top-level setting can show: name => label. Page settings show
	 * per template.
	 *
	 * @return array<string, string>
	 */
	public function visibilityChoices(): array {
		$choices = [];
		foreach ((array) \template::getAll() as $name => $template) {
			$choices[(string) $name] = trim(str_replace(['_', '-'], ' ', (string) ($template->name ?? $name)));
		}
		return $choices;
	}

	/**
	 * The kinds of media a setting can be limited to: kind => label. Page
	 * settings have none (the section is left out); media settings do.
	 *
	 * @return array<string, string>
	 */
	public function kindChoices(): array {
		return [];
	}

	/** Words for the visibility section of the edit lightbox. */
	public array $visibilityWords {
		get => [
			'title' => 'Template visibility',
			'all' => 'All templates', 'allHint' => 'Show this setting in every template.',
			'some' => 'Selected templates', 'someHint' => 'Choose the templates below.',
			'default' => 'Used when a page has no value of its own.',
			'delete' => 'Delete this setting, its fields and all values saved on pages?',
			'preview' => 'Preview in Pages',
		];
	}

	/**
	 * What the settings file has to say: the last reconcile, names asked for
	 * without a declaration (Settings\Files\Note). NULL: nothing.
	 *
	 * @return array<string, mixed>|null
	 */
	public ?array $fileNote {
		get {
			try {
				return \Systopic\Cms\Settings\Files\Note::forTree($this->scope, $this->nodeType);
			} catch (\Throwable $error) {
				error_log('[settings-files] note: ' . $error->getMessage());
				return NULL;
			}
		}
	}

	/** The declaration on screen — NULL at the root. */
	public ?Definition $selected {
		get {
			// The edit and delete lightboxes share ?id= with this list. The
			// list keeps showing the parent of the row that was opened.
			if (in_array($this->childSelected?->name, ['edit', 'delete'], true)) {
				$edited = SettingTree::byNodeId($this->scope, (int) \http::get('id'), $this->nodeType);
				return $edited?->parent;
			}
			return ($id = (int) \http::get('id', 1)) > 1 ? SettingTree::byNodeId($this->scope, $id, $this->nodeType) : NULL;
		}
	}

	/** @var list<Definition> the rows below the selected one, or the topmost level */
	public array $rows {
		get => $this->selected?->options ?? SettingTree::load($this->scope, $this->nodeType);
	}

	/** The declaration of the row an action came from. */
	public ?Definition $definition {
		get => ($id = (int) \http::dataset('id')) > 1 ? SettingTree::byNodeId($this->scope, $id, $this->nodeType) : NULL;
	}

	function getDefaultState() {
		return (object) [
					'id' => NULL,
					'childSelected' => NULL,
					'pylonWidth' => 250,
					'openFolds' => [],
		];
	}
}
