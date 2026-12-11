(function (window, document) {
  'use strict';

  const phone = window.matchMedia ? window.matchMedia('(max-width: 640px)') : { matches: false };

  // --- Popovers: place under the control that opened them ---
  function place(popover, trigger) {
    const rect = trigger.getBoundingClientRect();
    const style = popover.style;
    style.setProperty('--pop-top', Math.round(rect.bottom + 6) + 'px');
    if (popover.dataset.slot === 'tabs-more-menu') {
      style.setProperty('--pop-left', Math.max(12, Math.round(rect.left)) + 'px');
    } else {
      style.setProperty('--pop-right', Math.max(12, Math.round(window.innerWidth - rect.right)) + 'px');
    }
  }

  function triggerFor(popover) {
    return document.querySelector('[popovertarget="' + popover.id + '"]');
  }

  document.addEventListener('beforetoggle', function (event) {
    const popover = event.target;
    if (!(popover instanceof window.HTMLElement) || !popover.matches('[data-slot="launcher"], [data-slot="user-menu"], [data-slot="tabs-more-menu"]')) {
      return;
    }
    const trigger = triggerFor(popover);
    if (!trigger) return;
    const open = event.newState === 'open';
    trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (open) place(popover, trigger);
  }, true);

  // --- Launcher: filter and arrow keys ---
  function launcher(root) {
    const filter = root.querySelector('[data-launcher-filter]');
    const empty = root.querySelector('[data-launcher-empty]');
    const tiles = function () {
      return Array.from(root.querySelectorAll('a[data-app]')).filter(function (tile) {
        return !tile.closest('li').hidden;
      });
    };

    function apply() {
      const words = filter.value.trim().toLowerCase().split(/\s+/).filter(Boolean);
      let shown = 0;
      root.querySelectorAll('section').forEach(function (section) {
        let visible = 0;
        section.querySelectorAll('a[data-app]').forEach(function (tile) {
          const text = (tile.textContent + ' ' + (tile.dataset.keywords || '')).toLowerCase();
          const match = words.every(function (word) { return text.indexOf(word) !== -1; });
          tile.closest('li').hidden = !match;
          if (match) visible++;
        });
        section.hidden = visible === 0;
        shown += visible;
      });
      if (empty) empty.hidden = shown !== 0;
    }

    function columns(list) {
      const first = list[0] ? list[0].getBoundingClientRect().top : 0;
      let count = 0;
      while (count < list.length && Math.abs(list[count].getBoundingClientRect().top - first) < 2) count++;
      return Math.max(1, count);
    }

    filter.addEventListener('input', apply);
    root.addEventListener('toggle', function (event) {
      if (event.newState === 'open') {
        filter.value = '';
        apply();
        filter.focus();
      }
    });
    root.addEventListener('keydown', function (event) {
      const list = tiles();
      const index = list.indexOf(document.activeElement);
      if (event.target === filter) {
        if (event.key === 'Enter' && list[0]) {
          event.preventDefault();
          list[0].click();
        } else if (event.key === 'ArrowDown' && list[0]) {
          event.preventDefault();
          list[0].focus();
        }
        return;
      }
      if (index === -1) return;
      const step = { ArrowRight: 1, ArrowLeft: -1, ArrowDown: columns(list), ArrowUp: -columns(list) }[event.key];
      if (step === undefined) {
        // Typing while a tile has focus goes back to the filter.
        if (event.key.length === 1 && !event.ctrlKey && !event.metaKey && !event.altKey) filter.focus();
        return;
      }
      event.preventDefault();
      const next = index + step;
      if (next < 0) filter.focus();
      else if (next < list.length) list[next].focus();
    });
  }

  // --- Settings sidebar: type to narrow a long list ---
  function navFilter(root) {
    const filter = root.querySelector('[data-nav-filter]');
    const empty = root.querySelector('[data-nav-empty]');
    const parts = Array.from(root.children);
    const lists = parts.filter(function (node) { return node.tagName === 'UL'; });
    const first = function () {
      for (const list of lists) {
        for (const item of Array.from(list.children)) {
          const link = item.hidden ? null : item.querySelector('a[href]');
          if (link) return link;
        }
      }
      return null;
    };

    filter.hidden = false;
    filter.addEventListener('input', function () {
      const words = filter.value.trim().toLowerCase().split(/\s+/).filter(Boolean);
      let shown = 0;
      lists.forEach(function (list) {
        let visible = 0;
        Array.from(list.children).forEach(function (item) {
          const text = item.textContent.toLowerCase();
          const match = words.every(function (word) { return text.indexOf(word) !== -1; });
          item.hidden = !match;
          if (match) visible++;
        });
        list.hidden = visible === 0;
        const heading = parts[parts.indexOf(list) - 1];
        if (heading && heading.tagName === 'H2') heading.hidden = visible === 0;
        shown += visible;
      });
      if (empty) empty.hidden = shown !== 0;
    });
    filter.addEventListener('keydown', function (event) {
      const link = first();
      if (!link) return;
      if (event.key === 'Enter') {
        event.preventDefault();
        link.click();
      } else if (event.key === 'ArrowDown') {
        event.preventDefault();
        link.focus();
      }
    });
  }

  // --- Project tabs: tools that do not fit move into More ---
  function fitTabs(strip) {
    const more = strip.querySelector('[data-slot="tabs-more"]');
    const menu = document.getElementById('harbor-tabs-more');
    if (!more || !menu) return;

    const tools = Array.from(strip.querySelectorAll('li[data-tab-tool]'));
    tools.forEach(function (tool) { tool.hidden = false; });
    more.hidden = true;
    const fits = function () { return strip.scrollWidth <= strip.clientWidth + 1; };
    if (!phone.matches && !fits()) {
      more.hidden = false;
      for (let index = tools.length - 1; index >= 0 && !fits(); index--) {
        if (!tools[index].classList.contains('active')) tools[index].hidden = true;
      }
    }

    const hidden = tools.filter(function (tool) { return tool.hidden; });
    if (hidden.length === 0) {
      more.hidden = true;
      if (menu.matches(':popover-open')) menu.hidePopover();
    }
    menu.replaceChildren.apply(menu, hidden.map(function (tool) {
      const copy = tool.cloneNode(true);
      copy.hidden = false;
      return copy;
    }));
  }

  function init() {
    const root = document.querySelector('[data-slot="launcher"]');
    if (root && root.querySelector('[data-launcher-filter]')) launcher(root);

    const nav = document.querySelector('[data-slot="settings-nav"]');
    if (nav && nav.querySelector('[data-nav-filter]')) navFilter(nav);

    const strip = document.querySelector('ul.views[data-slot="project-tabs"]');
    if (strip) {
      let frame = 0;
      const schedule = function () {
        window.cancelAnimationFrame(frame);
        frame = window.requestAnimationFrame(function () { fitTabs(strip); });
      };
      fitTabs(strip);
      if (window.ResizeObserver) new window.ResizeObserver(schedule).observe(strip.closest('.project-header') || strip);
      else window.addEventListener('resize', schedule);
      if (document.fonts && document.fonts.ready) document.fonts.ready.then(schedule);
    }
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})(window, document);
