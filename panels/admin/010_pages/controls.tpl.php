<?php
/**
 * Language switch, page title, preview width.
 *
 * @var \Systopic\Cms\Panels\Root\Admin\Pages\Panel $this
 */
use Systopic\Cms\Tables\Pages\Languages;
use Systopic\Cms\Pages\PreviewWidths;

if (!$this->inPath()) return;

if (($this->state->id ?? null) === null) {
	echo '<!-- controls: no page selected -->';
	return;
}
// ?media=<group>: the head of the Media Library list — panel media/.
if ($this->mediaView() !== null) {
	$this->withChild('media', 'controls');
	return;
}
$page = $this->page;
$crumbs = [];
$walker = $page?->parent;
while ($walker && count($crumbs) < 10) {
	array_unshift($crumbs, $walker);
	$walker = $walker->parent;
}
$title = $page?->label->plain ?? '';
['desktop' => $desktopWidth, 'tablet' => $tabletWidth, 'mobile' => $mobileWidth] = PreviewWidths::of(fs::$siteRoot . 'css');
?>
<div class="pageHead">
	<?php if ($page) { ?>
		<nav class="crumbs"<?= $crumbs === [] ? ' aria-hidden="true"' : '' ?>>
			<?php foreach ($crumbs as $crumb) { ?>
				<a class="ajax" href="./?id=<?= (int) $crumb->id ?>"><?= $crumb->label->plain ?></a>
				<i class="cmsIcon cmsIcon-chevron-right"></i>
			<?php } ?>
		</nav>
        <div class="pageTitleRow">
			<h1 class="pageTitle" contenteditable="false" data-on_blur="updateLabel"><?= $title !== '' ? $title : '- - - -' ?></h1>
			<?php if (\Systopic\Cms\Pages\PageAccess::mayEdit($page)) { ?>
				<button type="button" class="pageTitleEdit" data-page-title-edit title="Edit or confirm title" aria-label="Edit or confirm title"><i class="cmsIcon cmsIcon-pen"></i><i class="cmsIcon cmsIcon-check pencilConfirm"></i></button>
			<?php } else { ?>
				<i class="cmsIcon cmsIcon-lock pageTitleLock" title="Read only: you may not change this page"></i>
			<?php } ?>
            <?php if ($page->row && !$page->node->isTrashed && method_exists(\Systopic\Signage\Gui\PageLinks::class, 'header')) {
                echo \Systopic\Signage\Gui\PageLinks::header(\Systopic\Signage\Gui\PageLinks::index($this->scope)[(int) $page->id] ?? []);
            } ?>
            <?php if ($page->isAlias) { ?>
                <button type="button" class="button transparent icononly cmsRelationNotice alias" data-on_click="sidebar/showRelations" title="Alias: open original and connections" aria-label="Alias: open original and connections"><i class="cmsIcon cmsIcon-file-import"></i></button>
            <?php } ?>
            <?php if ((int) $page->node->relationId('redirectNode') > 1) { ?>
                <button type="button" class="button transparent icononly cmsRelationNotice redirect" data-on_click="sidebar/showRelations" title="Redirect: open target and connections" aria-label="Redirect: open target and connections"><i class="cmsIcon cmsIcon-route"></i></button>
            <?php } ?>

		</div>
	<?php } else { ?>
		<h1>Pages</h1>
	<?php } ?>
</div>
<?php
$flag = static fn(array $language, string $key): string => \Systopic\System\Settings\LanguageFlags::html(trim((string) ($language['code'] ?? '')) ?: $key);
$current = Languages::activated()[$this->state->lang] ?? null;
?>
<div class="cmsPageTools">
	<button type="button" class="button transparent icononly cmsMobileOnly" data-cms-window="media" aria-label="Media Library" title="Media Library"><i class="cmsIcon cmsIcon-photo-film"></i></button>
	<button type="button" class="button transparent icononly cmsMobileOnly" data-cms-properties aria-label="Properties" title="Properties"><i class="cmsIcon cmsIcon-sliders"></i></button>
	<div class="splitApply cmsPageMore">
	<button type="button" class="button transparent icononly cmsMobileOnly" data-cms-page-more aria-label="More page tools" aria-controls="cmsPageToolsMenu" aria-expanded="false" title="More page tools"><i class="cmsIcon cmsIcon-ellipsis"></i></button>
	<div id="cmsPageToolsMenu" class="cmsPageToolsMenu" role="group" aria-label="Page tools">
<div class="leftAlign">
	<div class="splitApply langSwitch">
		<button type="button" class="splitApplyMenu" aria-expanded="false" aria-label="<?= htmlspecialchars((string) ($current['label'] ?? 'Language'), ENT_QUOTES) ?>">
			<?php if ($current) { echo $flag($current, (string) $this->state->lang); } ?>
			<span><?= strtoupper((string) $this->state->lang) ?></span>
			<i class="cmsIcon cmsIcon-chevron-down"></i>
		</button>
		<div class="splitApplyList langMenu" hidden>
			<?php foreach (Languages::activated() as $languageIso => $languageSetting) { ?>
				<a class="ajax<?= $this->state->lang === $languageIso ? ' is-current' : '' ?>" href="./?lang=<?= htmlspecialchars((string) $languageIso, ENT_QUOTES) ?>">
					<?= $flag($languageSetting, (string) $languageIso) ?>
					<span><?= htmlspecialchars((string) $languageSetting['label'], ENT_QUOTES) ?></span>
				</a>
			<?php } ?>
		</div>
	</div>
</div>

<?php if ($desktopWidth) { ?>
<style>body{--cms-desktop-width:<?= (int) $desktopWidth ?>px;<?= $tabletWidth ? '--cms-tablet-width:' . (int) $tabletWidth . 'px;' : '' ?><?= $mobileWidth ? '--cms-mobile-width:' . (int) $mobileWidth . 'px;' : '' ?>}</style>
<div class="deviceSwitch" role="group" aria-label="Preview width">
	<button type="button" data-cms-device="fit" title="Fit: the width there is"><i class="cmsIcon cmsIcon-arrows-left-right-to-line"></i></button>
	<button type="button" data-cms-device="desktop" title="Desktop (from <?= (int) $desktopWidth ?>px)"><i class="cmsIcon cmsIcon-desktop"></i></button>
	<?php if ($tabletWidth) { ?>
		<button type="button" data-cms-device="tablet" title="Tablet (<?= (int) $tabletWidth ?>px)"><i class="cmsIcon cmsIcon-tablet-screen-button"></i></button>
	<?php } ?>
	<?php if ($mobileWidth) { ?>
		<button type="button" data-cms-device="mobile" title="Mobile (<?= (int) $mobileWidth ?>px)"><i class="cmsIcon cmsIcon-mobile-screen-button"></i></button>
	<?php } ?>
</div>
<?php } ?>

	</div>
</div>
</div>
