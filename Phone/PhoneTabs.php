<?php

namespace Kanboard\Plugin\Harbor\Phone;

use Kanboard\Core\Plugin\Hook;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * A harbor:phone:tabs listener can return null when it has nothing to add.
 * Null returns are ignored without a warning.
 */
final class PhoneTabs
{
    public const CORE_IDS = ['dashboard', 'boards', 'search', 'new', 'me'];

    private const HOOK = 'harbor:phone:tabs';
    private const WARNING = 'Harbor skipped an invalid harbor:phone:tabs entry.';

    private function __construct(private array $tabs)
    {
    }

    public static function fromHook(Hook $hook, ?LoggerInterface $logger = null): self
    {
        $tabs = [];
        foreach ($hook->getListeners(self::HOOK) as $index => $listener) {
            try {
                $result = $listener();
            } catch (Throwable) {
                self::warn($logger, ['listener' => $index, 'id' => null]);
                continue;
            }
            if ($result === null) {
                continue;
            }

            $entries = is_array($result) && array_is_list($result) ? $result : [$result];
            foreach ($entries as $entry) {
                if (!self::isValid($entry) || isset($tabs[$entry['id']])) {
                    $id = is_array($entry) ? ($entry['id'] ?? null) : null;
                    self::warn($logger, ['listener' => $index, 'id' => is_string($id) ? $id : null]);
                    continue;
                }

                $tabs[$entry['id']] = [
                    'id' => $entry['id'],
                    'label' => $entry['label'],
                    'icon' => $entry['icon'],
                    'url' => $entry['url'],
                    'order' => $entry['order'],
                ];
            }
        }

        usort($tabs, static fn (array $a, array $b): int => ($a['order'] <=> $b['order']) ?: strcmp($a['id'], $b['id']));

        return new self($tabs);
    }

    /** @return list<array{id: string, label: string, icon: string, url: string, order: int}> */
    public function all(): array
    {
        return $this->tabs;
    }

    private static function isValid(mixed $entry): bool
    {
        return is_array($entry)
            && is_string($entry['id'] ?? null)
            && preg_match('~\A[a-z][a-z0-9-]{1,31}\z~', $entry['id']) === 1
            && !in_array($entry['id'], self::CORE_IDS, true)
            && is_string($entry['label'] ?? null)
            && trim($entry['label']) !== ''
            && mb_check_encoding($entry['label'], 'UTF-8')
            && preg_match('~\p{C}~u', $entry['label']) === 0
            && mb_strlen($entry['label'], 'UTF-8') <= 64
            && is_string($entry['icon'] ?? null)
            && preg_match('~\A[a-z0-9-]{1,32}\z~', $entry['icon']) === 1
            && is_int($entry['order'] ?? null)
            && self::isLocalUrl($entry['url'] ?? null);
    }

    private static function isLocalUrl(mixed $url): bool
    {
        // Browsers normalize backslashes and remove tabs and newlines when parsing URLs.
        return is_string($url)
            && strlen($url) <= 2048
            && (str_starts_with($url, '?')
                || (str_starts_with($url, '/')
                    && !str_starts_with($url, '//')
                    && !str_starts_with($url, '/\\')
                    && strpbrk($url, "\t\r\n") === false));
    }

    private static function warn(?LoggerInterface $logger, array $context): void
    {
        if ($logger === null) {
            error_log(self::WARNING . ' ' . json_encode($context, JSON_INVALID_UTF8_SUBSTITUTE));
        } else {
            $logger->warning(self::WARNING, $context);
        }
    }
}
