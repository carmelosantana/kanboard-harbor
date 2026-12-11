<?php

use Kanboard\Plugin\Harbor\Shell\Icon;

$harborSections = array_filter([
    t('Apps') => $launcher['user'],
    t('Admin') => $launcher['admin'],
]);
?>
<button type="button" data-slot="launcher-trigger" popovertarget="harbor-launcher"
        aria-label="<?= $this->text->e(t('Apps')) ?>" title="<?= $this->text->e(t('Apps')) ?>">
    <i class="fa fa-th" aria-hidden="true"></i>
</button>
<div id="harbor-launcher" popover data-slot="launcher" aria-label="<?= $this->text->e(t('Apps')) ?>">
    <input type="search" data-launcher-filter autocomplete="off" spellcheck="false"
           placeholder="<?= $this->text->e(t('Find an app')) ?>" aria-label="<?= $this->text->e(t('Find an app')) ?>">
    <?php foreach ($harborSections as $harborHeading => $harborApps): ?>
        <section>
            <h2><?= $this->text->e($harborHeading) ?></h2>
            <ul role="list">
                <?php foreach ($harborApps as $harborApp): ?>
                    <li>
                        <a href="<?= $this->text->e($harborApp['url']) ?>"
                           data-app="<?= $this->text->e($harborApp['id']) ?>"
                           data-keywords="<?= $this->text->e(implode(' ', $harborApp['keywords'])) ?>">
                            <span data-slot="app-icon"><?= Icon::html($harborApp['icon'], $harborApp['iconHtml']) ?></span>
                            <span data-slot="app-label"><?= $this->text->e($harborApp['label']) ?></span>
                        </a>
                    </li>
                <?php endforeach ?>
            </ul>
        </section>
    <?php endforeach ?>
    <p data-launcher-empty hidden><?= t('No apps match.') ?></p>
</div>
