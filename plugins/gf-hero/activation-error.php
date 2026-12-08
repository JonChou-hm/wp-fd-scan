<?php

if ( ! defined( 'TGGH_ACTIVATE' ) ) {
    exit;
}

$plugins = get_plugins();

if ( $tggh_error === 'gf_not_present' ) {
    wp_die(
        'Hero is a Gravity Forms add-on. ' .
        (empty( $plugins[ TGGH_GRAVITY_FORMS_PLUGIN_FILE ] )
            ? 'Please install and activate Gravity Forms before activating Hero.'
            : 'Please activate Gravity Forms before activating Hero.'
        ),
        'Cannot activate Hero for Gravity Forms',
        array(
            'link_text' => '&larr; Back to plugins',
            'link_url' => '/wp-admin/plugins.php'
        )
    );
} else if ( $tggh_error === 'gf_too_old' ) {
    wp_die(
        'Hero requires Gravity Forms version ' . TGGH_MIN_GF_VERSION . ' or above. ' .
        'Please update Gravity Forms before activating Hero.',
        'Cannot activate Hero for Gravity Forms',
        array(
            'link_text' => '&larr; Back to plugins',
            'link_url' => '/wp-admin/plugins.php'
        )
    );
}
