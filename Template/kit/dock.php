<?php

if ($actions === []) {
    return;
}

$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
// The core print stylesheet hides menus-container.
?>
<nav class="menus-container" data-slot="dock" aria-label="<?= $this->text->e(t('Quick actions')) ?>">
    <?php foreach ($actions as $action): ?>
        <a data-dock-action="<?= $escape($action['id']) ?>"
           href="<?= $escape($action['route']) ?>"
           aria-label="<?= $escape($action['label']) ?>"
           <?php if (isset($action['panel'])): ?>data-panel="<?= $escape($action['panel']) ?>"<?php endif ?>
           <?php if (isset($action['key'])): ?>data-key="<?= $escape($action['key']) ?>"<?php endif ?>>
            <i class="fa fa-<?= $escape($action['icon']) ?>" aria-hidden="true"></i>
        </a>
    <?php endforeach ?>
    <button type="button" data-dock-collapse aria-expanded="true" aria-label="<?= $this->text->e(t('Collapse quick actions')) ?>">
        <i class="fa fa-chevron-down" aria-hidden="true"></i>
    </button>
</nav>
