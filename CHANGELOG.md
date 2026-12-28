# Changelog

All notable changes to Harbor (formerly ShadcnTheme) are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## 2.11.1 — 2026-12-28

### Fixed

- The first page after automatic sign-in loads the shell, phone navigation and dock assets without a refresh.

## 2.11.0 — 2026-12-27

### Added

- Dash kit charts can hold a value until it changes (`shape: steps`), fit the axis to the values and say where it starts (`scale: fit`), and draw target lines (`lines`). Small lines take `shape` and `scale` too. Existing charts look the same.

## 2.10.0 — 2026-12-22

### Added

- Dash kit (`dash`): the look of Footfall's dashboard for any plugin. It has figures in a row, badges, shares, small lines and a trend chart with a comparison, numbered marks and hatched stretches. The chart is drawn on the server, always comes with its figures as a table, and shows a gap where nothing was measured. See `docs/dash-kit.md`.

## 2.9.0 — 2026-12-20

### Added

- `harbor:user-menu:rows`: a plugin can add a segmented row to the user menu, under Theme, Density and Single-key shortcuts. Veil uses it for its Privacy on/off row. `Plugin::USER_MENU_ROWS_HOOK` names the hook, so a plugin can check whether Harbor offers it.

## 2.8.2 — 2026-12-18

### Fixed

- On a phone, a settings record's actions sit under its details instead of squeezing them into a narrow column (AI Connector profiles showed "Anthropi / c").

## 2.8.1 — 2026-12-18

### Fixed

- An app without a URL no longer fails every page. Harbor logs it and leaves it out of the launcher. A fresh stack once returned 500 everywhere until php-fpm reloaded.

### Changed

- Raised the shell module's gzip budget from 5 KB to 6 KB. The 2.8.0 shell sat exactly at 5,000 bytes, leaving no room for fixes.

## 2.8.0 — 2026-12-11

### Added

- Added an app launcher to the header. It lists every user tool, then admin tools, with a filter and arrow-key navigation. Plugins register apps through the new `kit:apps` hook; plain links in the user menu and the dashboard sidebar move there automatically. See the [shell guide](docs/shell.md).
- Added `template:harbor:header:search` and `template:harbor:header:status` for a search field and one status item in the header.
- Project tabs keep Overview, Board and List first, sort plugin tools by name and move the ones that do not fit into a **More** menu.
- The admin settings sidebar groups pages under **Kanboard** and **Plugins**, sorts plugin pages by name and adds a filter field.
- Published `--dock-clearance` so a full-height screen can stop above the dock.

### Changed

- The user menu now holds the signed-in user, **My profile**, theme, density, single-key shortcuts, documentation and logout. Apps moved to the launcher.
- Replaced divider lines under the header, page titles, list rows and activity rows with spacing and a quiet hover surface. Table rows keep one hairline.
- Restyled the dock as a smaller pill with a tooltip that shows each action's key.
- Enter no longer sends a chat composer while its suggestion list is open.
- Harbor's own settings pages are listed as **Harbor · Appearance** and **Harbor · Style guide**.
- Buttons hover on the neutral surface instead of the preset's accent colour.
- A required field shows a small dot beside its label. Core's trailing asterisk, which wrapped under the input, is hidden.
- The header on a phone drops the page title and spreads its controls across the bar.
- The header's project switcher, search field and buttons share one 32px height and an 8px gap. The status item now follows the search field, next to the other icon buttons.
- Links that act as controls (anything in a `<nav>`, page-header actions and the active page-header tab, dropdown triggers, `a[data-slot]`, `role="button"` and `role="tab"`) no longer underline on hover; text links still do.
- Header icons share one colour; the plus and the bell were brighter than the rest.
- Launcher icons are 16px so they sit on whole pixels in Chrome and Firefox.
- Harbor's header surface applies to the app bar only, not to every `<header>` on the page.

### Fixed

- Dock actions registered with core's `[controller, action, [params]]` route shape opened "Controller not found".
- The first and last project tabs were shorter than the rest.
- The dock preview in the style guide showed no icons.
- Code blocks drew a box around every line.
- Phone tab bar labels broke mid-word on narrow screens.
- The loading skeleton flashed the preset's accent colour.
- Flash messages no longer cover the dock or the phone tab bar.
- Error alerts were hard to read in dark themes.
- Row headers in a table body drew the column-heading line.
- A button with the `hidden` attribute stayed visible.
- A clicked default button kept the preset's accent colour while focused.
- Opening the **+** menu in the header shrank its button and moved the controls beside it. Page-header menus had the same fault.
- The modal close button sat against the corner. It now has space around it and stays in view while a long modal scrolls.
- Icons in the header, launcher, menus, project tabs, dock and phone tab bar sat 1.5px left of centre.
- The project switcher reserved 320px in the header and left a gap beside it.
- `.kbx-modal` gives a surface to any single child, not only to `.kbx-modal__panel`.

## 2.7.0 — 2026-12-02

### Added

- Added a collapsible **Quick actions** dock on desktop. Plugins can register actions through the `dock` slot on the `kit:actions` hook.
- Dock actions can open floating panels on desktop and full-screen panels on phones.
- Added a **Quick** tab to the phone tab bar for eligible dock actions.
- Added a per-user switch under **Theme → Keyboard → Single-key shortcuts** for global single-key shortcuts, including dock shortcuts.

## 2.6.0 — 2026-12-01

### Added

- Added **Inbox** to the dashboard sidebar and **Me → Apps** on phones. It shows activity from the signed-in user's active projects, with project filters, paging and an event reader that work without JavaScript.
- Extended the panes kit with server-rendered links and reader content, a shared pager, phone back links and a full-page shell slot.
- Added copyable stacked mail, Retro and chat templates to **Settings → Harbor → Style guide → Pane layouts** and documented the panes kit.
- Added project and user pages to the settings kit guide, including `data-scope` and the radio row.

### Fixed

- Kept the settings save bar above the phone tab bar.
- Project view tabs scroll horizontally on phones instead of overflowing the page.
- Settings selects with long options no longer widen the page on phones.

## 2.5.0 — 2026-12-01

### Added

- Added phone layouts for the dashboard, board, task view, quick task creation, search, sign-in and two-factor authentication at 640 px and below. Boards show one column at a time with a switcher for the column name and task count.
- Added a safe-area-aware bottom tab bar with Dashboard, Boards, Search, New and Me. New opens quick task creation in the current or last-used project when permitted, with a project picker as a fallback. Plugins can add links to Me → Apps through `harbor:phone:tabs`.
- Added the `harborTheme` service and `harbor` template helper for reading the active preset's light and dark background colours in lowercase hex.
- Documented the phone kit and added static examples to the style guide.

## 2.4.1 — 2026-11-30

- A stored secret's entry collapses only after `kit-settings.js` binds the settings page (`data-bound`), so without JavaScript a stored key can still be replaced.
- A code block in a settings intro scrolls inside the intro instead of widening the page on phones.

## 2.4.0 — 2026-11-30

### Added

- Added `--chart-6`, `--chart-7` and `--chart-8` to the light and dark palettes for both presets. The style guide previews all eight chart series colours.

## 2.3.0 — 2026-11-29

### Added

- Added the admin settings kit: a settings surface with split and indexed layouts, setting rows and sections, field width tokens, settings controls and lists, a sticky save bar with validation, a secret field that never echoes the stored value, and a test action for connection checks. The style guide documents the settings markup contract.
- Added indexed settings navigation for multi-page settings.
- **Settings → Harbor → Appearance** uses the settings kit layout.

### Fixed

- Test actions are guarded while the form has unsaved changes, and discarding changes restores the stored secret placeholder.

## 2.2.0 — 2026-11-28

### Added

- Added the `panes` module and `paneShell()` helper for source, list and reader views with resizable panes, keyboard navigation, responsive layouts and per-user, per-view preferences. The style guide shows mail and chat examples.
- Added a native range slider to kit core with a visible value and optional tick marks.
- Added the `harbor:presets` hook so plugins can provide presets with light and dark first-paint backgrounds and a stylesheet.
- Added **Settings → Harbor → Appearance** so administrators can choose the site-wide preset.

## 2.1.0 — not released separately; shipped in 2.2.0

### Added

- Added the `media` module: grid, strip, card, hero and pager styles over a documented `data-slot` contract. Requesting `media` also loads `float`, and the style guide's **Media** section shows the contract.

### Fixed

- A `data-slot` element with the `hidden` attribute now stays hidden. Slot styles such as the callout's `display: grid` had overridden it, so a hidden callout showed as an empty box.
- Headings inside a stage or hero are now light in the light theme. The stage's dark tokens remap `--color-primary`, which core uses for `h1`–`h3`, so titles no longer render dark on the dark stage.

## [2.0.0] - 2026-11-25

### Added

- Newburgh and Shadcn presets in light and dark, with the theme applied before first paint. The theme toggle saves to Kanboard's user preference.
- A floating sign-in card and a six-box two-factor code entry with a single-field fallback.
- A shared UI kit and style guide covering form controls, tabs, popups, feedback, toolbars, avatars, copy buttons, keyboard hints, actions, and the shortcut sheet.
- Route-scoped kit modules for the floating board, activity, floating surfaces, chat, charts, operations, and navigation.
- A per-user **Comfortable** or **Compact** density choice in the Theme menu, applied from the first paint.

### Changed

- Harbor succeeds ShadcnTheme. Use ModMenu's **Migrate** action to switch and carry over the theme preference.
- The layout and user menu work with other plugins' template wrappers, including Steward 1.2.0 or later. Harbor restyles the header and project navigation over Kanboard's markup.
- The subtask menu sets an explicit status and offers Undo. The action registry checks permissions again on execution.

### Fixed

- A throwing `kit:actions` listener is isolated so forms, menus, the shortcut sheet, and action execution can still use the other listeners.
- The live log viewer shows **Disconnected** when the stream can no longer reconnect.

## [2.0.0-beta.2] - 2026-11-25

### Added

- Route-scoped surface assets through the `kit:modules` hook and examples in the Harbor style guide.
- Floating board columns and cards on Kanboard’s board, activity rows and heatmaps, floating stages and chat.
- Stat tiles, sparklines, line charts with accessible tables, and capacity usage bars.
- Status badges, audit tables, job step lists, service tiles, SSE logs, approval countdowns, and typed confirmation.
- Breadcrumbs, a date-range picker, deferred skeletons, avatars with presence, copy buttons, and keyboard shortcuts.

### Changed

- Restyled Kanboard’s header and project navigation over core markup.
- Chain the Harbor layout and user-menu extensions with other plugins’ template wrappers.
- Let Escape dismiss tooltips and use shared state colours and token fallbacks across the kit.

## [2.0.0-beta.1] - 2026-11-24

### Changed
- Harbor succeeds ShadcnTheme 1.x with a new name, namespace, and theme route (`harbor/theme/:mode`, POST).
- Needs Steward 1.2.0 or later when Steward is installed; older Steward replaces Harbor's layout.
- The theme toggle now saves the preference in Kanboard's core `theme` column.
- Harbor migrates `shadcn_theme_mode` once per user when the core theme is `light`.
  A user who chose core `light` and had ShadcnTheme set to `dark` moves to `dark`.
  The legacy `system` setting becomes `auto`.
- On upgrades with a saved `shadcn_` configuration option or any user's legacy
  theme metadata, accounts without a legacy theme preference and still on core
  `light` move to `dark` to keep ShadcnTheme's default. Existing core `dark` and
  `auto` preferences are preserved, and fresh installs retain the core theme.
- CSS previously injected by JavaScript now lives in `kit.css`.

## [1.2.0] - 2026-11-20

### Changed

- **Logo and favicon moved to Steward; your files stay put — use Steward's Import.**
  The site logo, favicon and name now come from the
  [Steward](https://github.com/carmelosantana/kanboard-steward) plugin, which ShadcnTheme
  recommends (1.0.0 or later). Uploads made with ShadcnTheme 1.1 are left where they are
  (`shadcn_logo_path` / `shadcn_favicon_path` and `data/files/shadcn-theme/`), so Steward's
  Import can bring them over. Until you run it (Settings → Steward branding), your old logo
  and favicon are not shown.
- **Login card** — shows Steward's logo, or its site name, above the form; without Steward
  it shows the product name.

### Removed

- The **Settings → Theme** upload page, its routes and the public logo/favicon endpoint.
- The favicon link in the page head and the header logo override — Steward is the only
  source of both.

## [1.1.0] - 2026-11-17

### Changed

- **One size for every form control** — inputs, selects, date/time fields,
  textareas' padding, buttons, the filter bar, the header project switcher,
  select2 pickers and the view tabs now all share a single `--control-height`
  token (shadcn `h-9`, 36px) with the same padding, `rounded-md` corners, 1px
  `--input` border, faint `shadow-xs` and a `--ring` focus halo. Previously
  heights ranged from 24px to 35px depending on the page.
- **Theme files are colors only** — sizing, spacing and shape live once in
  `shadcn-core.css`; `shadcn-light.css` / `shadcn-dark.css` carry tokens.
- **Board looks the same in both themes** — borderless columns with a quiet
  uppercase label, neutral cards with the task color as a 3px left rail and a
  faint tint (light mode used to fall back to Kanboard's yellow cards), tags and
  categories as outline badges with a colored dot.
- **shadcn controls** — chevron selects, custom checkbox/radio (all pages, not
  just login), outline/primary/destructive button variants, TabsList-style view
  switcher, rounded sidebar rows without dividers.
- **Type** — Geist / Inter are used when installed, falling back to the system UI
  face.
- **Neutral-zinc repaint** — the palette moves from warm-slate/violet to the
  authentic shadcn/ui "neutral" look: a pure neutral-zinc, near-monochrome
  palette with a **near-white primary** (near-black in light mode). Color is now
  reserved for destructive actions and semantic status (success/warning/info).
  Applied exhaustively across every screen in both light and dark, CSS-first,
  keeping Kanboard's top-nav layout.
- **Links decoupled from primary** — since primary is no longer a hue, links now
  render as `--foreground` with an underline on hover/focus only (no permanent
  underline on task-title links).
- **Radius** bumped to `0.625rem` to match shadcn's neutral tokens.
- **Core CSS reorganized** into four labelled layers (tokens → base → components
  → Kanboard overrides) for a navigable audit.
- **Status-dot badges** — new `.kbx-badge--dot` plus `--success`/`--warning`/
  `--neutral` variants driven by tokens.
- **Login checkbox** now uses a mask-image check so the glyph stays visible under
  the near-white/near-black primary in both themes.
- **Leaner JS** — removed the Material-style button ripple and the scroll-in
  `animate-in` animation (neither is shadcn); kept modal backdrop/Escape close,
  dropdown/tooltip fade-in, and form/table helpers.

### Fixed

- Task-color tints mixed in OKLCH drifted toward brown/pink against the neutral
  card; they now mix in sRGB.
- The project header (gear, tabs, filter) is a flex row, so taller tabs no
  longer push the board sideways.
- Dark mode task-summary labels rendered near-black (`--color-dark`).
- **Version drift** — `plugin.json` (1.0.4) and `Plugin.php` (1.0.2) had diverged;
  both are now aligned to 1.1.0, guarded by a new `PluginTest` assertion.

## [1.0.4] - 2026-07-05

### Fixed

- **Header project selector double box, take 2** — the previous fix tied on CSS
  specificity (0,1,0) with Kanboard's native `.select-dropdown-input-container`
  rule (which sets a `--muted` background and its own border), so it lost
  depending on stylesheet load order — leaving the mismatched fill and stacked
  borders. The override is now scoped under `header` (0,1,1) to win reliably, and
  the container is a flex row so the trigger reads as a single clean input.
- **Distracting lighter background on board & calendar hover** — the generic
  `table tr:hover td` row-highlight applied to *every* table, including the board
  (`#board`) and the FullCalendar grid (`.fc`), washing the whole swimlane/week
  row in a muted tint on hover. Those surfaces are now excluded; hover feedback on
  cards remains the lift (shadow + translate).

## [1.0.3] - 2026-07-05

### Fixed

- **Double border on header project selector** — the broad `input[type="text"]`
  rule added a border to the inner `input.select-dropdown-input`, while
  Kanboard's native CSS already borders the `.select-dropdown-input-container`
  wrapper, producing a double box. The inner input is now reset to `border: none`
  with no focus box-shadow.

## [1.0.2] - 2026-07-03

### Fixed

- **No flash of unstyled (white) content between page navigations** — the theme
  class was only applied by `theme-switcher.js` at the end of `<body>`, so every
  full-page navigation painted the default white page before flipping to dark.
  The no-FOUC logic now lives in an external, **blocking** `<script>` in `<head>`
  (`Assets/js/theme-preload.js`; Kanboard's CSP blocks inline scripts and
  `asset->js()` adds `defer`), which stamps the theme class on `<html>` before the
  first paint. A base rule paints the dark surface for `html.theme-dark`. Verified
  the first `requestAnimationFrame` already reports the dark background.
- **Text inputs now line up with selects** — inputs rendered ~42px (content-box +
  `display:flex`) while selects were ~32px, so the two controls were visibly
  misaligned (e.g. Email settings). Inputs are now `box-sizing: border-box` with
  no flex, matching selects at 32px.

### Changed

- **List bullets removed from `.listing` containers** — Kanboard's `.listing`
  `<ul>` rows are data rows, not prose, so the default disc bullets (which render
  outside the content in the left margin) are gone. Markdown prose keeps its
  bullets.

## [1.0.1] - 2026-07-03

### Fixed

- **Theme-toggle / "System" icon now appears in the user dropdown** — the icon was
  driven by an inline `<script>` in `header/theme_toggle.php`, which Kanboard's
  `default-src 'self'` CSP blocks, so no icon ever activated. Activation moved to the
  external, CSP-safe `theme-switcher.js`; the system icon is the default so an icon
  always paints. Removed a duplicate dropdown entry the switcher was injecting.
- **Theme toggle is now clickable** — Kanboard clones the dropdown `<ul>` when it
  opens, so the visible copy carried no click listener (direct binding was dead on
  the clone). Switched to a document-level delegated handler that catches clicks on
  any copy. The toggle label also keeps its "Theme:" prefix so it reads as a theme
  control, not a "System" nav link, and its icon is aligned (fa-fw width) with the
  sibling dropdown items.
- **`saveThemeToServer` no longer throws** — it called `.then()` on
  `KB.http.postJson()`, which returns a request object (`.success()/.error()`), not a
  Promise; every theme toggle raised an uncaught "then is not a function". Now uses
  the correct request API inside a try/catch.
- **Backdrop click dismisses read-only modals** — the theme's modal handler hid the
  modal box on backdrop click but never removed the overlay (it re-clicked an overlay
  that has no core listener, since Kanboard opens medium/large/small modals with
  `overlayClickDestroy=false`), leaving a stuck dimmed screen (e.g. "My activity
  stream"). It now closes the modal properly — but never a modal containing a
  `<form>`, matching Kanboard's data-loss guard.

### Changed (design pass round 2)

- **Board columns are borderless** — removed the boxed outline around each column
  (and the global table hairlines on the board) for a cleaner surface.
- **Task cards stand out more** — colour tint raised (20% → 28%), a soft elevation
  shadow added, and task titles are brighter + semibold for readability.

### Changed

- **Minimalist ("Apple-like") pass across the dark theme:**
  - **Forms** — unified all field/fieldset borders to the single subtle `--border`
    hairline (`--input` lowered to match); focus is now one soft ring instead of a
    hard outline + heavy box-shadow.
  - **Tables** — removed the rounded, muted-filled header "pill" and table
    shadow/overflow; headers are now flat with hairline row dividers.
  - **Fieldsets** — flattened: no boxed border with a legend perched on it; the
    legend renders as a plain section label separated by whitespace.
  - **Projects list** — flat, transparent list header with hairline dividers
    (fewer borders).
  - **Typography** — condensed heading scale so more content fits on screen.
  - **Comments** — rounded, padded card backgrounds.
  - **Dropdown links** — neutral white text; the violet accent is reserved for the
    hover background.
  - **Colored task cards** — stronger colour tint (12% → 20%) and a 4px left rail so
    they stand out; card titles/links forced to legible light foreground.

## [1.0.0] - 2026-07-02

### Added

- **Dark-first theme with no FOUC** — a synchronous inline script injected in `<head>`
  reads `localStorage` and applies the `data-theme` attribute before first paint,
  eliminating the flash-of-unstyled-content on dark mode.
- **Light / dark / system theme toggle** — per-user preference is stored in
  `user_metadata` (`shadcn_theme_mode`) and exposed through a dropdown entry in the
  page header.  Guest users fall back to the `$_SESSION` value.
- **shadcn/ui-inspired design tokens** — CSS custom properties for color, radius,
  shadow, and typography in both `shadcn-light.css` and `shadcn-dark.css`.
  Accent and contrast tokens (`--accent`, `--accent-foreground`, `--destructive`, etc.)
  plus `kbx-` primitive variables provide a consistent palette across light and dark
  variants.
- **Dark-mode task colors (B1/B3 fix)** — all Kanboard task card color classes
  (`.color-yellow`, `.color-blue`, etc.) are overridden in dark mode with accessible,
  perceptually appropriate shades so colored tasks remain readable on dark backgrounds.
- **Header / navigation fix (B2)** — the top-bar and sidebar navigation are correctly
  styled in both themes; text and icon contrast meet WCAG AA on dark backgrounds.
- **Login card** — the login page receives a centered card layout with the uploaded
  logo (or product name) above the form fields and cohesive branding styles
  (`shadcn-login.css`, `auth/login_header` template hook).
- **Favicon / logo upload settings page** — an admin-only settings page
  (`/shadcn-theme/settings`) allows uploading a custom favicon (`.ico`, `.png`, `.svg`)
  and logo (`.png`, `.jpg`, `.gif`, `.svg`, `.webp`).  Files are stored via Kanboard's
  ObjectStorage and paths are persisted in `configModel`.  A `serveAsset` endpoint
  delivers files to unauthenticated users so the favicon and logo appear on the login
  page.
- **Header logo override** — when a logo is configured the top-bar brand fragment is
  replaced via `template:layout:head` and a `setTemplateOverride` so the custom image
  appears instead of the Kanboard wordmark.
- **Admin sidebar link** — a "Theme" entry is added to the Settings sidebar for quick
  navigation to the plugin's settings page.
- **PHPUnit test suite** — `PluginTest`, `SettingsControllerTest`, and
  `ThemeControllerTest` covering plugin metadata, access control (admin gate, CSRF),
  configModel persistence, and userMetadata theme-mode round-trips.

[1.1.0]: https://github.com/carmelosantana/kanboard-shadcn-theme/releases/tag/v1.1.0
[1.0.0]: https://github.com/carmelosantana/kanboard-shadcn-theme/releases/tag/v1.0.0
