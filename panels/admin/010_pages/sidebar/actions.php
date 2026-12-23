<?php

/**
 * admin/pages/sidebar — the actions.
 *
 * The page is the page panel's (`$this->parent->page`), written through the
 * page panel's unit of work; the paths go through `Tables\Pages\Rewritepaths`,
 * which keeps its lists current so the sidebar redraws without loading again.
 *
 * What writes the page asks `PageAccess` first; the tags and the permissions
 * ask in their own files.
 *
 * @var \Systopic\Cms\Panels\Root\Admin\Pages\Sidebar\Panel $this
 */

use Systopic\Cms\Pages\PageAccess;
use Systopic\Cms\Tables\Pages\Operator as PageOperator;
use Systopic\Cms\Tables\Rewritepaths\Operator as PathOperator;
use Systopic\Cms\Tables\Rewritepaths\Removal;
use Systopic\Cms\Queries\RewritepathLookup\RewritepathLookup;

/** @var \Systopic\Cms\Panels\Root\Admin\Pages\Panel $pages */
$pages = $this->parent;
$page = $pages->page;
$row = $page?->row;

/** Save rows through the page panel's unit of work. */
$save = static function (array $rows) use ($pages, $page, $row): void {
    $changed = $row && in_array($row, $rows, true) && $row->changes() !== [];
    if ($changed) PageOperator::touch($row, $pages->userId());
	$uow = $pages->uow();
	foreach ($rows as $r) {
		$uow->persist($r);
	}
	$uow->commit();
    if ($changed) {
        client::callFunction('pageEditorOwnSave', [$page->id, (string) $page->language, \Systopic\Cms\Pages\FieldVersion::modified($row)]);
    }
};

$writes = ['updateParam', 'updateTemplate', 'updateShareImage', 'resetShareImage', 'updateSelect', 'updateValue'];
if ((in_array($this->action, $writes, true) || str_starts_with((string) $this->action, 'rewritePath_'))
	&& PageAccess::refusesEdit($page)) {
	$this->updateView('main');   // the field shows what is stored again
	return;
}
if (str_starts_with((string) $this->action, 'layout')) {
	include __DIR__ . '/actions.layout.php';   // the Layout tab: sections, layouts, blocks
	return;
}
if (in_array($this->action, ['showRelations', 'searchRelations', 'chooseRelation', 'removeRedirect', 'removeIncomingRedirect'], true)) {
    include __DIR__ . '/actions.relations.php';
    if ($this->action === 'searchRelations') {
        \Systopic\System\Auth\Session::storeState();
        $renderStyle = 'none';
    }
    return;
}

switch ($this->action) {
    case 'showSignage':
        $pages->updateView('controls');
        if ($this->signageGroups()) {
            $this->state->sidebarGroup = 'publishing';
            $this->state->sidebarCollapsed = false;
            $this->child('publishing')->child('signage')->state->open = true;
            client::callFunction('focusPageSignage', []);
        }
        $this->updateView('main');
        break;

    case 'publishSignage':
        if (\http::method() !== 'PUT' || !class_exists(\Systopic\Signage\Gui\PageLinks::class)
            || !\Systopic\Signage\Gui\Publication::allowed() || !$row || !$page
            || (int) \http::dataset('node_id') !== (int) $page->id || PageAccess::refusesEdit($page)) break;
        $serverId = (int) \http::dataset('server_id');
        $linked = \Systopic\Signage\Gui\PageLinks::index($pages->scope)[(int) $page->id][$serverId] ?? [];
        $public = \Systopic\Cms\Pages\PublishingState::of(true, (bool) $page->node->isTrashed,
            (bool) $row->isPublished, $row->startPublishing, $row->endPublishing);
        if (!$linked || !$public['public']) {
            \message::error('Check the page release and PLAYER assignment before publishing.');
        } else {
            \Systopic\Signage\Gui\Publication::run($pages->scope, $linked[0]->server, true);
        }
        $pages->updateView('controls');
        $this->updateView('main');
        break;

	case 'showGroup':
		$this->state->sidebarGroup = http::dataset('group');
		$this->state->sidebarCollapsed = false;
		$this->updateView('main');
		break;

	case 'toggleSection':
		// A fold opened or closed (the browser did it): only its state, nothing drawn.
		$group = $this->child((string) http::posted('group', ''));
		$section = $group?->child((string) http::posted('section', ''));
		if ($section !== null && $section->isSection) {
			$section->state->open = (string) http::posted('open', '') === '1';
		}
		\Systopic\System\Auth\Session::storeState();   // a quiet answer stores nothing by itself
		$renderStyle = 'none';
		break;

	case 'toggleSidebar':
		$this->state->sidebarCollapsed = empty($this->state->sidebarCollapsed);
		$this->updateView('main');
		break;

	case 'clearSidebar':
	case 'closeSidebar':
		$this->state->activeSidebarTemplates = [];
		$this->updateView('main');
		$this->parent->updateView('controls');
		break;

	case 'addToSidebar':
		$active = array_reverse((array) $this->state->activeSidebarTemplates);
		$active[] = http::dataset('template');
		$this->state->activeSidebarTemplates = array_reverse($active);
		$this->updateView('main');
		$this->parent->updateView('controls');
		break;

	case 'removeFromSidebar':
		$key = array_search(http::dataset('template'), $this->state->activeSidebarTemplates);
		unset($this->state->activeSidebarTemplates[$key]);
		$this->updateView('main');
		$this->parent->updateView('controls');
		break;

	case 'updateWidth':
		$width = (int) http::put('width');
		if ($width >= 200) {
			$this->state->sidebarWidth = min($width, 900);
		}
		break;

	// -------------------------------------------------------- page fields

	case 'updateParam':
        $page = $pages->pageIn((int) http::dataset('node_id', $page?->id ?? 0), (string) http::dataset('language_iso', $page?->language ?? ''));
        if ($page?->row === null) { message::error('This page is no longer available. Reload the page.'); break; }
        foreach ((array) http::values() as $name => $value) {
            if (!$pages->updateField((int) $page->id, (string) $page->language, (string) $name, $value)) break;
        }
        $this->parent->updateView('tree');
        $this->parent->updateView('main');
        $this->refreshSeoPreview();
        break;

	case 'updateTemplate':
		if ($row === null) {
			break;
		}
        if (!\Systopic\Cms\Pages\PublicationApproval::check($row, (int)$page->id, 'template_name', (string)http::dataset('template_name'))) break;
		$row->templateName = (string) http::dataset('template_name');
		$save([$row]);
		$this->updateView('main');
		$this->parent->updateView('main');
		break;

	case 'updateShareImage':
		$mediaNodeId = (int) http::dragdata('node_id', 0);
        $shareMedia = $mediaNodeId > 0 ? $pages->mediaOfNode($mediaNodeId) : null;
        if ($row !== null && $shareMedia !== null && !\Systopic\System\Media\GroupPolicy::shareImageAllowed((string) $shareMedia->filename, (string) $shareMedia->mimetype)) {
            message::error('Share images must be JPG, PNG, GIF or WebP images.');
            break;
        }
		if ($row !== null && $shareMedia !== null) {
			$row->metaShareImage = $mediaNodeId;
			$save([$row]);
			client::replaceInner('aside div.mediaDrop.shareImage', $this->shareImage());
			$clipboardToken = (string) http::dataset('media_clipboard', '');
			if ($clipboardToken !== '') client::callFunction('consumePagesMediaClipboard', [$clipboardToken]);
			$this->refreshSeoPreview();
		}
		break;

	case 'resetShareImage':
		if ($row !== null) {
			$row->metaShareImage = null;
			$save([$row]);
			client::replaceInner('aside div.mediaDrop.shareImage', $this->shareImage());
			$this->refreshSeoPreview();
		}
		break;

	// ------------------------------------------------------------- paths

	case 'rewritePath_updateAutoPath':
		if ($row !== null) {
			$save($page->rewritepaths->rebuildAuto());
			$this->updateView('010_urls');   // the url list is its own view, 'main' alone keeps it
			$this->refreshSeoPreview();
		}
		break;

	case 'rewritePath_new':
		if ($row !== null) {
			$save([$page->rewritepaths->newCustom()]);
			$this->updateView('010_urls');   // the url list is its own view, 'main' alone keeps it
			$this->refreshSeoPreview();
		}
		break;

	case 'rewritePath_delete':
		$path = $page?->rewritepaths->byId((int) http::dataset('rewritepath_id'));
		if ($path !== null) {
			$page->rewritepaths->detach($path);
			Removal::remove($pages->scope, $path); // detaches the request log first
			$this->updateView('010_urls');   // the url list is its own view, 'main' alone keeps it
			$this->refreshSeoPreview();
		}
		break;

	case 'rewritePath_update':
		$path = $page?->rewritepaths->byId((int) http::dataset('rewritepath_id'));
		$value = (string) http::values('rewritePath');
		if ($path === null || $path->autoIndex !== null) {
			break;   // automatic paths are rebuilt, not typed
		}
		if (PathOperator::safeStr($value) !== $value) {
			break;   // invalid characters — wait for the next keystroke
		}
		// unique within the page's site (multi-site) — another site may use the same path
		$blocker = RewritepathLookup::blocker($pages->scope, $value, $row->id, $page->rewritepaths->siteNodeId);
		if ($blocker === null) {
			$path->string = $value;
			$save([$path]);
			$this->refreshSeoPreview();
		} else {
			$owner = RewritepathLookup::pageOf($pages->scope, (int) $blocker->id);
			$label = htmlspecialchars((string) ($owner?->label ?? '?'));
			$href = './?id=' . (int) $owner?->relationId('node') . '&lang=' . ($owner?->languageIso ?? '');
			message::error("<a class='ajax' href='$href'>not unique: $label</a>");
		}
		break;

	case 'rewritePath_setPrimary':
		$path = $page?->rewritepaths->byId((int) http::dataset('rewritepath_id'));
		if ($path !== null) {
			$save($page->rewritepaths->makePrimary($path));
			$this->updateView('010_urls');   // the url list is its own view, 'main' alone keeps it
			$this->refreshSeoPreview();
		}
		break;
}

include 'actions.settings.php';
include 'actions.tags.php';
include 'actions.permissions.php';
