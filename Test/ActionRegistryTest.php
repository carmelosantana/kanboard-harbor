<?php

require_once 'tests/units/Base.php';

use Kanboard\Core\Security\Role;
use Kanboard\Plugin\Harbor\Action\ActionRegistry;
use Kanboard\Plugin\Harbor\Controller\SubtaskStatusController;
use Kanboard\Plugin\Harbor\Plugin;
use KanboardTests\units\Base;
use Psr\Log\LoggerInterface;

class ActionRegistryTest extends Base
{
    public function testBrokenListenersAreLoggedAndHarborSubtaskActionsStillLoad(): void
    {
        $hook = $this->container['hook'];
        $hook->on('kit:actions', static fn () => throw new RuntimeException());
        $hook->on('kit:actions', static fn (int $x) => []);
        (new Plugin($this->container))->initialize();
        $projectId = $this->container['projectModel']->create(['name' => 'Harbor']);
        $user = ['id' => 1, 'role' => Role::APP_ADMIN];
        $this->container['userSession']->initialize($user);

        $exceptions = [];
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->exactly(2))->method('warning')->willReturnCallback(
            static function (string $message, array $context) use (&$exceptions): void {
                self::assertStringContainsString('kit:actions', $message);
                $exceptions[] = get_class($context['exception']);
            }
        );
        unset($this->container['logger']);
        $this->container['logger'] = $logger;

        $registry = $this->container['harborActionRegistry'];
        $entity = ['project_id' => $projectId, 'status' => 'todo'];
        $this->assertSame(['subtask.done', 'subtask.start', 'subtask.todo'], array_column(
            $registry->forSlot('subtask-row', $entity, $user),
            'id'
        ));
        $this->assertSame([RuntimeException::class, ArgumentCountError::class], $exceptions);
    }

    public function testWithKeysReturnsValidUniqueDescriptorsAcrossSlots(): void
    {
        $hook = $this->container['hook'];
        $hook->on('kit:actions', fn () => [
            $this->descriptor(),
            $this->descriptor(['id' => 'subtask.unbound', 'key' => null]),
            $this->descriptor(['id' => 'bad id']),
            $this->descriptor(['id' => 'subtask.malformed', 'when' => 'status === done']),
        ]);
        $hook->on('kit:actions', fn () => [
            $this->descriptor(['key' => 'x']),
            $this->descriptor(['id' => 'task.close', 'slot' => 'task-row', 'key' => 'c', 'can' => static fn () => false]),
        ]);

        $registry = new ActionRegistry($this->container);
        $this->assertSame(['subtask.done' => 'd', 'task.close' => 'c'], array_column($registry->withKeys(), 'key', 'id'));
    }

    public function testCollectsValidDescriptorsFromMultipleListenersAndLogsEachRejectionOnce(): void
    {
        $hook = $this->container['hook'];
        $collected = 0;
        $hook->on('kit:actions', function () use (&$collected) {
            $collected++;
            return [
                $this->descriptor(['id' => "subtask.done\n"]),
                $this->descriptor(['risk' => 'unknown']),
                array_diff_key($this->descriptor(), ['stepUp' => true]),
                $this->descriptor(['can' => false]),
                $this->descriptor(['when' => 'status == done or owner_id == 1']),
                $this->descriptor(),
            ];
        });
        $hook->on('kit:actions', fn () => [
            $this->descriptor(['id' => 'subtask.done', 'label' => 'Duplicate']),
            $this->descriptor(['id' => 'subtask.start']),
            $this->descriptor(['id' => 'task.close', 'slot' => 'task-row']),
        ]);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->exactly(6))->method('warning')->with($this->stringContains('kit:actions'));
        unset($this->container['logger']);
        $this->container['logger'] = $logger;

        $registry = new ActionRegistry($this->container);
        for ($i = 0; $i < 2; $i++) {
            $actions = $registry->forSlot('subtask-row', ['status' => 'todo'], ['id' => 1]);
            $this->assertSame(['subtask.done', 'subtask.start'], array_column($actions, 'id'));
            $this->assertSame('Mark done', $actions[0]['label']);
        }
        $this->assertSame(1, $collected);
    }

    public function testStateGuardsDisableActionsAndPermissionsHideThem(): void
    {
        $this->container['hook']->on('kit:actions', fn () => [
            $this->descriptor(),
            $this->descriptor([
                'id' => 'subtask.start',
                'when' => 'status == done and owner_id != 0',
                'can' => static fn (array $entity, array $user): bool => $entity['owner_id'] === $user['id'],
            ]),
            $this->descriptor(['id' => 'subtask.todo', 'when' => 'status == done and owner_id == 0']),
            $this->descriptor(['id' => 'subtask.unknown', 'when' => 'missing != done']),
            $this->descriptor(['id' => 'subtask.malformed', 'when' => 'status == done or owner_id == 1']),
            $this->descriptor(['id' => 'subtask.view', 'when' => '']),
        ]);
        $registry = new ActionRegistry($this->container);
        $entity = ['status' => 'done', 'owner_id' => 1];

        $this->assertSame([
            'subtask.done' => true,
            'subtask.start' => false,
            'subtask.todo' => true,
            'subtask.unknown' => true,
            'subtask.view' => false,
        ], array_column($registry->forSlot('subtask-row', $entity, ['id' => 1]), 'disabled', 'id'));

        $this->assertNotContains('subtask.start', array_column(
            $registry->forSlot('subtask-row', $entity, ['id' => 2]),
            'id'
        ));
    }

    public function testStateSourceIsOptionalAndIndependentOfTheSlot(): void
    {
        $this->container['hook']->on('kit:actions', fn () => [
            $this->descriptor([
                'id' => 'service.stop',
                'slot' => 'service-tile',
                'when' => 'state != stopped and status != pending and permitted == 1',
                'states_from' => ['running' => 1, 'pending' => 2, 'stopped' => 0, 'degraded' => 3],
            ]),
            $this->descriptor(),
        ]);
        $registry = new ActionRegistry($this->container);

        $this->assertSame(['running', 'degraded'], $registry->forSlot(
            'service-tile',
            ['state' => 'pending', 'status' => 'pending', 'permitted' => 1],
            []
        )[0]['states'] ?? null);
        $this->assertArrayNotHasKey('states', $registry->forSlot('subtask-row', [], [])[0]);
    }

    public function testHarborSubtaskActionsDeclareTheirStateSource(): void
    {
        (new Plugin($this->container))->initialize();
        $listeners = $this->container['hook']->getListeners('kit:actions');
        foreach ($listeners[0]() as $descriptor) {
            $this->assertSame(SubtaskStatusController::STATUSES, $descriptor['states_from'] ?? null);
        }
    }

    public function testExecuteChecksCurrentPermissionEvenAfterAnAllowedRender(): void
    {
        $allowed = true;
        $can = static function (array $entity, array $user) use (&$allowed): bool {
            return $allowed && $entity['owner_id'] === $user['id'];
        };
        $this->container['hook']->on('kit:actions', fn () => [$this->descriptor(['can' => $can])]);
        $registry = new ActionRegistry($this->container);
        $entity = ['status' => 'todo', 'owner_id' => 7];
        $user = ['id' => 7];

        $this->assertFalse($registry->forSlot('subtask-row', $entity, $user)[0]['disabled']);
        $allowed = false;
        $this->assertNull($registry->execute('subtask.done', $entity, $user));

        $allowed = true;
        $this->assertNull($registry->execute('subtask.done', $entity, ['id' => 8]));
        $this->assertNull($registry->execute('subtask.missing', $entity, $user));
        // Repeating an authorized action can reach its idempotent controller.
        $entity['status'] = 'done';
        $this->assertSame(
            ['SubtaskStatus', 'set', 'status' => 'done'],
            $registry->execute('subtask.done', $entity, $user)
        );
    }

    public function testThrowingPermissionIsLoggedAndDeniedOnRenderAndExecute(): void
    {
        $this->container['hook']->on('kit:actions', fn () => [$this->descriptor([
            'can' => static fn () => throw new RuntimeException('Permission unavailable'),
        ])]);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->exactly(2))->method('warning')->with($this->stringContains('subtask.done'));
        unset($this->container['logger']);
        $this->container['logger'] = $logger;
        $registry = new ActionRegistry($this->container);

        $this->assertSame([], $registry->forSlot('subtask-row', [], []));
        $this->assertNull($registry->execute('subtask.done', [], []));
    }

    public function testRouteContextComesFromTheEntityAtRenderAndExecute(): void
    {
        $this->container['hook']->on('kit:actions', fn () => [$this->descriptor([
            'route' => ['SubtaskStatus', 'set', 'status' => 'done', 'task_id' => 99],
        ])]);
        $registry = new ActionRegistry($this->container);
        $entity = ['status' => 'todo', 'subtask_id' => 4, 'task_id' => 5, 'project_id' => 6];
        $expected = ['SubtaskStatus', 'set', 'status' => 'done', 'task_id' => 5, 'subtask_id' => 4, 'project_id' => 6];

        $this->assertSame($expected, $registry->forSlot('subtask-row', $entity, [])[0]['route']);
        $this->assertSame($expected, $registry->execute('subtask.done', $entity, []));
    }

    public function testKitExposesOnlyPermittedActionsAsInertJson(): void
    {
        (new Plugin($this->container))->initialize();
        $this->container['userSession']->initialize(['id' => 7]);
        $slot = 'subtask-row" data-unexpected="1';
        $label = '</template><strong>Done &amp; ready</strong>';
        $this->container['hook']->on('kit:actions', fn () => [
            $this->descriptor(['id' => 'test.done', 'slot' => $slot, 'label' => $label, 'can' => static fn ($entity, $user) => $user['id'] === 7]),
            $this->descriptor(['id' => 'test.start', 'slot' => $slot, 'when' => 'status == done']),
            $this->descriptor(['id' => 'test.hidden', 'slot' => $slot, 'can' => static fn () => false]),
        ]);

        $html = $this->container['template']->kit->actions($slot, ['status' => 'todo']);
        $document = new DOMDocument();
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $element = $document->getElementsByTagName('div')->item(0);
        $this->assertSame($slot, $element->getAttribute('data-slot'));
        $this->assertSame('todo', $element->getAttribute('data-state'));
        $this->assertSame('test.done', $element->getAttribute('data-actions'));
        $this->assertFalse($element->hasAttribute('data-unexpected'));
        $this->assertSame(0, $document->getElementsByTagName('strong')->length);
        $this->assertSame(0, $document->getElementsByTagName('script')->length);

        $templates = $element->getElementsByTagName('template');
        $this->assertSame(1, $templates->length);
        $menu = json_decode($templates->item(0)->textContent, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(['test.done', 'test.start'], array_column($menu, 'id'));
        $this->assertSame([$label, 'Mark done'], array_column($menu, 'label'));
        $this->assertSame([false, true], array_column($menu, 'disabled'));
        foreach ($menu as $item) {
            $this->assertSame('?controller=SubtaskStatus&action=set&status=done', $item['url']);
            $this->assertTrue($this->container['token']->validateCSRFToken($item['csrf_token']));
        }
    }

    public function testDockRejectsInvalidDescriptors(): void
    {
        $this->container['hook']->on('kit:actions', fn () => [
            array_diff_key($this->dockDescriptor(['id' => 'dock.no-icon']), ['icon' => true]),
            $this->dockDescriptor(['id' => 'dock.when', 'when' => 'status == todo']),
            $this->dockDescriptor(['id' => 'dock.risk', 'risk' => 'consequential']),
            $this->dockDescriptor(['id' => 'dock.step-up', 'stepUp' => true]),
            $this->dockDescriptor(['id' => 'dock.phone', 'phone' => 'yes']),
            $this->dockDescriptor(['id' => 'dock.order', 'order' => '1']),
            $this->dockDescriptor(['id' => 'dock.relative', 'panel' => '//evil.test/x']),
            $this->dockDescriptor(['id' => 'dock.absolute', 'panel' => 'https://evil.test/x']),
        ]);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->exactly(8))->method('warning')->with($this->stringContains('kit:actions'));
        unset($this->container['logger']);
        $this->container['logger'] = $logger;

        $this->assertSame([], (new ActionRegistry($this->container))->forDock([]));
    }

    /** @dataProvider dockRoutes */
    public function testDockValidatesStringRoutes(array|string $route, bool $accepted): void
    {
        $this->container['hook']->on('kit:actions', fn () => [$this->dockDescriptor(['route' => $route])]);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->exactly($accepted ? 0 : 1))->method('warning')->with($this->stringContains('kit:actions'));
        unset($this->container['logger']);
        $this->container['logger'] = $logger;

        $actions = (new ActionRegistry($this->container))->forDock([]);

        $this->assertSame($accepted ? [$route] : [], array_column($actions, 'route'));
    }

    public static function dockRoutes(): array
    {
        return [
            'script scheme' => ['javascript:alert(1)', false],
            'leading space' => [' JavaScript:x', false],
            'leading control' => ["\x01javascript:x", false],
            'data scheme' => ['data:text/html,x', false],
            'blob scheme' => ['blob:x', false],
            'vbscript scheme' => ['vbscript:x', false],
            'protocol relative' => ['//evil.test/x', false],
            'backslash relative' => ['/\evil.test', false],
            'tab in origin-relative route' => ["/\t/evil.test", false],
            'embedded tab' => ["java\tscript:x", false],
            'space in path' => ['/board/my project', false],
            'backslash in path' => ['/board\1', false],
            'absolute URL without host' => ['https:///board/1', false],
            'origin relative' => ['/board/1', true],
            'https URL' => ['https://example.test/x', true],
            'mixed-case http scheme' => ['HtTp://example.test/x', true],
            'route array' => [['BoardView', 'show', 'project_id' => 1], true],
        ];
    }

    /** @dataProvider invalidDockPanels */
    public function testDockRejectsInvalidStringPanels(string $panel): void
    {
        $this->container['hook']->on('kit:actions', fn () => [$this->dockDescriptor(['panel' => $panel])]);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning')->with($this->stringContains('kit:actions'));
        unset($this->container['logger']);
        $this->container['logger'] = $logger;

        $this->assertSame([], (new ActionRegistry($this->container))->forDock([]));
    }

    public static function invalidDockPanels(): array
    {
        return [
            'backslash relative' => ['/\evil.test'],
            'tab in origin-relative panel' => ["/\t/evil.test"],
            'space in path' => ['/board/my project'],
        ];
    }

    public function testDockKeysDropReservedModifierAndDuplicateKeysButKeepTheAction(): void
    {
        $this->container['hook']->on('kit:actions', fn () => [
            $this->dockDescriptor(['id' => 'dock.a', 'key' => '=']),
            $this->dockDescriptor(['id' => 'dock.b', 'key' => '/']),
            $this->dockDescriptor(['id' => 'dock.c', 'key' => 'ctrl+k']),
        ]);
        $this->container['hook']->on('kit:actions', fn () => [
            $this->dockDescriptor(['id' => 'dock.d', 'key' => '=']),
            $this->dockDescriptor(['id' => 'dock.e', 'key' => 'ab']),
        ]);
        $warnings = [];
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->exactly(4))->method('warning')->willReturnCallback(
            static function (string $message) use (&$warnings): void {
                $warnings[] = $message;
            }
        );
        unset($this->container['logger']);
        $this->container['logger'] = $logger;
        $registry = new ActionRegistry($this->container);

        $this->assertSame([
            'dock.a' => '=',
            'dock.b' => null,
            'dock.c' => null,
            'dock.d' => null,
            'dock.e' => null,
        ], array_column($registry->forDock([]), 'key', 'id'));
        $this->assertSame(['dock.a'], array_column($registry->withKeys(), 'id'));
        $registry->forDock([]);
        $this->assertEqualsCanonicalizing([
            'Harbor dropped dock key for dock.b.',
            'Harbor dropped dock key for dock.c.',
            'Harbor dropped dock key for dock.d.',
            'Harbor dropped dock key for dock.e.',
        ], $warnings);
    }

    public function testForDockAssignsDuplicateKeysAmongPermittedActionsInRegistrationOrder(): void
    {
        $this->container['hook']->on('kit:actions', fn () => [
            $this->dockDescriptor([
                'id' => 'dock.h', 'key' => '=',
                'can' => static fn (array $entity, array $user): bool => $user['id'] === 2,
            ]),
            $this->dockDescriptor(['id' => 'dock.v', 'key' => '=', 'order' => 5]),
        ]);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning')->with('Harbor dropped dock key for dock.v.');
        unset($this->container['logger']);
        $this->container['logger'] = $logger;
        $registry = new ActionRegistry($this->container);

        $this->assertSame(['dock.v' => '='], array_column($registry->forDock(['id' => 1]), 'key', 'id'));
        $dockKeys = array_column($registry->forDock(['id' => 2]), 'key', 'id');
        $this->assertSame(['dock.v' => null, 'dock.h' => '='], $dockKeys);
        $this->assertSame(array_column($registry->withKeys(), 'key', 'id'), array_filter(
            $dockKeys,
            static fn (?string $key): bool => $key !== null
        ));
    }

    public function testForDockSortsByOrderThenLabelAndFiltersCan(): void
    {
        $this->container['hook']->on('kit:actions', fn () => [
            $this->dockDescriptor([
                'id' => 'dock.z', 'order' => 5, 'label' => 'Zed', 'phone' => false, 'panel' => '/dock/zed',
            ]),
            $this->dockDescriptor(['id' => 'dock.y', 'label' => 'Beta', 'panel' => ['Tools', 'beta']]),
            $this->dockDescriptor([
                'id' => 'dock.x', 'label' => 'alpha',
                'can' => static fn (array $entity, array $user): bool => $entity === [] && $user['id'] === 7,
            ]),
            $this->dockDescriptor(['id' => 'dock.w', 'order' => 5, 'can' => static fn () => false]),
        ]);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())->method('warning');
        unset($this->container['logger']);
        $this->container['logger'] = $logger;

        $actions = (new ActionRegistry($this->container))->forDock(['id' => 7]);

        $this->assertSame(['dock.z', 'dock.x', 'dock.y'], array_column($actions, 'id'));
        $this->assertSame([5, 100, 100], array_column($actions, 'order'));
        $this->assertSame([false, true, true], array_column($actions, 'phone'));
        $this->assertSame('/dock/zed', $actions[0]['panel']);
        $this->assertSame(['Tools', 'beta'], $actions[2]['panel']);
    }

    public function testNonDockSlotsUnchanged(): void
    {
        $this->container['hook']->on('kit:actions', fn () => [$this->descriptor()]);
        $registry = new ActionRegistry($this->container);

        $actions = $registry->forSlot('subtask-row', ['status' => 'todo'], []);

        $this->assertSame(['subtask.done'], array_column($actions, 'id'));
        $this->assertFalse($actions[0]['disabled']);
        $this->assertArrayNotHasKey('icon', $actions[0]);
    }

    private function dockDescriptor(array $overrides): array
    {
        return $this->descriptor($overrides + ['slot' => 'dock', 'icon' => 'calculator', 'when' => '', 'key' => null]);
    }

    private function descriptor(array $overrides = []): array
    {
        return array_replace([
            'id' => 'subtask.done',
            'label' => 'Mark done',
            'slot' => 'subtask-row',
            'key' => 'd',
            'when' => 'status != done',
            'route' => ['SubtaskStatus', 'set', 'status' => 'done'],
            'risk' => 'reversible',
            'stepUp' => false,
            'can' => static fn (array $entity, array $user): bool => true,
        ], $overrides);
    }
}
