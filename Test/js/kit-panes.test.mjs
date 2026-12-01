import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const source = readFileSync(new URL('../../Assets/js/kit-panes.js', import.meta.url), 'utf8');

function loadShell(options = {}) {
  const requests = [];
  const historyCalls = [];
  const historyState = { view: 'inbox' };
  const timers = new Map();
  let now = 0;
  const document = Object.assign(new EventTarget(), { readyState: 'loading' });

  function element(attributes = {}, parent = null, tag = 'div') {
    const attrs = new Map(Object.entries(attributes));
    const children = [];
    const el = Object.assign(new EventTarget(), {
      children,
      getAttribute: name => attrs.get(name) ?? null,
      setAttribute: (name, value) => attrs.set(name, String(value)),
      removeAttribute: name => attrs.delete(name),
      hasAttribute: name => attrs.has(name),
      toggleAttribute(name, force = !attrs.has(name)) {
        if (force) el.setAttribute(name, '');
        else el.removeAttribute(name);
      },
      matches(selector) {
        return selector.split(',').some(part => {
          const [, selectorTag, name, value] = part.trim().match(/^(\w+)?\[([\w-]+)(?:="([^"]+)")?\]$/) ?? [];
          return name && (!selectorTag || selectorTag === tag)
            && (value === undefined ? attrs.has(name) : attrs.get(name) === value);
        });
      },
      closest: selector => el.matches(selector) ? el : parent?.closest(selector) ?? null,
      contains: node => el === node || children.some(child => child.contains(node)),
      querySelectorAll: selector => children.flatMap(child => [
        ...(child.matches(selector) ? [child] : []), ...child.querySelectorAll(selector),
      ]),
      querySelector: selector => el.querySelectorAll(selector)[0] ?? null,
      getBoundingClientRect: () => ({ width: 240, height: 270 }),
      focus() {
        document.activeElement = el;
        dispatch(el, 'focusin');
      },
    });
    Object.defineProperty(el, 'tabIndex', {
      get: () => Number(el.getAttribute('tabindex')),
      set: value => el.setAttribute('tabindex', value),
    });
    Object.defineProperty(el, 'href', { get: () => el.getAttribute('href') });
    el.parent = parent;
    parent?.children.push(el);
    return el;
  }

  function dispatch(target, type, props = {}) {
    const event = Object.assign(new Event(type, { cancelable: true }), props);
    Object.defineProperty(event, 'target', { value: target });
    for (let node = target; node; node = node.parent) node.dispatchEvent(event);
    document.dispatchEvent(event);
    return event;
  }

  const shell = element({
    'data-slot': 'pane-shell', 'data-layout': 'stacked', 'data-nav': 'full',
    'data-reader': 'open', 'data-flex': 'reader', 'data-rows': 'two-line',
    'data-read-url': '/read', 'data-save-url': '/save?view=mail.inbox', 'data-csrf': 'token',
    ...options.attributes,
  });
  const panes = Object.fromEntries(['nav', 'list', 'reader'].map(name =>
    [name, element({ 'data-slot': 'pane', 'data-pane': name, id: name }, shell)]));
  const splitters = {
    nav: element({ 'data-slot': 'pane-splitter', 'data-splitter': 'nav', 'aria-valuemin': '160', 'aria-valuemax': '400' }, shell),
    list: element({ 'data-slot': 'pane-splitter', 'data-splitter': 'list' }, shell),
  };
  const itemList = element({ 'data-slot': 'item-list' }, panes.list);
  const selectedIndex = options.selectedIndex ?? 0;
  const rows = (options.ids ?? ['one', 'two & three', 'four']).map((id, index) =>
    element({
      'data-slot': 'item-row', 'data-item-id': id,
      'aria-selected': String(index === selectedIndex), tabindex: index === selectedIndex ? '0' : '-1',
    }, itemList));
  const itemLinks = options.itemUrls?.map((href, index) =>
    element({ 'data-item-link': '', href }, rows[index], 'a')) ?? [];
  const content = element({ 'data-reader-content': '', ...options.readerAttributes }, panes.reader);
  const readerBack = options.backUrl
    ? element({ 'data-back': '', href: options.backUrl }, panes.reader, 'a')
    : element({ 'data-back': '', tabindex: '0' }, panes.reader, 'button');
  const sourcesBack = element({ 'data-sources-back': '', href: '?pane=sources' }, panes.list, 'a');
  const navToggle = element({ 'data-nav-toggle': '', 'aria-expanded': 'false' }, shell, 'button');
  const sourceLink = options.itemUrls ? element({ href: '?source=2' }, panes.nav, 'a') : null;
  readerBack.hidden = true;
  content.innerHTML = options.readerHtml ?? 'Select an item to read';
  const menu = element({ 'data-slot': 'view-menu' }, shell);
  const toggle = element({ 'data-view-toggle': '' }, shell);
  menu.hidden = true;
  const layout = Object.assign(element({ name: 'layout' }, menu), { name: 'layout', type: 'radio', value: 'columns', checked: true });
  const rowsSetting = Object.assign(element({ name: 'rows' }, menu), { name: 'rows', type: 'radio', value: 'one-line', checked: true });
  const sizes = new Map();
  shell.style = { setProperty: (key, value) => sizes.set(key, value), getPropertyValue: key => sizes.get(key) ?? '' };
  shell.clientHeight = 600;
  document.baseURI = 'https://board.example/';
  document.querySelectorAll = selector => shell.matches(selector) ? [shell] : [];
  const window = {
    Kit: {},
    location: new URL(document.baseURI),
    history: {
      state: historyState,
      replaceState: (...args) => historyCalls.push(['replaceState', ...args]),
      pushState: (...args) => historyCalls.push(['pushState', ...args]),
    },
    getComputedStyle: el => ({ display: el.hidden ? 'none' : 'block' }),
    setTimeout(callback, delay) {
      const id = Symbol();
      timers.set(id, { callback, time: now + delay });
      return id;
    },
    clearTimeout: id => timers.delete(id),
    fetch(url, init) {
      requests.push({ url: String(url), init });
      return options.fetch?.(url, init) ?? Promise.resolve({ ok: true, text: async () => '<p>Reader fragment</p>' });
    },
  };
  new Function('window', 'document', source)(window, document);
  document.dispatchEvent(new Event('DOMContentLoaded'));

  return {
    shell, panes, splitters, rows, content, toggle, menu, layout, rowsSetting, sizes, requests, document, dispatch,
    itemLinks, readerBack, sourcesBack, navToggle, sourceLink, historyCalls, historyState,
    key: (target, key, props) => dispatch(target, 'keydown', { key, ...props }),
    tick(ms) {
      now += ms;
      for (const [id, timer] of timers) {
        if (timer.time <= now) {
          timers.delete(id);
          timer.callback();
        }
      }
    },
  };
}

test('DOMContentLoaded binds splitter arrow keys, including the Shift step and maximum', () => {
  const { splitters: { nav }, key, sizes } = loadShell();
  key(nav, 'ArrowRight');
  assert.equal(sizes.get('--nav-w'), '256px');
  key(nav, 'ArrowRight', { shiftKey: true });
  assert.equal(sizes.get('--nav-w'), '320px');
  key(nav, 'ArrowRight', { shiftKey: true });
  key(nav, 'ArrowRight', { shiftKey: true });
  assert.equal(sizes.get('--nav-w'), '400px');
  assert.equal(nav.getAttribute('aria-valuenow'), nav.getAttribute('aria-valuemax'));
});

test('Enter toggles the reader from the list splitter', () => {
  const { shell, splitters: { list }, key } = loadShell();
  key(list, 'Enter');
  assert.equal(shell.getAttribute('data-reader'), 'closed');
  key(list, 'Enter');
  assert.equal(shell.getAttribute('data-reader'), 'open');
});

test('listbox keys move selection, focus and the single tab stop', () => {
  const { rows, key, document } = loadShell();
  for (const [from, move, to] of [[0, 'ArrowDown', 1], [1, 'j', 2], [2, 'Home', 0], [0, 'End', 2]]) {
    key(rows[from], move);
    assert.deepEqual(rows.map(row => row.getAttribute('aria-selected')), rows.map((_, i) => String(i === to)));
    assert.deepEqual(rows.map(row => row.tabIndex), rows.map((_, i) => i === to ? 0 : -1));
    assert.equal(document.activeElement, rows[to]);
  }
});

test('F6 and Shift+F6 cycle visible panes and mark only the focused pane', () => {
  const { panes, rows, key, document } = loadShell();
  panes.reader.hidden = true;
  panes.nav.focus();
  key(panes.nav, 'F6');
  assert.equal(document.activeElement, rows[0]);
  assert.deepEqual(Object.values(panes).filter(pane => pane.hasAttribute('data-focused')), [panes.list]);
  key(rows[0], 'F6');
  assert.equal(document.activeElement, panes.nav);
  key(panes.nav, 'F6', { shiftKey: true });
  assert.equal(document.activeElement, rows[0]);
  panes.reader.hidden = false;
  key(rows[0], 'F6');
  assert.equal(document.activeElement, panes.reader);
});

test('View changes update the shell and debounce a JSON POST with CSRF', () => {
  const { shell, menu, toggle, layout, rowsSetting, requests, tick, dispatch } = loadShell();
  dispatch(toggle, 'click');
  assert.equal(menu.hidden, false);
  dispatch(layout, 'change');
  assert.equal(shell.getAttribute('data-layout'), 'columns');
  tick(100);
  dispatch(rowsSetting, 'change');
  tick(399);
  assert.equal(requests.filter(request => request.init.method === 'POST').length, 0);
  tick(1);
  const saves = requests.filter(request => request.init.method === 'POST');
  assert.equal(saves.length, 1);
  const [{ url, init }] = saves;
  assert.equal(url, '/save?view=mail.inbox');
  assert.equal(init.method, 'POST');
  assert.equal(init.headers['X-CSRF-Token'], 'token');
  assert.equal(init.headers['Content-Type'], 'application/json');
  assert.deepEqual(JSON.parse(init.body), { layout: 'columns', rows: 'one-line' });
});

test('initializing an open reader loads the selected item once without moving focus', async () => {
  const { shell, content, requests, document } = loadShell({ selectedIndex: 1 });
  await Promise.resolve();
  await Promise.resolve();
  assert.equal(requests.length, 1);
  assert.equal(new URL(requests[0].url).search, '?id=two+%26+three');
  assert.equal(content.innerHTML, '<p>Reader fragment</p>');
  assert.equal(document.activeElement, undefined);
  assert.equal(shell.hasAttribute('data-reading'), false);
});

test('initializing a closed reader leaves the selected item unloaded', () => {
  const { content, requests } = loadShell({ attributes: { 'data-reader': 'closed' } });
  assert.equal(requests.length, 0);
  assert.equal(content.innerHTML, 'Select an item to read');
});

test('clicking an item reads its fragment and Escape returns to the list', async () => {
  const { shell, rows, content, requests, key, dispatch, document } = loadShell({
    attributes: { 'data-reader': 'closed' },
  });
  dispatch(rows[1], 'click');
  await Promise.resolve();
  await Promise.resolve();
  assert.equal(new URL(requests[0].url).search, '?id=two+%26+three');
  assert.equal(content.innerHTML, '<p>Reader fragment</p>');
  assert.equal(content.getAttribute('data-item-id'), 'two & three');
  assert.equal(shell.hasAttribute('data-reading'), true);
  key(rows[1], 'Escape');
  assert.equal(shell.hasAttribute('data-reading'), false);
  assert.equal(document.activeElement, rows[1]);
});

test('an older read response cannot overwrite the latest selection', async () => {
  const pending = [];
  const { rows, content, key, dispatch } = loadShell({
    attributes: { 'data-read-url': '/read?view=inbox', 'data-reader': 'closed' },
    fetch: url => new Promise(resolve => pending.push({ url, resolve })),
  });
  dispatch(rows[0], 'click');
  key(rows[2], 'Enter');
  assert.equal(new URL(pending[1].url).search, '?view=inbox&id=four');
  pending[1].resolve({ ok: true, text: async () => 'Newest' });
  await Promise.resolve();
  await Promise.resolve();
  pending[0].resolve({ ok: true, text: async () => 'Older' });
  await Promise.resolve();
  await Promise.resolve();
  assert.equal(content.innerHTML, 'Newest');
  assert.equal(content.getAttribute('data-item-id'), 'four');
});

test('a failed read preserves the displayed reader and its item id', async () => {
  const { rows, content, dispatch } = loadShell({
    readerAttributes: { 'data-item-id': 'one' }, readerHtml: '<p>Current item</p>',
    fetch: async () => ({ ok: false }),
  });
  dispatch(rows[1], 'click');
  await Promise.resolve();
  assert.equal(content.innerHTML, '<p>Current item</p>');
  assert.equal(content.getAttribute('data-item-id'), 'one');
});

const inboxItems = {
  ids: ['6', '7', '8'],
  itemUrls: ['6', '7', '8'].map(id => '/harbor/inbox?source=all&item=' + id + '&page=1'),
};

test('clicking an item link selects the row without navigating', () => {
  const { itemLinks, rows, requests, dispatch } = loadShell({
    ...inboxItems, attributes: { 'data-reader': 'closed' },
  });
  assert.equal(dispatch(itemLinks[1], 'click', { button: 0 }).defaultPrevented, true);
  assert.equal(rows[1].getAttribute('aria-selected'), 'true');
  assert.equal(requests.length, 1);
  assert.equal(new URL(requests[0].url).search, '?id=7');
});

test('modified and non-primary item link clicks keep normal navigation', () => {
  const { itemLinks, rows, requests, dispatch, historyCalls } = loadShell({
    ...inboxItems, attributes: { 'data-reader': 'closed' },
  });
  for (const click of [
    { ctrlKey: true }, { metaKey: true }, { shiftKey: true }, { altKey: true },
    { button: 1 }, { button: 2 },
  ]) {
    assert.equal(dispatch(itemLinks[1], 'click', click).defaultPrevented, false, JSON.stringify(click));
  }
  assert.equal(rows[1].getAttribute('aria-selected'), 'false');
  assert.equal(requests.length, 0);
  assert.deepEqual(historyCalls, []);
});

test('item links leave the tab order and F6 focuses the roving row', () => {
  const { itemLinks, rows, panes, key, document } = loadShell({ ...inboxItems, selectedIndex: 1 });
  assert.deepEqual(itemLinks.map(link => link.tabIndex), [-1, -1, -1]);
  assert.deepEqual(rows.map(row => row.tabIndex), [-1, 0, -1]);
  panes.nav.focus();
  key(panes.nav, 'F6');
  assert.equal(document.activeElement, rows[1]);
});

test('a server-rendered reader is not fetched again when its item matches', () => {
  const { content, requests } = loadShell({ readerAttributes: { 'data-item-id': 'one' } });
  assert.equal(requests.length, 0);
  assert.equal(content.getAttribute('data-item-id'), 'one');
});

test('initializing with no selected row preserves the off-page server-rendered reader', () => {
  const readerHtml = '<p>Off-page activity</p>';
  const { content, requests } = loadShell({
    ...inboxItems, selectedIndex: -1, readerAttributes: { 'data-item-id': '9' }, readerHtml,
  });
  assert.equal(requests.length, 0);
  assert.equal(content.getAttribute('data-item-id'), '9');
  assert.equal(content.innerHTML, readerHtml);
});

test('a reader showing a different item is replaced with the selected item and its id', async () => {
  const { content, requests } = loadShell({ readerAttributes: { 'data-item-id': 'four' } });
  assert.equal(requests.length, 1);
  assert.equal(new URL(requests[0].url).search, '?id=one');
  await Promise.resolve();
  await Promise.resolve();
  assert.equal(content.innerHTML, '<p>Reader fragment</p>');
  assert.equal(content.getAttribute('data-item-id'), 'one');
});

test('the back link returns to the list without navigating', () => {
  const { shell, readerBack, dispatch } = loadShell({
    attributes: { 'data-reading': '' }, backUrl: '?pane=list',
  });
  assert.equal(dispatch(readerBack, 'click').defaultPrevented, true);
  assert.equal(shell.hasAttribute('data-reading'), false);
});

test('the sources back control opens navigation and leaves it open on repeated clicks', () => {
  const { shell, sourcesBack, navToggle, dispatch } = loadShell();
  for (let click = 0; click < 2; click += 1) {
    assert.equal(dispatch(sourcesBack, 'click').defaultPrevented, true);
    assert.equal(shell.hasAttribute('data-nav-open'), true);
    assert.equal(navToggle.getAttribute('aria-expanded'), 'true');
  }
});

test('source links keep their normal navigation', () => {
  const { sourceLink, dispatch, historyCalls } = loadShell(inboxItems);
  assert.equal(dispatch(sourceLink, 'click').defaultPrevented, false);
  assert.deepEqual(historyCalls, []);
});

test('selecting an item replaces the URL with its no-JS link', () => {
  const { rows, dispatch, key, historyCalls, historyState } = loadShell(inboxItems);
  assert.deepEqual(historyCalls, []);
  dispatch(rows[1], 'click');
  assert.deepEqual(historyCalls, [['replaceState', historyState, '', '/harbor/inbox?source=all&item=7&page=1']]);
  key(rows[1], 'j');
  key(rows[2], 'k');
  assert.deepEqual(historyCalls.slice(1), [
    ['replaceState', historyState, '', inboxItems.itemUrls[2]],
    ['replaceState', historyState, '', inboxItems.itemUrls[1]],
  ]);
});

test('selecting an item without a link leaves history unchanged', () => {
  const { rows, dispatch, historyCalls } = loadShell();
  dispatch(rows[1], 'click');
  assert.deepEqual(historyCalls, []);
});
