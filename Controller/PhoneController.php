<?php

namespace Kanboard\Plugin\Harbor\Controller;

use Kanboard\Controller\BaseController;
use Kanboard\Controller\TaskCreationController;
use Kanboard\Core\Controller\AccessForbiddenException;
use Kanboard\Plugin\Harbor\Phone\LastProject;

class PhoneController extends BaseController
{
    public function newTask(): void
    {
        if (!$this->userSession->isLogged()) {
            throw new AccessForbiddenException();
        }

        $userId = $this->userSession->getId();
        $lastProject = new LastProject($this->container);
        $projectId = $lastProject->usable($userId);
        if ($projectId > 0) {
            $this->request->setParams(['project_id' => $projectId]);
            (new TaskCreationController($this->container))->show();
            return;
        }

        $this->response->html($this->helper->layout->app('Harbor:kit/new_task_picker', [
            'title' => t('New task in'),
            'projects' => $lastProject->taskCreationProjects($userId),
        ]));
    }
}
