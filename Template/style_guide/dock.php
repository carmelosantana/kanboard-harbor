<?php
// Isolate the demo from the page's stage styles, dock handlers and browser storage.
ob_start();
?>
<!doctype html>
<html class="theme-light">
<head>
    <meta charset="utf-8">
    <title><?= e('Quick actions dock') ?></title>
    <?= $this->asset->css('assets/css/vendor.min.css') ?>
    <?= $this->asset->css('assets/css/light.min.css') ?>
    <?= $this->asset->css('plugins/Harbor/Assets/css/tokens.css') ?>
    <?= $this->asset->css('plugins/Harbor/Assets/css/kit.css') ?>
    <?= $this->asset->css('plugins/Harbor/Assets/css/kit-float.css') ?>
    <?= $this->asset->js('plugins/Harbor/Assets/js/kit.js') ?>
    <?= $this->asset->js('plugins/Harbor/Assets/js/kit-dock.js') ?>
</head>
<body>
    <nav data-slot="dock" data-demo aria-label="<?= e('Quick actions') ?>"
         style="position: static; transform: none; display: flex">
        <?php foreach ($dockDemoActions as $icon => $label): ?>
            <a data-dock-action="demo.<?= $this->text->e($icon) ?>" href="about:srcdoc#demo-<?= $this->text->e($icon) ?>"
               aria-label="<?= $this->text->e($label) ?>">
                <i class="fa fa-<?= $this->text->e($icon) ?>" aria-hidden="true"></i>
            </a>
        <?php endforeach ?>
        <button type="button" data-dock-collapse aria-expanded="true" aria-label="<?= e('Collapse quick actions') ?>">
            <i class="fa fa-chevron-down" aria-hidden="true"></i>
        </button>
    </nav>
    <?php foreach ($dockDemoActions as $icon => $label): ?>
        <p id="demo-<?= $this->text->e($icon) ?>" tabindex="-1"><?= $this->text->e($label) ?></p>
    <?php endforeach ?>
</body>
</html>
<?php
$preview = ob_get_clean();
$example = <<<'PHP'
$this->hook->on('kit:actions', fn (): array => [[
    'id' => 'reckoner.open',
    'label' => t('Reckoner'),
    'slot' => 'dock',
    'icon' => 'calculator',
    'route' => ['ReckonerController', 'index', 'plugin' => 'Reckoner'],
    'panel' => ['ReckonerController', 'panel', 'plugin' => 'Reckoner'],
    'order' => 100,
    'phone' => true,
    'key' => '=',
    'when' => '',
    'risk' => 'read',
    'stepUp' => false,
    'can' => fn (array $entity, array $user): bool => $this->userModel->isActive((int) ($user['id'] ?? 0)),
]]);
PHP;
?>
<section id="style-guide-dock">
    <h3><?= t('Quick actions dock') ?></h3>
    <iframe title="<?= e('Quick actions dock preview') ?>" width="100%" height="160" sandbox="allow-scripts"
        srcdoc="<?= htmlspecialchars($preview, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"></iframe>
    <pre><code><?= $this->text->e($example) ?></code></pre>
</section>
