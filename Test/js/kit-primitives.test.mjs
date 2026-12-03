import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const src = readFileSync(new URL('../../Assets/js/kit.js', import.meta.url), 'utf8');

function eventTarget() {
  const listeners = [];
  return {
    listeners,
    addEventListener(type, listener, options) {
      listeners.push({ type, listener, capture: options === true, once: options?.once });
    },
    removeEventListener(type, listener) {
      const index = listeners.findIndex(handler => handler.type === type && handler.listener === listener);
      if (index !== -1) listeners.splice(index, 1);
    },
  };
}

function harness(singleKeys) {
  const timers = new Map();
  const writes = [];
  let time = 0;
  const sheet = {
    open: false,
    showModal() { this.open = true; },
  };
  const document = {
    ...eventTarget(),
    body: { closest: () => null },
    documentElement: { dataset: { singleKeys } },
    readyState: 'complete',
    querySelectorAll: () => [],
    querySelector(selector) {
      assert.equal(selector, '[data-slot="shortcut-sheet"]');
      return sheet;
    },
  };
  const window = {
    ...eventTarget(),
    navigator: { clipboard: { async writeText(value) { writes.push(value); } } },
    setTimeout(fn, delay) {
      const id = Symbol();
      timers.set(id, { fn, due: time + delay });
      return id;
    },
    clearTimeout(id) { timers.delete(id); },
  };
  new Function('window', 'document', src)(window, document);

  return {
    sheet, writes, window, document, body: document.body,
    advance(ms) {
      time += ms;
      for (const [id, { fn, due }] of timers) {
        if (time < due) continue;
        timers.delete(id);
        fn();
      }
    },
    async emit(type, attrs) {
      const event = {
        preventDefault() { this.defaultPrevented = true; },
        stopPropagation() { this.stopped = true; },
        stopImmediatePropagation() { this.stoppedImmediately = true; },
        ...attrs,
      };
      const phases = [
        [window, true],
        [document, true],
        [event.target, false],
        [event.target?.parent, false],
        [document, false],
        [window, false],
      ];
      const results = [];
      for (const [node, capture] of phases) {
        if (event.stopped || event.stoppedImmediately) break;
        const handlers = node?.listeners?.filter(handler => handler.type === type && handler.capture === capture) ?? [];
        for (const { listener, once } of handlers) {
          if (event.stoppedImmediately) break;
          if (once) node.removeEventListener(type, listener);
          results.push(listener(event));
        }
      }
      await Promise.all(results);
      return event;
    },
  };
}

test('a delegated copy button writes its value and restores its label after two seconds', async () => {
  const h = harness();
  const button = { dataset: { copy: 'ssh example.test' }, textContent: 'Copy' };
  const child = { closest: selector => selector === '[data-slot="copy-button"]' ? button : null };

  await h.emit('click', { target: child });
  assert.deepEqual(h.writes, ['ssh example.test']);
  assert.equal(button.textContent, 'Copied');
  h.advance(1999);
  assert.equal(button.textContent, 'Copied');
  h.advance(1);
  assert.equal(button.textContent, 'Copy');
});

test('copy feedback restarts after another success and rejection leaves the label alone', async () => {
  const h = harness();
  const button = {
    dataset: { copy: '', copiedLabel: 'Copié' },
    textContent: 'Copier',
    closest: selector => selector === '[data-slot="copy-button"]' ? button : null,
  };
  await h.emit('click', { target: button });
  h.advance(1500);
  await h.emit('click', { target: button });
  assert.deepEqual(h.writes, ['', '']);
  h.advance(500);
  assert.equal(button.textContent, 'Copié');
  h.advance(1500);
  assert.equal(button.textContent, 'Copier');

  h.window.navigator.clipboard.writeText = async () => { throw new Error('Clipboard permission denied'); };
  await h.emit('click', { target: button });
  assert.equal(button.textContent, 'Copier');
});

test('a delegated range input updates the output text in its slot', async () => {
  const h = harness();
  const output = {
    textContent: '1',
    set value(value) { this.textContent = value; },
  };
  const slot = { querySelector: selector => selector === 'output' ? output : null };
  const input = {
    type: 'range',
    value: '1.7',
    closest: selector => selector === '[data-slot="range"]' ? slot : null,
  };

  await h.emit('input', { target: input });
  assert.equal(output.textContent, '1.7');
});

test('question mark opens the sheet and consumes the core shortcut', async () => {
  const h = harness();
  const event = await h.emit('keydown', { key: '?', target: { closest: () => null } });
  assert.equal(h.sheet.open, true);
  assert.equal(event.defaultPrevented, true);
  assert.equal(event.stopped, true);
});

test('question mark is left alone in an input, textarea or editable element', async () => {
  for (const tag of ['input', 'textarea', 'contenteditable']) {
    const h = harness();
    const target = {
      isContentEditable: tag === 'contenteditable',
      closest: selector => selector.split(/,\s*/).includes(tag) ? target : null,
    };
    const event = await h.emit('keydown', { key: '?', target });
    assert.equal(h.sheet.open, false, tag);
    assert.equal(event.defaultPrevented, undefined, tag);
    assert.equal(event.stopped, undefined, tag);
  }
});

test('single-key guard blocks printable shortcuts in the capture phase when switched off', async () => {
  const h = harness('off');
  let coreCalls = 0;
  h.window.addEventListener('keydown', () => { coreCalls++; });
  const target = { closest: () => null };

  const blocked = [
    { key: 'b' },
    { key: '/' },
    ...['/', '+', 'K', '?'].map(key => ({ key, shiftKey: true })),
  ];
  for (const attrs of blocked) {
    const event = await h.emit('keydown', { target, ...attrs });
    assert.equal(event.stoppedImmediately, true, attrs.key);
  }
  assert.equal(h.sheet.open, false);
  assert.equal(coreCalls, 0);
  assert.ok(h.window.listeners.some(handler => handler.type === 'keydown' && handler.capture === true));

  const allowed = [
    ...['Escape', 'Tab', 'ArrowLeft', 'ArrowUp', 'ArrowRight', 'ArrowDown'].map(key => ({ key })),
    { key: 'k', ctrlKey: true },
    { key: 'k', metaKey: true },
    { key: 'k', altKey: true },
    { key: 'b', isComposing: true },
    { key: 'b', target: { closest: selector => selector.includes('input') } },
    { key: 'b', target: { isContentEditable: true } },
  ];
  for (const attrs of allowed) {
    const event = await h.emit('keydown', { target, ...attrs });
    assert.equal(event.stoppedImmediately, undefined, attrs.key);
  }
  assert.equal(coreCalls, allowed.length);
});

test('single-key guard preserves shortcuts scoped to a focused widget or dock panel when switched off', async () => {
  const cases = [
    ...['menu', 'menubar', 'listbox', 'tree', 'grid', 'tablist', 'radiogroup', 'combobox']
      .map(role => ({ scope: `[role="${role}"]`, key: 'b' })),
    { scope: '[role="menu"]', key: '?' },
    { scope: '[role="button"]', key: ' ' },
    { scope: '[role="switch"]', key: ' ' },
    { scope: '[data-slot="dock-panel"]', key: 'b' },
  ];
  for (const { scope, key } of cases) {
    const h = harness('off');
    let coreCalls = 0;
    h.window.addEventListener('keydown', () => { coreCalls++; });
    h.document.addEventListener('keydown', () => { coreCalls++; });
    let targetCalls = 0;
    const widget = {
      ...eventTarget(),
      closest: selector => selector.split(/,\s*/).includes(scope) ? widget : null,
    };
    const target = key === ' ' ? widget : { parent: widget, closest: widget.closest };
    widget.addEventListener('keydown', () => { targetCalls++; });

    const event = await h.emit('keydown', { key, target });
    assert.equal(targetCalls, 1, scope);
    assert.equal(event.stoppedImmediately, undefined, scope);
    assert.equal(coreCalls, 0, scope);
    assert.equal(h.sheet.open, false, scope);

    const bodyEvent = await h.emit('keydown', { key, target: h.body });
    assert.equal(bodyEvent.stoppedImmediately, true, scope);
    assert.equal(coreCalls, 0, scope);
  }
});

test('single-key guard cleans up when a descendant stops propagation before the widget root', async () => {
  const h = harness('off');
  let coreCalls = 0;
  h.window.addEventListener('keydown', () => { coreCalls++; });
  h.document.addEventListener('keydown', () => { coreCalls++; });
  const widget = eventTarget();
  const target = { ...eventTarget(), parent: widget, closest: selector => selector.includes('[role="menu"]') ? widget : null };
  target.addEventListener('keydown', event => {
    if (event.key === 'b') event.stopPropagation();
  });

  await h.emit('keydown', { key: 'b', target });
  assert.equal(coreCalls, 0);
  await h.emit('keydown', { key: 'Escape', target });
  assert.equal(coreCalls, 2);

  await h.emit('keydown', { key: 'b', target });
  h.advance(0);
  assert.equal(widget.listeners.length, 0);

  const bodyEvent = await h.emit('keydown', { key: 'Escape', target: h.body });
  assert.equal(bodyEvent.stopped, undefined);
  assert.equal(coreCalls, 4);
});

test('single-key guard lets shortcuts through when switched on', async () => {
  const h = harness('on');
  const target = { closest: () => null };
  for (const key of ['b', '/', '?', 'Escape']) {
    const event = await h.emit('keydown', { key, target });
    assert.equal(event.stoppedImmediately, undefined, key);
  }
  assert.equal(h.sheet.open, true);
});
