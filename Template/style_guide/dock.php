<?php
use Kanboard\Plugin\Harbor\Theme\ThemeResolver;

$presets = $this->app->harborPresetRegistry;
$preset = $this->app->config('harbor_preset', 'newburgh');
$theme = (new ThemeResolver($presets))->resolve($this->user->getTheme(), true, 'dark', $preset);
$coreTheme = $theme['autoScript'] ? 'auto' : $theme['colorScheme'];
$presetStylesheet = $presets->resolve($preset)['stylesheet'];

// Isolate the demo from the page's stage styles, dock handlers and browser storage.
ob_start();
?>
<!doctype html>
<html class="<?= $this->text->e($theme['classes']) ?>">
<head>
    <meta charset="utf-8">
    <meta name="color-scheme" content="<?= $this->text->e($theme['colorScheme']) ?>">
    <title><?= $this->text->e(t('Quick actions dock')) ?></title>
    <?php if ($theme['autoScript']): ?>
        <?= $this->asset->js('plugins/Harbor/Assets/js/theme-auto.js') ?>
    <?php endif ?>
    <?= $this->asset->css('assets/css/vendor.min.css') ?>
    <?= $this->asset->css('assets/css/' . $coreTheme . '.min.css') ?>
    <?= $this->asset->css('plugins/Harbor/Assets/css/tokens.css') ?>
    <?php if ($presetStylesheet !== null): ?>
        <?= $this->asset->css($presetStylesheet, is_file(ROOT_DIR . '/' . $presetStylesheet)) ?>
    <?php endif ?>
    <?= $this->asset->css('plugins/Harbor/Assets/css/kit.css') ?>
    <?= $this->asset->css('plugins/Harbor/Assets/css/kit-float.css') ?>
    <?= $this->asset->js('plugins/Harbor/Assets/js/kit.js') ?>
    <?= $this->asset->js('plugins/Harbor/Assets/js/kit-dock.js') ?>
</head>
<body>
    <nav data-slot="dock" data-demo aria-label="<?= $this->text->e(t('Quick actions')) ?>"
         style="position: static; transform: none; display: flex">
        <?php foreach ($dockDemoActions as $icon => $label): ?>
            <a data-dock-action="demo.<?= $this->text->e($icon) ?>" href="about:srcdoc#demo-<?= $this->text->e($icon) ?>"
               aria-label="<?= $this->text->e($label) ?>">
                <i class="fa fa-<?= $this->text->e($icon) ?>" aria-hidden="true"></i>
            </a>
        <?php endforeach ?>
        <button type="button" data-dock-collapse aria-expanded="true" aria-label="<?= $this->text->e(t('Collapse quick actions')) ?>">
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
    <h3><?= $this->text->e(t('Quick actions dock')) ?></h3>
    <iframe title="<?= $this->text->e(t('Quick actions dock preview')) ?>" width="100%" height="160" sandbox="allow-scripts"
        srcdoc="<?= htmlspecialchars($preview, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"></iframe>
    <pre><code><?= $this->text->e($example) ?></code></pre>
</section>
