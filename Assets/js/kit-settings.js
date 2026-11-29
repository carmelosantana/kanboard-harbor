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

  function bindForm(form) {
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
