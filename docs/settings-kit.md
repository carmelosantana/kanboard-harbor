# Settings kit

Harbor 2.3.0 provides the `settings` surface module. See **Settings → Harbor → Style guide → Settings** for the [Resend and Vault examples](../Template/style_guide/settings.php) and [Appearance](../Template/config/appearance.php) for a live settings page.

Use Kanboard form helpers and add the slot and part attributes in your templates. Keep `form-help` on descriptions and `form-actions` on the save bar so the same markup works with core alone. Request the module for the settings controller in `initialize()` and declare Harbor 2.3.0 in `plugin.json` under `recommends`.

```php
$this->hook->on('kit:modules', static fn (string $controller, ?string $plugin): array =>
    $controller === 'ExampleSettingsController' && $plugin === 'Example' ? ['settings'] : []
);
```

## Layout and widths

Use layout B (`split`) by default. The label and description sit beside the control on wide screens. A full-width row or one carrying `data-stack` puts the control below the description.

Use layout C (`indexed`) when the page has more than about five sections. Give every section a unique ID and an `h3`. Harbor builds a section index and shows one card at a time on desktop. Without JavaScript, all sections are visible. At 760 px and below, all sections are visible and the index scrolls horizontally. The `stacked` layout is available for fallback and print.

| `data-width` | Token | Value | Use for |
| --- | --- | --- | --- |
| `xs` | `--field-xs` | `8ch` | Numbers, ports and minutes |
| `sm` | `--field-sm` | `16ch` | Durations, short codes and short selects |
| `md` | `--field-md` | `32ch` | Names, emails, model IDs and most selects |
| `lg` | `--field-lg` | `56ch` | URLs, paths, hosts, keys and selects with long options |
| `full` | `--field-full` | `100%` | Textareas, lists and tables |

Set the width on the row. Harbor adds control padding and room for the select chevron. The default is `md`. Retro uses `7ch` for `--field-xs`.

## Project and user pages

Project and user settings use the same markup contract as admin settings. Keep Kanboard's header and sidebar by rendering the core `project/layout.php` or `user_view/layout.php` through `$this->helper->layout->project()` or `$this->helper->layout->user()`. Keep the plugin's `page-header` with its `h2` above the settings page.

Set `data-scope="project"` or `data-scope="user"` on the `[data-slot="settings-page"]` root. Omit `data-scope` on admin pages. Use layout B (`split`) by default and switch to layout C (`indexed`) when the page has more than three sections. Count core, extra, own-action and danger sections. Request `settings` through `kit:modules` for the project or user controller in the same way as for an admin controller.

Keep the existing permission and CSRF checks. Project settings use the controller's `projectAccessMap` rule for project managers or owners and any checks in the action. User settings read and write only the session user's settings. Test that unauthorized saves and saves without a valid CSRF token leave the stored settings intact.

Render the project page as a project manager and pass `.sidebar-content` and `'project'` to the [contract assertion](#copy-into-testsettingscontracttestphp). Render the user page as the user themself and pass `#user-section .sidebar-content` and `'user'`.

A radio group uses a full-width setting row with `data-kind="radio"`. Give each radio a label and link the group to the row's label and description.

```html
<div data-slot="setting" data-kind="radio" data-width="full">
    <span data-part="label" id="visibility-label">Visibility</span>
    <p class="form-help" data-part="desc" id="visibility-desc">Choose who can see the project summary.</p>
    <div data-part="control">
        <div role="radiogroup" aria-labelledby="visibility-label" aria-describedby="visibility-desc">
            <label><input type="radio" name="visibility" value="members"> Project members</label>
            <label><input type="radio" name="visibility" value="managers"> Project managers</label>
        </div>
        <p data-part="error" id="visibility-error" hidden></p>
    </div>
</div>
```

Use the danger zone and core's confirmation modal for actions that discard something people cannot simply re-enter, such as replacing an active share link. The mutation endpoint requires a POST with `confirmed=1`, a valid CSRF token and permission to make the change. A standard confirmation is enough for replacing a share link. Easily redone actions can submit immediately from their own forms in `data-own-actions` sections, with the same permission and CSRF checks.

## Markup contract

### `settings-page`

Use one POST form with `data-settings-form` and one save bar for all stored settings. Put forms for immediate actions, such as record edits or claims, in sibling sections with `data-own-actions`. An indexed page hides the save bar on these sections while the settings form is clean.

```php
<div data-slot="settings-page" data-layout="split">
    <!-- Intro and, for indexed pages, the index. -->
    <form method="post" action="<?= $this->url->href('ExampleSettingsController', 'save', ['plugin' => 'Example']) ?>" data-settings-form>
        <?= $this->form->csrf() ?>
        <!-- Stored settings sections and save bar. -->
    </form>
    <!-- Sections with their own actions, followed by the danger zone. -->
</div>
```

### `settings-intro`

Place the introduction directly inside the page, ahead of its index or form.

```html
<div data-slot="settings-intro">
    <p>These settings apply to every outgoing notification.</p>
</div>
```

### `settings-index`

Place an empty, labelled navigation element directly inside the indexed page. Harbor fills it from the section headings and groups core sections, extras and the danger zone.

```html
<nav data-slot="settings-index" aria-label="Settings sections"></nav>
```

### `settings-section`

Use a section with an `h3` in its header. Put plugin extras after the core sections and give them `data-variant="extra"` and a plugin name in `data-part="extra-tag"`. Place the danger zone last and give it `data-tone="danger"`.

```html
<section data-slot="settings-section" data-variant="extra" id="example-diagnostics" data-own-actions>
    <header><h3>Diagnostics <span data-part="extra-tag">Example</span></h3></header>
    <div data-part="body">
        <!-- Rows, facts, checks or records. -->
    </div>
</section>
```

### `setting`

Each row has a label, a non-empty description and a control. Use a real label for a field. Use `data-part="label"` for text that labels an action or a read-only value. Use `data-kind="toggle|secret|action|list|readonly"` for those row types. Toggle, action and readonly rows can omit the width. Put units in `with-unit`, limits in `desc`, and provenance in `source`.

Server validation is authoritative. On failure, render the error, set `aria-invalid="true"` on the field and append the error ID to `aria-describedby`. Include an empty, hidden error part on the initial render so Harbor can display native constraint errors in the same place. The indexed layout opens the first invalid field's section.

```html
<div data-slot="setting" data-width="xs">
    <label for="idle-timeout">Idle timeout <span data-part="source">Default</span></label>
    <p class="form-help" data-part="desc" id="idle-desc">Enter a value from 5 to 60 minutes.</p>
    <div data-part="control">
        <span data-part="with-unit">
            <input type="number" id="idle-timeout" name="idle_timeout" min="5" max="60"
                   required aria-describedby="idle-desc">
            minutes
        </span>
        <p data-part="error" id="idle-error" hidden></p>
    </div>
</div>
```

### `switch`

Inside a toggle row's control, use a labelled native checkbox. Treat an omitted checkbox value as off when processing the form.

```html
<input type="checkbox" role="switch" data-slot="switch" id="require-hardware-keys"
       name="require_hardware_keys" value="1" aria-describedby="hardware-keys-desc">
```

### `secret`

Show whether the secret is stored, supplied by the environment or unset. A masked tail is optional. Keep the stored value out of the HTML. Render the replacement input empty and handle `<name>_remove=1` when saving. Only collapse the entry when the rendered state is `stored` and Replace is available.

```html
<div data-slot="secret" data-state="stored">
    <div data-part="current">
        <span>Stored key</span>
        <button type="button" class="btn" data-action="replace">Replace</button>
        <button type="button" class="btn" data-action="remove">Remove</button>
    </div>
    <div data-part="entry" data-collapsed>
        <input type="password" id="api-key" name="api_key" autocomplete="new-password"
               aria-describedby="api-key-desc">
        <button type="button" class="btn" data-action="reveal" aria-controls="api-key"
                aria-pressed="false">Show</button>
    </div>
    <input type="hidden" name="api_key_remove" value="0">
</div>
```

### `test-action`

Harbor delegates test clicks from the settings page, including clicks in record forms added after binding. Each test sends a same-origin POST with its enclosing form's CSRF token. The plugin's endpoint uses the saved configuration and returns `{"ok": bool, "message": string}`. Harbor displays the message in the action's output.

While the settings form with the save bar has unsaved changes, Harbor keeps its Test controls focusable, marks them unavailable and describes them with `Save to test the new values`. Those controls are available again after Discard or after saving and loading the settings page. Checks in record forms stay available.

```php
<div data-slot="test-action">
    <button type="button" class="btn"
            data-test-url="<?= $this->url->href('ExampleSettingsController', 'testKey', ['plugin' => 'Example']) ?>">
        Test key
    </button>
    <output role="status"></output>
</div>
```

### `list-editor`

Put a labelled textarea in a full-width list row. State the expected line format in the description and validate the lines on the server. The optional `count` part can show a count supplied by the plugin.

```html
<div data-slot="list-editor">
    <textarea id="trusted-proxies" name="trusted_proxies" rows="3"
              spellcheck="false" aria-describedby="trusted-proxies-desc">192.0.2.0/24</textarea>
    <span data-part="count">1 entry</span>
</div>
```

### `record-list`

Use one `record` per item with a `title`, optional `meta` and an `actions` container. Place an optional `editor` beside the records in the list.
Record actions live in their own forms inside the settings page, never with `data-settings-form`.

```html
<div data-slot="record-list">
    <div data-part="record">
        <div data-part="title">Entry #12</div>
        <div data-part="meta">Owner deleted 3 days ago</div>
        <div data-part="actions"><!-- Record action controls. --></div>
    </div>
    <div data-part="editor"><!-- Add or edit form. --></div>
</div>
```

### `fact-list`

Use a description list with three elements per fact. The last `dd` holds the optional source and can be empty.

```html
<dl data-slot="fact-list">
    <dt>Server key file</dt>
    <dd><code>/var/lib/kanboard/vault-server.key</code></dd>
    <dd><span data-part="source">config.php</span></dd>
</dl>
```

### `check-list`

Use `data-state="warn"` or `data-state="fail"` on items that need attention. Explain each result in text.

```html
<ul data-slot="check-list">
    <li>Application URL uses HTTPS.</li>
    <li data-state="warn">Check that database backups exclude the server key file.</li>
</ul>
```

### `save-bar`

Place the save bar last inside the settings form. Use the success or validation state on the initial render. Harbor shows Discard while edits are pending and puts validation ahead of dirty state. The four status strings are `All changes saved`, `Unsaved changes`, `1 field needs fixing` and `%d fields need fixing`.

```html
<div class="form-actions" data-slot="save-bar">
    <span data-part="state" role="status">All changes saved</span>
    <button type="button" class="btn" data-action="discard">Discard</button>
    <button type="submit" class="btn btn-blue">Save</button>
</div>
```

## Destructive actions (S11)

Put destructive actions in the danger zone and open a core confirmation modal with `$this->modal->confirm()`. The confirm route names the target, explains the consequences and renders a separate POST form. The mutation endpoint checks authorization, CSRF and explicit confirmation before changing data. When other users depend on the data, ask the administrator to type a phrase and verify it on the server. The modal and phrase field work with core alone.

```php
<!-- In the danger-zone row's control. -->
<?= $this->modal->confirm('trash-o', t('Remove connection…'), 'ExampleSettingsController', 'confirmRemove', [
    'plugin' => 'Example', 'id' => $connectionId,
]) ?>

<!-- In the confirm template rendered by confirmRemove. -->
<form method="post" action="<?= $this->url->href('ExampleSettingsController', 'remove', [
    'plugin' => 'Example', 'id' => $connectionId,
]) ?>">
    <?= $this->form->csrf() ?>
    <input type="hidden" name="confirmed" value="1">
    <div data-slot="typed-confirm">
        <label><?= t('Type “remove” to confirm') ?>
            <input type="text" name="confirmation" data-slot="control" required autocomplete="off">
        </label>
        <div class="form-actions">
            <button type="submit" class="btn btn-red"><?= t('Remove connection') ?></button>
        </div>
    </div>
</form>
```

Use a regular POST form for the mutation. Kanboard's `confirmButtons()` component issues a GET. The style guide uses an in-page dialog for its sample POST, which returns to the guide.

## Copy into `Test/SettingsContractTest.php`

Render each settings route as a permitted user with fixture data, then pass the rendered HTML, expected layout, template content selector and scope to this assertion method. For an admin page, render as an administrator, use a content selector such as `#config-section .sidebar-content` and omit the scope argument.

```php
private function assertSettingsContract(string $html, string $layout, string $contentSelector, ?string $scope = null): void
{
    $document = \Dom\HTMLDocument::createFromString($html, LIBXML_NOERROR);
    $content = $document->querySelector($contentSelector);
    $this->assertNotNull($content);
    $pages = $content->querySelectorAll('[data-slot="settings-page"]');
    $this->assertCount(1, $pages);
    $page = $pages->item(0);
    $this->assertContains($layout, ['split', 'indexed']);
    $this->assertSame($layout, $page->getAttribute('data-layout'));
    if ($scope === null) {
        $this->assertFalse($page->hasAttribute('data-scope'));
    } else {
        $this->assertSame($scope, $page->getAttribute('data-scope'));
    }

    $forms = $content->querySelectorAll('form[data-settings-form]');
    $this->assertCount(1, $forms);
    $form = $forms->item(0);
    $this->assertTrue($page->contains($form));
    $bars = $content->querySelectorAll('[data-slot="save-bar"]');
    $this->assertCount(1, $bars);
    $bar = $bars->item(0);
    $this->assertTrue($form->contains($bar));
    $this->assertTrue($bar->classList->contains('form-actions'));
    $submit = $bar->querySelector('button[type="submit"]');
    $this->assertNotNull($submit);
    $this->assertSame('Save', trim($submit->textContent));

    $settings = $page->querySelectorAll('[data-slot="setting"]');
    $this->assertGreaterThan(0, $settings->length);
    foreach ($settings as $setting) {
        $description = $setting->querySelector('[data-part="desc"].form-help');
        $this->assertNotNull($description);
        $this->assertNotSame('', trim($description->textContent));
        $width = $setting->getAttribute('data-width');
        $widthOptional = in_array($setting->getAttribute('data-kind'), ['toggle', 'action', 'readonly'], true);
        if (!$widthOptional || $setting->hasAttribute('data-width')) {
            $this->assertContains($width, ['xs', 'sm', 'md', 'lg', 'full']);
        }
    }

    foreach ($content->querySelectorAll('label[for]') as $label) {
        $id = $label->getAttribute('for');
        $this->assertNotNull($document->getElementById($id), 'Missing control for label targeting ' . $id);
    }
    $this->assertCount(0, $content->querySelectorAll('[style]'));
}
```

For each destructive action in your fixtures, also assert that its modal link points to the intended confirm route and that the confirm template posts to the intended mutation route. Test that the controller rejects unconfirmed requests and incorrect phrases where required.

## Migration checklist

- [ ] Choose `split` or `indexed` and request `settings` for the matching plugin controller through `kit:modules`.
- [ ] Consolidate stored settings into one CSRF-protected save form. Move immediate actions to their own sections and forms.
- [ ] Add a label and description to every field. Choose widths from the table and remove inline styles and plugin-owned field widths.
- [ ] Group extras after core settings. Move destructive actions into the final danger zone and add their confirm routes.
- [ ] Check secret replacement and removal, test action responses and invalid submissions wherever the plugin uses them.
- [ ] Add the rendering and endpoint assertions, and check the page with Harbor disabled and with Harbor enabled. Capture light, dark and Retro screenshots before release.
- [ ] Add the Harbor 2.3.0 recommendation to `plugin.json` in the release task.
