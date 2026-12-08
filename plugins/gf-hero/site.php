<?php

if ( ! defined( 'TGGH_URL' ) ) {
    exit;
}

require_once __DIR__ . '/base/common.php';
require_once __DIR__ . '/base/site.php';

define( 'TGGH_JQUERY_ANIMATIONS', array( 'fadeIn' ) );
define( 'TGGH_ESSENTIAL_DATE_PICKER_ANIMATIONS', array( 'fadeIn', 'blind', 'slide' ) );

function tggh_read_date_picker_animation( $field ) {
    $animation = empty( $field->tggh_date_anim ) ? '' : (string) $field->tggh_date_anim;

    if ( tggh_get_feature_level() < 2 && ! in_array( $animation, TGGH_ESSENTIAL_DATE_PICKER_ANIMATIONS, true ) ) {
        return '';
    }

    return $animation;
}

function tggh_read_date_picker_animation_effect( $field ) {
    return preg_replace( '/_.*$/', '', tggh_read_date_picker_animation( $field ) );
}

function tggh_site_field_vars_date_picker_animation( $field_vars, $field ) {
    if ( isset( $field_vars['tggh_date_anim'] ) ) {
        $field_vars['tggh_date_anim'] = tggh_read_date_picker_animation( $field );
    }

    return $field_vars;
}

function tggh_site_enqueue_date_picker_animations( $form ) {
    if ( ! tggh_is_jquery_ui_date_picker_used() ) {
        return;
    }

    foreach ( $form['fields'] as $field ) {
        $effect = tggh_read_date_picker_animation_effect( $field );

        if ( $effect !== '' && ! in_array( $effect, TGGH_JQUERY_ANIMATIONS, true ) ) {
            wp_enqueue_script( 'jquery-effects-' . $effect );
        }
    }
}

function tggh_site_enqueue_scripts() {
    tggh_enqueue( 'script', 'base/common.js' );
    tggh_enqueue( 'script', 'base/site.js', array(
        'jquery',
        tggh_asset_handle( 'base/common.js' )
    ) );

    tggh_enqueue_levels( 'site', array(
        'script_deps' => tggh_asset_handle( 'base/site.js' )
    ) );
}

add_action( 'wp_enqueue_scripts', 'tggh_site_enqueue_scripts' );
add_action( 'gform_enqueue_scripts', 'tggh_site_enqueue_date_picker_animations' );
add_filter( 'tggh_site_field_vars', 'tggh_site_field_vars_date_picker_animation', 10, 2 );

tggh_require_levels( 'site' );
