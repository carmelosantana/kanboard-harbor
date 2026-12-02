<?php

require_once 'tests/units/Base.php';

use Kanboard\Core\Controller\AccessForbiddenException;
use Kanboard\Core\Http\Request;
use Kanboard\Core\Http\Response;
use Kanboard\Plugin\Harbor\Controller\KeysController;
use Kanboard\Plugin\Harbor\Plugin;
use KanboardTests\units\Base;

class KeysControllerTest extends Base
{
    public function testGetIsRejectedEvenWithAValidToken(): void
    {
        [$controller, $response] = $this->prepareRequest('off', method: 'GET');
        $response->expects($this->once())->method('withHeader')->with('Allow', 'POST')->willReturnSelf();
        $response->expects($this->once())->method('status')->with(405);

        $controller->set();

        $this->assertPreferenceIsUnset();
    }

    /** @dataProvider invalidTokens */
    public function testInvalidTokenIsForbiddenWithoutWriting(?string $csrf): void
    {
        [$controller] = $this->prepareRequest('off', csrf: $csrf);
        $this->expectException(AccessForbiddenException::class);

        try {
            $controller->set();
        } finally {
            $this->assertPreferenceIsUnset();
        }
    }

    public static function invalidTokens(): array
    {
        return ['missing' => [null], 'mismatched' => ['invalid']];
    }

    public function testGuestCannotSaveEvenWithAValidToken(): void
    {
        [$controller] = $this->prepareRequest('off', loggedIn: false);
        $this->expectException(AccessForbiddenException::class);

        $controller->set();
    }

    public function testInvalidModeReturnsBadRequestWithoutWriting(): void
    {
        [$controller, $response] = $this->prepareRequest('maybe');
        $response->expects($this->once())->method('json')->with($this->anything(), 400);

        $controller->set();

        $this->assertPreferenceIsUnset();
    }

    public function testOffSavesForTheSessionUserAndReturnsToThePage(): void
    {
        $otherUser = $this->container['userModel']->create(['username' => 'keys-other']);
        $metadata = $this->container['userMetadataModel'];
        $metadata->save($otherUser, ['kit.single_keys' => '1']);
        [$controller, $response] = $this->prepareRequest('off', returnTo: '/board/1', postedUserId: $otherUser);
        $response->expects($this->once())->method('redirect')->with('/board/1');

        $controller->set();

        $this->assertSame('0', $metadata->getAll(1)['kit.single_keys']);
        $this->assertSame('1', $metadata->getAll($otherUser)['kit.single_keys']);
    }

    /** @dataProvider externalReturnUrls */
    public function testOnSavesAndRedirectsExternalReturnUrlsToTheDashboard(string $returnTo): void
    {
        [$controller, $response] = $this->prepareRequest('on', returnTo: $returnTo);
        $metadata = $this->container['userMetadataModel'];
        $metadata->save(1, ['kit.single_keys' => '0']);
        $response->expects($this->once())->method('redirect')->with('/kanboard/?controller=DashboardController&action=show');

        $controller->set();

        $this->assertSame('1', $metadata->getAll(1)['kit.single_keys']);
    }

    public static function externalReturnUrls(): array
    {
        return ['protocol-relative' => ['//evil.test'], 'absolute' => ['https://evil.test']];
    }

    public function testCleanRouteResolvesToTheKeysController(): void
    {
        $this->container['route']->enable();
        (new Plugin($this->container))->initialize();

        $this->assertSame(
            ['controller' => 'KeysController', 'action' => 'set', 'plugin' => 'Harbor'],
            $this->container['route']->findRoute('harbor/keys/off')
        );
        $this->assertSame('off', $this->container['request']->getStringParam('mode'));
    }

    private function assertPreferenceIsUnset(): void
    {
        $this->assertFalse($this->container['userMetadataModel']->exists(1, 'kit.single_keys'));
    }

    private function prepareRequest(
        string $mode,
        string|true|null $csrf = true,
        string $method = 'POST',
        string $returnTo = '',
        bool $loggedIn = true,
        ?int $postedUserId = null
    ): array {
        if ($loggedIn) {
            $this->container['userSession']->initialize($this->container['userModel']->getById(1));
        }
        $post = ['return_to' => $returnTo, 'user_id' => $postedUserId];
        if ($csrf !== null) {
            $post['csrf_token'] = $csrf === true ? $this->container['token']->getCSRFToken() : $csrf;
        }
        unset($this->container['request']);
        $this->container['request'] = new Request($this->container, [
            'REQUEST_METHOD' => $method,
            'PHP_SELF' => '/kanboard/index.php',
        ], ['mode' => $mode], $post);

        $response = $this->createMock(Response::class);
        unset($this->container['response']);
        $this->container['response'] = $response;

        return [new KeysController($this->container), $response];
    }
}
