import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const text = value => ({ textContent: value });

/** Just enough of a page for the readout: one plot and the table under it. */
function page(data, table) {
  const listeners = {};
  const node = (tagName = 'i') => ({
    tagName, hidden: true, style: {}, className: '', children: [], textContent: '',
    append(...children) { this.children.push(...children); },
    replaceChildren(...children) { this.children = children; },
  });
  const tip = node('div');
  const cross = Object.assign(node('div'), { children: [node(), node()] });
  const canvas = { getBoundingClientRect: () => ({ left: 100, width: 200 }) };
  const rows = table.map(cells => ({ cells: cells.map(text) }));
  const plot = {
    dataset: { chart: JSON.stringify(data) },
    classList: { contains: name => name === 'kd-plot' },
    closest: selector => selector === '.kd-plot' ? plot : { querySelectorAll: () => rows },
    querySelector: selector => ({ '.kd-canvas': canvas, '.kd-cross': cross, '.kd-tip': tip })[selector],
  };
  const document = {
    addEventListener: (type, listener) => { listeners[type] = listener; },
    createElement: node,
  };
  const window = { requestAnimationFrame: run => { run(); return 0; } };
  const source = readFileSync(new URL('../../Assets/js/kit-dash.js', import.meta.url), 'utf8');
  new Function('window', 'document', source)(window, document);

  const fire = (type, properties = {}) => {
    const event = { target: plot, prevented: false, preventDefault() { this.prevented = true; }, ...properties };
    listeners[type](event);
    return event;
  };
  const words = item => typeof item === 'string' ? item : item.textContent + item.children.map(words).join(' ');
  return { tip, cross, fire, read: () => tip.children.map(words).join(' | ').replace(/ +/g, ' ') };
}

const data = { y: [60, null, 80], a: { 1: ['<b>Checker stopped</b>'] } };
const table = [['Time', 'Response'], ['10:00', '120 ms'], ['10:01', '—'], ['10:02', '160 ms']];

test('arrow keys read each point in the words of the table, notes included', () => {
  const { tip, cross, fire, read } = page(data, table);
  assert.equal(fire('keydown', { key: 'ArrowRight' }).prevented, true);
  assert.equal(tip.hidden, false);
  assert.match(read(), /10:00 \| Response ?120 ms/);
  assert.equal(cross.children[0].style.bottom, '60%');

  fire('keydown', { key: 'ArrowRight' });
  assert.match(read(), /10:01 \| Response ?— \| <b>Checker stopped<\/b>/, 'a note stays text');
  assert.equal(cross.children[0].hidden, true, 'a gap has no dot');

  fire('keydown', { key: 'End' });
  fire('keydown', { key: 'ArrowRight' });
  assert.match(read(), /10:02/, 'stops at the last point');
  fire('keydown', { key: 'Escape' });
  assert.equal(tip.hidden, true);
});

test('the pointer snaps to the nearest point and leaving hides the readout', () => {
  const { tip, fire, read } = page(data, table);
  fire('pointermove', { clientX: 290 });
  assert.match(read(), /10:02/);
  fire('pointermove', { clientX: 900 });
  assert.match(read(), /10:02/);
  fire('pointerleave');
  assert.equal(tip.hidden, true);
});

test('a comparison adds its own figure and the change', () => {
  const { cross, fire, read } = page(
    { y: [50], z: [25] },
    [['Day', 'This week', 'Last week', 'Change'], ['Monday', '200', '100', '+100%']],
  );
  fire('keydown', { key: 'Home' });
  assert.match(read(), /This week ?200 \| Last week ?100 \| Change ?\+100%/);
  assert.equal(cross.style.left, '50%', 'a single point sits in the middle');
});

test('shortcuts and other keys are left alone', () => {
  const { tip, fire } = page(data, table);
  assert.equal(fire('keydown', { key: 'ArrowRight', altKey: true }).prevented, false);
  assert.equal(fire('keydown', { key: 'a' }).prevented, false);
  assert.equal(fire('keydown', { key: 'Escape' }).prevented, false);
  assert.equal(tip.hidden, true);
});
