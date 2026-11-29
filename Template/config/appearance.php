<div class="page-header">
    <h2><?= t('Appearance') ?></h2>
</div>

<div data-slot="settings-page" data-layout="split">
    <form method="post" action="<?= $this->url->href('HarborAppearanceController', 'show', ['plugin' => 'Harbor']) ?>" data-settings-form>
        <?= $this->form->csrf() ?>
        <section data-slot="settings-section">
            <header><h3><?= t('Theme') ?></h3></header>
            <div data-part="body">
                <div data-slot="setting" data-width="md">
                    <?= $this->form->label(t('Theme preset'), 'preset') ?>
                    <p class="form-help" data-part="desc" id="harbor-preset-desc"><?= t('The look every user sees; each person can still pick light or dark.') ?></p>
                    <div data-part="control">
                        <?= $this->form->select('preset', $presets, $values, [], ['aria-describedby="harbor-preset-desc"']) ?>
                    </div>
                </div>
            </div>
        </section>

        <div class="form-actions" data-slot="save-bar">
            <span data-part="state" role="status"><?= t('All changes saved') ?></span>
            <button type="button" class="btn" data-action="discard"><?= t('Discard') ?></button>
            <button type="submit" class="btn btn-blue"><?= t('Save') ?></button>
        </div>
    </form>
</div>
