<ul data-slot="source-list" role="list">
    <?php foreach ($groups as $group): ?>
        <?php $heading = $group['group'] ?? $group['label'] ?? ''; ?>
        <?php if ($heading !== ''): ?>
            <li><h3><?= $this->text->e($heading) ?></h3></li>
        <?php endif ?>
        <?php foreach ($group['items'] as $source): ?>
            <li>
                <a data-slot="source-item" href="<?= $escapeUrl($source['url'] ?? '#') ?>" data-source-id="<?= $this->text->e($source['id']) ?>"
                   title="<?= $this->text->e($source['label']) ?>"
                   <?php if (!empty($source['current'])): ?>aria-current="true"<?php endif ?>
                   <?php if (!empty($source['unread'])): ?>data-unread<?php endif ?>>
                    <span aria-hidden="true"><?= $this->text->e($source['icon'] ?? '•') ?></span>
                    <span class="label"><?= $this->text->e($source['label']) ?></span>
                    <?php $count = $source['count'] ?? 0; ?>
                    <?php if ($count > 0): ?>
                        <span class="count" aria-label="<?= $this->text->e(t('%d unread', $count)) ?>"><?= $this->text->e($count) ?></span>
                    <?php endif ?>
                </a>
            </li>
        <?php endforeach ?>
    <?php endforeach ?>
</ul>
