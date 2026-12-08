<?php
// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) exit;

// Register Submenu Page
add_action( 'admin_menu', 'nexoy_ot_register_submenu_page', 99 );
function nexoy_ot_register_submenu_page() {
    add_submenu_page(
        'woocommerce',
        __( 'Nexoy Order Tracker', 'nexoy-order-tracker-for-woocommerce' ),
        __( 'Nexoy Order Tracker', 'nexoy-order-tracker-for-woocommerce' ),
        'manage_woocommerce',
        'nexoy-order-tracker',
        'nexoy_ot_settings_page_callback'
    );
}

// Admin UI Callback
function nexoy_ot_settings_page_callback() {
    if ( ! current_user_can( 'manage_woocommerce' ) ) return;
    ?>
    <style>
        .nexoy-admin-wrap { margin: 20px 20px 0 0; font-family: 'Inter', sans-serif; color: #2c3338; }
        .nexoy-header { background: #fff; padding: 30px; border-radius: 12px; display: flex; justify-content: space-between; align-items: center; box-shadow: 0 4px 15px rgba(0,0,0,0.03); margin-bottom: 25px; border: 1px solid #e2e8f0; }
        .nexoy-brand h1 { margin: 0; font-size: 24px; font-weight: 800; color: #1e293b; letter-spacing: -0.5px; }
        .nexoy-brand span { color: #2271b1; }
        .nexoy-grid { display: grid; grid-template-columns: 1fr 350px; gap: 25px; }
        .nexoy-card { background: #fff; border-radius: 12px; border: 1px solid #e2e8f0; overflow: hidden; box-shadow: 0 4px 15px rgba(0,0,0,0.03); margin-bottom: 25px; }
        .nexoy-card-header { padding: 20px 25px; border-bottom: 1px solid #f1f5f9; background: #fafafa; }
        .nexoy-card-header h3 { margin: 0; font-size: 16px; font-weight: 700; color: #334155; display: flex; align-items: center; gap: 10px; }
        .nexoy-card-body { padding: 25px; }
        .nexoy-guide-box { background: #f0f7ff; border: 1px solid #c2e0ff; padding: 20px; border-radius: 8px; margin-bottom: 20px; }
        .nexoy-shortcode-display { display: flex; align-items: center; gap: 10px; background: #fff; padding: 10px 15px; border-radius: 6px; border: 1px solid #cbd5e1; margin-top: 10px; font-family: monospace; font-weight: 600; color: #2271b1; }
        .nexoy-btn-save { background: #2271b1 !important; border: none !important; padding: 12px 30px !important; border-radius: 8px !important; font-weight: 700 !important; color: #fff !important; cursor: pointer; transition: 0.3s; }
        .nexoy-btn-save:hover { background: #164a75 !important; transform: translateY(-2px); }
    </style>
    <div class="nexoy-admin-wrap">
        <div class="nexoy-header">
            <div class="nexoy-brand"><h1>Nexoy <span>Order Tracker</span></h1></div>
            <div class="nexoy-version"><span style="background: #e2e8f0; padding: 5px 12px; border-radius: 20px; font-size: 12px; font-weight: 700;">v <?php echo esc_html( NEXOY_OT_VERSION ); ?></span></div>
        </div>
        <div class="nexoy-grid">
            <div class="nexoy-main">
                <form method="post" action="options.php">
                    <?php settings_fields( 'nexoy_ot_settings_group' ); ?>
                    <div class="nexoy-card">
                        <div class="nexoy-card-header"><h3><span class="dashicons dashicons-admin-appearance"></span> <?php esc_html_e( 'Visual Customization', 'nexoy-order-tracker-for-woocommerce' ); ?></h3></div>
                        <div class="nexoy-card-body">
                            <p style="margin-top:0; color: #64748b;"><?php esc_html_e( 'Choose the base theme for your tracking interface.', 'nexoy-order-tracker-for-woocommerce' ); ?></p>
                            <?php do_settings_sections( 'nexoy-order-tracker' ); ?>
                        </div>
                    </div>
                    <div class="nexoy-card">
                        <div class="nexoy-card-header"><h3><span class="dashicons dashicons-shortcode"></span> <?php esc_html_e( 'Ready to Launch?', 'nexoy-order-tracker-for-woocommerce' ); ?></h3></div>
                        <div class="nexoy-card-body">
                            <div class="nexoy-guide-box">
                                <strong style="color: #0c4a6e;"><?php esc_html_e( 'Integration Shortcode', 'nexoy-order-tracker-for-woocommerce' ); ?></strong>
                                <p style="font-size: 13px; color: #334155; margin: 5px 0 15px;"><?php esc_html_e( 'Copy and paste this shortcode to any page where you want the tracker to appear.', 'nexoy-order-tracker-for-woocommerce' ); ?></p>
                                <div class="nexoy-shortcode-display"><span>[nexoy_order_tracker]</span></div>
                            </div>
                            <?php submit_button( __( 'Save All Changes', 'nexoy-order-tracker-for-woocommerce' ), 'nexoy-btn-save' ); ?>
                        </div>
                    </div>
                </form>
            </div>
            <div class="nexoy-sidebar">
                <div class="nexoy-card">
                    <div class="nexoy-card-header"><h3><span class="dashicons dashicons-info-outline"></span> <?php esc_html_e( 'Plugin Info', 'nexoy-order-tracker-for-woocommerce' ); ?></h3></div>
                    <div class="nexoy-card-body">
                        <p style="font-size: 13px; line-height: 1.6; color: #64748b;"><?php echo wp_kses( __( '<strong>Nexoy Order Tracker</strong> is built for high-performance WooCommerce stores. If you need help, contact our support team at <strong>thenexoy.com</strong>.', 'nexoy-order-tracker-for-woocommerce' ), array( 'strong' => array() ) ); ?></p>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php
}

// Register Settings
add_action( 'admin_init', 'nexoy_ot_register_settings' );
function nexoy_ot_register_settings() {
    register_setting( 'nexoy_ot_settings_group', 'nexoy_ot_theme_preference', array( 'type' => 'string', 'sanitize_callback' => 'nexoy_ot_sanitize_theme_choice', 'default' => 'light' ) );
    add_settings_section( 'nexoy_ot_main_section', __( 'Display Settings', 'nexoy-order-tracker-for-woocommerce' ), '__return_empty_string', 'nexoy-order-tracker' );
    add_settings_field( 'nexoy_ot_theme_preference', __( 'Tracker Theme', 'nexoy-order-tracker-for-woocommerce' ), 'nexoy_ot_theme_radio_callback', 'nexoy-order-tracker', 'nexoy_ot_main_section' );
}

function nexoy_ot_sanitize_theme_choice( $input ) {
    return in_array( $input, array( 'light', 'dark' ), true ) ? $input : 'light';
}

function nexoy_ot_theme_radio_callback() {
    $theme = get_option( 'nexoy_ot_theme_preference', 'light' );
    ?>
    <label><input type="radio" name="nexoy_ot_theme_preference" value="light" <?php checked( $theme, 'light' ); ?> /> <?php esc_html_e( 'Light Theme (Default)', 'nexoy-order-tracker-for-woocommerce' ); ?></label><br><br>
    <label><input type="radio" name="nexoy_ot_theme_preference" value="dark" <?php checked( $theme, 'dark' ); ?> /> <?php esc_html_e( 'Dark Theme (Premium Look)', 'nexoy-order-tracker-for-woocommerce' ); ?></label>
    <?php
}