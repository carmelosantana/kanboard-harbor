<?php

namespace Kanboard\Plugin\Harbor\Controller;

use InvalidArgumentException;
use Kanboard\Controller\BaseController;
use Kanboard\Core\Controller\AccessForbiddenException;
use Kanboard\Plugin\Harbor\Panes\Preferences;
use stdClass;

class PanesController extends BaseController
{
    private const MAX_PREFERENCE_ROWS = 50;

    public function save(): void
    {
        $target = $this->preferenceTarget();
        if ($target === null) {
            return;
        }
        [$userId, $key] = $target;

        $body = json_decode($this->request->getBody());
        if (!$body instanceof stdClass) {
            $this->response->json(['error' => 'Invalid preferences'], 400);
            return;
        }

        $clean = Preferences::clean((array) $body, [], []);
        if ($clean === []) {
            $this->response->json(['saved' => true]);
            return;
        }

        if (!$this->userMetadataModel->exists($userId, $key)) {
            $viewCount = count(array_filter(
                array_keys($this->userMetadataModel->getAll($userId)),
                static fn (string $name): bool => str_starts_with($name, 'harbor_panes.')
            ));
            if ($viewCount >= self::MAX_PREFERENCE_ROWS) {
                $this->response->json(['error' => 'too_many_views'], 409);
                return;
            }
        }

        $stored = json_decode($this->userMetadataModel->get($userId, $key));
        $existing = $stored instanceof stdClass ? (array) $stored : [];
        $value = json_encode((object) array_replace($existing, $clean));
        if (!$this->userMetadataModel->save($userId, [$key => $value])) {
            $this->response->json(['error' => 'Failed to save pane preferences'], 500);
            return;
        }

        $this->response->json(['saved' => true]);
    }

    public function reset(): void
    {
        $target = $this->preferenceTarget();
        if ($target === null) {
            return;
        }
        [$userId, $key] = $target;

        if (!$this->userMetadataModel->remove($userId, $key) && $this->userMetadataModel->exists($userId, $key)) {
            $this->response->json(['error' => 'Failed to reset pane preferences'], 500);
            return;
        }

        $this->response->json(['saved' => true]);
    }

    /** @return array{int, string}|null */
    private function preferenceTarget(): ?array
    {
        if (!$this->request->isPost()) {
            $this->response->withHeader('Allow', 'POST')->status(405);
            return null;
        }

        $headerToken = $this->request->getHeader('X-CSRF-Token');
        if ($headerToken === '') {
            $this->checkCSRFForm();
        } elseif (!$this->token->validateCSRFToken($headerToken)) {
            throw new AccessForbiddenException();
        }

        $userId = (int) $this->userSession->getId();
        if ($userId <= 0) {
            throw new AccessForbiddenException();
        }

        $view = $this->request->getStringParam('view');
        try {
            return [$userId, Preferences::viewKey(is_string($view) ? $view : '')];
        } catch (InvalidArgumentException) {
            $this->response->json(['error' => 'Invalid view'], 400);
            return null;
        }
    }
}
