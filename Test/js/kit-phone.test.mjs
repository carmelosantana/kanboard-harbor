import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createContext, runInContext } from 'node:vm';

const core = readFileSync(new URL('../../Assets/js/kit.js', import.meta.url), 'utf8');
const phone = readFileSync(new URL('../../Assets/js/kit-phone.js', import.meta.url), 'utf8');
const dock = readFileSync(new URL('../../Assets/js/kit-dock.js', import.meta.url), 'utf8');

function target() {
  const listeners = new Map();
  return {
    addEventListener(type, listener) {
      if (!listeners.has(type)) listeners.set(type, new Set());
      listeners.get(type).add(listener);
    },
    removeEventListener(type, listener) {
      listeners.get(type)?.delete(listener);
    },
    emit(type, event) {
      for (const listener of listeners.get(type) ?? []) listener(event);
    },
  };
}

function harness({
  tabBar = true, board = null, MutationObserver = board?.MutationObserver ?? class { observe() {} },
} = {}) {

  function tab(id, tag = 'button') {
    const button = {
      dataset: { tab: id },
      closest(selector) {
        return selector.split(',').some(part => part.trim() === `${tag}[data-tab="${id}"]`) ? this : null;
      },
    };
    return button;
  }

  function item(text, className = '') {
    const link = { textContent: text };
    return {
      link,
      matches: selector => selector === 'li:not(.no-hover)' && className !== 'no-hover',
      cloneNode(deep) { return { link: deep ? { ...link } : undefined }; },
    };
  }

  const me = tab('me');
  const create = tab('new');
  const createLink = tab('new', 'a');
  const quick = tab('quick');
  // Labels arrive translated from PHP on the tab bar; the test uses French to prove they are read.
  const bar = {
    ...target(),
    dataset: { labelPrev: 'Colonne précédente', labelNext: 'Colonne suivante' },
    contains: node => [me, create, createLink, quick].includes(node),
  };
  const menu = {
    children: [],
    replaceChildren(...children) { this.children = children; },
    append(...children) { this.children.push(...children); },
  };
  const meSheet = { querySelector: selector => selector === 'ul[data-part="menu"]' ? menu : null };
  const newSheet = {};
  const panelAction = {
    dataset: { dockAction: 'fixture.panel', panel: '/fixture/panel' },
    href: '/fixture/fallback',
  };
  const quickSheet = { ...target(), hidden: true, contains: node => node === panelAction };
  const profile = item('My profile');
  const headerMenu = { children: [profile] };
  const elements = new Map([
    ['[data-slot="tab-bar"]', tabBar ? bar : null],
    ['#harbor-phone-me', meSheet],
    ['#harbor-phone-new', newSheet],
    ['#harbor-phone-quick', quickSheet],
    ['header .menus-container > .dropdown:last-child > ul', headerMenu],
  ]);
  const document = {
    ...target(),
    readyState: 'loading',
    dispatchEvent(event) {
      this.emit(event.type, event);
      return !event.defaultPrevented;
    },
    querySelector: selector => elements.get(selector) ?? null,
    querySelectorAll: () => [],
  };
  if (board) {
    const querySelector = document.querySelector;
    document.querySelector = selector => board.parent.querySelector(selector) ?? querySelector(selector);
    document.createElement = board.createElement;
    board.parent.parentElement = document;
  }
  const window = { MutationObserver };
  const context = createContext({ window, document, CustomEvent, URL });
  runInContext(core, context);
  const popups = [];
  window.Kit.popup = (anchor, panel, { preset }) => {
    const popup = { anchor, panel, preset, opens: 1 };
    popups.push(popup);
    panel.hidden = false;
    return {
      open() { popup.opens++; panel.hidden = false; },
      close() { panel.hidden = true; },
    };
  };
  runInContext(phone, context);

  return {
    Kit: window.Kit, document, me, create, createLink, quick, quickSheet, menu, meSheet, newSheet,
    profile, headerMenu, popups, item,
    loadDock(fetch) {
      const desktopAction = { ...panelAction };
      const collapse = { getAttribute() {}, setAttribute() {} };
      elements.set('[data-slot="dock"]', {
        offsetHeight: 0,
        querySelectorAll: () => [desktopAction],
        querySelector: () => collapse,
        contains: node => [desktopAction, collapse].includes(node),
        toggleAttribute() {},
      });
      document.documentElement = { style: { setProperty() {} } };
      window.location = { origin: 'https://kanboard.test' };
      window.Kit.roving = () => {};
      window.fetch = fetch;
      runInContext(dock, context);
      document.emit('DOMContentLoaded');
    },
    clickQuickPanel(props) {
      const event = {
        button: 0,
        target: { closest: selector => selector.includes('a[data-dock-action]') ? panelAction : null },
        preventDefault() { this.defaultPrevented = true; },
        ...props,
      };
      quickSheet.emit('click', event);
      document.emit('click', event);
      return event;
    },
    click(button) {
      // Click the icon inside the button to exercise delegated tab lookup.
      const event = { target: { closest: selector => button.closest(selector) } };
      bar.emit('click', event);
      document.emit('click', event);
    },
  };
}

test('Quick opens its dialog and closes it before the delegated dock panel opens', () => {
  const h = harness();
  const requests = [];
  h.loadDock(url => {
    requests.push([url, h.quickSheet.hidden]);
    return new Promise(() => {});
  });

  h.click(h.quick);
  assert.deepEqual(h.popups, [{ anchor: h.quick, panel: h.quickSheet, preset: 'dialog', opens: 1 }]);
  assert.equal(h.quickSheet.hidden, false);
  assert.equal(h.clickQuickPanel({ metaKey: true }).defaultPrevented, undefined);
  assert.equal(h.quickSheet.hidden, false);
  assert.deepEqual(requests, []);

  assert.equal(h.clickQuickPanel().defaultPrevented, true);
  assert.equal(h.quickSheet.hidden, true);
  assert.deepEqual(requests, [['/fixture/panel', true]]);
  h.click(h.quick);
  assert.equal(h.popups[0].opens, 2);
});

test('Me refreshes deep copies of the user menu on each open without duplicates', () => {
  const h = harness();
  h.Kit.phone.sheets(h.document);
  h.Kit.phone.sheets(h.document);
  h.click(h.me);
  assert.deepEqual(h.popups, [{ anchor: h.me, panel: h.meSheet, preset: 'dialog', opens: 1 }]);
  assert.deepEqual(h.menu.children.map(item => item.link.textContent), ['My profile']);
  assert.notEqual(h.menu.children[0], h.profile);
  assert.notEqual(h.menu.children[0].link, h.profile.link);

  h.headerMenu.children.push(h.item('Install app'));
  h.click(h.me);
  assert.deepEqual(h.menu.children.map(item => item.link.textContent), ['My profile', 'Install app']);
  assert.deepEqual(h.popups, [{ anchor: h.me, panel: h.meSheet, preset: 'dialog', opens: 2 }]);
});

function boardFixture() {
  const observers = [];
  class MutationObserver {
    constructor(callback) {
      this.callback = callback;
      this.targets = new Map();
      observers.push(this);
    }
    observe(node, options) { this.targets.set(node, options); }
    disconnect() { this.targets.clear(); }
  }

  function notify(node, type = 'childList') {
    for (const observer of observers) {
      for (let ancestor = node; ancestor; ancestor = ancestor.parentElement) {
        const options = observer.targets.get(ancestor);
        if (options?.[type] && (ancestor === node || options.subtree)) {
          observer.callback([{ type, target: node, addedNodes: [] }]);
          break;
        }
      }
    }
  }

  function createElement(tagName) {
    const attributes = new Map();
    return {
      ...target(), tagName, dataset: {}, children: [], hidden: false, disabled: false, textContent: '',
      // Like the DOM: setAttribute stores a string, so undefined becomes "undefined".
      setAttribute: (name, value) => attributes.set(name, String(value)),
      getAttribute: name => attributes.has(name) ? attributes.get(name) : null,
      append(...children) { this.children.push(...children); },
      click() { if (!this.disabled) this.emit('click'); },
    };
  }

  function header(id, title, count, offsetLeft, className = '') {
    return {
      dataset: { columnId: id },
      hidden: false,
      classList: { contains: name => className === name },
      offsetLeft,
      querySelector(selector) {
        if (selector === '.board-column-title') {
          return title && { textContent: title + ' Hide this column', querySelector: () => ({ textContent: title }) };
        }
        if (selector === '#task-number-column-' + id && count !== null) {
          return { textContent: 'Task count ' + count };
        }
        return null;
      },
    };
  }

  const row = (...headers) => ({
    querySelectorAll: selector => selector === 'th.board-column-header[data-column-id]' ? headers : [],
  });
  const parent = {
    children: [],
    querySelector(selector) {
      if (selector === '#board-container') return this.children.find(node => node.id === 'board-container');
      if (selector === '[data-slot="column-switcher"]') return this.children.find(node => node.dataset?.slot === 'column-switcher');
      return null;
    },
  };
  function container(...rows) {
    return {
      ...target(), id: 'board-container', parentElement: parent, rows, scrollLeft: 0,
      contains(node) { return node === this; },
      before(node) { parent.children.splice(parent.children.indexOf(this), 0, node); },
      querySelector(selector) {
        if (selector === '#board') return { rows: this.rows };
        return null;
      },
      scrollTo(left, top) { this.scrollLeft = left; this.emit('scroll', { top }); },
    };
  }
  const backlog = header('1', 'Backlog', 4, 0);
  const doing = header('2', 'Doing', 2, 350);
  const done = header('3', 'Done', 7, 700);
  const later = header('1', 'Backlog', 99, 0);
  const board = container(row(backlog, doing, done), row(later));
  parent.children.push(board);
  return { parent, board, row, header, container, notify, MutationObserver, createElement };
}

test('switcher tracks the first header row as buttons and touch scrolling move the board', () => {
  const fixture = boardFixture();
  const { document, Kit } = harness({ board: fixture });
  const { board, parent } = fixture;
  Kit.phone.columns(document);
  const switcher = parent.querySelector('[data-slot="column-switcher"]');
  assert.ok(switcher, 'Expected a column switcher');
  assert.deepEqual(parent.children, [switcher, board]);
  const part = name => switcher.children.flatMap(node => [node, ...node.children]).find(node => node.dataset.part === name);
  const label = part('label');
  const count = part('count');
  const prev = part('prev');
  const next = part('next');
  assert.equal(prev.getAttribute('aria-label'), 'Colonne précédente');
  assert.equal(next.getAttribute('aria-label'), 'Colonne suivante');
  assert.equal(label.textContent, 'Backlog');
  assert.equal(count.textContent, '4');
  assert.equal(prev.disabled, true);

  next.click();
  assert.equal(board.scrollLeft, 350);
  assert.equal(label.textContent, 'Doing');
  assert.equal(count.textContent, '2');
  assert.equal(prev.disabled, false);
  assert.equal(next.disabled, false);

  board.scrollLeft = 700;
  board.emit('scroll');
  assert.equal(label.textContent, 'Done');
  assert.equal(count.textContent, '7');
  assert.equal(next.disabled, true);
  prev.click();
  assert.equal(board.scrollLeft, 350);
});

test('switcher skips hidden columns and follows refreshed board headers', () => {
  const fixture = boardFixture();
  const { document, Kit } = harness({ board: fixture });
  const { board, parent, header, row, container, notify } = fixture;
  Kit.phone.columns(document);
  const switcher = parent.querySelector('[data-slot="column-switcher"]');
  assert.ok(switcher, 'Expected a column switcher');
  const part = name => switcher.children.flatMap(node => [node, ...node.children]).find(node => node.dataset.part === name);
  const first = header('1', 'Ready', 5, 0);
  const collapsed = header('2', 'Collapsed', 8, 350, 'board-column-header-collapsed');
  const hidden = header('3', 'Hidden', 9, 380);
  hidden.hidden = true;
  const last = header('4', 'Shipped', 3, 380);
  board.rows = [row(first, collapsed, hidden, last), row(header('5', 'Later lane', 12, 730))];
  Kit.phone.columns(document);
  assert.deepEqual(parent.children, [switcher, board]);
  assert.equal(part('label').textContent, 'Ready');
  part('next').click();
  assert.equal(board.scrollLeft, 380);
  assert.equal(part('label').textContent, 'Shipped');
  assert.equal(part('next').disabled, true);

  board.rows = [row(header('1', 'Needs review', 10, 0))];
  notify(board);
  assert.equal(part('label').textContent, 'Needs review');
  assert.equal(part('count').textContent, '10');

  // Kanboard uses a blank sizing row on boards with multiple swimlanes.
  const sizing = header('1', '', null, 0, 'board-column-header-first');
  const replacement = container(row(sizing), row(), row(header('1', 'New backlog', 6, 0)));
  parent.children[1] = replacement;
  notify(parent);
  assert.deepEqual(parent.children, [switcher, replacement]);
  assert.equal(part('label').textContent, 'New backlog');
  assert.equal(part('count').textContent, '6');
});

test('Me skips the no-hover name row', () => {
  const h = harness();
  h.headerMenu.children.unshift(h.item('User name', 'no-hover'));
  h.Kit.phone.sheets(h.document);
  h.click(h.me);
  assert.deepEqual(h.menu.children.map(item => item.link.textContent), ['My profile']);
});

test('DOMContentLoaded enables the New picker button and leaves the New link alone', () => {
  const h = harness();
  assert.equal(typeof h.Kit.phone?.sheets, 'function');
  h.document.emit('DOMContentLoaded');
  h.click(h.createLink);
  assert.deepEqual(h.popups, []);
  h.click(h.create);
  assert.deepEqual(h.popups, [{ anchor: h.create, panel: h.newSheet, preset: 'dialog', opens: 1 }]);
});

test('sheets does nothing without a tab bar', () => {
  const h = harness({ tabBar: false });
  assert.doesNotThrow(() => h.Kit.phone.sheets(h.document));
  h.click(h.me);
  assert.deepEqual(h.popups, []);
});

function subtaskTable() {
  const row = (...cells) => ({ cells });
  const header = textContent => ({ tagName: 'TH', textContent, colSpan: 1 });
  const cell = (colSpan = 1) => ({ tagName: 'TD', colSpan, dataset: {} });
  const heading = row(header(' Title '), header('Assignee'), header(''), header('Time tracking'));
  const first = row(cell(), cell(), cell(), cell());
  const second = row(cell(), cell(2), cell());
  return {
    table: {
      tHead: { rows: [heading] },
      rows: [heading, first, second],
      matches: selector => selector === 'table.subtasks-table',
    },
    first, second,
  };
}

test('subtask labels match header positions on every row and skip a colspan', () => {
  const { Kit } = harness();
  const { table, first, second } = subtaskTable();
  const root = { querySelectorAll: selector => selector === 'table.subtasks-table' ? [table] : [] };
  const labels = row => row.cells.map(cell => cell.dataset.label);
  Kit.phone.labels(root);
  assert.deepEqual(labels(first), ['Title', 'Assignee', undefined, 'Time tracking']);
  assert.deepEqual(labels(second), ['Title', undefined, 'Time tracking']);
  first.cells.forEach(cell => Object.freeze(cell.dataset));
  second.cells.forEach(cell => Object.freeze(cell.dataset));
  Kit.phone.labels(root);
  assert.deepEqual(labels(second), ['Title', undefined, 'Time tracking']);
});

test('subtask labels refresh when core inserts a modal or replaces table rows', () => {
  let notify;
  class MutationObserver {
    constructor(callback) { notify = callback; }
    observe() {}
    disconnect() {}
  }
  const { document } = harness({ MutationObserver });
  const { table, first } = subtaskTable();
  const tables = [];
  document.querySelectorAll = selector => selector === 'table.subtasks-table' ? tables : [];
  document.emit('DOMContentLoaded');

  tables.push(table);
  const modal = { querySelector: selector => selector === 'table.subtasks-table' ? table : null };
  notify([{ type: 'childList', target: document, addedNodes: [modal] }]);
  assert.equal(first.cells[3].dataset.label, 'Time tracking');

  const replacement = subtaskTable().first;
  table.rows[1] = replacement;
  const body = { closest: selector => selector === 'table.subtasks-table' ? table : null };
  notify([{ type: 'childList', target: body, addedNodes: [replacement] }]);
  assert.equal(replacement.cells[1].dataset.label, 'Assignee');
});

test('column switcher labels come from PHP, not English literals in the script', () => {
  assert.doesNotMatch(phone, /Previous column|Next column/);
  assert.match(phone, /labelPrev/);
  assert.match(phone, /labelNext/);
});

test('switcher on a board without a tab bar keeps the glyphs and sets no aria-label', () => {
  const fixture = boardFixture();
  const { document, Kit } = harness({ tabBar: false, board: fixture });
  Kit.phone.columns(document);
  const switcher = fixture.parent.querySelector('[data-slot="column-switcher"]');
  const part = name => switcher.children.flatMap(node => [node, ...node.children]).find(node => node.dataset.part === name);
  for (const [name, glyph] of [['prev', '‹'], ['next', '›']]) {
    assert.equal(part(name).getAttribute('aria-label'), null, `${name} has no aria-label`);
    assert.equal(part(name).textContent, glyph);
  }
});

test('the active view tab scrolls into view only when the strip overflows', () => {
  const { document, Kit } = harness();
  const calls = [];
  const active = { scrollIntoView: options => calls.push(options) };
  const strip = { scrollWidth: 444, clientWidth: 390, querySelector: selector => selector === 'li.active' ? active : null };
  document.querySelector = selector => selector === 'ul.views' ? strip : null;
  Kit.phone.tabs(document);
  assert.equal(JSON.stringify(calls), JSON.stringify([{ block: 'nearest', inline: 'nearest' }]));

  strip.scrollWidth = 390;
  Kit.phone.tabs(document);
  assert.equal(calls.length, 1, 'no scroll when every tab fits');
});

test('tabs ignores pages without a view strip or an active tab', () => {
  const { document, Kit } = harness();
  document.querySelector = () => null;
  assert.doesNotThrow(() => Kit.phone.tabs(document));
  document.querySelector = selector => selector === 'ul.views' ? { scrollWidth: 500, clientWidth: 390, querySelector: () => null } : null;
  assert.doesNotThrow(() => Kit.phone.tabs(document));
});
