<?php

namespace Kanboard\Plugin\Harbor\Theme;

use Kanboard\Model\ConfigModel;

final class ThemeColors
{
    public function __construct(private PresetRegistry $presets, private ConfigModel $config)
    {
    }

    /** @return array{light: string, dark: string} */
    public function colors(): array
    {
        return $this->presets->themeColors($this->config->getOption('harbor_preset', 'newburgh'));
    }
}
