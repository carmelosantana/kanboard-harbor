<?php

namespace Kanboard\Plugin\Harbor\Helper;

use Kanboard\Core\Base;
use Kanboard\Plugin\Harbor\Dash\Scale;

/**
 * The dash kit's pieces, as `$this->helper->dash` in templates. Ask for the `dash` module on the route and wrap the
 * page in `<div class="kd">`. Text arguments are plain text and are escaped here, once.
 */
class DashHelper extends Base
{
    private const HIDDEN = ' aria-hidden="true"';
    private const TONES = ['good', 'bad'];

    /** A small rounded label. The words carry the meaning; the tone (good or bad) only supports it. */
    public function badge(string $text, string $tone = ''): string
    {
        return '<span class="kd-d' . (in_array($tone, self::TONES, true) ? ' ' . $tone : '') . '">' . $this->e($text) . '</span>';
    }

    /** The change against an earlier figure, or nothing when either is unknown. */
    public function change(int|float|null $now, int|float|null $before, bool $lowerIsBetter = false): string
    {
        $delta = Scale::delta($now, $before);

        return $delta['dir'] === 'none' ? '' : $this->badge(Scale::deltaText($delta), Scale::tone($delta['dir'], $lowerIsBetter));
    }

    /** One figure of a `kd-kpis` row. With $url the tile is a link; $current marks the one the chart shows. */
    public function kpi(string $label, string $value, string $note = '', string $url = '', bool $current = false): string
    {
        $body = '<span class="kd-kl">' . $this->e($label) . '</span><b class="kd-kv">' . $this->e($value) . '</b><span class="kd-kd kd-fl">' . $this->e($note) . '</span>';
        $tag = $url === '' ? ['<div>', '</div>'] : ['<a href="' . $this->e($url) . '"' . ($current ? ' aria-current="true"' : '') . '>', '</a>'];

        return '<div class="kd-kpi">' . $tag[0] . $body . $tag[1] . '</div>';
    }

    /**
     * @param list<int|float|null> $values
     * @param array{shape?: 'line'|'steps', scale?: 'zero'|'fit'} $options 'steps' for a value that holds until it changes; 'fit' to show small changes of a large value
     */
    public function spark(array $values, array $options = []): string
    {
        $values = array_values($values);
        $known = array_filter($values, is_numeric(...));
        if ($known !== [] && ($options['scale'] ?? 'zero') === 'fit') {
            [$low, $high] = [min($known), max($known)];
            // A value that never changed is a line through the middle.
            $values = array_map(static fn (int|float|null $v): ?float => $v === null ? null : ($high == $low ? 0.5 : 0.1 + 0.8 * ($v - $low) / ($high - $low)), $values);
        }
        $draw = ($options['shape'] ?? 'line') === 'steps' ? Scale::steps(...) : Scale::line(...);

        return '<svg class="kd-spark" viewBox="0 0 100 24" preserveAspectRatio="none"' . self::HIDDEN . '><path d="'
            . $draw($values, 100, 20, max([1, ...array_filter($values, is_numeric(...))])) . '" transform="translate(0 2)"/></svg>';
    }

    /** A bar split by share, named in full for screen readers. @param list<array{label: string, value: int|float}> $parts */
    public function share(array $parts, string $label): string
    {
        $total = array_sum(array_column($parts, 'value'));
        if ($total <= 0) {
            return '';
        }
        $names = [];
        $bars = '';
        foreach (array_values($parts) as $i => $part) {
            $share = Scale::pct($part['value'], $total);
            $names[] = $name = $part['label'] . ' ' . $share . '%';
            $color = $i < 5 ? 'var(--chart-' . ($i + 1) . ')' : 'var(--kd-rest)';
            $bars .= '<i style="--w:' . $share . ';--c:' . $color . '" title="' . $this->e($name) . '"></i>';
        }

        return '<div class="kd-share" role="img" aria-label="' . $this->e($label . ': ' . implode(', ', $names)) . '">' . $bars . '</div>';
    }

    /**
     * A trend chart drawn on the server: one line, an optional comparison, numbered marks and shaded bands. It always
     * comes with the same figures as a table, and kit-dash.js reads that table for the pointer and arrow-key readout.
     *
     * A null value is a gap: nothing was measured. It breaks the line and reads as a dash, never as zero.
     *
     * @param array{
     *     name: string,
     *     labels: list<string>,
     *     values: list<int|float|null>,
     *     compare?: array{name: string, values: list<int|float|null>},
     *     partial?: string,
     *     marks?: list<array{at: int, text: string}>,
     *     bands?: list<array{from: int, to: int, text: string}>,
     *     format?: callable(int|float): string,
     *     axis?: callable(int|float): string,
     *     caption?: string,
     *     labelHeading?: string,
     *     empty?: string,
     *     shape?: 'line'|'steps',
     *     scale?: 'zero'|'fit',
     *     lines?: list<array{value: int|float, text: string}>
     * } $chart 'steps' is for a value that holds until it changes, such as a price. 'fit' starts the axis near the lowest
     *     value and says so; the area is left out, because its height would mean nothing. `lines` are drawn across.
     *      `partial` names a last point that is still filling. `marks` and `bands` count points from 0.
     */
    public function chart(array $chart): string
    {
        $labels = array_values($chart['labels']);
        $count = count($labels);
        $values = $this->fit($chart['values'], $count);
        $before = isset($chart['compare']) ? $this->fit($chart['compare']['values'], $count) : null;
        $known = array_filter($values, is_numeric(...));
        if ($known === []) {
            return '<p class="kd-none">' . $this->e($chart['empty'] ?? t('Nothing recorded for this range.')) . '</p>';
        }

        $format = $chart['format'] ?? static fn (int|float $v): string => number_format((float) $v, floor($v) == $v ? 0 : 1);
        $axis = $chart['axis'] ?? $format;
        $show = static fn (int|float|null $v): string => $v === null ? Scale::DASH : $format($v);
        $name = $this->e($chart['name']);
        $compareName = $before === null ? '' : $this->e($chart['compare']['name']);
        $lines = array_values($chart['lines'] ?? []);
        $all = [...$known, ...array_filter($before ?? [], is_numeric(...)), ...array_column($lines, 'value')];
        $fit = ($chart['scale'] ?? 'zero') === 'fit';
        $range = $fit ? Scale::ticksRange(min($all), max($all)) : Scale::ticks(max($all)) + ['min' => 0];
        // Everything below is measured from the bottom of the axis.
        ['min' => $low, 'ticks' => $ticks] = $range;
        $max = $range['max'] - $low;
        $up = static fn (?array $list): ?array => $list === null ? null : array_map(static fn (int|float|null $v): int|float|null => $v === null ? null : $v - $low, $list);
        $draw = ($chart['shape'] ?? 'line') === 'steps' ? Scale::steps(...) : Scale::line(...);
        [$w, $h, $last] = [1000, 300, $count - 1];
        $x = static fn (int $i): float => $last > 0 ? round(100 * $i / $last, 1) : 50.0;
        $partial = $last > 0 && isset($chart['partial']);
        $solid = $last - ($partial ? 1 : 0);

        $marks = array_values(array_filter($chart['marks'] ?? [], static fn (array $m): bool => $m['at'] >= 0 && $m['at'] <= $last));
        $bands = [];
        foreach ($chart['bands'] ?? [] as $band) {
            $from = max(0, $band['from']);
            $to = min($last, $band['to']);
            if ($from <= $to) {
                $bands[] = ['from' => $from, 'to' => $to, 'text' => $band['text']];
            }
        }

        $percent = static fn (array $list): array => array_map(static fn (int|float|null $v): ?float => $v === null ? null : Scale::pct($v, $max), $list);
        $data = ['y' => $percent($up($values))] + ($before === null ? [] : ['z' => $percent($up($before))]);
        foreach ($marks as $mark) {
            $data['a'][$mark['at']][] = $mark['text'];
        }
        foreach ($bands as $band) {
            for ($i = $band['from']; $i <= $band['to']; ++$i) {
                $data['a'][$i][] = $band['text'];
            }
        }

        $legend = '<span><i class="kd-ln"></i>' . $name . '</span>'
            . ($before === null ? '' : '<span><i class="kd-ln old"></i>' . $compareName . '</span>')
            . ($partial ? '<span><i class="kd-ln part"></i>' . $this->e($chart['partial']) . '</span>' : '')
            . implode('', array_map(fn (array $l): string => '<span><i class="kd-ln goal"></i>' . $this->e($l['text']) . '</span>', $lines))
            . ($fit && $low > 0 ? '<span class="kd-cap">' . $this->e(e('The axis starts at %s', $axis($low))) . '</span>' : '')
            . (isset($chart['caption']) ? '<span class="kd-cap">' . $this->e($chart['caption']) . '</span>' : '');

        $grid = $ys = '';
        $gutter = 42;
        foreach ($ticks as $tick) {
            $gutter = max($gutter, 7 * mb_strlen($axis($tick)) + 12);
            $grid .= 'M0,' . round($h - ($tick - $low) / $max * $h, 1) . 'H' . $w;
            $ys .= '<span style="bottom:' . Scale::pct($tick - $low, $max) . '%">' . $this->e($axis($tick)) . '</span>';
        }
        $goals = '';
        foreach ($lines as $line) {
            $goals .= 'M0,' . round($h - ($line['value'] - $low) / $max * $h, 1) . 'H' . $w;
        }
        $path = static fn (string $class, string $d): string => $d === '' ? '' : '<path class="' . $class . '" d="' . $d . '"/>';
        $svg = '<svg viewBox="0 0 ' . $w . ' ' . $h . '" preserveAspectRatio="none"' . self::HIDDEN . '>' . $path('kd-gl', $grid)
            . ($fit || ($chart['shape'] ?? 'line') === 'steps' ? '' : $path('kd-area', Scale::area($values, $w, $h, $max, 0, $solid)))
            . ($before === null ? '' : $path('kd-old', $draw($up($before), $w, $h, $max)))
            . $path('kd-goal', $goals)
            . $path('kd-cur', $draw($up($values), $w, $h, $max, 0, $solid))
            . ($partial ? $path('kd-cur part', $draw($up($values), $w, $h, $max, $solid, $last)) : '') . '</svg>';

        $xs = '';
        for ($i = $last, $step = (int) ceil($count / 6); $i >= 0; $i -= $step) {
            $xs .= '<span style="left:' . $x($i) . '%"' . ($i === $last && $last > 0 ? ' class="end"' : '') . '>' . $this->e($labels[$i]) . '</span>';
        }

        $drawn = $notes = '';
        foreach ($marks as $j => $mark) {
            $drawn .= '<span class="kd-flag" style="left:' . $x($mark['at']) . '%"' . self::HIDDEN . '><b>' . ($j + 1) . '</b></span>';
            $notes .= '<li><b>' . ($j + 1) . '</b>' . $this->e($labels[$mark['at']] . ' · ' . $mark['text']) . '</li>';
        }
        foreach ($bands as $band) {
            $drawn = '<span class="kd-band" style="left:' . $x($band['from']) . '%;width:' . ($x($band['to']) - $x($band['from'])) . '%"' . self::HIDDEN . '></span>' . $drawn;
            $when = $labels[$band['from']] . ($band['to'] > $band['from'] ? ' ' . t('to') . ' ' . $labels[$band['to']] : '');
            $notes .= '<li><i class="kd-bandkey"></i>' . $this->e($when . ' · ' . $band['text']) . '</li>';
        }

        $about = $chart['name'] . ', ' . $labels[0] . ' ' . t('to') . ' ' . $labels[$last] . '. '
            // e(), not t(): the whole sentence is escaped once, below.
            . e('Highest %s, lowest %s. Arrow keys read each point.', $format(max($known)), $format(min($known)));

        $rows = '';
        foreach ($values as $i => $value) {
            $filling = $partial && $i === $last;
            $rows .= '<tr><th scope="row">' . $this->e($labels[$i]) . ($filling ? ' (' . t('partial') . ')' : '') . '</th><td>' . $this->e($show($value)) . '</td>'
                . ($before === null ? '' : '<td>' . $this->e($show($before[$i])) . '</td><td>'
                    . ($filling ? Scale::DASH : $this->e(Scale::deltaText(Scale::delta($value, $before[$i])))) . '</td>') . '</tr>';
        }
        $heads = $before === null ? '' : '<th scope="col">' . $compareName . '</th><th scope="col">' . t('Change') . '</th>';

        return '<figure class="kd-chart" style="--gutter:' . $gutter . 'px"><figcaption class="kd-legend">' . $legend . '</figcaption>'
            . '<div class="kd-plot" tabindex="0" role="group" aria-label="' . $this->e($about) . '" data-chart="'
            . $this->e(json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR)) . '"><div class="kd-canvas"><div class="kd-y"' . self::HIDDEN . '>' . $ys . '</div>'
            . $svg . $drawn . '<div class="kd-xs"' . self::HIDDEN . '>' . $xs . '</div><div class="kd-cross" hidden><i></i><i class="old"></i></div>'
            . '<div class="kd-tip" role="status" hidden></div></div></div>'
            . ($notes === '' ? '' : '<ol class="kd-anns">' . $notes . '</ol>')
            . '<details class="kd-alt"><summary>' . t('Show as table') . '</summary><div class="kd-scroll"><table class="kd-t"><thead><tr><th scope="col">'
            . $this->e($chart['labelHeading'] ?? t('Time')) . '</th><th scope="col">' . $name . '</th>' . $heads . '</tr></thead><tbody>' . $rows . '</tbody></table></div></details></figure>';
    }

    /** One value per label: a missing one is a gap. @return list<int|float|null> */
    private function fit(array $values, int $count): array
    {
        return array_slice(array_pad(array_values($values), $count, null), 0, $count);
    }

    private function e(string|int|float $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
