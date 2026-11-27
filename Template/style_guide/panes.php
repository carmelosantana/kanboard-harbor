<?php

use Kanboard\Plugin\Harbor\Panes\Preferences;

if (isset($readerItem)):
?>
    <div data-slot="reader-header">
        <h2><?= $this->text->e($readerItem['title']) ?></h2>
        <div class="byline">
            <span class="who"><?= $this->text->e($readerItem['meta']) ?></span>
            <span class="when"><?= $this->text->e($readerItem['date']) ?></span>
        </div>
    </div>
    <?php if (isset($readerItem['snippet'])): ?>
        <div class="reader-body"><p><?= $this->text->e($readerItem['snippet']) ?></p></div>
    <?php endif ?>
    <?php return ?>
<?php endif ?>

<?php
$read = $this->url->to('HarborStyleGuideController', 'show', ['plugin' => 'Harbor', 'sample' => 'pane-read']);
$mailSources = [
    ['items' => [
        ['id' => 'inbox', 'label' => 'Inbox', 'icon' => '▣', 'count' => 12, 'current' => true, 'unread' => true],
        ['id' => 'star', 'label' => 'Flagged', 'icon' => '★', 'count' => 3],
        ['id' => 'sent', 'label' => 'Sent', 'icon' => '➤'],
        ['id' => 'drafts', 'label' => 'Drafts', 'icon' => '✎', 'count' => 1],
        ['id' => 'archive', 'label' => 'Archive', 'icon' => '□'],
        ['id' => 'trash', 'label' => 'Trash', 'icon' => '×'],
    ]],
    ['group' => 'Projects', 'items' => [
        ['id' => 'harbor', 'label' => 'Harbor', 'count' => 4, 'unread' => true],
        ['id' => 'foreman', 'label' => 'Foreman'],
        ['id' => 'deed', 'label' => 'Deed', 'count' => 1, 'unread' => true],
    ]],
];
$chatSources = [
    ['group' => 'Channels', 'items' => [
        ['id' => 'general', 'label' => 'general', 'icon' => '#'],
        ['id' => 'release-wave', 'label' => 'release-wave', 'icon' => '#', 'count' => 5, 'current' => true, 'unread' => true],
        ['id' => 'design', 'label' => 'design', 'icon' => '#', 'count' => 2, 'unread' => true],
        ['id' => 'random', 'label' => 'random', 'icon' => '#'],
    ]],
    ['group' => 'Direct', 'items' => [
        ['id' => 'rosa', 'label' => 'Rosa Vance'],
        ['id' => 'theo', 'label' => 'Theo Park', 'count' => 1, 'unread' => true],
        ['id' => 'imani', 'label' => 'Imani Cole'],
    ]],
];
?>
<section id="style-guide-panes">
    <h3><?= e('Panes') ?></h3>
    <h4><?= e('Mail') ?></h4>
    <?= $this->kit->paneShell('style-guide-mail', ['sources' => $mailSources, 'items' => $mailItems, 'read' => $read], ['defaults' => Preferences::MAIL]) ?>
    <h4><?= e('Chat') ?></h4>
    <?= $this->kit->paneShell('style-guide-chat', ['sources' => $chatSources, 'items' => $chatItems, 'read' => $read], ['defaults' => Preferences::CHAT]) ?>
</section>
