import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { setImmediate } from 'node:timers/promises';

class Element {
  constructor(tag, attributes = {}) {
    this.tag = tag;
    this.nodeType = 1;
    this.attributes = new Map(Object.entries(attributes));
    this.children = [];
    this.childNodes = [];
    this.listeners = [];
    this.textContent = '';
    this.hidden = false;
  }

  get id() { return this.getAttribute('id') ?? ''; }
  set id(value) { this.setAttribute('id', value); }
  get name() { return this.getAttribute('name') ?? ''; }
  get type() { return this.getAttribute('type') ?? ''; }
  set type(value) { this.setAttribute('type', value); }
  focus() { this.focused = true; }
  setAttribute(name, value) { this.attributes.set(name, String(value)); }
  getAttribute(name) { return this.attributes.get(name) ?? null; }
  hasAttribute(name) { return this.attributes.has(name); }
  removeAttribute(name) { this.attributes.delete(name); }
  toggleAttribute(name, present) {
    if (present) this.setAttribute(name, '');
    else this.removeAttribute(name);
  }

  append(...children) {
    children.forEach(child => { child.parentElement = this; });
    this.childNodes.push(...children);
    this.children.push(...children.filter(child => child.nodeType === 1));
  }

  matches(selector) {
    const tag = selector.match(/^\w*/)[0];
    return (!tag || this.tag === tag) &&
      [...selector.matchAll(/\[([^=\]]+)(?:="([^"]*)")?\]/g)].every(([, name, value]) =>
        this.hasAttribute(name) && (value === undefined || this.getAttribute(name) === value));
  }

  closest(selector) {
    return this.matches(selector) ? this : this.parentElement?.closest(selector) ?? null;
  }

  contains(node) {
    return node === this || (node?.parentElement != null && this.contains(node.parentElement));
  }

  querySelectorAll(selector) {
    return this.children.flatMap(child => [
      ...(child.matches(selector) ? [child] : []),
      ...child.querySelectorAll(selector),
    ]);
  }

  querySelector(selector) { return this.querySelectorAll(selector)[0] ?? null; }

  addEventListener(type, handler, options) {
    this.listeners.push({ type, handler, capture: options === true || options?.capture === true });
  }

  dispatch(type, { bubbles = true, cancelable = true } = {}) {
    const event = new Event(type, { bubbles, cancelable });
    this.dispatchEvent(event);
    return event;
  }

  dispatchEvent(event) {
    Object.defineProperty(event, 'target', { value: this });

    const ancestors = [];
    for (let node = this.parentElement; node; node = node.parentElement) ancestors.push(node);
    const invoke = (node, capture) => {
      Object.defineProperty(event, 'currentTarget', { configurable: true, value: node });
      node.listeners.filter(listener => listener.type === event.type && listener.capture === capture)
        .forEach(listener => listener.handler(event));
    };

    ancestors.slice().reverse().forEach(node => invoke(node, true));
    invoke(this, true);
    invoke(this, false);
    if (event.bubbles) ancestors.forEach(node => invoke(node, false));
    return !event.defaultPrevented;
  }
}

const source = readFileSync(new URL('../../Assets/js/kit-settings.js', import.meta.url), 'utf8');

function setting(name, errorAttributes = {}) {
  const row = new Element('div', { 'data-slot': 'setting' });
  const field = new Element('input', { id: name, 'aria-describedby': name + '-desc' });
  field.validity = { valid: true };
  field.validationMessage = '';
  field.value = field.defaultValue = 'saved';
  const error = new Element('p', { 'data-part': 'error', ...errorAttributes });
  error.hidden = true;
  row.append(field, error);
  return { row, field, error };
}

function section(id, title, attributes = {}, ...rows) {
  const element = new Element('section', { 'data-slot': 'settings-section', id, ...attributes });
  const header = new Element('header');
  const heading = new Element('h3');
  heading.append({ nodeType: 3, textContent: title });
  header.append(heading);
  element.append(header, ...rows);
  return { element, heading };
}

function fixture({ autoBind = false, children = [], pageChildren = [], fetch, layout, serverError = false } = {}) {
  const document = new Element('document');
  document.createElement = tag => new Element(tag);
  document.readyState = 'loading';
  const location = new URL('https://board.example/kanboard/?controller=Config');
  const window = { location, fetch };
  document.baseURI = location.href;
  const page = new Element('div', { 'data-slot': 'settings-page' });
  const form = new Element('form', { 'data-settings-form': '' });
  const bar = new Element('div', { 'data-slot': 'save-bar' });
  const state = new Element('span', { 'data-part': 'state' });
  const discard = new Element('button', { 'data-action': 'discard' });
  const first = setting('first', { id: 'first-error' });
  const second = setting('second');
  state.textContent = 'All changes saved';
  bar.append(state, discard);
  const index = new Element('nav', { 'data-slot': 'settings-index' });
  const general = section('general', 'General', {}, first.row).element;
  const security = section('security', 'Security', {}, second.row).element;
  const extra = section('sharing', ' Sharing ', { 'data-variant': 'extra', 'data-own-actions': '' });
  const tag = new Element('span', { 'data-part': 'extra-tag' });
  tag.textContent = 'Vault';
  extra.heading.append(tag);
  const danger = section('danger', 'Danger zone', { 'data-tone': 'danger', 'data-own-actions': '' }).element;
  form.append(general, security, ...children, bar);
  if (layout) {
    page.setAttribute('data-layout', layout);
    page.append(index, form, extra.element, danger);
  } else {
    page.append(form);
  }
  page.append(...pageChildren);
  if (serverError) {
    second.field.setAttribute('aria-invalid', 'true');
    second.error.hidden = false;
  }
  document.append(page);
  let resets = 0;
  form.reset = () => {
    if (form.dispatch('reset').defaultPrevented) return;
    resets++;
    for (const { field } of [first, second]) {
      field.value = field.defaultValue;
      field.validity.valid = true;
    }
  };

  new Function('window', 'document', source)(window, document);
  if (autoBind) document.dispatch('DOMContentLoaded');
  else window.KitSettings.bind(page);

  const bind = () => window.KitSettings.bind(page);
  return { page, index, bar, state, discard, first, second, bind, resets: () => resets };
}

function assertCurrent(page, index, id) {
  assert.deepEqual(page.querySelectorAll('[data-current]').map(section => section.id), [id]);
  assert.deepEqual(index.querySelectorAll('[aria-current="true"]').map(link => link.getAttribute('href')), ['#' + id]);
}

function invalidate(field, message) {
  field.validity.valid = false;
  field.validationMessage = message;
  // Native constraint validation dispatches a non-bubbling invalid event.
  return field.dispatch('invalid', { bubbles: false });
}

test('input inside a settings form makes its save bar dirty', () => {
  const { bar, state, first } = fixture();
  first.field.dispatch('input');
  assert.equal(bar.hasAttribute('data-dirty'), true);
  assert.equal(state.textContent, 'Unsaved changes');
});

test('Discard resets the form and clears the dirty state and validation errors', () => {
  const { bar, state, discard, first, resets } = fixture();
  first.field.value = '';
  first.field.dispatch('input');
  invalidate(first.field, 'This field is required.');

  discard.dispatch('click');
  assert.equal(resets(), 1);
  assert.equal(first.field.value, 'saved');
  assert.equal(first.error.hidden, true);
  assert.equal(bar.hasAttribute('data-dirty'), false);
  assert.equal(state.textContent, 'All changes saved');
});

test('invalid events show inline errors and count distinct fields in the save bar', () => {
  const { state, first, second } = fixture();
  assert.equal(invalidate(first.field, 'This field is required.').defaultPrevented, true);
  assert.equal(first.error.textContent, 'This field is required.');
  assert.equal(first.error.hidden, false);
  assert.equal(first.field.getAttribute('aria-invalid'), 'true');
  assert.equal(first.field.getAttribute('aria-describedby'), 'first-desc first-error');
  assert.equal(state.textContent, '1 field needs fixing');

  invalidate(first.field, 'This field is required.');
  assert.equal(first.field.getAttribute('aria-describedby'), 'first-desc first-error');
  invalidate(second.field, 'Enter a valid number.');
  assert.ok(second.error.id);
  assert.equal(second.field.getAttribute('aria-describedby'), 'second-desc ' + second.error.id);
  assert.equal(state.textContent, '2 fields need fixing');
});

test('valid input clears its inline error and preserves its description and other errors', () => {
  const { state, first, second } = fixture();
  invalidate(first.field, 'This field is required.');
  invalidate(second.field, 'Enter a valid number.');
  first.field.validity.valid = true;
  first.field.dispatch('input');

  assert.equal(first.error.textContent, '');
  assert.equal(first.error.hidden, true);
  assert.equal(first.field.hasAttribute('aria-invalid'), false);
  assert.equal(first.field.getAttribute('aria-describedby'), 'first-desc');
  assert.equal(state.textContent, '1 field needs fixing');

  second.field.validity.valid = true;
  second.field.dispatch('input');
  assert.equal(state.textContent, 'Unsaved changes');
});

test('DOMContentLoaded binds the settings page', () => {
  const { bar, first } = fixture({ autoBind: true });
  first.field.dispatch('input');
  assert.equal(bar.hasAttribute('data-dirty'), true);
});

test('indexed layout builds links grouped by core, extra and danger sections', () => {
  const { page, index } = fixture({ layout: 'indexed', autoBind: true });
  assert.deepEqual(index.children.map(node => node.tag), ['a', 'a', 'hr', 'a', 'hr', 'a']);
  const links = index.querySelectorAll('a');
  assert.deepEqual(links.map(link => link.textContent), ['General', 'Security', 'Sharing', 'Danger zone']);
  assert.deepEqual(links.map(link => link.getAttribute('href')), ['#general', '#security', '#sharing', '#danger']);
  assert.deepEqual(links.map(link => link.getAttribute('data-tone')), [null, null, null, 'danger']);
  assert.equal(page.hasAttribute('data-ready'), true);
  assertCurrent(page, index, 'general');
});

test('clicking an index link selects its section and moves aria-current', () => {
  const { page, index } = fixture({ layout: 'indexed' });
  const [, link] = index.querySelectorAll('a');
  link.dispatch('click');
  assertCurrent(page, index, 'security');
});

test('sections with their own actions hide the save bar only while clean', () => {
  const { index, bar, first, discard } = fixture({ layout: 'indexed' });
  const [generalLink, , extraLink] = index.querySelectorAll('a');
  assert.equal(bar.hidden, false);
  extraLink.dispatch('click');
  assert.equal(bar.hidden, true);
  first.field.dispatch('input');
  assert.equal(bar.hidden, false);
  discard.dispatch('click');
  assert.equal(bar.hidden, true);
  generalLink.dispatch('click');
  assert.equal(bar.hidden, false);
  first.field.dispatch('change');
  extraLink.dispatch('click');
  assert.equal(bar.hidden, false);
});

test('native validation opens the first invalid field’s section', () => {
  const { page, index, first, second } = fixture({ layout: 'indexed' });
  const [, , extraLink] = index.querySelectorAll('a');
  extraLink.dispatch('click');
  invalidate(second.field, 'Enter a valid number.');
  assertCurrent(page, index, 'security');
  invalidate(first.field, 'This field is required.');
  invalidate(second.field, 'Enter a valid number.');
  assertCurrent(page, index, 'general');
});

test('indexed layout opens a server-rendered invalid field’s section on load', () => {
  const { page, index } = fixture({ layout: 'indexed', serverError: true });
  assertCurrent(page, index, 'security');
});

test('split layout leaves the index empty and sections visible', () => {
  const { page, index, bar, second } = fixture({ layout: 'split', serverError: true });
  invalidate(second.field, 'Enter a valid number.');
  assert.equal(index.children.length, 0);
  assert.equal(page.hasAttribute('data-ready'), false);
  assert.equal(page.hasAttribute('data-bound'), true, 'every bound page is marked so CSS can collapse stored secrets');
  assert.equal(page.querySelectorAll('[data-current]').length, 0);
  assert.equal(bar.hidden, false);
});

function secretFixture() {
  const secret = new Element('div', { 'data-slot': 'secret', 'data-state': 'stored', 'data-value': 'stored-key' });
  const current = new Element('div', { 'data-part': 'current' });
  const replace = new Element('button', { 'data-action': 'replace', 'data-value': 'stored-key' });
  const remove = new Element('button', { 'data-action': 'remove' });
  const entry = new Element('div', { 'data-part': 'entry', 'data-collapsed': '' });
  const input = new Element('input', { type: 'password', name: 'api_key', 'data-value': 'stored-key' });
  const reveal = new Element('button', { 'data-action': 'reveal', 'aria-pressed': 'false' });
  const removeFlag = new Element('input', { type: 'hidden', name: 'api_key_remove' });
  input.value = '';
  removeFlag.value = '0';
  current.append(replace, remove);
  entry.append(input, reveal);
  secret.append(current, entry);
  return { ...fixture({ children: [secret, removeFlag] }), replace, remove, entry, input, reveal, removeFlag };
}

test('Replace opens and focuses the secret entry without filling its input', () => {
  const { replace, entry, input } = secretFixture();
  replace.dispatch('click');
  assert.equal(entry.hasAttribute('data-collapsed'), false);
  assert.equal(input.focused, true);
  assert.equal(input.value, '');
});

test('Remove marks the secret for removal on save and makes the form dirty', () => {
  const { remove, removeFlag, bar, state, discard } = secretFixture();
  remove.dispatch('click');
  assert.equal(removeFlag.value, '1');
  assert.equal(bar.hasAttribute('data-dirty'), true);
  assert.equal(state.textContent, 'Unsaved changes');

  discard.dispatch('click');
  assert.equal(removeFlag.value, '0');
  assert.equal(state.textContent, 'All changes saved');
});

test('Show toggles password visibility and aria-pressed', () => {
  const { input, reveal } = secretFixture();
  reveal.dispatch('click');
  assert.equal(input.type, 'text');
  assert.equal(reveal.getAttribute('aria-pressed'), 'true');
  reveal.dispatch('click');
  assert.equal(input.type, 'password');
  assert.equal(reveal.getAttribute('aria-pressed'), 'false');
});

test('Discard collapses a replaced secret entry and hides its password', () => {
  const { replace, entry, input, reveal, discard } = secretFixture();
  replace.dispatch('click');
  reveal.dispatch('click');
  assert.equal(entry.hasAttribute('data-collapsed'), false);
  assert.equal(input.type, 'text');

  discard.dispatch('click');
  assert.equal(entry.hasAttribute('data-collapsed'), true);
  assert.equal(input.type, 'password');
  assert.equal(reveal.getAttribute('aria-pressed'), 'false');
});

function testAction(url = '?controller=Config&action=test') {
  const slot = new Element('div', { 'data-slot': 'test-action' });
  const button = new Element('button', { type: 'button', 'data-test-url': url, 'aria-describedby': 'test-desc' });
  const description = new Element('span', { id: 'test-desc' });
  const output = new Element('output', { role: 'status' });
  slot.append(button, description, output);
  return { slot, button, output };
}

function csrfField(value) {
  const csrf = new Element('input', { type: 'hidden', name: 'csrf_token' });
  csrf.value = value;
  return csrf;
}

function testActionFixture(fetch, url, pageChildren) {
  const action = testAction(url);
  return { ...fixture({ children: [csrfField('form-token&value'), action.slot], pageChildren, fetch }), ...action };
}

function recordCheck() {
  const action = testAction('?controller=Records&action=check');
  const form = new Element('form');
  form.append(csrfField('record-token'), action.slot);
  return { form, ...action };
}

test('Check in a record form posts its own token and updates its own output, including rows added later', async () => {
  const record = recordCheck();
  const addedRecord = recordCheck();
  const calls = [];
  const { page, output } = testActionFixture(async (url, options) => {
    calls.push([url.searchParams.get('action'), options.body.get('csrf_token')]);
    return Response.json({ ok: true, message: 'Record checked.' });
  }, undefined, [record.form]);
  page.append(addedRecord.form);

  for (const action of [record, addedRecord]) {
    assert.equal(action.button.dispatch('click').defaultPrevented, true);
    await setImmediate();
    assert.equal(action.output.textContent, 'Record checked.');
    assert.equal(action.output.getAttribute('data-state'), 'ok');
  }
  assert.deepEqual(calls, [['check', 'record-token'], ['check', 'record-token']]);
  assert.equal(output.textContent, '');
});

test('Check stays available in a record form when the settings form is dirty', async () => {
  const record = recordCheck();
  let calls = 0;
  const { first, bar } = testActionFixture(async () => {
    calls++;
    return Response.json({ ok: true, message: 'Record checked.' });
  }, undefined, [record.form]);
  first.field.dispatch('input');
  assert.equal(bar.hasAttribute('data-dirty'), true);
  assert.equal(record.button.hasAttribute('aria-disabled'), false);
  assert.equal(record.slot.querySelector('[data-part="hint"]'), null);

  record.button.dispatch('click');
  await setImmediate();
  assert.equal(calls, 1);
  assert.equal(record.output.getAttribute('data-state'), 'ok');
});

test('Test explains why it is unavailable while dirty and leaves the previous result alone', async () => {
  let calls = 0;
  const { slot, button, output, first, state } = testActionFixture(async () => { calls++; });
  const hint = slot.querySelector('[data-part="hint"]');
  assert.equal(hint?.hidden, true);
  output.textContent = 'Connection verified.';
  output.setAttribute('data-state', 'ok');

  first.field.dispatch('input');
  assert.equal(state.textContent, 'Unsaved changes');
  assert.equal(button.getAttribute('aria-disabled'), 'true');
  assert.ok(!button.disabled);
  assert.ok(hint.id);
  assert.equal(hint.hidden, false);
  assert.equal(hint.textContent, 'Save to test the new values');
  assert.equal(button.getAttribute('aria-describedby'), 'test-desc ' + hint.id);

  assert.equal(button.dispatch('click').defaultPrevented, true);
  await setImmediate();
  assert.equal(calls, 0);
  assert.equal(output.textContent, 'Connection verified.');
  assert.equal(output.getAttribute('data-state'), 'ok');
});

test('Binding a page twice installs one click listener and sends one request per click', async () => {
  let calls = 0;
  const { page, bind, slot, button } = testActionFixture(async () => {
    calls++;
    return Response.json({ ok: true, message: 'Connection verified.' });
  });
  bind();
  assert.equal(page.listeners.filter(listener => listener.type === 'click').length, 1);
  assert.equal(slot.querySelectorAll('[data-part="hint"]').length, 1);

  button.dispatch('click');
  button.dispatch('click');
  await setImmediate();
  assert.equal(calls, 1);

  button.dispatch('click');
  await setImmediate();
  assert.equal(calls, 2);
});

test('Discard makes Test available again and preserves its original description', async () => {
  let calls = 0;
  const { slot, button, output, first, discard, state } = testActionFixture(async () => {
    calls++;
    return Response.json({ ok: true, message: 'Connection verified.' });
  });
  first.field.dispatch('change');
  assert.equal(button.getAttribute('aria-disabled'), 'true');

  discard.dispatch('click');
  assert.equal(state.textContent, 'All changes saved');
  assert.equal(button.hasAttribute('aria-disabled'), false);
  assert.equal(button.getAttribute('aria-describedby'), 'test-desc');
  assert.equal(slot.querySelector('[data-part="hint"]').hidden, true);

  button.dispatch('click');
  await setImmediate();
  assert.equal(calls, 1);
  assert.equal(output.textContent, 'Connection verified.');
});

test('Test posts the form CSRF token and displays the endpoint result', async () => {
  const calls = [];
  const results = [
    { ok: true, message: 'Connection verified.' },
    { ok: false, message: 'Connection declined.' },
  ];
  const { button, output } = testActionFixture(async (url, options) => {
    calls.push({ url, options });
    return Response.json(results[calls.length - 1]);
  });

  for (const result of results) {
    button.dispatch('click');
    await setImmediate();
    assert.equal(output.getAttribute('data-state'), result.ok ? 'ok' : 'fail');
    assert.equal(output.textContent, result.message);
  }

  assert.equal(calls.length, 2);
  for (const { url, options } of calls) {
    assert.equal(String(url), 'https://board.example/kanboard/?controller=Config&action=test');
    assert.equal(options.method, 'POST');
    assert.equal(options.credentials, 'same-origin');
    assert.equal(options.redirect, 'error');
    assert.equal(new URLSearchParams(options.body).get('csrf_token'), 'form-token&value');
  }
});

test('Test displays the same fixed failure for non-JSON and network errors', async () => {
  for (const fetch of [
    async () => new Response('Private server response'),
    async () => { throw new Error('Private network error'); },
  ]) {
    const { button, output } = testActionFixture(fetch);
    button.dispatch('click');
    await setImmediate();
    assert.equal(output.getAttribute('data-state'), 'fail');
    assert.equal(output.textContent, 'The test could not be completed.');
  }
});

test('Test rejects a different origin before sending the CSRF token', async () => {
  for (const url of ['https://other.example/test', '//other.example/test']) {
    let calls = 0;
    const { button, output } = testActionFixture(async () => { calls++; }, url);
    button.dispatch('click');
    await setImmediate();
    assert.equal(calls, 0);
    assert.equal(output.getAttribute('data-state'), 'fail');
    assert.equal(output.textContent, 'The test could not be completed.');
  }
});
