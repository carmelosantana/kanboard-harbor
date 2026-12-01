<?php

require_once 'tests/units/Base.php';

use Kanboard\Core\Security\Role;
use Kanboard\Model\CommentModel;
use Kanboard\Model\ProjectActivityModel;
use Kanboard\Model\TaskModel;
use Kanboard\Plugin\Harbor\Inbox\ActivityFeed;
use KanboardTests\units\Base;

class InboxFeedTest extends Base
{
    private int $viewerId;
    private int $otherUserId;
    private int $memberProject;
    private int $privateProject;
    private int $groupProject;
    private int $inactiveProject;
    private array $tasks = [];
    private array $events = [];

    protected function setUp(): void
    {
        parent::setUp();
        $users = $this->container['userModel'];
        $this->viewerId = $users->create(['username' => 'viewer', 'role' => Role::APP_USER]);
        $this->otherUserId = $users->create(['username' => 'other', 'role' => Role::APP_USER]);
        $this->container['userSession']->initialize($users->getById($this->viewerId));

        $projects = $this->container['projectModel'];
        $this->memberProject = $projects->create(['name' => 'Zebra']);
        $this->privateProject = $projects->create(['name' => 'Private', 'is_private' => 1], $this->otherUserId);
        $this->groupProject = $projects->create(['name' => 'Group']);
        $this->inactiveProject = $projects->create(['name' => 'Inactive']);

        $members = $this->container['projectUserRoleModel'];
        $members->addUser($this->memberProject, $this->viewerId, Role::PROJECT_MEMBER);
        $members->addUser($this->privateProject, $this->otherUserId, Role::PROJECT_MEMBER);
        $members->addUser($this->inactiveProject, $this->viewerId, Role::PROJECT_MEMBER);
        $projects->disable($this->inactiveProject);
        $groupId = $this->container['groupModel']->create('Inbox group');
        $this->container['groupMemberModel']->addUser($groupId, $this->viewerId);
        $this->container['projectGroupRoleModel']->addGroup($this->groupProject, $groupId, Role::PROJECT_MEMBER);

        foreach ([$this->memberProject, $this->privateProject, $this->groupProject, $this->inactiveProject] as $projectId) {
            $creatorId = $projectId === $this->privateProject ? $this->otherUserId : $this->viewerId;
            $taskId = $this->container['taskCreationModel']->create([
                'project_id' => $projectId, 'title' => 'Task in project '.$projectId, 'creator_id' => $creatorId,
            ]);
            $this->tasks[$projectId] = $this->container['taskFinderModel']->getDetails($taskId);
            $this->events[$projectId] = $this->createEvent($projectId, $creatorId);
        }
    }

    public function testNonMemberSeesNothingFromAPrivateProject(): void
    {
        $feed = new ActivityFeed($this->container);
        $projectId = $this->privateProject;
        $eventId = $this->events[$projectId];

        $this->assertArrayNotHasKey($projectId, $feed->projects($this->viewerId));
        $this->assertSame(['events' => [], 'hasMore' => false], $feed->page($this->viewerId, $projectId, 1));
        $this->assertNotContains($projectId, array_map('intval', array_column(
            $feed->page($this->viewerId, null, 1)['events'], 'project_id'
        )));
        $this->assertNull($feed->find($this->viewerId, $eventId));

        $this->container['userSession']->initialize($this->container['userModel']->getById($this->otherUserId));
        $this->assertSame($eventId, (int) $feed->find($this->otherUserId, $eventId)['id']);
    }

    public function testGroupMembershipGrantsAccess(): void
    {
        $feed = new ActivityFeed($this->container);
        $eventId = $this->events[$this->groupProject];

        $this->assertSame([
            $this->groupProject => 'Group',
            $this->memberProject => 'Zebra',
        ], $feed->projects($this->viewerId));
        $this->assertContains($eventId, $this->eventIds($feed->page($this->viewerId, null, 1)['events']));
        $this->assertSame($eventId, (int) $feed->find($this->viewerId, $eventId)['id']);
    }

    public function testInactiveProjectsAreExcluded(): void
    {
        $feed = new ActivityFeed($this->container);
        $eventId = $this->events[$this->inactiveProject];

        $this->assertArrayNotHasKey($this->inactiveProject, $feed->projects($this->viewerId));
        $this->assertNotContains($eventId, $this->eventIds($feed->page($this->viewerId, null, 1)['events']));
        $this->assertNull($feed->find($this->viewerId, $eventId));
    }

    public function testRestrictedCommentEventIsHiddenFromAppUsers(): void
    {
        $feed = new ActivityFeed($this->container);
        $task = $this->tasks[$this->memberProject];
        $this->assertTrue($this->container['projectActivityModel']->createEvent(
            $this->memberProject,
            $task['id'],
            $this->viewerId,
            CommentModel::EVENT_CREATE,
            ['task' => $task, 'comment' => ['comment' => 'Managers only', 'visibility' => Role::APP_MANAGER]]
        ));
        $eventId = (int) $this->container['db']->getLastId();

        $this->assertNotContains($eventId, $this->eventIds($feed->page($this->viewerId, null, 1)['events']));
        $this->assertNull($feed->find($this->viewerId, $eventId));

        $manager = $this->container['userModel']->getById($this->viewerId);
        $manager['role'] = Role::APP_MANAGER;
        $this->container['userSession']->initialize($manager);
        $this->assertContains($eventId, $this->eventIds($feed->page($this->viewerId, null, 1)['events']));
        $this->assertStringContainsString('Managers only', $feed->find($this->viewerId, $eventId)['event_content']);
    }

    public function testLegacySerializedEventIsSkipped(): void
    {
        $feed = new ActivityFeed($this->container);
        $eventId = $this->createLegacyEvent();

        $this->assertSame(
            [$this->events[$this->memberProject]],
            $this->eventIds($feed->page($this->viewerId, $this->memberProject, 1)['events'])
        );
        $this->assertNull($feed->find($this->viewerId, $eventId));
    }

    public function testPagesAreNewestFirstAndFiftyLong(): void
    {
        $feed = new ActivityFeed($this->container);
        $projectId = $this->memberProject;
        $ids = [$this->events[$projectId]];
        for ($i = 0; $i < 50; ++$i) {
            $ids[] = $this->createEvent($projectId, $this->viewerId);
        }
        $newestFirst = array_reverse($ids);

        $first = $feed->page($this->viewerId, $projectId, 1);
        $second = $feed->page($this->viewerId, $projectId, 2);
        $this->assertSame(array_slice($newestFirst, 0, 50), $this->eventIds($first['events']));
        $this->assertSame([$ids[0]], $this->eventIds($second['events']));
        $this->assertTrue($first['hasMore']);
        $this->assertFalse($second['hasMore']);
        $this->assertArrayNotHasKey('total', $first);
        $this->assertSame($first, $feed->page($this->viewerId, $projectId, -3));

        // A dropped row still takes up a position in the SQL page.
        $this->createLegacyEvent();
        $first = $feed->page($this->viewerId, $projectId, 1);
        $second = $feed->page($this->viewerId, $projectId, 2);
        $this->assertSame(array_slice($newestFirst, 0, 49), $this->eventIds($first['events']));
        $this->assertTrue($first['hasMore']);
        $this->assertSame(array_slice($newestFirst, 49), $this->eventIds($second['events']));
        $this->assertFalse($second['hasMore']);
    }

    private function createEvent(int $projectId, int $creatorId): int
    {
        $task = $this->tasks[$projectId];
        $this->assertTrue($this->container['projectActivityModel']->createEvent(
            $projectId, $task['id'], $creatorId, TaskModel::EVENT_CREATE, ['task' => $task]
        ));

        return (int) $this->container['db']->getLastId();
    }

    private function createLegacyEvent(): int
    {
        $this->assertTrue($this->container['db']->table(ProjectActivityModel::TABLE)->insert([
            'project_id' => $this->memberProject,
            'task_id' => $this->tasks[$this->memberProject]['id'],
            'creator_id' => $this->viewerId,
            'event_name' => TaskModel::EVENT_CREATE,
            'date_creation' => time(),
            'data' => 'a:0:{}',
        ]));

        return (int) $this->container['db']->getLastId();
    }

    private function eventIds(array $events): array
    {
        return array_map('intval', array_column($events, 'id'));
    }
}
