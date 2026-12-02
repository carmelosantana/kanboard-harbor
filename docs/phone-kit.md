# Phone kit

Harbor loads the `phone` module through `ModuleLoader` on signed-in pages, sign-in and two-factor authentication. The module includes `Assets/css/kit-phone.css` for layout and safe areas, and `Assets/js/kit-phone.js` for the sheets, the board column switcher and subtask cell labels. It has no dependency on `nav`.

The phone layout applies at `@media (max-width: 640px)`. It covers the dashboard, board, task view, quick task creation, search, sign-in and two-factor authentication. Settings and admin content retains its desktop layout. The signed-in tab bar reserves space at the bottom of the page, including the bottom safe-area inset. Pwa manages the viewport meta tag.

The tabs are **Dashboard**, **Boards**, **Search**, **New**, **Quick** and **Me**. **Quick** appears between **New** and **Me** when the user has at least one permitted [dock action](dock.md) with `phone` enabled. Its sheet shows those actions in dock order. Panel actions open full-screen and link-only actions navigate to their routes.

## Add an app link

Register a no-argument listener for `harbor:phone:tabs` in your plugin's `initialize()`.

```php
$this->hook->on('harbor:phone:tabs', static fn (): array => [
    'id' => 'example-audit',
    'label' => t('Audit log'),
    'icon' => 'list',
    'url' => '?controller=AuditController&action=index&plugin=Example',
    'order' => 20,
]);
```

Return one entry, a list of entries, or `null` when there is nothing to add. Entries appear under **Me → Apps**, sorted by ascending `order`, then by `id`.

| Key | Validation |
| --- | --- |
| `id` | A unique string with 2–32 characters, starting with a lowercase ASCII letter and followed by lowercase ASCII letters, digits or hyphens. The core IDs `dashboard`, `boards`, `search`, `new` and `me` are reserved. The first valid entry for an ID wins. |
| `label` | A nonblank UTF-8 string with at most 64 characters and no Unicode characters in category Other (`\p{C}`). Harbor escapes the label when rendering it, so HTML displays as text. |
| `icon` | A Font Awesome icon suffix with 1–32 lowercase ASCII letters, digits or hyphens, such as `list` for `fa-list`. |
| `url` | A same-origin URL of at most 2,048 bytes. Use a query-relative URL starting with `?` or a root-relative path beginning with a single slash. Root-relative paths cannot start with slash followed by backslash or contain tabs, carriage returns or line feeds. Absolute and protocol-relative URLs and schemes such as `javascript:` are rejected. |
| `order` | An integer. |

Harbor logs a warning for malformed or duplicate entries and for listeners that throw. Other valid entries still render. Check access on the destination route.

Open approval and consent flows in the same window and include a return URL so the user can get back to the app. Use a link or redirect and avoid `window.open`.

## Theme colours

Read the active preset's background pair from PHP through `$container['harborTheme']->colors()` or from a Kanboard template through `$this->harbor->themeColors()` (`$this->helper->harbor->themeColors()` from a controller).

Both return an array with `light` and `dark` keys. Each value is a lowercase six-digit hex colour such as `#f9f7f5`. The built-in pairs are Newburgh (`#f9f7f5`, `#080f17`) and Shadcn (`#ffffff`, `#0a0a0a`) in light, dark order. A plugin preset supplies its own pair when both descriptor backgrounds are six-digit hex. Harbor uses the Newburgh pair when either background uses another format or the selected preset is unavailable.

## Markup

| `data-slot` | Contract |
| --- | --- |
| `tab-bar` | The bottom navigation landmark with `aria-label="Main"`. Its height uses `--tab-bar-h` and the bottom safe-area inset. |
| `tab` | A link or sheet button inside the bar. `data-tab` identifies the tab. The active tab has `aria-current="page"`. Sheet buttons identify their dialog with `aria-controls`. |
| `phone-sheet` | A dialog opened by the tab bar. `harbor-phone-me` holds the user menu (`data-part="menu"`) and optional Apps list (`data-part="apps"`). `harbor-phone-new` holds the project picker (`data-part="projects"`) under **New task in**. The **Quick** tab (`data-tab="quick"`) controls `harbor-phone-quick`, the **Quick actions** sheet. |
| `column-switcher` | The board control with `data-part="prev"` and `data-part="next"` buttons labelled **Previous column** and **Next column**, and `data-part="label"` and `data-part="count"` showing the current column and task count. |

See static examples in **Settings → Harbor → Style guide → Phone**.
