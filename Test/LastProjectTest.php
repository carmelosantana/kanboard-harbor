<?php

require_once 'tests/units/Base.php';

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
        $this->route($controller, ['project_id' => $projectId]);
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

    public function testNewTaskRendersThePickerWhenAccessWasRevokedAfterPageRender(): void
    {
        $stale = $this->createProject('Remembered project');
        $available = $this->createProject('Available project');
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
        $this->route('PhoneController', ['action' => 'newTask', 'plugin' => 'Harbor']);
        $response = $this->createMock(Response::class);
        $this->container['response'] = $response;
        $response->expects($this->once())->method('html')->with($this->callback(function (string $html) use ($available): bool {
            $this->assertStringContainsString('<h2>New task in</h2>', $html);
            $this->assertStringContainsString('Available project', $html);
            $this->assertStringContainsString('controller=TaskCreationController&amp;action=show&amp;project_id=' . $available, $html);
            $this->assertStringNotContainsString('Remembered project', $html);
            $this->assertStringNotContainsString('<form', $html);
            return true;
        }));

        (new PhoneController($this->container))->newTask();
        $this->assertSame($stale, (int) $this->container['userMetadataModel']->get(1, self::KEY));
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

    private function route(string $controller, array $params = []): void
    {
        unset($this->container['request']);
        $this->container['request'] = new Request(
            $this->container,
            ['PHP_SELF' => '/index.php', 'REQUEST_METHOD' => 'GET'],
            ['controller' => $controller] + $params
        );
        $this->container['router']->dispatch();
    }
}
