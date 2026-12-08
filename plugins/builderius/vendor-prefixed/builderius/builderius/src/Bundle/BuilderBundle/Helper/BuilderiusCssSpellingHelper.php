<?php

namespace Builderius\Bundle\BuilderBundle\Helper;

/**
 * How the Styles tab spells a CSS property it adds where nothing tells it otherwise, chosen per
 * user on the Settings page: physical (margin-top, left) or logical (margin-block-start,
 * inset-inline-start).
 *
 * Only a value with nothing to follow uses it: a side whose opposite side, or whose family, is
 * already written one way is written that way too.
 */
class BuilderiusCssSpellingHelper
{
    const META_KEY = 'builderius_css_spelling';
    const SPELLINGS = ['physical', 'logical'];
    const DEFAULT_SPELLING = 'physical';

    public static function get(?int $userId = null): string
    {
        if ($userId === null) {
            $user = apply_filters('builderius_get_current_user', wp_get_current_user());
            $userId = $user ? (int) $user->ID : 0;
        }
        if ($userId <= 0) {
            return self::DEFAULT_SPELLING;
        }
        $spelling = get_user_meta($userId, self::META_KEY, true);

        return in_array($spelling, self::SPELLINGS, true) ? $spelling : self::DEFAULT_SPELLING;
    }

    public static function set(int $userId, string $spelling): bool
    {
        if ($userId <= 0 || !in_array($spelling, self::SPELLINGS, true)) {
            return false;
        }
        update_user_meta($userId, self::META_KEY, $spelling);

        return true;
    }
}
