/* Dash kit: the chart readout. The chart is drawn on the server and works without this. The readout copies its words
   from the table under the chart, so it can never disagree with it. */
(function (window, document) {
  'use strict';

  const charts = new WeakMap();

  function read(plot) {
    let chart = charts.get(plot);
    if (!chart) {
      chart = {
        data: JSON.parse(plot.dataset.chart),
        rows: plot.closest('.kd-chart').querySelectorAll('.kd-alt tr'),
        canvas: plot.querySelector('.kd-canvas'),
        cross: plot.querySelector('.kd-cross'),
        tip: plot.querySelector('.kd-tip'),
        at: -1,
      };
      charts.set(plot, chart);
    }
    return chart;
  }

  function element(tag, className, ...children) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    node.append(...children);
    return node;
  }

  function line(name, value, key) {
    return element('span', '', ...(key ? [element('i', key)] : []), name.textContent, element('b', '', value.textContent));
  }

  function show(plot, at) {
    const chart = read(plot);
    const { data, rows, cross, tip } = chart;
    if (chart.at === at) return;
    chart.at = at;
    cross.hidden = tip.hidden = at < 0;
    if (at < 0) return;

    const last = data.y.length - 1;
    const x = last > 0 ? at / last * 100 : 50;
    const right = x > 55;
    cross.style.left = x + '%';
    [data.y[at], data.z ? data.z[at] : null].forEach((value, i) => {
      cross.children[i].hidden = value === null;
      if (value !== null) cross.children[i].style.bottom = value + '%';
    });
    tip.style.left = right ? 'auto' : 'calc(' + x + '% + 14px)';
    tip.style.right = right ? 'calc(' + (100 - x) + '% + 14px)' : 'auto';

    const heads = rows[0].cells;
    const cells = rows[at + 1].cells;
    const parts = [element('b', '', cells[0].textContent), line(heads[1], cells[1], 'kd-ln')];
    if (cells[2]) parts.push(line(heads[2], cells[2], 'kd-ln old'), line(heads[3], cells[3]));
    for (const note of (data.a && data.a[at]) || []) parts.push(element('em', '', note));
    tip.replaceChildren(...parts);
  }

  const plotOf = event => event.target.closest && event.target.closest('.kd-plot');

  let frame = 0;
  let pointer = null;
  document.addEventListener('pointermove', event => {
    const plot = plotOf(event);
    if (!plot) return;
    pointer = { plot, x: event.clientX };
    if (frame) return;
    frame = window.requestAnimationFrame(() => {
      frame = 0;
      if (!pointer) return;
      const { data, canvas } = read(pointer.plot);
      const box = canvas.getBoundingClientRect();
      const share = Math.min(1, Math.max(0, (pointer.x - box.left) / box.width));
      show(pointer.plot, Math.round(share * (data.y.length - 1)));
    });
  });

  function leave(event) {
    if (!event.target.classList || !event.target.classList.contains('kd-plot')) return;
    pointer = null;
    show(event.target, -1);
  }
  document.addEventListener('pointerleave', leave, true);
  document.addEventListener('blur', leave, true);

  document.addEventListener('keydown', event => {
    const plot = plotOf(event);
    if (!plot || event.altKey || event.ctrlKey || event.metaKey) return;
    const { data, at } = read(plot);
    const last = data.y.length - 1;
    const next = {
      ArrowLeft: at < 0 ? last : Math.max(0, at - 1),
      ArrowRight: at < 0 ? 0 : Math.min(last, at + 1),
      Home: 0,
      End: last,
      Escape: -1,
    }[event.key];
    if (next === undefined || (event.key === 'Escape' && at < 0)) return;
    event.preventDefault();
    show(plot, next);
  });
})(window, document);
