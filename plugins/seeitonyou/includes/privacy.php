<?php
/**
 * Privacy policy suggestions and personal data tools for WordPress compliance.
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * All plugin options that may contain store or connection data.
 *
 * @return string[]
 */
function sioy_wc_privacy_option_names(): array {
    return [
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
}

/**
 * Product meta keys written by the SeeItOnYou dashboard sync.
 *
 * @return string[]
 */
function sioy_wc_privacy_meta_keys(): array {
    return [
        '_sioy_tryon_enabled',
        '_sioy_tryon_category',
        '_sioy_garment_photo_type',
        '_sioy_tryon_image_url',
        '_sioy_tryon_variant_images',
    ];
}

/** Suggested privacy policy text shown under Settings → Privacy. */
function sioy_wc_register_privacy_policy_content(): void {
    if (!function_exists('wp_add_privacy_policy_content')) {
        return;
    }

    $service_link = '<a href="' . esc_url('https://app.seeitonyou.com') . '" target="_blank" rel="noopener noreferrer">https://app.seeitonyou.com</a>';
    $privacy_link = '<a href="' . esc_url('https://www.seeitonyou.com/privacy-policy') . '" target="_blank" rel="noopener noreferrer">https://www.seeitonyou.com/privacy-policy</a>';
    $terms_link = '<a href="' . esc_url('https://www.seeitonyou.com/terms-of-service') . '" target="_blank" rel="noopener noreferrer">https://www.seeitonyou.com/terms-of-service</a>';

    $content = '<p>' . sprintf(
        /* translators: %s: SeeItOnYou service URL link */
        esc_html__(
            'This plugin connects your WooCommerce store to the SeeItOnYou hosted service at %s when a store administrator clicks Connect to SeeItOnYou. Connecting is voluntary and acts as consent to transmit the data described below.',
            'seeitonyou'
        ),
        $service_link
    ) . '</p>';

    $content .= '<p><strong>' . esc_html__('Data sent to SeeItOnYou when connecting or syncing', 'seeitonyou') . '</strong></p>';
    $content .= '<ul>';
    $content .= '<li>' . esc_html__('Store URL, store name, and plugin version', 'seeitonyou') . '</li>';
    $content .= '<li>' . esc_html__('WordPress administrator email and display name (for account provisioning and dashboard sign-in)', 'seeitonyou') . '</li>';
    $content .= '<li>' . esc_html__('WooCommerce product catalog data (titles, descriptions, images, variants, SKUs, categories, and try-on settings)', 'seeitonyou') . '</li>';
    $content .= '</ul>';

    $content .= '<p><strong>' . esc_html__('Storefront try-on', 'seeitonyou') . '</strong></p>';
    $content .= '<p>' . esc_html__(
        'When shoppers use the try-on button, the plugin loads a hosted SeeItOnYou experience (iframe). Camera access, photos, and session data are processed by SeeItOnYou, not stored in WordPress by this plugin. Merchants should disclose this in their site privacy policy.',
        'seeitonyou'
    ) . '</p>';

    $content .= '<p><strong>' . esc_html__('External service', 'seeitonyou') . '</strong></p>';
    $content .= '<p>' . esc_html__('SeeItOnYou privacy policy:', 'seeitonyou') . ' ' . $privacy_link . '<br>';
    $content .= esc_html__('SeeItOnYou terms of service:', 'seeitonyou') . ' ' . $terms_link . '</p>';

    $content .= '<p>' . esc_html__(
        'No plugin can guarantee legal compliance for your site. This plugin assists with integration; merchants remain responsible for their privacy obligations.',
        'seeitonyou'
    ) . '</p>';

    wp_add_privacy_policy_content(
        __('SeeItOnYou AI Try-On for WooCommerce', 'seeitonyou'),
        wp_kses_post($content)
    );
}
add_action('admin_init', 'sioy_wc_register_privacy_policy_content');

/**
 * Whether this email is the admin who connected SeeItOnYou (or a WC manager when
 * the stored connect email is missing on older installs).
 */
function sioy_wc_privacy_email_owns_connection(string $email): bool {
    $email = strtolower(trim($email));
    if ($email === '' || !is_email($email)) {
        return false;
    }

    $user = get_user_by('email', $email);
    if (!$user || !user_can($user, 'manage_woocommerce')) {
        return false;
    }

    // Not connected — nothing site-wide to erase for this plugin.
    if (trim((string) get_option('sioy_wc_sync_token', '')) === '') {
        return false;
    }

    $connected_email = strtolower(trim((string) get_option('sioy_wc_connected_admin_email', '')));
    if ($connected_email !== '') {
        return hash_equals($connected_email, $email);
    }

    // Legacy installs without a stored connect email: only WC managers qualify.
    return true;
}

/**
 * Export connection metadata for a WordPress user email (typically the connecting admin).
 *
 * @return array<string, mixed>
 */
function sioy_wc_privacy_export_for_email(string $email): array {
    $export = [];
    if (!sioy_wc_privacy_email_owns_connection($email)) {
        return $export;
    }

    $export[] = [
        'group_id' => 'sioy-wc-connection',
        'group_label' => __('SeeItOnYou Store Connection', 'seeitonyou'),
        'item_id' => 'sioy-wc-connection',
        'data' => [
            [
                'name' => __('Connected to SeeItOnYou', 'seeitonyou'),
                'value' => __('Yes', 'seeitonyou'),
            ],
            [
                'name' => __('Store label', 'seeitonyou'),
                'value' => (string) get_option('sioy_wc_store_label', ''),
            ],
            [
                'name' => __('Shop domain', 'seeitonyou'),
                'value' => (string) get_option('sioy_wc_shop_domain', ''),
            ],
            [
                'name' => __('Connected at', 'seeitonyou'),
                'value' => (string) get_option('sioy_wc_connected_at', ''),
            ],
            [
                'name' => __('Connecting admin email', 'seeitonyou'),
                'value' => (string) get_option('sioy_wc_connected_admin_email', ''),
            ],
            [
                'name' => __('Last catalog sync', 'seeitonyou'),
                'value' => (string) get_option('sioy_wc_last_sync_at', ''),
            ],
            [
                'name' => __('SeeItOnYou service', 'seeitonyou'),
                'value' => 'https://app.seeitonyou.com',
            ],
        ],
    ];

    return $export;
}

/** Register the personal data exporter with WordPress privacy tools. */
function sioy_wc_register_privacy_exporters(array $exporters): array {
    $exporters['seeitonyou-woocommerce'] = [
        'exporter_friendly_name' => __('SeeItOnYou WooCommerce Connection', 'seeitonyou'),
        'callback' => function (string $email, int $page) {
            unset($page);
            return [
                'data' => sioy_wc_privacy_export_for_email($email),
                'done' => true,
            ];
        },
    ];

    return $exporters;
}
add_filter('wp_privacy_personal_data_exporters', 'sioy_wc_register_privacy_exporters');

/**
 * Remove local plugin data only when the erase request is for the connecting admin.
 *
 * @return array{items_removed: bool, items_retained: bool, messages: string[]}
 */
function sioy_wc_erase_local_plugin_data_for_email(string $email): array {
    if (!sioy_wc_privacy_email_owns_connection($email)) {
        return [
            'items_removed' => false,
            'items_retained' => false,
            'messages' => [],
        ];
    }

    foreach (sioy_wc_privacy_option_names() as $option_name) {
        delete_option($option_name);
    }

    delete_transient('sioy_wc_tryon_meta_pulled');
    delete_transient('sioy_wc_admin_notices');
    wp_clear_scheduled_hook('sioy_wc_catalog_sync_event');

    foreach (sioy_wc_privacy_meta_keys() as $meta_key) {
        delete_post_meta_by_key($meta_key);
    }

    return [
        'items_removed' => true,
        'items_retained' => false,
        'messages' => [
            __(
                'Local SeeItOnYou connection settings and product try-on metadata were removed from WordPress. Data already stored on SeeItOnYou servers must be requested separately from SeeItOnYou support.',
                'seeitonyou'
            ),
        ],
    ];
}

/** Register the personal data eraser with WordPress privacy tools. */
function sioy_wc_register_privacy_erasers(array $erasers): array {
    $erasers['seeitonyou-woocommerce'] = [
        'eraser_friendly_name' => __('SeeItOnYou WooCommerce Data', 'seeitonyou'),
        'callback' => function (string $email, int $page) {
            unset($page);
            $result = sioy_wc_erase_local_plugin_data_for_email($email);
            $result['done'] = true;
            return $result;
        },
    ];

    return $erasers;
}
add_filter('wp_privacy_personal_data_erasers', 'sioy_wc_register_privacy_erasers');
