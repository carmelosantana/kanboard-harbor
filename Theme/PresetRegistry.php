<?php

namespace Kanboard\Plugin\Harbor\Theme;

use Kanboard\Core\Plugin\Hook;
use Psr\Log\LoggerInterface;

final class PresetRegistry
{
    private const DEFAULT_ID = 'newburgh';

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
        foreach ($hook->getListeners('harbor:presets') as $listener) {
            $result = is_callable($listener) ? $listener() : null;
            $descriptors = is_array($result) && array_is_list($result) ? $result : [$result];
            foreach ($descriptors as $descriptor) {
                if (!self::isValid($descriptor)) {
                    $message = 'Harbor skipped an invalid harbor:presets descriptor.';
                    if ($logger === null) {
                        error_log($message);
                    } else {
                        $logger->warning($message);
                    }
                    continue;
                }

                $registry->presets[$descriptor['id']] = $descriptor;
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

    private static function isValid(mixed $descriptor): bool
    {
        return is_array($descriptor)
            && is_string($descriptor['id'] ?? null)
            && preg_match('~\A[a-z][a-z0-9-]{1,31}\z~', $descriptor['id']) === 1
            && is_string($descriptor['label'] ?? null)
            && is_string($descriptor['stylesheet'] ?? null)
            && preg_match('~\Aplugins/[A-Za-z0-9_][A-Za-z0-9_-]*/(?:[A-Za-z0-9_-][A-Za-z0-9_.-]*/)*[A-Za-z0-9_-][A-Za-z0-9_.-]*\.css\z~', $descriptor['stylesheet']) === 1
            && is_array($descriptor['background'] ?? null)
            && self::isValidBackground($descriptor['background']['light'] ?? null)
            && self::isValidBackground($descriptor['background']['dark'] ?? null);
    }

    private static function isValidBackground(mixed $value): bool
    {
        return is_string($value) && trim($value) !== '' && strpbrk($value, ';<}') === false;
    }
}
