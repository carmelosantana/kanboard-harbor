<div data-slot="range">
    <label for="<?= $this->text->e($id) ?>"><?= $this->text->e($label) ?></label>
    <input type="range" id="<?= $this->text->e($id) ?>" name="<?= $this->text->e($name) ?>"
           min="<?= $this->text->e($min) ?>" max="<?= $this->text->e($max) ?>"
           step="<?= $this->text->e($step) ?>" value="<?= $this->text->e($value) ?>"
           <?php if ($ticks !== []): ?>list="<?= $this->text->e($id) ?>-ticks"<?php endif ?>>
    <output for="<?= $this->text->e($id) ?>"><?= $this->text->e($value) ?></output>
    <?php if ($ticks !== []): ?>
        <datalist id="<?= $this->text->e($id) ?>-ticks">
            <?php foreach ($ticks as $tick): ?>
                <option value="<?= $this->text->e($tick) ?>"></option>
            <?php endforeach ?>
        </datalist>
    <?php endif ?>
</div>
