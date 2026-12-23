<?php
/**
 * The entry chosen in the outline: order and move it, its texts, its name
 * (anchor), its properties and its placement in the parent layout.
 *
 * Texts are saved when a field is left; they are edited here until the
 * inline editor of the preview knows block fields.
 *
 * @var \Systopic\Cms\Panels\Root\Admin\Pages\Sidebar\Panel $this
 */

use Systopic\Cms\Blocks\Definition;

$item = $this->selectedBlock();
$e = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
if ($item === null) {
	echo '<p class="hint">Choose an element in the structure.</p>';
	return;
}
$definition = $item->definition;
$mayArrange = $this->mayArrange();
$mayChange = $mayArrange || $definition?->kind !== 'layout';

/**
 * One property or placement value as a form field. A switch is a choice of
 * on / off / default, so "not set" stays possible.
 *
 * @param array<string, mixed> $spec
 */
$renderValue = function (string $name, array $spec, mixed $stored, string $action, bool $enabled) use ($e, $item): void {
	$id = 'layout-' . $action . '-' . $item->id . '-' . $name;
	$default = $spec['default'] ?? null;
	$disabled = $enabled ? '' : ' disabled';
	echo '<div class="templateSettingField">';
	echo '<h4><label for="' . $e($id) . '">' . $e($spec['label']) . '</label></h4>';
	switch ($spec['kind']) {
		case 'choice':
		case 'switch':
			$options = $spec['kind'] === 'switch' ? ['1' => 'On', '0' => 'Off'] : Definition::options($spec);
			$current = $stored === null ? '' : (is_bool($stored) ? ($stored ? '1' : '0') : (string) $stored);
			$defaultLabel = $default === null ? 'Default' : 'Default (' . ($options[is_bool($default) ? ($default ? '1' : '0') : (string) $default] ?? (string) $default) . ')';
			echo '<select id="' . $e($id) . '" name="' . $e($name) . '" data-on_change="sidebar/' . $action . '"' . $disabled . '>';
			echo '<option value="">' . $e($defaultLabel) . '</option>';
			foreach ($options as $value => $label) {
				echo '<option value="' . $e($value) . '"' . ((string) $value === $current ? ' selected' : '') . '>' . $e($label) . '</option>';
			}
			echo '</select>';
			break;

		case 'page':
			// the pages below this one, and this one's siblings: where a teaser points
			$pages = $this->pages()->page?->children ?? [];
			echo '<select id="' . $e($id) . '" name="' . $e($name) . '" data-on_change="sidebar/' . $action . '"' . $disabled . '>';
			echo '<option value="">None</option>';
			$found = false;
			foreach ($pages as $child) {
				$selected = (int) $stored === (int) $child->id;
				$found = $found || $selected;
				echo '<option value="' . (int) $child->id . '"' . ($selected ? ' selected' : '') . '>' . $e($child->label->plain) . '</option>';
			}
			if ($stored !== null && !$found) {
				echo '<option value="' . (int) $stored . '" selected>Page ' . (int) $stored . '</option>';
			}
			echo '</select>';
			break;

		default:
			$type = in_array($spec['kind'], ['number', 'decimal'], true) ? 'number' : 'text';
			$step = $spec['kind'] === 'decimal' ? ' step="any"' : '';
			$range = (isset($spec['min']) ? ' min="' . (int) $spec['min'] . '"' : '') . (isset($spec['max']) ? ' max="' . (int) $spec['max'] . '"' : '');
			echo '<input id="' . $e($id) . '" type="' . $type . '"' . $step . $range . ' name="' . $e($name) . '" value="' . $e($stored ?? '') . '"'
				. ($default !== null ? ' placeholder="' . $e($default) . '"' : '')
				. ' data-on_blur="sidebar/' . $action . '"' . $disabled . '>';
	}
	if (!empty($spec['description'])) {
		echo '<small class="templateSettingDescription">' . $e($spec['description']) . '</small>';
	}
	echo '</div>';
};
?>
<div data-block_id="<?= $item->id ?>">
	<h3><?= $e($item->title) ?></h3>
	<p class="hint"><?= $e($definition?->label ?? 'Unknown element: ' . $item->template) ?><?= $definition?->origin === 'project' ? ' · project' : '' ?></p>

	<div class="sideActions cmsLayoutActions">
		<button type="button" class="button transparent icononly small" data-on_click="sidebar/layoutMove" data-direction="-1" title="Up" aria-label="Up"><i class="cmsIcon cmsIcon-chevron-up"></i></button>
		<button type="button" class="button transparent icononly small" data-on_click="sidebar/layoutMove" data-direction="1" title="Down" aria-label="Down"><i class="cmsIcon cmsIcon-chevron-down"></i></button>
		<?php if ($mayChange) { ?>
			<button type="button" class="button transparent icononly small" data-on_click="sidebar/layoutIndent" title="Into the section or layout above" aria-label="Into the section or layout above"><i class="cmsIcon cmsIcon-arrow-right"></i></button>
			<button type="button" class="button transparent icononly small" data-on_click="sidebar/layoutOutdent" title="Out of its container" aria-label="Out of its container"<?= $item->parent === null ? ' disabled' : '' ?>><i class="cmsIcon cmsIcon-arrow-left"></i></button>
			<button type="button" class="button transparent icononly small" data-on_click="sidebar/layoutHide" title="<?= $item->isHidden ? 'Show' : 'Hide' ?>" aria-label="<?= $item->isHidden ? 'Show' : 'Hide' ?>"><i class="cmsIcon cmsIcon-<?= $item->isHidden ? 'eye' : 'eye-slash' ?>"></i></button>
			<button type="button" class="button transparent icononly small" data-on_click="userConfirm" data-action="<?= $e($this->sidebar()->href . 'layoutRemove') ?>" data-confirm="<?= $e('Remove „' . $item->title . '“' . ($item->children !== [] ? ' and everything in it' : '') . '?') ?>" title="Remove" aria-label="Remove"><i class="cmsIcon cmsIcon-trash"></i></button>
		<?php } ?>
	</div>

	<?php if ($definition !== null && $definition->fields !== []) { ?>
		<h4 class="taggroup">Texts</h4>
		<?php foreach ($definition->fields as $name => $spec) {
			$id = 'layout-field-' . $item->id . '-' . $name;
			$value = $item->text($name);
			?>
			<div class="templateSettingField" data-field="<?= $e($name) ?>">
				<h4><label for="<?= $e($id) ?>"><?= $e($spec['label']) ?></label></h4>
				<?php if ($spec['kind'] === 'html') { ?>
					<textarea id="<?= $e($id) ?>" name="<?= $e($name) ?>" rows="6" data-on_blur="sidebar/layoutField"><?= $e($value) ?></textarea>
				<?php } else { ?>
					<input id="<?= $e($id) ?>" type="text" name="<?= $e($name) ?>" value="<?= $e($value) ?>" data-on_blur="sidebar/layoutField">
				<?php } ?>
				<?php if (!empty($spec['description'])) { ?><small class="templateSettingDescription"><?= $e($spec['description']) ?></small><?php } ?>
			</div>
		<?php } ?>
	<?php } ?>

	<div class="templateSettingField">
		<h4><label for="layout-name-<?= $item->id ?>">Name</label></h4>
		<input id="layout-name-<?= $item->id ?>" type="text" name="name" value="<?= $e($item->name ?? '') ?>" data-on_blur="sidebar/layoutName">
		<small class="templateSettingDescription"><?= $item->kind === 'section'
			? 'The anchor of the section: ' . $e(($this->pages()->page?->link ?? '') . '#' . ($item->name ?? '…')) . '. Stays when the label changes.'
			: 'Optional: an anchor (id) for this element.' ?></small>
	</div>

	<?php if ($definition !== null && $definition->props !== []) { ?>
		<h4 class="taggroup">Properties</h4>
		<?php foreach ($definition->props as $name => $spec) {
			$renderValue($name, $spec, $item->props[$name] ?? null, 'layoutProp', $mayChange);
		} ?>
	<?php } ?>

	<?php $placeSpecs = $item->parent?->definition?->place ?? []; ?>
	<?php if ($placeSpecs !== []) { ?>
		<h4 class="taggroup">Placement in <?= $e($item->parent->definition->label) ?></h4>
		<?php foreach ($placeSpecs as $name => $spec) {
			$renderValue($name, $spec, $item->place[$name] ?? null, 'layoutPlace', $mayArrange);
		} ?>
		<?php if (!$mayArrange) { ?><small class="templateSettingDescription">Placements are changed by administrators.</small><?php } ?>
	<?php } ?>
</div>
