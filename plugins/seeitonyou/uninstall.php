<?php
/**
 * Uninstall cleanup for SeeItOnYou AI Try-On for WooCommerce.
 * Removes all plugin options, transients, scheduled events, and product meta.
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

$sioy_wc_options = [
    'sioy_wc_sync_token',
    'sioy_wc_connected_at',
    'sioy_wc_shop_domain',
    'sioy_wc_pending_session',
    'sioy_wc_connected_admin_email',
    'sioy_wc_storefront_secret',
    'sioy_wc_auto_insert',
    'sioy_wc_button_text',
    'sioy_wc_button_color',
    'sioy_wc_button_text_color',
    'sioy_wc_button_hover_color',
    'sioy_wc_button_border_radius',
    'sioy_wc_button_gradient_from',
    'sioy_wc_button_gradient_to',
    'sioy_wc_button_gradient_enabled',
    'sioy_wc_button_shadow_enabled',
    'sioy_wc_button_glow_on_hover',
    'sioy_wc_button_border_animation',
    'sioy_wc_button_glass_effect',
    'sioy_wc_button_blur_background',
    'sioy_wc_button_depth_effect',
    'sioy_wc_store_label',
    'sioy_wc_last_sync_at',
    'sioy_wc_last_sync_error',
];
foreach ($sioy_wc_options as $sioy_wc_option) {
    delete_option($sioy_wc_option);
}

delete_transient('sioy_wc_tryon_meta_pulled');
delete_transient('sioy_wc_admin_notices');

wp_clear_scheduled_hook('sioy_wc_catalog_sync_event');

$sioy_wc_meta_keys = [
    '_sioy_tryon_enabled',
    '_sioy_tryon_category',
    '_sioy_garment_photo_type',
    '_sioy_tryon_image_url',
    '_sioy_tryon_variant_images',
];
foreach ($sioy_wc_meta_keys as $sioy_wc_meta_key) {
    delete_post_meta_by_key($sioy_wc_meta_key);
}
