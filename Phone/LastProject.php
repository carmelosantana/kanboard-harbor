<?php

namespace Kanboard\Plugin\Harbor\Phone;

use Kanboard\Core\Base;
use Kanboard\Model\ProjectModel;

final class LastProject extends Base
{
    private const KEY = 'harbor_last_project';

    public function remember(int $userId, int $projectId): void
    {
        if ((int) $this->userMetadataModel->get($userId, self::KEY) !== $projectId) {
            $this->userMetadataModel->save($userId, [self::KEY => $projectId]);
        }
    }

    public function usable(int $userId): int
    {
        // Core checks project access for the current session.
        if ($userId <= 0 || $userId !== $this->userSession->getId()) {
            return 0;
        }

        $projectId = (int) $this->userMetadataModel->get($userId, self::KEY);
        if ($projectId <= 0) {
            return 0;
        }

        $project = $this->projectModel->getById($projectId);
        if ((int) ($project['is_active'] ?? 0) !== ProjectModel::ACTIVE
            || !$this->helper->user->hasProjectAccess('TaskCreationController', 'show', $projectId)) {
            return 0;
        }

        return $projectId;
    }

    /** @return array<int, string> */
    public function taskCreationProjects(int $userId): array
    {
        return array_filter(
            $this->projectUserRoleModel->getActiveProjectsByUser($userId),
            fn (int $projectId): bool => $this->helper->user->hasProjectAccess('TaskCreationController', 'show', $projectId),
            ARRAY_FILTER_USE_KEY
        );
    }
}
