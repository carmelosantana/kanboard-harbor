<?php

if (!$signedIn) {
    return;
}

$tabs = [
    'dashboard' => [t('Dashboard'), 'dashboard', $this->url->href('DashboardController', 'show')],
    'boards' => [t('Boards'), 'columns', $this->url->href('ProjectListController', 'show')],
    'search' => [t('Search'), 'search', $this->url->href('SearchController', 'index')],
];

$newUrl = match (true) {
    $projectId > 0 => $this->url->href('TaskCreationController', 'show', ['project_id' => $projectId]),
    $lastProjectId > 0 => $this->url->href('PhoneController', 'newTask', ['plugin' => 'Harbor']),
    default => null,
};

$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

?>
<nav data-slot="tab-bar" aria-label="<?= $this->text->e(t('Main')) ?>" data-label-prev="<?= $this->text->e(t('Previous column')) ?>" data-label-next="<?= $this->text->e(t('Next column')) ?>">
    <?php foreach ($tabs as $id => [$label, $icon, $url]): ?>
        <a data-slot="tab" data-tab="<?= $id ?>" href="<?= $url ?>"<?= $active === $id ? ' aria-current="page"' : '' ?>>
            <i class="fa fa-<?= $icon ?>" aria-hidden="true"></i>
            <?= $this->text->e($label) ?>
        </a>
    <?php endforeach ?>
    <?php if ($newUrl !== null): ?>
        <a data-slot="tab" data-tab="new" class="js-modal-large" href="<?= $newUrl ?>"<?= $active === 'new' ? ' aria-current="page"' : '' ?>>
            <i class="fa fa-plus js-modal-large" aria-hidden="true"></i>
            <?= $this->text->e(t('New')) ?>
        </a>
    <?php else: ?>
        <button type="button" data-slot="tab" data-tab="new" aria-controls="harbor-phone-new" aria-haspopup="dialog"<?= $active === 'new' ? ' aria-current="page"' : '' ?>>
            <i class="fa fa-plus" aria-hidden="true"></i>
            <?= $this->text->e(t('New')) ?>
        </button>
    <?php endif ?>
    <?php if ($dockActions !== []): ?>
        <button type="button" data-slot="tab" data-tab="quick" aria-controls="harbor-phone-quick" aria-haspopup="dialog">
            <i class="fa fa-bolt" aria-hidden="true"></i>
            <?= $this->text->e(t('Quick')) ?>
        </button>
    <?php endif ?>
    <button type="button" data-slot="tab" data-tab="me" aria-controls="harbor-phone-me" aria-haspopup="dialog"<?= $active === 'me' ? ' aria-current="page"' : '' ?>>
        <i class="fa fa-user" aria-hidden="true"></i>
        <?= $this->text->e(t('Me')) ?>
    </button>
</nav>
<?php if ($dockActions !== []): ?>
    <div id="harbor-phone-quick" data-slot="phone-sheet" hidden role="dialog" aria-label="<?= $this->text->e(t('Quick actions')) ?>">
        <ul>
            <?php foreach ($dockActions as $action): ?>
                <li>
                    <a data-dock-action="<?= $escape($action['id']) ?>"
                       href="<?= $escape($action['route']) ?>"
                       aria-label="<?= $escape($action['label']) ?>"
                       <?php if (isset($action['panel'])): ?>data-panel="<?= $escape($action['panel']) ?>"<?php endif ?>>
                        <i class="fa fa-<?= $escape($action['icon']) ?>" aria-hidden="true"></i>
                        <?= $escape($action['label']) ?>
                    </a>
                </li>
            <?php endforeach ?>
        </ul>
    </div>
<?php endif ?>
<div id="harbor-phone-me" data-slot="phone-sheet" hidden role="dialog" aria-label="<?= $this->text->e(t('Me')) ?>">
    <ul data-part="menu"></ul>
    <?php if ($apps !== []): ?>
        <h2><?= $this->text->e(t('Apps')) ?></h2>
        <ul data-part="apps">
            <?php foreach ($apps as $app): ?>
                <li>
                    <a href="<?= htmlspecialchars($app['url'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
                        <i class="fa fa-<?= $this->text->e($app['icon']) ?>" aria-hidden="true"></i>
                        <?= $this->text->e($app['label']) ?>
                    </a>
                </li>
            <?php endforeach ?>
        </ul>
    <?php endif ?>
</div>
<?php if ($newUrl === null): ?>
    <div id="harbor-phone-new" data-slot="phone-sheet" hidden role="dialog" aria-label="<?= $this->text->e(t('New task in')) ?>">
        <?= $this->render('Harbor:kit/new_task_picker', ['projects' => $projects]) ?>
    </div>
<?php endif ?>
