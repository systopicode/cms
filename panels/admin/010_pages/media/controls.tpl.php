<?php
/**
 * The head of the Media Library list: the page as the last crumb, then
 * `Media Library › [group ▾]` and the way back to the preview.
 *
 * @var \Systopic\Cms\Panels\Root\Admin\Pages\Media\Panel $this
 */
$pages = $this->pages();
$page = $pages->page;
$mediaGroup = $this->group;
if ($page === null || $mediaGroup === null) {
	return;
}
$e = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES);
$crumbs = [$page];
for ($walker = $page->parent; $walker && count($crumbs) < 10; $walker = $walker->parent) {
	array_unshift($crumbs, $walker);
}
// absolute: the preview of a page is Pages, whatever address this head is drawn under
$pageHref = static fn(int $id): string => $pages->href . '?id=' . $id;
?>
<div class="pageHead">
	<nav class="crumbs">
		<?php foreach ($crumbs as $crumb) { ?>
			<a class="ajax" href="<?= $e($pageHref((int) $crumb->id)) ?>"><?= $crumb->label->plain ?></a>
			<i class="cmsIcon cmsIcon-chevron-right"></i>
		<?php } ?>
	</nav>
	<div class="pageTitleRow mediaViewTitle">
		<h1 class="pageTitle">Media Library</h1>
		<i class="cmsIcon cmsIcon-chevron-right" aria-hidden="true"></i>
		<div class="splitApply mediaGroupSwitch">
			<button type="button" class="splitApplyMenu" aria-expanded="false" aria-label="Media group: <?= $e($pages->mediaGroupLabel($mediaGroup)) ?>">
				<span><?= $e($pages->mediaGroupLabel($mediaGroup)) ?></span>
				<i class="cmsIcon cmsIcon-chevron-down"></i>
			</button>
			<div class="splitApplyList" hidden>
				<?php foreach ($pages->library as $groupName => $entries) { ?>
					<a class="ajax<?= $groupName === $mediaGroup ? ' is-current' : '' ?>" href="<?= $e($pages->mediaViewHref((string) $groupName)) ?>">
						<span><?= $e($pages->mediaGroupLabel((string) $groupName)) ?></span>
						<small><?= count($entries) ?></small>
					</a>
				<?php } ?>
			</div>
		</div>
		<a class="ajax button transparent icononly mediaViewClose" href="<?= $e($pageHref((int) $page->id)) ?>" title="Back to the page preview" aria-label="Back to the page preview"><i class="cmsIcon cmsIcon-xmark-large"></i></a>
	</div>
</div>
