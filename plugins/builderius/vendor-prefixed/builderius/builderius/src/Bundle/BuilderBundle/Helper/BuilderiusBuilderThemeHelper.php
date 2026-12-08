<?php

namespace Builderius\Bundle\BuilderBundle\Helper;

/**
 * The builder's light / dark theme, chosen per user on the Settings page.
 *
 * "system" follows the computer's light or dark setting; the builder resolves it in the browser.
 * Users who never chose keep the dark builder they had.
 */
class BuilderiusBuilderThemeHelper
{
    const META_KEY = 'builderius_builder_theme';
    const THEMES = ['system', 'light', 'dark'];
    const DEFAULT_THEME = 'dark';

    public static function get(?int $userId = null): string
    {
        if ($userId === null) {
            $user = apply_filters('builderius_get_current_user', wp_get_current_user());
            $userId = $user ? (int) $user->ID : 0;
        }
        if ($userId <= 0) {
            return self::DEFAULT_THEME;
        }
        $theme = get_user_meta($userId, self::META_KEY, true);

        return in_array($theme, self::THEMES, true) ? $theme : self::DEFAULT_THEME;
    }

    public static function set(int $userId, string $theme): bool
    {
        if ($userId <= 0 || !in_array($theme, self::THEMES, true)) {
            return false;
        }
        update_user_meta($userId, self::META_KEY, $theme);

        return true;
    }
}
