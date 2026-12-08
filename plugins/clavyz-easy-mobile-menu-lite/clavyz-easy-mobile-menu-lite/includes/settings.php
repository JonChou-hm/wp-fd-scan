<?php
defined( 'ABSPATH' ) || exit;


function clavyz_easy_mobile_menu_menu_options(): array {
    $options = array( '' => __( 'Select menu', 'clavyz-easy-mobile-menu-lite' ) );
    foreach ( wp_get_nav_menus() as $menu ) {
        $options[$menu->term_id] = $menu->name;
    }
    return $options;
}

function clavyz_easy_mobile_menu_sections(): array {
    static $sections;
    if ( null !== $sections ) {
        return $sections;
    }

    $layouts = array( 'drawer' => __( 'Drawer', 'clavyz-easy-mobile-menu-lite' ), 'fullscreen' => __( 'Fullscreen', 'clavyz-easy-mobile-menu-lite' ) );
    $buttons = array( 'burger' => __( 'Hamburger button', 'clavyz-easy-mobile-menu-lite' ), 'text' => __( 'Text button', 'clavyz-easy-mobile-menu-lite' ) );
    $skins   = array( 'light' => __( 'Light', 'clavyz-easy-mobile-menu-lite' ), 'dark' => __( 'Dark', 'clavyz-easy-mobile-menu-lite' ) );
        $sections = array(
            'base' => array(
                'label' => __( 'Menu and layout', 'clavyz-easy-mobile-menu-lite' ),
                'fields' => array(
                    'menu_id' => array( 'type' => 'select', 'label' => __( 'WordPress menu', 'clavyz-easy-mobile-menu-lite' ), 'options' => clavyz_easy_mobile_menu_menu_options(), 'default' => '' ),
                    'layout_preset' => array( 'type' => 'select', 'label' => __( 'Layout', 'clavyz-easy-mobile-menu-lite' ), 'options' => $layouts, 'default' => 'drawer' ),
                    'opening_direction' => array( 'type' => 'select', 'label' => __( 'Opening direction', 'clavyz-easy-mobile-menu-lite' ), 'options' => array( 'left' => __( 'Left', 'clavyz-easy-mobile-menu-lite' ), 'right' => __( 'Right', 'clavyz-easy-mobile-menu-lite' ) ), 'default' => 'left' ),
                ),
            ),
            'button' => array(
                'label' => __( 'Menu button', 'clavyz-easy-mobile-menu-lite' ),
                'fields' => array(
                    'menu_button_type' => array( 'type' => 'select', 'label' => __( 'Button type', 'clavyz-easy-mobile-menu-lite' ), 'options' => $buttons, 'default' => 'burger' ),
                ),
            ),
            'design' => array(
                'label' => __( 'Design', 'clavyz-easy-mobile-menu-lite' ),
                'fields' => array(
                    'show_site_logo' => array( 'type' => 'select', 'label' => __( 'Show site logo', 'clavyz-easy-mobile-menu-lite' ), 'options' => array( 'yes' => __( 'Enabled', 'clavyz-easy-mobile-menu-lite' ), 'no' => __( 'Disabled', 'clavyz-easy-mobile-menu-lite' ) ), 'default' => 'yes' ),
                    'design_skin' => array( 'type' => 'select', 'label' => __( 'Color scheme', 'clavyz-easy-mobile-menu-lite' ), 'options' => $skins, 'default' => 'light' ),
                ),
            ),
        );
    return $sections;
}


function clavyz_easy_mobile_menu_fields(): array {
    return array_merge( ...array_column( clavyz_easy_mobile_menu_sections(), 'fields' ) );
}

function clavyz_easy_mobile_menu_saved_settings(): array {
    $saved = get_option( 'clavyz_easy_mobile_menu_settings', null );
    if ( null === $saved ) {
        $saved = get_option( 'vizy_mobile_menu_settings', array() ); // Read-only legacy fallback.
    }
    return is_array( $saved ) ? $saved : array();
}

function clavyz_easy_mobile_menu_settings(): array {
    $saved = clavyz_easy_mobile_menu_saved_settings();

    $settings = array_intersect_key( $saved, array_flip( array( 'menu_id', 'layout_preset', 'menu_button_type', 'design_skin', 'opening_direction', 'show_site_logo' ) ) );
    $allowed = array(
        'opening_direction' => array( 'left', 'right' ),
        'show_site_logo' => array( 'yes', 'no' ),
        'layout_preset' => array( 'drawer', 'fullscreen' ),
        'menu_button_type' => array( 'burger', 'text' ),
        'design_skin' => array( 'light', 'dark' ),
    );
    foreach ( $allowed as $key => $values ) {
        if ( ! in_array( $settings[$key] ?? '', $values, true ) ) {
            $settings[$key] = $values[0];
        }
    }
    return $settings;
}

function clavyz_easy_mobile_menu_clean_settings( array $submitted ): array {
    $clean = array();
    foreach ( clavyz_easy_mobile_menu_fields() as $key => $field ) {
        $value = $submitted[$key] ?? null;
        if ( is_string( $value ) && array_key_exists( trim( $value ), $field['options'] ) ) {
            $clean[$key] = 'menu_id' === $key ? absint( $value ) : trim( $value );
        }
    }
    return $clean;
}
