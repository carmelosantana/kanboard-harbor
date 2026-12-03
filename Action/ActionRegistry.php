<?php

namespace Kanboard\Plugin\Harbor\Action;

use Kanboard\Core\Base;
use Throwable;

/**
 * Collects action descriptors from the kit:actions hook.
 *
 * Every action route must call execute() and reject a null result, or run the
 * same descriptor's can callback itself before performing the action.
 */
class ActionRegistry extends Base
{
    public const RESERVED_KEYS = ['/', '?', 'b', 'n', 'f', 'r', 'v'];

    private const HOOK = 'kit:actions';

    private const CONDITION = '/\A([a-zA-Z_][a-zA-Z0-9_]*)\s*(==|!=)\s*([a-zA-Z0-9_.-]+)\z/';
    private const CONTEXT_PARAMS = ['subtask_id' => true, 'task_id' => true, 'project_id' => true];

    private ?array $descriptors = null;

    public function forSlot(string $slot, array $entity, array $user): array
    {
        $actions = [];
        foreach ($this->descriptors() as $descriptor) {
            if ($descriptor['slot'] !== $slot) {
                continue;
            }

            if (!$this->can($descriptor, $entity, $user)) {
                continue;
            }

            $conditions = $descriptor['conditions'];
            unset($descriptor['conditions']);
            $descriptor['disabled'] = !$this->matchesWhen($conditions, $entity);
            if (isset($descriptor['states_from'])) {
                $descriptor['states'] = array_values(array_filter(
                    array_keys($descriptor['states_from']),
                    fn (string $state): bool => $this->matchesWhen(
                        $conditions,
                        ['state' => $state, 'status' => $state] + $entity
                    )
                ));
            }
            $descriptor['route'] = $this->fillRoute($descriptor['route'], $entity);
            $actions[] = $descriptor;
        }

        return $actions;
    }

    public function forDock(array $user): array
    {
        $actions = $this->forSlot('dock', [], $user);
        usort($actions, static fn (array $a, array $b): int =>
            ($a['order'] <=> $b['order']) ?: strcasecmp($a['label'], $b['label'])
        );

        return $this->withoutDuplicateDockKeys($actions, warn: true);
    }

    private function withoutDuplicateDockKeys(array $actions, bool $warn): array
    {
        $used = [];
        foreach ($actions as $index => $action) {
            $key = $action['key'];
            if ($action['slot'] !== 'dock' || $key === null) {
                continue;
            }

            if (isset($used[$key])) {
                $actions[$index]['key'] = null;
                if ($warn) {
                    $this->logger->warning('Harbor dropped dock key for ' . $action['id'] . '.');
                }
            }
            $used[$key] = true;
        }

        return $actions;
    }

    /** @return list<array> Valid descriptors with registered shortcut keys. */
    public function withKeys(): array
    {
        // The shortcut reference shows registered keys in registration order.
        return array_values(array_filter(
            $this->withoutDuplicateDockKeys($this->descriptors(), warn: false),
            static fn (array $entry): bool => $entry['key'] !== null
        ));
    }

    public function execute(string $id, array $entity, array $user): array|string|null
    {
        $descriptor = $this->descriptors()[$id] ?? null;
        if ($descriptor === null || !$this->can($descriptor, $entity, $user)) {
            return null;
        }

        return $this->fillRoute($descriptor['route'], $entity);
    }

    private function fillRoute(array|string $route, array $entity): array|string
    {
        return is_array($route) ? array_replace($route, array_intersect_key($entity, self::CONTEXT_PARAMS)) : $route;
    }

    private function can(array $descriptor, array $entity, array $user): bool
    {
        try {
            return $descriptor['can']($entity, $user) === true;
        } catch (Throwable $exception) {
            $this->logger->warning('Harbor denied kit:actions permission for ' . $descriptor['id'] . '.', [
                'exception' => $exception,
            ]);
            return false;
        }
    }

    private function parseWhen(string $when): ?array
    {
        $conditions = [];
        if (trim($when) !== '') {
            foreach (preg_split('/\s+and\s+/', trim($when)) as $condition) {
                if (!preg_match(self::CONDITION, trim($condition), $parts)) {
                    return null;
                }
                $conditions[] = array_slice($parts, 1);
            }
        }

        return $conditions;
    }

    private function matchesWhen(array $conditions, array $entity): bool
    {
        foreach ($conditions as [$field, $operator, $expected]) {
            $actual = $entity[$field] ?? null;
            if (!is_scalar($actual)) {
                return false;
            }

            $equal = (string) $actual === $expected;
            if ($equal !== ($operator === '==')) {
                return false;
            }
        }

        return true;
    }

    private function descriptors(): array
    {
        if ($this->descriptors !== null) {
            return $this->descriptors;
        }

        $descriptors = [];
        foreach ($this->hook->getListeners(self::HOOK) as $listenerIndex => $listener) {
            try {
                $entries = is_callable($listener) ? $listener() : null;
            } catch (Throwable $exception) {
                $this->logger->warning('Harbor skipped a kit:actions listener.', [
                    'listener' => $listenerIndex,
                    'exception' => $exception,
                ]);
                continue;
            }
            if (!is_array($entries)) {
                $this->logRejection($listenerIndex, 'result');
                continue;
            }

            foreach ($entries as $entryIndex => $entry) {
                if (!$this->isDescriptor($entry) || isset($descriptors[$entry['id']])
                    || ($conditions = $this->parseWhen($entry['when'])) === null) {
                    $this->logRejection($listenerIndex, $entryIndex);
                    continue;
                }
                if ($entry['slot'] === 'dock') {
                    $problem = $this->dockProblem($entry);
                    if ($problem !== null) {
                        $this->logRejection($listenerIndex, $entryIndex, ['reason' => $problem]);
                        continue;
                    }
                    $entry += ['order' => 100, 'phone' => true];
                    $key = $entry['key'];
                    if ($key !== null && (preg_match('/\A[\p{L}\p{M}\p{N}\p{P}\p{S}\p{Zs}]\z/u', $key) !== 1
                        || in_array($key, self::RESERVED_KEYS, true))) {
                        $entry['key'] = null;
                        $this->logger->warning('Harbor dropped dock key for ' . $entry['id'] . '.');
                    }
                }
                $entry['conditions'] = $conditions;
                $descriptors[$entry['id']] = $entry;
            }
        }

        return $this->descriptors = $descriptors;
    }

    private function dockProblem(array $entry): ?string
    {
        return match (true) {
            !is_string($entry['icon'] ?? null) || trim($entry['icon']) === '' => 'Dock actions require an icon.',
            $entry['when'] !== '' => 'Dock actions cannot have a when condition.',
            $entry['risk'] === 'consequential' => 'Dock actions cannot be consequential.',
            $entry['stepUp'] => 'Dock actions cannot require step-up authentication.',
            array_key_exists('order', $entry) && !is_int($entry['order']) => 'Dock order must be an integer.',
            array_key_exists('phone', $entry) && !is_bool($entry['phone']) => 'Dock phone must be a boolean.',
            is_string($entry['route']) && !$this->isDockRoute($entry['route'])
                => 'Dock route must be a route array, an origin-relative path, or an absolute HTTP(S) URL.',
            array_key_exists('panel', $entry) && !is_array($entry['panel'])
                && (!is_string($entry['panel']) || preg_match('~^/(?!/)~', $entry['panel']) !== 1)
                => 'Dock panel must be a route array or an origin-relative path.',
            default => null,
        };
    }

    private function isDockRoute(string $route): bool
    {
        if (preg_match('~[\x00-\x20\\\\]~', $route) !== 0) {
            return false;
        }

        return preg_match('~\A/(?!/)~', $route) === 1
            || (preg_match('~\Ahttps?://~i', $route) === 1 && is_string(parse_url($route, PHP_URL_HOST)));
    }

    private function isDescriptor(mixed $entry): bool
    {
        return is_array($entry)
            && is_string($entry['id'] ?? null)
            && preg_match('/\A[a-z][a-z0-9]*(\.[a-z0-9-]+)+\z/', $entry['id']) === 1
            && is_string($entry['label'] ?? null)
            && is_string($entry['slot'] ?? null)
            && array_key_exists('key', $entry)
            && ($entry['key'] === null || is_string($entry['key']))
            && is_string($entry['when'] ?? null)
            && (!array_key_exists('states_from', $entry) || is_array($entry['states_from']))
            && (is_array($entry['route'] ?? null) || is_string($entry['route'] ?? null))
            && in_array($entry['risk'] ?? null, ['read', 'reversible', 'consequential'], true)
            && is_bool($entry['stepUp'] ?? null)
            && is_callable($entry['can'] ?? null);
    }

    private function logRejection(int $listener, int|string $entry, array $context = []): void
    {
        $this->logger->warning('Harbor dropped an invalid or duplicate kit:actions descriptor.', [
            'listener' => $listener,
            'entry' => $entry,
        ] + $context);
    }
}
