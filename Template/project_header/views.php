<?php

use Kanboard\Plugin\Harbor\Shell\Icon;
use Kanboard\Plugin\Harbor\Shell\ProjectTabs;
use Kanboard\Plugin\Harbor\Theme\TemplateChain;

ob_start();
try {
    include TemplateChain::previous($this, 'project_header/views');
} catch (Throwable $exception) {
    ob_end_clean();
    throw $exception;
}
$harborViews = ob_get_clean();

$harborShell = $this->user->getId() > 0 ? $this->app->harborShell : null;
$harborTabs = ProjectTabs::split(
    $harborViews,
    (int) $project['id'],
    static fn (string $url): bool => $harborShell !== null && $harborShell->isApp($url)
);
if ($harborTabs === null) {
    echo $harborViews;
    return;
}

$harborTab = function (array $item, bool $tool): string {
    if (!$item['link']) {
        return $item['html'];
    }

    return '<li' . ($item['active'] ? ' class="active"' : '') . ($tool ? ' data-tab-tool' : '') . '>'
        . '<a href="' . $this->text->e($item['url']) . '"'
        . ($item['class'] !== '' ? ' class="' . $this->text->e($item['class']) . '"' : '')
        . ($item['title'] !== '' ? ' title="' . $this->text->e($item['title']) . '"' : '')
        . ($item['active'] ? ' aria-current="page"' : '') . '>'
        . Icon::html($item['icon'] ?? 'circle-o', $item['iconHtml'])
        . '<span>' . $this->text->e($item['label']) . '</span></a></li>';
};
?>
<ul class="views" data-slot="project-tabs">
    <?php foreach ($harborTabs['core'] as $harborItem): ?>
        <?= $harborTab($harborItem, false) ?>
    <?php endforeach ?>
    <?php foreach ($harborTabs['tools'] as $harborItem): ?>
        <?= $harborTab($harborItem, true) ?>
    <?php endforeach ?>
    <?php if ($harborTabs['tools'] !== []): ?>
        <li data-slot="tabs-more" hidden>
            <button type="button" popovertarget="harbor-tabs-more" aria-label="<?= $this->text->e(t('More project tools')) ?>">
                <i class="fa fa-fw fa-ellipsis-h" aria-hidden="true"></i><span><?= t('More') ?></span>
            </button>
        </li>
    <?php endif ?>
</ul>
<?php if ($harborTabs['tools'] !== []): ?>
    <ul id="harbor-tabs-more" popover data-slot="tabs-more-menu" role="list" aria-label="<?= $this->text->e(t('More project tools')) ?>"></ul>
<?php endif ?>
