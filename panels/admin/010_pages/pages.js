sys.onDocumentReady(function () {
    scrollTree('smooth');
    if (new URLSearchParams(location.search).get('relations') === 'aliases') focusPageRelations('aliases');
});

// Restore settings groups when navigating to another page replaces the sidebar.
(function () {
    const storageKey = 'cms:settings-groups:' + location.pathname;
    const initialized = new WeakSet();
    const selector = 'details[data-setting-section]';
    let states = {};
    try {
        states = JSON.parse(sessionStorage.getItem(storageKey)) || {};
    } catch {}

    function restore() {
        document.querySelectorAll(selector).forEach(section => {
            if (initialized.has(section)) return;
            const saved = states[section.dataset.settingSection];
            if (typeof saved === 'boolean') section.open = saved;
            initialized.add(section);
        });
    }

    document.addEventListener('toggle', event => {
        const section = event.target;
        if (!section.isConnected || !initialized.has(section)) return;
        states[section.dataset.settingSection] = section.open;
        try {
            sessionStorage.setItem(storageKey, JSON.stringify(states));
        } catch {}
    }, true);
    document.addEventListener('cms:rendered', restore);
    sys.onDocumentReady(restore);
    restore();
})();
// While the field has a word, its hits stand in for the tree.
document.addEventListener('input', function (event) {
	var field = event.target;
	if (!field || field.id !== 'cmsSearchInput') {
		return;
	}
	if(field.value.trim())field.dataset.lastSearch=field.value;
	var tree = field.closest('nav') && field.closest('nav').querySelector('div.tree');
	if (tree) {
		tree.classList.toggle('is-results', field.value.trim() !== '');
	}
});

var treeRequestedId = new URLSearchParams(location.search).get('id');
function onAfterHisotryPush(url) {
    revealRequestedPageRelations();
    var id = new URLSearchParams(location.search).get('id');
    if (id !== treeRequestedId) {
        requestAnimationFrame(() => requestAnimationFrame(() => scrollTree('smooth', id || false, true)));
    }
    treeRequestedId = id;
}

/**
 * Bring a tree row into the pylon scroller.
 *
 * magick: only if it is outside the visible area, and then only as far as
 * needed. Without it the row is aligned to the top — that is the crosshairs
 * button. scrollIntoView is not used: it would also scroll the page.
 */
function scrollTree(running = 'instant', id = false, magick = true) {
	var activeElement = id
		? document.querySelector('.cms ul.tree li[data-node_id="' + CSS.escape(id) + '"]')
		: document.querySelector('.cms ul.tree li.active');
	if (!activeElement) {
		return;
	}
	var scroller = activeElement.closest('div.tree');
	if (!scroller) {
		return;
	}
	var itemRect = (activeElement.querySelector(':scope > label') || activeElement).getBoundingClientRect();
	var box = scroller.getBoundingClientRect();
	var visibleTop = box.top + (parseFloat(getComputedStyle(scroller).scrollPaddingTop) || 0);
	var above = itemRect.top < visibleTop;
	var below = itemRect.bottom > box.bottom;
	if (magick && !above && !below) {
		return;
	}
	var delta = magick
		? (above ? itemRect.top - visibleTop : itemRect.bottom - box.bottom)
		: itemRect.top - visibleTop - 4;
	var top = Math.max(0, Math.min(scroller.scrollHeight - scroller.clientHeight, scroller.scrollTop + delta));
    if (Math.abs(top - scroller.scrollTop) < 2) return;
    scrollTree.targets ||= new WeakMap();
    const previousTarget = scrollTree.targets.get(scroller);
    if (previousTarget && Math.abs(previousTarget.top - top) < 2 && Date.now() - previousTarget.time < 600) return;
    scrollTree.targets.set(scroller, {top, time:Date.now()});
    if (sys.core.server?.revealScroll) sys.core.server.revealScroll(scroller, top, running);
    else if (running === 'smooth' && scroller.scrollTo && !matchMedia('(prefers-reduced-motion: reduce)').matches) scroller.scrollTo({top, behavior: 'smooth'});
    else scroller.scrollTop = top;
}

function focusPageSignage() {
    var properties = document.querySelector('header.cmsMobileEditHeader [data-cms-properties]');
    if (properties && !properties.hidden && !document.querySelector('[data-page-tool="properties"]')) properties.click();
    focusPageSection('signage');
}

function focusPageRelations(part = '') {
    focusPageSection('relations', part);
}

function focusPageSection(name, part = '') {
    // Let the updated panel and its flex layout settle before measuring.
    requestAnimationFrame(function () { requestAnimationFrame(function () {
        var editor = document.querySelector('main > .content');
        if (editor) editor.dataset.cmsProperties = 'true';
        var section = document.querySelector('aside.cms details[data-section="' + name + '"]');
        if (!section) return;
        section.open = true;
        var target = part === 'aliases' ? section.querySelector('[data-relation-section="aliases"]') || section : section;
        var scroller = section.closest('.scrollContainer');
        if (scroller) {
            var top = scroller.scrollTop + target.getBoundingClientRect().top - scroller.getBoundingClientRect().top - 8;
            if (sys.core.server?.revealScroll) sys.core.server.revealScroll(scroller, top);
            else scroller.scrollTop = top;
        }
        section.querySelector('summary')?.focus({preventScroll: true});
        scrollTree('smooth', false, true);
    }); });
}


// Ignore late search answers after further typing, a page change or leaving Pages.
// Use the existing command handler to initialise result actions consistently.
function updatePageSearchResults(term, html) {
    var field = document.querySelector('#cmsSearchInput');
    if (!field || field.value.trim() !== term) return;
    new sys.core.server.command({response: {command: 'replaceInner', selector: 'ul#cmsSearchResults', html: html}});
}
function updatePageRelationResults(source, kind, term, html) {
    var selector = '.scrollContainerContent[data-node_id="' + Number(source) + '"] .relationSearch[data-relation="' + CSS.escape(kind) + '"]';
    var field = document.querySelector(selector + ' input');
    if (!field || field.value.trim() !== term) return;
    new sys.core.server.command({response: {command: 'replaceInner', selector: selector + ' .relationResults', html: html}});
}

function revealRequestedPageRelations() {
    var params = new URLSearchParams(location.search);
    if (params.get('relations') === 'aliases') focusPageRelations('aliases');
    if (params.get('reveal') === 'tree' || params.get('relations') === 'aliases') {
        requestAnimationFrame(function () { requestAnimationFrame(function () {
            scrollTree('smooth', false, true);
        }); });
    }
}
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', revealRequestedPageRelations, {once: true});
} else {
    revealRequestedPageRelations();
}


function clearPageRelationSearch(source) {
    var root = document.querySelector('.scrollContainerContent[data-node_id="' + Number(source) + '"]');
    if (!root) return;
    root.querySelectorAll('.relationSearch input').forEach(function (field) { field.value = ''; });
    root.querySelectorAll('.relationResults').forEach(function (list) { list.replaceChildren(); });
}

// Optimistic field versions: a conflict never silently replaces either edit.
function pageVersionFields(node, lang, field) {
    return [...document.querySelectorAll('[data-field]')].filter(el => el.dataset.field === field && String(el.dataset.node_id) === String(node) && String(el.dataset.language_iso || '') === String(lang || ''));
}
function pageEditorOwnSave(node, lang, modified) {
    (window.cmsOwnPageSaves ||= new Set()).add(String(node) + ':' + String(lang || ''));
    if (!modified) return;
    // A delayed response must not overwrite another page, translation or newer save.
    document.querySelectorAll('[data-page-modified="' + Number(modified.id) + '"]').forEach(el => {
        if (Number(el.dataset.modifiedAt) > modified.at) return;
        el.dataset.modifiedAt = modified.at;
        el.querySelector('span').textContent = modified.label;
        el.hidden = !modified.label;
    });
}

function pageEditorVersion(node, lang, field, version, saved = false, modified = null) {
    if (saved) pageEditorOwnSave(node, lang, modified);
    pageVersionFields(node, lang, field).forEach(el => { el.dataset.field_version = version; const hidden = el.closest('form')?.querySelector('[name=field_version]'); if (hidden) hidden.value = version; });
}
function pageEditConflict(node, lang, field, version, metadata = {}) {
    // A delayed save response belongs to the field that submitted it, not the next page.
    if (!pageVersionFields(node, lang, field).length) return;
    document.getElementById('pageEditConflict')?.remove();
    const box = document.createElement('div');
    box.id = 'pageEditConflict'; box.className = 'cmslightbox cms pageConflict';
    box.innerHTML = '<section><header><h1>Review changes</h1><button type="button" class="button icononly" aria-label="Close"><i class="cmsIcon cmsIcon-xmark"></i></button></header><main><p>The saved value of this field differs from the version you opened. Your changes are still here.</p><p>Load the latest page to review their changes, or explicitly overwrite this field with yours.</p></main><footer><button type="button" class="button" data-choice="load"><i class="cmsIcon cmsIcon-arrows-rotate"></i>Load latest page</button><button type="button" class="button highlight" data-choice="keep"><i class="cmsIcon cmsIcon-check"></i>Overwrite anyway</button></footer></section>';
    const info = document.createElement('p');
    info.className = 'tagsHint';
    info.textContent = metadata.at || metadata.author
        ? 'Latest page update' + (metadata.author ? ' by ' + metadata.author : '') + (metadata.at ? ' · ' + metadata.at + ' UTC' : '') + '. Field history is not recorded.'
        : 'Author and time are not available for this change.';
    box.querySelector('main').append(info);
    box.querySelector('[aria-label="Close"]').onclick = () => box.remove();
    box.querySelector('[data-choice="load"]').onclick = () => {
        if (confirm('Reload this page? Unsaved changes on this page will be discarded.')) {
            document.querySelectorAll('[data-save-state]').forEach(el => window.cmsFeedback?.cancel?.(el));
            location.reload();
        }
    };
    box.querySelector('[data-choice="keep"]').onclick = () => {
        const candidates = pageVersionFields(node, lang, field);
        const el = candidates.find(el=>el.closest('.cmslightbox')) || candidates[0];
        if (!el) { box.remove(); return; }
        // The exact conflicting version is acknowledged. A third edit will
        // conflict again rather than being overwritten by an unrestricted force flag.
        pageEditorVersion(node, lang, field, version);
        const input = el.matches('input,textarea,select,[contenteditable]') ? el : el.querySelector('input,textarea,select');
        box.remove();
        if (input?.dataset.conflictSubmit) input.closest('form').requestSubmit();
        else if (input?.dataset.on_change) input.dispatchEvent(new Event('change',{bubbles:true}));
        else if (input) { input.focus(); input.blur(); }
    };
    document.body.append(box);
}


// Advisory only: never locks a viewer out. No timer and no relay: every
// request of a Pages view names this tab and its page (headers below), the
// answer says who else has the page open and its revision (cmsPresence,
// Panel::editorPresence). The others learn of it with their next request.
(function () {
    if (window.cmsPresence) return;
    // Retire the previous document on reload; a new tab keeps its own identity.
    let previousClient = '';
    try {
        if (performance.getEntriesByType('navigation')[0]?.type === 'reload') previousClient = sessionStorage.getItem('cmsEditorPresenceClient') || '';
    } catch {}
    const client = crypto.randomUUID?.() || Array.from(crypto.getRandomValues(new Uint8Array(16)), n=>n.toString(16).padStart(2,'0')).join('');
    try { sessionStorage.setItem('cmsEditorPresenceClient', client); } catch {}
    const revisions = new Map();
    let latest = null, closing = null;
    const marker = () => document.querySelector('[data-editor-presence]');
    const keyOf = notice => notice ? notice.dataset.node + ':' + notice.dataset.lang : '';
    const noticeMotion = () => !matchMedia('(prefers-reduced-motion: reduce)').matches;
    function showNotice(notice, label, animate) {
        const opening = notice.hidden;
        if (!opening && notice.querySelector('span')?.textContent === label) return;
        const icon = document.createElement('i');
        icon.className = 'cmsIcon cmsIcon-circle-info';
        const text = document.createElement('span');
        text.textContent = label;
        notice.replaceChildren(icon, text);
        notice.hidden = false;
        if (opening && animate && noticeMotion()) {
            const {paddingTop, paddingBottom} = getComputedStyle(notice);
            notice.animate([
                {height: '0px', opacity: 0, paddingTop: 0, paddingBottom: 0},
                {height: notice.getBoundingClientRect().height + 'px', opacity: 1, paddingTop, paddingBottom}
            ], {duration: 240, easing: 'ease-in-out'});
        }
    }
    /** Paints the latest answer into the notice of its page; another page's answer waits. */
    function paint(animate) {
        const notice = marker();
        if (!notice || !latest || latest.key !== keyOf(notice)) return;
        const state = revisions.get(latest.key) || {};
        if (latest.others > 0 || latest.updated) {
            closing?.cancel(); closing = null;
            const label = latest.updated ? 'This page was updated. Reload to review the latest version; unsaved changes are protected.' : (latest.names?.length ? 'Also open: ' + latest.names.join(', ') + '. Your changes are checked when saving.' : 'Also open in another session. Your changes are checked when saving.');
            showNotice(notice, label, animate);
            state.label = label;
        } else if (!notice.hidden) {
            const hide = () => {notice.hidden = true; notice.replaceChildren(); delete state.label;};
            if (!animate || !noticeMotion()) { hide(); return; }
            const height = notice.getBoundingClientRect().height;
            closing?.cancel();
            closing = notice.animate([{height:height+'px',opacity:1,paddingTop:'.45rem',paddingBottom:'.45rem'},{height:'0px',opacity:0,paddingTop:0,paddingBottom:0}],{duration:240,easing:'ease-in-out'});
            const animation = closing;
            animation.finished.then(()=>{if(closing !== animation) return; hide(); closing=null;}).catch(()=>{});
        }
    }
    /** The answer the server attaches to a request of this tab. */
    window.cmsPresence = data => {
        if (!data?.available) return;
        const key = data.node + ':' + data.lang;
        const state = revisions.get(key) || {};
        const changed = !!state.revision && state.revision !== data.revision;
        state.revision = data.revision;
        revisions.set(key, state);
        // A save of this tab changes the revision too; that is no news to it.
        // Retained edits keep their field version and conflict when necessary.
        const own = changed && window.cmsOwnPageSaves?.delete(key);
        latest = {key, others: data.others, names: data.names, updated: changed && !own};
        paint(true);
    };
    function headers() {
        const notice = marker();
        const sent = {'X-Editor-Client': client};
        if (notice) sent['X-Editor-Page'] = keyOf(notice);
        if (previousClient) { sent['X-Editor-Previous'] = previousClient; previousClient = ''; }
        return sent;
    }
    // A rendered view may replace the notice; the known advisory comes back
    // before repaint, without asking the server.
    document.addEventListener('cms:rendered', () => {
        const notice = marker();
        const label = notice && revisions.get(keyOf(notice))?.label;
        if (label && notice.hidden) showNotice(notice, label, false);
        paint(false);
    });
    // Closing/reloading the document must not leave a ghost behind.
    window.addEventListener('pagehide', () => {
        const notice = marker();
        if (!notice || !window.sys?.core?.server?.headersFor) return;
        fetch(notice.dataset.endpoint, {method:'PUT',credentials:'same-origin',keepalive:true,
            headers:{...sys.core.server.headersFor('put'),'X-Editor-Leave':'1','X-Requested-With':'XMLHttpRequest','Content-Type':'application/json'},
            body:JSON.stringify({method:'put'})
        }).catch(()=>{});
    });
    function register() {
        if (window.sys?.core?.server?.addHeaders) sys.core.server.addHeaders(headers);
    }
    if (window.sys?.core?.server?.addHeaders) register();
    else document.addEventListener('DOMContentLoaded', register, {once:true});
})();

// A remembered selection has no ?id= on entry. Reveal it once after the AJAX
// render; remote refreshes of the same selection retain their scroll position.
(function(){
    let selected='';
    document.addEventListener('cms:rendered',()=>{
        const row=document.querySelector('.cms ul.tree li.active');
        const id=row?.dataset.node_id || '';
        if(id && id!==selected) requestAnimationFrame(()=>scrollTree('smooth',id,true));
        selected=id;
    });
})();

// Re-entering search restores its last query, without reactivating it on render.
document.addEventListener('focusin',function(event){
    const field=event.target;if(field.id!=='cmsSearchInput')return;
    if(!field.value && field.dataset.lastSearch){field.value=field.dataset.lastSearch;field.dispatchEvent(new Event('input',{bubbles:true}));}
    requestAnimationFrame(()=>{if(document.activeElement===field)field.setSelectionRange(field.value.length,field.value.length);});
});
