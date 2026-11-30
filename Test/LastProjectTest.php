<?php

require_once 'tests/units/Base.php';

use Kanboard\Controller\AppController;
use Kanboard\Core\Controller\AccessForbiddenException;
use Kanboard\Core\Http\Request;
use Kanboard\Core\Http\Response;
use Kanboard\Core\Security\Role;
use Kanboard\Plugin\Harbor\Controller\PhoneController;
use Kanboard\Plugin\Harbor\Phone\LastProject;
use Kanboard\Plugin\Harbor\Plugin;
use KanboardTests\units\Base;

class LastProjectTest extends Base
{
    private const KEY = 'harbor_last_project';

    protected function setUp(): void
    {
        parent::setUp();
        $user = $this->container['userModel']->getById(1);
        $user['role'] = Role::APP_USER;
        $this->container['userSession']->initialize($user);
    }

    public function testRememberWritesOnlyWhenTheProjectChanges(): void
    {
        $projectId = $this->createProject('First project');
        $otherId = $this->createProject('Second project');
        $last = new LastProject($this->container);

        $last->remember(1, $projectId);
        $metadata = $this->container['userMetadataModel'];
        $this->assertSame($projectId, (int) $metadata->get(1, self::KEY));
        $row = $this->container['db']->table('user_has_metadata')->eq('user_id', 1)->eq('name', self::KEY);
        $row->update(['changed_on' => 1]);

        $last->remember(1, $projectId);
        $this->assertSame(1, (int) $row->findOneColumn('changed_on'));
        $last->remember(1, $otherId);
        $this->assertSame($otherId, (int) $metadata->get(1, self::KEY));
    }

    /** @dataProvider recordingRoutes */
    public function testTabBarRemembersProjectsOnlyOnTheSpecifiedRoutes(string $controller, bool $records): void
    {
        $projectId = $this->createProject('Visited project');
        $params = $controller === 'TaskViewController'
            ? ['task_id' => $this->container['taskCreationModel']->create([
                'title' => 'Visited task', 'project_id' => $projectId,
            ])]
            : ['project_id' => $projectId];
        $this->route($controller, $params);
        (new Plugin($this->container))->initialize();
        $this->container['template']->render('layout', [
            'title' => 'Page', 'content_for_layout' => '<main>Page content</main>',
        ]);

        $this->assertSame($records ? $projectId : 0, (int) $this->container['userMetadataModel']->get(1, self::KEY));
    }

    public static function recordingRoutes(): array
    {
        return [
            ['BoardViewController', true],
            ['TaskViewController', true],
            ['ProjectOverviewController', true],
            ['DashboardController', false],
            ['SearchController', false],
        ];
    }

    public function testForbiddenProjectPageKeepsTheLastProject(): void
    {
        $remembered = $this->createProject('Remembered project');
        $forbidden = $this->container['projectModel']->create(['name' => 'Forbidden project']);
        $this->container['userMetadataModel']->save(1, [self::KEY => $remembered]);
        $this->route('BoardViewController', ['project_id' => $forbidden]);
        (new Plugin($this->container))->initialize();

        $this->assertFalse($this->container['helper']->user->hasProjectAccess('BoardViewController', 'show', $forbidden));
        $response = $this->createMock(Response::class);
        $this->container['response'] = $response;
        $response->expects($this->once())->method('html')->with(
            $this->stringContains('data-slot="tab-bar"'),
            403
        );
        (new AppController($this->container))->accessForbidden();

        $this->assertSame($remembered, (int) $this->container['userMetadataModel']->get(1, self::KEY));
    }

    public function testViewingABoardWithoutTaskCreateAccessKeepsTheLastProject(): void
    {
        $remembered = $this->createProject('Remembered project');
        $viewer = $this->createProject('Viewer-only project');
        $this->container['projectUserRoleModel']->changeUserRole($viewer, 1, Role::PROJECT_VIEWER);
        $this->container['userMetadataModel']->save(1, [self::KEY => $remembered]);

        $this->route('BoardViewController', ['project_id' => $viewer]);
        (new Plugin($this->container))->initialize();
        $this->assertTrue($this->container['helper']->user->hasProjectAccess('BoardViewController', 'show', $viewer));
        $this->container['template']->render('layout', [
            'title' => 'Board', 'content_for_layout' => '<main>Board content</main>',
        ]);

        $this->route('DashboardController');
        $layout = $this->container['template']->render('layout', [
            'title' => 'Dashboard', 'content_for_layout' => '<main>Dashboard content</main>',
        ]);
        $document = new DOMDocument();
        $document->loadHTML($layout, LIBXML_NOERROR | LIBXML_NOWARNING);
        $dom = new DOMXPath($document);
        $this->assertSame($remembered, (int) $this->container['userMetadataModel']->get(1, self::KEY));
        $this->assertSame(1, $dom->query(
            '//nav[@data-slot="tab-bar"]/a[@data-tab="new" and contains(@href, "controller=PhoneController&action=newTask")]'
        )->length);
    }

    /** @dataProvider projectStates */
    public function testUsableRequiresAnActiveProjectWithTaskCreateAccess(string $state, bool $usable): void
    {
        $projectId = $this->createProject('Remembered project');
        if ($state !== 'unset') {
            $this->container['userMetadataModel']->save(1, [self::KEY => $projectId]);
        }
        match ($state) {
            'removed' => $this->container['projectModel']->remove($projectId),
            'disabled' => $this->container['projectModel']->disable($projectId),
            'access lost' => $this->container['projectUserRoleModel']->removeUser($projectId, 1),
            'viewer' => $this->container['projectUserRoleModel']->changeUserRole($projectId, 1, Role::PROJECT_VIEWER),
            default => null,
        };

        $this->assertSame($usable ? $projectId : 0, (new LastProject($this->container))->usable(1));
    }

    public static function projectStates(): array
    {
        return [['active', true], ['unset', false], ['removed', false], ['disabled', false], ['access lost', false], ['viewer', false]];
    }

    public function testNewTaskRendersTheCoreFormForTheUsableProject(): void
    {
        $id = $this->createProject('Remembered project');
        $this->container['userMetadataModel']->save(1, [self::KEY => $id]);
        $this->route('PhoneController', ['action' => 'newTask', 'plugin' => 'Harbor']);
        $response = $this->createMock(Response::class);
        $this->container['response'] = $response;
        $response->expects($this->once())->method('html')->with($this->callback(function (string $html) use ($id): bool {
            $this->assertStringContainsString('Remembered project &gt; New task', $html);
            $this->assertStringContainsString('controller=TaskCreationController&amp;action=save&amp;project_id=' . $id, $html);
            return true;
        }));

        (new PhoneController($this->container))->newTask();
    }

    /** @dataProvider pickerRequests */
    public function testNewTaskRendersThePickerWhenAccessWasRevokedAfterPageRender(bool $ajax): void
    {
        $stale = $this->createProject('Remembered project');
        $available = $this->createProject('Available project');
        $viewer = $this->createProject('Viewer-only project');
        $this->container['projectUserRoleModel']->changeUserRole($viewer, 1, Role::PROJECT_VIEWER);
        $this->container['userMetadataModel']->save(1, [self::KEY => $stale]);
        $this->route('DashboardController');
        (new Plugin($this->container))->initialize();
        $layout = $this->container['template']->render('layout', [
            'title' => 'Dashboard', 'content_for_layout' => '<main>Page content</main>',
        ]);
        $this->assertStringContainsString('controller=PhoneController&amp;action=newTask', $layout);

        $this->container['projectUserRoleModel']->removeUser($stale, 1);
        // Core's authorization caches are scoped to the HTTP request.
        $this->container['memoryCache']->flush();
        $this->route('PhoneController', ['action' => 'newTask', 'plugin' => 'Harbor'], $ajax);
        $response = $this->createMock(Response::class);
        $this->container['response'] = $response;
        $response->expects($this->once())->method('html')->with($this->callback(function (string $html) use ($available, $ajax): bool {
            $document = new DOMDocument();
            $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
            $dom = new DOMXPath($document);
            $this->assertSame($ajax ? 0 : 1, $dom->query('//meta[@name="viewport"]')->length);
            $content = $ajax ? '/html/body' : '//section[@class="page"]';
            $this->assertSame(1, $dom->query($content . '/h2[.="New task in"]')->length);
            $links = $dom->query($content . '/ul[@data-part="projects"]/li/a');
            $this->assertSame(1, $links->length);
            $this->assertSame('Available project', trim($links->item(0)->textContent));
            $this->assertStringContainsString('controller=TaskCreationController&action=show&project_id=' . $available, $links->item(0)->getAttribute('href'));
            $this->assertSame(0, $dom->query('//form[contains(@action, "controller=TaskCreationController")]')->length);
            return true;
        }));

        (new PhoneController($this->container))->newTask();
        $this->assertSame($stale, (int) $this->container['userMetadataModel']->get(1, self::KEY));
    }

    public static function pickerRequests(): array
    {
        return ['modal fragment' => [true], 'full page' => [false]];
    }

    public function testPickerSaysSoWhenNoProjectAllowsTaskCreation(): void
    {
        $viewer = $this->createProject('Viewer-only project');
        $this->container['projectUserRoleModel']->changeUserRole($viewer, 1, Role::PROJECT_VIEWER);
        $this->route('PhoneController', ['action' => 'newTask', 'plugin' => 'Harbor'], true);
        $response = $this->createMock(Response::class);
        $this->container['response'] = $response;
        $response->expects($this->once())->method('html')->with($this->callback(function (string $html): bool {
            $document = new DOMDocument();
            $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
            $dom = new DOMXPath($document);
            $this->assertSame(0, $dom->query('//ul[@data-part="projects"]')->length);
            $this->assertSame('No project where you can create tasks.', trim($dom->query('//p[@data-part="empty"]')->item(0)?->textContent ?? ''));
            return true;
        }));

        (new PhoneController($this->container))->newTask();
    }

    public function testNewTaskRequiresASignedInUser(): void
    {
        $_SESSION = [];
        $this->expectException(AccessForbiddenException::class);
        (new PhoneController($this->container))->newTask();
    }

    private function createProject(string $name): int
    {
        $id = $this->container['projectModel']->create(['name' => $name]);
        $this->container['projectUserRoleModel']->addUser($id, 1, Role::PROJECT_MEMBER);
        return $id;
    }

    private function route(string $controller, array $params = [], bool $ajax = false): void
    {
        $server = ['PHP_SELF' => '/index.php', 'REQUEST_METHOD' => 'GET'];
        if ($ajax) {
            $server['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
        }
        unset($this->container['request']);
        $this->container['request'] = new Request(
            $this->container,
            $server,
            ['controller' => $controller] + $params
        );
        $this->container['router']->dispatch();
    }
}
