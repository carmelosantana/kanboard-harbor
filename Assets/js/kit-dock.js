(function (window, document) {
  'use strict';

  const actionSelector = 'a[data-dock-action]';
  const collapseSelector = '[data-dock-collapse]';
  const storageKey = 'harbor.dock.collapsed';
  const panelKey = 'harbor.dock.panel';
  const urlAttribute = /^(href|src|action|formaction|xlink:href)$/;
  const blockedAttributes = new Set([
    'style', 'autofocus', 'form', 'ping', 'srcset', 'imagesizes', 'background', 'poster', 'formtarget', 'target',
    'popovertarget', 'popovertargetaction', 'commandfor', 'command', 'data-slot', 'data-popup-preset',
  ]);
  const namedControl = /^(input|select|textarea|button|output|fieldset)$/;

  function modified(event) {
    return event.altKey || event.ctrlKey || event.metaKey || event.shiftKey;
  }

  function panelUrl(raw) {
    if (!raw) return null;
    try {
      const url = new URL(raw, window.location.origin);
      if (url.origin !== window.location.origin || !/^https?:$/.test(url.protocol)) return null;
      return raw.startsWith('/') ? raw : url.href;
    } catch {
      return null;
    }
  }

  function isLocalFragmentUrl(value) {
    try {
      const url = new URL(value.replace(/[\u0000- ]/g, ''), window.location.href);
      return /^https?:$/.test(url.protocol) && url.origin === window.location.origin;
    } catch {
      return false;
    }
  }

  function stripActiveContent(fragment) {
    for (const node of fragment.querySelectorAll('*')) {
      if (node.matches('script, iframe, frame, object, embed, base, meta, link, style, animate, set, animateMotion, animateTransform')) {
        node.remove();
        continue;
      }
      for (const { name, value } of Array.from(node.attributes)) {
        const attribute = name.toLowerCase();
        if (attribute.startsWith('on') || blockedAttributes.has(attribute)
            || (urlAttribute.test(attribute) && !isLocalFragmentUrl(value))
            || (attribute === 'id' && (value === 'modal-overlay' || document.getElementById(value)))
            || (attribute === 'name' && (!namedControl.test(node.localName)
                || value === 'Kit' || value === 'kit' || Object.hasOwn(window, value)))) {
          node.removeAttribute(name);
        }
      }
      if (node.localName === 'template' && node.content) stripActiveContent(node.content);
    }

    // Resolve references after filtering IDs so removed targets cannot bind to the host.
    for (const node of fragment.querySelectorAll('[for], [list]')) {
      for (const attribute of ['for', 'list']) {
        const id = node.getAttribute(attribute);
        if (id !== null && !fragment.getElementById(id)) node.removeAttribute(attribute);
      }
    }
  }

  function rememberPanel(id) {
    try {
      if (id === null) window.sessionStorage.removeItem(panelKey);
      else window.sessionStorage.setItem(panelKey, id);
    } catch {
      // Storage can be disabled by the browser.
    }
  }

  function init() {
    const nav = document.querySelector('[data-slot="dock"]');
    if (!nav) return;

    const actions = Array.from(nav.querySelectorAll(actionSelector));
    const collapse = nav.querySelector(collapseSelector);
    const quickSheet = document.querySelector('#harbor-phone-quick');
    const items = [...actions, collapse];
    const root = document.documentElement;
    const collapseLabel = collapse.getAttribute('aria-label');
    let collapsed = false;
    let active;

    function panelEvent(state, id) {
      document.dispatchEvent(new CustomEvent('harbor:dock:panel-' + state, { detail: { id } }));
    }

    function close() {
      if (!active) return;
      const { action, id, panel } = active;
      active = null;
      panel?.remove();
      rememberPanel(null);
      const trigger = nav.offsetHeight ? (action.hidden ? collapse : action) : document.querySelector('button[data-tab="quick"]');
      trigger?.focus();
      if (panel) panelEvent('close', id);
    }

    async function loadPanel(request, url) {
      let html;
      try {
        const response = await window.fetch(url, {
          credentials: 'same-origin',
          headers: { 'X-Requested-With': 'XMLHttpRequest' },
          mode: 'same-origin',
          redirect: 'error',
        });
        if (active !== request) return;
        if (response.status !== 200) throw new Error('Panel request failed');
        html = await response.text();
      } catch {
        if (active !== request) return;
        if (request.restoring) {
          active = null;
          rememberPanel(null);
          return;
        }
        close();
        window.location.href = request.action.href;
        return;
      }
      if (active !== request) return;

      const fragment = document.createElement('template');
      fragment.innerHTML = html;
      stripActiveContent(fragment.content);

      const panel = document.createElement('section');
      panel.setAttribute('data-slot', 'dock-panel');
      panel.setAttribute('role', 'dialog');
      panel.setAttribute('aria-modal', 'false');
      panel.setAttribute('aria-label', request.action.getAttribute('aria-label'));
      const button = document.createElement('button');
      button.type = 'button';
      button.textContent = 'Close';
      button.addEventListener('click', close);
      panel.append(button, fragment.content);

      request.panel = panel;
      document.body.append(panel);
      rememberPanel(request.id);
      if (!request.restoring) button.focus();
      panelEvent('open', request.id);
    }

    function open(id) {
      return openPanel(id, false);
    }

    function openPanel(id, restoring) {
      if (active?.id === id) {
        close();
        return true;
      }
      const action = actions.find(item => item.dataset.dockAction === id);
      const url = panelUrl(action?.dataset.panel);
      if (!url) return false;

      close();
      // A close listener can start another request synchronously.
      if (!active) {
        active = { action, id, restoring };
        loadPanel(active, url);
      }
      return true;
    }

    function activate(action) {
      const id = action.dataset.dockAction;
      const event = new CustomEvent('harbor:dock:action', { cancelable: true, detail: { id } });
      if (document.dispatchEvent(event) && !open(id)) window.location.href = action.href;
    }

    window.Kit.dock = { open, close };

    function updateOffset() {
      root.style.setProperty('--dock-offset', nav.offsetHeight + 'px');
    }

    function setCollapsed(value) {
      collapsed = value;
      nav.toggleAttribute('data-collapsed', value);
      collapse.setAttribute('aria-expanded', String(!value));
      collapse.setAttribute('aria-label', value ? 'Show quick actions' : collapseLabel);
      actions.forEach(action => { action.hidden = value; });
      updateOffset();
    }

    try {
      collapsed = window.localStorage.getItem(storageKey) === '1';
    } catch {
      // Storage can be disabled by the browser.
    }
    setCollapsed(collapsed);

    // Reuse menu navigation while preserving the native link and button roles.
    window.Kit.roving({
      querySelectorAll: () => items,
      addEventListener(type, listener) {
        nav.addEventListener(type, event => {
          if (event.key.length > 1) listener(event);
        });
      },
    });

    document.addEventListener('click', event => {
      if (event.defaultPrevented || event.button !== 0 || modified(event)) return;
      const item = event.target.closest?.(actionSelector + ', ' + collapseSelector);
      if (!item || (!nav.contains(item) && !quickSheet?.contains(item))) return;

      event.preventDefault();
      if (item !== collapse) {
        activate(item);
        return;
      }

      setCollapsed(!collapsed);
      items.forEach(button => { button.tabIndex = button === collapse ? 0 : -1; });
      try {
        window.localStorage.setItem(storageKey, collapsed ? '1' : '0');
      } catch {
        // The current page still remembers the state.
      }
    });

    document.addEventListener('keydown', event => {
      if (event.defaultPrevented || event.isComposing || event.repeat || modified(event)) return;
      if (event.key === 'Escape') {
        const panel = active?.panel;
        const focused = document.activeElement;
        if (panel && (panel.contains(focused) || nav.contains(focused))) {
          event.preventDefault();
          close();
        }
        return;
      }
      if (root.dataset.singleKeys === 'off' || !nav.offsetHeight
          || active?.panel?.contains(event.target)
          || event.target.isContentEditable || event.target.closest?.('input, textarea, select, [contenteditable]')) return;
      const action = actions.find(item => item.dataset.key === event.key);
      if (!action) return;

      event.preventDefault();
      activate(action);
    });

    if (window.ResizeObserver) new window.ResizeObserver(updateOffset).observe(nav);

    let saved = null;
    try {
      saved = window.sessionStorage.getItem(panelKey);
    } catch {
      // The dock still opens panels without session storage.
    }
    if (saved !== null && !openPanel(saved, true)) rememberPanel(null);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
}(window, document));
