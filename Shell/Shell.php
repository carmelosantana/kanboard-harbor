<?php

namespace Kanboard\Plugin\Harbor\Shell;

use Kanboard\Core\Base;
use Throwable;

/**
 * Request-scoped shell state: what the launcher lists and what stays in the user menu.
 */
class Shell extends Base
{
    private ?array $launcher = null;
    private ?array $settings = null;

    /**
     * @return array{user: list<array>, admin: list<array>, extras: string, urls: array<string, true>}
     */
    public function launcher(): array
    {
        if ($this->launcher !== null) {
            return $this->launcher;
        }

        $user = $this->userSession->getAll();
        $menu = MenuItems::parse($this->renderHook('template:header:dropdown'));
        $sidebar = array_filter(
            MenuItems::parse($this->renderHook('template:dashboard:sidebar', ['user' => $user])),
            static fn (array $item): bool => $item['link']
        );
        $apps = $this->container['harborAppRegistry']->forUser($user, array_merge($menu, array_values($sidebar)));

        $urls = [];
        foreach (array_merge($apps['user'], $apps['admin']) as $app) {
            $urls[self::comparable($app['url'])] = true;
        }

        return $this->launcher = $apps + [
            'extras' => AppRegistry::menuExtras($menu),
            'urls' => $urls,
        ];
    }

    /**
     * Every settings page an administrator can open: core's, then the ones plugins add.
     *
     * @return list<array{label:string, url:string}>
     */
    public function settings(): array
    {
        if ($this->settings !== null) {
            return $this->settings;
        }
        if (!$this->helper->user->hasAccess('ConfigController', 'index')) {
            return $this->settings = [];
        }

        $core = [
            [t('About'), 'ConfigController', 'index'],
            [t('Application settings'), 'ConfigController', 'application'],
            [t('Email settings'), 'ConfigController', 'email'],
            [t('Project settings'), 'ConfigController', 'project'],
            [t('Board settings'), 'ConfigController', 'board'],
            [t('Tags management'), 'TagController', 'index'],
            [t('Link labels'), 'LinkController', 'show'],
            [t('Currency rates'), 'CurrencyController', 'show'],
            [t('Integrations'), 'ConfigController', 'integrations'],
            [t('Webhooks'), 'ConfigController', 'webhook'],
            [t('API'), 'ConfigController', 'api'],
        ];
        $pages = array_map(fn (array $page): array => [
            'label' => $page[0],
            'url' => $this->helper->url->to($page[1], $page[2]),
        ], $core);

        return $this->settings = array_merge($pages, MenuItems::links($this->renderHook('template:config:sidebar')));
    }

    public function isApp(string $url): bool
    {
        return isset($this->launcher()['urls'][self::comparable($url)]);
    }

    private function renderHook(string $hook, array $variables = []): string
    {
        try {
            return $this->template->hook->render($hook, $variables);
        } catch (Throwable $exception) {
            $this->logger->warning('Harbor could not read ' . $hook . ' for the launcher.', ['exception' => $exception]);
            return '';
        }
    }

    private static function comparable(string $url): string
    {
        return html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
