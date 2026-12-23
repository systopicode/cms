<?php
/**
 * Another page in one of its views (default `teaser`): its own template
 * decides what it shows and links to its address.
 *
 * @var \Systopic\Cms\Blocks\BlockNode $this
 */
$pageId = $this->pageId();
$view = preg_replace('~[^a-zA-Z0-9_]~', '', (string) $this->prop('view', 'teaser')) ?: 'teaser';
?>
<div class="cms-page-teaser"<?= $this->attributes(['data-variant' => $this->prop('variant')]) ?>>
<?php
if ($pageId === null || !$this->route->withPage($pageId, null, $view)) {
    if (\Systopic\Cms\Pages\Fields\FieldOutput::editing()) {
        echo '<span class="cmsBlockEmptyField">' . ($pageId === null ? 'Choose a page' : 'The page has no view “' . htmlspecialchars($view) . '”') . '</span>';
    }
}
?>
</div>
