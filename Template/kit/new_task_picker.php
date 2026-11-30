<h2><?= $this->text->e(t('New task in')) ?></h2>
<?php if (empty($projects)): ?>
<p data-part="empty"><?= $this->text->e(t('No project where you can create tasks.')) ?></p>
<?php else: ?>
<ul data-part="projects">
    <?php foreach ($projects as $id => $label): ?>
        <li>
            <a class="js-modal-large" href="<?= $this->url->href('TaskCreationController', 'show', ['project_id' => $id]) ?>">
                <?= $this->text->e($label) ?>
            </a>
        </li>
    <?php endforeach ?>
</ul>
<?php endif ?>
