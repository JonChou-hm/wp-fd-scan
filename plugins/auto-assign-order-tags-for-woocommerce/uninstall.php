<?php
// Exit if accessed directly
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

// Only proceed if the delete option is enabled
$delete_data = get_option( 'pisol_aaot_delete_data_on_uninstall' );
if ( $delete_data !== 'yes' ) {
    return;
}

// 1. Delete all options with prefix 'pisol_aaot_'
delete_option( 'pisol_aaot_delete_data_on_uninstall' );
delete_option( 'pisol_aaot_email_position' );
delete_option( 'pisol_aaot_telegram_bot_token' );
delete_option( 'pisol_aaot_telegram_channel_id' );
delete_option( 'pisol_aaot_telegram_bot_token' );
delete_option( 'pisol_aaot_telegram_channel_id' );


// 2. Delete all custom post meta of type 'pisol_aaot_tags'
// 2. Delete all custom post type posts of 'pisol_aaot_tags'
$posts = get_posts( array(
    'post_type'      => 'pisol_aaot_tags',
    'numberposts'    => -1,
    'post_status'    => 'any',
    'fields'         => 'ids',
) );

foreach ( $posts as $post_id ) {
    wp_delete_post( $post_id, true );
}
