<?php
/**
 * "Import your wholesale customers" WooCommerce Admin Inbox note.
 *
 * A one-time, store-wide note for stores with no wholesale customers yet, linking to the Import &
 * Export screen. It is checked once, by a single WP-Cron event a few days after activation (never on
 * `admin_init`, so big stores pay no per-request cost, #1094), and it goes away by itself as soon as
 * any route assigns a registered wholesale role. Once resolved, it never comes back.
 *
 * @package WooCommerceWholeSalePrices
 * @since   2.4.0
 * @see     https://github.com/Rymera-Web-Co/woocommerce-wholesale-prices/issues/1113
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'WWP_Import_Customers_Note' ) ) {

    /**
     * Class WWP_Import_Customers_Note.
     *
     * @since 2.4.0
     */
    class WWP_Import_Customers_Note {

        /**
         * WC Admin Note unique name.
         *
         * @since 2.4.0
         */
        const NOTE_NAME = 'wc-admin-wwp-import-customers';

        /**
         * Name of the note's "Import customers" action.
         *
         * @since 2.4.0
         */
        const IMPORT_ACTION = 'wwp-import-customers';

        /**
         * Days after activation (or upgrade) before the store is checked.
         *
         * @since 2.4.0
         */
        const DELAY_DAYS = 3;

        /**
         * WWP_Import_Customers_Note constructor.
         *
         * @since 2.4.0
         * @access public
         */
        public function __construct() {
            // Create or rule out the note.
            add_action( WWP_Customer_Import_Export::NOTE_CRON_HOOK, array( $this, 'maybe_add_note' ) );

            // Remove the note once any route assigns a wholesale role: imports and set_role() fire
            // set_user_role, WWLC approvals (WP_User::add_role()) fire add_user_role.
            add_action( 'set_user_role', array( $this, 'maybe_resolve' ), 10, 2 );
            add_action( 'add_user_role', array( $this, 'maybe_resolve' ), 10, 2 );

            // The note's button resolves it too.
            add_action( 'woocommerce_note_action_' . self::IMPORT_ACTION, array( $this, 'resolve_on_click' ) );
        }

        /**
         * Schedule the one-shot note check. Called from WWP_Bootstrap::_activate(), which reruns on
         * every version change, so existing installs get the check after upgrading.
         *
         * @since 2.4.0
         * @access public
         */
        public static function init_cron_hook() {
            if ( self::is_resolved() ) {
                return;
            }

            if ( ! wp_next_scheduled( WWP_Customer_Import_Export::NOTE_CRON_HOOK ) ) {
                wp_schedule_single_event( time() + self::DELAY_DAYS * DAY_IN_SECONDS, WWP_Customer_Import_Export::NOTE_CRON_HOOK );
            }
        }

        /**
         * Create the note when the store has no wholesale customers, or rule it out for good when it
         * has one. A note that already exists, live or dismissed, is left as it is, so a rerun after
         * an upgrade never duplicates or resurrects it. The option is not set when the note is
         * created: the role listener and the button set it when the note goes away.
         *
         * @since 2.4.0
         * @access public
         */
        public function maybe_add_note() {
            if ( self::is_resolved() ) {
                return;
            }

            // If WC Admin is not active then don't proceed.
            if ( ! WWP_Helper_Functions::is_wc_admin_active() ) {
                return;
            }

            try {

                $data_store = \WC_Data_Store::load( 'admin-note' );

                // We already have this note? Then exit, we're done.
                if ( ! empty( $data_store->get_notes_with_name( self::NOTE_NAME ) ) ) {
                    return;
                }

                if ( WWP_Wholesale_Roles::getInstance()->has_any_wholesale_user() ) {
                    update_option( WWP_IMPORT_CUSTOMERS_NOTE_RESOLVED, 'yes', 'no' );
                    return;
                }

                $note = WWP_Helper_Functions::wc_admin_note_instance();
                $note->set_title( __( 'Import your wholesale customers from a spreadsheet', 'woocommerce-wholesale-prices' ) );
                $note->set_content(
                    __(
                        "Moving from a spreadsheet or another platform? Upload a CSV file and Wholesale Prices creates each customer's account with the right wholesale role. You'll see a preview before anything is saved.",
                        'woocommerce-wholesale-prices'
                    )
                );
                $note->set_content_data( (object) array() );
                $note->set_type( $note::E_WC_ADMIN_NOTE_INFORMATIONAL );
                $note->set_name( self::NOTE_NAME );
                $note->set_source( 'woocommerce-admin' );
                $note->add_action(
                    self::IMPORT_ACTION,
                    __( 'Import customers', 'woocommerce-wholesale-prices' ),
                    WWP_Customer_Import_Screen::get_url( 'inbox' ),
                    $note::E_WC_ADMIN_NOTE_ACTIONED,
                    true
                );
                $note->save();

            } catch ( Exception $e ) {
                return;
            }
        }

        /**
         * Resolve the note when a registered wholesale role is assigned. Runs on every role change
         * (including each row of an import, in cron, Action Scheduler and REST), so the option is
         * read first and nothing else runs once the note is resolved.
         *
         * @since 2.4.0
         * @access public
         *
         * @param int    $user_id The user ID.
         * @param string $role    The role assigned. `set_user_role` can pass an empty role.
         */
        public function maybe_resolve( $user_id, $role ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
            if ( self::is_resolved() ) {
                return;
            }

            if ( empty( $role ) ) {
                return;
            }

            $wholesale_roles = (array) WWP_Wholesale_Roles::getInstance()->getAllRegisteredWholesaleRoles();

            if ( ! isset( $wholesale_roles[ $role ] ) ) {
                return;
            }

            update_option( WWP_IMPORT_CUSTOMERS_NOTE_RESOLVED, 'yes', 'no' );

            $this->action_note();
        }

        /**
         * When "Import customers" is clicked, resolve the note. WooCommerce marks the note actioned and
         * saves it itself right after this hook returns.
         *
         * The hook is keyed on the action name, not the note name, so the note is checked before
         * anything is written.
         *
         * @since 2.4.0
         * @access public
         *
         * @param \Automattic\WooCommerce\Admin\Notes\Note|null $note The note whose action was triggered.
         */
        public function resolve_on_click( $note = null ) {
            if ( ! is_object( $note ) || ! method_exists( $note, 'get_name' ) || self::NOTE_NAME !== $note->get_name() ) {
                return;
            }

            update_option( WWP_IMPORT_CUSTOMERS_NOTE_RESOLVED, 'yes', 'no' );
        }

        /**
         * Mark the note actioned, if it exists.
         *
         * @since 2.4.0
         * @access private
         */
        private function action_note() {
            // If WC Admin is not active then don't proceed.
            if ( ! WWP_Helper_Functions::is_wc_admin_active() ) {
                return;
            }

            try {

                $data_store = \WC_Data_Store::load( 'admin-note' );
                $note_ids   = $data_store->get_notes_with_name( self::NOTE_NAME );

                if ( ! empty( $note_ids ) ) {

                    $note_id = current( $note_ids );
                    $note    = WWP_Helper_Functions::wc_admin_note_instance( $note_id );
                    $note->set_status( $note::E_WC_ADMIN_NOTE_ACTIONED );
                    $note->save();

                }
            } catch ( Exception $e ) {
                return;
            }
        }

        /**
         * Whether the note has been resolved: ruled out, removed by a wholesale role assignment, or
         * clicked.
         *
         * @since 2.4.0
         * @access private
         *
         * @return bool
         */
        private static function is_resolved() {
            return 'yes' === get_option( WWP_IMPORT_CUSTOMERS_NOTE_RESOLVED );
        }
    }

    return new WWP_Import_Customers_Note();
}
