<?php

require_once 'tests/units/Base.php';

use Kanboard\Core\Controller\AccessForbiddenException;
use Kanboard\Core\Http\Request;
use Kanboard\Core\Http\Response;
use Kanboard\Plugin\Harbor\Controller\PanesController;
use Kanboard\Plugin\Harbor\Plugin;
use KanboardTests\units\Base;

class PanesControllerTest extends Base
{
    private const MAIL_KEY = 'harbor_panes.mail.inbox';

    public function testSaveWithValidHeaderTokenClampsPreferencesForTheActingUser(): void
    {
        [$controller, $response] = $this->prepareRequest('{"layout":"columns","--nav-w":"9999px"}');
        $otherUser = $this->container['userModel']->create(['username' => 'panes-other']);
        $metadata = $this->container['userMetadataModel'];
        $metadata->save($otherUser, [self::MAIL_KEY => '{"layout":"stacked"}']);
        $response->expects($this->once())->method('json')->with(['saved' => true]);

        $controller->save();

        $this->assertSame('{"layout":"columns","--nav-w":"400px"}', $metadata->get(1, self::MAIL_KEY));
        $this->assertSame('{"layout":"stacked"}', $metadata->get($otherUser, self::MAIL_KEY));
    }

    public function testPartialChatSaveStoresOnlyPostedPreferences(): void
    {
        [$controller, $response] = $this->prepareRequest('{"layout":"columns"}', view: 'chat.channel');
        $response->expects($this->once())->method('json')->with(['saved' => true]);

        $controller->save();

        $this->assertSame('{"layout":"columns"}', $this->container['userMetadataModel']->get(1, 'harbor_panes.chat.channel'));
    }

    public function testInvalidChatReaderPreferenceDoesNotCreateMetadata(): void
    {
        [$controller, $response] = $this->prepareRequest('{"reader":"bogus"}', view: 'chat.channel');
        $response->expects($this->once())->method('json')->with(['saved' => true]);

        $controller->save();

        $this->assertSame([], $this->container['userMetadataModel']->getAll(1));
    }

    public function testSaveDropsInvalidLayoutAndKeepsValidWidth(): void
    {
        [$controller, $response] = $this->prepareRequest('{"layout":"x","--nav-w":"300px"}');
        $response->expects($this->once())->method('json')->with(['saved' => true]);

        $controller->save();

        $this->assertSame('{"--nav-w":"300px"}', $this->container['userMetadataModel']->get(1, self::MAIL_KEY));
    }

    public function testPartialSaveUpdatesLayoutAndKeepsStoredWidth(): void
    {
        [$controller, $response] = $this->prepareRequest('{"layout":"columns"}');
        $metadata = $this->container['userMetadataModel'];
        $metadata->save(1, [self::MAIL_KEY => '{"layout":"stacked","--nav-w":"300px"}']);
        $response->expects($this->once())->method('json')->with(['saved' => true]);

        $controller->save();

        $this->assertSame('{"layout":"columns","--nav-w":"300px"}', $metadata->get(1, self::MAIL_KEY));
    }

    public function testEmptyPreferencesDoNotCreateMetadata(): void
    {
        [$controller, $response] = $this->prepareRequest('{}');
        $response->expects($this->once())->method('json')->with(['saved' => true]);

        $controller->save();

        $this->assertSame([], $this->container['userMetadataModel']->getAll(1));
    }

    public function testNewViewIsRejectedAtThePreferenceRowLimit(): void
    {
        [$controller, $response] = $this->prepareRequest(view: 'view-new');
        $metadata = $this->container['userMetadataModel'];
        $values = ['unrelated' => 'kept'];
        for ($index = 0; $index < 50; $index++) {
            $values['harbor_panes.view-' . $index] = '{"layout":"stacked"}';
        }
        $metadata->save(1, $values);
        $response->expects($this->once())->method('json')->with(['error' => 'too_many_views'], 409);

        $controller->save();

        $this->assertFalse($metadata->exists(1, 'harbor_panes.view-new'));
        $this->assertSame('kept', $metadata->get(1, 'unrelated'));
    }

    public function testExistingViewCanBeSavedAtThePreferenceRowLimit(): void
    {
        [$controller, $response] = $this->prepareRequest('{"layout":"columns"}', view: 'view-0');
        $metadata = $this->container['userMetadataModel'];
        $values = [];
        for ($index = 0; $index < 50; $index++) {
            $values['harbor_panes.view-' . $index] = '{"layout":"stacked"}';
        }
        $metadata->save(1, $values);
        $response->expects($this->once())->method('json')->with(['saved' => true]);

        $controller->save();

        $this->assertSame('{"layout":"columns"}', $metadata->get(1, 'harbor_panes.view-0'));
    }

    /** @dataProvider actions */
    public function testGetIsRejectedEvenWithAValidToken(string $action): void
    {
        [$controller, $response] = $this->prepareRequest(method: 'GET');
        $response->expects($this->once())->method('withHeader')->with('Allow', 'POST')->willReturnSelf();
        $response->expects($this->once())->method('status')->with(405);

        $controller->$action();

        $this->assertSame([], $this->container['userMetadataModel']->getAll(1));
    }

    /** @dataProvider actions */
    public function testMissingTokenIsForbiddenWithoutWriting(string $action): void
    {
        [$controller] = $this->prepareRequest(csrf: false);
        $metadata = $this->container['userMetadataModel'];
        $original = [self::MAIL_KEY => '{"layout":"stacked"}'];
        $metadata->save(1, $original);
        $this->expectException(AccessForbiddenException::class);

        try {
            $controller->$action();
        } finally {
            $this->assertSame($original, $metadata->getAll(1));
        }
    }

    public function testGuestIsForbiddenEvenWithAValidToken(): void
    {
        [$controller] = $this->prepareRequest(loggedIn: false);
        $this->expectException(AccessForbiddenException::class);

        $controller->save();
    }

    public function testWrongHeaderTokenIsForbiddenWithoutWriting(): void
    {
        [$controller] = $this->prepareRequest(csrf: false, headerToken: 'wrong-token');
        $this->expectException(AccessForbiddenException::class);

        try {
            $controller->save();
        } finally {
            $this->assertSame([], $this->container['userMetadataModel']->getAll(1));
        }
    }

    /** @dataProvider invalidViews */
    public function testInvalidViewReturnsBadRequestWithoutWriting(string|array $view): void
    {
        [$controller, $response] = $this->prepareRequest(view: $view);
        $response->expects($this->once())->method('json')->with(['error' => 'Invalid view'], 400);

        $controller->save();

        $this->assertSame([], $this->container['userMetadataModel']->getAll(1));
    }

    public function testArrayBodyReturnsBadRequestWithoutWriting(): void
    {
        [$controller, $response] = $this->prepareRequest('[]');
        $response->expects($this->once())->method('json')->with(['error' => 'Invalid preferences'], 400);

        $controller->save();

        $this->assertSame([], $this->container['userMetadataModel']->getAll(1));
    }

    public function testResetAcceptsAFormTokenAndRemovesOnlyTheActingUsersView(): void
    {
        [$controller, $response] = $this->prepareRequest(body: '', formToken: true);
        $otherUser = $this->container['userModel']->create(['username' => 'panes-other']);
        $metadata = $this->container['userMetadataModel'];
        $metadata->save($otherUser, [self::MAIL_KEY => '{"layout":"stacked"}']);
        $metadata->save(1, [self::MAIL_KEY => '{"layout":"columns"}', 'harbor_panes.chat.channel' => '{}']);
        $response->expects($this->once())->method('json')->with(['saved' => true]);

        $controller->reset();

        $this->assertSame(['harbor_panes.chat.channel' => '{}'], $metadata->getAll(1));
        $this->assertSame('{"layout":"stacked"}', $metadata->get($otherUser, self::MAIL_KEY));
    }

    public function testResetSucceedsWhenTheViewHasNoSavedPreferences(): void
    {
        [$controller, $response] = $this->prepareRequest(body: '');
        $response->expects($this->once())->method('json')->with(['saved' => true]);

        $controller->reset();

        $this->assertSame([], $this->container['userMetadataModel']->getAll(1));
    }

    /** @dataProvider actions */
    public function testCleanRoutesResolveToThePanesController(string $action): void
    {
        $route = $this->container['route']->enable();
        (new Plugin($this->container))->initialize();
        $path = 'harbor/panes/mail.inbox' . ($action === 'reset' ? '/reset' : '');

        $this->assertSame(['controller' => 'PanesController', 'action' => $action, 'plugin' => 'Harbor'], $route->findRoute($path));
        $this->assertSame('mail.inbox', $this->container['request']->getStringParam('view'));
    }

    public static function actions(): array
    {
        return [['save'], ['reset']];
    }

    public static function invalidViews(): array
    {
        return [['mail/inbox'], [['mail.inbox']]];
    }

    private function prepareRequest(
        string $body = '{"layout":"columns"}',
        string|array $view = 'mail.inbox',
        bool $csrf = true,
        bool $formToken = false,
        string $method = 'POST',
        bool $loggedIn = true,
        ?string $headerToken = null
    ): array {
        if ($loggedIn) {
            $this->container['userSession']->initialize($this->container['userModel']->getById(1));
        }
        $server = ['REQUEST_METHOD' => $method];
        $post = [];
        if ($csrf) {
            $token = $this->container['token']->getCSRFToken();
            if ($formToken) {
                $post['csrf_token'] = $token;
            } else {
                $server['HTTP_X_CSRF_TOKEN'] = $token;
            }
        }
        if ($headerToken !== null) {
            $server['HTTP_X_CSRF_TOKEN'] = $headerToken;
        }

        $request = $this->getMockBuilder(Request::class)
            ->setConstructorArgs([$this->container, $server, ['view' => $view], $post])
            ->onlyMethods(['getBody'])
            ->getMock();
        $request->method('getBody')->willReturn($body);
        unset($this->container['request']);
        $this->container['request'] = $request;

        $response = $this->createMock(Response::class);
        unset($this->container['response']);
        $this->container['response'] = $response;

        return [new PanesController($this->container), $response];
    }
}
