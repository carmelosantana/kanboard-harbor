(function (window, document) {
  'use strict';

  const shellSelector = '[data-slot="pane-shell"]';
  const paneSelector = '[data-slot="pane"]';
  const rowSelector = '[data-slot="item-row"]';
  const itemLinkSelector = 'a[data-item-link]';
  const initialized = new WeakSet();
  const choices = {
    layout: ['columns', 'stacked', 'list-first'],
    nav: ['full', 'rail', 'hidden'],
    rows: ['two-line', 'one-line'],
  };

  function clamp(value, min, max) {
    return Math.round(Math.max(min, Math.min(max, value)));
  }

  function paneShell(shell) {
    if (initialized.has(shell)) return;
    initialized.add(shell);

    const panes = Array.from(shell.children).filter(child => child.matches(paneSelector));
    const pane = name => panes.find(element => element.getAttribute('data-pane') === name);
    const menu = shell.querySelector('[data-slot="view-menu"]');
    const viewToggle = shell.querySelector('[data-view-toggle]');
    const navToggle = shell.querySelector('[data-nav-toggle]');
    const itemList = pane('list')?.querySelector('[data-slot="item-list"]');
    const readerContent = pane('reader')?.querySelector('[data-reader-content]');
    const locks = new Set((shell.getAttribute('data-locks') || '').split(/\s+/));
    const phone = window.matchMedia?.('(max-width: 640px)');
    const forcedRail = window.matchMedia?.('(max-width: 900px)');
    const attr = key => shell.getAttribute('data-' + key);
    const visible = element => element && window.getComputedStyle(element).display !== 'none';
    const selected = () => itemList?.querySelector('[aria-selected="true"]');
    const refreshSplitters = [];
    let saveTimer;
    let activeSave;
    let pending = {};
    let resetting = false;
    let readVersion = 0;

    function post(route, body) {
      return window.fetch(route, {
        method: 'POST',
        mode: 'same-origin',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': attr('csrf') },
        body: JSON.stringify(body),
      });
    }

    function flushSave() {
      if (activeSave || saveTimer !== undefined || resetting || !Object.keys(pending).length) return;
      const changes = pending;
      pending = {};
      activeSave = post(attr('save-url'), changes).catch(() => {}).finally(() => {
        activeSave = undefined;
        flushSave();
      });
    }

    function queueSave(key, value) {
      pending[key] = value;
      window.clearTimeout(saveTimer);
      saveTimer = window.setTimeout(() => {
        saveTimer = undefined;
        flushSave();
      }, 400);
    }

    async function resetPreferences() {
      if (resetting || !attr('reset-url')) return;
      resetting = true;
      window.clearTimeout(saveTimer);
      saveTimer = undefined;
      try {
        await activeSave;
        const response = await post(attr('reset-url'), {});
        if (response.ok) {
          pending = {};
          window.location.reload();
        }
      } catch {
        // Keep the current view and any queued edits on a failed reset.
      } finally {
        resetting = false;
        flushSave();
      }
    }

    function syncMenu() {
      for (const input of menu?.querySelectorAll('input') || []) {
        const key = input.name;
        if (key === 'mirror') input.checked = shell.hasAttribute('data-mirror');
        else if (key === 'reader') input.checked = attr('reader') === 'open';
        else if (Object.hasOwn(choices, key)) input.checked = input.value === attr(key);
      }
    }

    function setPreference(key, value) {
      if (locks.has(key) || resetting) return;
      if (key === 'mirror') shell.toggleAttribute('data-mirror', value);
      else shell.setAttribute('data-' + key, value);
      queueSave(key, value);
      syncMenu();
      refreshSplitters.forEach(refresh => refresh());
    }

    function showMenu(open, returnFocus = false) {
      if (!menu || !viewToggle) return;
      menu.hidden = !open;
      viewToggle.setAttribute('aria-expanded', open);
      if (open) menu.querySelector('input:checked:not(:disabled), [data-reset-view]')?.focus();
      if (returnFocus) viewToggle.focus();
    }

    function markFocus(current) {
      panes.forEach(element => element.toggleAttribute('data-focused', element === current));
    }

    function cycleFocus(reverse) {
      const shown = panes.filter(visible);
      if (!shown.length) return;
      const current = shown.findIndex(element => element.contains(document.activeElement));
      const step = reverse ? -1 : 1;
      const next = current < 0 ? (reverse ? shown.at(-1) : shown[0])
        : shown[(current + step + shown.length) % shown.length];
      const controls = next.querySelectorAll('[tabindex="0"], a[href], button:not(:disabled), textarea:not(:disabled)');
      const target = Array.from(controls).find(control => !control.matches(itemLinkSelector) && visible(control));
      (target || next).focus();
      markFocus(next);
    }

    function showNav(open) {
      shell.toggleAttribute('data-nav-open', open);
      navToggle?.setAttribute('aria-expanded', open);
    }

    function leaveReader() {
      shell.removeAttribute('data-reading');
      (selected() || pane('list'))?.focus();
    }

    function toggleNavRail() {
      if (forcedRail?.matches) return;
      setPreference('nav', attr('nav') === 'rail' ? 'full' : 'rail');
    }

    function setReader(open) {
      if (!open && shell.hasAttribute('data-reading')) leaveReader();
      setPreference('reader', open ? 'open' : 'closed');
    }

    async function read(row) {
      const route = attr('read-url');
      if (!route || !readerContent) return;
      const url = new URL(route, document.baseURI);
      if (url.origin !== window.location.origin) return;
      const id = row.getAttribute('data-item-id');
      url.searchParams.set('id', id);
      const version = ++readVersion;
      try {
        const response = await window.fetch(url, { mode: 'same-origin', redirect: 'error' });
        if (!response.ok) return;
        const fragment = await response.text();
        if (version !== readVersion) return;
        readerContent.innerHTML = fragment;
        readerContent.setAttribute('data-item-id', id);
      } catch {
        // Keep the reader available for the next selection.
      }
    }

    function selectRow(row, open) {
      for (const option of itemList.querySelectorAll(rowSelector)) {
        option.setAttribute('aria-selected', option === row);
        option.tabIndex = option === row ? 0 : -1;
      }
      const link = row.querySelector(itemLinkSelector);
      if (link) window.history.replaceState(window.history.state, '', link.href);
      read(row);
      if (open) {
        shell.setAttribute('data-reading', '');
        refreshSplitters.forEach(refresh => refresh());
        if (attr('layout') === 'list-first' || phone?.matches) pane('reader')?.focus();
      } else {
        row.focus();
      }
    }

    function bindSplitter(splitter) {
      const nav = splitter.getAttribute('data-splitter') === 'nav';
      let drag;

      function config() {
        if (nav) return { key: '--nav-w', target: pane('nav'), min: 160, max: 400, direction: shell.hasAttribute('data-mirror') ? -1 : 1 };
        if (attr('layout') === 'stacked') {
          return { key: '--list-h', target: pane('list'), min: 120,
            max: Math.max(120, Math.floor(shell.clientHeight * 0.8)), vertical: true, direction: 1 };
        }
        if (attr('flex') === 'list') {
          return { key: '--reader-w', target: pane('reader'), min: 280, max: 560, direction: -1 };
        }
        return { key: '--list-w', target: pane('list'), min: 240, max: 640, direction: 1 };
      }

      function current({ key, target, vertical }) {
        const style = shell.style.getPropertyValue(key);
        if (!vertical && style.endsWith('px')) return Number.parseInt(style, 10);
        const size = target.getBoundingClientRect();
        return vertical ? size.height : size.width;
      }

      function canResize(key) {
        if (locks.has(key) || resetting) return false;
        if (nav) return attr('nav') === 'full' && !forcedRail?.matches;
        return attr('reader') === 'open' || shell.hasAttribute('data-reading');
      }

      function refresh() {
        const cfg = config();
        splitter.setAttribute('aria-orientation', cfg.vertical ? 'horizontal' : 'vertical');
        splitter.setAttribute('aria-controls', cfg.target.getAttribute('id'));
        splitter.setAttribute('aria-valuemin', cfg.min);
        splitter.setAttribute('aria-valuemax', cfg.max);
        splitter.setAttribute('aria-valuenow', clamp(current(cfg), cfg.min, cfg.max));
      }

      function resize(cfg, value) {
        const size = clamp(value, cfg.min, cfg.max);
        const cssSize = size + 'px';
        shell.style.setProperty(cfg.key, cssSize);
        splitter.setAttribute('aria-valuenow', size);
        queueSave(cfg.key, cssSize);
      }

      function toggle() {
        if (nav) toggleNavRail();
        else setReader(attr('reader') === 'closed' && !shell.hasAttribute('data-reading'));
      }

      refreshSplitters.push(refresh);
      splitter.addEventListener('dblclick', toggle);
      splitter.addEventListener('keydown', event => {
        const cfg = config();
        const positive = cfg.vertical ? 'ArrowDown' : 'ArrowRight';
        const negative = cfg.vertical ? 'ArrowUp' : 'ArrowLeft';
        const step = cfg.direction * (event.shiftKey ? 64 : 16);
        if (event.key === 'Enter') toggle();
        else if (!canResize(cfg.key)) return;
        else if (event.key === positive) resize(cfg, current(cfg) + step);
        else if (event.key === negative) resize(cfg, current(cfg) - step);
        else if (event.key === 'Home') resize(cfg, cfg.min);
        else if (event.key === 'End') resize(cfg, cfg.max);
        else return;
        event.preventDefault();
      });

      const position = (event, cfg) => cfg.vertical ? event.clientY : event.clientX;
      splitter.addEventListener('pointerdown', event => {
        const cfg = config();
        if (event.button !== 0 || drag || !canResize(cfg.key)) return;
        splitter.setPointerCapture(event.pointerId);
        splitter.setAttribute('data-dragging', '');
        drag = { id: event.pointerId, cfg, start: position(event, cfg), size: current(cfg) };
      });
      splitter.addEventListener('pointermove', event => {
        if (drag?.id !== event.pointerId || !canResize(drag.cfg.key)) return;
        const delta = position(event, drag.cfg) - drag.start;
        resize(drag.cfg, drag.size + drag.cfg.direction * delta);
      });
      splitter.addEventListener('lostpointercapture', event => {
        if (drag?.id !== event.pointerId) return;
        drag = undefined;
        splitter.removeAttribute('data-dragging');
      });
    }

    for (const child of shell.children) {
      if (child.matches('[data-slot="pane-splitter"]')) bindSplitter(child);
    }
    refreshSplitters.forEach(refresh => refresh());
    if (window.ResizeObserver) {
      new window.ResizeObserver(() => refreshSplitters.forEach(refresh => refresh())).observe(shell);
    }
    markFocus(pane('list'));
    for (const link of itemList?.querySelectorAll(itemLinkSelector) || []) link.tabIndex = -1;
    const initialRow = selected();
    if (initialRow && attr('reader') !== 'closed' &&
      readerContent?.getAttribute('data-item-id') !== initialRow.getAttribute('data-item-id')) {
      read(initialRow);
    }

    for (const type of ['focusin', 'pointerdown']) {
      shell.addEventListener(type, event => {
        const focused = event.target.closest(paneSelector);
        if (panes.includes(focused)) markFocus(focused);
      });
    }

    itemList?.addEventListener('click', event => {
      const row = event.target.closest(rowSelector);
      if (!row) return;
      if (event.target.closest(itemLinkSelector)) {
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || (event.button ?? 0) !== 0) return;
        event.preventDefault();
      }
      selectRow(row, true);
    });
    itemList?.addEventListener('keydown', event => {
      if (event.isComposing || event.ctrlKey || event.metaKey || event.altKey) return;
      const row = event.target.closest(rowSelector);
      if (!row) return;
      const rows = Array.from(itemList.querySelectorAll(rowSelector));
      const index = rows.indexOf(row);
      let next;
      switch (event.key) {
        case 'ArrowDown': case 'j': next = Math.min(rows.length - 1, index + 1); break;
        case 'ArrowUp': case 'k': next = Math.max(0, index - 1); break;
        case 'Home': next = 0; break;
        case 'End': next = rows.length - 1; break;
        case 'Enter': selectRow(row, true); break;
        default: return;
      }
      if (next !== undefined) selectRow(rows[next], false);
      event.preventDefault();
    });

    menu?.addEventListener('change', event => {
      const { name, value, checked, disabled } = event.target;
      if (disabled) return;
      if (name === 'mirror') setPreference(name, checked);
      else if (name === 'reader') setReader(checked);
      else if (checked && Object.hasOwn(choices, name) && choices[name].includes(value)) setPreference(name, value);
    });
    menu?.addEventListener('submit', event => event.preventDefault());
    menu?.querySelector('[data-reset-view]')?.addEventListener('click', resetPreferences);
    viewToggle?.addEventListener('click', () => showMenu(menu?.hidden));
    navToggle?.addEventListener('click', () => {
      const opening = !shell.hasAttribute('data-nav-open');
      showNav(opening);
      if (opening) pane('nav')?.focus();
    });
    shell.querySelector('[data-sources-back]')?.addEventListener('click', event => {
      event.preventDefault();
      showNav(true);
      pane('nav')?.focus();
    });
    shell.querySelector('[data-collapse="nav"]')?.addEventListener('click', toggleNavRail);
    shell.querySelector('[data-back]')?.addEventListener('click', event => {
      event.preventDefault();
      leaveReader();
    });
    shell.querySelector('[data-collapse="reader"]')?.addEventListener('click', () => {
      if (attr('layout') === 'list-first' || phone?.matches) leaveReader();
      else {
        setReader(false);
        if (!visible(pane('reader'))) (selected() || pane('list'))?.focus();
      }
    });

    shell.addEventListener('keydown', event => {
      if (event.defaultPrevented || event.target.closest(shellSelector) !== shell) return;
      if (event.key === 'F6') cycleFocus(event.shiftKey);
      else if (event.key !== 'Escape') return;
      else if (menu && !menu.hidden) showMenu(false, true);
      else if (phone?.matches && shell.hasAttribute('data-nav-open')) {
        showNav(false);
        navToggle?.focus();
      } else if (shell.hasAttribute('data-reading')) leaveReader();
      else return;
      event.preventDefault();
    });

    document.addEventListener('click', event => {
      if (menu && !menu.hidden && !menu.contains(event.target) && !viewToggle?.contains(event.target)) {
        showMenu(false);
      }
    });
  }

  window.Kit = window.Kit || {};
  window.Kit.paneShell = paneShell;
  function initialize() {
    document.querySelectorAll(shellSelector).forEach(paneShell);
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize);
  else initialize();
})(window, document);
