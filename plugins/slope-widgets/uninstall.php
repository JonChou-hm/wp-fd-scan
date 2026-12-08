<?php
/**
 * This condition avoids direct access to the removal of the plugin
 */
if (!defined('WP_UNINSTALL_PLUGIN')) {
    die;
}

$slope_widgets_options = [
    'slope_options',
    'slope_promotions_options',
    'slope_promo',
];
foreach ($slope_widgets_options as $slope_widgets_option) {
    if (get_option($slope_widgets_option)) {
        delete_option($slope_widgets_option);
    }
}
