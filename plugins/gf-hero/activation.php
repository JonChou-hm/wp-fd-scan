<?php

if ( ! defined( 'TGGH_ACTIVATE' ) || TGGH_ACTIVATE !== 1 ) {
    exit;
}

define( 'TGGH_MIN_GF_VERSION', '2.6.3' );
define( 'TGGH_GRAVITY_FORMS_PLUGIN_FILE', 'gravityforms/gravityforms.php' );

function tggh_read_gravity_forms_version() {
    if ( class_exists( 'GFForms' ) ) {
        return GFForms::$version;
    }

    $activated_plugin_files = isset( $_POST['checked'] ) ? wp_unslash( (array) $_POST['checked'] ) : array();

    if ( ! in_array( TGGH_GRAVITY_FORMS_PLUGIN_FILE, $activated_plugin_files, true ) ) {
        return null;
    }

    $plugins = get_plugins();

    return empty( $plugins[ TGGH_GRAVITY_FORMS_PLUGIN_FILE ]['Version'] )
        ? null
        : $plugins[ TGGH_GRAVITY_FORMS_PLUGIN_FILE ]['Version'];
}

function tggh_activate_init() {
    $gravity_forms_version = tggh_read_gravity_forms_version();

    if ( $gravity_forms_version === null ) {
        $tggh_error = 'gf_not_present';
        require_once __DIR__ . '/activation-error.php';
        return;
    }

    if ( version_compare( $gravity_forms_version, TGGH_MIN_GF_VERSION, '<' ) ) {
        $tggh_error = 'gf_too_old';
        require_once __DIR__ . '/activation-error.php';
        return;
    }

    for ( $level = 1; $level <= TGGH_MAX_LEVEL; ++$level ) {
        $path = __DIR__ . '/level-' . $level . '/activation.php';
        if ( file_exists( $path ) ) {
            require_once $path;
            call_user_func( 'tggh_activate_' . $level );
        }
    }
}

tggh_activate_init();
