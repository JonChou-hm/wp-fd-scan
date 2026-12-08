<?php
/**
 * CRM capability checks and role grants.
 *
 * @package ClientCrafter
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Access control for AIX Agency CRM admin/REST.
 *
 * Custom capabilities are granted to administrator by default. Other roles
 * receive nothing until an admin maps them in Settings → Roles & permissions.
 */
class ClientCrafter_Capabilities {

    public const VIEW_RECORDS    = 'clientcrafter_view_records';
    public const EDIT_RECORDS    = 'clientcrafter_edit_records';
    public const DELETE_RECORDS  = 'clientcrafter_delete_records';
    public const MANAGE_SETTINGS = 'clientcrafter_manage_settings';
    public const IMPORT_EXPORT   = 'clientcrafter_import_export';
    public const USE_COPILOT     = 'clientcrafter_use_copilot';

    /** @deprecated Use VIEW_RECORDS; kept as alias for older call sites. */
    public const MANAGE_CRM = self::VIEW_RECORDS;

    /**
     * All AIX Agency CRM capabilities in display order.
     *
     * @return string[]
     */
    public static function all() {
        return array(
            self::VIEW_RECORDS,
            self::EDIT_RECORDS,
            self::DELETE_RECORDS,
            self::MANAGE_SETTINGS,
            self::IMPORT_EXPORT,
            self::USE_COPILOT,
        );
    }

    /**
     * Human-readable labels for Settings UI.
     *
     * @return array<string, string>
     */
    public static function labels() {
        return array(
            self::VIEW_RECORDS    => __( 'View CRM records', 'aix-agency-crm' ),
            self::EDIT_RECORDS    => __( 'Create and edit CRM records', 'aix-agency-crm' ),
            self::DELETE_RECORDS  => __( 'Delete CRM records', 'aix-agency-crm' ),
            self::MANAGE_SETTINGS => __( 'Manage settings and roles', 'aix-agency-crm' ),
            self::IMPORT_EXPORT   => __( 'Import and export data', 'aix-agency-crm' ),
            self::USE_COPILOT     => __( 'Use AI Copilot', 'aix-agency-crm' ),
        );
    }

    /**
     * Grant every CRM capability to the administrator role.
     */
    public static function grant_admin_caps() {
        $role = function_exists( 'get_role' ) ? get_role( 'administrator' ) : null;
        if ( ! $role ) {
            return;
        }
        foreach ( self::all() as $cap ) {
            $role->add_cap( $cap );
        }
    }

    /**
     * Remove CRM capabilities from all roles (uninstall cleanup).
     */
    public static function revoke_all_caps() {
        if ( ! function_exists( 'wp_roles' ) ) {
            return;
        }
        $roles = wp_roles();
        if ( ! $roles || ! isset( $roles->role_objects ) || ! is_array( $roles->role_objects ) ) {
            return;
        }
        foreach ( $roles->role_objects as $role ) {
            foreach ( self::all() as $cap ) {
                $role->remove_cap( $cap );
            }
        }
    }

    /**
     * Capability required to open the CRM menu (view).
     *
     * @return string
     */
    public static function manage_capability() {
        return self::VIEW_RECORDS;
    }

    /**
     * Whether the current user may view CRM data / open the workspace.
     *
     * @return bool
     */
    public static function current_user_can_manage() {
        return self::current_user_can( self::VIEW_RECORDS );
    }

    /**
     * @param string $cap Capability slug.
     * @return bool
     */
    public static function current_user_can( $cap ) {
        if ( ! function_exists( 'current_user_can' ) ) {
            return false;
        }
        // Administrators with manage_options always retain access even before
        // activation has granted custom caps (fresh installs / failed upgrade).
        if ( current_user_can( 'manage_options' ) ) {
            return true;
        }
        return current_user_can( $cap );
    }

    /**
     * Whether the current user may view one specific CRM record.
     *
     * Same check as the record-view REST endpoints (GET /companies/<id> etc.):
     * the view capability, the record must exist, and the
     * `clientcrafter_user_can_view_record` filter may narrow access further
     * (for example to records a user owns).
     *
     * @param string $type Record type: company, person or deal.
     * @param int    $id   Record ID.
     * @return bool
     */
    public static function current_user_can_view_record( $type, $id ) {
        $id = absint( $id );
        if ( $id < 1 || ! self::current_user_can( self::VIEW_RECORDS ) ) {
            return false;
        }
        $tables = array(
            'company'   => 'companies',
            'companies' => 'companies',
            'person'    => 'people',
            'people'    => 'people',
            'deal'      => 'deals',
            'deals'     => 'deals',
        );
        $type = sanitize_key( (string) $type );
        if ( ! isset( $tables[ $type ] ) || ! class_exists( 'ClientCrafter_Db' ) ) {
            return false;
        }

        global $wpdb;
        $full  = ClientCrafter_Db::table( $tables[ $type ] );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $found = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE id = %d", $full, $id ) );
        if ( $found !== $id ) {
            return false;
        }

        /**
         * Filters whether the current user may view a specific CRM record.
         *
         * @param bool   $allowed Whether access is allowed.
         * @param string $table   Table short name (companies, people, deals).
         * @param int    $id      Record ID.
         * @param int    $user_id Current user ID.
         */
        return (bool) apply_filters( 'clientcrafter_user_can_view_record', true, $tables[ $type ], $id, get_current_user_id() );
    }

    /**
     * Role → capability map stored in options (editable roles only; admin always has all).
     *
     * @return array<string, string[]>
     */
    public static function role_grants() {
        $stored = get_option( ClientCrafter_Settings::ROLE_CAPS, array() );
        if ( ! is_array( $stored ) ) {
            return array();
        }
        $out = array();
        foreach ( $stored as $role => $caps ) {
            $role = sanitize_key( (string) $role );
            if ( '' === $role || 'administrator' === $role ) {
                continue;
            }
            if ( ! is_array( $caps ) ) {
                continue;
            }
            $clean = array();
            foreach ( $caps as $cap ) {
                $cap = sanitize_key( (string) $cap );
                if ( in_array( $cap, self::all(), true ) ) {
                    $clean[] = $cap;
                }
            }
            $out[ $role ] = array_values( array_unique( $clean ) );
        }
        return $out;
    }

    /**
     * Apply a role → capability map: revoke CRM caps from editable roles, then grant.
     *
     * Administrator is never modified here (always has all via grant_admin_caps).
     *
     * @param array<string, string[]> $grants Role slug → capability list.
     * @return array<string, string[]>|WP_Error Normalized grants.
     */
    public static function save_role_grants( array $grants ) {
        if ( ! function_exists( 'get_editable_roles' ) || ! function_exists( 'get_role' ) ) {
            return new WP_Error( 'unavailable', __( 'Role APIs are not available.', 'aix-agency-crm' ), array( 'status' => 500 ) );
        }

        $editable = get_editable_roles();
        if ( ! is_array( $editable ) ) {
            $editable = array();
        }

        $normalized = array();
        foreach ( $grants as $role_slug => $caps ) {
            $role_slug = sanitize_key( (string) $role_slug );
            if ( '' === $role_slug || 'administrator' === $role_slug || ! isset( $editable[ $role_slug ] ) ) {
                continue;
            }
            if ( ! is_array( $caps ) ) {
                $caps = array();
            }
            $clean = array();
            foreach ( $caps as $cap ) {
                $cap = sanitize_key( (string) $cap );
                if ( in_array( $cap, self::all(), true ) ) {
                    $clean[] = $cap;
                }
            }
            $normalized[ $role_slug ] = array_values( array_unique( $clean ) );
        }

        foreach ( array_keys( $editable ) as $role_slug ) {
            if ( 'administrator' === $role_slug ) {
                continue;
            }
            $role = get_role( $role_slug );
            if ( ! $role ) {
                continue;
            }
            foreach ( self::all() as $cap ) {
                $role->remove_cap( $cap );
            }
            $to_grant = $normalized[ $role_slug ] ?? array();
            foreach ( $to_grant as $cap ) {
                $role->add_cap( $cap );
            }
        }

        self::grant_admin_caps();
        update_option( ClientCrafter_Settings::ROLE_CAPS, $normalized, false );
        return $normalized;
    }

    /**
     * Payload for Settings UI: editable roles + current grants + labels.
     *
     * @return array<string, mixed>
     */
    public static function settings_payload() {
        $roles = array();
        if ( function_exists( 'get_editable_roles' ) ) {
            foreach ( get_editable_roles() as $slug => $info ) {
                $roles[] = array(
                    'slug' => (string) $slug,
                    'name' => isset( $info['name'] ) ? (string) translate_user_role( $info['name'] ) : (string) $slug,
                );
            }
        }
        return array(
            'capabilities' => self::all(),
            'labels'       => self::labels(),
            'roles'        => $roles,
            'grants'       => self::role_grants(),
        );
    }
}
