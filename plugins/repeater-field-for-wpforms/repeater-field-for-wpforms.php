<?php

/**
 * Plugin Name: Repeater Fields for WPForms
 * Plugin URI: https://add-ons.org/plugin/wpforms-repeater-fields/
 * Description: The repeater field allows you to create one or more sets of fields which can be repeated.
 * Version: 1.5.4
 * Author: add-ons.org
 * Author URI: https://add-ons.org/
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */
if (!defined('ABSPATH'))
    exit; // Exit if accessed directly
define('WPFORMS_REPEATER_FIELD_PLUGIN_URL', plugin_dir_url(__FILE__));
define('WPFORMS_REPEATER_FIELD_PATH', plugin_dir_path(__FILE__));
class Superaddons_WPForms_Repeater_Fields
{
    function __construct()
    {
        add_action('wpforms_loaded', array($this, 'loads'));
        add_filter("wpforms_entry_single_data", array($this, "wpforms_entry_single_data"));
    }
    function wpforms_entry_single_data($fields)
    {
        $fields_datas = $fields;
        $add = false;
        foreach ($fields as $key => $field) {
            if (!isset($field["type"])) {
                continue;
            }
            if ($field["type"] == "repeater_start") {
                $add = true;
            }
            if ($field["type"] == "superaddons_repeater") {
                $add = false;
            }
            if ($add) {
                unset($fields_datas[$key]);
            }
        }
        return $fields_datas;
    }
    function loads()
    {
        include WPFORMS_REPEATER_FIELD_PATH . "repeater-field.php";
        include WPFORMS_REPEATER_FIELD_PATH . "repeater-start-field.php";
        include WPFORMS_REPEATER_FIELD_PATH . "settings.php";
        include WPFORMS_REPEATER_FIELD_PATH . "yeekit/document.php";
    }
}
new Superaddons_WPForms_Repeater_Fields;
