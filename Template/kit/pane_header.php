<div data-slot="pane-header">
    <?php if ($pane === 'nav'): ?>
        <span class="lead">
            <button type="button" class="icon-btn box-btn" data-collapse="nav" aria-label="<?= e('Toggle navigation rail') ?>">
                <span aria-hidden="true">‹</span>
            </button>
        </span>
    <?php elseif ($pane === 'reader'): ?>
        <span class="lead">
            <button type="button" class="icon-btn back-btn" data-back aria-label="<?= e('Back to list') ?>">
                <span aria-hidden="true">‹</span>
            </button>
            <button type="button" class="icon-btn box-btn" data-collapse="reader" aria-label="<?= e('Close reading pane') ?>">
                <span aria-hidden="true">×</span>
            </button>
        </span>
    <?php endif ?>
    <span class="title"><?= $this->text->e($title) ?></span>
    <span class="spacer"></span>
</div>
