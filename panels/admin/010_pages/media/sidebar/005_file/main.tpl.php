<?php
/**
 * The file facts of the selected medium — those of the file editor
 * (editor/file/facts.php: id, created, modified, format, mime type), with
 * the way to the original.
 *
 * @var \Systopic\Cms\Panels\Root\Admin\Pages\Media\Sidebar\Panel $this
 */

use Systopic\System\Tables\Medias\Media;

$row = $this->selected;
if ($row === null) {
	return;
}
$e = static fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$original = new Media($row);   // no format: the uploaded file
$isImageEditor = false;        // facts.php: show format and size of the original
include dirname(__DIR__, 3) . '/editor/file/facts.php';
if ($original->src !== '') { ?>
	<p class="mediaSidebarLinks">
		<a class="button small" href="<?= $e($original->src) ?>" target="_blank" rel="noopener"><i class="cmsIcon cmsIcon-eye" aria-hidden="true"></i>Open original</a>
		<a class="button small" href="<?= $e($original->src) ?>" download><i class="cmsIcon cmsIcon-download" aria-hidden="true"></i>Download</a>
	</p>
<?php }
