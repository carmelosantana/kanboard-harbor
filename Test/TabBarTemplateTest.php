<?php

require_once 'tests/units/Base.php';

use Kanboard\Core\Http\Request;
use Kanboard\Core\Security\Role;
use Kanboard\Plugin\Harbor\Plugin;
use KanboardTests\units\Base;

class TabBarTemplateTest extends Base
{
    private const BAR = '//nav[@data-slot="tab-bar"]';
    private const TABS = self::BAR . '/*[@data-slot="tab"]';
    private const NEW_SHEET = '//div[@id="harbor-phone-new"][@data-slot="phone-sheet"][@hidden]';
    private const ME_SHEET = '//div[@id="harbor-phone-me"][@data-slot="phone-sheet"][@hidden]';
    private const APPS = self::ME_SHEET . '/ul[@data-part="apps"]';

    public function testSignedInLayoutRendersCoreTabsInOrder(): void
    {
        $dom = $this->render();
        $this->assertSame(1, $dom->query(self::BAR . '[@aria-label="Main"]')->length);
        // kit-phone.js names the board column switcher from these translated labels.
        $this->assertSame(1, $dom->query(self::BAR . '[@data-label-prev="Previous column"][@data-label-next="Next column"]')->length);
        $this->assertSame(1, $dom->query(self::BAR)->length);
        $this->assertCoreTabs($dom);

        foreach ([
            'dashboard' => ['DashboardController', 'show'],
            'boards' => ['ProjectListController', 'show'],
            'search' => ['SearchController', 'index'],
        ] as $id => [$controller, $action]) {
            $link = $dom->query(self::TABS . '[@data-tab="' . $id . '"][self::a]')->item(0);
            $this->assertInstanceOf(DOMElement::class, $link);
            $this->assertTarget($link, $controller, $action);
        }

        $this->assertSame(1, $dom->query(self::TABS . '[@data-tab="me"][self::button]'
            . '[@aria-controls="harbor-phone-me"][@aria-haspopup="dialog"]')->length);
        $this->assertSame(1, $dom->query(self::ME_SHEET . '/ul[@data-part="menu"][not(*)]')->length);
        $this->assertSame(1, $dom->query(self::ME_SHEET . '/h2[normalize-space(.)="Apps"]')->length);
        $this->assertSame(1, $dom->query(self::APPS)->length);
        $this->assertSame(1, $dom->query(self::APPS . '/li')->length);
        $inbox = $dom->query(self::APPS . '/li/a[normalize-space(.)="Inbox"]');
        $this->assertSame(1, $inbox->length);
        $this->assertSame(
            $this->container['helper']->url->to('HarborInboxController', 'show', ['plugin' => 'Harbor']),
            $inbox->item(0)->getAttribute('href')
        );
    }

    public function testGuestLayoutOmitsTheTabBar(): void
    {
        (new Plugin($this->container))->initialize();
        $template = $this->container['template'];
        $args = $this->layoutArgs(true);
        // Exercise the bottom hook without the full header, which requires a session.
        $args['content_for_layout'] .= $template->hook->render('template:layout:bottom');
        $dom = $this->parse($template->render('layout', $args));

        $this->assertSame(0, $dom->query(self::BAR)->length);
    }

    public function testQuickTabListsPhoneDockActions(): void
    {
        $this->registerDockActions([
            [
                'id' => 'fixture.nav', 'label' => 'Fixture "navigation"', 'icon' => 'hashtag',
                'route' => '/fixture/nav?q=&quot;', 'order' => 20,
            ],
            [
                'id' => 'fixture.panel', 'label' => 'Fixture panel', 'icon' => 'calculator',
                'route' => ['controller' => 'FixtureController', 'action' => 'show', 'plugin' => 'Fixture'],
                'panel' => '/fixture/panel', 'key' => '=', 'order' => 10,
            ],
            ['id' => 'fixture.desk', 'phone' => false],
        ]);
        $dom = $this->render();

        $quick = self::TABS . '[@data-tab="quick"][self::button]'
            . '[@aria-controls="harbor-phone-quick"][@aria-haspopup="dialog"][normalize-space(.)="Quick"]';
        $this->assertSame(1, $dom->query($quick
            . '[preceding-sibling::*[1][@data-tab="new"]][following-sibling::*[1][@data-tab="me"]]')->length);
        $this->assertSame(6, $dom->query(self::TABS)->length);

        $sheet = '//*[@id="harbor-phone-quick"][@data-slot="phone-sheet"][@aria-label="Quick actions"][@role="dialog"][@hidden]';
        $links = $dom->query($sheet . '//a[@data-dock-action]');
        $this->assertSame(2, $links->length);
        foreach (['fixture.panel', 'fixture.nav'] as $index => $id) {
            $phone = $links->item($index);
            $desktop = $dom->query('//nav[@data-slot="dock"]/a[@data-dock-action="' . $id . '"]')->item(0);
            $this->assertSame($id, $phone->getAttribute('data-dock-action'));
            foreach (['href', 'data-panel', 'aria-label'] as $attribute) {
                $this->assertSame($desktop->getAttribute($attribute), $phone->getAttribute($attribute));
            }
            $this->assertSame($desktop->getAttribute('aria-label'), trim($phone->textContent));
            $this->assertSame(
                $dom->query('./i/@class', $desktop)->item(0)->nodeValue,
                $dom->query('./i/@class', $phone)->item(0)->nodeValue
            );
        }
    }

    /** @dataProvider emptyPhoneDockCases */
    public function testNoQuickTabWithoutPhoneDockActions(array $actions): void
    {
        $this->registerDockActions($actions);
        $dom = $this->render();

        $this->assertCoreTabs($dom);
        $this->assertSame(0, $dom->query('//*[@id="harbor-phone-quick"]')->length);
    }

    public static function emptyPhoneDockCases(): array
    {
        return ['desktop only' => [[['id' => 'fixture.desk', 'phone' => false]]], 'no actions' => [[]]];
    }

    public function testNoLayoutPageOmitsTheTabBar(): void
    {
        $this->assertSame(0, $this->render(noLayout: true)->query(self::BAR)->length);
    }

    public function testNewUsesTheCurrentProjectBeforeTheRememberedProject(): void
    {
        $current = $this->createProject('Current project');
        $remembered = $this->createProject('Remembered project');
        $this->container['userMetadataModel']->save(1, ['harbor_last_project' => $remembered]);
        $dom = $this->render('BoardViewController', $current);

        $this->assertTarget($this->newLink($dom), 'TaskCreationController', 'show', ['project_id' => (string) $current]);
    }

    public function testNewUsesTheProjectFromTheTaskIdOnTaskPages(): void
    {
        $project = $this->createProject('Task project');
        $task = $this->container['taskCreationModel']->create(['title' => 'Current task', 'project_id' => $project]);
        $dom = $this->render('TaskViewController', taskId: $task);

        $this->assertTarget($this->newLink($dom), 'TaskCreationController', 'show', ['project_id' => (string) $project]);
    }

    public function testNewFallsBackToTheRememberedProjectOnAForbiddenBoard(): void
    {
        $forbidden = $this->container['projectModel']->create(['name' => 'Forbidden project']);
        $remembered = $this->createProject('Remembered project');
        $this->container['userMetadataModel']->save(1, ['harbor_last_project' => $remembered]);
        $dom = $this->render('BoardViewController', $forbidden);

        $this->assertTarget($this->newLink($dom), 'PhoneController', 'newTask', ['plugin' => 'Harbor']);
    }

    public function testNewOffersThePickerOnAViewerOnlyProject(): void
    {
        $viewer = $this->createProject('Viewer-only project', Role::PROJECT_VIEWER);
        $available = $this->createProject('Available project');
        $dom = $this->render('BoardViewController', $viewer);

        $this->assertSame(1, $dom->query(self::TABS . '[@data-tab="new"][self::button]'
            . '[@aria-controls="harbor-phone-new"]')->length);
        $links = $dom->query(self::NEW_SHEET . '/ul[@data-part="projects"]/li/a');
        $this->assertSame(1, $links->length);
        $this->assertTarget($links->item(0), 'TaskCreationController', 'show', ['project_id' => (string) $available]);
    }

    public function testNewUsesARecheckingModalRouteWithoutProjectContext(): void
    {
        $id = $this->createProject('Remembered project');
        $this->container['userMetadataModel']->save(1, ['harbor_last_project' => $id]);
        $dom = $this->render('SearchController');

        $link = $this->newLink($dom);
        $this->assertTarget($link, 'PhoneController', 'newTask', ['plugin' => 'Harbor']);
        $this->assertArrayNotHasKey('project_id', $this->queryParams($link));
    }

    /** @dataProvider unusableProjectStates */
    public function testNewOffersTheProjectPickerWhenTheRememberedProjectIsUnusable(string $state): void
    {
        $available = $this->createProject('Available <project>');
        $this->createProject('Viewer-only project', Role::PROJECT_VIEWER);
        $this->container['projectModel']->disable($this->createProject('Another disabled project'));
        if ($state !== 'unset') {
            $stale = $this->createProject('Previously visited');
            $this->container['userMetadataModel']->save(1, ['harbor_last_project' => $stale]);
            match ($state) {
                'removed' => $this->container['projectModel']->remove($stale),
                'disabled' => $this->container['projectModel']->disable($stale),
                'access lost' => $this->container['projectUserRoleModel']->removeUser($stale, 1),
            };
        }
        $dom = $this->render();

        $this->assertSame(1, $dom->query(self::TABS . '[@data-tab="new"][self::button]'
            . '[@aria-controls="harbor-phone-new"]')->length);
        $this->assertSame(1, $dom->query(self::NEW_SHEET . '/h2[normalize-space(.)="New task in"]')->length);
        $links = $dom->query(self::NEW_SHEET . '/ul[@data-part="projects"]/li/a');
        $this->assertSame(1, $links->length);
        $this->assertSame('Available <project>', trim($links->item(0)->textContent));
        $this->assertTarget($links->item(0), 'TaskCreationController', 'show', ['project_id' => (string) $available]);
    }

    public static function unusableProjectStates(): array
    {
        return [['unset'], ['removed'], ['disabled'], ['access lost']];
    }

    /** @dataProvider activeTabRoutes */
    public function testOnlyTheMappedTabIsCurrent(string $controller, ?string $id): void
    {
        $dom = $this->render($controller);
        $this->assertSame(1, $dom->query(self::BAR)->length);
        $current = $dom->query(self::TABS . '[@aria-current="page"]');
        $this->assertSame($id === null ? 0 : 1, $current->length);
        if ($id !== null) {
            $this->assertSame($id, $current->item(0)->getAttribute('data-tab'));
        }
    }

    public static function activeTabRoutes(): array
    {
        return [
            ['DashboardController', 'dashboard'],
            ['ProjectListController', 'boards'],
            ['BoardViewController', 'boards'],
            ['ProjectOverviewController', 'boards'],
            ['TaskListController', 'boards'],
            ['TaskViewController', 'boards'],
            ['SearchController', 'search'],
            ['TaskCreationController', 'new'],
            ['UserViewController', 'me'],
            ['ConfigController', null],
        ];
    }

    public function testPluginAppsAreEscapedAndLeaveCoreTabsUnchanged(): void
    {
        $this->container['hook']->on('harbor:phone:tabs', static fn () => [
            'id' => 'chat', 'label' => '<b>Chat</b>', 'icon' => 'comments', 'url' => '?controller=X', 'order' => 5,
        ]);
        $this->container['hook']->on('harbor:phone:tabs', static fn () => [
            'id' => 'encoded', 'label' => 'Encoded route', 'icon' => 'link', 'url' => '/&#47;evil', 'order' => 10,
        ]);
        $dom = $this->render();

        $this->assertCoreTabs($dom);
        $this->assertSame(1, $dom->query(self::ME_SHEET . '/h2[normalize-space(.)="Apps"]')->length);
        $this->assertSame(1, $dom->query(self::APPS . '/li/a[normalize-space(.)="Inbox"]')->length);
        $links = $dom->query(self::APPS . '/li/a[@href="?controller=X"]');
        $this->assertSame(1, $links->length);
        $this->assertSame('<b>Chat</b>', trim($links->item(0)->textContent));
        $this->assertSame(0, $dom->query('.//b', $links->item(0))->length);
        $this->assertSame(1, $dom->query('.//i[contains(concat(" ", @class, " "), " fa-comments ")]', $links->item(0))->length);
        $encoded = $dom->query(self::APPS . '/li/a[normalize-space(.)="Encoded route"]');
        $this->assertSame(1, $encoded->length);
        $this->assertSame('/&#47;evil', $encoded->item(0)->getAttribute('href'));
    }

    public function testCoreViewportIsPreserved(): void
    {
        $viewport = '//meta[@name="viewport"]';
        $core = $this->parse($this->container['template']->render('layout', $this->layoutArgs(true)));
        $actual = $this->render()->query($viewport);

        $this->assertSame(1, $actual->length);
        $this->assertSame($core->query($viewport)->item(0)->getAttribute('content'), $actual->item(0)->getAttribute('content'));
    }

    private function assertCoreTabs(DOMXPath $dom): void
    {
        $ids = $labels = [];
        foreach ($dom->query(self::TABS) as $tab) {
            $ids[] = $tab->getAttribute('data-tab');
            $labels[] = trim($tab->textContent);
        }
        $this->assertSame(['dashboard', 'boards', 'search', 'new', 'me'], $ids);
        $this->assertSame(['Dashboard', 'Boards', 'Search', 'New', 'Me'], $labels);
    }

    private function registerDockActions(array $actions): void
    {
        $this->container['hook']->on('kit:actions', static fn (): array => array_map(
            static fn (array $action): array => $action + [
                'slot' => 'dock', 'label' => 'Desktop action', 'icon' => 'cog', 'route' => '/fixture/desk',
                'key' => null, 'when' => '', 'risk' => 'read', 'stepUp' => false,
                'can' => static fn (array $entity, array $user): bool => $entity === [] && $user['id'] === 1,
            ],
            $actions
        ));
    }

    private function newLink(DOMXPath $dom): DOMElement
    {
        $links = $dom->query(self::TABS . '[@data-tab="new"][self::a]'
            . '[contains(concat(" ", @class, " "), " js-modal-large ")]');
        $this->assertSame(1, $links->length);

        return $links->item(0);
    }

    private function assertTarget(DOMElement $link, string $controller, string $action, array $params = []): void
    {
        $query = $this->queryParams($link);
        foreach (['controller' => $controller, 'action' => $action] + $params as $key => $value) {
            $this->assertSame($value, $query[$key] ?? null);
        }
    }

    private function queryParams(DOMElement $link): array
    {
        parse_str(parse_url($link->getAttribute('href'), PHP_URL_QUERY) ?? '', $query);
        return $query;
    }

    private function createProject(string $name, string $role = Role::PROJECT_MEMBER): int
    {
        $id = $this->container['projectModel']->create(['name' => $name]);
        $this->container['projectUserRoleModel']->addUser($id, 1, $role);
        return $id;
    }

    private function render(
        string $controller = 'DashboardController',
        int $projectId = 0,
        bool $noLayout = false,
        int $taskId = 0
    ): DOMXPath {
        $user = $this->container['userModel']->getById(1);
        $user['role'] = Role::APP_USER;
        $this->container['userSession']->initialize($user);
        unset($this->container['request']);
        $params = ['controller' => $controller];
        if ($projectId > 0) {
            $params['project_id'] = $projectId;
        }
        if ($taskId > 0) {
            $params['task_id'] = $taskId;
        }
        $this->container['request'] = new Request($this->container, ['PHP_SELF' => '/index.php'], $params);
        $this->container['router']->dispatch();
        (new Plugin($this->container))->initialize();

        return $this->parse($this->container['template']->render('layout', $this->layoutArgs($noLayout)));
    }

    private function layoutArgs(bool $noLayout): array
    {
        return ['title' => 'Page', 'content_for_layout' => '<main>Page content</main>', 'no_layout' => $noLayout];
    }

    private function parse(string $html): DOMXPath
    {
        $document = new DOMDocument();
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
        return new DOMXPath($document);
    }
}
