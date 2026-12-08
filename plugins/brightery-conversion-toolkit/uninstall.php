<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

delete_option( 'brightery_conversion_toolkit_settings' );

delete_post_meta_by_key( '_brightery_conversion_toolkit_countdown_end' );
