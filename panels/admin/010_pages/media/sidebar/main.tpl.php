<?php
/**
 * The sidebar of the Media Library list: the medium selected there, its
 * sections as folds (tags, permissions …). The markup is the page sidebar's,
 * so it looks and folds the same; the folds remember their state in the
 * browser (body.tpl.php, data-section).
 *
 * @var \Systopic\Cms\Panels\Root\Admin\Pages\Media\Sidebar\Panel $this
 */
$pageSidebar = $this->pageSidebar();
$collapsed = !empty($pageSidebar?->state->sidebarCollapsed);
$width = $collapsed ? 0 : ((int) ($pageSidebar?->state->sidebarWidth ?? 0) ?: 280);
$media = $this->selected;
$e = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$manage = [
	'tags' => ['admin/settings/tags/', 'Manage tags'],
	'permissions' => ['admin/access/content/', 'Manage content groups'],
];
?>
<aside class="cms mediaSidebar<?= $collapsed ? ' collapsed' : '' ?>" style="flex: 0 0 <?= $width ?>px" data-cols="1" data-items="1">
	<a class="sidebarFlag put ajax" href="<?= $e($this->href . 'toggleSidebar') ?>" draggable="false" title="<?= $collapsed ? 'Show sidebar' : 'Hide sidebar' ?>">
		<i class="cmsIcon cmsIcon-chevron-<?= $collapsed ? 'left' : 'right' ?>"></i>
	</a>
	<?php if (!$collapsed) { ?>
		<div class="flexContainer">
			<div class="scrollContainer">
				<?php if ($media === null) { ?>
					<p class="tagsHint mediaSidebarEmpty">Select a file in the list to see its details, tags and permissions.</p>
				<?php } else { ?>
					<div class="mediaSidebarHead">
						<b><?= $e(trim((string) $media->label) ?: (string) $media->filename) ?></b>
						<small><?= $e($media->filename) ?></small>
					</div>
					<div class="scrollContainerContent" data-node_id="<?= (int) $media->node->id ?>">
						<?php foreach ($this->sections() as $section) {
							$name = $section->name;
							?>
							<details class="sidebarSection" data-section="media-<?= $e($name) ?>" open>
								<summary>
									<span class="sidebarLabel"><?= $e($section->label) ?></span>
									<span class="sidebarTools">
										<?php if (isset($manage[$name])) { ?>
											<a class="ajax button transparent icononly small sidebarInfo" data-cms-open-sheet href="<?= http::$root . $manage[$name][0] ?>" title="<?= $manage[$name][1] ?>" aria-label="<?= $manage[$name][1] ?>"><i class="cmsIcon cmsIcon-pen"></i></a>
										<?php } ?>
										<i class="cmsIcon cmsIcon-chevron-down sidebarFold" aria-hidden="true"></i>
									</span>
								</summary>
								<div class="sidebarItem">
									<?php $this->withChild($name, 'main'); ?>
								</div>
							</details>
						<?php } ?>
					</div>
				<?php } ?>
			</div>
		</div>
		<div data-drag_type="none" data-on_draginit="draginitSidebarwidth"></div>
	<?php } ?>
</aside>
