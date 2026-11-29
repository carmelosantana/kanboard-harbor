(function (window, document) {
  'use strict';

  const invalidField = '[aria-invalid="true"]';
  let nextErrorId = 0;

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

  function bindTestAction(form, slot) {
    const button = slot.querySelector('button[data-test-url]');
    const output = slot.querySelector('output');
    if (!button || !output) return;

    button.addEventListener('click', async event => {
      event.preventDefault();
      if (button.disabled) return;
      button.disabled = true;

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
        button.disabled = false;
      }
    });
  }

  function bindForm(form) {
    form.querySelectorAll('[data-slot="secret"]').forEach(secret => bindSecret(form, secret));
    form.querySelectorAll('[data-slot="test-action"]').forEach(slot => bindTestAction(form, slot));

    const bar = form.querySelector('[data-slot="save-bar"]');
    const state = bar?.querySelector('[data-part="state"]');
    if (!state) return;

    function updateState() {
      const count = form.querySelectorAll(invalidField).length;
      if (count === 1) {
        state.textContent = '1 field needs fixing';
      } else if (count > 1) {
        state.textContent = count + ' fields need fixing';
      } else {
        state.textContent = bar.hasAttribute('data-dirty') ? 'Unsaved changes' : 'All changes saved';
      }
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
      updateState();
    }, true);

    bar.querySelector('[data-action="discard"]')?.addEventListener('click', () => {
      form.reset();
      form.querySelectorAll(invalidField).forEach(clearError);
      bar.toggleAttribute('data-dirty', false);
      updateState();
    });
  }

  function bind(root) {
    root.querySelectorAll('form[data-settings-form]').forEach(bindForm);
  }

  window.KitSettings = { bind };

  function initialize() {
    document.querySelectorAll('[data-slot="settings-page"]').forEach(bind);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initialize);
  } else {
    initialize();
  }
})(window, document);
