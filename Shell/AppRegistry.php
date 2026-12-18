<?php

namespace Kanboard\Plugin\Harbor\Shell;

use Kanboard\Core\Base;
use Throwable;

/**
 * The apps a signed-in user can open from the launcher and the command palette.
 *
 * Sources, in precedence order: core's own pages, kit:apps descriptors, then plain
 * links plugins still render into template:header:dropdown.
 */
class AppRegistry extends Base
{
    public const HOOK = 'kit:apps';
    public const SCOPES = ['user', 'admin'];

    private const DEFAULT_ICON = 'cube';
    private const DEFAULT_ORDER = 100;

    private ?array $descriptors = null;

    /**
     * @param list<array> $menuItems MenuItems::parse() output for template:header:dropdown
     * @return array{user: list<array>, admin: list<array>}
     */
    public function forUser(array $user, array $menuItems = []): array
    {
        $apps = [];
        $seen = [];
        $add = function (array $app) use (&$apps, &$seen): void {
            // One entry without a usable URL must never take the whole shell, and so every page, down with it.
            if (!is_string($app['url'] ?? null) || trim($app['url']) === '') {
                $this->logger->warning('Harbor skipped an app without a URL.', ['id' => $app['id'] ?? null]);
                return;
            }
            $key = self::urlKey($app['url']);
            if (isset($apps[$app['id']]) || isset($seen[$key])) {
                return;
            }
            $seen[$key] = true;
            $apps[$app['id']] = $app;
        };

        foreach ($this->coreApps($user) as $app) {
            $add($app);
        }
        foreach ($this->descriptors() as $descriptor) {
            if (!$this->can($descriptor, $user)) {
                continue;
            }
            $url = $this->url($descriptor['route']);
            if ($url !== null) {
                unset($descriptor['can'], $descriptor['route']);
                $add($descriptor + ['url' => $url, 'iconHtml' => null]);
            }
        }
        foreach ($menuItems as $item) {
            if (!$item['link']) {
                continue;
            }
            $add([
                'id' => 'menu.' . trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($item['label'])) ?? '', '-'),
                'label' => $item['label'],
                'icon' => $item['icon'] ?? ($item['iconHtml'] === null ? self::DEFAULT_ICON : null),
                'iconHtml' => $item['iconHtml'],
                'url' => $item['url'],
                'scope' => 'user',
                'order' => self::DEFAULT_ORDER,
                'keywords' => [],
            ]);
        }

        $groups = ['user' => [], 'admin' => []];
        foreach ($apps as $app) {
            $groups[$app['scope']][] = $app;
        }
        foreach ($groups as &$group) {
            usort($group, static fn (array $a, array $b): int =>
                ($a['order'] <=> $b['order']) ?: strcasecmp($a['label'], $b['label'])
            );
        }

        return $groups;
    }

    /**
     * Menu items the launcher did not take: forms, toggles and script-bound entries.
     *
     * @param list<array> $menuItems
     */
    public static function menuExtras(array $menuItems): string
    {
        return implode("\n", array_column(
            array_filter($menuItems, static fn (array $item): bool => !$item['link']),
            'html'
        ));
    }

    private function coreApps(array $user): array
    {
        $userId = (int) ($user['id'] ?? 0);
        $apps = [
            ['harbor.dashboard', t('Dashboard'), 'tachometer', ['DashboardController', 'show', 'user_id' => $userId], 'user', 10, ['home']],
            ['harbor.projects', t('Projects'), 'folder', ['ProjectListController', 'show'], 'user', 20, ['boards']],
        ];
        if ($this->helper->user->hasAccess('UserListController', 'show')) {
            array_push(
                $apps,
                ['harbor.users', t('Users'), 'user', ['UserListController', 'show'], 'admin', 10, ['people', 'accounts']],
                ['harbor.groups', t('Groups'), 'group', ['GroupListController', 'index'], 'admin', 20, ['teams']],
                ['harbor.plugins', t('Plugins'), 'cubes', ['PluginController', 'show'], 'admin', 30, ['extensions']],
                ['harbor.settings', t('Settings'), 'cog', ['ConfigController', 'index'], 'admin', 40, ['configuration', 'preferences']],
            );
        }

        return array_map(fn (array $app): array => [
            'id' => $app[0],
            'label' => $app[1],
            'icon' => $app[2],
            'iconHtml' => null,
            'url' => $this->url($app[3]),
            'scope' => $app[4],
            'order' => $app[5],
            'keywords' => $app[6],
        ], $apps);
    }

    private function descriptors(): array
    {
        if ($this->descriptors !== null) {
            return $this->descriptors;
        }

        $this->descriptors = [];
        foreach ($this->hook->getListeners(self::HOOK) as $listener) {
            try {
                $entries = $listener();
            } catch (Throwable $exception) {
                $this->logger->warning('Harbor skipped a kit:apps listener.', ['exception' => $exception]);
                continue;
            }
            foreach (is_array($entries) ? $entries : [] as $entry) {
                $descriptor = $this->normalize($entry);
                if ($descriptor === null) {
                    $this->logger->warning('Harbor rejected a kit:apps descriptor.', [
                        'id' => is_array($entry) && is_string($entry['id'] ?? null) ? $entry['id'] : null,
                    ]);
                    continue;
                }
                $this->descriptors[$descriptor['id']] ??= $descriptor;
            }
        }

        return $this->descriptors;
    }

    private function normalize(mixed $entry): ?array
    {
        if (!is_array($entry)) {
            return null;
        }
        $id = $entry['id'] ?? null;
        $label = $entry['label'] ?? null;
        $icon = $entry['icon'] ?? self::DEFAULT_ICON;
        $route = $entry['route'] ?? null;
        $scope = $entry['scope'] ?? 'user';
        $order = $entry['order'] ?? self::DEFAULT_ORDER;
        $keywords = $entry['keywords'] ?? [];
        $can = $entry['can'] ?? null;

        $valid = is_string($id) && preg_match('/\A[a-z0-9]+(?:[._-][a-z0-9]+)+\z/', $id)
            && is_string($label) && trim($label) !== ''
            && is_string($icon) && preg_match('/\A[a-z0-9-]+\z/', $icon)
            && (is_array($route) || (is_string($route) && preg_match('~\A(?:/(?!/)|\?|https?://)~', $route)))
            && in_array($scope, self::SCOPES, true)
            && is_int($order)
            && is_array($keywords) && array_filter($keywords, 'is_string') === $keywords
            && ($can === null || is_callable($can));

        return $valid ? [
            'id' => $id,
            'label' => trim($label),
            'icon' => $icon,
            'route' => $route,
            'scope' => $scope,
            'order' => $order,
            'keywords' => array_values($keywords),
            'can' => $can,
        ] : null;
    }

    private function can(array $descriptor, array $user): bool
    {
        if ($descriptor['can'] === null) {
            return true;
        }
        try {
            return $descriptor['can']($user) === true;
        } catch (Throwable $exception) {
            $this->logger->warning('Harbor hid kit:apps entry ' . $descriptor['id'] . '.', ['exception' => $exception]);
            return false;
        }
    }

    private function url(array|string $route): ?string
    {
        if (is_string($route)) {
            return $route;
        }

        $controller = $route['controller'] ?? $route[0] ?? null;
        $action = $route['action'] ?? $route[1] ?? null;
        if (!is_string($controller) || !is_string($action)) {
            return null;
        }
        $params = array_diff_key($route, [0 => true, 1 => true, 'controller' => true, 'action' => true]);
        if (is_array($params[2] ?? null)) {
            $params = $params[2] + array_diff_key($params, [2 => true]);
        }

        // Core's href() escapes query separators. Templates escape the whole attribute.
        $href = $this->helper->url->href($controller, $action, $params);

        return is_string($href) ? str_replace('&amp;', '&', $href) : null;
    }

    private static function urlKey(string $url): string
    {
        $url = str_replace('&amp;', '&', $url);
        $query = [];
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $query = array_intersect_key($query, ['controller' => true, 'action' => true, 'plugin' => true]);
        ksort($query);

        return rtrim((string) parse_url($url, PHP_URL_PATH), '/') . '?' . http_build_query($query);
    }
}
