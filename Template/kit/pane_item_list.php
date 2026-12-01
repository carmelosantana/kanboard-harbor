<div data-slot="list-columns" aria-hidden="true">
    <span></span><span><?= e('Details') ?></span><span><?= e('Title') ?></span><span><?= e('Date') ?></span>
</div>
<div class="pane-scroll">
    <ul data-slot="item-list" role="listbox" aria-label="<?= e('Items') ?>">
        <?php foreach ($items as $index => $item): ?>
            <?php $unread = !empty($item['unread']); ?>
            <li data-slot="item-row" role="option" data-item-id="<?= $this->text->e($item['id']) ?>"
                tabindex="<?= $index === $tabStopIndex ? '0' : '-1' ?>"
                <?php if ($selectedIndex !== null): ?>aria-selected="<?= $index === $selectedIndex ? 'true' : 'false' ?>"<?php endif ?>
                data-state="<?= $unread ? 'unread' : 'read' ?>">
                <span class="dot" aria-hidden="true"></span>
                <span class="from"><?= $this->text->e($item['meta'] ?? '') ?></span>
                <span class="subject">
                    <?php if ($unread): ?>
                        <span data-slot="visually-hidden"><?= e('Unread') ?> </span>
                    <?php endif ?>
                    <?php if (isset($item['url'])): ?>
                        <a data-item-link href="<?= $escapeUrl($item['url']) ?>"><?= $this->text->e($item['title'] ?? '') ?></a>
                    <?php else: ?>
                        <?= $this->text->e($item['title'] ?? '') ?>
                    <?php endif ?>
                    <?php if (!empty($item['tags'])): ?>
                        <span class="flags">
                            <?php foreach ($item['tags'] as $tag): ?>
                                <span class="pill"><?= $this->text->e($tag) ?></span>
                            <?php endforeach ?>
                        </span>
                    <?php endif ?>
                </span>
                <span class="date"><?= $this->text->e($item['date'] ?? '') ?></span>
                <span class="snippet"><?= $this->text->e($item['snippet'] ?? '') ?></span>
            </li>
        <?php endforeach ?>
    </ul>
</div>
