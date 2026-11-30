<?php
declare(strict_types=1);

namespace Systopic\Cms\Panels\Root\Admin\Settings\Media;

use Systopic\Cms\Panels\Root\Admin\Settings\Page\Panel as PageSettingsPanel;
use Systopic\Cms\Queries\SettingTree\SettingTree;

// The panel builder includes panel.php files with include_once, so this is
// the same file it loads for admin/settings/page — whichever comes first.
require_once dirname(__DIR__) . '/010_page/panel.php';

/**
 * admin/settings/media — the declarations of media settings, as a tree.
 *
 * The page settings list with another tree (node type `mediaSetting`): the
 * templates, actions and lightboxes are those of admin/settings/page. What
 * differs is where a setting shows — per media group instead of per template
 * — and the words. The values are stored per media node and edited in the
 * Media Library view of Pages (`?id=<page>&media=<group>`).
 */
class Panel extends PageSettingsPanel {

	public $icon = 'cmsIcon cmsIcon-photo-film';

	public string $nodeType = SettingTree::MEDIA;

	public function __construct($name, $parent = NULL) {
		parent::__construct($name, $parent);
		$this->label = 'Media Settings';
	}

	public string $intro {
		get => 'Create fields that every medium can carry, such as how long a picture stays in a gallery. Choose the media groups a field shows in. Your templates decide what the values do.';
	}

	/**
	 * Media settings show per media group: `packages.cms.media.groups`.
	 *
	 * @return array<string, string>
	 */
	public function visibilityChoices(): array {
		$choices = [];
		foreach (self::mediaGroups() as $name => $info) {
			$choices[(string) $name] = (string) ($info['label'] ?? $name);
		}
		return $choices;
	}

	/**
	 * A media setting can be for pictures or films only: a picture's
	 * duration means nothing to a video, its play time nothing to a picture.
	 * Kinds as `Systopic\Cms\Media\Gallery::kindOf()` names them.
	 *
	 * @return array<string, string>
	 */
	public function kindChoices(): array {
		return ['image' => 'Images', 'video' => 'Videos'];
	}

	public array $visibilityWords {
		get => [
			'title' => 'Media groups',
			'all' => 'All groups', 'allHint' => 'Show this setting for every medium.',
			'some' => 'Selected groups', 'someHint' => 'Choose the media groups below.',
			'default' => 'Used when a medium has no value of its own.',
			'delete' => 'Delete this setting, its fields and all values saved on media?',
			'preview' => 'Preview in the Media Library',
		];
	}

	/** @return array<string, array<string, mixed>> the media groups of the project */
	public static function mediaGroups(): array {
		$configured = \Systopic\System\Config\Config::current()?->package('cms')['media']['groups'] ?? NULL;
		return is_array($configured) ? $configured : [];
	}
}
