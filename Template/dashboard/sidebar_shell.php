<?php

use Kanboard\Plugin\Harbor\Shell\MenuItems;
use Kanboard\Plugin\Harbor\Theme\TemplateChain;

ob_start();
try {
    include TemplateChain::previous($this, 'dashboard/sidebar');
} catch (Throwable $exception) {
    ob_end_clean();
    throw $exception;
}
$harborSidebar = ob_get_clean();

// Plugin links move to the launcher. Core's own sections and non-link items stay.
if ($this->user->getId() <= 0 || !preg_match('~<ul\b[^>]*>(.*)</ul>~s', $harborSidebar, $harborMatch)) {
    echo $harborSidebar;
    return;
}

$harborItems = MenuItems::parse($harborMatch[1]);
$harborHooked = count(MenuItems::parse($this->hook->render('template:dashboard:sidebar', ['user' => $user])));
$harborCore = count($harborItems) - $harborHooked;
$harborShell = $this->app->harborShell;
?>
<div class="sidebar">
    <ul>
        <?php foreach ($harborItems as $harborIndex => $harborItem): ?>
            <?php if ($harborIndex < $harborCore || !$harborItem['link'] || !$harborShell->isApp($harborItem['url'])): ?>
                <?= $harborItem['html'] ?>
            <?php endif ?>
        <?php endforeach ?>
    </ul>
</div>
