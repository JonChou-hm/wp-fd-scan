<?php

/**
 * Provide a public-facing view for the plugin
 *
 * This file is used to markup the public-facing aspects of the plugin.
 *
 * @link       https://www.streamweasels.com
 * @since      1.0.0
 *
 * @package    Streamweasels_Status_Pro
 * @subpackage Streamweasels_Status_Pro/public/partials
 */
?>

<?php

$options              = get_option('swki_options');
$optionsStatus        = get_option('swki_options_status');

$layout               = sanitize_text_field($args['layout'] ?? $options['swki_layout']);
$hideOffline          = sanitize_text_field($args['status-hide-offline'] ?? $optionsStatus['swki_status_hide_when_offline'] ?? '0');
$placement            = sanitize_text_field($args['status-placement'] ?? $optionsStatus['swki_status_placement'] ?? 'absolute');
$verticalPlacement    = sanitize_text_field($args['status-vertical-placement'] ?? $optionsStatus['swki_status_vertical_placement'] ?? 'top');
$horizontalPlacement  = sanitize_text_field($args['status-horizontal-placement'] ?? $optionsStatus['swki_status_horizontal_placement'] ?? 'left');
$customLogo           = esc_url($args['status-custom-logo'] ?? $optionsStatus['swki_status_custom_logo'] ?? '');
$logoBackgroundColour = sanitize_text_field($args['status-logo-background-colour'] ?? $optionsStatus['swki_status_logo_background_colour'] ?? '');
$disableCarousel      = sanitize_text_field($args['status-disable-carousel'] ?? $optionsStatus['swki_status_disable_carousel'] ?? '0');
$enableClassic        = sanitize_text_field($args['status-enable-classic'] ?? $optionsStatus['swki_status_enable_classic'] ?? '0');
$classicOnlineText    = sanitize_text_field($args['status-classic-online-text'] ?? $optionsStatus['swki_status_classic_online_text'] ?? 'Live Now! Click to View.');
$classicOfflineText   = sanitize_text_field($args['status-classic-offline-text'] ?? $optionsStatus['swki_status_classic_offline_text'] ?? 'Currently Offline.');

if (ski_fs()->can_use_premium_code()) {
    $tileLayout         = sanitize_text_field($args['tile-layout'] ?? $options['swki_tile_layout']);
    $hoverEffect        = sanitize_text_field($args['hover-effect'] ?? $options['swki_hover_effect']);
} else {
    $tileLayout         = 'compact';
    $hoverEffect        = 'none';
}

echo    '<div class="cp-streamweasels-kick cp-streamweasels-kick--' . esc_attr($uuid) . ' cp-streamweasels-kick--' . esc_attr($layout) . ' cp-streamweasels-kick--hover-' . esc_attr($hoverEffect) . ' cp-streamweasels-kick--placement-' . esc_attr($placement) . ' cp-streamweasels-kick--position-' . esc_attr($verticalPlacement) . ' cp-streamweasels-kick--position-' . esc_attr($horizontalPlacement) . ' cp-streamweasels-kick--hide-' . esc_attr($hideOffline) . '" data-uuid="' . esc_attr($uuid) . '" data-enable-classic="' . esc_attr($enableClassic) . '" data-classic-online-text="' . esc_attr($classicOnlineText) . '" data-classic-offline-text="' . esc_attr($classicOfflineText) . '" data-channel-count="0" data-online="0" data-offline="0">
            <div class="cp-streamweasels-kick__inner">
                <div class="cp-streamweasels-kick__loader">
                    <div class="spinner-item"></div>
                    <div class="spinner-item"></div>
                    <div class="spinner-item"></div>
                    <div class="spinner-item"></div>
                    <div class="spinner-item"></div>
                </div>
                <div class="cp-streamweasels-kick__player"></div>
                <div class="cp-streamweasels-kick__offline-wrapper"></div>
                <div class="cp-streamweasels-kick__twitch-logo cp-streamweasels-kick__twitch-logo--' . esc_attr(!$customLogo ? 'twitch' : 'custom') . '" style="background-color:' . esc_attr($logoBackgroundColour) . '">
                    ' . ($customLogo ? '<img src="' . esc_url($customLogo) . '">' : '') . '
                </div>
                <div class="cp-streamweasels-kick__streams cp-streamweasels-kick__streams--' . esc_attr($tileLayout) . ' cp-streamweasels-kick__streams--hover-' . esc_attr($hoverEffect) . ' cp-streamweasels-kick__streams--carousel-' . esc_attr($disableCarousel) . '"></div>
            </div>
        </div>';