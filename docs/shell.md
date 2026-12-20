# App shell

Harbor's shell gives every signed-in page the same four entry points: a search field that opens the command
palette, an app launcher, the user menu, and one row of project tabs. A plugin adds an app once and it shows up
in the launcher and in the palette.

| Entry point | Holds | A plugin adds to it with |
| --- | --- | --- |
| Launcher (grid button in the header) | Every user tool, then admin tools | the `kit:apps` hook |
| Command palette (Ctrl/⌘ K) | Launcher apps, dock actions, commands, search | `kit:apps`, `kit:actions`, Switchboard's hooks |
| User menu (avatar) | Identity, **My profile**, appearance, documentation, logout | nothing; settings live under **My profile** |
| Project tabs | Overview, Board, List, then project tools A to Z | `template:project-header:view-switcher` |
| Quick actions dock | Small tools that open in a panel | `kit:actions` with slot `dock`; see the [dock guide](dock.md) |

## Register an app

Add a no-argument listener in your plugin's `initialize()` and return a list of descriptors.

```php
$this->hook->on('kit:apps', fn (): array => [[
    'id' => 'matinee.browse',
    'label' => t('Matinee'),
    'icon' => 'film',
    'route' => ['BrowseController', 'index', 'plugin' => 'Matinee'],
    'keywords' => ['movies', 'plex'],
    'can' => fn (array $user): bool => $this->helper->user->hasAccess('BrowseController', 'index'),
]]);
```

| Field | Contract |
| --- | --- |
| `id` | Required. Lowercase, namespaced with a dot, dash or underscore: `matinee.browse`. The first descriptor with an id wins. |
| `label` | Required nonblank string. Shown under the tile and as the palette row. |
| `icon` | Font Awesome 4 name such as `film` for `fa-film`. Defaults to `cube`. |
| `route` | Required. A Kanboard route array (`[controller, action, 'plugin' => …, …params]`; core's `[controller, action, [params]]` shape also works), an origin-relative path beginning with one slash, a `?query` string, or an `http(s)://` URL. |
| `scope` | `user` (default) for the **Apps** section, `admin` for **Admin**. Scope only sorts; `can` decides access. |
| `order` | Integer, default `100`. Lower comes first, ties sort by label. Core pages use 10 to 40. |
| `keywords` | List of strings matched by the launcher filter and the palette. |
| `can` | Optional `fn (array $user): bool`. The app is hidden unless it returns exactly `true`; a throw hides it and is logged. |

Harbor rejects a malformed descriptor and logs `Harbor rejected a kit:apps descriptor.` with its id.

Without Harbor the hook has no listener, so keep the plain link your plugin renders into
`template:header:dropdown` for stock Kanboard. Harbor drops that link from the user menu when it points at the
same page as your app.

## Links plugins already render

Plugins that have no `kit:apps` descriptor still land in the launcher. Harbor reads the two legacy hooks and
moves every plain link into **Apps**:

| Hook | Plain `<li><a href>` links | Everything else |
| --- | --- | --- |
| `template:header:dropdown` | Launcher, with the link's icon or `cube` | Stays in the user menu |
| `template:dashboard:sidebar` | Launcher; removed from the sidebar when it is an app | Stays in the sidebar |

A link stays where it was when it is a form, carries a CSRF token, opens a modal (`js-modal-*`), has `data-*`
or `aria-haspopup` behaviour, or points at `#`. Two entries with the same destination collapse into one, and a
registered descriptor beats an adopted link. Give an adopted link an icon with `$this->url->icon()`.

## Header hooks

| Hook | Use it for |
| --- | --- |
| `template:harbor:header:search` | The search field. Switchboard renders its trigger here. |
| `template:harbor:header:status` | One compact status item after the search field, such as a work-in-progress badge. |

Both render inside `.menus-container`. Keep a status item to one 32 px icon button; show a count as a corner pill
and put the words in `aria-label` and `title`.

## User menu rows

A plugin can add a segmented row to the user menu, under Theme, Density and Single-key shortcuts. Register a
no-argument listener for `harbor:user-menu:rows` (`Plugin::USER_MENU_ROWS_HOOK`) that returns one row, a list
of rows or `null`:

```php
$this->hook->on('harbor:user-menu:rows', fn (): array => [
    'label' => t('Privacy'),
    'plugin' => 'Veil',
    'controller' => 'VeilController',
    'action' => 'toggle',
    'current' => $on ? 'on' : 'off',
    'options' => ['on' => t('On'), 'off' => t('Off')],
]);
```

Each option is a submit button in the menu's form. It posts `csrf_token` and `return_to` (the current page) to
`controller`/`action` with `plugin` and `mode` in the URL, so the action calls `checkCSRFForm()`, saves the
mode for the session user and redirects to an origin-relative `return_to`. The option whose key equals
`current` is pressed. Harbor skips, and logs, a row whose names are not plain identifiers, whose modes are not
lowercase slugs, or that has no options or more than four. To fall back on an older Harbor, check
`defined('Kanboard\Plugin\Harbor\Plugin::USER_MENU_ROWS_HOOK')`.

## Project tabs

Harbor renders `template:project-header:view-switcher` itself. Overview, Board and List come first; every other
tab follows in label order with a `data-tab-tool` attribute. Tabs that do not fit move into a **More** menu.
A tab is dropped when its link does not mention the project and the same page is already a launcher app, so a
global tool is reached from one place.

Each tab is an `<li>` holding one link with an icon and a label. A tab without an icon gets `cube`.

## Settings sidebar

Harbor renders the admin settings sidebar in two groups. **Kanboard** keeps core's pages in core's order.
**Plugins** lists what plugins add through `template:config:sidebar`, A to Z by the first word of the label, so
name your entries after your plugin: `Gumshoe · Sources`, `Gumshoe · Run log`. Pages with the same first word
keep the order you rendered them in. A filter field above the list narrows both groups; Enter opens the first
match.

`harborShell->settings()` returns every page as `['label' => …, 'url' => …]` for administrators and an empty
list for everyone else. Switchboard uses it to offer each page as a **Settings** command.

## Menus and keyboard

The launcher, the user menu and **More** are native `popover` elements placed by `kit-shell.js`; they open
without it. In the launcher, typing filters, the arrow keys move between tiles and Enter opens the first
match. The `shell` module loads for signed-in users and is limited to 6 KB gzipped.
