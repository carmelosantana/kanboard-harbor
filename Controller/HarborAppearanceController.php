<?php

namespace Kanboard\Plugin\Harbor\Controller;

use Kanboard\Controller\BaseController;
use Kanboard\Core\Controller\AccessForbiddenException;

class HarborAppearanceController extends BaseController
{
    public function show(): void
    {
        if (!$this->userSession->isAdmin()) {
            throw new AccessForbiddenException();
        }

        if ($this->request->isPost()) {
            $this->savePreset();
            return;
        }

        if ($this->request->getMethod() !== 'GET') {
            $this->response->withHeader('Allow', 'GET, POST')->status(405);
            return;
        }

        $registry = $this->harborPresetRegistry;
        $preset = $registry->resolve($this->configModel->get('harbor_preset'));
        $this->response->html($this->helper->layout->config('Harbor:config/appearance', [
            'title' => t('Settings') . ' &gt; Harbor &gt; ' . t('Appearance'),
            'presets' => array_column($registry->all(), 'label', 'id'),
            'values' => ['preset' => $preset['id']],
        ]));
    }

    private function savePreset(): void
    {
        $this->checkCSRFForm();

        $preset = $this->request->getRawValue('preset');
        if (!is_string($preset) || !isset($this->harborPresetRegistry->all()[$preset])) {
            $this->response->html(t('Invalid preset.'), 400);
            return;
        }

        if ($this->configModel->save(['harbor_preset' => $preset])) {
            $this->flash->success(t('Settings saved successfully.'));
        } else {
            $this->flash->failure(t('Unable to save your settings.'));
        }

        $this->response->redirect($this->helper->url->to('HarborAppearanceController', 'show', ['plugin' => 'Harbor']));
    }
}
