import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createContext, runInContext } from 'node:vm';

const core = readFileSync(new URL('../../Assets/js/kit.js', import.meta.url), 'utf8');
const dock = readFileSync(new URL('../../Assets/js/kit-dock.js', import.meta.url), 'utf8');

const panelKey = 'harbor.dock.panel';
const panelSlot = '[data-slot="dock-panel"]';
const currentUrl = 'https://kanboard.test/current';
const tick = () => new Promise(resolve => setImmediate(resolve));

function harness({ collapsed, singleKeys, storedPanel, panelUrl = '/fixture/panel', respond, autofocus = false } = {}) {
  const document = Object.assign(new EventTarget(), {
    readyState: 'loading',
    querySelector: selector => nav.matches(selector) ? nav : null,
    querySelectorAll: selector => body.querySelectorAll(selector),
    getElementById: id => body.querySelectorAll('*').find(node => node.getAttribute('id') === id) ?? null,
    createElement(tag) {
      if (tag !== 'template') return element(tag);
      return {
        content: Object.assign(element('fragment'), {
          getElementById(id) {
            return this.querySelectorAll('[id]').find(node => node.getAttribute('id') === id) ?? null;
          },
        }),
        set innerHTML(html) {
          // Model the inert template parser for the fragment fixtures below.
          const stack = [this.content];
          for (const [, closing, name, attrs, content] of html.matchAll(/<(\/?)(\w+)([^>]*)>|([^<]+)/g)) {
            if (content) {
              stack.at(-1).textContent = content;
            } else if (closing) {
              stack.pop();
            } else {
              const node = element(name, Object.fromEntries([...attrs.matchAll(/([\w:-]+)="([^"]*)"/g)]
                .map(([, key, value]) => [key, value])));
              stack.at(-1).append(node);
              if (!['img', 'input', 'link'].includes(name)) stack.push(node);
            }
          }
        },
      };
    },
  });

  function element(tag, attrs = {}, dataset = {}, parent = null) {
    const attributes = new Map(Object.entries(attrs));
    const node = Object.assign(new EventTarget(), {
      dataset,
      hidden: false,
      children: [],
      localName: tag,
      get attributes() { return Array.from(attributes, ([name, value]) => ({ name, value })); },
      getAttribute: name => attributes.get(name) ?? null,
      setAttribute: (name, value) => attributes.set(name, String(value)),
      toggleAttribute(name, enabled) {
        if (enabled) attributes.set(name, '');
        else attributes.delete(name);
      },
      hasAttribute: name => attributes.has(name),
      removeAttribute: name => attributes.delete(name),
      matches(selector) {
        return selector.split(',').some(part => {
          const [, name, attr, value] = part.trim().match(/^([\w-]*)(?:\[([\w-]+)(?:="([^"]*)")?\])?$/) ?? [];
          return part === '*' || name !== undefined && (!name || name === tag)
            && (!attr || attributes.has(attr) && (value === undefined || attributes.get(attr) === value));
        });
      },
      closest(selector) { return this.matches(selector) ? this : this.parentNode?.closest(selector) ?? null; },
      contains(target) {
        return this === target || this.children.some(child => child.contains(target));
      },
      append(...nodes) {
        for (const child of nodes) {
          if (child.localName === 'fragment') {
            this.append(...child.children);
          } else {
            child.remove();
            child.parentNode = this;
            this.children.push(child);
          }
        }
      },
      remove() {
        if (!this.parentNode) return;
        this.parentNode.children.splice(this.parentNode.children.indexOf(this), 1);
        this.parentNode = null;
      },
      querySelectorAll(selector) {
        return this.children.flatMap(child => [
          ...(child.matches(selector) ? [child] : []),
          ...child.querySelectorAll(selector),
        ]);
      },
      querySelector(selector) { return this.querySelectorAll(selector)[0] ?? null; },
      focus() { document.activeElement = this; },
    });
    parent?.append(node);
    return node;
  }

  const body = element('body');
  document.body = body;
  const rootStyle = new Map();
  document.documentElement = { dataset: { singleKeys }, style: { setProperty: (...args) => rootStyle.set(...args) } };
  const nav = element('nav', { 'data-slot': 'dock', 'aria-label': 'Quick actions' }, { slot: 'dock' }, body);
  nav.offsetHeight = 44;
  const navigate = element('a', {
    href: '/navigate', 'data-dock-action': 'fixture.nav', 'aria-label': 'Navigate',
  }, { dockAction: 'fixture.nav' }, nav);
  navigate.href = '/navigate';
  const panel = element('a', {
    href: '/fallback', 'data-dock-action': 'fixture.panel', 'aria-label': 'Panel', 'data-key': '=', 'data-panel': panelUrl,
  }, { dockAction: 'fixture.panel', key: '=', panel: panelUrl }, nav);
  panel.href = '/fallback';
  const other = element('a', { 'data-dock-action': 'fixture.other', 'aria-label': 'Other' }, {
    dockAction: 'fixture.other', panel: '/fixture/other',
  }, nav);
  other.href = '/other-fallback';
  const collapse = element('button', {
    'data-dock-collapse': '', 'aria-expanded': 'true', 'aria-label': 'Collapse quick actions',
  }, {}, nav);
  const textarea = element('textarea', { id: 'host-editor' }, {}, body);
  element('dialog', { id: 'host-dialog' }, {}, body);
  element('datalist', { id: 'host-options' }, {}, body);
  if (autofocus) textarea.focus();
  const storage = new Map([['harbor.dock.collapsed', collapsed]]);
  const session = new Map(storedPanel === undefined ? [] : [[panelKey, storedPanel]]);
  const location = { origin: 'https://kanboard.test', href: currentUrl };
  const requests = [];
  let resize;
  const window = {
    location,
    sessionStorage: {
      getItem: name => session.get(name) ?? null,
      setItem: (name, value) => session.set(name, value),
      removeItem: name => session.delete(name),
    },
    async fetch(url, options) {
      requests.push([String(url), { ...options, headers: { ...options.headers } }]);
      return respond ? respond(url) : { status: 200, text: async () => '<p>Panel content</p>' };
    },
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

  const context = createContext({ window, document, CustomEvent, URL });
  runInContext(core, context);
  runInContext(dock, context);
  document.dispatchEvent(new Event('DOMContentLoaded'));

  return {
    window, document, body, nav, navigate, panel, other, collapse, storage, session, location, rootStyle, requests, textarea,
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
    assert.deepEqual(actions, [['fixture.nav', true, currentUrl]]);
    assert.equal(click.defaultPrevented, true);
    assert.equal(h.location.href, cancel ? currentUrl : '/navigate');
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
  assert.equal(h.location.href, currentUrl);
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

test('single key runs its action', async () => {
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
  assert.equal(h.location.href, currentUrl);

  h.document.documentElement.dataset.singleKeys = 'on';
  assert.equal(h.keydown(h.body).defaultPrevented, true);
  assert.deepEqual(actions, ['fixture.panel']);
  await tick();
  assert.equal(h.location.href, currentUrl);
  assert.equal(h.requests.length, 1);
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

test('open fetches the panel same-origin with the CSRF header', async () => {
  const h = harness();
  const opened = [];
  h.document.addEventListener('harbor:dock:panel-open', event => opened.push(event.detail.id));

  assert.equal(h.window.Kit.dock.open('fixture.panel'), true);
  await tick();

  assert.deepEqual(h.requests, [['/fixture/panel', {
    credentials: 'same-origin',
    headers: { 'X-Requested-With': 'XMLHttpRequest' },
    mode: 'same-origin',
    redirect: 'error',
  }]]);
  const panels = h.document.querySelectorAll(panelSlot);
  assert.equal(panels.length, 1);
  assert.equal(panels[0].localName, 'section');
  assert.equal(panels[0].getAttribute('role'), 'dialog');
  assert.equal(panels[0].getAttribute('aria-modal'), 'false');
  assert.equal(panels[0].getAttribute('aria-label'), 'Panel');
  assert.equal(panels[0].querySelector('button').textContent, 'Close');
  assert.equal(h.document.activeElement, panels[0].querySelector('button'));
  assert.equal(panels[0].querySelector('p').textContent, 'Panel content');
  assert.deepEqual(opened, ['fixture.panel']);
  assert.equal(h.session.get(panelKey), 'fixture.panel');
});

test('refuses cross-origin and unknown ids', () => {
  const h = harness();
  assert.equal(h.window.Kit.dock.open('fixture.nav'), false);
  assert.equal(h.window.Kit.dock.open('nope'), false);
  for (const url of ['//evil.test', 'https://evil.test/x', '/\\evil.test/x', 'blob:https://kanboard.test/id']) {
    h.panel.dataset.panel = url;
    assert.equal(h.window.Kit.dock.open('fixture.panel'), false, url);
  }
  assert.deepEqual(h.requests, []);
});

test('non-200 falls back to route without reading the error body', async () => {
  let read = false;
  const h = harness({ respond: () => ({
    status: 403,
    text: async () => { read = true; return '<p>Forbidden</p>'; },
  }) });
  assert.equal(h.window.Kit.dock.open('fixture.panel'), true);
  await tick();

  assert.equal(read, false);
  assert.equal(h.location.href, '/fallback');
  assert.deepEqual(h.document.querySelectorAll(panelSlot), []);
  assert.equal(h.session.has(panelKey), false);
});

test('removes scripts and executable attributes from the fragment', async () => {
  const h = harness({ respond: () => ({
    status: 200,
    text: async () => '<script>window.pwned = 1</script><p onclick="window.pwned = 1">Safe text</p>'
      + '<a href="javascript:window.pwned = 1">Link</a><iframe srcdoc="active content"></iframe>'
      + '<a id="control-link" href="\x01javascript:void(0)">Link</a>'
      + '<audio src=" \x00JaVaScRiPt:void(0)"></audio>'
      + '<button id="submit" formaction="java\tscript:void(0)">Submit</button>'
      + '<a id="relative-link" href="/relative">Relative link</a>',
  }) });
  h.window.Kit.dock.open('fixture.panel');
  await tick();

  const [panel] = h.document.querySelectorAll(panelSlot);
  assert.deepEqual(panel.querySelectorAll('script, iframe'), []);
  assert.equal(panel.querySelector('p').textContent, 'Safe text');
  assert.equal(panel.querySelector('p').hasAttribute('onclick'), false);
  assert.equal(panel.querySelector('a').hasAttribute('href'), false);
  assert.deepEqual([
    panel.querySelector('[id="control-link"]').getAttribute('href'),
    panel.querySelector('audio').getAttribute('src'),
    panel.querySelector('[id="submit"]').getAttribute('formaction'),
    panel.querySelector('[id="relative-link"]').getAttribute('href'),
  ], [null, null, null, '/relative']);
});

test('preserves non-URL attributes with a javascript: prefix', async () => {
  const h = harness({ respond: () => ({
    status: 200,
    text: async () => '<a title="javascript: tips" href="javascript:void(0)">Link</a>',
  }) });
  h.window.Kit.dock.open('fixture.panel');
  await tick();

  const [panel] = h.document.querySelectorAll(panelSlot);
  const link = panel.querySelector('a');
  assert.equal(link.getAttribute('title'), 'javascript: tips');
  assert.equal(link.hasAttribute('href'), false);
});

test('filters panel elements and attributes before insertion', async t => {
  const cases = [
    ['style element', '<style></style>', 'style'],
    ['stylesheet link', '<link rel="stylesheet" href="/fixture.css">', 'link'],
    ['inline style', '<p style="color:red"></p>', 'p', { style: null }],
    ['autofocus', '<input autofocus="">', 'input', { autofocus: null }],
    ['form association', '<input form="host-editor">', 'input', { form: null }],
    ['host label target', '<label for="host-editor">Close</label>', 'label', { for: null }],
    ['conflicting label target', '<label for="host-editor">Close</label><input id="host-editor">',
      'label', { for: null }],
    ['missing label target', '<label for="missing">Amount</label>', 'label', { for: null }],
    ['panel label target', '<label for="amount-field">Amount</label><input id="amount-field">',
      'label', { for: 'amount-field' }],
    ['host popover controls', '<button class="fixture" popovertarget="host-editor" popovertargetaction="hide"></button>',
      'button[class]', { popovertarget: null, popovertargetaction: null }],
    ['host dialog controls', '<button class="fixture" commandfor="host-dialog" command="show-modal"></button>',
      'button[class]', { commandfor: null, command: null }],
    ['panel dialog controls', '<button class="fixture" commandfor="panel-dialog" command="show-modal"></button><dialog id="panel-dialog"></dialog>',
      'button[class]', { commandfor: null, command: null }],
    ['host datalist', '<input list="host-options">', 'input', { list: null }],
    ['panel datalist', '<input list="panel-options"><datalist id="panel-options"></datalist>',
      'input', { list: 'panel-options' }],
    ['Harbor slot', '<div data-slot="stage"></div>', 'div', { 'data-slot': null }],
    ['Harbor popup preset', '<div data-popup-preset="dialog" data-state="open"></div>',
      'div', { 'data-popup-preset': null, 'data-state': 'open' }],
    ['reserved modal overlay id', '<div id="modal-overlay"></div>', 'div', { id: null }],
    ['ping', '<a ping="/fixture"></a>', 'a', { ping: null }],
    ['srcset', '<img srcset="/fixture.png">', 'img', { srcset: null }],
    ['imagesizes', '<img imagesizes="100vw">', 'img', { imagesizes: null }],
    ['background', '<table background="/fixture.png"></table>', 'table', { background: null }],
    ['poster', '<video poster="/fixture.png"></video>', 'video', { poster: null }],
    ['formtarget', '<button class="fixture" formtarget="_blank"></button>', 'button[class]', { formtarget: null }],
    ['target', '<a target="_blank"></a>', 'a', { target: null }],
    ['external href', '<a href="https://other.test/"></a>', 'a', { href: null }],
    ['external src', '<img src="//other.test/fixture.png">', 'img', { src: null }],
    ['data URL', '<img src="data:image/png;base64,AA==">', 'img', { src: null }],
    ['same-origin blob', '<a href="blob:https://kanboard.test/fixture"></a>', 'a', { href: null }],
    ['invalid URL', '<a href="https://[invalid"></a>', 'a', { href: null }],
    ['external form action', '<form action="https://other.test/x"></form>', 'form', { action: null }],
    ['external formaction', '<input formaction="https://other.test/x">', 'input', { formaction: null }],
    ['external xlink:href', '<svg><use xlink:href="//other.test/x"></use></svg>', 'use', { 'xlink:href': null }],
    ['conflicting id', '<p id="host-editor"></p>', 'p', { id: null }],
    ['non-control name', '<a name="fixture"></a>', 'a', { name: null }],
    ...['Kit', 'kit', 'location'].map(name => [
      `reserved name ${name}`, `<input name="${name}">`, 'input', { name: null },
    ]),
    ['same-origin link and presentation attributes',
      '<a id="fixture-link" href="/board/1" class="fixture" aria-label="Board" data-test="board"></a>',
      'a', { id: 'fixture-link', href: '/board/1', class: 'fixture', 'aria-label': 'Board', 'data-test': 'board' }],
    ['same-origin form', '<form action="/x" method="post"><input name="amount"></form>',
      'form', { action: '/x', method: 'post' }, { name: 'amount' }],
  ];

  for (const [name, html, selector, attributes, inputAttributes] of cases) {
    await t.test(name, async () => {
      const h = harness({ respond: () => ({ status: 200, text: async () => html }) });
      h.window.Kit.dock.open('fixture.panel');
      await tick();

      const [panel] = h.document.querySelectorAll(panelSlot);
      const node = panel.querySelector(selector);
      if (!attributes) {
        assert.equal(node, null);
        return;
      }
      assert.ok(node, selector);
      for (const [attribute, value] of Object.entries(attributes)) {
        assert.equal(node.getAttribute(attribute), value, attribute);
      }
      if (inputAttributes) {
        assert.equal(node.querySelector('input').getAttribute('name'), inputAttributes.name);
      }
    });
  }
});

test('one panel, replace, toggle, escape, focus', async () => {
  const h = harness();
  const events = [];
  for (const state of ['open', 'close']) {
    h.document.addEventListener('harbor:dock:panel-' + state, event => events.push([state, event.detail.id]));
  }

  h.window.Kit.dock.open('fixture.panel');
  await tick();
  h.window.Kit.dock.open('fixture.other');
  await tick();
  const [other] = h.document.querySelectorAll(panelSlot);
  assert.equal(h.document.querySelectorAll(panelSlot).length, 1);
  assert.equal(other.getAttribute('aria-label'), 'Other');
  assert.equal(h.document.activeElement, other.querySelector('button'));

  assert.equal(h.window.Kit.dock.open('fixture.other'), true);
  assert.deepEqual(h.document.querySelectorAll(panelSlot), []);
  assert.equal(h.document.activeElement, h.other);
  assert.equal(h.session.has(panelKey), false);
  assert.equal(h.requests.length, 2);

  h.window.Kit.dock.open('fixture.panel');
  await tick();
  const [panel] = h.document.querySelectorAll(panelSlot);
  assert.equal(h.keydown(panel.querySelector('button'), { key: 'Escape' }).defaultPrevented, true);
  assert.deepEqual(h.document.querySelectorAll(panelSlot), []);
  assert.equal(h.document.activeElement, h.panel);
  assert.equal(h.session.has(panelKey), false);

  h.window.Kit.dock.open('fixture.panel');
  await tick();
  const [reopened] = h.document.querySelectorAll(panelSlot);
  reopened.querySelector('button').dispatchEvent(new Event('click'));
  assert.deepEqual(h.document.querySelectorAll(panelSlot), []);
  assert.equal(h.document.activeElement, h.panel);
  assert.equal(h.session.has(panelKey), false);
  assert.deepEqual(events, [
    ['open', 'fixture.panel'], ['close', 'fixture.panel'], ['open', 'fixture.other'],
    ['close', 'fixture.other'], ['open', 'fixture.panel'], ['close', 'fixture.panel'],
    ['open', 'fixture.panel'], ['close', 'fixture.panel'],
  ]);
});

test('ignores dock shortcuts when focus is inside the open panel', async () => {
  const h = harness({ respond: () => ({
    status: 200,
    text: async () => '<button id="fragment-button">Panel action</button>',
  }) });
  h.window.Kit.dock.open('fixture.panel');
  await tick();

  const [panel] = h.document.querySelectorAll(panelSlot);
  const button = panel.querySelector('[id="fragment-button"]');
  const keypress = h.keydown(button);
  assert.deepEqual(h.document.querySelectorAll(panelSlot), [panel]);
  assert.equal(keypress.defaultPrevented, false);
  assert.equal(h.document.activeElement, button);
});

test('Escape leaves a panel open when focus is outside and closes it from the dock', async () => {
  const h = harness();
  h.window.Kit.dock.open('fixture.panel');
  await tick();

  assert.equal(h.keydown(h.textarea, { key: 'Escape' }).defaultPrevented, false);
  assert.equal(h.document.querySelectorAll(panelSlot).length, 1);
  assert.equal(h.document.activeElement, h.textarea);

  assert.equal(h.keydown(h.collapse, { key: 'Escape' }).defaultPrevented, true);
  assert.deepEqual(h.document.querySelectorAll(panelSlot), []);
});

test('reopens after reload without moving focus and clears stale ids', async () => {
  const h = harness({ storedPanel: 'fixture.panel', autofocus: true });
  await tick();
  assert.equal(h.requests.length, 1);
  assert.equal(h.document.querySelectorAll(panelSlot).length, 1);
  assert.equal(h.document.activeElement, h.textarea);

  for (const storedPanel of ['nope', 'fixture.nav', '']) {
    const stale = harness({ storedPanel });
    assert.deepEqual(stale.requests, []);
    assert.equal(stale.session.has(panelKey), false);
  }
});

test('failed restore clears the saved panel without navigating or moving focus', async () => {
  const h = harness({ storedPanel: 'fixture.panel', autofocus: true, respond: () => ({ status: 403 }) });
  await tick();

  assert.equal(h.location.href, currentUrl);
  assert.equal(h.session.has(panelKey), false);
  assert.equal(h.document.activeElement, h.textarea);
  assert.deepEqual(h.document.querySelectorAll(panelSlot), []);
});

test('click on a panel item opens the panel once the action event is allowed', async () => {
  const h = harness();
  h.document.addEventListener('harbor:dock:action', event => event.preventDefault(), { once: true });
  assert.equal(h.click(h.panel).defaultPrevented, true);
  assert.deepEqual(h.requests, []);

  assert.equal(h.click(h.panel).defaultPrevented, true);
  await tick();
  assert.equal(h.requests.length, 1);
  assert.equal(h.document.querySelectorAll(panelSlot).length, 1);
  assert.equal(h.location.href, currentUrl);
});

test('superseded and closed requests cannot reopen a panel or navigate', async () => {
  const pending = new Map();
  const h = harness({ respond: url => new Promise(resolve => pending.set(url, resolve)) });
  h.window.Kit.dock.open('fixture.panel');
  h.window.Kit.dock.open('fixture.other');

  pending.get('/fixture/other')({ status: 200, text: async () => '<p>Other content</p>' });
  pending.get('/fixture/panel')({ status: 403 });
  await tick();
  assert.equal(h.location.href, currentUrl);
  assert.equal(h.document.querySelectorAll(panelSlot).length, 1);
  assert.equal(h.session.get(panelKey), 'fixture.other');

  h.window.Kit.dock.open('fixture.panel');
  h.window.Kit.dock.close();
  pending.get('/fixture/panel')({ status: 200, text: async () => '<p>Late content</p>' });
  await tick();
  assert.deepEqual(h.document.querySelectorAll(panelSlot), []);
  assert.equal(h.session.has(panelKey), false);
});
