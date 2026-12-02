(function (window, document) {
  'use strict';

  const actionSelector = 'a[data-dock-action]';
  const collapseSelector = '[data-dock-collapse]';
  const storageKey = 'harbor.dock.collapsed';

  function modified(event) {
    return event.altKey || event.ctrlKey || event.metaKey || event.shiftKey;
  }

  function activate(action) {
    const event = new CustomEvent('harbor:dock:action', {
      cancelable: true,
      detail: { id: action.dataset.dockAction },
    });
    if (document.dispatchEvent(event)) window.location.href = action.href;
  }

  function init() {
    const nav = document.querySelector('[data-slot="dock"]');
    if (!nav) return;

    const actions = Array.from(nav.querySelectorAll(actionSelector));
    const collapse = nav.querySelector(collapseSelector);
    const items = [...actions, collapse];
    const root = document.documentElement;
    const collapseLabel = collapse.getAttribute('aria-label');
    let collapsed = false;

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
      if (!item || !nav.contains(item)) return;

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
      if (event.defaultPrevented || event.isComposing || event.repeat || modified(event)
          || root.dataset.singleKeys === 'off' || !nav.offsetHeight
          || event.target.isContentEditable || event.target.closest?.('input, textarea, select, [contenteditable]')) return;
      const action = actions.find(item => item.dataset.key === event.key);
      if (!action) return;

      event.preventDefault();
      activate(action);
    });

    if (window.ResizeObserver) new window.ResizeObserver(updateOffset).observe(nav);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
}(window, document));
