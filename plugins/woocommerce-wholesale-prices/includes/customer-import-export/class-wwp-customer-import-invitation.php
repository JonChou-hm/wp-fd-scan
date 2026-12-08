<?php
/**
 * Sends the wholesale account invitation email during an import (FR6).
 *
 * Registers {@see WWP_Email_Wholesale_Account_Invitation} with WooCommerce and sends it from the
 * import job's batches, only to customers the import created, only when the job's "Send invitation
 * email" option is on and the `wwp_customer_import_send_invitation` filter agrees (FR7.7).
 *
 * Part of epic #1104. Consumes the job record (S3) and the FR7 hook contract (S16) from scaffold #1105.
 *
 * @package WooCommerceWholeSalePrices
 * @since   2.4.0
 * @see     https://github.com/Rymera-Web-Co/woocommerce-wholesale-prices/issues/1109
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'WWP_Customer_Import_Invitation' ) ) {

    /**
     * Registers and sends the wholesale account invitation email.
     *
     * @since 2.4.0
     */
    class WWP_Customer_Import_Invitation {

        /**
         * Class name of the invitation email, which is also its key in WooCommerce's email list.
         *
         * @since 2.4.0
         */
        const EMAIL_CLASS = 'WWP_Email_Wholesale_Account_Invitation';

        /**
         * Single main instance of WWP_Customer_Import_Invitation.
         *
         * @since 2.4.0
         * @access private
         * @var WWP_Customer_Import_Invitation|null
         */
        private static $_instance = null;

        /**
         * Ensure only one instance is loaded (Singleton Pattern).
         *
         * @since 2.4.0
         * @access public
         *
         * @return WWP_Customer_Import_Invitation
         */
        public static function instance() {
            if ( ! self::$_instance instanceof self ) {
                self::$_instance = new self();
            }

            return self::$_instance;
        }

        /**
         * Register hooks.
         *
         * @since 2.4.0
         * @access public
         */
        public function run() {
            add_filter( 'woocommerce_email_classes', array( $this, 'register_email' ) );
            add_action( WWP_Customer_Import_Hooks::AFTER_USER, array( $this, 'maybe_send' ), 10, 4 );
        }

        /**
         * Add the invitation email to WooCommerce's emails.
         *
         * @since 2.4.0
         * @access public
         *
         * @param array $emails Registered WC_Email instances, keyed by class name.
         * @return array
         */
        public function register_email( $emails ) {
            require_once WWP_INCLUDES_PATH . 'customer-import-export/class-wwp-email-wholesale-account-invitation.php';

            if ( class_exists( self::EMAIL_CLASS ) ) {
                $emails[ self::EMAIL_CLASS ] = new WWP_Email_Wholesale_Account_Invitation();
            }

            return $emails;
        }

        /**
         * Send the invitation to a customer the import just created.
         *
         * Hooked to `wwp_customer_import_after_user`, which the job's batches fire once per created
         * or updated user. WooCommerce still checks the email's own on/off setting when sending.
         *
         * When the site's mailer refuses the email, the job counts it, so the results screen can say
         * how many invitations weren't sent instead of claiming they all were (#1115).
         *
         * @since 2.4.0
         * @access public
         * @see   https://github.com/Rymera-Web-Co/woocommerce-wholesale-prices/issues/1115
         *
         * @param int    $user_id The user's ID.
         * @param array  $row     Column key => cell value.
         * @param string $result  'created' or 'updated'.
         * @param int    $job_id  The import job's ID.
         */
        public function maybe_send( $user_id, $row, $result, $job_id ) {
            if ( WWP_Customer_Import_Row_Processor::RESULT_CREATED !== $result ) {
                return;
            }

            $job = WWP_Customer_Import_Job::get( $job_id );

            if ( ! $job instanceof WWP_Customer_Import_Job || ! $job->should_send_invitation() ) {
                return;
            }

            /**
             * Filters whether a customer the import created gets the invitation email.
             *
             * Runs only when the job's "Send invitation email" option is on.
             *
             * @since 2.4.0
             *
             * @param bool  $send    Whether to send the invitation. Default true.
             * @param int   $user_id The created user's ID.
             * @param array $row     Column key => cell value.
             * @param int   $job_id  The import job's ID.
             */
            if ( ! apply_filters( WWP_Customer_Import_Hooks::SEND_INVITATION, true, $user_id, $row, $job_id ) ) {
                return;
            }

            $emails = WC()->mailer()->get_emails();

            if ( ! isset( $emails[ self::EMAIL_CLASS ] ) ) {
                return;
            }

            // Only an attempted send that failed counts; null means the email is off or wasn't sent.
            if ( false === $emails[ self::EMAIL_CLASS ]->trigger( $user_id ) ) {
                $job->increment_failed_invitations();
            }
        }
    }
}
