<div data-slot="reader-header">
    <h2><?= $this->text->e($event['task']['title']) ?></h2>
    <div class="byline">
        <span><?= $this->text->e($projectName) ?></span>
        <span class="who"><?= $this->text->e($event['author']) ?></span>
        <span class="when"><?= $this->text->e($this->dt->datetime($event['date_creation'])) ?></span>
        <?= $this->url->link($this->text->e(t('Open task')), 'TaskViewController', 'show', ['task_id' => (int) $event['task_id']]) ?>
    </div>
</div>
<div class="reader-body">
    <?= $event['event_content'] ?>
</div>
