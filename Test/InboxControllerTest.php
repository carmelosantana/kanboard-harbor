<?php

require_once 'tests/units/Base.php';

use Kanboard\Core\Controller\Runner;
use Kanboard\Core\Http\Request;
use Kanboard\Core\Http\Response;
use Kanboard\Core\Security\Role;
use Kanboard\Core\Session\SessionManager;
use Kanboard\Model\ProjectActivityModel;
use Kanboard\Model\TaskModel;
use Kanboard\Plugin\Harbor\Plugin;
use KanboardTests\units\Base;

class InboxControllerTest extends Base
{
    private const ROWS = "//*[@data-slot='item-row']";
    private const SHELL = "//*[@data-slot='pane-shell']";
    private const PAGER = "//nav[@data-slot='pager'][@aria-label='Pagination']";

    private int $viewerId;
    private array $projects = [];
    private array $tasks = [];
    private array $events = [];

    protected function setUp(): void
    {
        parent::setUp();
        $users = $this->container['userModel'];
        $this->viewerId = $users->create(['username' => 'viewer', 'name' => 'Inbox Viewer', 'role' => Role::APP_USER]);
        $otherUserId = $users->create(['username' => 'other', 'name' => 'Private Author', 'role' => Role::APP_USER]);
        $this->container['userSession']->initialize($users->getById($this->viewerId));
        $this->container['sessionManager'] = $this->createMock(SessionManager::class);

        $projects = $this->container['projectModel'];
        $this->projects = [
            1 => $projects->create(['name' => 'P1']),
            2 => $projects->create(['name' => 'P2 Private', 'is_private' => 1], $otherUserId),
            3 => $projects->create(['name' => 'P3']),
            4 => $projects->create(['name' => 'P4 Inactive']),
        ];
        $members = $this->container['projectUserRoleModel'];
        $members->addUser($this->projects[1], $this->viewerId, Role::PROJECT_MEMBER);
        $members->addUser($this->projects[2], $otherUserId, Role::PROJECT_MEMBER);
        $members->addUser($this->projects[4], $this->viewerId, Role::PROJECT_MEMBER);
        $projects->disable($this->projects[4]);
        $groupId = $this->container['groupModel']->create('Inbox group');
        $this->container['groupMemberModel']->addUser($groupId, $this->viewerId);
        $this->container['projectGroupRoleModel']->addGroup($this->projects[3], $groupId, Role::PROJECT_MEMBER);

        foreach ($this->projects as $number => $projectId) {
            $author = $number === 2 ? $otherUserId : $this->viewerId;
            $taskId = $this->container['taskCreationModel']->create([
                'project_id' => $projectId, 'title' => "Task from source $number", 'creator_id' => $author,
            ]);
            $this->tasks[$number] = $this->container['taskFinderModel']->getDetails($taskId);
            $this->events[$number] = $this->createEvent($number, $author);
        }

        $this->container['route']->enable();
        (new Plugin($this->container))->initialize();
    }

    public function testShowRendersTheInboxShell(): void
    {
        $html = $this->runInbox();
        $xpath = $this->xpath($html);
        $this->assertSame(1, $xpath->query(
            "//*[@data-slot='pane-page']/div[@data-slot='pane-shell'][@data-view='harbor.inbox'][@data-layout='stacked']"
        )->length);
        $this->assertSame('Inbox', $xpath->evaluate('normalize-space(//title)'));

        $labels = [];
        $ids = [];
        foreach ($xpath->query("//*[@data-slot='source-list']//a[@data-slot='source-item']") as $link) {
            $labels[] = $link->getAttribute('title');
            $ids[] = $this->queryParams($link->getAttribute('href'))['source'] ?? null;
        }
        $this->assertSame(['All activity', 'P1', 'P3'], $labels);
        $this->assertSame(['all', (string) $this->projects[1], (string) $this->projects[3]], $ids);
        foreach (['P2 Private', 'P4 Inactive', $this->tasks[2]['title'], $this->tasks[4]['title']] as $hidden) {
            $this->assertStringNotContainsString($hidden, $html);
        }
    }

    public function testSourceListRendersNoCount(): void
    {
        $xpath = $this->xpath($this->runInbox());
        $this->assertSame(2, $xpath->query(self::ROWS)->length);
        $this->assertSame(0, $xpath->query("//*[@data-slot='source-list']//*[
            contains(concat(' ', normalize-space(@class), ' '), ' count ') or contains(@aria-label, 'unread')
        ]")->length);
    }

    public function testItemLinksCarrySourceItemAndPage(): void
    {
        $xpath = $this->xpath($this->runInbox());
        $rows = $xpath->query(self::ROWS);
        $this->assertSame(2, $rows->length);
        foreach ($rows as $row) {
            $link = $xpath->query('./span[@class="subject"]/a[@data-item-link]', $row)->item(0);
            $this->assertNotNull($link);
            $params = $this->queryParams($link->getAttribute('href'));
            $this->assertSame('HarborInboxController', $params['controller']);
            $this->assertSame('show', $params['action']);
            $this->assertSame('all', $params['source']);
            $this->assertSame($row->getAttribute('data-item-id'), $params['item']);
            $this->assertSame('1', $params['page']);
        }

        $path = parse_url($xpath->evaluate('string('.self::SHELL.'/@data-read-url)'), PHP_URL_PATH);
        $this->assertStringEndsWith('/harbor/inbox/read', $path);
        $this->assertSame([
            'controller' => 'HarborInboxController', 'action' => 'read', 'plugin' => 'Harbor',
        ], $this->container['route']->findRoute('harbor/inbox/read'));
        $this->assertSame([
            'controller' => 'HarborInboxController', 'action' => 'show', 'plugin' => 'Harbor',
        ], $this->container['route']->findRoute('harbor/inbox'));
    }

    public function testSelectedItemRendersTheReaderOnTheServer(): void
    {
        $eventId = $this->events[1];
        $xpath = $this->xpath($this->runInbox(['item' => $eventId]));
        $this->assertSame(1, $xpath->query(self::SHELL.'[@data-reading]')->length);
        $reader = $xpath->query("//*[@data-reader-content][@data-item-id='$eventId']")->item(0);
        $this->assertNotNull($reader);
        $timestamp = $this->container['db']->table(ProjectActivityModel::TABLE)
            ->eq('id', $eventId)->findOneColumn('date_creation');
        foreach ([$this->tasks[1]['title'], 'P1', 'Inbox Viewer', $this->container['helper']->dt->datetime($timestamp)] as $text) {
            $this->assertStringContainsString($text, $reader->textContent);
        }
        $taskLink = $xpath->query(".//a[normalize-space(.)='Open task']", $reader)->item(0);
        $this->assertNotNull($taskLink);
        $this->assertSame(
            $this->container['helper']->url->to('TaskViewController', 'show', ['task_id' => $this->tasks[1]['id']]),
            $taskLink->getAttribute('href')
        );
        $back = $this->queryParams($xpath->evaluate("string(//a[@data-back]/@href)"));
        $this->assertArrayNotHasKey('item', $back);
        $this->assertSame('all', $back['source']);
        $sources = $this->queryParams($xpath->evaluate("string(//a[@data-sources-back]/@href)"));
        $this->assertSame('sources', $sources['pane']);
    }

    public function testForeignItemIs404(): void
    {
        $html = $this->runInbox(['item' => $this->events[2]], 'show', 404);
        $this->assertStringNotContainsString($this->tasks[2]['title'], $html);
        $this->assertStringNotContainsString('Private Author', $html);
        $this->assertSame('', $this->runInbox(['id' => $this->events[2]], 'read', 404));
    }

    public function testReadReturnsAFragment(): void
    {
        $xpath = $this->xpath($this->runInbox(['id' => $this->events[1]], 'read'));
        $this->assertSame(1, $xpath->query("//*[@data-slot='reader-header']")->length);
        $this->assertSame(0, $xpath->query(self::SHELL)->length);
        $this->assertSame(1, $xpath->query("//*[@class='reader-body']//*[@class='activity-title']")->length);
    }

    public function testForeignSourceShowsAnEmptyList(): void
    {
        $html = $this->runInbox(['source' => $this->projects[2]]);
        $this->assertSame(0, $this->xpath($html)->query(self::ROWS)->length);
        $this->assertStringContainsString('No activity yet', $html);
        $this->assertSame(2, $this->xpath($this->runInbox(['source' => 'abc']))->query(self::ROWS)->length);
    }

    public function testPagingAndHostileParams(): void
    {
        for ($i = 0; $i < 50; ++$i) {
            $this->createEvent(1, $this->viewerId);
        }

        $source = ['source' => $this->projects[1]];
        $first = $this->xpath($this->runInbox($source));
        $this->assertSame(50, $first->query(self::ROWS)->length);
        $pager = $first->query(self::PAGER)->item(0);
        $this->assertNotNull($pager);
        $this->assertStringContainsString('Page 1', $pager->textContent);
        $this->assertStringNotContainsString(' of ', $pager->textContent);
        $next = $this->queryParams($first->evaluate("string(.//a[@rel='next']/@href)", $pager));
        $this->assertSame('2', $next['page']);
        $this->assertSame((string) $this->projects[1], $next['source']);

        $second = $this->xpath($this->runInbox($source + ['page' => '2']));
        $this->assertSame(1, $second->query(self::ROWS)->length);
        $this->assertSame(1, $second->query(self::PAGER."//a[@rel='prev']")->length);
        $negative = $this->xpath($this->runInbox($source + ['page' => '-3', 'pane' => 'evil']));
        $this->assertSame($pager->textContent, $negative->evaluate('string('.self::PAGER.')'));
        $this->assertSame(50, $negative->query(self::ROWS)->length);
        $this->assertSame(0, $negative->query(self::SHELL.'[@data-nav-open or @data-reading]')->length);
        $pastEnd = $this->runInbox($source + ['page' => '99999', 'pane' => 'sources']);
        $this->assertStringContainsString('No activity yet', $pastEnd);
        $xpath = $this->xpath($pastEnd);
        $this->assertSame(1, $xpath->query(self::PAGER."//a[@rel='prev']")->length);
        $this->assertSame(1, $xpath->query(self::SHELL.'[@data-nav-open]')->length);
    }

    private function createEvent(int $number, int $author): int
    {
        $task = $this->tasks[$number];
        $this->assertTrue($this->container['projectActivityModel']->createEvent(
            $this->projects[$number], $task['id'], $author, TaskModel::EVENT_CREATE, ['task' => $task]
        ));

        return (int) $this->container['db']->getLastId();
    }

    private function runInbox(array $params = [], string $action = 'show', int $status = 200): string
    {
        $this->container['request'] = new Request($this->container, ['REQUEST_METHOD' => 'GET', 'PHP_SELF' => '/index.php'], [
            'controller' => 'HarborInboxController', 'action' => $action, 'plugin' => 'Harbor',
        ] + $params);
        $this->container['router']->dispatch();
        $response = $this->createMock(Response::class);
        $this->container['response'] = $response;
        $html = '';
        $response->expects($this->once())->method('html')->willReturnCallback(
            function (string $body, int $code = 200) use (&$html, $status): void {
                $this->assertSame($status, $code);
                $html = $body;
            }
        );

        (new Runner($this->container))->execute();

        return $html;
    }

    private function xpath(string $html): DOMXPath
    {
        $document = new DOMDocument();
        $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
        return new DOMXPath($document);
    }

    private function queryParams(string $url): array
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $params);
        return $params;
    }
}
