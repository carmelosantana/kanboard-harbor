<?php

namespace Kanboard\Plugin\Harbor\Controller;

use Kanboard\Controller\BaseController;
use Kanboard\Core\Controller\AccessForbiddenException;

class HarborStyleGuideController extends BaseController
{
    private const MAIL_ITEMS = [
        [
            'id' => 1, 'meta' => 'Rosa Vance', 'date' => '10:42', 'unread' => true, 'tags' => ['Harbor'],
            'title' => 'Retro skin: title bar is 19 rows, not 20',
            'snippet' => 'Measured it again in the emulator. The stripe band starts three rows down and the close box clears one pixel of paper on every side.',
        ],
        [
            'id' => 2, 'meta' => 'Foreman', 'date' => '09:15', 'unread' => true,
            'title' => 'Nightly backup finished — 3 jobs, 0 failed',
            'snippet' => 'All jobs completed in 4m 12s. The next run is scheduled for 02:00. Open the job log for details.',
        ],
        [
            'id' => 3, 'meta' => 'Theo Park', 'date' => '08:03',
            'title' => 'Re: mail plugin — IMAP or local mailbox first?',
            'snippet' => 'I would start with a local mailbox the board can write to, then add IMAP as a source. Threads map to tasks nicely.',
        ],
        [
            'id' => 4, 'meta' => 'Deed', 'date' => 'Yesterday', 'unread' => true, 'tags' => ['Deed'],
            'title' => 'example.org renews in 14 days',
            'snippet' => 'Auto-renew is off for this domain. Renew now or turn auto-renew on from the Deed settings page.',
        ],
        [
            'id' => 5, 'meta' => 'Imani Cole', 'date' => 'Yesterday',
            'title' => 'Splitter feel on touch',
            'snippet' => 'The 9 px hit area is fine with a mouse but thin on a tablet. Could the handle grow while you drag?',
        ],
        [
            'id' => 6, 'meta' => 'Harbor CI', 'date' => 'Mon',
            'title' => 'kanboard-harbor: all checks passed',
            'snippet' => 'Contrast contract, layout test, asset list — green on PHP 8.2 and 8.4.',
        ],
        [
            'id' => 7, 'meta' => 'Wes Okafor', 'date' => 'Mon',
            'title' => 'Density for the item list',
            'snippet' => 'Compact should show at least 24 rows on a laptop screen. Preview rows can stay at two lines of snippet.',
        ],
        [
            'id' => 8, 'meta' => 'Purser', 'date' => 'Sun',
            'title' => 'Invoice #1042 paid',
            'snippet' => 'A payment of 120.00 was recorded against invoice #1042.',
        ],
        [
            'id' => 9, 'meta' => 'Rosa Vance', 'date' => 'Sat',
            'title' => 'Fonts: licences checked',
            'snippet' => 'Pixel Operator is CC0, Cozette is MIT, Silkscreen is OFL. NOTICE file drafted.',
        ],
    ];

    private const CHAT_ITEMS = [
        ['id' => 101, 'meta' => 'Rosa Vance', 'date' => '10:02', 'title' => 'Harbor 2.0.0 is tagged. Directory PR is up.'],
        ['id' => 102, 'meta' => 'Theo Park', 'date' => '10:05', 'title' => 'Nice. Do we cut ModMenu 1.6.0 in the same wave?'],
        ['id' => 103, 'meta' => 'Rosa Vance', 'date' => '10:06', 'title' => 'Yes, Migrate needs it. BattleLobby 1.2.0 too for the conflict rule.'],
        ['id' => 104, 'meta' => 'Imani Cole', 'date' => '10:31', 'title' => 'Three-pane mockups are next. Mail first, then this chat.'],
        ['id' => 105, 'meta' => 'Wes Okafor', 'date' => '10:40', 'title' => 'Can the thread pane stay closed until I open a thread? I never want it by default.'],
    ];

    public function show(): void
    {
        if (!$this->userSession->isAdmin()) {
            throw new AccessForbiddenException();
        }

        $sample = $this->request->getStringParam('sample');
        if ($sample === 'log') {
            $this->response->withoutCache()
                ->withContentType('text/event-stream; charset=utf-8')
                ->withBody(
                    "data: [14:32:08] Snapshot tank/apps/kanboard created\n\n"
                    . "data: [14:32:10] SQLite dump complete (48 MB)\n\n"
                    . "data: [14:32:35] Backup archived\n\n"
                    . "event: done\ndata: complete\n\n"
                )
                ->send();
            return;
        }
        if ($sample === 'pane-read') {
            $id = $this->request->getStringParam('id');
            $items = array_column([...self::MAIL_ITEMS, ...self::CHAT_ITEMS], null, 'id');
            $readerItem = is_string($id) ? ($items[$id] ?? null) : null;
            if ($readerItem === null) {
                $this->response->html('', 404);
                return;
            }
            $this->response->html($this->template->render('Harbor:style_guide/panes', compact('readerItem')));
            return;
        }

        $query = $this->request->getStringParam('search');
        $query = is_string($query) ? trim($query) : '';
        $examples = [
            'neutral' => t('Draft'),
            'success' => t('Current'),
            'warning' => t('Update available'),
            'error' => t('Unavailable'),
        ];
        $matches = array_filter($examples, static fn (string $label): bool => $query === '' || mb_stripos($label, $query) !== false);
        $from = $this->request->getStringParam('from');
        $to = $this->request->getStringParam('to');

        $this->response->html($this->helper->layout->config('Harbor:style_guide/index', [
            'title' => t('Settings') . ' &gt; Harbor &gt; ' . t('Style guide'),
            'query' => $query,
            'matches' => $matches,
            'count' => count($examples),
            'from' => is_string($from) ? $from : null,
            'to' => is_string($to) ? $to : null,
            'mailItems' => self::MAIL_ITEMS,
            'chatItems' => self::CHAT_ITEMS,
            'dockDemoActions' => [
                'calculator' => t('Calculator example'),
                'inbox' => t('Inbox example'),
            ],
        ]));
    }
}
