<?php

declare(strict_types=1);

namespace Kanboard\Plugin\Harbor\Inbox;

use Kanboard\Core\Filter\QueryBuilder;
use Kanboard\Filter\ProjectActivityProjectIdsFilter;
use Kanboard\Model\ProjectActivityModel;
use Pimple\Container;

final class ActivityFeed
{
    public const PAGE_SIZE = 50;

    public function __construct(private Container $container)
    {
    }

    /** @return array<int, string> */
    public function projects(int $userId): array
    {
        $ids = $this->container['projectPermissionModel']->getActiveProjectIds($userId);
        $projects = $this->container['projectUserRoleModel']->getActiveProjectsByUser($userId);

        return array_intersect_key($projects, array_flip($ids));
    }

    /** @return array{events: list<array>, hasMore: bool} */
    public function page(int $userId, ?int $projectId, int $page): array
    {
        $page = max(1, $page);
        $ids = $this->container['projectPermissionModel']->getActiveProjectIds($userId);
        if ($ids === [] || ($projectId !== null && !in_array($projectId, $ids, true))
            || $page > intdiv(PHP_INT_MAX, self::PAGE_SIZE)) {
            return ['events' => [], 'hasMore' => false];
        }

        $builder = $this->scopedQuery($projectId === null ? $ids : [$projectId]);
        $idColumn = ProjectActivityModel::TABLE.'.id';
        $query = $builder->getQuery()->desc($idColumn);
        $nextPage = clone $query;
        $query->offset(($page - 1) * self::PAGE_SIZE)->limit(self::PAGE_SIZE);
        $events = $builder->format($this->container['projectActivityEventFormatter']);

        // Probe the next SQL offset because formatting can drop rows from the page.
        $hasMore = $nextPage->offset($page * self::PAGE_SIZE)->findOneColumn($idColumn) !== false;

        return ['events' => $events, 'hasMore' => $hasMore];
    }

    public function find(int $userId, int $eventId): ?array
    {
        $ids = $this->container['projectPermissionModel']->getActiveProjectIds($userId);
        if ($ids === []) {
            return null;
        }

        $builder = $this->scopedQuery($ids);
        $builder->getQuery()->eq(ProjectActivityModel::TABLE.'.id', $eventId);
        $events = $builder->format($this->container['projectActivityEventFormatter']);

        return $events[0] ?? null;
    }

    private function scopedQuery(array $projectIds): QueryBuilder
    {
        return $this->container['projectActivityQuery']
            ->withFilter(new ProjectActivityProjectIdsFilter($projectIds));
    }
}
