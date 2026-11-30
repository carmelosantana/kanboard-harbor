<?php

namespace Kanboard\Plugin\Harbor\Theme;

use Kanboard\Core\Plugin\Hook;
use Psr\Log\LoggerInterface;
use Throwable;

final class PresetRegistry
{
    private const DEFAULT_ID = 'newburgh';

    // Resolved from tokens.css and pinned by ThemeColorsTest.
    private const THEME_COLORS = [
        self::DEFAULT_ID => ['light' => '#f9f7f5', 'dark' => '#080f17'],
        'shadcn' => ['light' => '#ffffff', 'dark' => '#0a0a0a'],
    ];

    // Literal first-paint backgrounds from the critical region of Assets/css/tokens.css.
    private array $presets = [
        self::DEFAULT_ID => [
            'id' => self::DEFAULT_ID,
            'label' => 'Newburgh',
            'background' => ['light' => 'hsl(30 25% 97%)', 'dark' => 'hsl(210 50% 6%)'],
            'stylesheet' => null,
        ],
        'shadcn' => [
            'id' => 'shadcn',
            'label' => 'Shadcn',
            'background' => ['light' => 'oklch(1 0 0)', 'dark' => 'oklch(.145 0 0)'],
            'stylesheet' => null,
        ],
    ];

    public static function fromHook(Hook $hook, ?LoggerInterface $logger = null): self
    {
        $registry = new self();
        $builtInIds = array_keys($registry->presets);
        foreach ($hook->getListeners('harbor:presets') as $listenerIndex => $listener) {
            try {
                $result = $listener();
            } catch (Throwable $exception) {
                self::warn($logger, 'Harbor skipped a harbor:presets listener.', [
                    'listener' => $listenerIndex,
                    'exception' => $exception,
                ]);
                continue;
            }
            if ($result === null) {
                continue;
            }

            $descriptors = is_array($result) && array_is_list($result) ? $result : [$result];
            foreach ($descriptors as $descriptor) {
                if (!self::isValid($descriptor) || in_array($descriptor['id'], $builtInIds, true)) {
                    self::warn($logger, 'Harbor skipped an invalid harbor:presets descriptor.');
                    continue;
                }

                $registry->presets[$descriptor['id']] = [
                    'id' => $descriptor['id'],
                    'label' => $descriptor['label'],
                    'background' => [
                        'light' => $descriptor['background']['light'],
                        'dark' => $descriptor['background']['dark'],
                    ],
                    'stylesheet' => $descriptor['stylesheet'],
                ];
            }
        }

        return $registry;
    }

    public function all(): array
    {
        return $this->presets;
    }

    public function resolve(string $id): array
    {
        return $this->presets[$id] ?? $this->presets[self::DEFAULT_ID];
    }

    /** @return array{light: string, dark: string} */
    public function themeColors(string $id): array
    {
        if (isset(self::THEME_COLORS[$id])) {
            return self::THEME_COLORS[$id];
        }

        $background = $this->resolve($id)['background'];
        $hex = '~\A#[0-9a-fA-F]{6}\z~';
        if (preg_match($hex, $background['light']) && preg_match($hex, $background['dark'])) {
            return array_map('strtolower', $background);
        }

        return self::THEME_COLORS[self::DEFAULT_ID];
    }

    private static function warn(?LoggerInterface $logger, string $message, array $context = []): void
    {
        if ($logger === null) {
            error_log($message);
        } else {
            $logger->warning($message, $context);
        }
    }

    private static function isValid(mixed $descriptor): bool
    {
        return is_array($descriptor)
            && is_string($descriptor['id'] ?? null)
            && preg_match('~\A[a-z][a-z0-9-]{1,31}\z~', $descriptor['id']) === 1
            && is_string($descriptor['label'] ?? null)
            && $descriptor['label'] !== ''
            && mb_strlen($descriptor['label'], 'UTF-8') <= 64
            && is_string($descriptor['stylesheet'] ?? null)
            && preg_match('~\Aplugins/[A-Za-z0-9_][A-Za-z0-9_-]*/(?:[A-Za-z0-9_-][A-Za-z0-9_.-]*/)*[A-Za-z0-9_-][A-Za-z0-9_.-]*\.css\z~', $descriptor['stylesheet']) === 1
            && is_array($descriptor['background'] ?? null)
            && self::isValidBackground($descriptor['background']['light'] ?? null)
            && self::isValidBackground($descriptor['background']['dark'] ?? null);
    }

    private static function isValidBackground(mixed $value): bool
    {
        return is_string($value)
            && preg_match(
                '~\A(?:#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{4}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})|(?:rgb|rgba|hsl|hsla|oklch|oklab|lab|lch|color)\([0-9a-z.,%\s/+\-]{1,48}\))\z~',
                $value
            ) === 1;
    }
}
