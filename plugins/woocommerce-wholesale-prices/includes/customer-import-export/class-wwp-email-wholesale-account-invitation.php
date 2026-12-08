<?php
/**
 * Wholesale account invitation email (FR6).
 *
 * A customer email sent to each customer a wholesale import creates, with a link to set their
 * password. It ships enabled (D3) and is edited or turned off under WooCommerce > Settings > Emails.
 * {@see WWP_Customer_Import_Invitation} decides when it is sent.
 *
 * Like WWP's onboarding emails, it renders through WooCommerce's own email header and footer, so no
 * template files are needed and the store's header image, base colour and footer apply.
 *
 * Part of epic #1104.
 *
 * @package WooCommerceWholeSalePrices
 * @since   2.4.0
 * @see     https://github.com/Rymera-Web-Co/woocommerce-wholesale-prices/issues/1109
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'WWP_Email_Wholesale_Account_Invitation' ) && class_exists( 'WC_Email' ) ) {

    /**
     * The wholesale account invitation email.
     *
     * @since 2.4.0
     */
    class WWP_Email_Wholesale_Account_Invitation extends WC_Email {

        /**
         * Role whose name the email preview in WooCommerce > Settings > Emails shows.
         *
         * @since 2.4.0
         */
        const PREVIEW_ROLE = 'wholesale_customer';

        /**
         * The customer's email address.
         *
         * @since 2.4.0
         * @access public
         * @var string
         */
        public $user_email = '';

        /**
         * The customer's first name, or '' when the import left it empty.
         *
         * @since 2.4.0
         * @access public
         * @var string
         */
        public $first_name = '';

        /**
         * Name of the customer's wholesale role.
         *
         * @since 2.4.0
         * @access public
         * @var string
         */
        public $role_name = '';

        /**
         * Link that lets the customer set their password.
         *
         * @since 2.4.0
         * @access public
         * @var string
         */
        public $set_password_url = '';

        /**
         * Constructor.
         *
         * @since 2.4.0
         * @access public
         */
        public function __construct() {
            $this->id             = WWP_Customer_Import_Export::INVITATION_EMAIL_ID;
            $this->customer_email = true;
            $this->title          = __( 'Wholesale account invitation', 'woocommerce-wholesale-prices' );
            $this->description    = __( 'Sent to new customers created by a wholesale import, with a link to set their password.', 'woocommerce-wholesale-prices' );

            parent::__construct();

            add_filter( 'woocommerce_prepare_email_for_preview', array( $this, 'prepare_preview' ) );
        }

        /**
         * Default email subject.
         *
         * @since 2.4.0
         * @access public
         *
         * @return string
         */
        public function get_default_subject() {
            return __( 'Your wholesale account at {site_title} is ready', 'woocommerce-wholesale-prices' );
        }

        /**
         * Default email heading.
         *
         * @since 2.4.0
         * @access public
         *
         * @return string
         */
        public function get_default_heading() {
            return __( 'Welcome to {site_title} wholesale', 'woocommerce-wholesale-prices' );
        }

        /**
         * Send the invitation to a customer, when the email is turned on.
         *
         * Returns whether it was sent, so the import can tell the admin about invitations that failed.
         * `false` means `wp_mail()` refused it; a host that accepts mail and drops it later still
         * returns `true`.
         *
         * @since 2.4.0
         * @access public
         * @see   https://github.com/Rymera-Web-Co/woocommerce-wholesale-prices/issues/1115
         *
         * @param int $user_id The customer the import created.
         * @return bool|null True when sent, false when sending failed, or null when nothing was sent:
         *                   the user doesn't exist, the email is turned off, or there's no recipient.
         */
        public function trigger( $user_id ) {
            $sent = null;

            $this->setup_locale();

            $user = get_userdata( $user_id );

            if ( $user instanceof WP_User && $this->is_enabled() ) {
                $this->object           = $user;
                $this->recipient        = $user->user_email;
                $this->user_email       = $user->user_email;
                $this->first_name       = $user->first_name;
                $this->role_name        = self::get_role_name( (string) reset( $user->roles ) );
                $this->set_password_url = self::generate_set_password_url( $user );

                if ( $this->get_recipient() ) {
                    // Only an explicit false means the mailer refused it. Before WC 11.1, send() passes on whatever a
                    // `woocommerce_mail_callback` callback returns; from 11.1 it converts that to a bool, so a
                    // non-scalar value becomes false.
                    $sent = false !== $this->send(
                        $this->get_recipient(),
                        $this->get_subject(),
                        $this->get_content(),
                        $this->get_headers(),
                        $this->get_attachments()
                    );
                }
            }

            $this->restore_locale();

            return $sent;
        }

        /**
         * Fill sample values for WooCommerce's email preview in Settings > Emails, which never calls
         * trigger().
         *
         * @since 2.4.0
         * @access public
         *
         * @param WC_Email $email The email being previewed.
         * @return WC_Email
         */
        public function prepare_preview( $email ) {
            if ( $email === $this ) {
                $this->user_email       = 'user_preview@example.com';
                $this->first_name       = 'John';
                $this->role_name        = self::get_role_name( self::PREVIEW_ROLE );
                $this->set_password_url = wc_get_account_endpoint_url( 'lost-password' );
            }

            return $email;
        }

        /**
         * HTML content, wrapped in WooCommerce's own email header and footer.
         *
         * @since 2.4.0
         * @access public
         *
         * @return string
         */
        public function get_content_html() {
            $base   = sanitize_hex_color( (string) get_option( 'woocommerce_email_base_color' ) );
            $button = $base ? sprintf( 'display:inline-block;background-color:%1$s;color:%2$s;font-weight:600;text-decoration:none;padding:13px 24px;border-radius:3px;', $base, wc_light_or_dark( $base, '#202020', '#ffffff' ) ) : '';

            $html  = '<p>' . esc_html( $this->get_greeting() ) . '</p>';
            $html .= '<p>' . esc_html( $this->get_intro() ) . '</p>';
            /* translators: %s: the customer's email address. */
            $html .= '<p>' . esc_html( sprintf( __( 'Email: %s', 'woocommerce-wholesale-prices' ), $this->user_email ) ) . '<br>';
            /* translators: %s: the customer's wholesale role name. */
            $html .= esc_html( sprintf( __( 'Account type: %s', 'woocommerce-wholesale-prices' ), $this->role_name ) ) . '</p>';
            $html .= '<p>' . esc_html__( 'To get started, set a password for your account:', 'woocommerce-wholesale-prices' ) . '</p>';
            $html .= '<p><a href="' . esc_url( $this->set_password_url ) . '" style="' . esc_attr( $button ) . '">' . esc_html__( 'Set your password', 'woocommerce-wholesale-prices' ) . '</a></p>';
            $html .= '<p>' . esc_html( $this->get_expiry_text() ) . '</p>';
            /* translators: %s: the set-password link. */
            $html .= '<p>' . esc_html( sprintf( __( 'If the button doesn\'t work, copy this link into your browser: %s', 'woocommerce-wholesale-prices' ), $this->set_password_url ) ) . '</p>';
            $html .= '<p>' . esc_html__( 'If you weren\'t expecting this email, you can ignore it.', 'woocommerce-wholesale-prices' ) . '</p>';

            $additional_content = $this->get_additional_content();

            if ( $additional_content ) {
                $html .= wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
            }

            return wc_get_template_html(
                'emails/email-header.php',
                array(
                    'email_heading' => $this->get_heading(),
                    'email'         => $this,
                )
            ) . $html . wc_get_template_html(
                'emails/email-footer.php',
                array( 'email' => $this )
            );
        }

        /**
         * Plain-text content, with the same copy as the HTML version.
         *
         * @since 2.4.0
         * @access public
         *
         * @return string
         */
        public function get_content_plain() {
            $lines = array(
                $this->get_heading(),
                $this->get_greeting(),
                $this->get_intro(),
                /* translators: %s: the customer's email address. */
                sprintf( __( 'Email: %s', 'woocommerce-wholesale-prices' ), $this->user_email ) . "\n"
                /* translators: %s: the customer's wholesale role name. */
                . sprintf( __( 'Account type: %s', 'woocommerce-wholesale-prices' ), $this->role_name ),
                __( 'To get started, set a password for your account:', 'woocommerce-wholesale-prices' ) . "\n" . $this->set_password_url,
                $this->get_expiry_text(),
                __( 'If you weren\'t expecting this email, you can ignore it.', 'woocommerce-wholesale-prices' ),
            );

            $additional_content = $this->get_additional_content();

            if ( $additional_content ) {
                $lines[] = wp_strip_all_tags( wptexturize( $additional_content ) );
            }

            return implode( "\n\n", $lines );
        }

        /**
         * "Hi {first name}," or, without a first name, "Hi there,".
         *
         * @since 2.4.0
         * @access private
         *
         * @return string
         */
        private function get_greeting() {
            if ( '' === $this->first_name ) {
                return __( 'Hi there,', 'woocommerce-wholesale-prices' );
            }

            /* translators: %s: the customer's first name. */
            return sprintf( __( 'Hi %s,', 'woocommerce-wholesale-prices' ), $this->first_name );
        }

        /**
         * The intro line, with the store name filled in.
         *
         * @since 2.4.0
         * @access private
         *
         * @return string
         */
        private function get_intro() {
            return $this->format_string( __( '{site_title} has set up a wholesale account for you, so you can order at trade prices.', 'woocommerce-wholesale-prices' ) );
        }

        /**
         * How long the link works, pointing expired links to "Lost password" (D5).
         *
         * @since 2.4.0
         * @access private
         *
         * @return string
         */
        private function get_expiry_text() {
            /** This filter is documented in wp-includes/user.php */
            $hours = max( 1, (int) round( apply_filters( 'password_reset_expiration', DAY_IN_SECONDS ) / HOUR_IN_SECONDS ) );

            return sprintf(
                /* translators: %d: number of hours the set-password link works for. "Lost password" is WooCommerce's link text on the login page. */
                _n(
                    'This link works for %d hour. After that, go to the store\'s login page and choose Lost password to get a new link.',
                    'This link works for %d hours. After that, go to the store\'s login page and choose Lost password to get a new link.',
                    $hours,
                    'woocommerce-wholesale-prices'
                ),
                $hours
            );
        }

        /**
         * Translated name of a role on this site.
         *
         * @since 2.4.0
         * @access private
         *
         * @param string $role Role key.
         * @return string The name, or '' when the role doesn't exist.
         */
        private static function get_role_name( $role ) {
            $names = wp_roles()->role_names;

            return isset( $names[ $role ] ) ? translate_user_role( $names[ $role ] ) : '';
        }

        /**
         * Build the set-password link the way WooCommerce's New account email does
         * (`WC_Email_Customer_New_Account::generate_set_password_url()`, which is protected). It keeps
         * WordPress's reset-key lifetime (D5).
         *
         * @since 2.4.0
         * @access private
         *
         * @param WP_User $user The customer.
         * @return string
         */
        private static function generate_set_password_url( WP_User $user ) {
            $key = get_password_reset_key( $user );

            if ( is_wp_error( $key ) ) {
                // No key could be made, so send the customer to the generic password reset.
                return wc_get_account_endpoint_url( 'lost-password' );
            }

            return sprintf( '%s?action=newaccount&key=%s&login=%s', wc_get_account_endpoint_url( 'lost-password' ), $key, rawurlencode( $user->user_login ) );
        }
    }
}
