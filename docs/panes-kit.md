# Panes kit

Request `panes` from your `kit:modules` listener on controllers that render the shell. In a
template, call `$this->kit->paneShell($view, $data, $options)`. Use a stable, plugin-specific view key
such as `example.inbox`. Harbor stores each user's layout and pane sizes under
`harbor_panes.<view>`. The View menu can reset those preferences.

## Shell contract

IDs are integers or non-empty strings. Pass local URLs starting with `/` (a single slash) or `?`.
The helper validates links and escapes text and URL attributes. Escape user content in both
the server-rendered reader and the reader endpoint, since Harbor inserts their output as HTML.

| Data key | Value |
| --- | --- |
| `sources` | Groups with an `items` list and an optional string heading `group` (alias `label`). Each source has an `id` and string `label`. Optional fields are `icon` (string), `count` (integer), `current` and `unread` (booleans), and `url` (local page URL). |
| `items` | Rows with an `id`. Optional fields are `title`, `meta`, `snippet`, and `date` (strings), `unread` (boolean), `tags` (list of strings), and `url` (local page URL). Map chat messages to the same row shape. |
| `read` | Local endpoint that returns an HTML reader fragment for the selected row. Harbor sends the row ID as the `id` query parameter. Check access before rendering. |
| `selected` | ID of the selected item. The helper highlights the first row if the ID is omitted or has no matching row. |
| `readHtml` | Trusted, rendered HTML for `selected`. A selected ID is required when supplying this HTML. |
| `pager` | Array with a string `range` and optional local `prev` and `next` URLs. Omit a URL or pass `null` to hide that link. The list uses the shared `pager` slot. |

| Option | Value |
| --- | --- |
| `defaults` | Initial preferences, such as `Preferences::MAIL` or `Preferences::CHAT`. The shell starts with the mail defaults. |
| `locks` | List of preference keys that keep their default values, such as `['rows']`. |
| `flex` | Sets the default flex pane to `list` or `reader`. |
| `readUrl` | Local reader endpoint that takes precedence over the `read` data key. |
| `saveUrl` | Local endpoint that overrides the Harbor preference save route. |
| `appBar` | Optional title and list of actions with string `label` and local `url`. |
| `backUrl` | Local URL for the reader's back link, usually the current list page. |
| `sourcesUrl` | Local URL for the list's **Back to sources** link on phones. |
| `pane` | Initial phone pane, one of `sources`, `list` (default), or `reader`. |

Existing clients can keep passing just `sources`, `items`, and `read`. With those keys alone,
sources use `href="#"`, the first row starts selected, and the server renders **Select an item
to read** in the reader. The pager appears only when supplied.

## Full-page and embedded shells

The Inbox template wraps the shell in the `pane-page` slot.

```php
<div data-slot="pane-page">
    <?= $this->kit->paneShell('harbor.inbox', $data, $options) ?>
</div>
```

The slot uses the dynamic viewport height minus `--pane-page-offset` (default `7rem`),
with a `20rem` minimum. On phones it also subtracts `--tab-bar-h` and the bottom safe area.
Set `--pane-page-offset` in your stylesheet if your page has different header spacing.
For a shell embedded in a narrower container, use `data-slot="pane-host"` to apply the icon
rail and single-pane breakpoints at the container's width (900 px and 640 px).

## Server-rendered navigation in Inbox

[`HarborInboxController::show()`](../Controller/HarborInboxController.php) maps events from
the signed-in user's active projects to rows. The source list starts with **All activity**.
The feed reads 50 events per page, newest first. The pager shows **Page N** and available
Previous and Next links. The server renders the selected event with the same
[reader template](../Template/inbox/reader.php) used by the fragment endpoint.

| Query parameter | Inbox behavior |
| --- | --- |
| `source` | `all` or a project ID. A source link opens page 1 of that source. |
| `item` | Event ID. An item link retains `source` and `page`. The controller supplies `selected` and `readHtml` after checking access. |
| `page` | One-based list page. Pager links retain the source and open the target page. |
| `pane` | The kit accepts `sources`, `list`, or `reader` as the initial phone pane. Inbox links use `pane=sources` for the source picker. The controller otherwise derives the pane from the presence of a verified item. |

For example, `harbor/inbox?source=7&page=2&item=42` opens event 42 from the second page of
project 7's list. Its reader back link goes to `harbor/inbox?source=7&page=2`.

At 640 px and below, the shell displays one pane at a time. From the list, **Back to sources**
preserves the current source and page. Each source link opens its list. An item link opens
the reader, whose back link returns to the same list page with `item` removed. These are
ordinary links, so the flow works with JavaScript disabled.

With JavaScript enabled, opening an item fetches its fragment from `harbor/inbox/read?id=…`
and updates the address bar to the item's full-page URL with `history.replaceState()`.
Reloading or sharing that URL opens the selected event directly. Both entry points check
access through the activity feed.

## Pane layouts

Open **Settings → Harbor → Style guide → Pane layouts** for a live demo and a copyable
`paneShell()` call for each layout.

| Layout | Defaults | Result |
| --- | --- | --- |
| B — Stacked mail | `Preferences::MAIL` | Sources beside a vertical stack of items over the open reader. Inbox uses these defaults. |
| D — Retro frame | `Preferences::MAIL` | The same stacked shell with a single frame when the Retro preset is active. |
| F — Chat | `Preferences::CHAT` | Sources and a flexible list in columns, with the thread closed initially. |
