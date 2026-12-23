<?php
/**
 * The outline of the page's sections, layouts and blocks: choose one (its
 * settings are in Element), order it, move it in and out of containers,
 * add new ones. Concept: cms/docs/content-structure.concept.md.
 *
 * A new entry goes into the chosen container, after the chosen block, or
 * at the end of the page.
 *
 * @var \Systopic\Cms\Panels\Root\Admin\Pages\Sidebar\Panel $this
 */

use Systopic\Cms\Blocks\BlockItem;
use Systopic\Cms\Blocks\Definitions;

$tree = $this->blockTree();
if ($tree === null) {
	return;
}
$selected = $this->selectedBlock();
$mayArrange = $this->mayArrange();
$e = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

$renderItems = function (array $items) use (&$renderItems, $selected, $e): void {
	echo '<ul class="cmsLayoutOutline">';
	foreach ($items as $item) {
		/** @var BlockItem $item */
		$classes = ['cmsLayoutItem', 'kind-' . $item->kind];
		if ($item === $selected) $classes[] = 'selected';
		if ($item->isHidden) $classes[] = 'hidden';
		$what = $item->definition?->label ?? ('Unknown: ' . $item->template);
		$meta = $what . ($item->name !== null ? ' · #' . $item->name : '');
		?>
		<li class="<?= $e(implode(' ', $classes)) ?>" data-block_id="<?= $item->id ?>">
			<button type="button" class="quietAction cmsLayoutSelect" data-on_click="sidebar/layoutSelect" data-block_id="<?= $item->id ?>" aria-pressed="<?= $item === $selected ? 'true' : 'false' ?>" data-focus-id="layout-item-<?= $item->id ?>">
				<i class="cmsIcon cmsIcon-<?= $e($item->definition?->icon ?? 'square') ?>" aria-hidden="true"></i>
				<span class="cmsLayoutTitle"><?= $e($item->title) ?><small><?= $e($meta) ?></small></span>
				<?php if ($item->isHidden) { ?><i class="cmsIcon cmsIcon-eye-slash" title="Hidden" aria-label="Hidden"></i><?php } ?>
			</button>
			<?php if ($item->children !== []) $renderItems($item->children); ?>
		</li>
		<?php
	}
	echo '</ul>';
};
?>
<h3>Structure</h3>
<?php if ($tree->roots === []) { ?>
	<p class="hint">No sections or blocks yet. The page shows them where its template calls <code>$this->content()</code>.</p>
<?php } else {
	$renderItems($tree->roots);
} ?>

<?php
// what can be added where the next one goes
$parent = $selected?->definition?->isContainer ? $selected : $selected?->parent;
$fitting = array_filter(
	Definitions::fitting($parent?->definition),
	static fn($definition): bool => $mayArrange || $definition->kind !== 'layout',
);
$where = $selected === null ? 'at the end of the page'
	: ($parent === $selected ? 'into ' . $selected->title : 'after ' . $selected->title);
?>
<div class="templateSettingField cmsLayoutAdd">
	<h4><label for="layout-add">Add <?= $e($where) ?></label></h4>
	<select id="layout-add" name="block_template" data-on_change="sidebar/layoutAdd" data-focus-id="layout-add">
		<option value="">Choose …</option>
		<?php
		$group = null;
		foreach ($fitting as $name => $definition) {
			if ($group !== $definition->kind) {
				if ($group !== null) echo '</optgroup>';
				$group = $definition->kind;
				echo '<optgroup label="' . $e(['section' => 'Sections', 'layout' => 'Layouts', 'block' => 'Blocks'][$group]) . '">';
			}
			echo '<option value="' . $e($name) . '">' . $e($definition->label) . '</option>';
		}
		if ($group !== null) echo '</optgroup>';
		?>
	</select>
	<?php if ($selected !== null) { ?>
		<small class="templateSettingDescription"><button type="button" class="button transparent small" data-on_click="sidebar/layoutSelect" data-block_id="<?= $selected->id ?>">Deselect</button> to add at the end of the page.</small>
	<?php } ?>
</div>
