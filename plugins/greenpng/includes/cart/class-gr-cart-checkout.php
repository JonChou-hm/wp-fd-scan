<?php
/**
 * Checkout front-end for cart recovery (ADR-0015 D1): the opt-in
 * checkbox and the blur watcher that posts the email to the collect
 * route. On the classic checkout the checkbox is ours and renders
 * after the form closes, so nothing about it rides the checkout POST.
 * On the block checkout it is an additional checkout field
 * (WooCommerce 8.9+); older block checkouts ride the order path alone.
 *
 * The script sends only when the box is checked; the server still
 * re-gates on the feature switch, marketing consent, and the opt-in
 * flag before anything is stored — the client assertion alone never
 * captures an email.
 *
 * @package GreenPNG
 */

declare( strict_types = 1 );

namespace GreenPNG\Cart;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use GreenPNG\Rest\Gr_Collect_Controller;

/**
 * Checkbox and script output on the classic and block checkouts.
 */
final class Gr_Cart_Checkout {

    /** Script handle. */
    public const HANDLE = 'greenpng-cart-email';

    /** Block checkout field id; WooCommerce stores its value as order meta under _wc_other/. */
    public const BLOCK_FIELD = 'greenpng/cart-opt-in';

    /**
     * Hook registration; every mount re-gates itself, so a switched-off
     * feature costs one autoloaded read and nothing else. The target's
     * bootstrap class gates registration itself: a site without the
     * target never sees a single woocommerce_ mount from this plugin
     * (iron rule 6), and Blocks sites keep riding the order path.
     *
     * @return void
     */
    public static function register_hooks(): void {
        if ( ! class_exists( 'WooCommerce', false ) ) {
            return;
        }

        add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
        add_action( 'woocommerce_after_checkout_form', array( __CLASS__, 'render_opt_in' ), 20, 0 );
        add_action( 'woocommerce_init', array( __CLASS__, 'register_block_field' ), 10, 0 );
    }

    /**
     * Adds the opt-in checkbox to the block checkout's order section.
     * The registration function only exists from WooCommerce 8.9.
     *
     * @return void
     */
    public static function register_block_field(): void {
        if ( ! self::enabled() || ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
            return;
        }

        try {
            woocommerce_register_additional_checkout_field(
                array(
                    'id'       => self::BLOCK_FIELD,
                    'label'    => self::label(),
                    'location' => 'order',
                    'type'     => 'checkbox',
                    'required' => false,
                )
            );
        } catch ( \Throwable $error ) {
            do_action( 'greenpng_adapter_error', 'cart_checkout', $error );
        }
    }

    /**
     * The opt-in wording, shared by both checkouts.
     *
     * @return string
     */
    private static function label(): string {
        return __( 'Send me a link to finish this purchase if I do not complete checkout.', 'greenpng' );
    }

    /**
     * Whether the owner has the feature on.
     *
     * @return bool
     */
    private static function enabled(): bool {
        return 1 === (int) greenpng()->settings()->get( 'cart_recovery_enabled' );
    }

    /**
     * Enqueues the watcher on checkout pages only. is_checkout() is
     * the target's own public conditional, so no template sniffing,
     * no version lock (iron rule 6).
     *
     * @return void
     */
    public static function enqueue(): void {
        if ( is_admin() || ! self::enabled() ) {
            return;
        }

        if ( ! function_exists( 'is_checkout' ) || ! is_checkout() ) {
            return;
        }

        wp_enqueue_script( self::HANDLE, GREENPNG_PLUGIN_URL . 'assets/js/gr-cart-email.js', array(), GREENPNG_VERSION, true );

        // Same endpoint data the probe rides: URL plus the daily
        // token, localized in front of the file.
        wp_add_inline_script(
            self::HANDLE,
            'window.GreenPNGCart=' . (string) wp_json_encode( Gr_Collect_Controller::script_data() ) . ';',
            'before'
        );
    }

    /**
     * Renders the opt-in checkbox under the classic checkout form.
     * The hook only fires with the target present, so no availability
     * probe is needed here.
     *
     * @return void
     */
    public static function render_opt_in(): void {
        if ( ! self::enabled() ) {
            return;
        }
        ?>
        <p class="form-row greenpng-cart-opt-in" id="greenpng-cart-opt-in-row">
            <label class="checkbox" for="greenpng-cart-opt-in">
                <input type="checkbox" id="greenpng-cart-opt-in" name="greenpng_cart_opt_in" value="1" />
                <?php echo esc_html( self::label() ); ?>
            </label>
        </p>
        <?php
    }
}
