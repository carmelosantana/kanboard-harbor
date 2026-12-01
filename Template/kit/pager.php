<nav data-slot="pager" aria-label="<?= e('Pagination') ?>">
    <span><?= $this->text->e($range) ?></span>
    <div>
        <?php if ($prev !== null): ?>
            <a href="<?= $escapeUrl($prev) ?>" rel="prev"><?= e('Previous') ?></a>
        <?php endif ?>
        <?php if ($next !== null): ?>
            <a href="<?= $escapeUrl($next) ?>" rel="next"><?= e('Next') ?></a>
        <?php endif ?>
    </div>
</nav>
