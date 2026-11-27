<div class="page-header">
    <h2><?= t('Appearance') ?></h2>
</div>

<form method="post" action="<?= $this->url->href('HarborAppearanceController', 'show', ['plugin' => 'Harbor']) ?>">
    <?= $this->form->csrf() ?>
    <?= $this->form->label(t('Theme preset'), 'preset') ?>
    <?= $this->form->select('preset', $presets, $values) ?>

    <div class="form-actions">
        <button type="submit" class="btn btn-blue"><?= t('Save') ?></button>
    </div>
</form>
