<?php

use Kanboard\Plugin\Harbor\Plugin;
use Kanboard\Plugin\Harbor\Theme\TemplateChain;
use Kanboard\Plugin\Harbor\Theme\ThemeResolver;

ob_start();
try {
    include TemplateChain::previous($this, 'layout');
} catch (Throwable $exception) {
    ob_end_clean();
    throw $exception;
}
$harborHtml = ob_get_clean();

$harborUserId = $this->user->getId();
$harborPresets = $this->app->harborPresetRegistry;
$harborPreset = $this->app->config('harbor_preset', 'newburgh');
$harborTheme = (new ThemeResolver($harborPresets))->resolve(
    $this->user->getTheme(),
    $harborUserId > 0,
    $this->app->config('harbor_guest_theme', 'dark'),
    $harborPreset
);
['classes' => $harborClasses, 'colorScheme' => $harborScheme, 'background' => $harborBackground,
    'autoScript' => $harborAuto] = $harborTheme;

$harborStyle = htmlspecialchars("color-scheme:$harborScheme;background:$harborBackground", ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$harborAttributes = " class=\"$harborClasses\" style=\"$harborStyle\"";
if (ThemeResolver::isCompact($this->model->userMetadataModel, $harborUserId)) {
    $harborAttributes .= ' data-density="compact"';
}
$harborSingleKeys = ThemeResolver::singleKeysOn($this->model->userMetadataModel, $harborUserId) ? 'on' : 'off';
$harborAttributes .= ' data-single-keys="' . $harborSingleKeys . '"';
$harborHtml = preg_replace_callback('/<html(?=[\s>])/i', static fn () => '<html' . $harborAttributes, $harborHtml, 1);

$harborStylesheet = $harborPresets->resolve($harborPreset)['stylesheet'];
if ($harborStylesheet !== null) {
    $harborTokens = $this->asset->css(Plugin::TOKENS_STYLESHEET);
    $harborOffset = strpos($harborHtml, $harborTokens);
    if ($harborOffset !== false) {
        $harborLink = $this->asset->css($harborStylesheet, is_file(ROOT_DIR . '/' . $harborStylesheet));
        $harborHtml = substr_replace($harborHtml, $harborLink, $harborOffset + strlen($harborTokens), 0);
    }
}

$harborHead = "<meta name=\"color-scheme\" content=\"$harborScheme\">\n"
    . '<style id="harbor-critical">' . TemplateChain::criticalCss() . '</style>';
if ($harborAuto) {
    $harborAsset = 'Assets/js/theme-auto.js';
    $harborFile = dirname(__DIR__) . '/' . $harborAsset;
    $harborMtime = filemtime($harborFile);
    $harborSrc = $this->text->e($this->url->dir() . 'plugins/Harbor/' . $harborAsset . '?' . $harborMtime);
    $harborHead .= "\n<script src=\"$harborSrc\"></script>";
}

if (preg_match('/<meta charset="utf-8">/i', $harborHtml, $harborMatch, PREG_OFFSET_CAPTURE)
    || preg_match('/<head\b[^>]*>/i', $harborHtml, $harborMatch, PREG_OFFSET_CAPTURE)) {
    [$harborTag, $harborOffset] = $harborMatch[0];
    $harborHtml = substr_replace($harborHtml, "\n" . $harborHead, $harborOffset + strlen($harborTag), 0);
}

$harborToaster = '<div data-slot="toaster" role="status" aria-live="polite"></div>';
$harborHtml = preg_replace('~</body>(?=\s*(?:</html>)?\s*$)~i', $harborToaster . "\n$0", $harborHtml, 1);

echo $harborHtml;
