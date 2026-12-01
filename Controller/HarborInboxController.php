<?php

declare(strict_types=1);

namespace Kanboard\Plugin\Harbor\Controller;

use Kanboard\Controller\BaseController;
use Kanboard\Plugin\Harbor\Inbox\ActivityFeed;

class HarborInboxController extends BaseController
{
    public function show(): void
    {
        $userId = $this->userSession->getId();
        $feed = new ActivityFeed($this->container);
        $event = null;
        if ($this->request->getStringParam('item', null) !== null) {
            $event = $feed->find($userId, $this->decimalParam('item') ?? 0);
            if ($event === null) {
                $this->response->html('', 404);
                return;
            }
        }

        $projectId = $this->decimalParam('source');
        $source = $projectId ?? 'all';
        $page = max(1, $this->decimalParam('page') ?? 1);
        $projectNames = $feed->projects($userId);
        $results = $feed->page($userId, $projectId, $page);

        $sources = [
            ['items' => [$this->source('all', t('All activity'), $source)]],
        ];
        if ($projectNames !== []) {
            $projects = [];
            foreach ($projectNames as $id => $name) {
                $projects[] = $this->source($id, $name, $source);
            }
            $sources[] = ['group' => t('Projects'), 'items' => $projects];
        }

        $items = [];
        $listParams = ['source' => $source, 'page' => $page];
        foreach ($results['events'] as $row) {
            $items[] = [
                'id' => $row['id'],
                'title' => $row['event_title'],
                'meta' => $row['author'],
                'snippet' => $row['task']['title'].' · '.($projectNames[$row['project_id']] ?? ''),
                'date' => $this->helper->dt->datetime($row['date_creation']),
                'url' => $this->showUrl($listParams + ['item' => $row['id']]),
            ];
        }

        $pager = [
            'range' => t('Page %d', $page),
            'prev' => $page > 1 ? $this->showUrl(['source' => $source, 'page' => $page - 1]) : null,
            'next' => $results['hasMore'] ? $this->showUrl(['source' => $source, 'page' => $page + 1]) : null,
        ];
        $data = [
            'sources' => $sources,
            'items' => $items,
            'pager' => $pager,
            'selected' => $event['id'] ?? null,
            'readHtml' => $event === null ? null : $this->renderReader($event, $projectNames),
        ];
        $options = [
            'readUrl' => $this->helper->url->to('HarborInboxController', 'read', ['plugin' => 'Harbor']),
            'backUrl' => $this->showUrl($listParams),
            'sourcesUrl' => $this->showUrl($listParams + ['pane' => 'sources']),
            'pane' => $this->request->getStringParam('pane') === 'sources' ? 'sources' : ($event === null ? 'list' : 'reader'),
        ];
        if ($items === []) {
            $options['appBar'] = ['title' => t('No activity yet')];
        }

        $this->response->html($this->helper->layout->app('Harbor:inbox/show', [
            'title' => t('Inbox'),
            'data' => $data,
            'options' => $options,
        ]));
    }

    public function read(): void
    {
        $userId = $this->userSession->getId();
        $feed = new ActivityFeed($this->container);
        $event = $feed->find($userId, $this->decimalParam('id') ?? 0);
        if ($event === null) {
            $this->response->html('', 404);
            return;
        }

        $this->response->html($this->renderReader($event, $feed->projects($userId)));
    }

    private function renderReader(array $event, array $projectNames): string
    {
        return $this->template->render('Harbor:inbox/reader', [
            'event' => $event,
            'projectName' => $projectNames[$event['project_id']] ?? '',
        ]);
    }

    private function source(int|string $id, string $label, int|string $current): array
    {
        return [
            'id' => $id,
            'label' => $label,
            'url' => $this->showUrl(['source' => $id]),
            'current' => $id === $current,
        ];
    }

    private function showUrl(array $params): string
    {
        return $this->helper->url->to('HarborInboxController', 'show', ['plugin' => 'Harbor'] + $params);
    }

    private function decimalParam(string $name): ?int
    {
        $value = $this->request->getStringParam($name);
        return (is_string($value) || is_int($value)) && ctype_digit((string) $value) ? (int) $value : null;
    }
}
