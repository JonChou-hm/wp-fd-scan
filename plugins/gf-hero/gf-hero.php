<?php

/**
 * Plugin Name:       Date Filters, Date Picker & Unique IDs for Gravity Forms - Hero Add-On
 * Description:       Disable weekends, past dates and holidays in the Gravity Forms date picker and generate unique IDs - without writing code.
 * Plugin URI:        https://toroguapo.com/gf-hero/
 * Version:           1.2
 * Author:            Toro Guapo
 * Author URI:        https://toroguapo.com/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       gf-hero
 * Requires at least: 5.1
 * Requires PHP:      7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

require_once __DIR__ . '/config.php';

define( 'TGGH_GRAVITY_FORMS_BACKGROUND_TASK_ACTION_PREFIX', 'wp_gf_' );

function tggh_is_ajax_form_processing() {
    $action = ( defined( 'DOING_AJAX' ) && isset( $_REQUEST['action'] ) && is_string( $_REQUEST['action'] ) )
        ? $_REQUEST['action']
        : '';

    return (
        $action === 'gform_submit_form' ||
        strpos( $action, TGGH_GRAVITY_FORMS_BACKGROUND_TASK_ACTION_PREFIX ) === 0
    );
}

if ( ! defined( 'DOING_AJAX' ) || tggh_is_ajax_form_processing() ) {
    require_once __DIR__ . '/common.php';

    function tggh_init() {
        if ( ! function_exists( 'rgget' ) && ! class_exists( 'GFForms' ) ) {
            return;
        }

        for ( $level = 1; $level <= TGGH_MAX_LEVEL; ++$level ) {
            $path = __DIR__ . '/level-' . $level . '/init.php';
            if ( file_exists( $path ) ) {
                require_once $path;
                call_user_func( 'tggh_init_' . $level );
            }
        }

        if ( is_admin() && ! tggh_is_ajax_form_processing() ) {
            if ( rgget( 'page' ) === 'gf_edit_forms' && ! empty( $_GET['id'] ) ) {
                require_once __DIR__ . '/admin.php';
            }
        } else {
            require_once __DIR__ . '/site.php';
        }
    }

    add_action( 'plugins_loaded', 'tggh_init' );
}

// Activation Hooks
// ----------------

function tggh_activate() {
    if ( current_user_can( 'activate_plugins' ) ) {
        define( 'TGGH_ACTIVATE', 1 );
        require_once __DIR__ . '/activation.php';
    }
}

register_activation_hook( __FILE__, 'tggh_activate' );
