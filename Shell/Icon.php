<?php

namespace Kanboard\Plugin\Harbor\Shell;

final class Icon
{
    /**
     * @param ?string $name Font Awesome 4 name without the fa- prefix
     * @param ?string $svg  Inline SVG already sanitized by MenuItems
     */
    public static function html(?string $name, ?string $svg = null): string
    {
        if ($svg !== null && $svg !== '') {
            return $svg;
        }
        if ($name === null || !preg_match('/\A[a-z0-9-]+\z/', $name)) {
            $name = 'cube';
        }

        return '<i class="fa fa-fw fa-' . $name . '" aria-hidden="true"></i>';
    }
}
