(function (window, document) {
  'use strict';

  const Kit = window.Kit;
  const wiredBars = new WeakSet();
  const userMenu = 'header .menus-container > .dropdown:last-child > ul';

  function sheets(root) {
    const bar = root.querySelector('[data-slot="tab-bar"]');
    if (!bar || wiredBars.has(bar)) return;
    wiredBars.add(bar);

    const popups = new WeakMap();
    bar.addEventListener('click', event => {
      const button = event.target.closest?.('button[data-tab="me"], button[data-tab="new"]');
      if (!button || !bar.contains(button)) return;

      const panel = root.querySelector('#harbor-phone-' + button.dataset.tab);
      if (!panel) return;

      if (button.dataset.tab === 'me') {
        const menu = panel.querySelector('ul[data-part="menu"]');
        const source = root.querySelector(userMenu);
        const items = Array.from(source?.children ?? [])
          .filter(item => item.matches('li:not(.no-hover)'))
          .map(item => item.cloneNode(true));
        menu?.replaceChildren(...items);
      }

      const popup = popups.get(button);
      if (popup) popup.open();
      else popups.set(button, Kit.popup(button, panel, { preset: 'dialog' }));
    });
  }

  Kit.phone = { sheets, columns() {}, labels() {} };

  function initialize() {
    Kit.phone.sheets(document);
    Kit.phone.columns(document);
    Kit.phone.labels(document);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initialize);
  } else {
    initialize();
  }
})(window, document);
