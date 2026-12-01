<div data-slot="pane-header">
    <?php if ($pane === 'nav'): ?>
        <span class="lead">
            <button type="button" class="icon-btn box-btn" data-collapse="nav" aria-label="<?= e('Toggle navigation rail') ?>">
                <span aria-hidden="true">‹</span>
            </button>
        </span>
    <?php elseif ($pane === 'reader'): ?>
        <span class="lead">
            <?php if ($backUrl !== null): ?>
                <a href="<?= $escapeUrl($backUrl) ?>" class="icon-btn back-btn" data-back aria-label="<?= e('Back to list') ?>">
                    <span aria-hidden="true">‹</span>
                </a>
            <?php else: ?>
                <button type="button" class="icon-btn back-btn" data-back aria-label="<?= e('Back to list') ?>">
                    <span aria-hidden="true">‹</span>
                </button>
            <?php endif ?>
            <button type="button" class="icon-btn box-btn" data-collapse="reader" aria-label="<?= e('Close reading pane') ?>">
                <span aria-hidden="true">×</span>
            </button>
        </span>
    <?php elseif ($pane === 'list' && $sourcesUrl !== null): ?>
        <a data-sources-back href="<?= $escapeUrl($sourcesUrl) ?>"><?= e('Back to sources') ?></a>
    <?php endif ?>
    <span class="title"><?= $this->text->e($title) ?></span>
    <span class="spacer"></span>
</div>
