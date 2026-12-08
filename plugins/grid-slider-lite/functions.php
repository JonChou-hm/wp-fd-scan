<?php
if (!defined('ABSPATH')) {
    exit();
}
$images_settings = get_option('gridslider_images_settings', 'yes');
if ($images_settings === 'yes') {
    add_image_size('grid-slider-large', 600, 600, true);
    add_image_size('grid-slider-medium', 600, 300, true);
    add_image_size('grid-slider-small', 300, 300, true);
}

// Add Pages admin
function cyt_register_grid_slider_menu_page() {	
	$grid_roles = get_option('grid_roles', false);
	if($grid_roles){ $capabilities  = 'edit_posts'; } else { $capabilities  = 'manage_options'; }		
  // add_menu_page( $page_title, $menu_title, $capability, $menu_slug, $function, $icon_url, $grid );
  add_menu_page( 'Grid Slides', 'Grid Slides', $capabilities, 'cyt_create_main_grid_slides', 'cyt_create_main_grid_slides', 'dashicons-grid-view', 90 );
}
add_action( 'admin_menu', 'cyt_register_grid_slider_menu_page' );

function cyt_register_grid_slider_submenu_page() {
    //add_submenu_page('edit.php?post_type=grid-pro', 'Shortcodes Generator', 'Shortcodes Generator', 'edit_posts', 'shortcodes-generator', 'grid_slider_shortcodes_generator');
    add_submenu_page('cyt_create_main_grid_slides', 'Global Settings', 'Global Settings', 'manage_options', 'grid-settings', 'cyt_grid_settings');
}
add_action('admin_menu', 'cyt_register_grid_slider_submenu_page');

// Function to load the styles
function cyt_grid_slider_styles() {
    global $pagenow;
    $currentScreen = get_current_screen();
    $var = $currentScreen->id;
    if ( ($var === 'toplevel_page_cyt_create_main_grid_slides') || ($var === 'grid-slides_page_grid-settings') ) {
        // register
		wp_register_style('grid_slider_meta_box_styles', plugin_dir_url(__FILE__) . 'admin/css/grid-slider-admin.css', false, false);        
		wp_register_style('grid_pro_styles', plugin_dir_url(__FILE__) . 'shortcodes/css/grid-slide-style.css', false, false);
		wp_register_style('css_drids', plugin_dir_url(__FILE__) . 'shortcodes/css/css-grid.css', false, false);
		// enqueues        
        wp_enqueue_style('wp-color-picker');
        wp_enqueue_style('grid_slider_meta_box_styles');
		wp_enqueue_style('grid_pro_styles');
		wp_enqueue_style('css_drids');
    }    
}
add_action('admin_enqueue_scripts', 'cyt_grid_slider_styles');

// Function to load the scripts jquery
function cyt_grid_slider_scripts() {
    global $pagenow;
    $currentScreen = get_current_screen();
    $var = $currentScreen->id;
    if ( ($var === 'toplevel_page_cyt_create_main_grid_slides') ) {
		// register
        wp_register_script('grid_slider_upload', plugin_dir_url(__FILE__) . 'admin/js/grid-slider-upload.js', false, false, true);
        wp_register_script('grid_slider_admin', plugin_dir_url(__FILE__) . 'admin/js/grid-slider-admin.js', false, false, true);
		wp_register_script('grid_slider_edit_mode', plugin_dir_url(__FILE__) . 'admin/js/grid-slider-edit-mode.js', false, false, true);
		// enqueues
        wp_enqueue_media();
        wp_enqueue_script('thickbox');
        wp_enqueue_script('jquery');        
        wp_enqueue_script('wp-color-picker');
        wp_enqueue_script('grid_slider_upload');
        wp_enqueue_script('grid_slider_admin');
		wp_enqueue_script('grid_slider_edit_mode');
		wp_enqueue_script('jquery-ui-tabs');		
    }  
    if ($var === 'grid-slides_page_grid-settings') {
		// register
        wp_register_script('grid_slider_admin', plugin_dir_url(__FILE__) . 'admin/js/grid-slider-admin.js', false, false, true);
        // enqueues
		wp_enqueue_script('jquery');
        wp_enqueue_script('jquery-ui-core');
        wp_enqueue_script('jquery-ui-tabs');
        wp_enqueue_script('grid_slider_admin');
        wp_enqueue_script('wp-color-picker');
        wp_enqueue_script('jquery-ui-sortable');
    }
}
add_action('admin_enqueue_scripts', 'cyt_grid_slider_scripts');

// Function to activate translation
function cyt_grid_slider_textdomain() {
    load_plugin_textdomain(GRID_TEXT_DOMAIN, FALSE, basename(dirname(__FILE__)) . '/languages/');
}
add_action('plugins_loaded', 'cyt_grid_slider_textdomain');

// Register settings for Grid Slide
function cyt_grid_slider_codes() {
    register_setting('grid_slider_slide', 'grid_slider_slide_item');
}
add_action('admin_init', 'cyt_grid_slider_codes');

// Register genearl settings
function cyt_grid_slider_register_mysettings() {
    register_setting('grid_slider_settings_group', 'gridslider_images_settings');
    register_setting('grid_slider_settings_group', 'grid_roles');    
}
add_action('admin_init', 'cyt_grid_slider_register_mysettings');

function cyt_grid_slider_register_usersettings() {
    register_setting('grid_slider_usersettings_group', 'gridslider_layout_type');	
}
add_action('admin_init', 'cyt_grid_slider_register_usersettings');