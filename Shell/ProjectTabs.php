<?php

namespace Kanboard\Plugin\Harbor\Shell;

/**
 * Gives the project view switcher one markup shape and a stable order.
 *
 * Core's views come first, then plugin tabs by label. A tab that does not point
 * into the project and is already a launcher app is left to the launcher.
 */
final class ProjectTabs
{
    private const CORE = ['view-overview', 'view-board', 'view-listing'];

    /**
     * @param callable(string): bool $isApp
     * @return ?array{core: list<array>, tools: list<array>}
     */
    public static function split(string $viewsHtml, int $projectId, callable $isApp): ?array
    {
        if (!preg_match('~<ul\b[^>]*\bclass="[^"]*\bviews\b[^"]*"[^>]*>(.*)</ul>~s', $viewsHtml, $match)) {
            return null;
        }

        $core = [];
        $tools = [];
        foreach (MenuItems::parse($match[1]) as $item) {
            $classes = preg_split('/\s+/', $item['class']) ?: [];
            $position = array_search(true, array_map(
                static fn (string $class): bool => in_array($class, $classes, true),
                self::CORE
            ), true);
            if ($position !== false) {
                $core[$position] = $item;
                continue;
            }
            if ($item['link'] && !self::inProject($item['url'], $projectId) && $isApp($item['url'])) {
                continue;
            }
            $tools[] = $item;
        }
        ksort($core);
        usort($tools, static fn (array $a, array $b): int => strcasecmp($a['label'], $b['label']));

        return ['core' => array_values($core), 'tools' => $tools];
    }

    private static function inProject(string $url, int $projectId): bool
    {
        $url = html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $query = [];
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        if ((string) ($query['project_id'] ?? '') === (string) $projectId) {
            return true;
        }

        return in_array((string) $projectId, explode('/', (string) parse_url($url, PHP_URL_PATH)), true);
    }
}
