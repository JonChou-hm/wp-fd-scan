<?php

namespace Builderius\Bundle\DeliverableBundle\Model;

/**
 * A counter that changes whenever the site's entities are replaced wholesale.
 *
 * Extracting a release — which is also how a starter is installed — parks every
 * existing template, component and settings set and rebuilds them from the
 * deliverable. Every entity id on the site changes at once, and so does the
 * global stylesheet.
 *
 * Builder windows that were already open have no way to learn this. They keep
 * their canvas tabs, their Y.Docs and their global settings, and because
 * cross-window sync is on by default they then hand that superseded state to
 * any window opened afterwards: tabs for entities that no longer exist reappear
 * after every reload, and a stale global stylesheet leaks into a window that
 * loaded the new one correctly.
 *
 * This marker gives every window a cheap way to answer "is that peer looking at
 * the same site content I am?". It is localized into the builder at boot and
 * stamped on every cross-window message; a window ignores peers whose marker
 * differs. Deliberately NOT derived from the entity list itself — that changes
 * when a single template is added, which must not cut two healthy windows off
 * from each other.
 */
class BuilderiusContentGeneration
{
    public const OPTION_NAME = 'builderius_content_generation';

    /**
     * Autoloaded: read on every builder boot, written about once a year.
     */
    public static function get(): int
    {
        return (int)get_option(self::OPTION_NAME, 0);
    }

    public static function bump(): void
    {
        update_option(self::OPTION_NAME, self::get() + 1, true);
    }
}
