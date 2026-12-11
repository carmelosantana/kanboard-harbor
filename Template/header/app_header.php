<?php

use Kanboard\Plugin\Harbor\Theme\TemplateChain;

if ($this->user->getId() <= 0) {
    include TemplateChain::previous($this, 'header');
    return;
}

$harborLauncher = $this->app->harborShell->launcher();
?>
<header data-slot="app-header">
    <div class="title-container">
        <?= $this->render('header/title', [
            'project' => $project ?? null,
            'task' => $task ?? null,
            'description' => $description ?? null,
            'title' => $title,
        ]) ?>
    </div>
    <div class="board-selector-container">
        <?php if (!empty($board_selector)): ?>
            <?= $this->render('header/board_selector', ['board_selector' => $board_selector]) ?>
        <?php endif ?>
    </div>
    <div class="menus-container">
        <?= $this->hook->render('template:harbor:header:search') ?>
        <?= $this->hook->render('template:harbor:header:status') ?>
        <?= $this->render('header/creation_dropdown') ?>
        <?= $this->render('header/user_notifications') ?>
        <?= $this->render('Harbor:header/launcher', ['launcher' => $harborLauncher]) ?>
        <?= $this->render('Harbor:header/user_menu', ['extras' => $harborLauncher['extras']]) ?>
    </div>
</header>
