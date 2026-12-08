<?php

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
} // Exit if accessed directly

/**
 * @version 1.0.10
 */

/*
Plugin Name: Currency Converter Widget ⚡ PRO
Plugin URI: https://fx-w.io/currency-converter-pro/
Description: The Currency Converter Widget ⚡ PRO is a free and easy-to-use with beauty UI extended version of Currency Converter widget, that can multiple currencies real-time calculation and which has all the features of a classic widget.
Version: 1.0.10
Author: CurrencyRate.today
Author URI: https://currencyrate.today/
License: GPLv2 or later
Text Domain: currency-converter-widget-pro
Domain Path: /languages
*/

define('CCWP_NAME', 'Currency Converter Widget ⚡ PRO');
define('CCWP_PATH', plugin_dir_path(__FILE__));
define('CCWP_URL', plugin_dir_url(__FILE__));
define('CCWP_PLUGIN_SLUG', 'currency-converter-widget-pro');

if(file_exists(plugin_dir_path(__FILE__) . 'includes/ccwp-admin-notices.php')) {
    include('includes/ccwp-admin-notices.php');
    CCWP_Admin_Notices::get_instance()->info('Rate', 'rate');
}

class CCWP_currency_converter_pro_widget
{
    protected static $_instance = null;

    public static function get_instance()
    {
        if (!self::$_instance) {
            self::$_instance = new self();
        }

        return self::$_instance;
    }

    public function __construct()
    {

        global $wp_filesystem;

        if ( ! function_exists( 'WP_Filesystem' ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        WP_Filesystem();

        $color_data_file = CCWP_PATH . 'assets/admin/data/color.json';
        $gradient_data_file = CCWP_PATH . 'assets/admin/data/gradient.json';
        $languages_data_file = CCWP_PATH . 'assets/admin/data/languages.json';

        $_local = strpos(get_locale(), '_') ? stristr(get_locale(), '_', true) : get_locale();
        $file_lang_currency = CCWP_PATH . 'assets/admin/currency/' . $_local . '.json';
        $file_lang_currency = file_exists($file_lang_currency) ? $file_lang_currency : CCWP_PATH . 'assets/admin/currency/en.json';
        add_shortcode(CCWP_PLUGIN_SLUG, [$this, 'CCWP_shortcode']);
        add_action('admin_menu', [$this, 'CCWP_add_plugin_page']);
        add_action('admin_enqueue_scripts', [$this, 'CCWP_admin_settings_scripts']);
        add_action('admin_enqueue_scripts', [$this, 'CCWP_admin_notify_scripts']);
        add_action('admin_enqueue_scripts', [$this, 'CCWP_admin_settins_styles']);
        add_filter('plugin_action_links', [$this, 'CCWP_plugin_action_links'], 10, 2);

        define('CCWP_CURRENCY_LIST', $wp_filesystem->exists($file_lang_currency) ? $wp_filesystem->get_contents($file_lang_currency) : '');
        define('CCWP_COLOR_DATA', $wp_filesystem->exists($color_data_file) ? $wp_filesystem->get_contents($color_data_file) : '');
        define('CCWP_GRADIENT_DATA', $wp_filesystem->exists($gradient_data_file) ? $wp_filesystem->get_contents($gradient_data_file) : '');
        define('CCWP_LANGUAGES_DATA', $wp_filesystem->exists($languages_data_file) ? $wp_filesystem->get_contents($languages_data_file) : '');
        
        add_filter( 'script_loader_tag', function ( $tag, $handle ) {
            if ( 'CCWP-latest' !== $handle )
                return $tag;
            return str_replace( ' src', ' async src', $tag );
        }, 10, 2 );
    }

    public function CCWP_shortcode($attr)
    {

        $allowed_types = ['fxwidget-cc', 'fxwidget-ccp'];
        $js_object = '';
        $type_attr = isset($attr['type']) && in_array($attr['type'], $allowed_types, true) ? $attr['type'] : 'fxwidget-cc';
        $output = '<!-- '.esc_html(CCWP_NAME).' --><'.esc_attr($type_attr).' ';
        $signature = isset($attr['signature']) ? filter_var($attr['signature'], FILTER_VALIDATE_BOOLEAN) : false;
        $tj = ['fxwidget-cc' => 'normal.js', 'fxwidget-ccp' => 'multi.js'];
        $type = isset($attr['type'], $tj[$attr['type']]) ? $tj[$attr['type']] : 'normal.js';

        $target_url = 'https://currencyconvert.online/';


        if (!isset($attr['from'])) {
            $attr['from'] = 'USD';
        }
        if (!isset($attr['to'])) {
            $attr['to'] = 'EUR';
        }
        $main_curr = isset($attr['main-curr']) ? esc_html($attr['main-curr']) : 'USD';

        foreach ($attr as $key => $value) {
            $js_object .= esc_attr($key) . '="' . esc_attr($value) . '" ';
        }

        if ($type_attr === 'fxwidget-cc') {
            $text = esc_html($attr['from']).'/'.esc_html($attr['to']);
        } else {
            $text = esc_html($main_curr);
        }

        wp_enqueue_script('ccwp-widget-script-'.$type_attr, CCWP_URL . 'assets/'.$type, [], '1.0.10', true);

        $js_object = substr($js_object, 0, -1);
        $output .= $js_object.'></'.$type_attr.'>';

        if ($signature) {
            $output .= '<p style="text-align:right">'.esc_html__('Source:', 'currency-converter-widget-pro').' <a href="'.esc_url($target_url).'" target="_blank" rel="noopener noreferrer">'.$text.'</a> @ '.date_i18n( 'D, j M', false ).'.</p>';
        } else {
            $output .= '<div style="text-align:right"><a href="'.esc_url($target_url).'" target="_blank" rel="noopener noreferrer">'.esc_html__('Source', 'currency-converter-widget-pro').'</a></div>';
        }

        $output .= '<!-- /' . esc_html(CCWP_NAME) . ' -->';
        
        return $output; 
    }

    function CCWP_admin_notify_scripts() {
        $script_path = plugin_dir_path(__FILE__) . 'assets/admin/js/ccwp-notify.js';
        wp_enqueue_script('currency-converter-widget-pro-script', plugin_dir_url(__FILE__) . 'assets/admin/js/ccwp-notify.js', array('jquery'), filemtime($script_path), true);
        wp_localize_script('currency-converter-widget-pro-script', 'currencyConverterWidgetProWidgetAjax', array(
            'ajaxurl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('currency-converter-widget-pro-nonce')
        ));
    }

    public function CCWP_plugin_action_links($links, $file)
    {
        if ($file == plugin_basename(CCWP_PATH.'/widget_init.php')) {
            $links[] = '<a href="'.admin_url('admin.php?page='.CCWP_PLUGIN_SLUG).'">'.__('Settings', 'currency-converter-widget-pro').'</a>';
        }

        return $links;
    }

    /**
     * Add options page.
     */
    public function CCWP_add_plugin_page()
    {
        add_options_page(
            __('Settings Admin', 'currency-converter-widget-pro'),
            CCWP_NAME,
            'manage_options',
            CCWP_PLUGIN_SLUG,
            [$this, 'CCWP_admin_settins_page']
        );
    }

    public function CCWP_admin_settings_scripts()
    {
        if (!wp_script_is('CCWP-select2', 'registered')) {
            wp_register_script('CCWP-select2', CCWP_URL . 'assets/select2/js/select2.min.js', ['jquery-core'], '4.0.13', true);
        }
        wp_add_inline_script(
            'CCWP-select2',
            'if (window.jQuery && typeof Array !== "undefined" && typeof Array.isArray === "function") { window.jQuery.isArray = Array.isArray; }',
            'before'
        );
        wp_enqueue_script('CCWP-select2');
        wp_enqueue_script('wp-color-picker');
    }

    public function CCWP_admin_settins_styles()
    {
        wp_register_style('CCWP-admin-style', CCWP_URL.'assets/admin/css/style.css', null, '1.0.0', 'all');
        wp_register_style('CCWP-select2', CCWP_URL.'assets/select2/css/select2.min.css', null, '4.0.13', 'all');
        wp_enqueue_style('CCWP-select2');
        wp_enqueue_style('CCWP-admin-style');
        wp_enqueue_style('wp-color-picker');
    }

    public function CCWP_admin_settins_page()
    {
        require_once CCWP_PATH.'includes/ccwp-admin-settings.php';
    }
}

function CCWP_load_plugin_textdomain()
{
    load_plugin_textdomain(CCWP_PLUGIN_SLUG, false, basename(dirname(__FILE__)).'/languages/');
}
add_action('plugins_loaded', 'CCWP_load_plugin_textdomain');

$GLOBALS['CCWP_currency_converter_pro_widget'] = CCWP_currency_converter_pro_widget::get_instance();
