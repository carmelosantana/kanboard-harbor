# Quick actions dock

Register a descriptor with slot `dock` on the `kit:actions` hook to put an action in Harbor's desktop dock. At widths of 640 px and below, eligible actions appear in the phone tab bar's [Quick sheet](phone-kit.md#markup).

## Register an action

Add a no-argument listener in your plugin's `initialize()`. Return a list of descriptors.

```php
$this->hook->on('kit:actions', fn (): array => [[
    'id' => 'reckoner.open',
    'label' => t('Reckoner'),
    'slot' => 'dock',
    'icon' => 'calculator',
    'route' => ['ReckonerController', 'index', 'plugin' => 'Reckoner'],
    'panel' => ['ReckonerController', 'panel', 'plugin' => 'Reckoner'],
    'order' => 100,
    'phone' => true,
    'key' => '=',
    'when' => '',
    'risk' => 'read',
    'stepUp' => false,
    'can' => fn (array $entity, array $user): bool => $this->userModel->isActive((int) ($user['id'] ?? 0)),
]]);
```

| Field | Dock contract |
| --- | --- |
| `id`, `label`, `slot` | Use a unique namespaced id such as `reckoner.open`, a string label and slot `dock`. Harbor uses the label for the accessible name and tooltip. |
| `icon` | Required nonblank Font Awesome 4 name such as `calculator` for `fa-calculator`. |
| `route` | Required navigation destination and panel fallback. Use a Kanboard route array (`[controller, action, 'plugin' => …]`; core's `[controller, action, [params]]` shape also works) or a URL string. |
| `panel` | Optional same-origin HTML fragment endpoint. Use a Kanboard route array or an origin-relative path beginning with a single slash. Omit the field for a link-only action. |
| `order` | Optional integer, default `100`. Harbor sorts by ascending order, then by label without regard to case. |
| `phone` | Optional boolean, default `true`. Set it to `false` to omit the action from the Quick sheet. |
| `key` | Required. Use one printable character with no modifier, or `null` for an action without a shortcut. |
| `when`, `risk`, `stepUp` | Set `when` to an empty string, choose `read` or `reversible` for `risk`, and set `stepUp` to `false`. |
| `can` | A permission callback taking `array $entity, array $user` and returning `true` to allow the action. The dock supplies an empty entity. |

Harbor logs and rejects malformed descriptors, duplicate ids, missing or blank icons, nonempty `when`, `consequential` risk, step-up requirements and invalid types or values for `panel`, `order` or `phone`. The first valid descriptor for an id wins. The registry logs and drops reserved, duplicate or invalid shortcut strings while keeping their actions. The first accepted dock key wins. The reserved keys are `/`, `?`, `b`, `n`, `f`, `r` and `v`. Modifier combinations such as Ctrl/⌘+K are invalid dock keys.

Harbor uses `harborActionRegistry->forDock($user)` to find permitted actions. Both `route` and `panel` must check access using `harborActionRegistry->execute($id, [], $user)` or the descriptor's own `can` check. The dock hides actions when the callback denies access or throws.

The dock navigates or opens a panel. It provides no Undo toast for `reversible` actions. Show any toast from your plugin's route or panel.

## Serve a panel

Return an HTML fragment with status 200 from a same-origin GET endpoint. Harbor fetches it with same-origin credentials and `X-Requested-With: XMLHttpRequest`. Load your panel's scripts and styles through `kit:modules` on the host page. Harbor strips scripts and other active content from the fragment before inserting it.

Attach panel keyboard handlers to elements inside the fragment or to the panel itself. With single-key shortcuts Off, guarded key events stop at the panel root or at the root of a nested keyboard widget, before they reach `document` or `window` bubble listeners.

The action's link follows `route` without JavaScript and on a modified click. When a user opens a panel, a failed fetch or a non-200 response also navigates to `route`. Harbor fetches with `redirect: 'error'`, so a panel endpoint that redirects triggers that fallback.

Harbor shows one non-modal floating panel at a time on desktop and uses the full screen on phones. Opening a panel normally focuses its **Close** button. Harbor remembers the open action id for the tab in `sessionStorage` under `harbor.dock.panel` and tries to restore it after a full reload. Restoration leaves focus where it is and clears the saved id on failure, keeping the current page. Press Escape once focus is inside the panel or dock, or use **Close**. Closing returns focus to the dock control or the phone's Quick tab when available. The desktop collapse state is stored in `localStorage` under `harbor.dock.collapsed`.

Harbor hides the desktop dock and its open panel when a stage, an open native `<dialog>`, or Kanboard's modal overlay is present. This uses CSS `:has()` only.

## JavaScript API and events

Check for `window.Kit?.dock` before calling the API. It is available on pages with an initialized dock.

- `Kit.dock.open(id)` returns `true` once Harbor accepts a request to open a panel or toggles the active panel closed. A `true` result can precede the fetch completing. It returns `false` when the id has no usable panel in the page's dock. Callers can then follow the action's `route`.
- `Kit.dock.close()` closes the current panel or cancels a pending open.

Harbor dispatches these events on `document`. Each has `event.detail.id`.

| Event | When |
| --- | --- |
| `harbor:dock:action` | Before default navigation or panel handling for an activated dock action. Call `event.preventDefault()` to handle the action yourself. |
| `harbor:dock:panel-open` | After Harbor inserts the panel, including on restoration. Use this event to initialize the fragment. |
| `harbor:dock:panel-close` | After Harbor removes an open panel. Use this event to release any resources for it. |

## Single-key shortcuts

Users can switch single-key shortcuts under **Theme → Keyboard → Single-key shortcuts**. Harbor stores the per-user preference as `kit.single_keys` with `'1'` for on and `'0'` for off. The default is on. Harbor writes `data-single-keys="on"` or `data-single-keys="off"` on `<html>`.

Off stops global single-key shortcuts, including dock keys. Keys typed inside an open dock panel or a widget with role `menu`, `menubar`, `listbox`, `tree`, `grid`, `tablist`, `radiogroup` or `combobox` still reach those controls. Space still reaches elements with role `button` or `switch`. Typing in form fields and editable content remains available.
