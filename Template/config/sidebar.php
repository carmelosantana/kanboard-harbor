<?php if ($this->user->isAdmin()): ?>
    <li <?= $this->app->checkMenuSelection('HarborAppearanceController', 'show', 'Harbor') ?>>
        <?= $this->url->link(t('Harbor · Appearance'), 'HarborAppearanceController', 'show', ['plugin' => 'Harbor']) ?>
    </li>
    <li <?= $this->app->checkMenuSelection('HarborStyleGuideController', 'show', 'Harbor') ?>>
        <?= $this->url->link(t('Harbor · Style guide'), 'HarborStyleGuideController', 'show', ['plugin' => 'Harbor']) ?>
    </li>
<?php endif ?>
