// Harbor app shell live check: header, launcher, command palette, user menu, project tabs and dock.
// Run it against a throwaway stack with made-up data and every plugin you want in the launcher mounted:
//   KB_URL=http://127.0.0.1:8096 KB_USER=admin KB_PASS=admin \
//   PLAYWRIGHT=~/.claude/render-harness/node_modules/playwright node Harbor/Test/e2e/shell-e2e.mjs
// Options: KB_PROJECT (default 1), SHELL_E2E_OUT (default ./shell-e2e-out), SHELL_E2E_APP (launcher filter
// text, default "proj" for core Projects), SHELL_E2E_DOCK (dock action id whose panel must open; optional).
// It switches the signed-in user's theme and leaves it on the last one checked (dark).
import { createRequire } from 'node:module';
import { mkdirSync } from 'node:fs';
import { join, resolve } from 'node:path';

const { chromium } = createRequire(import.meta.url)(process.env.PLAYWRIGHT || 'playwright');
const BASE = (process.env.KB_URL || 'http://127.0.0.1:8096').replace(/\/$/, '');
const USER = process.env.KB_USER || 'admin';
const PASS = process.env.KB_PASS || 'admin';
const PROJECT = Number(process.env.KB_PROJECT || 1);
const APP = process.env.SHELL_E2E_APP || 'proj';
const DOCK = process.env.SHELL_E2E_DOCK || '';
const OUT = resolve(process.env.SHELL_E2E_OUT || 'shell-e2e-out');
mkdirSync(OUT, { recursive: true });

const VIEWPORTS = { desktop: { width: 1280, height: 800 }, phone: { width: 375, height: 812 } };
const THEMES = ['light', 'dark'];
const results = [];
const check = (condition, message) => { if (!condition) throw new Error(message); };

function record(name, ok, evidence) {
  results.push({ name, ok });
  console.log(`${ok ? 'PASS' : 'FAIL'} ${name} :: ${typeof evidence === 'string' ? evidence : JSON.stringify(evidence)}`);
}

async function step(name, page, fn) {
  try {
    record(name, true, await fn() ?? 'ok');
  } catch (error) {
    const shot = join(OUT, `fail-${name.replace(/[^a-z0-9]+/gi, '-')}.png`);
    await page.screenshot({ path: shot }).catch(() => {});
    record(name, false, `${error.message.split('\n')[0]} (shot ${shot})`);
  }
}

const sideways = page => page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
// Menus fade in over 120 ms; wait so a shot never catches one half drawn.
const shot = async (page, name) => { await page.waitForTimeout(250); await page.screenshot({ path: join(OUT, `${name}.png`) }); };

const browser = await chromium.launch();
for (const [device, viewport] of Object.entries(VIEWPORTS)) {
  const phone = device === 'phone';
  const context = await browser.newContext({ viewport, hasTouch: phone, serviceWorkers: 'block' });
  const page = await context.newPage();
  const problems = [];
  page.on('pageerror', error => problems.push(`pageerror ${String(error).slice(0, 160)}`));
  page.on('console', message => {
    // /realtime/ticket answers 503 on a stack with no Realtime server; that is not the shell's.
    if (message.type() === 'error' && !/realtime|503/i.test(message.text())) problems.push(`console ${message.text().slice(0, 160)}`);
  });

  await page.goto(`${BASE}/login`);
  await page.fill('input[name=username]', USER);
  await page.fill('input[name=password]', PASS);
  await Promise.all([page.waitForNavigation(), page.click('button[type=submit]')]);

  for (const theme of THEMES) {
    const tag = `${device}-${theme}`;
    const open = async (path) => { await page.goto(BASE + path, { waitUntil: 'load' }); await page.waitForTimeout(300); };

    await step(`${tag} user menu sets the theme`, page, async () => {
      await open('/dashboard');
      await page.click('[data-slot=user-menu-trigger]');
      const menu = page.locator('#harbor-user-menu');
      check(await menu.evaluate(node => node.matches(':popover-open')), 'user menu did not open');
      const facts = await menu.evaluate(node => ({
        links: [...node.querySelectorAll('li > a')].map(a => a.textContent.trim()),
        bare: [...node.querySelectorAll('li > a')].filter(a => !a.querySelector('i.fa, svg')).map(a => a.textContent.trim()),
        box: node.getBoundingClientRect().toJSON(),
      }));
      check(facts.bare.length === 0, `menu links without an icon: ${facts.bare.join(', ')}`);
      check(facts.box.left >= 0 && facts.box.right <= viewport.width + 1, 'user menu leaves the viewport');
      await shot(page, `${tag}-user-menu`);
      const label = theme === 'light' ? 'Light' : 'Dark';
      await Promise.all([
        page.waitForNavigation(),
        menu.locator('[role=group]').first().getByRole('button', { name: label, exact: true }).click(),
      ]);
      const pressed = await page.locator('#harbor-user-menu [role=group]').first()
        .locator('button[aria-pressed=true]').textContent();
      check(pressed.trim() === label, `theme button pressed: ${pressed.trim()}`);
      return { links: facts.links };
    });

    await step(`${tag} header controls line up`, page, async () => {
      await open('/dashboard');
      const boxes = await page.evaluate(() => [...document.querySelectorAll(
        'header[data-slot=app-header] .menus-container :is([data-slot=launcher-trigger], [data-slot=user-menu-trigger], .notification > a, .header-creation-menu > a, a[data-slot=switchboard-trigger])'
      )].filter(node => node.getClientRects().length).map(node => {
        const box = node.getBoundingClientRect();
        return { what: node.getAttribute('data-slot') || node.parentElement.className, height: Math.round(box.height), middle: Math.round(box.top + box.height / 2) };
      }));
      check(boxes.length >= 3, `only ${boxes.length} header controls`);
      const middles = boxes.map(box => box.middle);
      check(Math.max(...middles) - Math.min(...middles) <= 1, `controls off the centre line: ${JSON.stringify(boxes)}`);
      check(await sideways(page) <= 0, 'dashboard scrolls sideways');
      await shot(page, `${tag}-dashboard`);
      // Core renames the trigger's class while its menu is open; nothing may move when it does.
      const places = () => page.evaluate(() => [...document.querySelectorAll('header[data-slot=app-header] .menus-container > *')]
        .filter(node => node.getClientRects().length).map(node => { const box = node.getBoundingClientRect(); return [box.x, box.y, box.width, box.height].map(Math.round).join(','); }).join(' '));
      const closed = await places();
      await page.locator('header[data-slot=app-header] .header-creation-menu > a').click();
      await page.locator('#dropdown ul').waitFor({ timeout: 3000 });
      const opened = await places();
      await page.mouse.click(2, 2);
      check(opened === closed, `header controls move when the + menu opens: ${closed} → ${opened}`);
      const padded = await page.evaluate(() => [...document.querySelectorAll('header[data-slot=app-header] .menus-container .fa')]
        .filter(icon => icon.getClientRects().length && parseFloat(getComputedStyle(icon).paddingRight) > 0).length);
      check(padded === 0, `${padded} header icons carry core's side padding`);
      // The project switcher, the search field and every button share one height and one gap.
      const row = await page.evaluate(() => {
        const kids = [...document.querySelectorAll('header[data-slot=app-header] :is(.menus-container > *, .select-dropdown-input-container)')]
          .filter(node => node.getClientRects().length).map(node => node.getBoundingClientRect()).sort((a, b) => a.x - b.x);
        return {
          heights: [...new Set(kids.map(box => Math.round(box.height)))].join(),
          gaps: [...new Set(kids.slice(1).map((box, index) => Math.round(box.x - kids[index].right)))].join(),
        };
      });
      check(row.heights === '32', `header controls are not all 32px tall: ${row.heights}`);
      if (!phone) {
        check(row.gaps === '8', `header controls are not 8px apart: ${row.gaps}`);
        for (const link of await page.locator('header[data-slot=app-header] .menus-container a:visible').all()) {
          await link.hover();
          const line = await link.evaluate(node => getComputedStyle(node).textDecorationLine);
          check(line === 'none', `a header control underlines on hover: ${await link.getAttribute('class') || await link.getAttribute('data-slot')}`);
        }
        await page.mouse.move(2, 2);
      }
      const title = await page.locator('header[data-slot=app-header] > .title-container').isVisible();
      check(title === !phone, phone ? 'the title shows on a phone' : 'the title is hidden on desktop');
      return boxes.map(box => `${box.what} ${box.height}px`).join(', ');
    });

    await step(`${tag} launcher filters and opens an app`, page, async () => {
      await open('/dashboard');
      await page.click('[data-slot=launcher-trigger]');
      const launcher = page.locator('#harbor-launcher');
      check(await launcher.evaluate(node => node.matches(':popover-open')), 'launcher did not open');
      const before = await launcher.evaluate(node => {
        const box = node.getBoundingClientRect();
        const tiles = [...node.querySelectorAll('a[data-app]')];
        return {
          total: tiles.length,
          bare: tiles.filter(tile => !tile.querySelector('[data-slot=app-icon] :is(i, svg, img)')).map(tile => tile.dataset.app),
          sections: [...node.querySelectorAll('section > h2')].map(heading => heading.textContent.trim()),
          inside: box.left >= 0 && box.right <= innerWidth + 1 && box.bottom <= innerHeight + 1,
        };
      });
      check(before.total >= 2, `launcher has ${before.total} apps`);
      check(before.bare.length === 0, `apps without an icon: ${before.bare.join(', ')}`);
      check(before.inside, 'launcher leaves the viewport');
      await shot(page, `${tag}-launcher`);
      await page.keyboard.type(APP);
      const shown = await launcher.evaluate(node => [...node.querySelectorAll('a[data-app]')]
        .filter(tile => tile.getClientRects().length).map(tile => tile.textContent.trim()));
      check(shown.length >= 1 && shown.length < before.total, `filter "${APP}" left ${shown.length} of ${before.total}`);
      const target = await launcher.evaluate(node => [...node.querySelectorAll('a[data-app]')]
        .find(tile => tile.getClientRects().length).href);
      await Promise.all([page.waitForNavigation(), page.keyboard.press('Enter')]);
      check(page.url() === target, `Enter went to ${page.url()}, expected ${target}`);
      return { apps: before.total, sections: before.sections, filter: shown, opened: page.url().replace(BASE, '') };
    });

    await step(`${tag} palette opens from the header and runs an app`, page, async () => {
      await open('/dashboard');
      const trigger = page.locator('a[data-slot=switchboard-trigger]');
      if (await trigger.count() === 0) return 'Switchboard is not installed; skipped';
      check(await trigger.count() === 1, 'more than one palette trigger');
      if (phone) await trigger.click(); else await page.keyboard.press('Control+k');
      const dialog = page.locator('dialog[data-slot=switchboard]');
      await dialog.locator('[role=option]').first().waitFor({ timeout: 5000 });
      const rows = await dialog.evaluate(node => ({
        total: node.querySelectorAll('[role=option]').length,
        bare: [...node.querySelectorAll('[role=option]')].filter(option => !option.querySelector('i.fa')).length,
        groups: [...node.querySelectorAll('[role=presentation]')].map(group => group.textContent.trim()),
      }));
      check(rows.bare === 0, `${rows.bare} palette rows without an icon`);
      check(new Set(rows.groups).size === rows.groups.length, `a palette heading repeats: ${rows.groups.join(', ')}`);
      await shot(page, `${tag}-palette`);
      // A phone palette can fill the screen, which leaves no backdrop to click.
      const spot = { x: 4, y: viewport.height - 4 };
      const covered = await dialog.evaluate((node, at) => { const box = node.getBoundingClientRect(); return at.x >= box.left && at.x <= box.right && at.y >= box.top && at.y <= box.bottom; }, spot);
      if (!covered) {
        await page.mouse.click(spot.x, spot.y);
        check(!(await dialog.evaluate(node => node.open)), 'a click on the backdrop left the palette open');
        if (phone) await trigger.click(); else await page.keyboard.press('Control+k');
        await dialog.locator('[role=option]').first().waitFor({ timeout: 5000 });
      }
      await page.keyboard.type('projects');
      await page.waitForTimeout(400);
      const first = (await dialog.locator('[role=option][aria-selected=true]').first().textContent()).trim();
      await Promise.all([page.waitForNavigation(), page.keyboard.press('Enter')]);
      check(!/Internal Error|not found/i.test(await page.locator('body').innerText()), 'palette opened an error page');
      return { rows: rows.total, groups: rows.groups, ran: first, opened: page.url().replace(BASE, '') };
    });

    await step(`${tag} project tabs share one row`, page, async () => {
      await open(`/board/${PROJECT}`);
      const tabs = await page.evaluate(() => {
        const list = document.querySelector('[data-slot=project-tabs]');
        const visible = [...list.children].filter(item => item.getClientRects().length);
        return {
          tops: [...new Set(visible.map(item => Math.round(item.getBoundingClientRect().top)))],
          heights: [...new Set(visible.map(item => Math.round(item.getBoundingClientRect().height)))],
          labels: visible.map(item => item.textContent.trim()),
          bare: visible.filter(item => !item.querySelector('i.fa, svg')).map(item => item.textContent.trim()),
          more: !document.querySelector('[data-slot=tabs-more]').hidden,
          hidden: [...list.children].filter(item => item.hidden && !item.matches('[data-slot=tabs-more]')).length,
        };
      });
      check(tabs.tops.length === 1, `tabs on ${tabs.tops.length} rows`);
      check(tabs.heights.length === 1, `tab heights differ: ${tabs.heights.join('/')}`);
      check(tabs.bare.length === 0, `tabs without an icon: ${tabs.bare.join(', ')}`);
      check(tabs.labels.slice(0, 3).join('|') === 'Overview|Board|List', `core tabs first: ${tabs.labels.slice(0, 3).join('|')}`);
      check(await sideways(page) <= 0, 'board page scrolls sideways');
      if (tabs.more) {
        await page.click('[data-slot=tabs-more] > button');
        const overflow = await page.locator('#harbor-tabs-more').evaluate(node =>
          node.matches(':popover-open') && node.querySelectorAll('a').length);
        check(overflow >= 1, 'More menu is empty');
        await shot(page, `${tag}-tabs-more`);
        await page.keyboard.press('Escape');
      }
      await shot(page, `${tag}-board`);
      return { tabs: tabs.labels, height: tabs.heights[0], more: tabs.more, moved: tabs.hidden };
    });

    await step(`${tag} dock actions open without an error`, page, async () => {
      await open('/dashboard');
      const selector = phone ? '#harbor-phone-quick a[data-dock-action]' : 'nav[data-slot=dock] a[data-dock-action]';
      const actions = await page.locator(selector).evaluateAll(nodes => nodes.map(node => ({
        id: node.dataset.dockAction, href: node.href, panel: node.dataset.panel || null,
      })));
      if (actions.length === 0) return 'no dock actions registered; skipped';
      const statuses = [];
      for (const action of actions) {
        for (const url of [action.href, action.panel].filter(Boolean)) {
          const response = await page.request.get(new URL(url, BASE).href);
          const body = await response.text();
          statuses.push(`${action.id} ${response.status()}`);
          check(response.status() === 200 && !/Internal Error|Controller not found/.test(body), `${action.id} → ${response.status()} ${url}`);
        }
      }
      if (DOCK && !phone) {
        const panel = page.locator('[data-slot=dock-panel]');
        // Harbor reopens the panel that was open before a reload; a click would close it.
        if (await panel.count() === 0) await page.click(`nav[data-slot=dock] a[data-dock-action="${DOCK}"]`);
        await panel.waitFor({ timeout: 5000 });
        await page.waitForTimeout(500);
        check(!/Internal Error|not found/i.test(await panel.innerText()), 'dock panel shows an error');
        await shot(page, `${tag}-dock-panel`);
      }
      return statuses.join(', ');
    });
  }

  record(`${device} console and page errors`, problems.length === 0, problems.length ? [...new Set(problems)] : 'none');
  await context.close();
}
await browser.close();

const failed = results.filter(result => !result.ok);
console.log(`\n${results.length - failed.length}/${results.length} passed; evidence in ${OUT}`);
process.exit(failed.length ? 1 : 0);
