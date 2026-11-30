<?php
/**
 * admin/pages/media/sidebar — the requests of the media sidebar.
 *
 * Tags and permissions are the page sidebar's code, aimed at the selected
 * medium: the tag actions run on the page sidebar (as in the file editor,
 * `$cmsMediaTagsOnly`), the permission actions with `$permissionNode`.
 *
 * @var \Systopic\Cms\Panels\Root\Admin\Pages\Media\Sidebar\Panel $this
 */

$sidebar = $this->sidebar();
$pages = $this->pages();
$redraw = static function () use ($sidebar, $pages): void {
	$sidebar->updateView('main');
	$pages->updateView('sidebar');
};

switch ($this->action) {
	case 'toggleSidebar':
		$pageSidebar = $this->pageSidebar();
		if ($pageSidebar !== null) {
			$pageSidebar->state->sidebarCollapsed = empty($pageSidebar->state->sidebarCollapsed);
		}
		$redraw();
		break;

	case 'addTag':
	case 'addTagTo_page':
	case 'removeTagFrom_page':
		$pageSidebar = $this->pageSidebar();
		if ($pageSidebar === null || $this->selected === null) {
			break;
		}
		$pageSidebar->action = $this->action;
		(function () {
			$cmsMediaTagsOnly = true;
			include dirname(__DIR__, 2) . '/sidebar/actions.tags.php';
		})->call($pageSidebar);
		$redraw();
		break;

	case 'aclInherit':
	case 'aclToggle':
		$permissionNode = $this->selected?->node;
		if ($permissionNode === null) {
			break;
		}
		$permissionScope = $pages->scope;
		$permissionView = 'main';
		(function () use ($permissionNode, $permissionScope, $permissionView) {
			include dirname(__DIR__, 2) . '/sidebar/actions.permissions.php';
		})->call($sidebar);
		$redraw();
		break;
}
