<?php
/**
 * Plugin Name: Polonizer for WooCommerce
 * Description: Optimize and adapt WooCommerce checkout for Polish realities by reordering address fields, removing unnecessary states, and adding a NIP field.
 * Version:     1.3.3
 * Author:      WooPolonizer Team
 * License:     GPL2
 * Text Domain: polonizer-for-woocommerce
 * Requires Plugins: woocommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Ładowanie plików tłumaczeń
add_action( 'plugins_loaded', 'polofowo_load_textdomain' );
function polofowo_load_textdomain() {
    load_plugin_textdomain( 'polonizer-for-woocommerce', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
}

// Unikalna stała z oficjalnym linkiem do zakupu wersji PRO na naffy
define('POLOFOWO_PRO_STORE_URL', 'https://www.naffy.io/patrykowsky/woopolonizer-pro-automatyczny-nip-i-optymalizacja-kasy-woocommerce-rcw');

// Sprawdzanie, czy wersja PRO jest aktywna
function polofowo_is_pro_active() {
    return defined('POLOFOWO_PRO_VERSION');
}

// 1. Rejestracja ustawień wtyczki w bazie danych wraz z odpowiednią sanityzacją (absint dla checkboxów 0/1)
add_action( 'admin_init', 'polofowo_register_settings' );
function polofowo_register_settings() {
    register_setting( 'polofowo_settings_group', 'polofowo_remove_state', array('default' => '1', 'type' => 'string', 'sanitize_callback' => 'absint') );
    register_setting( 'polofowo_settings_group', 'polofowo_reorder_fields', array('default' => '1', 'type' => 'string', 'sanitize_callback' => 'absint') );
    register_setting( 'polofowo_settings_group', 'polofowo_enable_nip', array('default' => '1', 'type' => 'string', 'sanitize_callback' => 'absint') );
    register_setting( 'polofowo_settings_group', 'polofowo_virtual_cleanup', array('default' => '1', 'type' => 'string', 'sanitize_callback' => 'absint') );
}

// 2. Tworzenie zakładki w menu (Zaktualizowano slug menu na zgodny z wytycznymi prefiks polofowo_admin)
add_action( 'admin_menu', 'polofowo_create_admin_menu' );
function polofowo_create_admin_menu() {
    add_menu_page(
        'Polonizer Settings',
        'Polonizer',
        'manage_options',
        'polofowo_admin',
        'polofowo_render_admin_page',
        'dashicons-admin-generic',
        58
    );
    
    if ( ! polofowo_is_pro_active() ) {
        add_submenu_page(
            'polofowo_admin',
            'Buy Polonizer PRO',
            '<span style="color: #d32f2f; font-weight: bold;">★ Buy PRO version</span>',
            'manage_options',
            'polofowo_buy_pro_link',
            'polofowo_redirect_to_pro_marketplace'
        );
    }
}

// Bezpieczne ładowanie skryptów i stylów dla panelu admina
add_action( 'admin_enqueue_scripts', 'polofowo_admin_assets' );
function polofowo_admin_assets( $hook ) {
    // Ładujemy style tylko na podstronach naszej wtyczki z poprawnym unikalnym slugiem
    if ( strpos( $hook, 'polofowo_admin' ) === false && strpos( $hook, 'woopolonizer' ) === false ) {
        return;
    }

    // Bezpieczne wstrzyknięcie czystego CSS zamiast tagu <style> wewnątrz HTML
    $custom_css = '
        .wpl-admin-wrapper { max-width: 850px; margin: 30px 20px 0 0; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; }
        .wpl-header { display: flex; justify-content: space-between; align-items: center; background: #fff; padding: 20px 30px; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,0.03); margin-bottom: 20px; }
        .wpl-branding h1 { margin: 0 0 4px 0; font-size: 22px; font-weight: 700; color: #1d2327; }
        .wpl-badge { background: #e3f2fd; color: #0d47a1; font-size: 11px; padding: 2px 8px; border-radius: 20px; }
        .wpl-badge.pro { background: #d1fae5; color: #065f46; font-weight: bold; }
        .wpl-branding p { margin: 0; color: #646970; font-size: 13px; }
        .wpl-version { font-weight: 600; color: #a7aaad; background: #f0f0f1; padding: 4px 10px; border-radius: 6px; font-size: 12px; }
        .wpl-pro-banner { background: linear-gradient(135deg, #1e293b 0%, #0f172a 100%); color: #fff; padding: 25px 30px; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.06); margin-bottom: 24px; }
        .wpl-pro-banner-content { display: flex; justify-content: space-between; align-items: center; gap: 20px; }
        .wpl-pro-tag { background: #f59e0b; color: #1e293b; font-size: 9px; font-weight: 800; padding: 3px 8px; border-radius: 4px; letter-spacing: 0.5px; display: inline-block; margin-bottom: 8px; }
        .wpl-pro-banner-text h3 { margin: 0 0 6px 0; font-size: 18px; color: #fff; font-weight: 700; }
        .wpl-pro-banner-text p { color: #94a3b8; font-size: 13px; margin: 0; line-height: 1.4; max-width: 600px; }
        .wpl-pro-btn { display: inline-block; background: #2563eb; color: #fff; text-decoration: none; padding: 12px 24px; border-radius: 6px; font-weight: 600; font-size: 14px; transition: background 0.2s; white-space: nowrap; }
        .wpl-pro-btn:hover { background: #1d4ed8; color: #fff; }
        .wpl-card { background: #fff; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,0.03); overflow: hidden; }
        .wpl-card-header { padding: 20px 30px; border-bottom: 1px solid #f0f0f1; }
        .wpl-card-header h2 { margin: 0 0 4px 0; font-size: 16px; }
        .wpl-card-header p { margin: 0; color: #8c8f94; font-size: 12px; }
        .wpl-settings-list { padding: 0 30px; }
        .wpl-setting-row { display: flex; justify-content: space-between; align-items: center; padding: 18px 0; border-bottom: 1px solid #f0f0f1; }
        .wpl-setting-row:last-child { border-bottom: none; }
        .wpl-submit-zone { margin-top: 18px; display: flex; justify-content: flex-end; }
        .wpl-save-btn { background: #2271b1 !important; border: none !important; color: #fff !important; padding: 10px 24px !important; font-size: 13px !important; font-weight: 600 !important; border-radius: 6px !important; cursor: pointer; height: auto !important; }
        .wpl-switch { position: relative; display: inline-block; width: 40px; height: 22px; }
        .wpl-switch input { opacity: 0; width: 0; height: 0; }
        .wpl-slider { position: absolute; cursor: pointer; top: 0; left: 0; right: 0; bottom: 0; background-color: #cbd5e1; transition: .3s; border-radius: 34px; }
        .wpl-slider:before { position: absolute; content: ""; height: 16px; width: 16px; left: 3px; bottom: 3px; background-color: white; transition: .3s; border-radius: 50%; }
        .wpl-switch input:checked + .wpl-slider { background-color: #2271b1; }
        .wpl-switch input:checked + .wpl-slider:before { transform: translateX(18px); }
        .wpl-setting-row.wpl-pro-feature { background: #f8fafc; margin: 0 -30px; padding: 18px 30px; border-left: 4px solid #10b981; }
    ';
    // Przekazanie wersji wtyczki w celu eliminacji ostrzeżenia o pamięci podręcznej przeglądarki
    wp_register_style( 'polofowo-admin-style', false, array(), '1.3.2' );
    wp_enqueue_style( 'polofowo-admin-style' );
    wp_add_inline_style( 'polofowo-admin-style', $custom_css );

    // Skrypt automatycznego przekierowania dla podstrony "Buy PRO"
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    if ( isset( $_GET['page'] ) && $_GET['page'] === 'polofowo_buy_pro_link' ) {
        wp_enqueue_script( 'jquery' );
        $js_code = '
            jQuery(document).ready(function($) {
                window.open("' . esc_url( POLOFOWO_PRO_STORE_URL ) . '", "_blank");
            });
        ';
        wp_add_inline_script( 'jquery', $js_code );
    }
}

// Zgodna z wymogami bezpieczeństwa WordPress.org podstrona przekierowująca
function polofowo_redirect_to_pro_marketplace() {
    ?>
    <div class="wrap" style="margin-top: 30px; text-align: center; max-width: 500px; background: #fff; padding: 40px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); font-family: sans-serif;">
        <h2 style="margin-bottom: 10px;">Redirecting to naffy...</h2>
        <p style="color: #646970; margin-bottom: 20px;">You are being redirected to the official checkout page for Polonizer PRO.</p>
        <div style="font-size: 14px;"><a href="<?php echo esc_url( POLOFOWO_PRO_STORE_URL ); ?>" id="wpl-auto-link" class="button button-primary" target="_blank">Click here if not redirected automatically</a></div>
    </div>
    <?php
}

// 3. Renderowanie panelu UI
function polofowo_render_admin_page() {
    $is_pro = polofowo_is_pro_active();
    ?>
    <div class="wpl-admin-wrapper">
        <div class="wpl-header">
            <div class="wpl-branding">
                <h1>Polonizer <?php echo $is_pro ? '<span class="wpl-badge pro">PRO ACTIVE</span>' : '<span class="wpl-badge">Lite</span>'; ?></h1>
                <p>Adapt your WooCommerce checkout for Polish legal realities and consumer habits.</p>
            </div>
            <div class="wpl-version">v1.3.2</div>
        </div>

        <?php if ( ! $is_pro ) : ?>
        <div class="wpl-pro-banner">
            <div class="wpl-pro-banner-content">
                <div class="wpl-pro-banner-text">
                    <span class="wpl-pro-tag">PREMIUM VERSION</span>
                    <h3>Automate invoices and secure your store with PRO version</h3>
                    <p>Unlock automatic business data fetching from national registries via NIP, live mathematical error validation, and full Omnibus directive support.</p>
                </div>
                <div class="wpl-pro-banner-action">
                    <a href="<?php echo esc_url( POLOFOWO_PRO_STORE_URL ); ?>" target="_blank" class="wpl-pro-btn">Upgrade to PRO ★</a>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <form method="post" action="options.php">
            <?php settings_fields( 'polofowo_settings_group' ); ?>
            
            <div class="wpl-card">
                <div class="wpl-card-header">
                    <h2>Checkout Form Optimization</h2>
                    <p>Enable or disable specific improvements on the checkout page.</p>
                </div>
                
                <div class="wpl-settings-list">
                    <div class="wpl-setting-row">
                        <div class="wpl-setting-info">
                            <span class="wpl-setting-title">Remove "State" field</span>
                            <span class="wpl-setting-desc">Hides the unnecessary region/state field in the billing address.</span>
                        </div>
                        <div class="wpl-setting-control">
                            <label class="wpl-switch">
                                <input type="checkbox" name="polofowo_remove_state" value="1" <?php checked( get_option('polofowo_remove_state'), '1' ); ?>>
                                <span class="wpl-slider"></span>
                            </label>
                        </div>
                    </div>

                    <div class="wpl-setting-row">
                        <div class="wpl-setting-info">
                            <span class="wpl-setting-title">Polish address structure (UX)</span>
                            <span class="wpl-setting-desc">Places postcode and city in one row before the street field.</span>
                        </div>
                        <div class="wpl-setting-control">
                            <label class="wpl-switch">
                                <input type="checkbox" name="polofowo_reorder_fields" value="1" <?php checked( get_option('polofowo_reorder_fields'), '1' ); ?>>
                                <span class="wpl-slider"></span>
                            </label>
                        </div>
                    </div>

                    <div class="wpl-setting-row">
                        <div class="wpl-setting-info">
                            <span class="wpl-setting-title">Enable NIP field for companies</span>
                            <span class="wpl-setting-desc">Adds a clean NIP number input field at the bottom of billing details.</span>
                        </div>
                        <div class="wpl-setting-control">
                            <label class="wpl-switch">
                                <input type="checkbox" name="polofowo_enable_nip" value="1" <?php checked( get_option('polofowo_enable_nip'), '1' ); ?>>
                                <span class="wpl-slider"></span>
                            </label>
                        </div>
                    </div>

                    <div class="wpl-setting-row">
                        <div class="wpl-setting-info">
                            <span class="wpl-setting-title">Autocleanup for digital products</span>
                            <span class="wpl-setting-desc">Hides shipping and physical address fields when buying virtual products (e-books, courses).</span>
                        </div>
                        <div class="wpl-setting-control">
                            <label class="wpl-switch">
                                <input type="checkbox" name="polofowo_virtual_cleanup" value="1" <?php checked( get_option('polofowo_virtual_cleanup'), '1' ); ?>>
                                <span class="wpl-slider"></span>
                            </label>
                        </div>
                    </div>

                    <?php if ( $is_pro ) : ?>
                        <?php do_action('polofowo_render_pro_settings'); ?>
                    <?php endif; ?>
                </div>
            </div>

            <div class="wpl-submit-zone">
                <?php submit_button( 'Save Changes', 'primary', 'submit', false, array('class' => 'wpl-save-btn') ); ?>
            </div>
        </form>
    </div>
    <?php
}

// Globalny wtrysk CSS dla kasy przez hook wp_enqueue_scripts (Zamiast surowego tagu <style>)
add_action('wp_enqueue_scripts', 'polofowo_checkout_css_pancerny_fix');
function polofowo_checkout_css_pancerny_fix() {
    if ( ! is_checkout() ) return;

    $checkout_css = '
        #billing_nip_field label .optional,
        #billing_nip_field label span,
        .wpl-gus-result-field label .optional,
        .wpl-gus-result-field label span {
            display: none !important;
        }
    ';

    // Warunkowe ukrywanie dla produktów cyfrowych
    if ( get_option('polofowo_virtual_cleanup', '1') === '1' && WC()->cart ) {
        $only_virtual = true;
        foreach ( WC()->cart->get_cart() as $cart_item ) { 
            if ( ! $cart_item['data']->is_virtual() ) { 
                $only_virtual = false; 
                break; 
            } 
        }
        if ( $only_virtual ) {
            $checkout_css .= '
                #billing_country_field { position: absolute !important; left: -9999px !important; visibility: hidden !important; }
                #billing_address_1_field, #billing_address_2_field, #billing_city_field, #billing_postcode_field { display: none !important; }
            ';
        }
    }

    // Przekazanie wersji wtyczki w celu unikania problemów z cache przeglądarki
    wp_register_style( 'polofowo-checkout-style', false, array(), '1.3.2' );
    wp_enqueue_style( 'polofowo-checkout-style' );
    wp_add_inline_style( 'polofowo-checkout-style', $checkout_css );
}

add_filter( 'woocommerce_checkout_posted_data', 'polofowo_force_country_for_virtual' );
function polofowo_force_country_for_virtual( $data ) {
    if ( get_option('polofowo_virtual_cleanup', '1') === '1' && empty($data['billing_country']) ) { $data['billing_country'] = 'PL'; }
    return $data;
}

add_filter( 'woocommerce_default_address_fields', 'polofowo_apply_address_modifications' );
function polofowo_apply_address_modifications( $fields ) {
    if ( get_option('polofowo_remove_state', '1') === '1' && isset( $fields['state'] ) ) { unset( $fields['state'] ); }
    if ( get_option('polofowo_reorder_fields', '1') === '1' ) {
        if ( isset( $fields['postcode'] ) ) { $fields['postcode']['priority'] = 65; $fields['postcode']['class'] = array( 'form-row-first' ); }
        if ( isset( $fields['city'] ) ) { $fields['city']['priority'] = 66; $fields['city']['class'] = array( 'form-row-last' ); }
        if ( isset( $fields['address_1'] ) ) { $fields['address_1']['priority'] = 70; $fields['address_1']['class'] = array( 'form-row-wide' ); }
    }
    return $fields;
}

add_filter( 'woocommerce_checkout_fields' , 'polofowo_apply_nip_modification' );
function polofowo_apply_nip_modification( $fields ) {
    if ( get_option('polofowo_enable_nip', '1') === '1' ) {
        $fields['billing']['billing_nip'] = array( 
            'label'       => __('NIP (optional for companies)', 'polonizer-for-woocommerce'), 
            'placeholder' => _x('Enter NIP number', 'placeholder', 'polonizer-for-woocommerce'), 
            'required'    => false, 
            'class'       => array('form-row-wide'), 
            'clear'       => true, 
            'priority'    => 120 
        );
    }
    return $fields;
}

// Zapis metadanych zamówienia (Wyciszenie fałszywego alarmu Nonce na kasie WC za pomocą standardowych komentarzy phpcs)
add_action( 'woocommerce_checkout_update_order_meta', 'polofowo_save_settings_meta' );
function polofowo_save_settings_meta( $order_id ) { 
    // phpcs:ignore WordPress.Security.NonceVerification.Missing
    if ( get_option('polofowo_enable_nip', '1') === '1' && isset($_POST['billing_nip']) && ! empty( $_POST['billing_nip'] ) ) { 
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        update_post_meta( $order_id, '_billing_nip', sanitize_text_field( wp_unslash( $_POST['billing_nip'] ) ) ); 
    } 
}

add_filter( 'woocommerce_admin_order_data_after_billing_address', 'polofowo_display_settings_meta', 10, 1 );
function polofowo_display_settings_meta($order){
    $order_id = method_exists( $order, 'get_id' ) ? $order->get_id() : $order->id;
    $nip = get_post_meta( $order_id, '_billing_nip', true );
    if ( ! empty( $nip ) ) { 
        echo '<p><strong>' . esc_html__('NIP', 'polonizer-for-woocommerce') . ':</strong> ' . esc_html( $nip ) . '</p>'; 
    }
}