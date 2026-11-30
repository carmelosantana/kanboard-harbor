import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createContext, runInContext } from 'node:vm';

const core = readFileSync(new URL('../../Assets/js/kit.js', import.meta.url), 'utf8');
const phone = readFileSync(new URL('../../Assets/js/kit-phone.js', import.meta.url), 'utf8');

function harness({ tabBar = true } = {}) {
  function target() {
    const listeners = new Map();
    return {
      addEventListener(type, listener) {
        if (!listeners.has(type)) listeners.set(type, []);
        listeners.get(type).push(listener);
      },
      emit(type, event) {
        for (const listener of listeners.get(type) ?? []) listener(event);
      },
    };
  }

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
  const bar = { ...target(), contains: node => [me, create, createLink].includes(node) };
  const menu = {
    children: [],
    replaceChildren(...children) { this.children = children; },
    append(...children) { this.children.push(...children); },
  };
  const meSheet = { querySelector: selector => selector === 'ul[data-part="menu"]' ? menu : null };
  const newSheet = {};
  const profile = item('My profile');
  const headerMenu = { children: [profile] };
  const elements = new Map([
    ['[data-slot="tab-bar"]', tabBar ? bar : null],
    ['#harbor-phone-me', meSheet],
    ['#harbor-phone-new', newSheet],
    ['header .menus-container > .dropdown:last-child > ul', headerMenu],
  ]);
  const document = {
    ...target(),
    readyState: 'loading',
    querySelector: selector => elements.get(selector) ?? null,
    querySelectorAll: () => [],
  };
  const window = {};
  const context = createContext({ window, document });
  runInContext(core, context);
  const popups = [];
  window.Kit.popup = (anchor, panel, { preset }) => {
    const popup = { anchor, panel, preset, opens: 1 };
    popups.push(popup);
    return { open() { popup.opens++; } };
  };
  runInContext(phone, context);

  return {
    Kit: window.Kit, document, me, create, createLink, menu, meSheet, newSheet, profile, headerMenu, popups, item,
    click(button) {
      // Click the icon inside the button to exercise delegated tab lookup.
      const event = { target: { closest: selector => button.closest(selector) } };
      bar.emit('click', event);
      document.emit('click', event);
    },
  };
}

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
