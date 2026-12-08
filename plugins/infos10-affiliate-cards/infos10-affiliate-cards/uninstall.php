<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) { exit; }
$settings = get_option( 'infos10_affiliate_cards_settings', array() );
if ( empty( $settings['clean_uninstall'] ) ) { return; }
$products = get_posts( array( 'post_type' => 'infos10_product', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) );
foreach ( $products as $product_id ) { wp_delete_post( $product_id, true ); }
// Remove references to this plugin's dynamic product block from post content.
$types = get_post_types( array( 'public' => true ), 'names' );
foreach ( $types as $type ) {
    $posts = get_posts( array( 'post_type' => $type, 'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future' ), 'numberposts' => -1 ) );
    foreach ( $posts as $post ) {
        $content = preg_replace( '/<!-- wp:infos10\/product-box\b[\s\S]*?<!-- \/wp:infos10\/product-box -->\s*/', '', $post->post_content );
        $content = preg_replace( '/<!-- wp:infos10\/product-box\b[^>]*\/-->\s*/', '', $content );
        if ( $content !== $post->post_content ) { wp_update_post( array( 'ID' => $post->ID, 'post_content' => $content ) ); }
    }
}
delete_option( 'infos10_affiliate_cards_settings' );
