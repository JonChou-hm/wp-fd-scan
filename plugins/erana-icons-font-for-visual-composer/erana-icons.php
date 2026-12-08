<?php
/*
    Plugin Name: Erana Icons for Visual Composer
    Plugin URI: http://www.freeiconfonts.com/addons
    Description: Add-on that helps you add Erana Icons in Visual Composer
    Version: 1.3
    Author: Soft Dreams
    Author URI: http://www.softdreams.eu/
*/

if(!defined('ABSPATH')) die('-1');

if(!class_exists('ERANA_ICONS_FOR_VC'))
{
    function init_erana()
    {
        if(!defined('WPB_VC_VERSION'))
        {
            add_action('admin_notices', 'erana_notice_error');
        }
    }
    add_action('admin_init', 'init_erana');

    function erana_notice_error()
    {
        $class = 'notice notice-error';

        $message = 'Erana Icons: Please check if Visual Composer is active on your website.';

        printf( '<div class="%1$s"><p>%2$s</p></div>', $class, $message );
    }

    class ERANA_ICONS_FOR_VC
    {
        function defines()
        {
            defined('erana_name')  ||  define('erana_name', 'Erana');
            defined('erana_icons_dir')  ||  define('erana_icons_dir', plugin_dir_path( __FILE__ ));
            defined('erana_icons_inc')  ||  define('erana_icons_inc', erana_icons_dir . 'include/');
        }

        function __construct()
        {
            $this->defines();

            function erana_admin_assets()
            {
                wp_enqueue_style('erana-admin', plugins_url( 'include/css/erana_admin.css', __FILE__ ));
                wp_enqueue_style('erana-admin-font', plugins_url( 'include/css/style.css', __FILE__ ));
            }
            add_action('admin_enqueue_scripts', 'erana_admin_assets');

            function erana_front_assets()
            {
                wp_enqueue_style('erana-font', plugins_url( 'include/css/style.css', __FILE__ ));
            }
            add_action('wp_enqueue_scripts', 'erana_front_assets');


            add_action('init', array( &$this, 'erana_icons_select_create' ) );

            require_once(erana_icons_inc . 'core/erana_icons.php');
        }

        function erana_icons_select_create()
        {
            if(function_exists('vc_add_shortcode_param'))
            {
                vc_add_shortcode_param('erana_icons_select', array(&$this, 'erana_icons_select' ) );
            }
        }

        function erana_icons_select($settings, $value)
        {
            $param_name = isset($settings['param_name']) ? $settings['param_name'] : '';
            $type = isset($settings['type']) ? $settings['type'] : '';
            $class = isset($settings['class']) ? $settings['class'] : '';

            $icons = array(
                'ea-briefcase',
                'ea-calendar-clock',
                'ea-db',
                'ea-desktop',
                'ea-envelope',
                'ea-envelope-edit',
                'ea-envelope-inbox',
                'ea-envelope-open',
                'ea-envelope-outbox',
                'ea-envelope-plus',
                'ea-envelope-remove',
                'ea-envelope-search',
                'ea-envelope-send',
                'ea-gear',
                'ea-globe',
                'ea-globe-alias',
                'ea-hdd-backup',
                'ea-laptop',
                'ea-lightning',
                'ea-mobile-phone',
                'ea-pencil',
                'ea-remove',
                'ea-user',
                'ea-user-edit',
                'ea-user-password',
                'ea-user-plus',
                'ea-user-remove',
                'ea-user-search',
                'ea-user-tie',
                'ea-arrow-around' ,
                'ea-arrow-barrier' ,
                'ea-arrow-bottom-box' ,
                'ea-arrow-bottom-to-top' ,
                'ea-arrow-cross' ,
                'ea-arrow-down-2' ,
                'ea-arrow-down-32' ,
                'ea-arrow-down-45' ,
                'ea-arrow-download' ,
                'ea-arrow-end' ,
                'ea-arrow-fit-to-1' ,
                'ea-arrow-fit-to-2' ,
                'ea-arrow-full-screen-1' ,
                'ea-arrow-go-bottom' ,
                'ea-arrow-go-top' ,
                'ea-arrow-inside-45' ,
                'ea-arrow-left-2' ,
                'ea-arrow-left-34' ,
                'ea-arrow-left-40' ,
                'ea-arrow-left-box' ,
                'ea-arrow-left-right' ,
                'ea-arrow-left-to-right' ,
                'ea-arrow-loop' ,
                'ea-arrow-maximize' ,
                'ea-arrow-minimalize' ,
                'ea-arrow-outside-45' ,
                'ea-arrow-outside' ,
                'ea-arrow-outside-81' ,
                'ea-arrow-repeat' ,
                'ea-arrow-right-2' ,
                'ea-arrow-right-33' ,
                'ea-arrow-right-39' ,
                'ea-arrow-right-box' ,
                'ea-arrow-right-to-left' ,
                'ea-arrow-squiggly' ,
                'ea-arrow-start' ,
                'ea-arrow-sync' ,
                'ea-arrow-top-box' ,
                'ea-arrow-top-to-bottom' ,
                'ea-arrow-turn-down-left' ,
                'ea-arrow-turn-down-right' ,
                'ea-arrow-turn-left' ,
                'ea-arrow-turn-right' ,
                'ea-arrow-up-2' ,
                'ea-arrow-up-31' ,
                'ea-arrow-up-46' ,
                'ea-arrow-up-down' ,
                'ea-arrow-upload' ,
                'ea-arrow-view-height' ,
                'ea-arrow-view-width' ,
                'ea-arrow-x-bottom' ,
                'ea-arrow-x-left' ,
                'ea-arrow-x-right' ,
                'ea-arrow-x-top' ,
                'ea-bank' ,
                'ea-castle' ,
                'ea-home' ,
                'ea-hospital' ,
                'ea-hotel' ,
                'ea-museum' ,
                'ea-office' ,
                'ea-university' ,
                'ea-window' ,
                'ea-volume-down' ,
                'ea-volume-minus' ,
                'ea-volume-mute' ,
                'ea-volume-off' ,
                'ea-volume-ok' ,
                'ea-volume-plus' ,
                'ea-volume-up' ,
                'ea-browser' ,
                'ea-browser-images' ,
                'ea-browser-image-text' ,
                'ea-browser-shop' ,
                'ea-browser-text' ,
                'ea-browser-text-image' ,
                'ea-browser-web-page' ,
                'ea-browser-web-page-loading' ,
                'ea-trash' ,
                'ea-trash-bin' ,
                'ea-trash-clear' ,
                'ea-trash-ok' ,
                'ea-trash-plus' ,
                'ea-cloud' ,
                'ea-cloud-camera' ,
                'ea-cloud-lock' ,
                'ea-cloud-ok' ,
                'ea-cloud-picture' ,
                'ea-cloud-plus' ,
                'ea-cloud-remove' ,
                'ea-clouds' ,
                'ea-cloud-secure' ,
                'ea-cloud-servers' ,
                'ea-cloud-settings' ,
                'ea-cloud-up-down' ,
                'ea-download-from-cloud' ,
                'ea-search-on-cloud' ,
                'ea-upload-cloud' ,
                'ea-line-spacing' ,
                'ea-indent-right-margin' ,
                'ea-indent-right-margin' ,
                'ea-indent-left-margin' ,
                'ea-indent-first-line' ,
                'ea-align-right' ,
                'ea-align-left' ,
                'ea-align-justify-right' ,
                'ea-align-justify-left' ,
                'ea-align-justify-center' ,
                'ea-align-justify-all' ,
                'ea-align-center' ,
                'ea-add-space-before-paragraph' ,
                'ea-add-space-after-paragraph' ,
                'ea-android' ,
                'ea-apple' ,
                'ea-behance' ,
                'ea-dribbble' ,
                'ea-facebook' ,
                'ea-linkedin' ,
                'ea-paypal' ,
                'ea-pinterest' ,
                'ea-shopping-cart' ,
                'ea-shopping-cart-1' ,
                'ea-lock' ,
                'ea-lock-alarm' ,
                'ea-lock-clock' ,
                'ea-lock-key' ,
                'ea-lock-password' ,
                'ea-unlock' ,
                'ea-unlock-1' ,
                'ea-bag' ,
                'ea-bag-1' ,
                'ea-bag-2' ,
                'ea-bag-3' ,
                'ea-bag-4' ,
                'ea-bag-5' ,
                'ea-bag-6' ,
                'ea-bag-7' ,
                'ea-bag-lock' ,
                'ea-bag-password' ,
                'ea-bag-plus' ,
                'ea-shopping-cart-add' ,
                'ea-shopping-cart-bag' ,
                'ea-shopping-cart-box' ,
                'ea-shopping-cart-box-1' ,
                'ea-shopping-cart-box-2' ,
                'ea-shopping-cart-ok' ,
                'ea-shopping-cart-plus' ,
                'ea-shopping-cart-remove' ,
                'ea-travel-bag' ,
                'ea-travel-bag-1' ,
                'ea-hand-click' ,
                'ea-hand-click-left-right' ,
                'ea-hand-down' ,
                'ea-hand-down-1' ,
                'ea-hand-left-right' ,
                'ea-hand-plus-map' ,
                'ea-hand-right' ,
                'ea-hand-rotate-left' ,
                'ea-hand-up' ,
                'ea-hand-up-down' ,
                'ea-map-globe' ,
                'ea-map-marker' ,
                'ea-map-marker-1' ,
                'ea-map-marker-globe' ,
                'ea-mobile-battery' ,
                'ea-mobile-bell' ,
                'ea-mobile-camera' ,
                'ea-mobile-file-picture' ,
                'ea-mobile-gear' ,
                'ea-mobile-map' ,
                'ea-mobile-power-plug' ,
                'ea-search' ,
                'ea-search-bag' ,
                'ea-search-bell' ,
                'ea-search-clock' ,
                'ea-search-lock' ,
                'ea-search-minus-1' ,
                'ea-search-ok' ,
                'ea-search-plus' ,
                'ea-search-plus-1' ,
                'ea-search-remove' ,


            );

            $output = '<input type="hidden" name="'.$param_name.'" class="wpb_vc_param_value '.$param_name.' '.$type.' '.$class.'" value="'.$value.'" id="trace"/>';
            $output .= '<div class="icon-preview"><i class="'.$value.'"></i></div>';
            $output .='<div id="icon-dropdown" >';
            $output .= '<ul class="icon-list">';
            $n = 1;
            foreach($icons as $icon)
            {
                $selected = ($icon == $value) ? 'class="selected"' : '';
                $id = 'erana-'.$n;
                $output .= '<li '.$selected.' data-icon="'.$icon.'"><i class="'.$icon.'"></i><label class="icon">'.$icon.'</label></li>';
                $n++;
            }
            $output .='</ul>';
            $output .='</div>';

            $output .= '<script type="text/javascript">
					jQuery(document).ready(function()
					{
                        jQuery("#icon-dropdown li").click(function() 
                        {
                            jQuery(this).attr("class","selected").siblings().removeAttr("class");
                            var icon = jQuery(this).attr("data-icon");
                            jQuery("#trace").val(icon);
                            jQuery(".icon-preview").html("<i class=\'"+icon+"\'></i>");
                        });
					});
			</script>';

            return $output;
        }
    }
}

new ERANA_ICONS_FOR_VC();