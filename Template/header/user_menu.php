<?php

use Kanboard\Plugin\Harbor\Shell\UserMenuRows;
use Kanboard\Plugin\Harbor\Theme\ThemeResolver;

$harborUserId = $this->user->getId();
$harborName = $this->user->getFullname();
$harborTheme = $this->user->getTheme();
$harborDensity = ThemeResolver::isCompact($this->model->userMetadataModel, $harborUserId) ? 'compact' : 'comfortable';
$harborKeys = ThemeResolver::singleKeysOn($this->model->userMetadataModel, $harborUserId) ? 'on' : 'off';
$harborGroups = [
    [t('Theme'), 'Harbor', 'ThemeController', 'set', $harborTheme, ['light' => t('Light'), 'dark' => t('Dark'), 'auto' => t('Auto')]],
    [t('Density'), 'Harbor', 'DensityController', 'set', $harborDensity, ['comfortable' => t('Comfortable'), 'compact' => t('Compact')]],
    [t('Single-key shortcuts'), 'Harbor', 'KeysController', 'set', $harborKeys, ['on' => t('On'), 'off' => t('Off')]],
];
foreach (UserMenuRows::fromHook($this->app->hook, $this->app->logger)->all() as $harborRow) {
    $harborGroups[] = [$harborRow['label'], $harborRow['plugin'], $harborRow['controller'], $harborRow['action'], $harborRow['current'], $harborRow['options']];
}
?>
<button type="button" data-slot="user-menu-trigger" popovertarget="harbor-user-menu"
        aria-label="<?= $this->text->e(t('Account: %s', $harborName)) ?>" title="<?= $this->text->e($harborName) ?>">
    <?= $this->avatar->currentUserSmall('avatar-inline') ?>
</button>
<div id="harbor-user-menu" popover data-slot="user-menu" aria-label="<?= $this->text->e(t('Account')) ?>">
    <div data-slot="user-menu-identity">
        <strong><?= $this->text->e($harborName) ?></strong>
        <span><?= $this->text->e($this->app->userSession->getUsername()) ?></span>
    </div>
    <ul role="list">
        <li><?= $this->url->icon('user', t('My profile'), 'UserViewController', 'show', ['user_id' => $harborUserId]) ?></li>
        <?= $extras ?>
    </ul>
    <form method="post" data-slot="user-menu-appearance" aria-label="<?= $this->text->e(t('Appearance')) ?>">
        <?= $this->form->csrf() ?>
        <?= $this->form->hidden('return_to', ['return_to' => $_SERVER['REQUEST_URI'] ?? '']) ?>
        <?php foreach ($harborGroups as [$harborLabel, $harborPlugin, $harborController, $harborAction, $harborCurrent, $harborOptions]): ?>
            <div role="group" aria-label="<?= $this->text->e($harborLabel) ?>">
                <span><?= $this->text->e($harborLabel) ?></span>
                <span data-slot="segmented">
                    <?php foreach ($harborOptions as $harborMode => $harborOption): ?>
                        <button type="submit"
                                formaction="<?= $this->url->href($harborController, $harborAction, ['plugin' => $harborPlugin, 'mode' => (string) $harborMode]) ?>"
                                aria-pressed="<?= $harborCurrent === (string) $harborMode ? 'true' : 'false' ?>">
                            <?= $this->text->e($harborOption) ?>
                        </button>
                    <?php endforeach ?>
                </span>
            </div>
        <?php endforeach ?>
    </form>
    <ul role="list">
        <li>
            <a href="<?= $this->text->e(sprintf(DOCUMENTATION_URL_PATTERN, '')) ?>" target="_blank" rel="noopener">
                <i class="fa fa-fw fa-life-ring" aria-hidden="true"></i><?= t('Documentation') ?>
            </a>
        </li>
        <?php if (!DISABLE_LOGOUT): ?>
            <li><?= $this->url->icon('sign-out', t('Logout'), 'AuthController', 'logout', [], true) ?></li>
        <?php endif ?>
    </ul>
</div>
