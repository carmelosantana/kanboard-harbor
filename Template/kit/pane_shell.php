<?php
$sizes = [];
foreach (['--nav-w', '--list-w', '--list-h', '--reader-w'] as $property) {
    if (isset($preferences[$property])) {
        $sizes[] = $property . ':' . $preferences[$property];
    }
}
$stacked = $preferences['layout'] === 'stacked';
$flexList = $preferences['flex'] === 'list';
?>
<div data-slot="pane-shell" data-view="<?= $this->text->e($view) ?>"
     data-layout="<?= $this->text->e($preferences['layout']) ?>"
     data-nav="<?= $this->text->e($preferences['nav']) ?>"
     data-reader="<?= $this->text->e($preferences['reader']) ?>"
     data-flex="<?= $this->text->e($preferences['flex']) ?>"
     data-rows="<?= $this->text->e($preferences['rows']) ?>"
     <?php if ($preferences['mirror']): ?>data-mirror<?php endif ?>
     <?php if ($pane === 'sources'): ?>data-nav-open<?php endif ?>
     <?php if ($pane === 'reader'): ?>data-reading<?php endif ?>
     <?php if ($sizes !== []): ?>style="<?= $this->text->e(implode(';', $sizes)) ?>"<?php endif ?>
     <?php if ($readUrl !== null): ?>data-read-url="<?= $escapeUrl($readUrl) ?>"<?php endif ?>
     data-save-url="<?= $escapeUrl($saveUrl) ?>"
     data-reset-url="<?= $escapeUrl($resetUrl) ?>"
     data-csrf="<?= $this->text->e($csrf) ?>"
     data-locks="<?= $this->text->e(implode(' ', $locks)) ?>">
    <?php if ($appTitle !== '' || $appActions !== []): ?>
        <header data-slot="app-bar">
            <?php if ($appTitle !== ''): ?>
                <span class="brand"><?= $this->text->e($appTitle) ?></span>
            <?php endif ?>
            <?php foreach ($appActions as $action): ?>
                <a class="btn" href="<?= $escapeUrl($action['url']) ?>"><?= $this->text->e($action['label']) ?></a>
            <?php endforeach ?>
        </header>
    <?php endif ?>

    <nav data-slot="pane" data-pane="nav" id="<?= $this->text->e($id) ?>-nav" tabindex="-1" aria-label="<?= e('Sources') ?>">
        <?= $this->kit->paneHeader(t('Sources'), 'nav') ?>
        <div class="pane-scroll"><?= $sources ?></div>
    </nav>
    <div data-slot="pane-splitter" data-splitter="nav" role="separator" tabindex="0"
         aria-orientation="vertical" aria-label="<?= e('Resize navigation') ?>"
         aria-controls="<?= $this->text->e($id) ?>-nav" aria-valuemin="160" aria-valuemax="400"></div>

    <section data-slot="pane" data-pane="list" id="<?= $this->text->e($id) ?>-list" tabindex="-1" aria-label="<?= e('Items') ?>">
        <?= $listHeader ?>
        <?= $items ?>
        <?= $pager ?>
    </section>
    <div data-slot="pane-splitter" data-splitter="list" role="separator" tabindex="0"
         aria-orientation="<?= $stacked ? 'horizontal' : 'vertical' ?>" aria-label="<?= e('Resize list and reader') ?>"
         aria-controls="<?= $this->text->e($id) ?>-<?= !$stacked && $flexList ? 'reader' : 'list' ?>"
         <?php if (!$stacked): ?>
             aria-valuemin="<?= $flexList ? '280' : '240' ?>" aria-valuemax="<?= $flexList ? '560' : '640' ?>"
         <?php endif ?>></div>

    <section data-slot="pane" data-pane="reader" id="<?= $this->text->e($id) ?>-reader" tabindex="-1" aria-label="<?= e('Reading pane') ?>">
        <?= $readerHeader ?>
        <div class="pane-scroll" data-reader-content<?php if ($readHtml !== null): ?> data-item-id="<?= $this->text->e($selected) ?>"<?php endif ?>>
            <?php if ($readHtml !== null): ?>
                <?= $readHtml ?>
            <?php else: ?>
                <div class="reader-empty"><?= e('Select an item to read') ?></div>
            <?php endif ?>
        </div>
    </section>

    <?= $status ?>
</div>
