<?php

namespace Kanboard\Plugin\Harbor\Panes;

use InvalidArgumentException;

final class Preferences
{
    public const MAIL = [
        'layout' => 'stacked',
        'nav' => 'full',
        'reader' => 'open',
        'flex' => 'reader',
        'rows' => 'two-line',
        'mirror' => false,
    ];

    public const CHAT = [
        'layout' => 'columns',
        'nav' => 'full',
        'reader' => 'closed',
        'flex' => 'list',
        'rows' => 'two-line',
        'mirror' => false,
    ];

    private const ENUMS = [
        'layout' => ['columns', 'stacked', 'list-first'],
        'nav' => ['full', 'rail', 'hidden'],
        'reader' => ['open', 'closed'],
        'flex' => ['list', 'reader'],
        'rows' => ['two-line', 'one-line'],
    ];

    private const SIZE_LIMITS = [
        '--nav-w' => ['px' => [160, 400]],
        '--list-w' => ['px' => [240, 640]],
        '--reader-w' => ['px' => [280, 560]],
        // The shell height is only known in the browser.
        '--list-h' => ['px' => [120, PHP_INT_MAX], '%' => [0, 80]],
    ];

    /** @param list<string> $locks Preference keys that always use their defaults. */
    public static function clean(array $raw, array $defaults, array $locks): array
    {
        $unlocked = array_diff_key($raw, array_fill_keys($locks, true));
        return array_replace(self::cleanValues($defaults), self::cleanValues($unlocked));
    }

    public static function viewKey(string $view): string
    {
        if (!preg_match('/\A[a-z0-9][a-z0-9_.-]{0,36}\z/', $view)) {
            throw new InvalidArgumentException('Invalid pane view.');
        }

        return 'harbor_panes.' . $view;
    }

    private static function cleanValues(array $values): array
    {
        $clean = [];
        foreach (self::ENUMS as $key => $allowed) {
            $value = $values[$key] ?? null;
            if (in_array($value, $allowed, true)) {
                $clean[$key] = $value;
            }
        }

        if (is_bool($values['mirror'] ?? null)) {
            $clean['mirror'] = $values['mirror'];
        }

        foreach (self::SIZE_LIMITS as $key => $limits) {
            $value = $values[$key] ?? null;
            if (!is_string($value) || !preg_match('/\A(-?[0-9]+)(px|%)\z/', $value, $matches)) {
                continue;
            }

            [, $amount, $unit] = $matches;
            if (isset($limits[$unit])) {
                [$min, $max] = $limits[$unit];
                $clean[$key] = max($min, min($max, (int) $amount)) . $unit;
            }
        }

        return $clean;
    }
}
