<?php
use Kanboard\Plugin\Harbor\Theme\ThemeResolver;

$presets = $this->app->harborPresetRegistry;
$preset = $this->app->config('harbor_preset', 'newburgh');
$theme = (new ThemeResolver($presets))->resolve($this->user->getTheme(), true, 'dark', $preset);
$coreTheme = $theme['autoScript'] ? 'auto' : $theme['colorScheme'];
$presetStylesheet = $presets->resolve($preset)['stylesheet'];

// Isolate the demo from the page's stage styles. The frame runs no scripts, so it shares no handlers or
// storage with the page, and stays same-origin so the icon font loads.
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
</head>
<body style="margin: 0; padding: 3rem 1rem 1rem; display: grid; justify-items: center; gap: .25rem; background: transparent">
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
        <p id="demo-<?= $this->text->e($icon) ?>" tabindex="-1" style="margin: 0; color: var(--muted-foreground, #555); font-size: .8125rem"><?= $this->text->e($label) ?></p>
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
    <iframe title="<?= $this->text->e(t('Quick actions dock preview')) ?>" width="100%" height="160" sandbox="allow-same-origin"
        style="border: 1px solid var(--border, #ddd); border-radius: var(--radius-lg, .5rem)"
        srcdoc="<?= htmlspecialchars($preview, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"></iframe>
    <pre><code><?= $this->text->e($example) ?></code></pre>
</section>
