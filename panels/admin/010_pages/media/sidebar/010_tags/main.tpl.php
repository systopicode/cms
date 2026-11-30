<?php
/**
 * The tags of the selected medium — every group, a click toggles. The tag
 * component of the page sidebar, aimed at the media node.
 *
 * @var \Systopic\Cms\Panels\Root\Admin\Pages\Media\Sidebar\Panel $this
 */

use Systopic\System\Queries\TagGroups\TagGroups;
use Systopic\System\Queries\TagGroups\TagGroupsPanel;
use Systopic\System\Queries\TagLinks\TagLinks;

$media = $this->selected;
$pages = $this->pages();
if ($media === null || $pages->page === null) {
	return;
}
$scope = $pages->scope;
$nodeId = (int) $media->node->id;
$groups = TagGroups::load($scope);
if (!$groups) {
	echo '<p class="tagsHint">No tag groups configured.</p>';
	return;
}
echo TagGroupsPanel::forPage(
	$groups,
	$nodeId,
	TagLinks::tagIdsOf($scope, $nodeId),
	TagGroups::relatedNodes($scope, (string) $pages->page->language),
	$this->sidebar()->href,      // media/sidebar/addTagTo_page …, absolute
	$pages->href . '?id=',
);
