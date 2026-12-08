<?php

/**
 * Plugin Name: Shotgun Golf Pro — Tournament Command Center & Operations Kiosk
 * Plugin URI: https://shotgungolfpro.com
 * Description: Turnkey charity golf outings, tiered sponsorships with bundled foursomes, individual & team registration, volunteer tablet check-in kiosk, pro shop manifests, and post-event scoring. From registration to the 18th hole.
 * Version: 2.9.2
 * Author: Shotgun Golf Pro
 * Text Domain: shotgun-golf-pro
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Requires at least: 6.0
 * Requires PHP: 8.0
 *
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
if ( function_exists( 'shotgun_pro_fs' ) ) {
    shotgun_pro_fs()->set_basename( false, __FILE__ );
} else {
    /**
     * DO NOT REMOVE THIS IF, IT IS ESSENTIAL FOR THE
     * `function_exists` CALL ABOVE TO PROPERLY WORK.
     */
    if ( !function_exists( 'shotgun_pro_fs' ) ) {
        // Create a helper function for easy SDK access.
        function shotgun_pro_fs() {
            global $shotgun_pro_fs;
            if ( !isset( $shotgun_pro_fs ) ) {
                // Include Freemius SDK.
                require_once dirname( __FILE__ ) . '/vendor/freemius/start.php';
                $shotgun_pro_fs = fs_dynamic_init( array(
                    'id'               => '42189',
                    'slug'             => 'shotgun-golf-pro',
                    'type'             => 'plugin',
                    'public_key'       => 'pk_0efeaa6b31b1007a62eafa3e2b5ce',
                    'is_premium'       => false,
                    'has_addons'       => false,
                    'has_paid_plans'   => true,
                    'is_org_compliant' => true,
                    'trial'            => array(
                        'days'               => 14,
                        'is_require_payment' => true,
                    ),
                    'menu'             => array(
                        'slug'       => 'shotgun-pro',
                        'first-path' => 'admin.php?page=shotgun-pro',
                        'support'    => false,
                    ),
                    'is_live'          => true,
                ) );
            }
            return $shotgun_pro_fs;
        }

        // Init Freemius if not opted out.
        if ( empty( get_option( 'shotgun_pro_golf_settings', [] )['freemius_opt_out'] ) ) {
            shotgun_pro_fs();
            // Signal that SDK was initiated.
            do_action( 'shotgun_pro_fs_loaded' );
        }
    }
    define( 'SHOTGUN_PRO_VERSION', '2.9.2' );
    define( 'SHOTGUN_PRO_GOLF_VERSION', SHOTGUN_PRO_VERSION );
    define( 'SHOTGUN_PRO_GOLF_FILE', __FILE__ );
    define( 'SHOTGUN_PRO_GOLF_PATH', plugin_dir_path( __FILE__ ) );
    define( 'SHOTGUN_PRO_GOLF_URL', plugin_dir_url( __FILE__ ) );
    // Require Core Classes
    require_once SHOTGUN_PRO_GOLF_PATH . 'includes/class-license-gate.php';
    require_once SHOTGUN_PRO_GOLF_PATH . 'includes/class-paypal.php';
    require_once SHOTGUN_PRO_GOLF_PATH . 'includes/class-cpt.php';
    require_once SHOTGUN_PRO_GOLF_PATH . 'includes/class-admin.php';
    require_once SHOTGUN_PRO_GOLF_PATH . 'includes/class-exports.php';
    require_once SHOTGUN_PRO_GOLF_PATH . 'includes/class-api.php';
    require_once SHOTGUN_PRO_GOLF_PATH . 'includes/class-shortcodes.php';
    require_once SHOTGUN_PRO_GOLF_PATH . 'includes/class-cloner.php';
    require_once SHOTGUN_PRO_GOLF_PATH . 'includes/class-templates.php';
    require_once SHOTGUN_PRO_GOLF_PATH . 'includes/class-blocks.php';
    require_once SHOTGUN_PRO_GOLF_PATH . 'includes/class-seeder.php';
    require_once SHOTGUN_PRO_GOLF_PATH . 'includes/class-wizard.php';
    require_once SHOTGUN_PRO_GOLF_PATH . 'includes/class-foursome-portal.php';
    require_once SHOTGUN_PRO_GOLF_PATH . 'includes/class-abilities.php';
    require_once SHOTGUN_PRO_GOLF_PATH . 'includes/class-live-scoring.php';
    require_once SHOTGUN_PRO_GOLF_PATH . 'includes/class-calendar.php';
    require_once SHOTGUN_PRO_GOLF_PATH . 'includes/class-email.php';
    /**
     * Main Plugin Class
     */
    final class WP_Charity_Golf {
        private static ?WP_Charity_Golf $instance = null;

        public static function instance() : WP_Charity_Golf {
            if ( self::$instance === null ) {
                self::$instance = new self();
            }
            return self::$instance;
        }

        private function __construct() {
            $this->init_hooks();
        }

        private function init_hooks() : void {
            add_action( 'init', [$this, 'init'] );
            add_action( 'wp_enqueue_scripts', [$this, 'enqueue_frontend_assets'] );
            add_action( 'admin_enqueue_scripts', [$this, 'enqueue_admin_assets'] );
            // Activation / Deactivation hooks
            register_activation_hook( SHOTGUN_PRO_GOLF_FILE, [$this, 'activate'] );
            register_deactivation_hook( SHOTGUN_PRO_GOLF_FILE, [$this, 'deactivate'] );
        }

        public function init() : void {
            // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- Internationalization fallback for custom translations.
            load_plugin_textdomain( 'shotgun-golf-pro', false, dirname( plugin_basename( SHOTGUN_PRO_GOLF_FILE ) ) . '/languages' );
            WP_Charity_Golf_CPT::init();
            WP_Charity_Golf_Admin::init();
            WP_Charity_Golf_Exports::init();
            WP_Charity_Golf_API::init();
            WP_Charity_Golf_Shortcodes::init();
            WP_Charity_Golf_Cloner::init();
            WP_Charity_Golf_Templates::init();
            WP_Charity_Golf_Blocks::init();
            WP_Charity_Golf_Seeder::init();
            WP_Charity_Golf_Wizard::init();
            WP_Charity_Golf_Foursome_Portal::init();
            WP_Charity_Golf_Abilities::init();
            WP_Charity_Golf_Live_Scoring::init();
            WP_Charity_Golf_Calendar::init();
            if ( class_exists( 'WP_Charity_Golf_PDF_Receipt' ) && Shotgun_Pro_Gate::can_use_pdf_receipts() ) {
                WP_Charity_Golf_PDF_Receipt::init();
            }
        }

        public function enqueue_frontend_assets() : void {
            wp_register_style(
                'shotgun-golf-pro-fonts',
                SHOTGUN_PRO_GOLF_URL . 'assets/css/fonts.css',
                [],
                SHOTGUN_PRO_GOLF_VERSION
            );
            wp_register_style(
                'shotgun-pro-fonts',
                SHOTGUN_PRO_GOLF_URL . 'assets/css/fonts.css',
                [],
                SHOTGUN_PRO_GOLF_VERSION
            );
            $fe_css_ver = SHOTGUN_PRO_GOLF_VERSION . '.' . (string) filemtime( SHOTGUN_PRO_GOLF_PATH . 'assets/css/frontend.css' );
            $fe_js_ver = SHOTGUN_PRO_GOLF_VERSION . '.' . (string) filemtime( SHOTGUN_PRO_GOLF_PATH . 'assets/js/frontend.js' );
            wp_register_style(
                'shotgun-golf-pro-frontend',
                SHOTGUN_PRO_GOLF_URL . 'assets/css/frontend.css',
                ['shotgun-pro-fonts'],
                $fe_css_ver
            );
            // Stripe script registration moved to conditional block below
            $settings = get_option( 'shotgun_pro_golf_settings', [] );
            $can_online_pay = Shotgun_Pro_Gate::can_accept_online_payments();
            $paypal_creds = WP_Charity_Golf_PayPal::get_credentials();
            $paypal_enabled = $can_online_pay && WP_Charity_Golf_PayPal::is_enabled();
            // Initialize frontend dependencies array
            $frontend_deps = [];
            // Conditionally register Stripe.js only when online payments are enabled and a public key exists
            if ( $can_online_pay ) {
                $stripe_pk = ( !empty( $settings['test_mode'] ) ? $settings['stripe_test_pk'] ?? '' : $settings['stripe_live_pk'] ?? '' );
                if ( !empty( $stripe_pk ) ) {
                    wp_register_script(
                        'stripe-js',
                        'https://js.stripe.com/v3/',
                        [],
                        '3.0',
                        true
                    );
                    $frontend_deps[] = 'stripe-js';
                }
            }
            // Conditionally register PayPal script if enabled and credentials are present
            if ( $paypal_enabled && !empty( $paypal_creds['client_id'] ) ) {
                $currency = strtoupper( $settings['currency'] ?? 'USD' );
                wp_register_script(
                    'paypal-js',
                    'https://www.paypal.com/sdk/js?client-id=' . esc_attr( $paypal_creds['client_id'] ) . '&currency=' . esc_attr( $currency ) . '&components=buttons',
                    [],
                    SHOTGUN_PRO_GOLF_VERSION,
                    true
                );
                $frontend_deps[] = 'paypal-js';
            }
            wp_register_script(
                'shotgun-golf-pro-frontend',
                SHOTGUN_PRO_GOLF_URL . 'assets/js/frontend.js',
                $frontend_deps,
                $fe_js_ver,
                true
            );
            $stripe_pk = ( $can_online_pay ? ( !empty( $settings['test_mode'] ) ? $settings['stripe_test_pk'] ?? '' : $settings['stripe_live_pk'] ?? '' ) : '' );
            $paypal_creds = WP_Charity_Golf_PayPal::get_credentials();
            $paypal_enabled = $can_online_pay && WP_Charity_Golf_PayPal::is_enabled();
            $active_event_id = WP_Charity_Golf_CPT::get_active_event_id();
            $event_colors = WP_Charity_Golf_CPT::get_event_colors( $active_event_id );
            $upsell_config = WP_Charity_Golf_CPT::get_event_upsell_config( $active_event_id );
            $waiver_config = WP_Charity_Golf_CPT::get_event_waiver_config( $active_event_id );
            $apparel_config = WP_Charity_Golf_CPT::get_event_apparel_config( $active_event_id );
            $dietary_config = WP_Charity_Golf_CPT::get_event_dietary_config( $active_event_id );
            $addons_config = WP_Charity_Golf_CPT::get_event_addons( $active_event_id );
            $localize_data = [
                'ajax_url'                   => admin_url( 'admin-ajax.php' ),
                'rest_url'                   => esc_url_raw( rest_url( 'golf/v1/' ) ),
                'nonce'                      => wp_create_nonce( 'wp_rest' ),
                'kiosk_nonce'                => wp_create_nonce( 'wp_golf_kiosk_nonce' ),
                'is_staff'                   => WP_Charity_Golf_Admin::is_staff_authorized(),
                'dashboard_url'              => WP_Charity_Golf_CPT::get_frontend_dashboard_url(),
                'public_url'                 => WP_Charity_Golf_CPT::get_public_tournament_url(),
                'stripe_pk'                  => $stripe_pk,
                'is_test_mode'               => !empty( $settings['test_mode'] ),
                'currency'                   => strtoupper( $settings['currency'] ?? 'USD' ),
                'can_accept_online_payments' => $can_online_pay,
                'paypal_enabled'             => $paypal_enabled,
                'paypal_client_id'           => ( $paypal_enabled ? $paypal_creds['client_id'] : '' ),
                'enable_check_payments'      => !$can_online_pay || !empty( $settings['enable_check_payments'] ),
                'check_payable_to'           => sanitize_text_field( $settings['check_payable_to'] ?? '' ),
                'check_mailing_address'      => sanitize_textarea_field( $settings['check_mailing_address'] ?? '' ),
                'check_due_notes'            => sanitize_text_field( $settings['check_due_notes'] ?? '' ),
                'enable_fee_offset'          => !isset( $settings['enable_fee_offset'] ) || !empty( $settings['enable_fee_offset'] ),
                'fee_offset_percent'         => floatval( $settings['fee_offset_percent'] ?? 3.0 ),
                'enable_stripe_ach'          => !isset( $settings['enable_stripe_ach'] ) || !empty( $settings['enable_stripe_ach'] ),
                'upsell'                     => $upsell_config,
                'waiver'                     => $waiver_config,
                'apparel'                    => $apparel_config,
                'dietary'                    => $dietary_config,
                'addons'                     => $addons_config,
            ];
            wp_localize_script( 'shotgun-golf-pro-frontend', 'shotgun_pro_data', $localize_data );
            // Alias handle for Shotgun Golf Pro
            wp_register_style(
                'shotgun-pro-frontend',
                SHOTGUN_PRO_GOLF_URL . 'assets/css/frontend.css',
                ['shotgun-pro-fonts'],
                $fe_css_ver
            );
            wp_register_script(
                'shotgun-pro-frontend',
                SHOTGUN_PRO_GOLF_URL . 'assets/js/frontend.js',
                $frontend_deps,
                $fe_js_ver,
                true
            );
            wp_localize_script( 'shotgun-pro-frontend', 'shotgun_pro_data', $localize_data );
            // Inject dynamic custom palette variables
            $primary_hex = esc_attr( $event_colors['primary'] );
            $accent_hex = esc_attr( $event_colors['accent'] );
            $dynamic_palette_css = "\n        :root {\n            --golf-primary: {$primary_hex} !important;\n            --golf-primary-hover: {$primary_hex} !important;\n            --golf-gold: {$accent_hex} !important;\n            --golf-gold-hover: {$accent_hex} !important;\n            --sg-green-primary: {$primary_hex} !important;\n            --sg-gold: {$accent_hex} !important;\n        }\n        ";
            wp_add_inline_style( 'shotgun-golf-pro-frontend', $dynamic_palette_css );
            wp_add_inline_style( 'shotgun-pro-frontend', $dynamic_palette_css );
        }

        public function enqueue_admin_assets( string $hook ) : void {
            $screen = ( function_exists( 'get_current_screen' ) ? get_current_screen() : null );
            $post_type = ( $screen ? $screen->post_type : '' );
            if ( strpos( $hook, 'shotgun-pro' ) !== false || strpos( $hook, 'shotgun-golf-pro' ) !== false || strpos( $hook, 'golf' ) !== false || in_array( $post_type, ['golf_event', 'golf_registration', 'golf_sponsor'], true ) ) {
                wp_enqueue_media();
                wp_enqueue_style( 'imgareaselect' );
                wp_enqueue_script( 'imgareaselect' );
                $admin_css_ver = SHOTGUN_PRO_GOLF_VERSION . '.' . (string) filemtime( SHOTGUN_PRO_GOLF_PATH . 'assets/css/admin.css' );
                $admin_js_ver = SHOTGUN_PRO_GOLF_VERSION . '.' . (string) filemtime( SHOTGUN_PRO_GOLF_PATH . 'assets/js/admin.js' );
                wp_enqueue_style(
                    'shotgun-pro-fonts',
                    SHOTGUN_PRO_GOLF_URL . 'assets/css/fonts.css',
                    [],
                    SHOTGUN_PRO_GOLF_VERSION
                );
                wp_enqueue_style(
                    'shotgun-golf-pro-admin',
                    SHOTGUN_PRO_GOLF_URL . 'assets/css/admin.css',
                    ['shotgun-pro-fonts'],
                    $admin_css_ver
                );
                wp_enqueue_script(
                    'shotgun-golf-pro-admin',
                    SHOTGUN_PRO_GOLF_URL . 'assets/js/admin.js',
                    ['jquery'],
                    $admin_js_ver,
                    true
                );
                $admin_data = [
                    'ajax_url' => admin_url( 'admin-ajax.php' ),
                    'nonce'    => wp_create_nonce( 'wp_golf_admin_nonce' ),
                ];
                wp_localize_script( 'shotgun-golf-pro-admin', 'shotgun_pro_admin', $admin_data );
            }
        }

        public function activate() : void {
            WP_Charity_Golf_CPT::register_post_types();
            flush_rewrite_rules();
            $settings = get_option( 'shotgun_pro_golf_settings', [] );
            $updated = false;
            // 1. Auto-provision Public Tournament Page if not present
            $public_page_id = WP_Charity_Golf_CPT::get_public_page_id();
            if ( !$public_page_id ) {
                $created_public_id = wp_insert_post( [
                    'post_title'   => __( 'Annual Charity Golf Tournament', 'shotgun-golf-pro' ),
                    'post_name'    => 'annual-golf-tournament',
                    'post_status'  => 'publish',
                    'post_type'    => 'page',
                    'post_content' => "<!-- wp:shortcode -->\n[golf_tournament_page]\n<!-- /wp:shortcode -->",
                ] );
                if ( $created_public_id && !is_wp_error( $created_public_id ) ) {
                    $settings['public_page_id'] = $created_public_id;
                    $updated = true;
                }
            } else {
                $settings['public_page_id'] = $public_page_id;
                $updated = true;
            }
            // 2. Auto-provision Operations Kiosk Page if not present
            $kiosk_page_id = WP_Charity_Golf_CPT::get_kiosk_page_id();
            if ( !$kiosk_page_id ) {
                $created_kiosk_id = wp_insert_post( [
                    'post_title'   => __( 'Golf Operations Kiosk', 'shotgun-golf-pro' ),
                    'post_name'    => 'golf-dashboard',
                    'post_status'  => 'publish',
                    'post_type'    => 'page',
                    'post_content' => "<!-- wp:shortcode -->\n[golf_tournament_dashboard]\n<!-- /wp:shortcode -->",
                ] );
                if ( $created_kiosk_id && !is_wp_error( $created_kiosk_id ) ) {
                    $settings['kiosk_page_id'] = $created_kiosk_id;
                    $updated = true;
                }
            } else {
                $settings['kiosk_page_id'] = $kiosk_page_id;
                $updated = true;
            }
            // 3. Ensure sensible defaults
            if ( !isset( $settings['test_mode'] ) ) {
                $settings['test_mode'] = 1;
                $updated = true;
            }
            if ( !isset( $settings['currency'] ) ) {
                $settings['currency'] = 'USD';
                $updated = true;
            }
            if ( !isset( $settings['kiosk_display_mode'] ) ) {
                $settings['kiosk_display_mode'] = 'standard';
                $updated = true;
            }
            if ( !isset( $settings['staff_pin'] ) ) {
                $settings['staff_pin'] = '1234';
                $updated = true;
            }
            if ( $updated || !get_option( 'shotgun_pro_golf_settings' ) ) {
                update_option( 'shotgun_pro_golf_settings', $settings );
            }
            set_transient( 'shotgun_pro_golf_activation_notice', 1, 30 );
        }

        public function deactivate() : void {
            flush_rewrite_rules();
        }

    }

    // Bootstrap
    function shotgun_pro_golf() : WP_Charity_Golf {
        return WP_Charity_Golf::instance();
    }

    shotgun_pro_golf();
}
// End of Freemius auto-deactivation else block