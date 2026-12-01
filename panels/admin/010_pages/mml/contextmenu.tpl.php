<?php
/**
 * The menu of a medium in the library — right click on the tile, or its
 * burger button (mml.tpl.php). Successor of lib/class/mml/item/contextmenu.tpl.php.
 *
 *   Copy        to the clipboard of the page editor: paste into a text
 *               (HTMLeditor context menu "Paste media") - panel.js, sys.pagesMedia
 *   Duplicate   a 1:1 copy right after it (mml/duplicateMedia)
 *   Edit        the file editor, as the pen on the tile
 *   Replace     the file dialog of the tile's own replace input
 *   then: original, download, delete
 *
 * @var int                                       $nodeId the media node (an alias: its original)
 * @var \Systopic\System\Tables\Medias\Model      $media
 * @var \Systopic\Cms\Panels\Root\Admin\Pages\Panel $pages
 */
$original = http::$root . 'var/original/' . \Systopic\System\Tables\Medias\Files::idPath((int) $media->id) . $media->filename;
$e = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES);
// the tile the menu belongs to: an alias tile names the original as node_id
$tileId = (int) http::dataset('mml_node_id') ?: (int) $nodeId;
$isAlias = $tileId !== (int) $nodeId;
$mayWrite = \Systopic\Cms\Pages\PageAccess::mayWrite($media->node);
?>
<ul class="contextmenu mediaContextMenu">
    <li>
	<button type="button" data-cms-action onclick="sys.pagesMedia.copy(<?= $tileId ?>)">
	    <i class="cmsIcon cmsIcon-copy"></i>
	    <span>Copy to clipboard</span>
	</button>
    </li>
    <?php if ($mayWrite && !$isAlias) { ?>
    <li>
	<button type="button" data-cms-action data-on_click="mml/duplicateMedia?node_id=<?= (int) $nodeId ?>">
	    <i class="cmsIcon cmsIcon-files"></i>
	    <span>Duplicate</span>
	</button>
    </li>
    <?php } ?>
    <li>
	<a class="ajax" href="<?= $e(\Systopic\System\Media\Presentation::editorPath((int) $nodeId, (string) $media->mimetype, (string) $media->filename, (string) $media->type)) ?>">
	    <i class="cmsIcon cmsIcon-pen"></i>
	    <span>Edit</span>
	</a>
    </li>
    <?php if ($mayWrite) { ?>
    <li>
	<button type="button" data-cms-action onclick="sys.pagesMedia.replace(<?= $tileId ?>)">
	    <i class="cmsIcon cmsIcon-arrows-rotate"></i>
	    <span>Replace…</span>
	</button>
    </li>
    <?php } ?>
    <li class="seperator"></li>
    <li class="iconsonly">
	<ul>
	    <li title="Show Original" class="iconOnly">
		<a target="_blank" href="<?= $e($original) ?>" aria-label="Show Original">
		    <i class="cmsIcon cmsIcon-eye"></i>
		</a>
	    </li>
	    <li title="Download Original" class="iconOnly">
		<a href="<?= $e($original) ?>" target='_self' download="" aria-label="Download Original">
		    <i class="cmsIcon cmsIcon-arrow-down-to-line"></i>
		</a>
	    </li>
	    <?php if ($mayWrite) { ?>
	    <li title="Delete" class="iconOnly" style="margin-left: auto;">
		<button type="button" data-cms-action class="put" aria-label="Delete" data-confirm="<?= htmlspecialchars('Delete this file? ' . count(\Systopic\Cms\Queries\MediaUsage\MediaUsage::of($pages->scope, (int) $nodeId, (int) $media->id)) . ' page references found. Deleting may break these references.', ENT_QUOTES) ?>" data-on_click='userConfirm' data-action="mml/deleteMedia?node_id=<?= $nodeId ?>&media_id=<?= (int) $media->id ?>">
		    <i class="cmsIcon cmsIcon-trash"></i>
		</button>
	    </li>
	    <?php } ?>
	</ul>
    </li>
</ul>
