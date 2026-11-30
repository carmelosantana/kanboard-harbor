<?php

namespace Kanboard\Plugin\Harbor\Helper;

use Kanboard\Core\Base;

final class HarborHelper extends Base
{
    /** @return array{light: string, dark: string} */
    public function themeColors(): array
    {
        return $this->container['harborTheme']->colors();
    }
}
