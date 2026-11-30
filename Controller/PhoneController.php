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
        $projectId = (new LastProject($this->container))->usable($userId);
        if ($projectId > 0) {
            $this->request->setParams(['project_id' => $projectId]);
            (new TaskCreationController($this->container))->show();
            return;
        }

        $this->response->html($this->template->render('Harbor:kit/new_task_picker', [
            'projects' => $this->projectUserRoleModel->getActiveProjectsByUser($userId),
        ]));
    }
}
