import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createContext, runInContext } from 'node:vm';

const source = readFileSync(new URL('../../Assets/js/kit-shell.js', import.meta.url), 'utf8');

// A small DOM: enough for the launcher filter and the tab overflow.
function node(tag, attrs = {}, children = []) {
  const listeners = {};
  const self = {
    tagName: tag.toUpperCase(), attrs: { ...attrs }, children: [], parent: null, hidden: 'hidden' in attrs, value: '',
    dataset: Object.fromEntries(Object.entries(attrs).filter(([k]) => k.startsWith('data-'))
      .map(([k, v]) => [k.slice(5).replace(/-(\w)/g, (_, c) => c.toUpperCase()), v])),
    style: { values: {}, setProperty(name, value) { this.values[name] = value; } },
    classList: { contains: name => (self.attrs.class || '').split(/\s+/).includes(name) },
    get id() { return self.attrs.id; },
    get textContent() { return self.text ?? self.children.map(child => child.textContent).join(''); },
    getAttribute: name => self.attrs[name] ?? null,
    setAttribute(name, value) { self.attrs[name] = String(value); },
    append(...nodes) { nodes.forEach(child => { child.parent = self; self.children.push(child); }); },
    replaceChildren(...nodes) { self.children = []; self.append(...nodes); },
    cloneNode() { const copy = node(tag, self.attrs, self.children.map(child => child.cloneNode())); copy.text = self.text; copy.hidden = self.hidden; return copy; },
    closest(selector) { for (let at = self; at; at = at.parent) if (at.matches(selector)) return at; return null; },
    matches(selector) {
      return selector.split(',').some(part => {
        part = part.trim();
        const m = /^([a-z0-9]*)(?:\.([\w-]+))?((?:\[[^\]]+\])*)$/i.exec(part);
        if (!m) return false;
        if (m[1] && m[1].toUpperCase() !== self.tagName) return false;
        if (m[2] && !self.classList.contains(m[2])) return false;
        return [...m[3].matchAll(/\[([\w-]+)(?:="([^"]*)")?\]/g)].every(([, name, value]) =>
          name in self.attrs && (value === undefined || self.attrs[name] === value));
      });
    },
    querySelectorAll(selector) {
      const out = [];
      const walk = at => at.children.forEach(child => {
        const last = selector.trim().split(/\s+/).pop();
        if (child.matches(last)) out.push(child);
        walk(child);
      });
      walk(self);
      return out;
    },
    querySelector: selector => self.querySelectorAll(selector)[0] ?? null,
    addEventListener(type, handler) { (listeners[type] ??= []).push(handler); },
    dispatch(type, event = {}) { (listeners[type] ?? []).forEach(handler => handler({ target: self, preventDefault() { event.prevented = true; }, ...event })); return event; },
    focus() { self.ownerDocument.activeElement = self; },
    click() { self.clicked = true; },
    getBoundingClientRect: () => self.rect ?? { top: 0, bottom: 0, left: 0, right: 0 },
    hidePopover() { self.open = false; },
  };
  self.append(...children);
  return self;
}

function boot(body, { phone = false } = {}) {
  const documentListeners = {};
  const document = {
    readyState: 'complete', activeElement: null,
    querySelector: selector => body.querySelector(selector),
    getElementById: id => body.querySelectorAll('[id]').find(item => item.attrs.id === id) ?? null,
    addEventListener(type, handler) { (documentListeners[type] ??= []).push(handler); },
  };
  const own = at => { at.ownerDocument = document; at.children.forEach(own); };
  own(body);
  const window = {
    document, innerWidth: 1200, HTMLElement: Object,
    matchMedia: () => ({ matches: phone }),
    requestAnimationFrame: fn => { fn(); return 1; }, cancelAnimationFrame() {}, addEventListener() {},
  };
  runInContext(source, createContext({ window, document }));
  return { document, documentListeners };
}

function tile(id, label, keywords = '') {
  const link = node('a', { 'data-app': id, 'data-keywords': keywords });
  link.text = label;
  return node('li', {}, [link]);
}

test('the launcher filter matches labels and keywords and hides empty sections', () => {
  const filter = node('input', { 'data-launcher-filter': '' });
  const empty = node('p', { 'data-launcher-empty': '', hidden: '' });
  const apps = node('section', {}, [node('ul', {}, [tile('a', 'Kensho', 'goals'), tile('b', 'Reckoner', 'calculator maths')])]);
  const admin = node('section', {}, [node('ul', {}, [tile('c', 'Settings')])]);
  const root = node('div', { 'data-slot': 'launcher' }, [filter, apps, admin, empty]);
  const { document } = boot(node('body', {}, [root]));

  filter.value = 'calc';
  filter.dispatch('input');
  assert.deepEqual(root.querySelectorAll('li').map(item => item.hidden), [true, false, true]);
  assert.equal(apps.hidden, false);
  assert.equal(admin.hidden, true);
  assert.equal(empty.hidden, true);

  filter.value = 'nothing here';
  filter.dispatch('input');
  assert.equal(empty.hidden, false);

  // Opening clears the filter and focuses it; Enter opens the first match.
  root.dispatch('toggle', { newState: 'open' });
  assert.equal(filter.value, '');
  assert.equal(document.activeElement, filter);
  filter.value = 'reck';
  filter.dispatch('input');
  const pressed = root.dispatch('keydown', { target: filter, key: 'Enter' });
  assert.equal(pressed.prevented, true);
  assert.equal(root.querySelectorAll('a')[1].clicked, true);
});

test('the settings sidebar filter narrows both groups and Enter opens the first match', () => {
  const row = label => { const link = node('a', { href: '/' + label }); link.text = label; return node('li', {}, [link]); };
  const filter = node('input', { 'data-nav-filter': '', hidden: '' });
  const coreHeading = node('h2');
  const core = node('ul', {}, [row('About'), row('Webhooks')]);
  const pluginHeading = node('h2');
  const plugins = node('ul', {}, [row('Lifeboat Backups'), row('Lifeboat Key'), row('Resend')]);
  const empty = node('p', { 'data-nav-empty': '', hidden: '' });
  const root = node('div', { class: 'sidebar', 'data-slot': 'settings-nav' }, [filter, coreHeading, core, pluginHeading, plugins, empty]);
  boot(node('body', {}, [root]));

  // The field is only offered once the script can make it work.
  assert.equal(filter.hidden, false);

  filter.value = 'life key';
  filter.dispatch('input');
  assert.deepEqual(root.querySelectorAll('li').map(item => item.hidden), [true, true, true, false, true]);
  assert.deepEqual([coreHeading.hidden, core.hidden, pluginHeading.hidden, plugins.hidden], [true, true, false, false]);
  const pressed = filter.dispatch('keydown', { key: 'Enter' });
  assert.equal(pressed.prevented, true);
  assert.equal(plugins.children[1].children[0].clicked, true);

  filter.value = 'zzz';
  filter.dispatch('input');
  assert.equal(empty.hidden, false);
  assert.equal(filter.dispatch('keydown', { key: 'Enter' }).prevented, undefined);

  filter.value = '';
  filter.dispatch('input');
  assert.deepEqual([coreHeading.hidden, pluginHeading.hidden, empty.hidden], [false, false, true]);
});

function strip(labels, active, capacity) {
  const tabs = labels.map(([label, tool]) => {
    const item = node('li', { ...(tool ? { 'data-tab-tool': '' } : {}), ...(label === active ? { class: 'active' } : {}) });
    item.text = label;
    return item;
  });
  const more = node('li', { 'data-slot': 'tabs-more', hidden: '' });
  const list = node('ul', { class: 'views', 'data-slot': 'project-tabs' }, [...tabs, more]);
  Object.defineProperty(list, 'clientWidth', { get: () => capacity });
  Object.defineProperty(list, 'scrollWidth', { get: () => list.children.filter(item => !item.hidden).length * 100 });
  const menu = node('ul', { id: 'harbor-tabs-more' });
  return { list, more, menu, body: node('body', {}, [node('div', { class: 'project-header' }, [list]), menu]) };
}

const labels = [['Overview'], ['Board'], ['List'], ['Calendar', true], ['Chat', true], ['Context', true], ['Zines', true]];
const visible = list => list.children.filter(item => !item.hidden).map(item => item.textContent || 'More');

test('project tools that do not fit move into More, last first, never the active one', () => {
  const { list, more, menu, body } = strip(labels, 'Zines', 600);
  boot(body);

  assert.deepEqual(visible(list), ['Overview', 'Board', 'List', 'Calendar', 'Zines', 'More']);
  assert.equal(more.hidden, false);
  assert.deepEqual(menu.children.map(item => [item.textContent, item.hidden]), [['Chat', false], ['Context', false]]);
});

test('every tab stays in the strip when it fits, and on phones where the strip scrolls', () => {
  for (const [capacity, phone] of [[800, false], [300, true]]) {
    const { list, more, menu, body } = strip(labels, 'Board', capacity);
    boot(body, { phone });
    assert.equal(more.hidden, true);
    assert.equal(menu.children.length, 0);
    assert.equal(visible(list).length, 7);
  }
});

test('a popover is placed under the control that opened it', () => {
  const trigger = node('button', { popovertarget: 'harbor-launcher' });
  trigger.rect = { top: 8, bottom: 40, left: 1100, right: 1132 };
  const popover = node('div', { id: 'harbor-launcher', 'data-slot': 'launcher' });
  const body = node('body', {}, [trigger, popover]);
  const { documentListeners } = boot(body);
  popover.matches = selector => selector.includes('[data-slot="launcher"]');

  documentListeners.beforetoggle[0]({ target: popover, newState: 'open' });
  assert.equal(popover.style.values['--pop-top'], '46px');
  assert.equal(popover.style.values['--pop-right'], '68px');
  assert.equal(trigger.getAttribute('aria-expanded'), 'true');
  documentListeners.beforetoggle[0]({ target: popover, newState: 'closed' });
  assert.equal(trigger.getAttribute('aria-expanded'), 'false');
});
