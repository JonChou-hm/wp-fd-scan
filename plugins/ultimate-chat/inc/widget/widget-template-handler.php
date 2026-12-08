<?php defined('ABSPATH') or die('This script cannot be accessed directly.');
$saved_settings = get_option('uwac_settings', []);

if (!empty($saved_settings['activewidget']) && $saved_settings['activewidget'] === 'active') {
    $display_condition = $saved_settings['displaywidget'] ?? '';
    if ($display_condition === 'All pages' || ($display_condition === 'Home Page' && is_front_page())) {
        include 'widget-template-multi.php';
    }
}