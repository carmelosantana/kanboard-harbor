(function (window, document) {
  'use strict';

  const Kit = window.Kit;
  const wiredBars = new WeakSet();
  const switchers = new WeakMap();
  const refreshObservers = new WeakMap();
  const userMenu = 'header .menus-container > .dropdown:last-child > ul';
  const subtaskTable = 'table.subtasks-table';

  function sheets(root) {
    const bar = root.querySelector('[data-slot="tab-bar"]');
    if (!bar || wiredBars.has(bar)) return;
    wiredBars.add(bar);

    const popups = new WeakMap();
    bar.addEventListener('click', event => {
      const button = event.target.closest?.('button[data-tab="me"], button[data-tab="new"], button[data-tab="quick"]');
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

      let popup = popups.get(button);
      if (popup) {
        popup.open();
        return;
      }
      popup = Kit.popup(button, panel, { preset: 'dialog' });
      popups.set(button, popup);

      if (button.dataset.tab === 'quick') {
        panel.addEventListener('click', click => {
          if (click.defaultPrevented || click.button !== 0 || click.altKey || click.ctrlKey || click.metaKey || click.shiftKey) return;
          const action = click.target.closest?.('a[data-dock-action]');
          // Release the sheet's focus trap before the dock handles the click on document.
          if (action?.dataset.panel && Kit.dock?.open) popup.close();
        });
      }
    });
  }

  function boardColumns(container) {
    const rows = container.querySelector('#board')?.rows ?? [];
    // Multi-swimlane boards start with a blank sizing row and a swimlane heading.
    for (const row of rows) {
      const headers = Array.from(row.querySelectorAll('th.board-column-header[data-column-id]'))
        .filter(header => !header.classList.contains('board-column-header-first'));
      if (!headers.length) continue;

      return headers.filter(header => !header.hidden && !header.classList.contains('board-column-header-collapsed'))
        .map(header => {
          const title = header.querySelector('.board-column-title');
          const count = header.querySelector('#task-number-column-' + header.dataset.columnId);
          return {
            header,
            title: (title?.querySelector('.dropdown-menu') ?? title)?.textContent.trim() ?? '',
            count: count?.textContent.trim().match(/\d+$/)?.[0] ?? '0',
          };
        });
    }
    return [];
  }

  function makeSwitcher(names) {
    const bar = document.createElement('div');
    bar.dataset.slot = 'column-switcher';
    const status = document.createElement('div');
    status.setAttribute('role', 'status');
    const label = document.createElement('span');
    label.dataset.part = 'label';
    const count = document.createElement('span');
    count.dataset.part = 'count';
    status.append(label, count);

    let container;
    let entries = [];
    let index = 0;
    const prev = button('prev', names.prev, '‹', -1);
    const next = button('next', names.next, '›', 1);
    bar.append(prev, status, next);

    function button(part, name, text, step) {
      const control = document.createElement('button');
      control.type = 'button';
      control.dataset.part = part;
      if (name) control.setAttribute('aria-label', name);
      control.textContent = text;
      control.addEventListener('click', () => {
        const destination = index + step;
        if (!entries[destination]) return;
        container.scrollTo(entries[destination].header.offsetLeft, 0);
        show(destination);
      });
      return control;
    }

    function show(position) {
      index = position;
      const entry = entries[index];
      if (!entry) return;
      if (label.textContent !== entry.title) label.textContent = entry.title;
      if (count.textContent !== entry.count) count.textContent = entry.count;
      prev.disabled = index === 0;
      next.disabled = index === entries.length - 1;
    }

    function syncScroll() {
      let closest = 0;
      let distance = Infinity;
      const left = container.scrollLeft;
      entries.forEach(({ header }, position) => {
        const gap = Math.abs(header.offsetLeft - left);
        if (gap < distance) {
          distance = gap;
          closest = position;
        }
      });
      show(closest);
    }

    return function refresh(board) {
      if (board !== container) {
        container?.removeEventListener('scroll', syncScroll);
        if (!container) board.before(bar);
        container = board;
        container.addEventListener('scroll', syncScroll, { passive: true });
      }
      entries = boardColumns(container);
      bar.hidden = entries.length === 0;
      syncScroll();
    };
  }

  function columns(root) {
    const board = root.querySelector('#board-container');
    if (!board?.parentElement) return;
    const parent = board.parentElement;
    if (!switchers.has(parent)) {
      // Translated in PHP (Template/kit/tab_bar.php); a public board has no tab bar and keeps the arrow glyphs.
      const tabBar = root.querySelector('[data-slot="tab-bar"]');
      const names = { prev: tabBar?.dataset.labelPrev, next: tabBar?.dataset.labelNext };
      switchers.set(parent, makeSwitcher(names));
    }
    switchers.get(parent)(board);
    observeRefresh(root, board);
  }

  function labels(root) {
    for (const table of root.querySelectorAll(subtaskTable)) {
      const headings = [];
      for (const cell of table.tHead?.rows[0]?.cells ?? []) {
        const label = cell.textContent.trim();
        for (let index = 0; index < cell.colSpan; index++) headings.push(label);
      }
      for (const row of table.rows) {
        let column = 0;
        for (const cell of row.cells) {
          const label = cell.colSpan === 1 ? headings[column] : '';
          column += cell.colSpan;
          if (cell.tagName !== 'TD') continue;
          if (label && label !== cell.dataset.label) cell.dataset.label = label;
          if (!label && cell.dataset.label !== undefined) delete cell.dataset.label;
        }
      }
    }
  }

  function observeRefresh(root, board = null) {
    const previous = refreshObservers.get(root);
    if (previous && (!board || previous.board === board)) return;
    previous?.observer.disconnect();

    const parent = board?.parentElement;
    const observer = new window.MutationObserver(records => {
      if (board && records.some(({ target }) => target === parent || board.contains(target))) columns(root);
      if (records.some(({ type, target, addedNodes }) => type !== 'attributes' && (
        (type === 'characterData' ? target.parentElement : target)?.closest?.(subtaskTable)
        || Array.from(addedNodes).some(node => node.matches?.(subtaskTable) || node.querySelector?.(subtaskTable))
      ))) labels(root);
    });
    refreshObservers.set(root, { board, observer });
    // Core can replace a whole modal or board as well as update its contents.
    observer.observe(root, { childList: true, subtree: true, characterData: true });
    if (board) {
      observer.observe(board, { subtree: true, attributeFilter: ['class', 'hidden'] });
    }
  }

  // Keep the current view tab visible when the phone strip scrolls.
  function tabs(root) {
    const strip = root.querySelector('ul.views');
    if (!strip || strip.scrollWidth <= strip.clientWidth) return;
    strip.querySelector('li.active')?.scrollIntoView({ block: 'nearest', inline: 'nearest' });
  }

  Kit.phone = { sheets, columns, labels, tabs };

  function initialize() {
    Kit.phone.sheets(document);
    Kit.phone.columns(document);
    Kit.phone.labels(document);
    Kit.phone.tabs(document);
    observeRefresh(document);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initialize);
  } else {
    initialize();
  }
})(window, document);
