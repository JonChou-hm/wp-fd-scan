<?php
/**
 * Admin notices for a stored WWPP licence key that is cracked or not valid.
 *
 * @package WooCommerceWholeSalePrices
 * @since   2.4.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'WWP_License_Integrity_Notice' ) ) {

    /**
     * Shows a notice on Wholesale Suite screens when the stored WWPP licence key is cracked or not valid.
     *
     * The check reads only the stored key and makes no network call. It never blocks or disables a feature.
     * It also owns the key-status rule (get_key_status()) that the usage check-in reuses, so the notices and the
     * check-in agree on every key.
     *
     * @since 2.4.0
     */
    class WWP_License_Integrity_Notice {

        /**
         * Notice for a key that matches a known crack signature.
         *
         * @since 2.4.0
         * @var string
         */
        const NOTICE_CRACKED = 'cracked';

        /**
         * Notice for a key that is not in a format we issue.
         *
         * @since 2.4.0
         * @var string
         */
        const NOTICE_INVALID = 'invalid';

        /**
         * Key status: no key stored.
         *
         * @since 2.4.0
         * @var string
         */
        const KEY_STATUS_EMPTY = 'empty';

        /**
         * Key status: the key contains a UUID.
         *
         * @since 2.4.0
         * @var string
         */
        const KEY_STATUS_VALID_FORMAT = 'valid_format';

        /**
         * Key status: the key matches a crack signature.
         *
         * @since 2.4.0
         * @var string
         */
        const KEY_STATUS_CRACK = 'crack';

        /**
         * Key status: any other value.
         *
         * @since 2.4.0
         * @var string
         */
        const KEY_STATUS_INVALID = 'invalid';

        /**
         * User meta key prefix for the dismissal timestamp. The notice type is appended.
         *
         * @since 2.4.0
         * @var string
         */
        const DISMISSED_META_PREFIX = 'wwp_license_integrity_notice_dismissed_';

        /**
         * How long a dismissal hides the notice.
         *
         * @since 2.4.0
         * @var int
         */
        const DISMISS_DURATION = 30 * DAY_IN_SECONDS;

        /**
         * The admin-post action and nonce action for dismissing a notice.
         *
         * @since 2.4.0
         * @var string
         */
        const DISMISS_ACTION = 'wwp_dismiss_license_integrity_notice';

        /**
         * Parent menu slug of the Wholesale Suite admin screens.
         *
         * @since 2.4.0
         * @var string
         */
        const WWS_MENU_SLUG = 'wholesale-suite';

        /**
         * Screen id of the licence page when it is registered under the WordPress Settings menu.
         *
         * @since 2.4.0
         * @var string
         */
        const LEGACY_LICENSE_SCREEN_ID = 'settings_page_wws-license-settings';

        /**
         * A genuine key contains a UUID. Not anchored, so keys pasted with extra characters still match.
         *
         * @since 2.4.0
         * @var string
         */
        const UUID_PATTERN = '/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/i';

        /**
         * Crack signatures: only `*` and `-`, an `XXXX-XXXX` placeholder, a crack keyword, or 32 uppercase letters or digits.
         *
         * @since 2.4.0
         * @var string[]
         */
        const CRACK_PATTERNS = array(
            '/^[*\-]+$/',
            '/^X{4}(-X{4})+$/',
            '/bypass|nullified|weadown/i',
            '/^[0-9A-Z]{32}$/',
        );

        /**
         * Product page linked from the cracked-key notice.
         *
         * @since 2.4.0
         * @var string
         */
        const OFFICIAL_VERSION_URL = 'https://wholesalesuiteplugin.com/woocommerce-wholesale-prices-premium/';

        /**
         * Account page linked from the invalid-key notice.
         *
         * @since 2.4.0
         * @var string
         */
        const MY_ACCOUNT_URL = 'https://wholesalesuiteplugin.com/my-account/';

        /**
         * Property that holds the single main instance of WWP_License_Integrity_Notice.
         *
         * @since 2.4.0
         * @var WWP_License_Integrity_Notice
         */
        private static $_instance;

        /**
         * Ensure that only one instance of WWP_License_Integrity_Notice is loaded or can be loaded (Singleton Pattern).
         *
         * @since 2.4.0
         * @access public
         *
         * @return WWP_License_Integrity_Notice
         */
        public static function instance() {
            if ( ! self::$_instance instanceof self ) {
                self::$_instance = new self();
            }

            return self::$_instance;
        }

        /**
         * Classify a stored licence key.
         *
         * @since 2.4.0
         * @access public
         *
         * @param mixed $key The stored licence key.
         * @return string NOTICE_CRACKED, NOTICE_INVALID, or an empty string when no notice applies.
         */
        public static function classify_key( $key ) {
            switch ( self::get_key_status( $key ) ) {
                case self::KEY_STATUS_CRACK:
                    return self::NOTICE_CRACKED;
                case self::KEY_STATUS_INVALID:
                    return self::NOTICE_INVALID;
                default:
                    // An empty key already gets WWPP's own "no licence" notice.
                    return '';
            }
        }

        /**
         * Get the status of a stored licence key: the one detection rule behind the admin notices and the usage check-in.
         *
         * Whitespace is removed first. A key that contains a UUID is `valid_format` even when it also contains a crack
         * keyword, so the notices and the check-in agree on every key. A value that is not a scalar, such as
         * an array, counts as empty.
         *
         * @since 2.4.0
         * @access public
         *
         * @param mixed $key The stored licence key.
         * @return string KEY_STATUS_EMPTY, KEY_STATUS_VALID_FORMAT, KEY_STATUS_CRACK, or KEY_STATUS_INVALID.
         */
        public static function get_key_status( $key ) {
            $key = preg_replace( '/\s+/', '', is_scalar( $key ) ? (string) $key : '' );

            if ( '' === $key ) {
                return self::KEY_STATUS_EMPTY;
            }

            if ( preg_match( self::UUID_PATTERN, $key ) ) {
                return self::KEY_STATUS_VALID_FORMAT;
            }

            foreach ( self::CRACK_PATTERNS as $pattern ) {
                if ( preg_match( $pattern, $key ) ) {
                    return self::KEY_STATUS_CRACK;
                }
            }

            return self::KEY_STATUS_INVALID;
        }

        /**
         * Get the notice to show the current user on the current screen.
         *
         * @since 2.4.0
         * @access public
         *
         * @return string NOTICE_CRACKED, NOTICE_INVALID, or an empty string when no notice should show.
         */
        public function get_notice_to_show() {
            if (
                ! WWP_Helper_Functions::is_wwpp_active()
                || ! defined( 'WWPP_OPTION_LICENSE_KEY' )
                || ! current_user_can( $this->get_required_capability() )
                || ! $this->is_wholesale_suite_screen()
            ) {
                return '';
            }

            $notice = self::classify_key( WWP_Helper_Functions::get_suite_license_option( WWPP_OPTION_LICENSE_KEY, '' ) );

            if ( '' === $notice || $this->is_dismissed( get_current_user_id(), $notice ) ) {
                return '';
            }

            return $notice;
        }

        /**
         * Check whether a user dismissed a notice within the last DISMISS_DURATION.
         *
         * @since 2.4.0
         * @access public
         *
         * @param int    $user_id User ID.
         * @param string $notice  NOTICE_CRACKED or NOTICE_INVALID.
         * @return bool True when the notice is still dismissed.
         */
        public function is_dismissed( $user_id, $notice ) {
            $dismissed_at = (int) get_user_meta( $user_id, self::DISMISSED_META_PREFIX . $notice, true );

            return $dismissed_at > 0 && ( time() - $dismissed_at ) < self::DISMISS_DURATION;
        }

        /**
         * Record that a user dismissed a notice now.
         *
         * @since 2.4.0
         * @access public
         *
         * @param int    $user_id User ID.
         * @param string $notice  NOTICE_CRACKED or NOTICE_INVALID.
         * @return void
         */
        public function dismiss( $user_id, $notice ) {
            if ( in_array( $notice, array( self::NOTICE_CRACKED, self::NOTICE_INVALID ), true ) ) {
                update_user_meta( $user_id, self::DISMISSED_META_PREFIX . $notice, time() );
            }
        }

        /**
         * Render the notice. Attached to `admin_notices`.
         *
         * @since 2.4.0
         * @access public
         *
         * @return void
         */
        public function render_notice() {
            $notice = $this->get_notice_to_show();

            if ( '' === $notice ) {
                return;
            }

            $license_url = $this->get_license_page_url();
            $dismiss_url = wp_nonce_url(
                add_query_arg(
                    array(
                        'action' => self::DISMISS_ACTION,
                        'notice' => $notice,
                    ),
                    admin_url( 'admin-post.php' )
                ),
                self::DISMISS_ACTION
            );

            if ( self::NOTICE_CRACKED === $notice ) {
                $primary_url = add_query_arg(
                    array(
                        'utm_source'   => 'wwp',
                        'utm_medium'   => 'admin-notice',
                        'utm_campaign' => 'unofficial-copy',
                        'utm_content'  => 'get-official',
                    ),
                    self::OFFICIAL_VERSION_URL
                );
            } else {
                $find_key_url = add_query_arg(
                    array(
                        'utm_source'   => 'wwp',
                        'utm_medium'   => 'admin-notice',
                        'utm_campaign' => 'invalid-key',
                        'utm_content'  => 'find-key',
                    ),
                    self::MY_ACCOUNT_URL
                );
            }

            require WWP_VIEWS_PATH . 'view-wwp-license-integrity-notice.php';
        }

        /**
         * Handle a notice dismissal. Attached to `admin_post_{DISMISS_ACTION}`.
         *
         * @since 2.4.0
         * @access public
         *
         * @return void
         */
        public function handle_dismiss() {
            check_admin_referer( self::DISMISS_ACTION );

            if ( ! current_user_can( $this->get_required_capability() ) ) {
                wp_die( esc_html__( 'You do not have permission to do this.', 'woocommerce-wholesale-prices' ), 403 );
            }

            $notice = isset( $_GET['notice'] ) ? sanitize_key( wp_unslash( $_GET['notice'] ) ) : '';
            $this->dismiss( get_current_user_id(), $notice );

            wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=' . self::WWS_MENU_SLUG ) );
            exit;
        }

        /**
         * Capability needed to see and dismiss the notice.
         *
         * A network-managed licence can only be changed on the network admin licence page, so only users who can
         * reach that page see the notice.
         *
         * @since 2.4.0
         * @access private
         *
         * @return string Capability name.
         */
        private function get_required_capability() {
            return WWP_Helper_Functions::is_network_license_context() ? 'manage_network_options' : 'manage_options';
        }

        /**
         * Check whether the current screen is a Wholesale Suite admin screen.
         *
         * @since 2.4.0
         * @access private
         *
         * @return bool
         */
        private function is_wholesale_suite_screen() {
            $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

            if ( ! $screen ) {
                return false;
            }

            return self::WWS_MENU_SLUG === $screen->parent_base || self::LEGACY_LICENSE_SCREEN_ID === $screen->id;
        }

        /**
         * URL of the WWPP tab on the licence settings page, matching where WWP_WWS_License_Manager registers it.
         *
         * @since 2.4.0
         * @access private
         *
         * @return string
         */
        private function get_license_page_url() {
            if ( WWP_Helper_Functions::is_network_license_context() ) {
                return network_admin_url( 'admin.php?page=wws-ms-license-settings&tab=wwpp' );
            }

            return admin_url( 'admin.php?page=wws-license-settings&tab=wwpp' );
        }

        /**
         * Execute model.
         *
         * @since 2.4.0
         * @access public
         *
         * @return void
         */
        public function run() {
            add_action( 'admin_notices', array( $this, 'render_notice' ) );
            add_action( 'admin_post_' . self::DISMISS_ACTION, array( $this, 'handle_dismiss' ) );
        }
    }
}
