<?php
/**
 * Wholesale role rules for the customer import.
 *
 * Resolves a row's `wholesale_role` cell to a registered wholesale role, and decides what happens
 * to a matched user's current role (the FR5 role table). The preview uses the decision to predict
 * New / Will update / Unchanged / Skipped; the row processor applies it. Only roles WWP registers as
 * wholesale roles at the time of the import are ever assigned (NFR Security).
 *
 * Scaffold for epic #1104. Consumed by: preview (#1106) and row processor (#1107).
 *
 * @package WooCommerceWholeSalePrices
 * @since   2.4.0
 * @see     https://github.com/Rymera-Web-Co/woocommerce-wholesale-prices/issues/1105
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'WWP_Customer_Import_Roles' ) ) {

    /**
     * Role resolution and the FR5 role decision.
     *
     * @since 2.4.0
     */
    class WWP_Customer_Import_Roles {

        /**
         * Replace the user's role with the target wholesale role.
         *
         * @since 2.4.0
         */
        const DECISION_CHANGE = 'change';

        /**
         * The user already has the target role: no role change ("Already has this role").
         *
         * @since 2.4.0
         */
        const DECISION_SAME = 'same';

        /**
         * Leave the account alone; get_skip_reason() says why.
         *
         * @since 2.4.0
         */
        const DECISION_SKIP = 'skip';

        /**
         * Non-wholesale roles an import may replace (FR5.2).
         *
         * Never add a staff role (administrator, shop_manager, editor) here: decide_role() relies on
         * their absence to skip staff accounts by default. The `wwp_customer_import_role_decision`
         * filter can still override that decision, so a listener returning 'change' must check the
         * user's roles itself.
         *
         * @since 2.4.0
         */
        const REPLACEABLE_ROLES = array( 'customer', 'subscriber' );

        /**
         * Resolve a `wholesale_role` cell to a registered wholesale role key.
         *
         * Matches the role key first, then the role name, both ignoring case and surrounding spaces.
         *
         * @since 2.4.0
         * @access public
         *
         * @param string $value Cell value: a role key or role name.
         * @return string The role key, or '' when the value is empty or matches no wholesale role.
         */
        public static function resolve_role( $value ) {
            $value = strtolower( trim( (string) $value ) );

            if ( '' === $value ) {
                return '';
            }

            $roles = self::get_wholesale_roles();

            foreach ( array_keys( $roles ) as $key ) {
                if ( strtolower( (string) $key ) === $value ) {
                    return (string) $key;
                }
            }

            foreach ( $roles as $key => $role ) {
                $name = is_array( $role ) && isset( $role['roleName'] ) ? (string) $role['roleName'] : '';

                if ( '' !== $name && strtolower( trim( $name ) ) === $value ) {
                    return (string) $key;
                }
            }

            return '';
        }

        /**
         * Decide what an import does to a matched user's current role (FR5.2).
         *
         * - Customer, subscriber, or a different wholesale role: change.
         * - Already has the target wholesale role: same.
         * - A target that is not a registered wholesale role: skip, so no other role is ever assigned.
         * - Any other role (administrator, shop manager, WWLC's unapproved or rejected, …) or a
         *   network super admin on Multisite: skip.
         *
         * A user with no role is skipped, except a Multisite network user who isn't a member of this
         * site yet when the importer can manage network users: that user is added to the site with the
         * wholesale role (a change). Anyone else must use core's invitation flow, which the user confirms.
         *
         * @since 2.4.0
         * @access public
         *
         * @param WP_User  $user        The matched user.
         * @param string   $target_role The registered wholesale role the row assigns.
         * @param int|null $importer_id User running the import. Pass the job's user in batches, which
         *                              run with no current user. Default the current user.
         * @return string One of the DECISION_* constants.
         */
        public static function decide_role( WP_User $user, $target_role, $importer_id = null ) {
            $wholesale_roles = array_keys( self::get_wholesale_roles() );
            $allowed_roles   = array_merge( self::REPLACEABLE_ROLES, $wholesale_roles );
            $current_roles   = array_values( (array) $user->roles );
            $importer_id     = null === $importer_id ? get_current_user_id() : absint( $importer_id );

            // Never filterable: no role other than a registered wholesale role is ever assigned.
            if ( ! in_array( $target_role, $wholesale_roles, true ) ) {
                return self::DECISION_SKIP;
            }

            if ( is_multisite() && is_super_admin( $user->ID ) ) {
                $decision = self::DECISION_SKIP;
            } elseif ( empty( $current_roles ) ) {
                $can_add  = is_multisite() && ! is_user_member_of_blog( $user->ID ) && user_can( $importer_id, 'manage_network_users' );
                $decision = $can_add ? self::DECISION_CHANGE : self::DECISION_SKIP;
            } elseif ( array_diff( $current_roles, $allowed_roles ) ) {
                $decision = self::DECISION_SKIP;
            } elseif ( in_array( $target_role, $current_roles, true ) ) {
                $decision = self::DECISION_SAME;
            } else {
                $decision = self::DECISION_CHANGE;
            }

            /**
             * Filters how an import treats a matched user's current role.
             *
             * Return 'change', 'same' or 'skip' to override the default decision for a user.
             *
             * @since 2.4.0
             *
             * @param string  $decision    'change', 'same' or 'skip'.
             * @param WP_User $user        The matched user.
             * @param string  $target_role The wholesale role the row assigns.
             * @param int     $importer_id User running the import (the job's user in batches).
             */
            $filtered = apply_filters( WWP_Customer_Import_Hooks::ROLE_DECISION, $decision, $user, $target_role, $importer_id );

            $valid = array( self::DECISION_CHANGE, self::DECISION_SAME, self::DECISION_SKIP );

            return in_array( $filtered, $valid, true ) ? $filtered : $decision;
        }

        /**
         * Why a skipped user was skipped, as the preview, the results and the failed-rows file show it.
         *
         * A Multisite network user who isn't on this site was skipped because only a network admin's
         * import adds them ({@see self::decide_role()}), so they get their own reason. Every other skip,
         * a super admin included, has a non-customer role.
         *
         * @since 2.4.0
         * @access public
         * @see   https://github.com/Rymera-Web-Co/woocommerce-wholesale-prices/issues/1142
         *
         * @param WP_User $user The skipped user.
         * @return string Translated reason.
         */
        public static function get_skip_reason( WP_User $user ) {
            if ( is_multisite() && ! is_super_admin( $user->ID ) && ! is_user_member_of_blog( $user->ID ) ) {
                return __( 'Account is on another site in this network. Only a network admin can add it to this site.', 'woocommerce-wholesale-prices' );
            }

            return __( 'Account has a non-customer role', 'woocommerce-wholesale-prices' );
        }

        /**
         * The registered wholesale roles, keyed by role key.
         *
         * @since 2.4.0
         * @access private
         *
         * @return array
         */
        private static function get_wholesale_roles() {
            return (array) WWP_Wholesale_Roles::getInstance()->getAllRegisteredWholesaleRoles();
        }
    }
}
