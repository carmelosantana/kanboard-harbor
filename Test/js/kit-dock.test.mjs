import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createContext, runInContext } from 'node:vm';

const core = readFileSync(new URL('../../Assets/js/kit.js', import.meta.url), 'utf8');
const dock = readFileSync(new URL('../../Assets/js/kit-dock.js', import.meta.url), 'utf8');

function harness({ collapsed, singleKeys } = {}) {
  const document = Object.assign(new EventTarget(), {
    readyState: 'loading',
    querySelector: selector => nav.matches(selector) ? nav : null,
    querySelectorAll: () => [],
  });

  function element(tag, attrs = {}, dataset = {}, parent = null) {
    const attributes = new Map(Object.entries(attrs));
    return Object.assign(new EventTarget(), {
      dataset,
      hidden: false,
      getAttribute: name => attributes.get(name) ?? null,
      setAttribute: (name, value) => attributes.set(name, String(value)),
      toggleAttribute(name, enabled) {
        if (enabled) attributes.set(name, '');
        else attributes.delete(name);
      },
      hasAttribute: name => attributes.has(name),
      matches(selector) {
        return selector.split(',').some(part => {
          const [, name, attr, value] = part.trim().match(/^([\w-]*)(?:\[([\w-]+)(?:="([^"]*)")?\])?$/) ?? [];
          return name !== undefined && (!name || name === tag)
            && (!attr || attributes.has(attr) && (value === undefined || attributes.get(attr) === value));
        });
      },
      closest(selector) { return this.matches(selector) ? this : parent?.closest(selector) ?? null; },
      focus() { document.activeElement = this; },
    });
  }

  const body = element('body');
  const rootStyle = new Map();
  document.documentElement = { dataset: { singleKeys }, style: { setProperty: (...args) => rootStyle.set(...args) } };
  const nav = element('nav', { 'data-slot': 'dock', 'aria-label': 'Quick actions' }, { slot: 'dock' }, body);
  nav.offsetHeight = 44;
  const navigate = element('a', {
    href: '/navigate', 'data-dock-action': 'fixture.nav', 'aria-label': 'Navigate',
  }, { dockAction: 'fixture.nav' }, nav);
  navigate.href = '/navigate';
  const panel = element('a', {
    href: '/fallback', 'data-dock-action': 'fixture.panel', 'aria-label': 'Panel', 'data-key': '=', 'data-panel': '/panel',
  }, { dockAction: 'fixture.panel', key: '=', panel: '/panel' }, nav);
  panel.href = '/fallback';
  const collapse = element('button', {
    'data-dock-collapse': '', 'aria-expanded': 'true', 'aria-label': 'Collapse quick actions',
  }, {}, nav);
  nav.querySelectorAll = selector => [navigate, panel, collapse].filter(item => item.matches(selector));
  nav.querySelector = selector => nav.querySelectorAll(selector)[0] ?? null;
  nav.contains = node => node.closest('[data-slot="dock"]') === nav;
  const storage = new Map([['harbor.dock.collapsed', collapsed]]);
  const location = { href: '/current' };
  let resize;
  const window = {
    location,
    localStorage: {
      getItem: name => storage.get(name) ?? null,
      setItem: (name, value) => storage.set(name, value),
    },
    ResizeObserver: class {
      constructor(callback) { resize = callback; }
      observe(node) { assert.equal(node, nav); }
    },
  };

  function send(type, target, props) {
    const event = Object.assign(new Event(type, { bubbles: true, cancelable: true }), props);
    Object.defineProperty(event, 'target', { value: target });
    if (nav.contains(target)) nav.dispatchEvent(event);
    document.dispatchEvent(event);
    return event;
  }

  const context = createContext({ window, document, CustomEvent });
  runInContext(core, context);
  runInContext(dock, context);
  document.dispatchEvent(new Event('DOMContentLoaded'));

  return {
    document, body, nav, navigate, panel, collapse, storage, location, rootStyle,
    resize: () => resize(),
    click: (item, props) => send('click', element('i', {}, {}, item), { button: 0, ...props }),
    keydown: (target, props) => {
      target.focus();
      return send('keydown', target, { key: '=', ...props });
    },
    editor: tag => element('span', {}, {}, tag === 'div'
      ? element('div', { contenteditable: 'true' }, {}, body)
      : element(tag, {}, {}, body)),
  };
}

test('click dispatches cancelable harbor:dock:action then follows href', () => {
  for (const cancel of [false, true]) {
    const h = harness();
    const actions = [];
    h.document.addEventListener('harbor:dock:action', event => {
      actions.push([event.detail.id, event.cancelable, h.location.href]);
      if (cancel) event.preventDefault();
    });

    const click = h.click(h.navigate);
    assert.deepEqual(actions, [['fixture.nav', true, '/current']]);
    assert.equal(click.defaultPrevented, true);
    assert.equal(h.location.href, cancel ? '/current' : '/navigate');
  }
});

test('modified click is left to the browser', () => {
  const h = harness();
  const actions = [];
  h.document.addEventListener('harbor:dock:action', event => actions.push(event.detail.id));
  for (const options of [{ ctrlKey: true }, { metaKey: true }, { shiftKey: true }, { altKey: true }, { button: 1 }]) {
    assert.equal(h.click(h.navigate, options).defaultPrevented, false);
  }
  assert.deepEqual(actions, []);
  assert.equal(h.location.href, '/current');
});

test('collapse toggles and persists', () => {
  const h = harness();
  h.click(h.collapse);
  assert.equal(h.nav.hasAttribute('data-collapsed'), true);
  assert.equal(h.collapse.getAttribute('aria-expanded'), 'false');
  assert.equal(h.collapse.getAttribute('aria-label'), 'Show quick actions');
  assert.equal(h.storage.get('harbor.dock.collapsed'), '1');
  assert.equal(h.navigate.hidden, true);
  assert.equal(h.collapse.tabIndex, 0);

  const reload = harness({ collapsed: h.storage.get('harbor.dock.collapsed') });
  assert.equal(reload.nav.hasAttribute('data-collapsed'), true);
  assert.equal(reload.collapse.getAttribute('aria-expanded'), 'false');
  reload.click(reload.collapse);
  assert.equal(reload.nav.hasAttribute('data-collapsed'), false);
  assert.equal(reload.collapse.getAttribute('aria-expanded'), 'true');
  assert.equal(reload.collapse.getAttribute('aria-label'), 'Collapse quick actions');
  assert.equal(reload.storage.get('harbor.dock.collapsed'), '0');
  assert.equal(reload.navigate.hidden, false);
});

test('single key runs its action', () => {
  const h = harness();
  const actions = [];
  h.document.addEventListener('harbor:dock:action', event => actions.push(event.detail.id));

  for (const tag of ['input', 'textarea', 'select', 'div']) {
    assert.equal(h.keydown(h.editor(tag)).defaultPrevented, false, tag);
  }
  for (const option of ['ctrlKey', 'metaKey', 'shiftKey', 'altKey', 'isComposing']) {
    assert.equal(h.keydown(h.body, { [option]: true }).defaultPrevented, false, option);
  }
  h.document.documentElement.dataset.singleKeys = 'off';
  assert.equal(h.keydown(h.body).defaultPrevented, false);
  assert.deepEqual(actions, []);
  assert.equal(h.location.href, '/current');

  h.document.documentElement.dataset.singleKeys = 'on';
  assert.equal(h.keydown(h.body).defaultPrevented, true);
  assert.deepEqual(actions, ['fixture.panel']);
  assert.equal(h.location.href, '/fallback');
});

test('roving focus moves between dock actions with the arrow keys', () => {
  const h = harness();
  assert.equal(h.navigate.tabIndex, 0);
  assert.equal(h.panel.tabIndex, -1);
  h.keydown(h.navigate, { key: 'ArrowRight' });
  assert.equal(h.document.activeElement, h.panel);
  assert.equal(h.panel.tabIndex, 0);
  h.keydown(h.panel, { key: 'ArrowLeft' });
  assert.equal(h.document.activeElement, h.navigate);
});

test('toast offset tracks the dock height, including when hidden', () => {
  const h = harness();
  assert.equal(h.rootStyle.get('--dock-offset'), '44px');
  h.nav.offsetHeight = 0;
  h.resize();
  assert.equal(h.rootStyle.get('--dock-offset'), '0px');
});
