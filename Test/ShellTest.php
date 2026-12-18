<?php

use Kanboard\Plugin\Harbor\Plugin;
use Kanboard\Plugin\Harbor\Shell\AppRegistry;
use Kanboard\Plugin\Harbor\Shell\Icon;
use Kanboard\Plugin\Harbor\Shell\MenuItems;
use Kanboard\Plugin\Harbor\Shell\ProjectTabs;
use KanboardTests\units\Base;

class ShellTest extends Base
{
    private const MENU = <<<'HTML'
        <li><a href="/kensho" class="" title=""><i class="fa fa-fw fa-compass" aria-hidden="true"></i>Kensho</a></li>
        <li><a href="/street-deal">Street Deal</a></li>
        <li><a href="/?controller=PresenceSettingsController&amp;action=toggle&amp;plugin=Presence&amp;csrf_token=abc"><i class="fa fa-fw fa-circle"></i>Appear offline</a></li>
        <li data-pwa-install hidden><a href="#pwa-ios-howto" aria-haspopup="dialog"><i class="fa fa-fw fa-download"></i> Install app</a></li>
        <li class="steward-dropdown-item"><form method="post" action="/steward/back"><button type="submit">Switch back</button></form></li>
        <li><a href="/zines"><svg class="x" width="16" height="16" style="margin:1px" onload="alert(1)"><script>alert(1)</script><rect x="1" y="3"/></svg> Zines</a></li>
        HTML;

    public function testMenuItemsSeparatePlainLinksFromEverythingElse(): void
    {
        $items = MenuItems::parse(self::MENU);

        $this->assertSame(
            ['Kensho', 'Street Deal', 'Appear offline', 'Install app', 'Switch back', 'Zines'],
            array_column($items, 'label')
        );
        $this->assertSame([true, true, false, false, false, true], array_column($items, 'link'));
        $this->assertSame('/kensho', $items[0]['url']);
        $this->assertSame('compass', $items[0]['icon']);
        $this->assertNull($items[1]['icon']);
        // A token-carrying toggle, a script-bound entry and a form keep their own markup.
        $this->assertStringContainsString('csrf_token=abc', $items[2]['html']);
        $this->assertStringContainsString('data-pwa-install', $items[3]['html']);
        $this->assertStringContainsString('<form method="post"', $items[4]['html']);
        $this->assertSame([], MenuItems::parse("  \n"));
    }

    public function testInlineSvgIconsAreKeptWithoutActiveContentOrSizing(): void
    {
        $svg = MenuItems::parse(self::MENU)[5]['iconHtml'];

        $this->assertStringStartsWith('<svg', $svg);
        $this->assertStringContainsString('<rect', $svg);
        $this->assertStringContainsString('aria-hidden="true"', $svg);
        foreach (['<script', 'onload', 'style=', 'width=', 'class='] as $removed) {
            $this->assertStringNotContainsString($removed, $svg);
        }
        $this->assertSame($svg, Icon::html(null, $svg));
        $this->assertSame('<i class="fa fa-fw fa-cube" aria-hidden="true"></i>', Icon::html('"><script>'));
    }

    public function testRegistryListsCoreAppsThenDescriptorsThenAdoptedLinks(): void
    {
        $this->signIn();
        $this->container['hook']->on(AppRegistry::HOOK, static fn (): array => [
            ['id' => 'fixture.zeta', 'label' => 'Zeta', 'icon' => 'bolt', 'route' => ['FixtureController', 'show', 'plugin' => 'Fixture']],
            ['id' => 'fixture.first', 'label' => 'First', 'route' => '/fixture/first', 'order' => 5, 'keywords' => ['one']],
            ['id' => 'fixture.admin', 'label' => 'Audit', 'route' => '/fixture/audit', 'scope' => 'admin'],
            ['id' => 'fixture.hidden', 'label' => 'Hidden', 'route' => '/fixture/hidden', 'can' => static fn (array $user): bool => false],
            ['id' => 'fixture.throws', 'label' => 'Throws', 'route' => '/fixture/throws', 'can' => static fn () => throw new RuntimeException('no')],
            // Covered by the descriptor above: same page as the adopted Kensho link below.
            ['id' => 'fixture.kensho', 'label' => 'Kensho', 'icon' => 'compass', 'route' => '/kensho', 'keywords' => ['goals']],
        ]);

        $apps = (new AppRegistry($this->container))->forUser(
            $this->container['userSession']->getAll(),
            MenuItems::parse(self::MENU)
        );

        $this->assertSame(
            ['fixture.first', 'harbor.dashboard', 'harbor.projects', 'fixture.kensho', 'menu.street-deal', 'fixture.zeta', 'menu.zines'],
            array_column($apps['user'], 'id')
        );
        $this->assertSame(
            ['harbor.users', 'harbor.groups', 'harbor.plugins', 'harbor.settings', 'fixture.admin'],
            array_column($apps['admin'], 'id')
        );
        $byId = array_column($apps['user'], null, 'id');
        $this->assertSame(['goals'], $byId['fixture.kensho']['keywords']);
        $this->assertSame('cube', $byId['menu.street-deal']['icon']);
        $this->assertNull($byId['menu.zines']['icon']);
        $this->assertStringStartsWith('<svg', $byId['menu.zines']['iconHtml']);
        $this->assertStringContainsString('controller=FixtureController', $byId['fixture.zeta']['url']);
        $this->assertStringNotContainsString('&amp;', $byId['fixture.zeta']['url']);
        $this->assertStringContainsString('Appear offline', AppRegistry::menuExtras(MenuItems::parse(self::MENU)));
        $this->assertStringNotContainsString('Kensho', AppRegistry::menuExtras(MenuItems::parse(self::MENU)));
    }

    public function testRegistryRejectsMalformedDescriptorsAndKeepsTheFirstId(): void
    {
        $this->signIn();
        $valid = ['id' => 'fixture.app', 'label' => 'App', 'route' => '/fixture/app'];
        $this->container['hook']->on(AppRegistry::HOOK, static fn (): array => [
            $valid,
            ['label' => 'Second'] + $valid,
            ['id' => 'NoDots'] + $valid,
            ['label' => ' '] + ['id' => 'fixture.blank'] + $valid,
            ['icon' => 'fa fa-x"'] + ['id' => 'fixture.icon'] + $valid,
            ['route' => '//evil.example/x'] + ['id' => 'fixture.scheme'] + $valid,
            ['route' => 'javascript:alert(1)'] + ['id' => 'fixture.js'] + $valid,
            ['scope' => 'project'] + ['id' => 'fixture.scope'] + $valid,
            ['order' => '1'] + ['id' => 'fixture.order'] + $valid,
            ['keywords' => [1]] + ['id' => 'fixture.keywords'] + $valid,
            ['can' => 'not callable'] + ['id' => 'fixture.can'] + $valid,
            'not an array',
        ]);
        $this->container['hook']->on(AppRegistry::HOOK, static fn () => throw new RuntimeException('listener'));

        $apps = (new AppRegistry($this->container))->forUser($this->container['userSession']->getAll());
        $fixtures = array_values(array_filter($apps['user'], static fn (array $app): bool => str_starts_with($app['id'], 'fixture.')));

        $this->assertSame(['fixture.app'], array_column($fixtures, 'id'));
        $this->assertSame('App', $fixtures[0]['label']);
    }

    public function testAnAppWithoutAUrlIsSkippedAndLoggedInsteadOfFailingThePage(): void
    {
        // Seen once on a fresh stack: a core app came back without a URL and every page returned 500.
        $this->signIn();
        $this->container['helper']->register('url', HarborNullingUrlHelper::class);
        $logged = [];
        $this->container['logger'] = new class ($logged) extends \Psr\Log\AbstractLogger {
            public function __construct(private array &$logged) {}
            public function log($level, $message, array $context = []): void { $this->logged[] = [$level, (string) $message, $context]; }
        };
        $items = MenuItems::parse(self::MENU);
        $items[] = ['url' => null] + $items[1];

        $apps = (new AppRegistry($this->container))->forUser($this->container['userSession']->getAll(), $items);

        $this->assertSame(['harbor.users', 'harbor.groups', 'harbor.settings'], array_column($apps['admin'], 'id'));
        $this->assertContains('menu.street-deal', array_column($apps['user'], 'id'));
        foreach (array_merge($apps['user'], $apps['admin']) as $app) {
            $this->assertIsString($app['url']);
            $this->assertNotSame('', $app['url']);
        }
        $skipped = array_column(array_column(array_filter($logged, static fn (array $l): bool => $l[0] === 'warning'), 2), 'id');
        $this->assertContains('harbor.plugins', $skipped);
    }

    public function testMembersGetNoAdminApps(): void
    {
        $userId = $this->container['userModel']->create(['username' => 'member', 'password' => 'member-pass', 'role' => 'app-user']);
        $this->container['userSession']->initialize($this->container['userModel']->getById($userId));

        $apps = (new AppRegistry($this->container))->forUser($this->container['userSession']->getAll());

        $this->assertSame([], $apps['admin']);
        $this->assertSame(['harbor.dashboard', 'harbor.projects'], array_column($apps['user'], 'id'));
    }

    public function testProjectTabsKeepCoreOrderSortToolsAndLeaveLauncherAppsOut(): void
    {
        $html = '<ul class="views">'
            . '<li><a href="/project/7/calendar" class="view-calendar"><i class="fa fa-fw fa-calendar"></i>Calendar</a></li>'
            . '<li><a href="/list/7" class="view-listing" title="Keyboard shortcut: &quot;v l&quot;"><i class="fa fa-fw fa-list"></i>List</a></li>'
            . '<li class="active"><a href="/board/7" class="view-board"><i class="fa fa-fw fa-th"></i>Board</a></li>'
            . '<li><a href="/?controller=Bigboard&amp;action=index&amp;plugin=Bigboard"><i class="fa fa-fw fa-th-large"></i>BigBoard</a></li>'
            . '<li><a href="/?controller=Other&amp;action=index&amp;plugin=Other">Elsewhere</a></li>'
            . '<li><a href="/project/7/overview" class="view-overview"><i class="fa fa-fw fa-eye"></i>Overview</a></li>'
            . '<li><a href="/?controller=ChatController&amp;action=show&amp;project_id=7"><i class="fa fa-fw fa-comments"></i>chat</a></li>'
            . '</ul>';

        $tabs = ProjectTabs::split($html, 7, static fn (string $url): bool => str_contains($url, 'Bigboard'));

        $this->assertSame(['Overview', 'Board', 'List'], array_column($tabs['core'], 'label'));
        $this->assertSame([false, true, false], array_column($tabs['core'], 'active'));
        // A link that leaves the project stays unless the launcher already offers it.
        $this->assertSame(['Calendar', 'chat', 'Elsewhere'], array_column($tabs['tools'], 'label'));
        $this->assertSame('Keyboard shortcut: "v l"', $tabs['core'][2]['title']);
        $this->assertNull(ProjectTabs::split('<div>no list</div>', 7, static fn (): bool => false));
    }

    public function testHeaderOffersTheLauncherAndAUserMenuWithoutApps(): void
    {
        $this->signIn();
        $this->container['route']->enable();
        (new Plugin($this->container))->initialize();
        $this->container['template']->hook->attach('template:header:dropdown', 'Harbor:../Test/fixtures/shell-menu');

        $html = $this->container['template']->render('header', ['title' => 'Dashboard']);
        $document = new DOMDocument();
        $document->loadHTML('<?xml encoding="utf-8"?>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $text = static fn (string $query): array => array_map(
            static fn (DOMNode $node): string => trim(preg_replace('/\s+/', ' ', $node->textContent)),
            iterator_to_array($xpath->query($query))
        );

        $this->assertSame(1, $xpath->query('//header[@data-slot="app-header"]')->length);
        $this->assertSame(
            ['Dashboard', 'Projects', 'Inbox', 'Fixture app', 'Users', 'Groups', 'Plugins', 'Settings'],
            $text('//div[@data-slot="launcher"]//a[@data-app]')
        );
        $this->assertSame(['Apps', 'Admin'], $text('//div[@data-slot="launcher"]/section/h2'));
        $menu = $text('//div[@data-slot="user-menu"]/ul/li');
        $this->assertSame(['My profile', 'Fixture toggle', 'Documentation', 'Logout'], $menu);
        $this->assertSame(1, $xpath->query('//button[@popovertarget="harbor-launcher"][@aria-label="Apps"]')->length);
        $this->assertSame(1, $xpath->query('//button[@popovertarget="harbor-user-menu"]')->length);
        $this->assertSame(0, $xpath->query('//*[contains(@class, "dropdown-menu-link-icon")]//*[contains(@class, "avatar")]')->length);
    }

    public function testViewSwitcherIsRenderedInOneShapeWithAnOverflowMenu(): void
    {
        $this->signIn();
        $this->container['route']->enable();
        $projectId = $this->container['projectModel']->create(['name' => 'Shell']);
        (new Plugin($this->container))->initialize();
        $hook = $this->container['template']->hook;
        $hook->attach('template:project-header:view-switcher', 'Harbor:../Test/fixtures/shell-tab');

        $html = $this->container['template']->render('project_header/views', [
            'project' => ['id' => $projectId],
            'filters' => ['search' => 'status:open'],
        ]);

        $this->assertSame(1, preg_match_all('~<ul class="views" data-slot="project-tabs">~', $html));
        preg_match_all('~<li[^>]*><a [^>]*><i class="fa fa-fw fa-([a-z-]+)" aria-hidden="true"></i><span>([^<]+)</span></a></li>~', $html, $tabs);
        $this->assertSame(['Overview', 'Board', 'List', 'Alpha tool', 'Zulu tool'], $tabs[2]);
        $this->assertSame(['eye', 'th', 'list', 'flask', 'circle-o'], $tabs[1]);
        $this->assertSame(2, substr_count($html, ' data-tab-tool>'));
        $this->assertStringContainsString('<li data-slot="tabs-more" hidden>', $html);
        $this->assertStringContainsString('id="harbor-tabs-more" popover', $html);
        $this->assertStringContainsString('class="view-board"', $html);
    }

    public function testDashboardSidebarKeepsCoreSectionsAndDropsLauncherApps(): void
    {
        $this->signIn();
        $this->container['route']->enable();
        (new Plugin($this->container))->initialize();
        $hook = $this->container['template']->hook;
        $hook->attach('template:dashboard:sidebar', 'Harbor:../Test/fixtures/shell-menu');

        $html = $this->container['template']->render('dashboard/sidebar', ['user' => $this->container['userSession']->getAll()]);

        foreach (['Overview', 'My projects', 'My tasks', 'My subtasks', 'Fixture toggle'] as $kept) {
            $this->assertStringContainsString($kept, $html);
        }
        $this->assertStringNotContainsString('Fixture app', $html);
        $this->assertStringNotContainsString('Inbox', $html);
    }

    public function testSettingsSidebarGroupsCorePagesThenPluginPagesByName(): void
    {
        $this->signIn();
        $this->container['route']->enable();
        (new Plugin($this->container))->initialize();
        $this->container['template']->hook->attach('template:config:sidebar', 'Harbor:../Test/fixtures/shell-settings');

        $html = $this->container['template']->render('config/sidebar');

        $this->assertStringContainsString('data-slot="settings-nav"', $html);
        // The filter needs the script, so it is hidden until the script shows it.
        $this->assertMatchesRegularExpression('/<input type="search" data-nav-filter hidden\b/', $html);
        $position = static fn (string $needle): int => strpos($html, $needle) ?: PHP_INT_MAX;
        $order = ['<h2>Kanboard</h2>', 'About', 'API', '<h2>Plugins</h2>', 'Alpha log', '>Alpha<', 'Sources', 'Run log', 'Harbor · Appearance', 'Zed'];
        $positions = array_map($position, $order);
        $sorted = $positions;
        sort($sorted);
        // A plugin's own pages keep the order it gave them (Alpha log before Alpha, Sources before Run log).
        $this->assertSame($sorted, $positions, $html);
        $this->assertNotContains(PHP_INT_MAX, $positions);
    }

    public function testShellListsEverySettingsPageForAdministratorsOnly(): void
    {
        $this->signIn();
        $this->container['route']->enable();
        (new Plugin($this->container))->initialize();
        $this->container['template']->hook->attach('template:config:sidebar', 'Harbor:../Test/fixtures/shell-settings');

        $pages = $this->container['harborShell']->settings();
        $labels = array_column($pages, 'label');

        $this->assertSame('About', $labels[0]);
        foreach (['Webhooks', 'Zed', 'Fixture · Sources', 'Fixture · Run log', 'Alpha', 'Harbor · Style guide'] as $label) {
            $this->assertContains($label, $labels);
        }
        $this->assertSame('/fixture/log', $pages[array_search('Fixture · Run log', $labels, true)]['url']);

    }

    public function testMembersGetNoSettingsPages(): void
    {
        $this->assertSame(2, $this->container['userModel']->create(['username' => 'member', 'password' => 'secret123']));
        $this->container['userSession']->initialize($this->container['userModel']->getById(2));
        $this->container['route']->enable();
        (new Plugin($this->container))->initialize();

        $this->assertSame([], $this->container['harborShell']->settings());
    }

    private function signIn(): void
    {
        $this->container['userSession']->initialize($this->container['userModel']->getById(1));
    }
}

/** A url helper that resolves no URL for the Plugins page, as one fresh stack once did for a core app. */
class HarborNullingUrlHelper extends \Kanboard\Helper\UrlHelper
{
    public function href($controller, $action, array $params = array(), $csrf = false, $anchor = '', $absolute = false)
    {
        return $controller === 'PluginController' ? null : parent::href($controller, $action, $params, $csrf, $anchor, $absolute);
    }
}
