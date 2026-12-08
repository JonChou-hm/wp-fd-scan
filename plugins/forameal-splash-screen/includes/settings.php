<?php
/**
 * Admin Settings Page for Smart Splash Screen
 * Version: 2.1.0
 * 
 * @package SmartSplashScreen
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// =============================================
// ADMIN MENU & INITIALIZATION
// =============================================

add_action( 'admin_menu', 'sss_add_admin_menu' );
add_action( 'admin_init', 'sss_register_settings' );
add_action( 'admin_enqueue_scripts', 'sss_admin_assets' );

function sss_add_admin_menu() {
    add_options_page(
        __( 'Smart Splash Screen', 'smart-splash' ),
        __( 'Smart Splash', 'smart-splash' ),
        'manage_options',
        'smart-splash-screen',
        'sss_render_admin_page'
    );
}

function sss_admin_assets( $hook ) {
    if ( $hook !== 'settings_page_smart-splash-screen' ) return;
    
    wp_enqueue_style( 'wp-color-picker' );
    wp_enqueue_script( 'wp-color-picker' );
    wp_enqueue_script( 'jquery' );
}

// =============================================
// REGISTER SETTINGS
// =============================================

function sss_register_settings() {
    register_setting(
        'sss_group',
        'sss_settings',
        array(
            'sanitize_callback' => 'sss_sanitize_settings',
            'default' => array(),
        )
    );
    
    // Content Section
    add_settings_section( 'sss_content_section', '', '__return_false', 'smart-splash-screen' );
    add_settings_field( 'sss_enabled', 'Enable Splash Screen', 'sss_field_switch', 'smart-splash-screen', 'sss_content_section', array( 'key' => 'enabled' ) );
    add_settings_field( 'sss_title', 'Popup Title', 'sss_field_text', 'smart-splash-screen', 'sss_content_section', array( 'key' => 'title' ) );
    add_settings_field( 'sss_message', 'Popup Message', 'sss_field_textarea', 'smart-splash-screen', 'sss_content_section', array( 'key' => 'message' ) );
    add_settings_field( 'sss_shortcode', 'Embed Shortcode', 'sss_field_text', 'smart-splash-screen', 'sss_content_section', array( 'key' => 'shortcode' ) );
    add_settings_field( 'sss_button_text', 'Button Text', 'sss_field_text', 'smart-splash-screen', 'sss_content_section', array( 'key' => 'button_text' ) );
    
    // Icon Section
    add_settings_section( 'sss_icon_section', '', '__return_false', 'smart-splash-screen' );
    add_settings_field( 'sss_icon_type', 'Icon Type', 'sss_field_icon_type', 'smart-splash-screen', 'sss_icon_section', array( 'key' => 'icon_type' ) );
    add_settings_field( 'sss_custom_icon', 'Custom Icon URL', 'sss_field_text', 'smart-splash-screen', 'sss_icon_section', array( 'key' => 'custom_icon' ) );
    
    // Color Section
    add_settings_section( 'sss_color_section', '', '__return_false', 'smart-splash-screen' );
    add_settings_field( 'sss_title_color', 'Title Color', 'sss_field_color', 'smart-splash-screen', 'sss_color_section', array( 'key' => 'title_color' ) );
    add_settings_field( 'sss_message_color', 'Message Color', 'sss_field_color', 'smart-splash-screen', 'sss_color_section', array( 'key' => 'message_color' ) );
    add_settings_field( 'sss_accent_color', 'Button Background', 'sss_field_color', 'smart-splash-screen', 'sss_color_section', array( 'key' => 'accent_color' ) );
    add_settings_field( 'sss_button_text_color', 'Button Text Color', 'sss_field_color', 'smart-splash-screen', 'sss_color_section', array( 'key' => 'button_text_color' ) );
    add_settings_field( 'sss_button_hover_color', 'Button Hover Color', 'sss_field_color', 'smart-splash-screen', 'sss_color_section', array( 'key' => 'button_hover_color' ) );
    add_settings_field( 'sss_bg_color', 'Overlay Background', 'sss_field_color', 'smart-splash-screen', 'sss_color_section', array( 'key' => 'bg_color' ) );
    add_settings_field( 'sss_overlay_opacity', 'Overlay Opacity (%)', 'sss_field_number', 'smart-splash-screen', 'sss_color_section', array( 'key' => 'overlay_opacity' ) );
    
    // Appearance Section
    add_settings_section( 'sss_appearance_section', '', '__return_false', 'smart-splash-screen' );
    add_settings_field( 'sss_border_radius', 'Border Radius (px)', 'sss_field_number', 'smart-splash-screen', 'sss_appearance_section', array( 'key' => 'border_radius' ) );
    add_settings_field( 'sss_popup_width', 'Popup Width (px)', 'sss_field_number', 'smart-splash-screen', 'sss_appearance_section', array( 'key' => 'popup_width' ) );
    add_settings_field( 'sss_confirm_button_shape', 'Button Shape', 'sss_field_button_shape', 'smart-splash-screen', 'sss_appearance_section', array( 'key' => 'confirm_button_shape' ) );
    add_settings_field( 'sss_popup_shadow', 'Enable Shadow', 'sss_field_switch', 'smart-splash-screen', 'sss_appearance_section', array( 'key' => 'popup_shadow' ) );
    
    // Behavior Section
    add_settings_section( 'sss_behavior_section', '', '__return_false', 'smart-splash-screen' );
    add_settings_field( 'sss_cookie_days', 'Cookie Duration (days)', 'sss_field_number', 'smart-splash-screen', 'sss_behavior_section', array( 'key' => 'cookie_days' ) );
    add_settings_field( 'sss_delay_ms', 'Delay before showing (ms)', 'sss_field_number', 'smart-splash-screen', 'sss_behavior_section', array( 'key' => 'delay_ms' ) );
    add_settings_field( 'sss_animation', 'Animation Effect', 'sss_field_animation', 'smart-splash-screen', 'sss_behavior_section', array( 'key' => 'animation' ) );
    add_settings_field( 'sss_show_close_button', 'Show Close Button', 'sss_field_switch', 'smart-splash-screen', 'sss_behavior_section', array( 'key' => 'show_close_button' ) );
    add_settings_field( 'sss_allow_outside_click', 'Allow Outside Click', 'sss_field_switch', 'smart-splash-screen', 'sss_behavior_section', array( 'key' => 'allow_outside_click' ) );
    add_settings_field( 'sss_show_timer', 'Auto-close Timer', 'sss_field_switch', 'smart-splash-screen', 'sss_behavior_section', array( 'key' => 'show_timer' ) );
    add_settings_field( 'sss_timer_seconds', 'Timer Duration (seconds)', 'sss_field_number', 'smart-splash-screen', 'sss_behavior_section', array( 'key' => 'timer_seconds' ) );
    
    // Effects Section
    add_settings_section( 'sss_effects_section', '', '__return_false', 'smart-splash-screen' );
    add_settings_field( 'sss_confetti_effect', 'Confetti Effect', 'sss_field_switch', 'smart-splash-screen', 'sss_effects_section', array( 'key' => 'confetti_effect' ) );
    add_settings_field( 'sss_sound_effect', 'Sound Effect', 'sss_field_switch', 'smart-splash-screen', 'sss_effects_section', array( 'key' => 'sound_effect' ) );
    
    // Targeting Section
    add_settings_section( 'sss_targeting_section', '', '__return_false', 'smart-splash-screen' );
    add_settings_field( 'sss_show_on', 'Show on', 'sss_field_show_on', 'smart-splash-screen', 'sss_targeting_section', array( 'key' => 'show_on' ) );
    add_settings_field( 'sss_custom_pages', 'Specific Page IDs', 'sss_field_text', 'smart-splash-screen', 'sss_targeting_section', array( 'key' => 'custom_pages' ) );
}

// =============================================
// FIELD RENDERERS
// =============================================

function sss_get( $key ) {
    $opts = get_option( 'sss_settings', array() );
    return isset( $opts[ $key ] ) ? $opts[ $key ] : '';
}

function sss_field_text( $args ) {
    $key = $args['key'];
    $val = esc_attr( sss_get( $key ) );
    echo "<input type='text' name='sss_settings[{$key}]' value='{$val}' class='regular-text' />";
}

function sss_field_textarea( $args ) {
    $key = $args['key'];
    $val = esc_textarea( sss_get( $key ) );
    echo "<textarea name='sss_settings[{$key}]' rows='4' class='large-text'>{$val}</textarea>";
}

function sss_field_number( $args ) {
    $key = $args['key'];
    $val = esc_attr( sss_get( $key ) );
    echo "<input type='number' name='sss_settings[{$key}]' value='{$val}' class='small-text' min='0' />";
}

function sss_field_switch( $args ) {
    $key = $args['key'];
    $checked = checked( '1', sss_get( $key ), false );
    echo "<label class='sss-switch'>";
    echo "<input type='checkbox' name='sss_settings[{$key}]' value='1' {$checked} />";
    echo "<span class='sss-slider'></span>";
    echo "</label>";
}

function sss_field_color( $args ) {
    $key = $args['key'];
    $val = esc_attr( sss_get( $key ) );
    echo "<input type='text' name='sss_settings[{$key}]' value='{$val}' class='sss-color-field' data-default-color='{$val}' />";
}

function sss_field_icon_type( $args ) {
    $key = $args['key'];
    $current = sss_get( $key );
    $options = array(
        'none' => 'No Icon',
        'info' => 'Info',
        'success' => 'Success',
        'warning' => 'Warning',
        'error' => 'Error',
        'question' => 'Question',
        'custom' => 'Custom Image',
    );
    echo "<select name='sss_settings[{$key}]' id='icon_type' class='sss-select'>";
    foreach ( $options as $val => $label ) {
        $sel = selected( $current, $val, false );
        echo "<option value='" . esc_attr( $val ) . "' {$sel}>" . esc_html( $label ) . "</option>";
    }
    echo "</select>";
}

function sss_field_button_shape( $args ) {
    $key = $args['key'];
    $current = sss_get( $key );
    $options = array(
        'round' => 'Round',
        'square' => 'Square',
        'pill' => 'Pill Shape',
    );
    echo "<select name='sss_settings[{$key}]' class='sss-select'>";
    foreach ( $options as $val => $label ) {
        $sel = selected( $current, $val, false );
        echo "<option value='" . esc_attr( $val ) . "' {$sel}>" . esc_html( $label ) . "</option>";
    }
    echo "</select>";
}

function sss_field_show_on( $args ) {
    $key = $args['key'];
    $current = sss_get( $key );
    $options = array(
        'all' => 'All Pages',
        'front' => 'Front Page Only',
        'custom' => 'Specific Pages',
    );
    echo "<select name='sss_settings[{$key}]' id='show_on' class='sss-select'>";
    foreach ( $options as $val => $label ) {
        $sel = selected( $current, $val, false );
        echo "<option value='" . esc_attr( $val ) . "' {$sel}>" . esc_html( $label ) . "</option>";
    }
    echo "</select>";
}

function sss_field_animation( $args ) {
    $key = $args['key'];
    $current = sss_get( $key );
    $options = array(
        'fade' => 'Fade',
        'slide' => 'Slide',
        'zoom' => 'Zoom',
    );
    echo "<select name='sss_settings[{$key}]' class='sss-select'>";
    foreach ( $options as $val => $label ) {
        $sel = selected( $current, $val, false );
        echo "<option value='" . esc_attr( $val ) . "' {$sel}>" . esc_html( $label ) . "</option>";
    }
    echo "</select>";
}

// =============================================
// SANITIZE SETTINGS
// =============================================

function sss_sanitize_settings( $input ) {
    $clean = array();
    
    $clean['enabled'] = ! empty( $input['enabled'] ) ? '1' : '0';
    $clean['title'] = sanitize_text_field( $input['title'] ?? 'Welcome!' );
    $clean['message'] = wp_kses_post( $input['message'] ?? '' );
    $clean['shortcode'] = sanitize_text_field( $input['shortcode'] ?? '' );
    $clean['button_text'] = sanitize_text_field( $input['button_text'] ?? 'Continue' );
    $clean['show_on'] = in_array( $input['show_on'] ?? '', array( 'all', 'front', 'custom' ) ) ? $input['show_on'] : 'all';
    $clean['custom_pages'] = sanitize_text_field( $input['custom_pages'] ?? '' );
    $clean['cookie_days'] = absint( $input['cookie_days'] ?? 7 );
    $clean['delay_ms'] = absint( $input['delay_ms'] ?? 500 );
    $clean['animation'] = in_array( $input['animation'] ?? '', array( 'fade', 'slide', 'zoom' ) ) ? $input['animation'] : 'fade';
    $clean['bg_color'] = sanitize_hex_color( $input['bg_color'] ?? '#0f0f0f' ) ?: '#0f0f0f';
    $clean['overlay_opacity'] = min( 100, max( 0, absint( $input['overlay_opacity'] ?? 85 ) ) );
    $clean['accent_color'] = sanitize_hex_color( $input['accent_color'] ?? '#6ee7b7' ) ?: '#6ee7b7';
    $clean['icon_type'] = sanitize_text_field( $input['icon_type'] ?? 'info' );
    $clean['custom_icon'] = esc_url_raw( $input['custom_icon'] ?? '' );
    $clean['title_color'] = sanitize_hex_color( $input['title_color'] ?? '#1e293b' ) ?: '#1e293b';
    $clean['message_color'] = sanitize_hex_color( $input['message_color'] ?? '#475569' ) ?: '#475569';
    $clean['button_text_color'] = sanitize_hex_color( $input['button_text_color'] ?? '#064e3b' ) ?: '#064e3b';
    $clean['button_hover_color'] = sanitize_hex_color( $input['button_hover_color'] ?? '#059669' ) ?: '#059669';
    $clean['border_radius'] = absint( $input['border_radius'] ?? 20 );
    $clean['popup_width'] = absint( $input['popup_width'] ?? 600 );
    $clean['show_close_button'] = ! empty( $input['show_close_button'] ) ? '1' : '0';
    $clean['allow_outside_click'] = ! empty( $input['allow_outside_click'] ) ? '1' : '0';
    $clean['show_timer'] = ! empty( $input['show_timer'] ) ? '1' : '0';
    $clean['timer_seconds'] = absint( $input['timer_seconds'] ?? 5 );
    $clean['confirm_button_shape'] = in_array( $input['confirm_button_shape'] ?? '', array( 'round', 'square', 'pill' ) ) ? $input['confirm_button_shape'] : 'round';
    $clean['popup_shadow'] = ! empty( $input['popup_shadow'] ) ? '1' : '0';
    $clean['confetti_effect'] = ! empty( $input['confetti_effect'] ) ? '1' : '0';
    $clean['sound_effect'] = ! empty( $input['sound_effect'] ) ? '1' : '0';
    
    return $clean;
}

// =============================================
// RENDER ADMIN PAGE
// =============================================

function sss_render_admin_page() {
    if ( ! current_user_can( 'manage_options' ) ) return;
    
    $settings = get_option( 'sss_settings', array() );
    $is_enabled = isset( $settings['enabled'] ) && $settings['enabled'] === '1';
    $active_tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'content';
    ?>
    <div class="wrap">
        <style>
            /* Main Container */
            .sss-admin-wrapper {
                max-width: 1100px;
                margin: 20px auto;
                background: #fff;
                border-radius: 12px;
                box-shadow: 0 1px 3px rgba(0,0,0,0.08);
                overflow: hidden;
            }
            
            /* Header */
            .sss-header {
                background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
                padding: 25px 30px;
                color: #fff;
            }
            
            .sss-header h1 {
                margin: 0;
                font-size: 24px;
                font-weight: 600;
            }
            
            .sss-header p {
                margin: 8px 0 0;
                opacity: 0.9;
                font-size: 14px;
            }
            
            /* Stats Row */
            .sss-stats-row {
                display: flex;
                background: #f8fafc;
                border-bottom: 1px solid #e2e8f0;
            }
            
            .sss-stat-box {
                flex: 1;
                text-align: center;
                padding: 20px;
                border-right: 1px solid #e2e8f0;
            }
            
            .sss-stat-box:last-child {
                border-right: none;
            }
            
            .sss-stat-icon {
                font-size: 28px;
                margin-bottom: 8px;
            }
            
            .sss-stat-number {
                font-size: 22px;
                font-weight: 700;
                color: #667eea;
            }
            
            .sss-stat-label {
                font-size: 12px;
                color: #64748b;
                margin-top: 4px;
            }
            
            /* Tabs */
            .sss-tabs-wrapper {
                background: #fff;
                border-bottom: 1px solid #e2e8f0;
                padding: 0 25px;
                display: flex;
                flex-wrap: wrap;
                gap: 5px;
            }
            
            .sss-tab-btn {
                padding: 12px 20px;
                background: none;
                border: none;
                cursor: pointer;
                font-size: 14px;
                font-weight: 500;
                color: #64748b;
                transition: all 0.2s;
                position: relative;
            }
            
            .sss-tab-btn:hover {
                color: #667eea;
                background: #f8fafc;
            }
            
            .sss-tab-btn.active {
                color: #667eea;
            }
            
            .sss-tab-btn.active::after {
                content: '';
                position: absolute;
                bottom: -1px;
                left: 0;
                right: 0;
                height: 2px;
                background: #667eea;
            }
            
            /* Content Area */
            .sss-content-area {
                padding: 25px;
                min-height: 450px;
            }
            
            .sss-tab-pane {
                display: none;
            }
            
            .sss-tab-pane.active {
                display: block;
                animation: sssFadeIn 0.3s ease;
            }
            
            @keyframes sssFadeIn {
                from {
                    opacity: 0;
                    transform: translateY(10px);
                }
                to {
                    opacity: 1;
                    transform: translateY(0);
                }
            }
            
            /* Form Table */
            .sss-form-table {
                width: 100%;
                border-collapse: collapse;
            }
            
            .sss-form-table tr {
                border-bottom: 1px solid #f0f0f0;
            }
            
            .sss-form-table th {
                width: 250px;
                padding: 15px 20px 15px 0;
                text-align: left;
                font-weight: 600;
                color: #1e293b;
                vertical-align: top;
            }
            
            .sss-form-table td {
                padding: 15px 0;
                vertical-align: top;
            }
            
            /* Form Inputs */
            .regular-text {
                width: 100%;
                max-width: 400px;
                padding: 8px 12px;
                border: 1px solid #cbd5e1;
                border-radius: 6px;
            }
            
            .large-text {
                width: 100%;
                max-width: 500px;
                padding: 8px 12px;
                border: 1px solid #cbd5e1;
                border-radius: 6px;
                font-family: monospace;
            }
            
            .small-text {
                width: 100px;
                padding: 8px 12px;
                border: 1px solid #cbd5e1;
                border-radius: 6px;
                text-align: center;
            }
            
            .regular-text:focus,
            .large-text:focus,
            .small-text:focus,
            .sss-select:focus {
                border-color: #667eea;
                outline: none;
                box-shadow: 0 0 0 2px rgba(102,126,234,0.1);
            }
            
            /* Toggle Switch */
            .sss-switch {
                position: relative;
                display: inline-block;
                width: 50px;
                height: 24px;
            }
            
            .sss-switch input {
                opacity: 0;
                width: 0;
                height: 0;
            }
            
            .sss-slider {
                position: absolute;
                cursor: pointer;
                top: 0;
                left: 0;
                right: 0;
                bottom: 0;
                background-color: #cbd5e1;
                transition: 0.3s;
                border-radius: 24px;
            }
            
            .sss-slider:before {
                position: absolute;
                content: "";
                height: 18px;
                width: 18px;
                left: 3px;
                bottom: 3px;
                background-color: white;
                transition: 0.3s;
                border-radius: 50%;
            }
            
            input:checked + .sss-slider {
                background-color: #10b981;
            }
            
            input:checked + .sss-slider:before {
                transform: translateX(26px);
            }
            
            /* Color Picker */
            .sss-color-field {
                width: 60px;
                height: 38px;
                padding: 2px;
                border: 1px solid #cbd5e1;
                border-radius: 6px;
                cursor: pointer;
            }
            
            /* Select Dropdown */
            .sss-select {
                padding: 8px 12px;
                border: 1px solid #cbd5e1;
                border-radius: 6px;
                background: #fff;
                min-width: 200px;
            }
            
            /* Hire Banner */
            .sss-hire-banner {
                background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%);
                border-radius: 10px;
                padding: 18px 22px;
                margin-bottom: 25px;
                display: flex;
                align-items: center;
                justify-content: space-between;
                flex-wrap: wrap;
                gap: 15px;
            }
            
            .sss-hire-text {
                flex: 1;
            }
            
            .sss-hire-text strong {
                display: block;
                color: #064e3b;
                margin-bottom: 4px;
            }
            
            .sss-hire-text p {
                margin: 0;
                color: #047857;
                font-size: 13px;
            }
            
            .sss-hire-btn {
                background: #059669;
                color: #fff;
                padding: 8px 20px;
                border-radius: 6px;
                text-decoration: none;
                font-weight: 600;
                font-size: 14px;
                transition: all 0.2s;
            }
            
            .sss-hire-btn:hover {
                background: #047857;
                transform: translateY(-1px);
                color: #fff;
            }
            
            /* Notice */
            .sss-notice {
                padding: 12px 18px;
                border-radius: 8px;
                margin-bottom: 25px;
            }
            
            .sss-notice.success {
                background: #ecfdf5;
                border-left: 4px solid #10b981;
                color: #064e3b;
            }
            
            .sss-notice.warning {
                background: #fffbeb;
                border-left: 4px solid #f59e0b;
                color: #92400e;
            }
            
            /* Shortcode Box */
            .sss-shortcode-box {
                background: #f8fafc;
                border-radius: 10px;
                padding: 20px;
                margin-top: 25px;
                border: 1px solid #e2e8f0;
            }
            
            .sss-shortcode-box h3 {
                margin: 0 0 15px;
                font-size: 16px;
            }
            
            .sss-shortcode-item {
                background: #fff;
                padding: 12px 15px;
                margin-bottom: 10px;
                border-radius: 8px;
                display: flex;
                align-items: center;
                justify-content: space-between;
                flex-wrap: wrap;
                gap: 10px;
                border: 1px solid #e2e8f0;
            }
            
            .sss-shortcode-code {
                font-family: monospace;
                background: #f1f5f9;
                padding: 4px 10px;
                border-radius: 4px;
                font-size: 12px;
            }
            
            .sss-copy-btn {
                background: #667eea;
                color: #fff;
                border: none;
                padding: 5px 15px;
                border-radius: 5px;
                cursor: pointer;
                font-size: 12px;
                transition: all 0.2s;
            }
            
            .sss-copy-btn:hover {
                background: #764ba2;
            }
            
            /* Action Buttons */
            .sss-actions {
                margin-top: 25px;
                padding-top: 20px;
                border-top: 1px solid #e2e8f0;
            }
            
            /* Responsive */
            @media (max-width: 782px) {
                .sss-header {
                    padding: 20px;
                }
                
                .sss-header h1 {
                    font-size: 20px;
                }
                
                .sss-stats-row {
                    flex-direction: column;
                }
                
                .sss-stat-box {
                    border-right: none;
                    border-bottom: 1px solid #e2e8f0;
                    padding: 15px;
                }
                
                .sss-stat-box:last-child {
                    border-bottom: none;
                }
                
                .sss-tabs-wrapper {
                    padding: 0 15px;
                }
                
                .sss-tab-btn {
                    padding: 10px 14px;
                    font-size: 12px;
                }
                
                .sss-content-area {
                    padding: 20px;
                }
                
                .sss-form-table th {
                    width: 100%;
                    display: block;
                    padding-bottom: 5px;
                }
                
                .sss-form-table td {
                    display: block;
                    padding-top: 0;
                }
                
                .regular-text,
                .large-text {
                    max-width: 100%;
                }
                
                .sss-hire-banner {
                    flex-direction: column;
                    text-align: center;
                }
            }
        </style>
        
        <div class="sss-admin-wrapper">
            <!-- Header -->
            <div class="sss-header">
                <h1>✨ Smart Splash Screen</h1>
                <p>Create beautiful, engaging popups that your visitors will love</p>
            </div>
            
            <!-- Stats -->
            <div class="sss-stats-row">
                <div class="sss-stat-box">
                    <div class="sss-stat-icon">🎨</div>
                    <div class="sss-stat-number">25+</div>
                    <div class="sss-stat-label">Options</div>
                </div>
                <div class="sss-stat-box">
                    <div class="sss-stat-icon">🍪</div>
                    <div class="sss-stat-number">365</div>
                    <div class="sss-stat-label">Max Days</div>
                </div>
                <div class="sss-stat-box">
                    <div class="sss-stat-icon">⚡</div>
                    <div class="sss-stat-number">500ms</div>
                    <div class="sss-stat-label">Delay</div>
                </div>
                <div class="sss-stat-box">
                    <div class="sss-stat-icon">📱</div>
                    <div class="sss-stat-number">100%</div>
                    <div class="sss-stat-label">Responsive</div>
                </div>
            </div>
            
            <!-- Tabs -->
            <div class="sss-tabs-wrapper">
                <button class="sss-tab-btn <?php echo $active_tab === 'content' ? 'active' : ''; ?>" data-tab="content">📝 Content</button>
                <button class="sss-tab-btn <?php echo $active_tab === 'icon' ? 'active' : ''; ?>" data-tab="icon">🎨 Icon</button>
                <button class="sss-tab-btn <?php echo $active_tab === 'colors' ? 'active' : ''; ?>" data-tab="colors">🎨 Colors</button>
                <button class="sss-tab-btn <?php echo $active_tab === 'appearance' ? 'active' : ''; ?>" data-tab="appearance">📐 Appearance</button>
                <button class="sss-tab-btn <?php echo $active_tab === 'behavior' ? 'active' : ''; ?>" data-tab="behavior">⚙️ Behavior</button>
                <button class="sss-tab-btn <?php echo $active_tab === 'effects' ? 'active' : ''; ?>" data-tab="effects">✨ Effects</button>
                <button class="sss-tab-btn <?php echo $active_tab === 'targeting' ? 'active' : ''; ?>" data-tab="targeting">🎯 Targeting</button>
            </div>
            
            <!-- Content -->
            <div class="sss-content-area">
                <!-- Hire Banner -->
                <div class="sss-hire-banner">
                    <div class="sss-hire-text">
                        <strong>🚀 Need Custom WordPress Development?</strong>
                        <p>Available for freelance work - Custom plugins, themes, and solutions</p>
                    </div>
                    <a href="mailto:susheelhbti@gmail.com" class="sss-hire-btn">✉️ Hire Me</a>
                </div>
                
                <!-- Status -->
                <?php if ( $is_enabled ): ?>
                    <div class="sss-notice success">
                        ✅ <strong>Smart Splash Screen is active</strong> - Your visitors will see the popup based on your settings
                    </div>
                <?php else: ?>
                    <div class="sss-notice warning">
                        ⚠️ <strong>Smart Splash Screen is disabled</strong> - Enable it to start showing popups to your visitors
                    </div>
                <?php endif; ?>
                
                <!-- Form -->
                <form method="post" action="options.php">
                    <?php settings_fields( 'sss_group' ); ?>
                    
                    <!-- Content Tab -->
                    <div id="tab-content" class="sss-tab-pane <?php echo $active_tab === 'content' ? 'active' : ''; ?>">
                        <table class="sss-form-table">
                            <?php do_settings_fields( 'smart-splash-screen', 'sss_content_section' ); ?>
                        </table>
                    </div>
                    
                    <!-- Icon Tab -->
                    <div id="tab-icon" class="sss-tab-pane <?php echo $active_tab === 'icon' ? 'active' : ''; ?>">
                        <table class="sss-form-table">
                            <?php do_settings_fields( 'smart-splash-screen', 'sss_icon_section' ); ?>
                        </table>
                        <div id="custom-icon-preview" style="margin-top: 20px; <?php echo sss_get('icon_type') !== 'custom' ? 'display:none;' : ''; ?>">
                            <table class="sss-form-table">
                                <tr>
                                    <th>Icon Preview</th>
                                    <td>
                                        <?php $custom_icon = sss_get('custom_icon'); ?>
                                        <?php if ( $custom_icon ): ?>
                                            <img src="<?php echo esc_url( $custom_icon ); ?>" style="max-width: 80px; max-height: 80px; border-radius: 10px; border: 1px solid #e2e8f0; padding: 5px;" />
                                        <?php else: ?>
                                            <p style="color: #64748b; margin: 0;">Enter a URL above to preview your custom icon</p>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            </table>
                        </div>
                    </div>
                    
                    <!-- Colors Tab -->
                    <div id="tab-colors" class="sss-tab-pane <?php echo $active_tab === 'colors' ? 'active' : ''; ?>">
                        <table class="sss-form-table">
                            <?php do_settings_fields( 'smart-splash-screen', 'sss_color_section' ); ?>
                        </table>
                    </div>
                    
                    <!-- Appearance Tab -->
                    <div id="tab-appearance" class="sss-tab-pane <?php echo $active_tab === 'appearance' ? 'active' : ''; ?>">
                        <table class="sss-form-table">
                            <?php do_settings_fields( 'smart-splash-screen', 'sss_appearance_section' ); ?>
                        </table>
                    </div>
                    
                    <!-- Behavior Tab -->
                    <div id="tab-behavior" class="sss-tab-pane <?php echo $active_tab === 'behavior' ? 'active' : ''; ?>">
                        <table class="sss-form-table">
                            <?php do_settings_fields( 'smart-splash-screen', 'sss_behavior_section' ); ?>
                        </table>
                        <div id="timer-preview" style="margin-top: 20px; <?php echo sss_get('show_timer') !== '1' ? 'display:none;' : ''; ?>">
                            <table class="sss-form-table">
                                <tr>
                                    <th>Timer Preview</th>
                                    <td>
                                        <div style="background: #f1f5f9; padding: 12px; border-radius: 8px; font-size: 14px;">
                                            ⏱️ Popup will auto-close after <strong><?php echo sss_get('timer_seconds'); ?> seconds</strong>
                                        </div>
                                    </td>
                                </tr>
                            </table>
                        </div>
                    </div>
                    
                    <!-- Effects Tab -->
                    <div id="tab-effects" class="sss-tab-pane <?php echo $active_tab === 'effects' ? 'active' : ''; ?>">
                        <table class="sss-form-table">
                            <?php do_settings_fields( 'smart-splash-screen', 'sss_effects_section' ); ?>
                        </table>
                    </div>
                    
                    <!-- Targeting Tab -->
                    <div id="tab-targeting" class="sss-tab-pane <?php echo $active_tab === 'targeting' ? 'active' : ''; ?>">
                        <table class="sss-form-table">
                            <?php do_settings_fields( 'smart-splash-screen', 'sss_targeting_section' ); ?>
                        </table>
                        <div id="pages-preview" style="margin-top: 20px; <?php echo sss_get('show_on') !== 'custom' ? 'display:none;' : ''; ?>">
                            <table class="sss-form-table">
                                <tr>
                                    <th>Pages Preview</th>
                                    <td>
                                        <?php
                                        $pages_str = sss_get('custom_pages');
                                        if ( ! empty( $pages_str ) ) {
                                            $pages = explode( ',', $pages_str );
                                            echo '<ul style="margin: 0; padding-left: 20px;">';
                                            foreach ( $pages as $page_id ) {
                                                $page_id = trim( $page_id );
                                                if ( is_numeric( $page_id ) ) {
                                                    echo '<li>Page ID: ' . esc_html( $page_id ) . '</li>';
                                                }
                                            }
                                            echo '</ul>';
                                        } else {
                                            echo '<p style="color: #64748b; margin: 0;">Enter page IDs above to see preview</p>';
                                        }
                                        ?>
                                    </td>
                                </tr>
                            </table>
                        </div>
                    </div>
                    
                    <!-- Actions -->
                    <div class="sss-actions">
                        <?php submit_button( '💾 Save Settings', 'primary', 'submit', false ); ?>
                    </div>
                </form>
                
                <!-- Shortcodes -->
                <div class="sss-shortcode-box">
                    <h3>📋 Shortcodes</h3>
                    <div class="sss-shortcode-item">
                        <code class="sss-shortcode-code">[smart_splash]</code>
                        <span>Force display the splash screen anywhere</span>
                        <button class="sss-copy-btn" onclick="copyShortcode('[smart_splash]', this)">Copy</button>
                    </div>
                    <div class="sss-shortcode-item">
                        <code class="sss-shortcode-code">[smart_splash_reset]</code>
                        <span>Reset cookie to show popup again</span>
                        <button class="sss-copy-btn" onclick="copyShortcode('[smart_splash_reset]', this)">Copy</button>
                    </div>
                    <div class="sss-shortcode-item">
                        <code class="sss-shortcode-code">[smart_splash_reset text="Show Again"]</code>
                        <span>Custom link text for reset</span>
                        <button class="sss-copy-btn" onclick="copyShortcode('[smart_splash_reset text=\"Show Again\"]', this)">Copy</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script>
    jQuery(document).ready(function($) {
        // Initialize color pickers
        if (typeof $.fn.wpColorPicker === 'function') {
            $('.sss-color-field').wpColorPicker();
        }
        
        // Tab switching
        $('.sss-tab-btn').on('click', function() {
            var tab = $(this).data('tab');
            $('.sss-tab-btn').removeClass('active');
            $(this).addClass('active');
            $('.sss-tab-pane').removeClass('active');
            $('#tab-' + tab).addClass('active');
            
            // Update URL
            var url = new URL(window.location.href);
            url.searchParams.set('tab', tab);
            window.history.pushState({}, '', url);
        });
        
        // Toggle custom icon preview
        $('#icon_type').on('change', function() {
            if ($(this).val() === 'custom') {
                $('#custom-icon-preview').show();
            } else {
                $('#custom-icon-preview').hide();
            }
        });
        
        // Toggle timer preview
        $('#show_timer').on('change', function() {
            if ($(this).is(':checked')) {
                $('#timer-preview').show();
            } else {
                $('#timer-preview').hide();
            }
        });
        
        // Update timer seconds display
        $('input[name="sss_settings[timer_seconds]"]').on('change', function() {
            var seconds = $(this).val();
            $('#timer-preview strong').text(seconds);
        });
        
        // Toggle pages preview
        $('#show_on').on('change', function() {
            if ($(this).val() === 'custom') {
                $('#pages-preview').show();
            } else {
                $('#pages-preview').hide();
            }
        });
        
        // Update custom icon preview
        $('input[name="sss_settings[custom_icon]"]').on('change', function() {
            var url = $(this).val();
            if (url) {
                var img = $('<img>').attr('src', url).css({
                    'max-width': '80px',
                    'max-height': '80px',
                    'border-radius': '10px',
                    'border': '1px solid #e2e8f0',
                    'padding': '5px'
                });
                $('#custom-icon-preview td').html(img);
            }
        });
    });
    
    // Copy shortcode function
    function copyShortcode(text, button) {
        var tempInput = document.createElement('textarea');
        tempInput.value = text;
        document.body.appendChild(tempInput);
        tempInput.select();
        document.execCommand('copy');
        document.body.removeChild(tempInput);
        
        var originalText = button.innerHTML;
        button.innerHTML = '✓ Copied!';
        setTimeout(function() {
            button.innerHTML = originalText;
        }, 2000);
    }
    </script>
    <?php
}