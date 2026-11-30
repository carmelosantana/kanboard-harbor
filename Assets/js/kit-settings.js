(function (window, document) {
  'use strict';

  const invalidField = '[aria-invalid="true"]';
  const settingsSection = '[data-slot="settings-section"]';
  const settingsPage = '[data-slot="settings-page"]';
  const testAction = '[data-slot="test-action"]';
  const testButton = 'button[data-test-url]';
  const boundPages = new WeakSet();
  const pendingTests = new WeakSet();
  const testHints = new WeakMap();
  let nextErrorId = 0;
  let nextTestHintId = 0;

  function errorFor(field) {
    return field.closest('[data-slot="setting"]')?.querySelector('[data-part="error"]');
  }

  function descriptionsFor(field) {
    return (field.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean);
  }

  function clearError(field) {
    const error = errorFor(field);
    field.removeAttribute('aria-invalid');
    if (!error) return;

    error.hidden = true;
    error.textContent = '';
    const descriptions = descriptionsFor(field).filter(id => id !== error.id);
    if (descriptions.length) {
      field.setAttribute('aria-describedby', descriptions.join(' '));
    } else {
      field.removeAttribute('aria-describedby');
    }
  }

  function bindSecret(form, secret) {
    const entry = secret.querySelector('[data-part="entry"]');
    const input = entry?.querySelector('input[type="password"]');
    if (!input) return;

    const replace = secret.querySelector('[data-action="replace"]');
    replace?.addEventListener('click', () => {
      entry.removeAttribute('data-collapsed');
      input.focus();
    });

    const reveal = entry.querySelector('[data-action="reveal"]');
    reveal?.addEventListener('click', () => {
      const visible = input.type === 'password';
      input.type = visible ? 'text' : 'password';
      reveal.setAttribute('aria-pressed', String(visible));
    });

    const initiallyCollapsed = entry.hasAttribute('data-collapsed');
    form.addEventListener('reset', () => {
      entry.toggleAttribute('data-collapsed', initiallyCollapsed);
      input.type = 'password';
      reveal?.setAttribute('aria-pressed', 'false');
    });

    const remove = secret.querySelector('[data-action="remove"]');
    if (!remove || !input.name) return;
    const removeFlag = Array.from(form.querySelectorAll('input[type="hidden"]'))
      .find(field => field.name === input.name + '_remove');
    if (!removeFlag) return;
    const initialValue = removeFlag.value;

    remove.addEventListener('click', () => {
      removeFlag.value = '1';
      removeFlag.dispatchEvent(new Event('change', { bubbles: true }));
    });
    // Updating a hidden input's value also changes its native reset value.
    form.addEventListener('reset', () => { removeFlag.value = initialValue; });
  }

  function updateTestAvailability(button, slot, dirty) {
    let hint = testHints.get(button);
    if (!hint) {
      hint = document.createElement('span');
      hint.id = 'kit-settings-test-hint-' + (++nextTestHintId);
      hint.setAttribute('data-part', 'hint');
      hint.textContent = 'Save to test the new values';
      hint.hidden = true;
      slot.append(hint);
      testHints.set(button, hint);
    }

    if (hint.hidden === !dirty) return;
    hint.hidden = !dirty;
    const descriptions = descriptionsFor(button).filter(id => id !== hint.id);
    if (dirty) {
      button.setAttribute('aria-disabled', 'true');
      descriptions.push(hint.id);
    } else {
      button.removeAttribute('aria-disabled');
    }
    if (descriptions.length) {
      button.setAttribute('aria-describedby', descriptions.join(' '));
    } else {
      button.removeAttribute('aria-describedby');
    }
  }

  async function onTestAction(event) {
    const page = event.currentTarget;
    const button = event.target.closest(testButton);
    if (button?.closest(settingsPage) !== page) return;

    const slot = button.closest(testAction);
    const form = button.closest('form');
    const output = slot?.querySelector('output');
    if (!form || !output || !page.contains(form) || !page.contains(slot)) return;

    event.preventDefault();
    const bar = form.matches('form[data-settings-form]') && form.querySelector('[data-slot="save-bar"]');
    if (bar && bar.hasAttribute('data-dirty')) {
      updateTestAvailability(button, slot, true);
      return;
    }
    if (button.disabled || pendingTests.has(button)) return;
    pendingTests.add(button);

    try {
      const endpoint = button.getAttribute('data-test-url');
      const csrf = form.querySelector('input[type="hidden"][name="csrf_token"]');
      if (!endpoint || !csrf?.value) throw new Error();
      const url = new URL(endpoint, document.baseURI);
      if (url.origin !== window.location.origin || url.protocol !== window.location.protocol) {
        throw new Error();
      }

      const response = await window.fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        redirect: 'error',
        body: new URLSearchParams({ csrf_token: csrf.value }),
      });
      const result = await response.json();
      if (typeof result?.ok !== 'boolean' || typeof result.message !== 'string') throw new Error();
      output.textContent = result.message;
      output.setAttribute('data-state', result.ok ? 'ok' : 'fail');
    } catch {
      output.textContent = 'The test could not be completed.';
      output.setAttribute('data-state', 'fail');
    } finally {
      pendingTests.delete(button);
    }
  }

  function bindIndex(page) {
    if (page.getAttribute('data-layout') !== 'indexed') return;
    const index = page.querySelector('[data-slot="settings-index"]');
    const sections = page.querySelectorAll(settingsSection);
    if (!index || !sections.length) return;

    let previousGroup;
    const links = Array.from(sections, section => {
      const danger = section.getAttribute('data-tone') === 'danger';
      const group = danger ? 'danger' : section.getAttribute('data-variant') === 'extra' ? 'extra' : 'core';
      if (previousGroup && previousGroup !== group) index.append(document.createElement('hr'));
      previousGroup = group;

      const link = document.createElement('a');
      const heading = section.querySelector('h3');
      const title = Array.from(heading?.childNodes ?? []).find(node => node.nodeType === 3);
      link.textContent = title?.textContent.trim() ?? '';
      link.setAttribute('href', '#' + section.id);
      if (danger) link.setAttribute('data-tone', 'danger');
      link.addEventListener('click', () => showSection(section));
      index.append(link);
      return link;
    });

    const bar = page.querySelector('[data-slot="save-bar"]');
    let activeSection;
    function showSection(section) {
      if (section && section !== activeSection) {
        activeSection = section;
        sections.forEach((item, i) => {
          item.toggleAttribute('data-current', item === section);
          links[i].setAttribute('aria-current', String(item === section));
        });
      }
      if (bar) {
        bar.hidden = activeSection.hasAttribute('data-own-actions') && !bar.hasAttribute('data-dirty');
      }
    }

    showSection(sections[0]);
    page.setAttribute('data-ready', '');
    return showSection;
  }

  function bindForm(form, showSection) {
    form.querySelectorAll('[data-slot="secret"]').forEach(secret => bindSecret(form, secret));

    const bar = form.querySelector('[data-slot="save-bar"]');
    const isDirty = () => bar?.hasAttribute('data-dirty') === true;
    function updateTests(dirty) {
      form.querySelectorAll(testButton).forEach(button => {
        const slot = button.closest(testAction);
        if (slot && form.contains(slot)) updateTestAvailability(button, slot, dirty);
      });
    }

    const state = bar?.querySelector('[data-part="state"]');
    if (!bar) return;
    updateTests(isDirty());
    if (!state) return;

    function updateState(openInvalidSection = false) {
      const dirty = isDirty();
      updateTests(dirty);
      const invalid = form.querySelectorAll(invalidField);
      const count = invalid.length;
      if (count === 1) {
        state.textContent = '1 field needs fixing';
      } else if (count > 1) {
        state.textContent = count + ' fields need fixing';
      } else {
        state.textContent = dirty ? 'Unsaved changes' : 'All changes saved';
      }
      showSection?.(openInvalidSection ? invalid[0]?.closest(settingsSection) : undefined);
    }

    function onEdit(event) {
      const field = event.target;
      bar.toggleAttribute('data-dirty', true);
      if (field.validity?.valid && field.getAttribute('aria-invalid') === 'true') {
        clearError(field);
      }
      updateState();
    }

    form.addEventListener('input', onEdit);
    form.addEventListener('change', onEdit);
    form.addEventListener('invalid', event => {
      const field = event.target;
      const error = errorFor(field);
      if (!error) return;

      event.preventDefault();
      if (!error.id) error.id = 'kit-settings-error-' + (++nextErrorId);
      error.textContent = field.validationMessage;
      error.hidden = false;
      field.setAttribute('aria-invalid', 'true');
      const descriptions = descriptionsFor(field);
      if (!descriptions.includes(error.id)) {
        field.setAttribute('aria-describedby', [...descriptions, error.id].join(' '));
      }
      updateState(true);
    }, true);

    bar.querySelector('[data-action="discard"]')?.addEventListener('click', () => {
      form.reset();
      form.querySelectorAll(invalidField).forEach(clearError);
      bar.toggleAttribute('data-dirty', false);
      updateState();
    });

    if (showSection) updateState(true);
  }

  function bind(root) {
    if (boundPages.has(root)) return;
    boundPages.add(root);
    root.setAttribute('data-bound', '');
    root.addEventListener('click', onTestAction);

    const showSection = bindIndex(root);
    root.querySelectorAll('form[data-settings-form]').forEach(form => bindForm(form, showSection));
  }

  window.KitSettings = { bind };

  function initialize() {
    document.querySelectorAll(settingsPage).forEach(bind);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initialize);
  } else {
    initialize();
  }
})(window, document);
