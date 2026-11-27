<footer data-slot="status-bar">
    <?php if ($navId !== ''): ?>
        <button type="button" class="icon-btn nav-toggle" data-nav-toggle aria-label="<?= e('Show navigation') ?>"
                aria-expanded="false" aria-controls="<?= $this->text->e($navId) ?>">
            <span aria-hidden="true">☰</span>
        </button>
    <?php endif ?>
    <span><?= $this->text->e($text) ?></span>
    <span class="spacer"></span>
    <div class="view-wrap">
        <button type="button" class="icon-btn" data-view-toggle aria-haspopup="dialog" aria-expanded="false"
                aria-controls="<?= $this->text->e($menuId) ?>"><?= e('View') ?> <span aria-hidden="true">▾</span></button>
        <?= $this->render('Harbor:kit/pane_view_menu', compact('menuId', 'preferences', 'locks')) ?>
    </div>
</footer>
