<?php

namespace Builderius\Bundle\VCSBundle\Context;

/**
 * Marks a checkoutCommitGroup run in progress. The entity-delete cascade hooks
 * consult it: during a checkout the deletion of a VCS owner is FINAL (the
 * timeline after the restored point is discarded, nothing can reference the
 * owner again), so its branches/commits are destroyed unconditionally. Outside
 * a checkout (user emptying trash, WP trash auto-purge) owners referenced by
 * commit groups are detached instead — their identity is stashed on the groups
 * and their VCS graph is kept for later recreation.
 */
final class BuilderiusCheckoutContext
{
    private static bool $active = false;

    public static function activate(): void
    {
        self::$active = true;
    }

    public static function deactivate(): void
    {
        self::$active = false;
    }

    public static function isActive(): bool
    {
        return self::$active;
    }
}
