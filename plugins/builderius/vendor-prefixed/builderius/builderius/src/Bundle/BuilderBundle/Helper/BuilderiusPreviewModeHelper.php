<?php

namespace Builderius\Bundle\BuilderBundle\Helper;

/**
 * Whether a developer is previewing the DEVELOPMENT branch or the live site.
 *
 * One question, previously answered in five places with the same two lines
 * copied between them:
 *
 *     $devMode = get_user_meta($user->ID, 'builderius_dev_preview');
 *     $devMode = empty($devMode) || $devMode[0];
 *
 * Four of those copies then used the value as a truthy test and were right. The
 * fifth - the condition that decides what the FRONT END actually serves - added
 * `=== true`, and a strict comparison is exactly what this value cannot survive:
 * `update_user_meta()` stores a boolean as the string `'1'`, so `'1' === true`
 * is false and only the "meta absent" branch could ever pass. The practical
 * effect was that the toggle worked once, in one direction: switching to live
 * wrote the meta, and switching back to dev wrote `'1'` - which the admin bar
 * read as "[dev]" while the front end went on serving the published release.
 * The bar and the page disagreed, and the bar was the one that looked right.
 *
 * So the rule lives here now, where a strict comparison cannot be reintroduced
 * in one copy without the others.
 */
class BuilderiusPreviewModeHelper
{
    const META = 'builderius_dev_preview';

    /**
     * Dev preview is the DEFAULT.
     *
     * A developer who has never touched the switch is shown their unpublished
     * work - that is the point of the builder - so the absence of the meta
     * means dev, and only an explicit "live" turns it off. `metadata_exists()`
     * rather than reading the value, because `false` is stored as an empty
     * string and is therefore indistinguishable from "never written" by value
     * alone.
     */
    public static function isDevPreview(int $userId): bool
    {
        if (!$userId) {
            return false;
        }

        if (!metadata_exists('user', $userId, self::META)) {
            return true;
        }

        return (bool) get_user_meta($userId, self::META, true);
    }
}
