<?php
// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) exit;

add_shortcode( 'nexoy_order_tracker', 'nexoy_ot_render_search_form' );

function nexoy_ot_render_search_form() {
    nexoy_ot_enqueue_assets();

    ob_start();

    $current_user = wp_get_current_user();
    $user_email   = $current_user->exists() ? $current_user->user_email : '';
    $user_phone   = $current_user->exists() ? get_user_meta( $current_user->ID, 'billing_phone', true ) : '';
    $theme_class  = get_option( 'nexoy_ot_theme_preference', 'light' );
    ?>
    <div class="nexoy-ot-wrapper <?php echo esc_attr( $theme_class ); ?>">
        <div class="nexoy-ot-toggle-area">
            <p class="nexoy-ot-label-main"><?php esc_html_e( 'How would you like to track your order?', 'nexoy-order-tracker-for-woocommerce' ); ?></p>
            <div class="nexoy-ot-tabs">
                <label class="nexoy-ot-tab">
                    <input type="radio" name="tracker_type" value="email" checked>
                    <span><?php esc_html_e( 'Track with Email', 'nexoy-order-tracker-for-woocommerce' ); ?></span>
                </label>
                <label class="nexoy-ot-tab">
                    <input type="radio" name="tracker_type" value="phone">
                    <span><?php esc_html_e( 'Track with Phone', 'nexoy-order-tracker-for-woocommerce' ); ?></span>
                </label>
            </div>
        </div>

        <form id="nexoy-ot-form" class="nexoy-ot-form">
            <div class="nexoy-ot-input-group">
                <label><?php esc_html_e( 'Order ID', 'nexoy-order-tracker-for-woocommerce' ); ?></label>
                <input type="text" name="order_id" placeholder="<?php esc_attr_e( 'e.g. 12345', 'nexoy-order-tracker-for-woocommerce' ); ?>" required>
            </div>
            <div id="nexoy-ot-email-field" class="nexoy-ot-input-group">
                <label><?php esc_html_e( 'Billing Email', 'nexoy-order-tracker-for-woocommerce' ); ?></label>
                <input type="email" name="billing_email" value="<?php echo esc_attr( $user_email ); ?>" placeholder="you@example.com">
            </div>
            <div id="nexoy-ot-phone-field" class="nexoy-ot-input-group" style="display:none;">
                <label><?php esc_html_e( 'Billing Phone', 'nexoy-order-tracker-for-woocommerce' ); ?></label>
                <input type="text" name="billing_phone" value="<?php echo esc_attr( $user_phone ); ?>" placeholder="<?php esc_attr_e( 'e.g. +880123456789', 'nexoy-order-tracker-for-woocommerce' ); ?>">
            </div>
            <button type="submit" class="nexoy-ot-submit"><?php esc_html_e( 'Track Order Now', 'nexoy-order-tracker-for-woocommerce' ); ?></button>
        </form>

        <div id="nexoy-ot-result" class="nexoy-ot-result-container"></div>
    </div>
    <?php
    return ob_get_clean();
}
