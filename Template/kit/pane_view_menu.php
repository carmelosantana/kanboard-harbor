<?php
$fields = [
    'layout' => [t('Layout'), ['columns' => t('Columns'), 'stacked' => t('Stacked'), 'list-first' => t('List first')]],
    'nav' => [t('Sidebar'), ['full' => t('Full'), 'rail' => t('Icons'), 'hidden' => t('Hidden')]],
    'rows' => [t('Rows'), ['two-line' => t('Preview'), 'one-line' => t('One line')]],
];
?>
<form data-slot="view-menu" id="<?= $this->text->e($menuId) ?>" hidden role="dialog" aria-label="<?= e('View options') ?>">
    <?php foreach ($fields as $name => [$legend, $choices]): ?>
        <fieldset>
            <legend><?= $this->text->e($legend) ?></legend>
            <div data-slot="segmented">
                <?php foreach ($choices as $value => $label): ?>
                    <label><input type="radio" name="<?= $this->text->e($name) ?>" value="<?= $this->text->e($value) ?>"
                        <?= in_array($name, $locks, true) ? 'disabled' : '' ?>
                        <?= ($preferences[$name] ?? null) === $value ? 'checked' : '' ?>><?= $this->text->e($label) ?></label>
                <?php endforeach ?>
            </div>
        </fieldset>
    <?php endforeach ?>
    <fieldset>
        <legend><?= e('Arrange') ?></legend>
        <label class="check-row">
            <input type="checkbox" name="mirror" <?= in_array('mirror', $locks, true) ? 'disabled' : '' ?>
                <?= !empty($preferences['mirror']) ? 'checked' : '' ?>><?= e('Sidebar on the right') ?>
        </label>
        <label class="check-row">
            <input type="checkbox" name="reader" <?= in_array('reader', $locks, true) ? 'disabled' : '' ?>
                <?= ($preferences['reader'] ?? null) === 'open' ? 'checked' : '' ?>><?= e('Show reading pane') ?>
        </label>
    </fieldset>
    <button type="button" class="btn" data-reset-view><?= e('Reset to default') ?></button>
</form>
