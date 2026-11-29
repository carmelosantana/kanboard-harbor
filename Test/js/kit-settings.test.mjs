import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

class Element {
  constructor(tag, attributes = {}) {
    this.tag = tag;
    this.attributes = new Map(Object.entries(attributes));
    this.children = [];
    this.listeners = [];
    this.textContent = '';
    this.hidden = false;
  }

  get id() { return this.getAttribute('id') ?? ''; }
  set id(value) { this.setAttribute('id', value); }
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
    this.children.push(...children);
  }

  matches(selector) {
    const [, tag, name, value] = selector.match(/^(\w*)\[([^=\]]+)(?:="([^"]*)")?\]$/);
    return (!tag || this.tag === tag) && this.hasAttribute(name) &&
      (value === undefined || this.getAttribute(name) === value);
  }

  closest(selector) {
    return this.matches(selector) ? this : this.parentElement?.closest(selector) ?? null;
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
    Object.defineProperty(event, 'target', { value: this });

    const ancestors = [];
    for (let node = this.parentElement; node; node = node.parentElement) ancestors.push(node);
    const invoke = (node, capture) => {
      node.listeners.filter(listener => listener.type === type && listener.capture === capture)
        .forEach(listener => listener.handler(event));
    };

    ancestors.slice().reverse().forEach(node => invoke(node, true));
    invoke(this, true);
    invoke(this, false);
    if (bubbles) ancestors.forEach(node => invoke(node, false));
    return event;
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

function fixture({ autoBind = false } = {}) {
  const document = new Element('document');
  document.readyState = 'loading';
  const window = {};
  const page = new Element('div', { 'data-slot': 'settings-page' });
  const form = new Element('form', { 'data-settings-form': '' });
  const bar = new Element('div', { 'data-slot': 'save-bar' });
  const state = new Element('span', { 'data-part': 'state' });
  const discard = new Element('button', { 'data-action': 'discard' });
  const first = setting('first', { id: 'first-error' });
  const second = setting('second');
  state.textContent = 'All changes saved';
  bar.append(state, discard);
  form.append(first.row, second.row, bar);
  page.append(form);
  document.append(page);
  let resets = 0;
  form.reset = () => {
    resets++;
    for (const { field } of [first, second]) {
      field.value = field.defaultValue;
      field.validity.valid = true;
    }
  };

  new Function('window', 'document', source)(window, document);
  if (autoBind) document.dispatch('DOMContentLoaded');
  else window.KitSettings.bind(page);

  return { bar, state, discard, first, second, resets: () => resets };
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
