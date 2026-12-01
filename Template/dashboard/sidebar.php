<li <?= $this->app->checkMenuSelection('HarborInboxController', 'show', 'Harbor') ?>>
    <?= $this->url->link(t('Inbox'), 'HarborInboxController', 'show', ['plugin' => 'Harbor']) ?>
</li>
