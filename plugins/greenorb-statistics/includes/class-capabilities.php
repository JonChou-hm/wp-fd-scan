<?php
/**
 * GreenOrbStatistics_Capabilities
 *
 * Manages two custom WordPress capabilities:
 *
 *   greenorb_statistics_view_stats   — Read access to all analytics pages.
 *                             Granted to: administrator, editor (default).
 *
 *   greenorb_statistics_manage_stats — Full access: view + modify settings, manage
 *                             data, run erasures. Implies view_stats.
 *                             Granted to: administrator (default).
 *
 * Capabilities are stored directly on WP role objects (in wp_user_roles
 * option), which is the standard WordPress pattern. They persist across
 * plugin deactivation and are only removed on uninstall.
 *
 * Usage:
 *   current_user_can( GreenOrbStatistics_Capabilities::VIEW )
 *   current_user_can( GreenOrbStatistics_Capabilities::MANAGE )
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class GreenOrbStatistics_Capabilities {

    const VIEW   = 'greenorb_statistics_view_stats';
    const MANAGE = 'greenorb_statistics_manage_stats';

    /** Roles that receive VIEW on first activation (when no setting exists yet). */
    private static $default_view_roles   = array( 'administrator', 'editor' );
    /** Roles that receive MANAGE on first activation. */
    private static $default_manage_roles = array( 'administrator' );

    /**
     * Grant default capabilities to roles.
     * Called on plugin activation. Existing custom assignments are preserved —
     * we only write defaults when the option doesn't exist yet.
     */
    public static function setup_defaults(): void {
        $view_roles   = get_option( 'greenorb_statistics_view_roles',   null );
        $manage_roles = get_option( 'greenorb_statistics_manage_roles', null );

        // First activation — write defaults
        if ( $view_roles === null || $manage_roles === null ) {
            self::apply_to_all_roles(
                $view_roles   ?? self::$default_view_roles,
                $manage_roles ?? self::$default_manage_roles
            );
            return;
        }

        // Subsequent activations (plugin was deactivated then reactivated):
        // capabilities may have been stripped on uninstall of another copy,
        // so re-apply the stored assignments.
        self::apply_to_all_roles( (array) $view_roles, (array) $manage_roles );
    }

    /**
     * Apply capability grants to all WP roles.
     *
     * Roles in $manage_roles automatically also receive VIEW (manage implies view).
     * Roles in neither list have both capabilities removed.
     * Administrator is always forced into both lists regardless of what was passed.
     *
     * @param string[] $view_roles   Role slugs that should have VIEW.
     * @param string[] $manage_roles Role slugs that should have MANAGE.
     */
    public static function apply_to_all_roles( array $view_roles, array $manage_roles ): void {
        // Administrator always has full access — cannot be removed via UI
        if ( ! in_array( 'administrator', $view_roles, true ) )   $view_roles[]   = 'administrator';
        if ( ! in_array( 'administrator', $manage_roles, true ) ) $manage_roles[] = 'administrator';

        // MANAGE implies VIEW
        $effective_view = array_unique( array_merge( $view_roles, $manage_roles ) );

        foreach ( array_keys( wp_roles()->get_names() ) as $slug ) {
            $role = get_role( $slug );
            if ( ! $role ) continue;

            if ( in_array( $slug, $effective_view, true ) ) {
                $role->add_cap( self::VIEW );
            } else {
                $role->remove_cap( self::VIEW );
            }

            if ( in_array( $slug, $manage_roles, true ) ) {
                $role->add_cap( self::MANAGE );
            } else {
                $role->remove_cap( self::MANAGE );
            }
        }

        update_option( 'greenorb_statistics_view_roles',   array_values( $view_roles ) );
        update_option( 'greenorb_statistics_manage_roles', array_values( $manage_roles ) );
    }

    /**
     * Remove all GreenOrbStatistics capabilities from all roles.
     * Called on plugin uninstall.
     */
    public static function remove_from_all_roles(): void {
        foreach ( array_keys( wp_roles()->get_names() ) as $slug ) {
            $role = get_role( $slug );
            if ( ! $role ) continue;
            $role->remove_cap( self::VIEW );
            $role->remove_cap( self::MANAGE );
        }
    }

    /** @return string[] Role slugs currently holding the VIEW capability. */
    public static function get_view_roles(): array {
        return (array) get_option( 'greenorb_statistics_view_roles', self::$default_view_roles );
    }

    /** @return string[] Role slugs currently holding the MANAGE capability. */
    public static function get_manage_roles(): array {
        return (array) get_option( 'greenorb_statistics_manage_roles', self::$default_manage_roles );
    }

    /**
     * Determine whether the current user should see only their own author stats.
     *
     * Returns 0 for users with full access (they can see all authors).
     * Returns the current user's ID for users who have VIEW but not MANAGE —
     * these users are scoped to their own posts only.
     *
     * Typical mapping:
     *   administrator / editor  → MANAGE → returns 0  (full access)
     *   author / contributor    → VIEW only → returns user ID (own stats only)
     *
     * @return int  0 = full access; positive int = restrict to this author ID.
     */
    public static function get_author_scope(): int {
        if ( ! is_user_logged_in() ) {
            return 0;
        }
        if ( ! current_user_can( self::VIEW ) ) {
            return 0;
        }
        // Users with MANAGE capability always get the full overview.
        if ( current_user_can( self::MANAGE ) ) {
            return 0;
        }
        // View-only: scope to own posts.
        return get_current_user_id();
    }
}
