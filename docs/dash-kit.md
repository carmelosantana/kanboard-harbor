# Dash kit

Pages of figures: a row of numbers, a trend chart that explains itself, badges, shares and small lines. The look comes
from Footfall's dashboard, so a page built with it sits next to Footfall without a seam.

Request `dash` from your `kit:modules` listener, wrap the page in `<div class="kd">`, and call `$this->dash` in the
template. The pieces are drawn on the server and work without JavaScript. The script only adds the readout.

```php
$this->hook->on('kit:modules', static fn (string $controller, ?string $plugin): array =>
    $plugin === 'Example' && $controller === 'ReportController' ? ['dash'] : []
);
```

`Dash\Scale` and `$this->dash` arrived in Harbor 2.10.0. Require that version, or check
`class_exists(\Kanboard\Plugin\Harbor\Helper\DashHelper::class)` and show a plain table instead. `shape`, `scale` and `lines` need
Harbor 2.11.0.

## Helpers

All text arguments are plain text and are escaped once by the helper. Don't pass text you have already escaped, such as
the result of `t()` with user content in it.

| Call | Draws |
| --- | --- |
| `badge($text, $tone)` | A small label. `$tone` is `good`, `bad` or empty. The words carry the meaning. |
| `change($now, $before, $lowerIsBetter)` | The change as a percentage, or nothing if either figure is unknown. |
| `kpi($label, $value, $note, $url, $current)` | One figure for a `.kd-kpis` row. With a URL it is a link. |
| `spark($values, $options)` | A small trend line without axes, for `.kd-site` rows. Always print the figure beside it. Options are `shape` and `scale`, as in the chart. |
| `share($parts, $label)` | One bar split by share, read out in full to screen readers. |
| `chart($chart)` | The trend chart below. |

## The chart

| Key | Value |
| --- | --- |
| `name`, `labels`, `values` | Required. One value per label. |
| `compare` | `['name' => ..., 'values' => [...]]`, drawn dashed, with the change in the table. |
| `partial` | Names a last point that is still filling. It is drawn dotted and gets no change figure. |
| `marks` | `['at' => 4, 'text' => 'Deployed 2.4.0']`, numbered on the chart and listed below it. |
| `bands` | `['from' => 2, 'to' => 3, 'text' => 'Checker stopped']`, a hatched stretch, also listed below. |
| `shape` | `'steps'` for a value that holds until it changes, such as a price. The default is a line from point to point. |
| `scale` | `'fit'` starts the axis near the lowest value and says so in the legend. No area is drawn then. Keep the default, zero, for counts. |
| `lines` | `[['value' => 330, 'text' => 'My target · $330']]`, drawn across the chart and named in the legend. |
| `format`, `axis` | Functions that turn a number into text for the table and for the axis. |
| `caption`, `labelHeading`, `empty` | A note beside the legend, the first column's heading, and the text when there is no data. |

`null` means nothing was measured. It breaks the line and shows as a dash. Pass `0` only for a real zero, because a gap
drawn as zero, or joined up, tells the reader something that isn't known.

Every chart includes its figures under **Show as table**. The pointer and arrow-key readout copies its words from that
table. Escape hides it, and Home and End jump to either end.

## Layout classes

Sizes follow the width of `.kd`, not the window, so the page also works in a side panel.

| Class | Use |
| --- | --- |
| `.kd-head`, `.kd-sub`, `.kd-ctl`, `.kd-seg` | Page heading, line under it, controls, and a range switch |
| `.kd-sites`, `.kd-site`, `.kd-sn`, `.kd-sv` | A strip of things to switch between |
| `.kd-chapters`, `.kd-tabs` | Sticky page tabs, and tabs inside a card. Mark the open one with `aria-current` |
| `.kd-grid` with `.kd-g2` or `.kd-g3`, `.kd-span` | Card grids |
| `.kd-card`, `.kd-ch`, `.kd-flush` | A card, its heading row, and a card whose figures and chart reach the edges |
| `.kd-verdict`, `.kd-lede`, `.kd-lede2`, `.kd-note` | The answer in a sentence, before the figures |
| `.kd-t`, `.kd-row`, `.kd-bar`, `.kd-scroll` | Tables, with an optional bar behind each row (`style="--w:42%"`) |
| `.kd-dl`, `.kd-keys`, `.kd-rate`, `.kd-steps` | Facts, colour keys, a rated value, numbered steps |

## `dash` or `charts`?

Use `charts` for several lines on one scale, stat tiles and capacity bars. Use `dash` for one trend over time that needs
a comparison, marks, gaps or a stretch to point at.
