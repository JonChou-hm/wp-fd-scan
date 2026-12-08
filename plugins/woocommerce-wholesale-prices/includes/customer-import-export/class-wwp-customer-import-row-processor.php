<?php
/**
 * Processes one import row into a wholesale customer.
 *
 * Creates a new customer with the row's wholesale role (FR4), or applies the FR5 role table to the
 * customer the row's email matches. Staff accounts are skipped by default; the
 * `wwp_customer_import_role_decision` filter can override that. The import job's batches (#1108)
 * call {@see WWP_Customer_Import_Row_Processor::process()} once per row.
 *
 * Each row can fire core's `user_register`, `set_user_role` and `profile_update`. The batches must
 * unhook the onboarding listeners on `set_user_role` and `add_user_role` (WWP_Onboarding_Emails::maybe_dispatch(),
 * WWP_Onboarding_Telemetry::schedule_reconcile() and WWP_Onboarding_WWP_Section::flush_detector_cache())
 * while they run.
 *
 * Scaffold for epic #1104, implemented by #1107.
 *
 * @package WooCommerceWholeSalePrices
 * @since   2.4.0
 * @see     https://github.com/Rymera-Web-Co/woocommerce-wholesale-prices/issues/1107
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'WWP_Customer_Import_Row_Processor' ) ) {

    /**
     * Creates or updates the customer for one import row.
     *
     * @since 2.4.0
     */
    class WWP_Customer_Import_Row_Processor {

        /**
         * A new customer was created.
         *
         * @since 2.4.0
         */
        const RESULT_CREATED = 'created';

        /**
         * A matched customer's role or profile changed.
         *
         * @since 2.4.0
         */
        const RESULT_UPDATED = 'updated';

        /**
         * A matched customer already had the role and nothing changed (D8).
         *
         * @since 2.4.0
         */
        const RESULT_UNCHANGED = 'unchanged';

        /**
         * The account was left alone, for example a staff account.
         *
         * @since 2.4.0
         */
        const RESULT_SKIPPED = 'skipped';

        /**
         * The row could not be imported.
         *
         * @since 2.4.0
         */
        const RESULT_FAILED = 'failed';

        /**
         * Results whose rows weren't imported and need the user's attention: they go to the failed-rows
         * file and the results screen's row list.
         *
         * @since 2.4.0
         */
        const ATTENTION_RESULTS = array( self::RESULT_FAILED, self::RESULT_SKIPPED );

        /**
         * Length of the random password a created customer gets (FR4.5).
         *
         * @since 2.4.0
         */
        const PASSWORD_LENGTH = 24;

        /**
         * Single main instance of WWP_Customer_Import_Row_Processor.
         *
         * @since 2.4.0
         * @access private
         * @var WWP_Customer_Import_Row_Processor|null
         */
        private static $_instance = null;

        /**
         * Ensure only one instance is loaded (Singleton Pattern).
         *
         * @since 2.4.0
         * @access public
         *
         * @return WWP_Customer_Import_Row_Processor
         */
        public static function instance() {
            if ( ! self::$_instance instanceof self ) {
                self::$_instance = new self();
            }

            return self::$_instance;
        }

        /**
         * Create or update the customer for one row.
         *
         * The preview can be up to 24 hours old, so the email match and the username are checked
         * again here: a row whose email now belongs to an account updates it, and a username that
         * now belongs to another account fails the row.
         *
         * @since 2.4.0
         * @access public
         *
         * @param array                   $row        Column key => cell value, already parsed.
         * @param int                     $row_number 1-based data row number (the header isn't counted).
         * @param WWP_Customer_Import_Job $job        The job the row belongs to.
         * @return array{result:string,reason:string,user_id:int} `result` is one of the RESULT_*
         *                                                         constants (and so a count key);
         *                                                         `reason` is set for unchanged,
         *                                                         skipped and failed rows; `user_id`
         *                                                         is 0 when no user was matched or
         *                                                         created. Select rows for the
         *                                                         failed-rows file by `result`
         *                                                         (failed/skipped), never by a
         *                                                         non-empty `reason`.
         */
        public function process( $row, $row_number, WWP_Customer_Import_Job $job ) {
            $email = isset( $row['email'] ) ? trim( (string) $row['email'] ) : '';

            if ( '' === $email ) {
                return self::result( self::RESULT_FAILED, __( 'The email is empty. Add the customer\'s email address.', 'woocommerce-wholesale-prices' ) );
            }

            if ( ! is_email( $email ) ) {
                /* translators: %s: the email cell's value. */
                return self::result( self::RESULT_FAILED, sprintf( __( '"%s" isn\'t a valid email address. Correct the email address.', 'woocommerce-wholesale-prices' ), $email ) );
            }

            $role_cell = isset( $row['wholesale_role'] ) ? trim( (string) $row['wholesale_role'] ) : '';
            $role      = WWP_Customer_Import_Roles::resolve_role( '' === $role_cell ? $job->get_default_role() : $role_cell );

            if ( '' === $role && '' === $role_cell ) {
                return self::result( self::RESULT_FAILED, __( 'The default wholesale role no longer exists. Choose another default role and import the file again.', 'woocommerce-wholesale-prices' ) );
            }

            if ( '' === $role ) {
                /* translators: %s: the wholesale_role cell's value. */
                return self::result( self::RESULT_FAILED, sprintf( __( '"%s" isn\'t a wholesale role. Use a wholesale role\'s key or name, or leave the cell empty to use the default role.', 'woocommerce-wholesale-prices' ), $role_cell ) );
            }

            // Matched by email only (FR5.1). The users table's collation makes the lookup ignore case, as the preview's does.
            $user     = get_user_by( 'email', $email );
            $username = isset( $row['username'] ) ? trim( (string) $row['username'] ) : '';

            if ( '' !== $username ) {
                // The login wp_insert_user() would save for this username.
                /** This filter is documented in wp-includes/user.php */
                $login    = trim( (string) apply_filters( 'pre_user_login', sanitize_user( $username, true ) ) );
                $owner_id = '' === $login ? false : username_exists( $login );

                if ( $owner_id && ( ! $user instanceof WP_User || (int) $owner_id !== $user->ID ) ) {
                    /* translators: %s: the username cell's value. */
                    return self::result( self::RESULT_FAILED, sprintf( __( 'The username "%s" belongs to another account. Change it, or leave the cell empty to create one from the email address.', 'woocommerce-wholesale-prices' ), $username ) );
                }
            }

            if ( $user instanceof WP_User ) {
                return $this->update_user( $user, $row, $role, $job );
            }

            return $this->create_user( $email, $username, $row, $role, $job );
        }

        /**
         * Set a row's non-empty profile cells on a customer, without saving (FR4.4, FR5.3).
         *
         * An empty cell never clears a value. Public so the preview (#1106) can predict whether a
         * matched customer's profile would change.
         *
         * @since 2.4.0
         * @access public
         *
         * @param WC_Customer $customer The customer.
         * @param array       $row      Column key => cell value.
         * @return bool True when a value differs from the customer's current one.
         */
        public static function apply_profile( WC_Customer $customer, $row ) {
            foreach ( WWP_Customer_Import_Columns::PROFILE_COLUMNS as $key ) {
                if ( isset( $row[ $key ] ) ) {
                    WWP_Customer_Import_Columns::set_value( $customer, $key, $row[ $key ] );
                }
            }

            return ! empty( $customer->get_changes() );
        }

        /**
         * Whether an import run by this user may update a matched customer's profile fields.
         *
         * On Multisite, core lets only users with `manage_network_users` edit another user
         * (`map_meta_cap()` for `edit_user`), and every matched user is a network user.
         *
         * @since 2.4.0
         * @access public
         *
         * @param int $importer_id User running the import.
         * @return bool
         */
        public static function can_update_profile( $importer_id ) {
            return ! is_multisite() || user_can( $importer_id, 'manage_network_users' );
        }

        /**
         * Create a customer with the row's wholesale role (FR4).
         *
         * Uses wp_insert_user(), not wc_create_new_customer(): that one forces the `customer` role
         * and sends WooCommerce's New account email.
         *
         * @since 2.4.0
         * @access private
         *
         * @param string                  $email    The row's email.
         * @param string                  $username The row's username, or '' to generate one.
         * @param array                   $row      Column key => cell value.
         * @param string                  $role     Registered wholesale role key.
         * @param WWP_Customer_Import_Job $job      The job the row belongs to.
         * @return array{result:string,reason:string,user_id:int}
         */
        private function create_user( $email, $username, $row, $role, WWP_Customer_Import_Job $job ) {
            $user_id = wp_insert_user(
                array(
                    'user_login' => '' === $username ? wc_create_new_customer_username( $email ) : $username,
                    'user_email' => $email,
                    // Unknown to anyone: the customer sets their own through the invitation or a password reset (FR4.5).
                    'user_pass'  => wp_generate_password( self::PASSWORD_LENGTH, true, true ),
                    'role'       => $role,
                )
            );

            if ( is_wp_error( $user_id ) ) {
                return self::result( self::RESULT_FAILED, $user_id->get_error_message() );
            }

            $customer = new WC_Customer( $user_id );

            if ( self::apply_profile( $customer, $row ) ) {
                $customer->save();
            }

            $this->fire_user_hooks( $user_id, $row, self::RESULT_CREATED, $job );

            return self::result( self::RESULT_CREATED, '', $user_id );
        }

        /**
         * Apply the FR5 role table, and the profile fields when asked, to a matched customer.
         *
         * Never calls wp_update_user() for the role, which runs WWLC's approval path, or
         * WC_Customer::set_email(), which sends WordPress's "Email changed" notice on a case-only
         * difference.
         *
         * @since 2.4.0
         * @access private
         *
         * @param WP_User                 $user The matched user.
         * @param array                   $row  Column key => cell value.
         * @param string                  $role Registered wholesale role key.
         * @param WWP_Customer_Import_Job $job  The job the row belongs to.
         * @return array{result:string,reason:string,user_id:int}
         */
        private function update_user( WP_User $user, $row, $role, WWP_Customer_Import_Job $job ) {
            // Batches run with no current user, so pass the user who started the import.
            $decision = WWP_Customer_Import_Roles::decide_role( $user, $role, $job->get_user_id() );

            if ( WWP_Customer_Import_Roles::DECISION_SKIP === $decision ) {
                return self::result( self::RESULT_SKIPPED, WWP_Customer_Import_Roles::get_skip_reason( $user ), $user->ID );
            }

            if ( WWP_Customer_Import_Roles::DECISION_CHANGE === $decision ) {
                // The role is replaced, not added (FR5). A network user who isn't on this site yet is added to it.
                if ( is_multisite() && ! is_user_member_of_blog( $user->ID ) ) {
                    $added = add_user_to_blog( get_current_blog_id(), $user->ID, $role );

                    if ( is_wp_error( $added ) ) {
                        return self::result( self::RESULT_FAILED, $added->get_error_message(), $user->ID );
                    }
                } else {
                    $user->set_role( $role );
                }
            }

            $profile_changed = false;

            if ( $job->should_update_profile() && self::can_update_profile( $job->get_user_id() ) ) {
                $customer        = new WC_Customer( $user->ID );
                $profile_changed = self::apply_profile( $customer, $row );

                if ( $profile_changed ) {
                    // WC_Customer::save() calls wp_update_user() for an existing user (class-wc-customer-data-store.php),
                    // so profile_update and WWLC's wwlc_profile_update still run once. That's harmless: the role was
                    // already set above, and WWLC's unapproved users are skipped.
                    $customer->save();
                }
            }

            if ( WWP_Customer_Import_Roles::DECISION_SAME === $decision && ! $profile_changed ) {
                return self::result( self::RESULT_UNCHANGED, __( 'Already has this role', 'woocommerce-wholesale-prices' ), $user->ID );
            }

            $this->fire_user_hooks( $user->ID, $row, self::RESULT_UPDATED, $job );

            return self::result( self::RESULT_UPDATED, '', $user->ID );
        }

        /**
         * Fire the per-user hooks for a created or updated user (FR7.4, FR7.5).
         *
         * @since 2.4.0
         * @access private
         *
         * @param int                     $user_id The created or updated user.
         * @param array                   $row     Column key => cell value.
         * @param string                  $result  RESULT_CREATED or RESULT_UPDATED.
         * @param WWP_Customer_Import_Job $job     The job the row belongs to.
         */
        private function fire_user_hooks( $user_id, $row, $result, WWP_Customer_Import_Job $job ) {
            /**
             * Fires to save an add-on's columns for a created or updated user.
             *
             * @since 2.4.0
             *
             * @param int   $user_id The user's ID.
             * @param array $row     Column key => cell value, including the add-on's columns.
             * @param bool  $is_new  True when the import created the user.
             */
            do_action( WWP_Customer_Import_Hooks::SAVE_ROW, $user_id, $row, self::RESULT_CREATED === $result );

            /**
             * Fires after the import creates or updates a user.
             *
             * @since 2.4.0
             *
             * @param int    $user_id The user's ID.
             * @param array  $row     Column key => cell value.
             * @param string $result  'created' or 'updated'.
             * @param int    $job_id  The import job's ID.
             */
            do_action( WWP_Customer_Import_Hooks::AFTER_USER, $user_id, $row, $result, $job->get_id() );
        }

        /**
         * One process() result.
         *
         * @since 2.4.0
         * @access private
         *
         * @param string $result  One of the RESULT_* constants.
         * @param string $reason  Why, for unchanged, skipped and failed rows.
         * @param int    $user_id The matched or created user, or 0.
         * @return array{result:string,reason:string,user_id:int}
         */
        private static function result( $result, $reason = '', $user_id = 0 ) {
            return array(
                'result'  => $result,
                'reason'  => $reason,
                'user_id' => (int) $user_id,
            );
        }
    }
}
