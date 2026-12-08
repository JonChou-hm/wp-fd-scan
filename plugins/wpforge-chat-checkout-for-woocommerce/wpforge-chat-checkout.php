<?php
/**
 * Plugin Name:       WPForge Chat Checkout for WooCommerce
 * Plugin URI:        https://wordpress.org/plugins/wpforge-chat-checkout-for-woocommerce/
 * Description:       Enable customers to order WooCommerce products directly via WhatsApp with a seamless popup checkout.
 * Version:           1.0.2
 * Author:            WPForgePlugins
 * Author URI:        https://www.linkedin.com/in/amjed-bellili/
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wpforge-chat-checkout-for-woocommerce
 * Domain Path:       /languages
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC requires at least: 5.0
 *
 * @package           WPForgeChatCheckout
 * @author            Amjed Bellili
 * @copyright         2026 WPForgePlugins
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Prevent direct access
}

/**
 * Constants definition
 */
define( 'WPFCC_VERSION', '1.0.0' );
define( 'WPFCC_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'WPFCC_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'WPFCC_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Main Class for Quick Chat Checkout
 *
 * Implements Singleton pattern to maintain a single instance across the request.
 * Handles assets loading, settings, and AJAX processing.
 *
 * @since 1.0.0
 */
class WPFCC_Chat_Checkout {

    private static $instance = null;
    private $whatsapp_number = null;

    /**
     * Get the singleton instance.
     *
     * @return WPFCC_Chat_Checkout
     */
    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor.
     * Hooks into WordPress lifecycle.
     */
    private function __construct() {
        add_action( 'plugins_loaded', array( $this, 'init' ) );
        register_activation_hook( __FILE__, array( $this, 'activate' ) );
    }

    /**
     * Initialize plugin functionalities.
     * Checks for WooCommerce dependency before loading.
     */
    public function init() {
        if ( ! class_exists( 'WooCommerce' ) ) {
            add_action( 'admin_notices', array( $this, 'woocommerce_missing_notice' ) );
            return;
        }

        load_plugin_textdomain( 'wpforge-chat-checkout-for-woocommerce', false, dirname( WPFCC_PLUGIN_BASENAME ) . '/languages' );

        // Admin & Settings
        add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );
        add_action( 'admin_init', array( $this, 'register_settings' ) );

        // Frontend Rendering
        add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
        add_action( 'wp_footer', array( $this, 'render_popup' ) );
        add_action( 'woocommerce_after_add_to_cart_button', array( $this, 'render_button' ) );
        
        // Secure AJAX Handlers
        add_action( 'wp_ajax_wpfcc_validate_order', array( $this, 'ajax_validate_order' ) );
        add_action( 'wp_ajax_nopriv_wpfcc_validate_order', array( $this, 'ajax_validate_order' ) );
        
        add_shortcode( 'wpfcc_checkout', array( $this, 'shortcode_handler' ) );
    }

    /**
     * Set default options upon activation.
     */
    public function activate() {
        if ( false === get_option( 'wpfcc_whatsapp_number' ) ) {
            add_option( 'wpfcc_whatsapp_number', '' );
        }
        if ( false === get_option( 'wpfcc_button_text' ) ) {
            add_option( 'wpfcc_button_text', __( 'Order via WhatsApp', 'wpforge-chat-checkout-for-woocommerce' ) );
        }
    }

    /**
     * Display error notice if WooCommerce is missing.
     */
    public function woocommerce_missing_notice() {
        ?>
        <div class="notice notice-error">
            <p>
                <strong><?php esc_html_e( 'WPForge Chat Checkout', 'wpforge-chat-checkout-for-woocommerce' ); ?></strong>
                <?php esc_html_e( 'requires WooCommerce to be installed and activated.', 'wpforge-chat-checkout-for-woocommerce' ); ?>
            </p>
        </div>
        <?php
    }

    public function add_admin_menu() {
        add_options_page(
            __( 'WPForge Chat Checkout Settings', 'wpforge-chat-checkout-for-woocommerce' ),
            __( 'Chat Checkout', 'wpforge-chat-checkout-for-woocommerce' ),
            'manage_options',
            'wpforge-chat-checkout-for-woocommerce',
            array( $this, 'render_settings_page' )
        );
    }

    public function register_settings() {
        register_setting(
            'wpfcc_settings_group',
            'wpfcc_whatsapp_number',
            array(
                'type' => 'string',
                'sanitize_callback' => array( $this, 'sanitize_whatsapp_number' ),
            )
        );

        register_setting(
            'wpfcc_settings_group',
            'wpfcc_button_text',
            array(
                'type' => 'string',
                'sanitize_callback' => 'sanitize_text_field',
            )
        );
    }

    /**
     * Sanitize and validate WhatsApp number.
     * Ensures only digits and '+' are stored.
     * * @param string $input
     * @return string
     */
    public function sanitize_whatsapp_number( $input ) {
        $phone = preg_replace( '/[^0-9+]/', '', $input );
        $digits = preg_replace( '/[^0-9]/', '', $phone );

        // Validate length only if not empty (7 to 15 digits standard E.164)
        if ( ! empty( $input ) && ( strlen( $digits ) < 7 || strlen( $digits ) > 15 ) ) {
            add_settings_error(
                'wpfcc_whatsapp_number',
                'invalid_length',
                __( 'WhatsApp number must be between 7 and 15 digits.', 'wpforge-chat-checkout-for-woocommerce' )
            );
            return get_option( 'wpfcc_whatsapp_number', '' );
        }

        $this->whatsapp_number = null; // Reset cache
        return $phone;
    }

    private function get_whatsapp_number() {
        if ( null === $this->whatsapp_number ) {
            $number = get_option( 'wpfcc_whatsapp_number', '' );
            $this->whatsapp_number = preg_replace( '/[^0-9]/', '', $number );
        }
        return $this->whatsapp_number;
    }

    /**
     * Render the admin settings page.
     */
    public function render_settings_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $whatsapp_number = get_option( 'wpfcc_whatsapp_number', '' );
        $button_text = get_option( 'wpfcc_button_text', __( 'Order via WhatsApp', 'wpforge-chat-checkout-for-woocommerce' ) );
        ?>
        <div class="wrap">
            <h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

            <?php settings_errors(); ?>

            <?php if ( empty( $whatsapp_number ) ) : ?>
                <div class="notice notice-warning">
                    <p><?php esc_html_e( 'Please configure your WhatsApp number to activate the checkout button.', 'wpforge-chat-checkout-for-woocommerce' ); ?></p>
                </div>
            <?php else : ?>
                <div class="notice notice-success">
                    <p><?php esc_html_e( 'WhatsApp checkout is active on your product pages.', 'wpforge-chat-checkout-for-woocommerce' ); ?></p>
                </div>
            <?php endif; ?>

            <form method="post" action="options.php">
                <?php
                settings_fields( 'wpfcc_settings_group' );
                do_settings_sections( 'wpfcc_settings_group' );
                ?>

                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row">
                            <label for="wpfcc_whatsapp_number"><?php esc_html_e( 'WhatsApp Number', 'wpforge-chat-checkout-for-woocommerce' ); ?></label>
                        </th>
                        <td>
                            <input
                                type="text"
                                id="wpfcc_whatsapp_number"
                                name="wpfcc_whatsapp_number"
                                value="<?php echo esc_attr( $whatsapp_number ); ?>"
                                class="regular-text"
                                placeholder="+216 99 999 999"
                            >
                            <p class="description">
                                <?php esc_html_e( 'Enter your WhatsApp number including country code (e.g., +216...)', 'wpforge-chat-checkout-for-woocommerce' ); ?>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="wpfcc_button_text"><?php esc_html_e( 'Button Text', 'wpforge-chat-checkout-for-woocommerce' ); ?></label>
                        </th>
                        <td>
                            <input
                                type="text"
                                id="wpfcc_button_text"
                                name="wpfcc_button_text"
                                value="<?php echo esc_attr( $button_text ); ?>"
                                class="regular-text"
                            >
                        </td>
                    </tr>
                </table>

                <?php submit_button(); ?>
            </form>

            <hr>
            <h2><?php esc_html_e( 'Shortcode Usage', 'wpforge-chat-checkout-for-woocommerce' ); ?></h2>
            <p><code>[wpfcc_checkout]</code></p>
        </div>
        <?php
    }

    /**
     * Enqueue styles and scripts conditionally.
     * Performance optimization: Only loads on product pages or if shortcode is present.
     */
    public function enqueue_assets() {
        if ( ! is_product() && ! is_woocommerce() ) {
            global $post;
            if ( ! $post || ! has_shortcode( $post->post_content, 'wpfcc_checkout' ) ) {
                return;
            }
        }

        wp_enqueue_style( 'wpfcc-styles', WPFCC_PLUGIN_URL . 'assets/css/style.css', array(), WPFCC_VERSION );
        wp_enqueue_script( 'wpfcc-script', WPFCC_PLUGIN_URL . 'assets/js/script.js', array( 'jquery' ), WPFCC_VERSION, true );

        // Pass PHP data to JS
        wp_localize_script(
            'wpfcc-script',
            'wpfccConfig',
            array(
                'ajaxUrl' => admin_url( 'admin-ajax.php' ),
                'nonce' => wp_create_nonce( 'wpfcc_order_nonce' ),
                'whatsappNumber' => $this->get_whatsapp_number(),
                'i18n' => array(
                    'greeting' => __( 'Hi, I would like to order:', 'wpforge-chat-checkout-for-woocommerce' ),
                    'customerName' => __( 'Customer Name', 'wpforge-chat-checkout-for-woocommerce' ),
                    'phoneNumber' => __( 'Phone Number', 'wpforge-chat-checkout-for-woocommerce' ),
                    'deliveryAddress' => __( 'Delivery Address', 'wpforge-chat-checkout-for-woocommerce' ),
                    'productLink' => __( 'Product Link', 'wpforge-chat-checkout-for-woocommerce' ),
                    'quantity' => __( 'Quantity', 'wpforge-chat-checkout-for-woocommerce' ),
                    'unitPrice' => __( 'Unit Price', 'wpforge-chat-checkout-for-woocommerce' ),
                    'totalPrice' => __( 'Total Price', 'wpforge-chat-checkout-for-woocommerce' ),
                    'note' => __( 'Additional Note', 'wpforge-chat-checkout-for-woocommerce' ),
                    'options' => __( 'Options', 'wpforge-chat-checkout-for-woocommerce' ),
                    'unitPrice'     => __( 'Unit Price', 'wpforge-chat-checkout-for-woocommerce' ),
                    'totalPrice'    => __( 'Total Price', 'wpforge-chat-checkout-for-woocommerce' ),
                    'errorRequired' => __( 'Please fill in all required fields.', 'wpforge-chat-checkout-for-woocommerce' ),
                    'processing'    => __( 'Processing...', 'wpforge-chat-checkout-for-woocommerce' ),
                ),
            )
        );
    }

    /**
     * Process order via AJAX.
     * Validates input and returns clean data for WhatsApp redirection.
     */
    public function ajax_validate_order() {
        check_ajax_referer( 'wpfcc_order_nonce', 'nonce' );

        $product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
        
        // Input sanitization
        $customer_name    = isset( $_POST['customer_name'] ) ? sanitize_text_field( wp_unslash( $_POST['customer_name'] ) ) : '';
        $customer_phone   = isset( $_POST['customer_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['customer_phone'] ) ) : '';
        $delivery_address = isset( $_POST['delivery_address'] ) ? sanitize_textarea_field( wp_unslash( $_POST['delivery_address'] ) ) : '';
        $quantity         = isset( $_POST['quantity'] ) ? absint( $_POST['quantity'] ) : 1;
        $note             = isset( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) : '';
        $selected_options = isset( $_POST['selected_options'] ) ? sanitize_text_field( wp_unslash( $_POST['selected_options'] ) ) : '';

        if ( empty( $customer_name ) || empty( $customer_phone ) || empty( $delivery_address ) ) {
            wp_send_json_error( array( 'message' => __( 'All fields are required.', 'wpforge-chat-checkout-for-woocommerce' ) ) );
        }

        $product = wc_get_product( $product_id );
        if ( ! $product || ! $product->is_purchasable() || ! $product->is_in_stock() ) {
            wp_send_json_error( array( 'message' => __( 'This product is not available.', 'wpforge-chat-checkout-for-woocommerce' ) ) );
        }

        wp_send_json_success( array(
            'product_name'     => wp_strip_all_tags( $product->get_name() ),
            'product_price'    => html_entity_decode( wp_strip_all_tags( wc_price( $product->get_price() ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
            'product_url'      => esc_url_raw( $product->get_permalink() ),
            'customer_name'    => $customer_name,
            'customer_phone'   => $customer_phone,
            'delivery_address' => $delivery_address,
            'quantity'         => max( 1, $quantity ),
            'note'             => $note,
            'selected_options' => $selected_options,
        ) );
    }

    /**
     * Render the Checkout button on product pages.
     */
    public function render_button() {
        global $product;

        if ( ! $product || ! $product->is_purchasable() || ! $product->is_in_stock() ) {
            return;
        }

        $whatsapp_number = $this->get_whatsapp_number();
        if ( empty( $whatsapp_number ) ) {
            return;
        }

        $button_text = get_option( 'wpfcc_button_text', __( 'Order via WhatsApp', 'wpforge-chat-checkout-for-woocommerce' ) );
        $this->output_button_html( $product, $button_text );
    }

    /**
     * Helper to output button HTML.
     * Can be used by hook or shortcode.
     */
    private function output_button_html( $product, $button_text ) {
        $is_variable = $product->is_type( 'variable' );
        ?>
        <button
            type="button"
            class="wpfcc-checkout-btn"
            data-product-id="<?php echo esc_attr( $product->get_id() ); ?>"
            data-product-name="<?php echo esc_attr( wp_strip_all_tags( $product->get_name() ) ); ?>"
            data-product-price="<?php echo esc_attr( html_entity_decode( wp_strip_all_tags( wc_price( $product->get_price() ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ); ?>"
            data-product-url="<?php echo esc_url( $product->get_permalink() ); ?>"
            data-is-variable="<?php echo $is_variable ? 'yes' : 'no'; ?>"
        >
            <svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" style="margin-right:8px;">
                <path fill="currentColor" d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/>
            </svg>
            <span><?php echo esc_html( $button_text ); ?></span>
        </button>
        <?php
    }

    /**
     * Render the Popup Modal in the footer.
     */
    public function render_popup() {
        if ( ! is_woocommerce() && ! is_product() && ! is_page() ) {
            return;
        }

        $whatsapp_number = $this->get_whatsapp_number();
        if ( empty( $whatsapp_number ) ) {
            return;
        }
        ?>
        <div id="wpfcc-modal" class="wpfcc-modal" style="display:none;" role="dialog" aria-labelledby="wpfcc-modal-title" aria-modal="true">
            <div class="wpfcc-modal-content">
                <button type="button" class="wpfcc-modal-close" aria-label="<?php esc_attr_e( 'Close', 'wpforge-chat-checkout-for-woocommerce' ); ?>">&times;</button>
                <h3 id="wpfcc-modal-title"><?php esc_html_e( 'Complete Your Order', 'wpforge-chat-checkout-for-woocommerce' ); ?></h3>

                <div class="wpfcc-product-details">
                    <strong id="wpfcc-product-name"></strong>
                    <span id="wpfcc-product-price"></span>
                    <div id="wpfcc-selected-options" style="margin-top:8px; font-size:13px; color:#666; display:none;"></div>
                </div>

                <form id="wpfcc-order-form" novalidate>
                    <input type="hidden" id="wpfcc-pid" name="product_id">
                    <input type="hidden" id="wpfcc-pname" name="product_name">
                    <input type="hidden" id="wpfcc-pprice" name="product_price">
                    <input type="hidden" id="wpfcc-purl" name="product_url">
                    <input type="hidden" id="wpfcc-options" name="selected_options">

                    <div class="wpfcc-form-group">
                        <label for="wpfcc-customer-name"><?php esc_html_e( 'Full Name', 'wpforge-chat-checkout-for-woocommerce' ); ?> <span class="wpfcc-required">*</span></label>
                        <input type="text" id="wpfcc-customer-name" name="customer_name" required autocomplete="name" maxlength="100" placeholder="<?php esc_attr_e( 'Your Name', 'wpforge-chat-checkout-for-woocommerce' ); ?>">
                    </div>

                    <div class="wpfcc-form-group">
                        <label for="wpfcc-customer-phone"><?php esc_html_e( 'Phone Number', 'wpforge-chat-checkout-for-woocommerce' ); ?> <span class="wpfcc-required">*</span></label>
                        <input type="tel" id="wpfcc-customer-phone" name="customer_phone" required autocomplete="tel" maxlength="20" placeholder="<?php esc_attr_e( '+216...', 'wpforge-chat-checkout-for-woocommerce' ); ?>">
                    </div>

                    <div class="wpfcc-form-group">
                        <label for="wpfcc-delivery-address"><?php esc_html_e( 'Delivery Address', 'wpforge-chat-checkout-for-woocommerce' ); ?> <span class="wpfcc-required">*</span></label>
                        <input type="text" id="wpfcc-delivery-address" name="delivery_address" required autocomplete="street-address" maxlength="200" placeholder="<?php esc_attr_e( 'Street, City', 'wpforge-chat-checkout-for-woocommerce' ); ?>">
                    </div>

                    <div class="qcc-form-group qcc-qty-group">
                        <label for="wpfcc-qty"><?php esc_html_e( 'Quantity', 'wpforge-chat-checkout-for-woocommerce' ); ?></label>
                        <input type="number" id="wpfcc-qty" name="quantity" value="1" min="1" max="999">
                    </div>

                    <div class="wpfcc-form-group">
                        <label for="wpfcc-note"><?php esc_html_e( 'Additional Notes', 'wpforge-chat-checkout-for-woocommerce' ); ?></label>
                        <textarea id="wpfcc-note" name="note" rows="3" maxlength="500"></textarea>
                    </div>

                    <button type="submit" class="wpfcc-submit-btn">
                        <span class="wpfcc-btn-text"><?php esc_html_e( 'Send Order to WhatsApp', 'wpforge-chat-checkout-for-woocommerce' ); ?></span>
                        <span class="wpfcc-btn-loader" style="display:none;">...</span>
                    </button>
                </form>
            </div>
        </div>
        <?php
    }

    public function shortcode_handler( $atts ) {
        $atts = shortcode_atts( array( 'product_id' => 0, 'text' => '' ), $atts, 'wpfcc_checkout' );
        $product_id = absint( $atts['product_id'] ) ?: get_the_ID();

        if ( ! $product_id ) return '';
        $product = wc_get_product( $product_id );
        
        if ( ! $product || ! $product->is_purchasable() || empty( $this->get_whatsapp_number() ) ) return '';

        $button_text = ! empty( $atts['text'] ) ? sanitize_text_field( $atts['text'] ) : get_option( 'wpfcc_button_text', __( 'Order via WhatsApp', 'wpforge-chat-checkout-for-woocommerce' ) );

        ob_start();
        $this->output_button_html( $product, $button_text );
        return ob_get_clean();
    }
}

WPFCC_Chat_Checkout::get_instance();