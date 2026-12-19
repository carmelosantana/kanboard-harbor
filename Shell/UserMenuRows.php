<?php

namespace Kanboard\Plugin\Harbor\Shell;

use Kanboard\Core\Plugin\Hook;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Rows plugins add to the user menu through harbor:user-menu:rows, drawn as segmented controls under Theme,
 * Density and Single-key shortcuts. Each option posts the menu's form (CSRF token and return_to) to
 * controller/action with plugin and mode in the URL. A listener returns one row, a list of rows or null.
 */
final class UserMenuRows
{
    private const HOOK = 'harbor:user-menu:rows';
    private const WARNING = 'Harbor skipped an invalid harbor:user-menu:rows entry.';
    private const NAME = '~\A[A-Za-z][A-Za-z0-9]{0,63}\z~';
    private const MODE = '~\A[a-z0-9][a-z0-9-]{0,31}\z~';

    private function __construct(private array $rows)
    {
    }

    public static function fromHook(Hook $hook, ?LoggerInterface $logger = null): self
    {
        $rows = [];
        foreach ($hook->getListeners(self::HOOK) as $index => $listener) {
            try {
                $result = $listener();
            } catch (Throwable) {
                self::warn($logger, ['listener' => $index]);
                continue;
            }
            if ($result === null) {
                continue;
            }

            $entries = is_array($result) && array_is_list($result) ? $result : [$result];
            foreach ($entries as $entry) {
                if (!self::isValid($entry)) {
                    self::warn($logger, ['listener' => $index]);
                    continue;
                }
                $rows[] = [
                    'label' => $entry['label'],
                    'plugin' => $entry['plugin'],
                    'controller' => $entry['controller'],
                    'action' => $entry['action'],
                    'current' => $entry['current'],
                    'options' => $entry['options'],
                ];
            }
        }

        return new self($rows);
    }

    /** @return list<array{label: string, plugin: string, controller: string, action: string, current: string, options: array<string, string>}> */
    public function all(): array
    {
        return $this->rows;
    }

    private static function isValid(mixed $entry): bool
    {
        if (!is_array($entry) || !self::isLabel($entry['label'] ?? null) || !is_string($entry['current'] ?? null)) {
            return false;
        }
        foreach (['plugin', 'controller', 'action'] as $key) {
            if (!is_string($entry[$key] ?? null) || preg_match(self::NAME, $entry[$key]) !== 1) {
                return false;
            }
        }
        $options = $entry['options'] ?? null;
        if (!is_array($options) || $options === [] || count($options) > 4) {
            return false;
        }
        foreach ($options as $mode => $label) {
            if (preg_match(self::MODE, (string) $mode) !== 1 || !self::isLabel($label)) {
                return false;
            }
        }

        return true;
    }

    private static function isLabel(mixed $label): bool
    {
        return is_string($label)
            && trim($label) !== ''
            && mb_check_encoding($label, 'UTF-8')
            && preg_match('~\p{C}~u', $label) === 0
            && mb_strlen($label, 'UTF-8') <= 64;
    }

    private static function warn(?LoggerInterface $logger, array $context): void
    {
        if ($logger === null) {
            error_log(self::WARNING . ' ' . json_encode($context));
        } else {
            $logger->warning(self::WARNING, $context);
        }
    }
}
