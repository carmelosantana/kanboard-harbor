<?php

require_once 'tests/units/Base.php';

use Kanboard\Core\Http\Router;
use Kanboard\Core\Security\AuthenticationManager;
use Kanboard\Core\Translator;
use Kanboard\Event\AuthSuccessEvent;
use Kanboard\Plugin\Harbor\Plugin;
use KanboardTests\units\Base;
use Symfony\Contracts\EventDispatcher\Event;

class DockTemplateTest extends Base
{
    private const DOCK = '//nav[@data-slot="dock"]';
    private const NAV_URL = '/fixture/nav?q=&quot;';

    public function testFirstDashboardLoadsSignedInAssetsAfterProxyLogin(): void
    {
        $this->initializeDock(signedIn: false);
        $hook = $this->container['hook'];
        $hook->on('kit:modules', static fn (): array => ['charts']);
        $this->dispatcher->dispatch(new Event(), 'app.bootstrap');
        $this->assertSame('', $this->renderDock());

        $this->container['userSession']->initialize($this->container['userModel']->getById(1));
        $this->dispatcher->dispatch(new AuthSuccessEvent('ReverseProxy'), AuthenticationManager::EVENT_SUCCESS);
        $this->assertStringContainsString('data-slot="dock"', $this->renderDock());
        foreach (['css', 'js'] as $type) {
            $assets = array_count_values(array_column($hook->getListeners('template:layout:' . $type), 'template'));
            $modules = ['charts', 'phone', 'float', 'shell'];
            if ($type === 'js') {
                $modules[] = 'dock';
            }
            foreach ($modules as $module) {
                $path = "plugins/Harbor/Assets/$type/kit-$module.$type";
                $this->assertSame(1, $assets[$path] ?? 0, $path);
            }
        }
    }

    public function testRendersDockForSignedInUser(): void
    {
        $this->initializeDock();

        $document = new DOMDocument();
        $document->loadHTML($this->renderDock(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $this->assertSame(1, $xpath->query(self::DOCK)->length);
        $this->assertSame(1, $xpath->query(self::DOCK . '[@aria-label="Quick actions"]')->length);

        $links = $xpath->query(self::DOCK . '//a[@data-dock-action]');
        $this->assertSame(2, $links->length);
        [$panel, $nav] = iterator_to_array($links);
        $this->assertSame('fixture.panel', $panel->getAttribute('data-dock-action'));
        $this->assertSame('Fixture panel', $panel->getAttribute('aria-label'));
        $this->assertSame('/fixture/panel', $panel->getAttribute('data-panel'));
        $this->assertSame('=', $panel->getAttribute('data-key'));
        $this->assertSame(
            $this->container['helper']->url->to('FixtureController', 'show', ['plugin' => 'Fixture']),
            $panel->getAttribute('href')
        );
        $this->assertSame(1, $xpath->query('.//i[@class="fa fa-calculator"]', $panel)->length);

        $this->assertSame('fixture.nav', $nav->getAttribute('data-dock-action'));
        $this->assertSame('Fixture "navigation"', $nav->getAttribute('aria-label'));
        $this->assertSame(self::NAV_URL, $nav->getAttribute('href'));
        $this->assertFalse($nav->hasAttribute('data-panel'));
        $this->assertFalse($nav->hasAttribute('data-key'));
        $this->assertSame(1, $xpath->query('.//i[@class="fa fa-hashtag"]', $nav)->length);

        $this->assertSame(1, $xpath->query(self::DOCK . '//button[@data-dock-collapse]')->length);
        $this->assertSame(1, $xpath->query(self::DOCK . '//button[@data-dock-collapse]'
            . '[@aria-expanded="true"][@aria-label="Collapse quick actions"]')->length);
        $this->assertContains('dock', $this->requestedModules());
    }

    public function testEscapesTranslatedLabelsOnce(): void
    {
        $this->initializeDock();
        $locales = Translator::$locales;
        try {
            Translator::$locales['Quick actions'] = "User's quick actions";
            Translator::$locales['Collapse quick actions'] = 'Collapse user&#039;s quick actions';
            $html = $this->renderDock();
        } finally {
            Translator::$locales = $locales;
        }

        $this->assertStringContainsString('aria-label="User&#039;s quick actions"', $html);
        $this->assertStringContainsString('aria-label="Collapse user&#039;s quick actions"', $html);
    }

    public function testRendersPositionalRouteAndArrayPanel(): void
    {
        $this->initializeDock(
            panelRoute: ['FixtureController', 'page', 'plugin' => 'DockFixture'],
            panel: ['FixtureController', 'panel', 'plugin' => 'DockFixture', 'project_id' => 42]
        );

        $document = new DOMDocument();
        $document->loadHTML($this->renderDock(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $link = $xpath->query(self::DOCK . '//a[@data-dock-action="fixture.panel"]')->item(0);
        $url = $this->container['helper']->url;
        $this->assertInstanceOf(DOMElement::class, $link);
        $this->assertSame($url->to('FixtureController', 'page', ['plugin' => 'DockFixture']), $link->getAttribute('href'));
        $this->assertSame(
            $url->to('FixtureController', 'panel', ['plugin' => 'DockFixture', 'project_id' => 42]),
            $link->getAttribute('data-panel')
        );
    }

    public function testRendersCoreStyleRouteWithAParamsArray(): void
    {
        // The shape core's href($controller, $action, $params) takes. It once became "2[plugin]=…".
        $this->initializeDock(
            panelRoute: ['FixtureController', 'page', ['plugin' => 'DockFixture']],
            panel: ['FixtureController', 'panel', ['plugin' => 'DockFixture', 'project_id' => 42]]
        );

        $document = new DOMDocument();
        $document->loadHTML($this->renderDock(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $link = $xpath->query(self::DOCK . '//a[@data-dock-action="fixture.panel"]')->item(0);
        $url = $this->container['helper']->url;
        $this->assertInstanceOf(DOMElement::class, $link);
        $this->assertSame($url->to('FixtureController', 'page', ['plugin' => 'DockFixture']), $link->getAttribute('href'));
        $this->assertSame(
            $url->to('FixtureController', 'panel', ['plugin' => 'DockFixture', 'project_id' => 42]),
            $link->getAttribute('data-panel')
        );
        $this->assertStringNotContainsString('%5B', $link->getAttribute('href'));
    }

    /** @dataProvider unavailableStates */
    public function testRendersNothingWithoutActionsOrSession(bool $signedIn, bool $registerActions, bool $allowed): void
    {
        $this->initializeDock(signedIn: $signedIn, registerActions: $registerActions, allowed: $allowed);

        $this->assertSame('', $this->renderDock());
        $this->assertNotContains('dock', $this->requestedModules());
    }

    public static function unavailableStates(): array
    {
        return [
            'no dock listener' => [true, false, true],
            'no session' => [false, true, true],
            'permission denied' => [true, true, false],
        ];
    }

    /** @dataProvider hiddenRoutes */
    public function testHiddenOnPublicAndExportRoutes(string $controller, string $action): void
    {
        $this->initializeDock($controller, $action);

        $this->assertSame('', $this->renderDock());
        $this->assertNotContains('dock', $this->requestedModules());
    }

    public static function hiddenRoutes(): array
    {
        return [
            'public board' => ['BoardViewController', 'readonly'],
            'public task' => ['TaskViewController', 'readonly'],
            'export form' => ['ExportController', 'tasks'],
            'export download' => ['ExportController', 'downloadTasks'],
            'login' => ['AuthController', 'login'],
            'two-factor' => ['TwoFactorController', 'code'],
        ];
    }

    private function initializeDock(
        string $controller = 'DashboardController',
        string $action = 'show',
        bool $signedIn = true,
        bool $registerActions = true,
        bool $allowed = true,
        array $panelRoute = ['controller' => 'FixtureController', 'action' => 'show', 'plugin' => 'Fixture'],
        array|string $panel = '/fixture/panel'
    ): void {
        $router = $this->createMock(Router::class);
        $router->method('getController')->willReturn($controller);
        $router->method('getAction')->willReturn($action);
        $this->container['router'] = $router;

        if ($signedIn) {
            $this->container['userSession']->initialize($this->container['userModel']->getById(1));
        }
        if ($registerActions) {
            $defaults = [
                'slot' => 'dock',
                'key' => null,
                'when' => '',
                'risk' => 'read',
                'stepUp' => false,
                'can' => static fn (array $entity, array $user): bool =>
                    $allowed && $entity === [] && $user['id'] === 1,
            ];
            $this->container['hook']->on('kit:actions', static fn (): array => [
                [
                    'id' => 'fixture.nav',
                    'label' => 'Fixture "navigation"',
                    'route' => self::NAV_URL,
                    'icon' => 'hashtag',
                    'order' => 20,
                ] + $defaults,
                [
                    'id' => 'fixture.panel',
                    'label' => 'Fixture panel',
                    'route' => $panelRoute,
                    'panel' => $panel,
                    'icon' => 'calculator',
                    'key' => '=',
                    'order' => 10,
                ] + $defaults,
            ]);
        }

        (new Plugin($this->container))->initialize();
    }

    private function renderDock(): string
    {
        $listeners = array_values(array_filter(
            $this->container['hook']->getListeners('template:layout:bottom'),
            static fn (array $listener): bool => $listener['template'] === 'Harbor:kit/dock'
        ));
        $this->assertCount(1, $listeners, 'The layout bottom hook must attach Harbor:kit/dock.');
        $listener = $listeners[0];

        return $this->container['template']->render($listener['template'], $listener['callable']());
    }

    private function requestedModules(): array
    {
        $modules = [];
        $this->container['hook']->merge('kit:modules', $modules, [$this->container['router']->getController(), null]);

        return $modules;
    }
}
