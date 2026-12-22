<?php

namespace Kanboard\Plugin\Harbor\Dash;

/** The arithmetic behind the dash kit: axis ticks, SVG paths and changes. Pure functions, so every number is testable. */
final class Scale
{
    public const DASH = '–';

    /** Round axis steps (1, 2, 2.5 or 5 × 10ⁿ) that reach at least $max. @return array{max: int|float, ticks: list<int|float>} */
    public static function ticks(int|float $max, int $count = 4): array
    {
        if ($max <= 0) {
            return ['max' => 1, 'ticks' => [0, 1]];
        }
        $raw = $max / $count;
        $mag = 10 ** floor(log10($raw));
        $n = $raw / $mag;
        $step = ($n <= 1 ? 1 : ($n <= 2 ? 2 : ($n <= 2.5 ? 2.5 : ($n <= 5 ? 5 : 10)))) * $mag;
        $top = ceil($max / $step - 1e-9) * $step;
        $ticks = [];
        for ($v = 0; $v <= $top + $step / 2; $v += $step) {
            $ticks[] = self::whole(round($v, 6));
        }

        return ['max' => end($ticks), 'ticks' => $ticks];
    }

    /**
     * SVG path for values[from..to]. x spans the whole series, so parts drawn apart still line up. Null breaks the line.
     *
     * @param list<int|float|null> $values
     */
    public static function line(array $values, int $w, int $h, int|float $max, int $from = 0, ?int $to = null): string
    {
        if (count($values) === 1 && $values[0] !== null) {
            $y = self::y($values[0], $h, $max);
            return 'M0,' . $y . 'L' . $w . ',' . $y;
        }
        $path = '';
        foreach (self::stretches($values, $w, $h, $max, $from, $to) as $points) {
            // A round line cap makes a zero-length line a dot, so a lone point between two gaps still shows.
            $path .= 'M' . implode('L', count($points) === 1 ? [$points[0], $points[0]] : $points);
        }

        return $path;
    }

    /** The area under line(), closed for each stretch so a gap is never filled. @param list<int|float|null> $values */
    public static function area(array $values, int $w, int $h, int|float $max, int $from = 0, ?int $to = null): string
    {
        $path = '';
        foreach (self::stretches($values, $w, $h, $max, $from, $to) as $points) {
            if (count($points) > 1) {
                $path .= 'M' . implode('L', $points) . 'L' . strtok(end($points), ',') . ',' . $h . 'L' . strtok($points[0], ',') . ',' . $h . 'Z';
            }
        }

        return $path;
    }

    /** @return array{dir: 'up'|'down'|'flat'|'new'|'none', pct: ?int} */
    public static function delta(int|float|null $now, int|float|null $before): array
    {
        if ($now === null || $before === null) {
            return ['dir' => 'none', 'pct' => null];
        }
        if ($before == 0) {
            return $now == 0 ? ['dir' => 'flat', 'pct' => 0] : ['dir' => 'new', 'pct' => null];
        }
        $pct = (int) round(($now - $before) / $before * 100);

        return ['dir' => $pct > 0 ? 'up' : ($pct < 0 ? 'down' : 'flat'), 'pct' => $pct];
    }

    /** @param array{dir: string, pct: ?int} $delta */
    public static function deltaText(array $delta): string
    {
        return match ($delta['dir']) {
            'none' => self::DASH,
            'new' => t('new'),
            default => ($delta['pct'] > 0 ? '+' : ($delta['pct'] < 0 ? '−' : '')) . abs($delta['pct']) . '%',
        };
    }

    public static function tone(string $dir, bool $lowerIsBetter = false): string
    {
        return match ($dir) {
            'up', 'new' => $lowerIsBetter ? 'bad' : 'good',
            'down' => $lowerIsBetter ? 'good' : 'bad',
            default => 'flat',
        };
    }

    /** Percent with one decimal, for CSS positions. */
    public static function pct(int|float $part, int|float $whole): float
    {
        return $whole > 0 ? round(100 * $part / $whole, 1) : 0.0;
    }

    /** @return list<non-empty-list<string>> the "x,y" points of each unbroken stretch */
    private static function stretches(array $values, int $w, int $h, int|float $max, int $from, ?int $to): array
    {
        $last = count($values) - 1;
        $out = [];
        $points = [];
        for ($i = $from; $i <= ($to ?? $last); ++$i) {
            if ($values[$i] !== null) {
                $points[] = self::num($last > 0 ? $i / $last * $w : $w / 2) . ',' . self::y($values[$i], $h, $max);
            } elseif ($points !== []) {
                $out[] = $points;
                $points = [];
            }
        }

        return $points === [] ? $out : [...$out, $points];
    }

    private static function y(int|float $value, int $h, int|float $max): string
    {
        return self::num($h - ($max > 0 ? $value / $max : 0) * $h);
    }

    private static function num(float $v): string
    {
        return (string) self::whole(round($v, 1));
    }

    private static function whole(float $v): int|float
    {
        return $v == (int) $v ? (int) $v : $v;
    }
}
