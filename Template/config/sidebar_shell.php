<?php

use Kanboard\Plugin\Harbor\Shell\MenuItems;
use Kanboard\Plugin\Harbor\Theme\TemplateChain;

ob_start();
try {
    include TemplateChain::previous($this, 'config/sidebar');
} catch (Throwable $exception) {
    ob_end_clean();
    throw $exception;
}
$harborSidebar = ob_get_clean();

if (!preg_match('~<ul\b[^>]*>(.*)</ul>~s', $harborSidebar, $harborMatch)) {
    echo $harborSidebar;
    return;
}

// Core's pages keep their order. Plugin pages follow, A to Z by plugin; a plugin's own pages stay together.
$harborItems = MenuItems::parse($harborMatch[1]);
$harborHooked = count(MenuItems::parse($this->hook->render('template:config:sidebar')));
$harborCore = array_slice($harborItems, 0, count($harborItems) - $harborHooked);
$harborPlugins = array_slice($harborItems, count($harborItems) - $harborHooked);
$harborKey = static fn (array $item): string =>
    strtolower(preg_split('/[^\p{L}\p{N}]+/u', $item['heading'] ?: $item['label'], 2, PREG_SPLIT_NO_EMPTY)[0] ?? '');
$harborOrder = array_keys($harborPlugins);
usort($harborOrder, static fn (int $a, int $b): int =>
    strcmp($harborKey($harborPlugins[$a]), $harborKey($harborPlugins[$b])) ?: $a <=> $b);
?>
<div class="sidebar" data-slot="settings-nav">
    <input type="search" data-nav-filter hidden autocomplete="off" spellcheck="false"
           placeholder="<?= $this->text->e(t('Find a setting')) ?>" aria-label="<?= $this->text->e(t('Find a setting')) ?>">
    <?php if ($harborPlugins !== []): ?>
        <h2><?= t('Kanboard') ?></h2>
    <?php endif ?>
    <ul>
        <?php foreach ($harborCore as $harborItem): ?>
            <?= $harborItem['html'] ?>
        <?php endforeach ?>
    </ul>
    <?php if ($harborPlugins !== []): ?>
        <h2><?= t('Plugins') ?></h2>
        <ul>
            <?php foreach ($harborOrder as $harborIndex): ?>
                <?= $harborPlugins[$harborIndex]['html'] ?>
            <?php endforeach ?>
        </ul>
    <?php endif ?>
    <p data-nav-empty hidden><?= t('No settings match.') ?></p>
</div>
