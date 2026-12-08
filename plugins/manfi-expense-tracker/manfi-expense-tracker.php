<?php
/**
 * Plugin Name: Manfi Expense Tracker
 * Plugin URI: https://manfii.com/
 * Description: Single-entry bookkeeping, expense tracking, and invoicing platform with React UI.
 * Author: Manfi
 * Version: 1.3.1
 * Author URI: https://manfii.com
 * License: GPL v2 or later
 * Text Domain: manfi-expense-tracker
 * Domain Path: /languages
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

// Define Plugin Constants
define('MANFIET_EXPENSE_TRACKER_VERSION', '1.3.1');
define('MANFIET_EXPENSE_TRACKER_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('MANFIET_EXPENSE_TRACKER_PLUGIN_URL', plugin_dir_url(__FILE__));
define('MANFIET_EXPENSE_TRACKER_PLUGIN_BASENAME', plugin_basename(__FILE__));

// Autoload Classes using PSR-4 conventions
spl_autoload_register(function ($class) {
    if (strpos($class, 'Manfiet_') !== 0) {
        return;
    }

    if (strpos($class, 'Manfiet_Expense_Tracker_Widget_') === 0) {
        $file = MANFIET_EXPENSE_TRACKER_PLUGIN_DIR . 'includes/elementor/' . $class . '.php';
    } else {
        $file = MANFIET_EXPENSE_TRACKER_PLUGIN_DIR . 'includes/' . $class . '.php';
    }

    if (file_exists($file)) {
        require_once $file;
    }
});

// Register Activation and Deactivation Hooks
register_activation_hook(__FILE__, ['Manfiet_Expense_Tracker_Activator', 'activate']);
register_deactivation_hook(__FILE__, ['Manfiet_Expense_Tracker_Deactivator', 'deactivate']);

// Bootstrap the Plugin Setup
Manfiet_Expense_Tracker_Setup::get_instance();
