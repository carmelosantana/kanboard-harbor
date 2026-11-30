# Harbor — Kanboard theme and UI kit

Harbor is the flagship theme for Carmelo's Kanboard plugin suite and the UI kit the suite's plugins build on. It
succeeds **ShadcnTheme**, which it replaces (`"replaces": ["ShadcnTheme"]`).

## Features

| Feature | Detail |
|---|---|
| **No flash on load** | The server writes the theme class, `color-scheme`, the background and a small critical style into the page before any stylesheet loads. Only the "auto" theme runs a tiny blocking script. |
| **Presets** | **Newburgh** (default, dark-first, from the madeinnewburgh.com palette) and **Shadcn** (neutral). Each has a light and a dark mode, and both pass WCAG AA for text. Administrators can choose a built-in or plugin-provided preset in **Settings → Harbor → Appearance**. |
| **Theme toggle** | Saved as Kanboard's own user theme preference (light, dark or automatic). It works without JavaScript. |
| **Density toggle** | Open **Theme** in the user menu and choose **Comfortable** (default) or **Compact** under **Density**. Harbor saves the choice per user and applies it before first paint. |
| **Login** | A floating sign-in card, plus a six-box two-factor step (one field without JavaScript). Core field names, CSRF and hooks are unchanged. |
| **Kit** | Global tokens, feedback, toolbars, popups, avatars with presence, copy buttons, and keyboard hints with a shortcut sheet. Explore the kit in **Settings → Harbor → Style guide**. |
| **Board** (`board`) | Floating task cards, sticky column headers, and WIP limit cues on the core board. |
| **Activity** (`activity`) | Timestamped activity rows, deep-link highlighting, and a daily activity heatmap. |
| **Floating surfaces** (`float`) | Dark stages, floating cards and controls, and typed-confirm dialogs. |
| **Chat** (`chat`) | Chat threads, message bubbles, tool chips, and a composer. |
| **Charts** (`charts`) | Stat tiles, sparklines, line charts with a shared scale and a readable table, and capacity usage bars. |
| **Operations** (`ops`) | Status badges with icons and words, data tables, job step lists, service tiles, SSE log viewers, and approval countdowns. |
| **Navigation** (`nav`) | Collapsible breadcrumbs and a date-range picker with relative presets and a custom calendar. The app shell and deferred skeletons are in kit core. |
| **Media** (`media`) | Poster and album grids, scrolling strips, media cards, a dark hero, and a pager, styled over a frozen `data-slot` markup contract. Player video and audio fill the stage. |
| **Actions** | Plugins register actions through the `kit:actions` hook, and Harbor's own routes re-check permission through the registry on every run. Harbor renders its subtask actions as a menu. General plugin action menus and the `/` palette come in a later phase (spec D11). |
| **Subtask status** | Clicking a subtask's checkbox opens a menu: Mark done, Start working, Back to todo. Each choice sets one status, with no cycling. Timers start and stop as in core. The row locks while the request is in flight, and an Undo toast follows. |

## Requirements

- **Kanboard** >= 1.2.47
- **PHP** >= 8.4
- **Steward** >= 1.2.0 when Steward is installed (optional). Older Steward replaces Harbor's page layout.
- Not together with **BattleLobby** (`"conflicts"`).

## Installation

For a fresh install, use ModMenu or unzip a release into `plugins/Harbor`. To switch from ShadcnTheme, open
its entry in ModMenu and choose **Migrate**. ModMenu installs Harbor, runs its import, and disables ShadcnTheme.
Harbor carries over each user's legacy theme preference once and preserves the dark default for users who left
the legacy setting unchanged.

## For plugin authors

- Use core markup plus the kit's `data-slot` components, and write colours as `var(--token, <fallback>)` so a
  plugin still looks right without Harbor. Declare Harbor under `recommends` for optional styling.
- Register CSS and JS only on your own routes, and inject no styles at runtime.
- Register actions with `$this->hook->on('kit:actions', fn () => [...])`. Every action's route must go through
  `harborActionRegistry->execute()` or call the same `can` check itself.

Action descriptors have `id` (namespaced, such as `example.open`), `label`, `slot`, `key` (a shortcut or `null`),
`when` (a state guard), `route`, `risk` (`read`, `reversible`, or `consequential`), `stepUp`, and `can` (the permission callback).
The optional `states_from` map supplies the state names Harbor evaluates against `when` for menu enablement.

| Kit | Components |
| --- | --- |
| Kit core | Design tokens, form controls (including a native range slider with a visible value and optional ticks), tabs, popups (menus, tooltips, and popovers), pills, callouts, toasts with Undo, progress, empty states, toolbars, the app shell, deferred skeletons, avatars with presence, copy buttons, visually hidden text, keyboard hints, the shortcut sheet, and the subtask action menu. |
| `board` | Floating task cards, sticky column headers, and WIP limit cues. |
| `activity` | Activity rows and heatmaps. |
| `float` | Floating stages and controls, and typed confirmation. |
| `chat` | Chat threads, message bubbles, tool chips, and the composer. |
| `charts` | Stat tiles, sparklines, line charts with a readable table, and capacity usage bars. |
| `ops` | Status badges, data tables, step lists, service tiles, SSE log viewers, and approval countdowns. |
| `nav` | Collapsible breadcrumbs and date-range pickers. |
| `media` | Media grids and strips, media cards, the hero, and the pager (CSS only; write the contract markup yourself). |
| `panes` | Resizable source, list and reader panes with keyboard navigation, responsive layouts, and view preferences. |
| `settings` | Split and indexed admin settings layouts, field widths, validation, and a shared save bar. |
| `phone` | Phone layouts for core pages, bottom navigation, a board column switcher, and a plugin hook for the Me sheet. See the [phone kit guide](docs/phone-kit.md). |

Request surface assets from `initialize()` with a `kit:modules` listener. Return module names for
the routes that render those components and an empty array elsewhere. Core controllers have a
`null` plugin name.

```php
$this->hook->on('kit:modules', static fn (string $controller, ?string $plugin): array =>
    $controller === 'AuditController' && $plugin === 'Example' ? ['ops', 'nav'] : []
);
```

Harbor registers each requested asset once per page. The `chat` and `media` modules also load `float`.
Tokens and kit core are available on every page with Harbor enabled.

The `media` module has no PHP helpers. Write its markup in your own templates, following the frozen
`data-slot` contract shown, with live examples, in **Settings → Harbor → Style guide → Media**: `media-grid`
(`data-layout` `grid` or `strip`), `media-card` (`data-ratio` `square` or `poster`) with `media-card-link`,
`media-card-art` (empty for a placeholder), `media-card-title`, `media-card-meta` and `media-card-action`, a
`stage` with `data-kind="hero"` holding `media-hero-art` and `media-hero-body`, and a `pager`.

Design spec: `docs/specs/2026-11-23-harbor-design-system-design.md` in the suite repository.

### Admin settings

Request `settings` for your settings controller through `kit:modules`. The contract uses Kanboard form
markup and works with Harbor as an optional dependency. See the [settings markup contract](docs/settings-kit.md)
and the examples in **Settings → Harbor → Style guide → Settings**.

### Panes

Request `panes` from your `kit:modules` listener on routes that render the shell. With Harbor enabled, call
`paneShell()` in your template with a stable, plugin-specific view key.
When the shell sits inside a narrower box than the page, wrap it in `<div data-slot="pane-host">`: the shell then switches to the icon rail and one-pane layout at its own width (900 px, 640 px) instead of the viewport's.

```php
<?= $this->kit->paneShell('example.inbox', [
    'sources' => [
        ['group' => 'Mail', 'items' => [
            ['id' => 'inbox', 'label' => 'Inbox', 'count' => 1, 'current' => true],
        ]],
    ],
    'items' => [
        ['id' => 42, 'title' => 'Project update', 'meta' => 'Alex', 'unread' => true],
    ],
    'read' => $this->url->to('InboxController', 'read', ['plugin' => 'Example']),
]) ?>
```

| Data key | Contract |
| --- | --- |
| `sources` | A list of groups, each with `items` and an optional `group` heading (`label` also works). Each source has an `id` (integer or non-empty string) and a string `label`. Optional fields are `icon` (text), `count` (integer), `current` and `unread` (booleans). |
| `items` | A list of rows, including chat messages mapped to this shape. Each row has an `id` (integer or non-empty string). Optional fields are `title`, `meta`, `snippet` and `date` (strings), `unread` (boolean) and `tags` (list of strings). |
| `read` | A same-origin plugin route URL. Harbor adds the selected item's `id` as a query parameter. The route returns an HTML reader fragment for that item. Check access in the route and escape any user content in the fragment. |

The helper escapes strings from the arrays, and Harbor inserts the reader route's response as HTML. The shell
saves layout and sizes per user under `harbor_panes.<view>`. The View menu can reset them. The optional third
argument accepts `defaults` and a `locks` list of preference keys that should keep their default values.
Mail uses a stacked layout. Pass
`['defaults' => \Kanboard\Plugin\Harbor\Panes\Preferences::CHAT]` for columns with the list as the flex pane
and the reader closed. Both layouts are shown in **Settings → Harbor → Style guide → Panes**.

### Preset providers

Register a `harbor:presets` listener in your plugin's `initialize()`. The listener may return one descriptor
or a list of descriptors. For a plugin that only provides presets, declare Harbor under `requires` with
`min_version` set to `2.2.0`.

```php
$this->hook->on('harbor:presets', static fn (): array => [
    'id' => 'example',
    'label' => 'Example',
    'background' => ['light' => '#f5f5f5', 'dark' => '#171717'],
    'stylesheet' => 'plugins/Example/Assets/css/preset.css',
]);
```

Use a unique lowercase ID of 2–32 characters starting with a letter, followed by lowercase letters, digits
or hyphens. The label appears in **Appearance**. Provide a CSS background color for each color mode and a
local `.css` path under `plugins/`. Harbor links the selected stylesheet after `tokens.css` and adds
`preset-<id>` to the root element so you can scope your styles. Administrators select the site-wide preset
in **Settings → Harbor → Appearance**. Harbor falls back to Newburgh when the saved ID is unavailable.

## Development

From the suite repository root:

```
./testing/run-plugin-tests.sh Harbor
node --test 'Harbor/Test/js/*.test.mjs'
```

## License

MIT
