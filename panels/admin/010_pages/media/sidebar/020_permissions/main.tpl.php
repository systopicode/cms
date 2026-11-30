<?php
/**
 * Who may see the selected medium — the permission component of the page
 * sidebar, for a file ("Use page permissions").
 *
 * @var \Systopic\Cms\Panels\Root\Admin\Pages\Media\Sidebar\Panel $this
 */
$permissionNode = $this->selected?->node;
if ($permissionNode === null) {
	return;
}
$permissionScope = $this->pages()->scope;
$permissionAction = $this->sidebar()->href;   // media/sidebar/aclInherit …, absolute
$permissionQuery = '';
$permissionEntity = 'file';
include dirname(__DIR__, 3) . '/sidebar/010_content/040_permissions/main.tpl.php';
