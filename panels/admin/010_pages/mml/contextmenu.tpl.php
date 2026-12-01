<?php
/**
 * The menu of a medium in the library — right click on the tile, or its
 * actions button (mml.tpl.php). Successor of lib/class/mml/item/contextmenu.tpl.php.
 *
 * Editing and clipboard actions, followed by the shared icon row for file access.
 * Actions are shared by the tile button, right click and a short touch.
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
        <a class="ajax" href="<?= $e(\Systopic\System\Media\Presentation::editorPath((int) $nodeId, (string) $media->mimetype, (string) $media->filename, (string) $media->type)) ?>">
            <i class="cmsIcon cmsIcon-pen"></i><span>Edit</span>
        </a>
    </li>
    <li>
        <button type="button" data-cms-action onclick="sys.pagesMedia.copy(<?= $tileId ?>)">
            <i class="cmsIcon cmsIcon-copy"></i><span>Copy to clipboard</span>
        </button>
    </li>
    <?php if ($mayWrite && !$isAlias) { ?>
    <li>
        <button type="button" data-cms-action data-on_click="mml/duplicateMedia?node_id=<?= (int) $nodeId ?>">
            <i class="cmsIcon cmsIcon-files"></i><span>Duplicate</span>
        </button>
    </li>
    <?php } ?>
    <?php if ($mayWrite) { ?>
    <li>
        <button type="button" data-cms-action onclick="sys.pagesMedia.replace(<?= $tileId ?>)">
            <i class="cmsIcon cmsIcon-arrows-rotate"></i><span>Replace</span>
        </button>
    </li>
    <?php } ?>
    <li class="seperator"></li>
    <li class="iconsonly">
        <ul>
            <li class="iconOnly">
                <a target="_blank" rel="noopener" href="<?= $e($original) ?>" title="Open original" aria-label="Open original">
                    <i class="cmsIcon cmsIcon-eye"></i>
                </a>
            </li>
            <li class="iconOnly">
                <a href="<?= $e($original) ?>" download title="Download" aria-label="Download">
                    <i class="cmsIcon cmsIcon-arrow-down-to-line"></i>
                </a>
            </li>
            <?php if ($mayWrite && !$isAlias) { ?>
            <li class="iconOnly" style="margin-left: auto;">
                <button type="button" data-cms-action class="put" title="Delete" aria-label="Delete"
                    data-confirm="<?= $e('Delete this file? ' . count(\Systopic\Cms\Queries\MediaUsage\MediaUsage::of($pages->scope, (int) $nodeId, (int) $media->id)) . ' page references found. Deleting may break these references.') ?>"
                    data-on_click="userConfirm" data-action="mml/deleteMedia?node_id=<?= $nodeId ?>&amp;media_id=<?= (int) $media->id ?>">
                    <i class="cmsIcon cmsIcon-trash"></i>
                </button>
            </li>
            <?php } ?>
        </ul>
    </li>
</ul>
