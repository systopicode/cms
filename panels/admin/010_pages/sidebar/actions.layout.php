<?php

/**
 * admin/pages/sidebar — the actions of the Layout tab: the sections,
 * layouts and blocks of the page in the editor (`Tables\Blocks\Operator`).
 *
 * Who may do what (concept E8): everyone who may edit the page fills in
 * texts and properties, orders entries and adds sections and blocks.
 * Layouts and placements need the right `layout` (cmsAdmin).
 *
 * The entry an action is about comes as `data-block_id`; without one it is
 * the entry chosen in the outline.
 *
 * @var \Systopic\Cms\Panels\Root\Admin\Pages\Sidebar\Panel $this
 */

use Systopic\Cms\Blocks\BlockItem;
use Systopic\Cms\Blocks\Definition;
use Systopic\Cms\Blocks\Definitions;
use Systopic\Cms\Pages\PageAccess;
use Systopic\Cms\Tables\Blocks\Operator as BlockOperator;

/** @var \Systopic\Cms\Panels\Root\Admin\Pages\Panel $pages */
$pages = $this->parent;
$page = $pages->page;
$scope = $pages->scope;
$tree = $this->blockTree();
if ($page === null || $page->row === null || $tree === null) {
	message::error('This page is no longer available. Reload the page.');
	return;
}

if ($this->action !== 'layoutSelect' && PageAccess::refusesEdit($page)) {
	$this->updateView('main');
	return;
}

$pageNodeId = (int) $page->id;
$lang = (string) $page->language;
$userId = $pages->userId();
$state = $this->sidebar()->state;

$id = (int) http::dataset('block_id', $state->layoutSelected ?? 0);
$item = $id > 0 ? $tree->item($id) : null;

/** Save what an operator returned, then draw the outline and the preview again. */
$commit = function (array $save, array $remove = [], bool $outline = true) use ($scope, $pages): void {
	$scope->write($save, $remove);
	if ($outline) {
		$this->updateView('main');
	}
	$pages->updateView('main');
};

/** Layouts and placements: the right `layout`. */
$mayArrange = function (?Definition $definition = null): bool {
	if (($definition === null || $definition->kind === 'layout') && !$this->mayArrange()) {
		message::error('Layouts and placements are for administrators.');
		return false;
	}
	return true;
};

/**
 * The values of a form part (`http::values()`), typed by their specs.
 *
 * @param array<string, array<string, mixed>> $specs
 * @return array<string, mixed>
 */
$typedValues = static function (array $specs): array {
	$typed = [];
	foreach ((array) http::values() as $name => $value) {
		if (isset($specs[$name])) {
			$typed[$name] = Definition::typed($specs[$name], is_array($value) ? end($value) : $value);
		}
	}
	return $typed;
};

if ($this->action !== 'layoutAdd' && $this->action !== 'layoutSelect' && $item === null) {
	message::error('This element is no longer there.');
	$this->updateView('main');
	return;
}

try {
	switch ($this->action) {
		case 'layoutSelect':
			$state->layoutSelected = ($item !== null && $id !== (int) ($state->layoutSelected ?? 0)) ? $id : null;
			$this->updateView('main');
			break;

		case 'layoutAdd':
			$definition = Definitions::get((string) http::values('block_template'));
			if ($definition === null || !$mayArrange($definition)) {
				$this->updateView('main');
				break;
			}
			// into a chosen container, after a chosen block, else at the end of the page
			$selected = $tree->item((int) ($state->layoutSelected ?? 0));
			$parent = $selected?->definition?->isContainer ? $selected : $selected?->parent;
			$index = PHP_INT_MAX;
			if ($selected !== null && $parent !== $selected) {
				$siblings = $parent?->children ?? $tree->roots;
				$index = (int) array_search($selected, $siblings, true) + 1;
			}
			if (!$definition->fitsUnder($parent?->definition)) {
				message::error($definition->label . ' cannot go ' . ($parent === null ? 'on the top level of the page.' : 'into ' . $parent->definition?->label . '.'));
				$this->updateView('main');
				break;
			}
			$rows = BlockOperator::create($scope, $definition, $pageNodeId, $parent, $index, $userId);
			$scope->write($rows, []);
			$state->layoutSelected = (int) $rows[0]->id;
			$this->updateView('main');
			$pages->updateView('main');
			break;

		case 'layoutMove':
			$commit(BlockOperator::move($scope, $item, (int) http::dataset('direction') < 0 ? -1 : 1));
			break;

		case 'layoutIndent':
			// into the container right above it, at its end
			$siblings = $item->parent?->children ?? $tree->roots;
			$at = (int) array_search($item, $siblings, true);
			$target = $at > 0 ? $siblings[$at - 1] : null;
			if ($target === null || !$target->definition?->isContainer || !$item->definition?->fitsUnder($target->definition)) {
				message::error('There is no section or layout right above it that can take it.');
				break;
			}
			if (!$mayArrange($item->definition) || !$mayArrange($target->definition)) break;
			$commit(BlockOperator::moveTo($scope, $item, $pageNodeId, $target, PHP_INT_MAX));
			break;

		case 'layoutOutdent':
			// out of its container, right after it
			$container = $item->parent;
			if ($container === null) {
				break;
			}
			$outer = $container->parent;
			if ($item->definition !== null && !$item->definition->fitsUnder($outer?->definition)) {
				message::error($item->definition->label . ' cannot go there.');
				break;
			}
			if (!$mayArrange($item->definition) || !$mayArrange($container->definition)) break;
			$siblings = $outer?->children ?? $tree->roots;
			$commit(BlockOperator::moveTo($scope, $item, $pageNodeId, $outer, (int) array_search($container, $siblings, true) + 1));
			break;

		case 'layoutHide':
			if (!$mayArrange($item->definition)) break;
			$item->block->isHidden = !$item->block->isHidden;
			BlockOperator::touch($item->block, $userId);
			$commit([$item->block]);
			break;

		case 'layoutRemove':
			if (!$mayArrange($item->definition)) break;
			$kinds = array_map(static fn(BlockItem $i): ?string => $i->definition?->kind, $item->children);
			if (in_array('layout', $kinds, true) && !$mayArrange()) break;
			BlockOperator::remove($scope, $item, $pageNodeId);
			if ((int) ($state->layoutSelected ?? 0) === $item->id) {
				$state->layoutSelected = $item->parent?->id;
			}
			$this->updateView('main');
			$pages->updateView('main');
			break;

		case 'layoutField':
			$field = (string) http::dataset('field');
			if (!isset($item->definition?->fields[$field])) {
				break;
			}
			$content = (string) http::values($field);
			[$save, $remove] = BlockOperator::withText($item, $field, $lang, $content, $userId);
			// a section gets its name from its first label
			if ($field === 'label' && $item->name === null && $item->kind === 'section') {
				$item->block->name = BlockOperator::freeName($tree, $content, $item->id);
			}
			$commit($save, $remove);
			break;

		case 'layoutProp':
			$specs = $item->definition?->props ?? [];
			$commit(BlockOperator::withValues($item->block, 'props', $specs, $typedValues($specs), $userId));
			break;

		case 'layoutPlace':
			if (!$mayArrange()) break;
			$specs = $item->parent?->definition?->place ?? [];
			$commit(BlockOperator::withValues($item->block, 'place', $specs, $typedValues($specs), $userId));
			break;

		case 'layoutName':
			$commit(BlockOperator::withName($tree, $item, (string) http::values('name'), $userId));
			break;
	}
} catch (\DomainException $refused) {
	message::error(htmlspecialchars($refused->getMessage()));
	$this->updateView('main');
}
