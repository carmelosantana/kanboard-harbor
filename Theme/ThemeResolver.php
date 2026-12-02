<?php

namespace Kanboard\Plugin\Harbor\Theme;

use Kanboard\Model\UserMetadataModel;

final class ThemeResolver
{
    public const DENSITY_KEY = 'harbor_density';
    public const SINGLE_KEYS_KEY = 'kit.single_keys';

    public function __construct(private readonly PresetRegistry $presets = new PresetRegistry())
    {
    }

    public static function isCompact(UserMetadataModel $metadata, int $userId): bool
    {
        return $userId > 0 && $metadata->get($userId, self::DENSITY_KEY) === 'compact';
    }

    public static function singleKeysOn(UserMetadataModel $metadata, int $userId): bool
    {
        // MetadataModel::get() treats a stored '0' as missing.
        return $userId <= 0 || ($metadata->getAll($userId)[self::SINGLE_KEYS_KEY] ?? '1') === '1';
    }

    public function resolve(?string $userTheme, bool $loggedIn, string $guestTheme, string $preset): array
    {
        $mode = $loggedIn ? $userTheme : $guestTheme;
        $active = $this->presets->resolve($preset);
        $id = $active['id'];
        $paint = $mode === 'light' ? 'light' : 'dark';
        $autoScript = $mode === 'auto';
        $background = $active['background'][$paint];

        return [
            'classes' => "theme-$paint preset-$id",
            'colorScheme' => $autoScript ? 'light dark' : $paint,
            'background' => $autoScript ? "var(--background, $background)" : $background,
            'autoScript' => $autoScript,
        ];
    }
}
