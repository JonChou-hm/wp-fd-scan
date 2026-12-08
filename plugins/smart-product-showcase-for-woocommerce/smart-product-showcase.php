<?php
	/*
		Plugin Name: Smart Product Showcase for WooCommerce
		Plugin URI: https://pickelements.com/smartproductshowcase/
		Description: Smart Product Showcase for WooCommerce is a fully responsive WordPress plugin designed to showcase WooCommerce products in various creative styles, including grids, sliders, and filterable layouts.
		Version: 1.0.3
		Author: Pickelements
		Author URI: https://pickelements.com
		License: GPLv2
		Text Domain: smart-product-showcase
		Domain Path: /languages
	*/

	// Prevent direct access to this file
	if (!defined('ABSPATH')) {
	    exit;
	}

	// Define plugin constants
	define('PIC_SMARTWOO_PLUGIN_PATH', plugin_dir_url(__FILE__));
	define('PIC_SMARTWOO_PLUGIN_DIR', plugin_dir_path(__FILE__));

	// Allow shortcodes in text widgets
	add_filter('widget_text', 'do_shortcode');

	/**
	 * Enqueue frontend scripts and styles
	 */
	function pic_smartwoo_init_scripts() {
	    wp_enqueue_style('pic-smartwoo-owl-css', PIC_SMARTWOO_PLUGIN_PATH . 'public/css/owl.carousel.min.css');
	   	wp_enqueue_style('pic-smartwoo-font-admin', PIC_SMARTWOO_PLUGIN_PATH . 'public/css/font-awesome.css');
	    wp_enqueue_style('pic-smartwoo-public-css', PIC_SMARTWOO_PLUGIN_PATH . 'public/css/pic-smartwoo-public.css');
	    wp_enqueue_script('jquery');
	    wp_enqueue_script('pic-smartwoo-isotope', PIC_SMARTWOO_PLUGIN_PATH . 'public/js/isotope.pkgd.min.js', array('jquery'), '1.0.0', true);
	    wp_enqueue_script('pic-smartwoo-owl', PIC_SMARTWOO_PLUGIN_PATH . 'public/js/owl.carousel.js', array('jquery'), '1.9.0', true);
	    wp_enqueue_script('pic-smartwoo-public-js', PIC_SMARTWOO_PLUGIN_PATH . 'public/js/pic-smartwoo-public.js', array('jquery'), '1.0.0', true);
	}
	add_action('wp_enqueue_scripts', 'pic_smartwoo_init_scripts');

	/**
	 * Enqueue admin scripts and styles
	 */
	function pic_smartwoo_admin_enqueue_scripts() {
	    global $post_type;

	    if (is_admin() && $post_type === 'smartproductshowcase') {
	        wp_enqueue_style('pic-smartwoo-admin-css', PIC_SMARTWOO_PLUGIN_PATH . 'admin/css/smart-product-showcase-admin.css');
	        wp_enqueue_script('pic-smartwoo-admin-js', PIC_SMARTWOO_PLUGIN_PATH . 'admin/js/smart-product-showcase-admin.js', array('jquery'), '1.0.0', true);
	        wp_enqueue_style('wp-color-picker');
	        wp_enqueue_script('pic_smartwoo_color_picker', PIC_SMARTWOO_PLUGIN_PATH . 'admin/js/color-picker.js', array('wp-color-picker'), false, true);
	    }
	}
	add_action('admin_enqueue_scripts', 'pic_smartwoo_admin_enqueue_scripts');

	/**
	 * Load plugin text domain for translations
	 */
	function pic_smartwoo_load_textdomain() {
	    load_plugin_textdomain('smart-product-showcase', false, dirname(plugin_basename(__FILE__)) . '/languages/');
	}
	add_action('plugins_loaded', 'pic_smartwoo_load_textdomain');

	/**
	 * Register custom post type for Post Slider
	 */
	require_once PIC_SMARTWOO_PLUGIN_DIR . 'includes/shortcode/pic-smartwoo-shortcode.php';

	/**
	 * Include metaboxes for custom fields
	 */
	require_once PIC_SMARTWOO_PLUGIN_DIR . 'includes/meta-boxes/pic-smartwoo-metaboxes.php';

	/**
	 * Register custom post type for Post Slider
	 */
	require_once PIC_SMARTWOO_PLUGIN_DIR . 'includes/post-types/pic-smartwoo-post-types.php';

	/**
	 * Check WooCommerce activation and show a notification to install if not activated.
	 */
	function pic_smartwoo_check_woocommerce_activation() {
	    // Check if WooCommerce is installed and active
	    if (!is_plugin_active('woocommerce/woocommerce.php')) {
	        // Add an admin notice to prompt installation
	        add_action('admin_notices', 'pic_smartwoo_admin_notice_missing_woocommerce');
	        
	        // Optionally, deactivate this plugin if WooCommerce is not active
	        deactivate_plugins(plugin_basename(__FILE__));
	    }
	}
	add_action('admin_init', 'pic_smartwoo_check_woocommerce_activation');

	/**
	 * Admin notice for missing WooCommerce.
	 */
	function pic_smartwoo_admin_notice_missing_woocommerce() {
	    ?>
	    <div class="notice notice-warning is-dismissible">
	        <p>
	            <?php 
	            _e(
	                'The "SmartWoo" plugin requires WooCommerce to be installed and activated. Please install and activate WooCommerce.', 
	                'smart-product-showcase'
	            ); 
	            ?>
	        </p>
	        <p>
	            <a href="<?php echo esc_url(admin_url('plugin-install.php?s=woocommerce&tab=search&type=term')); ?>" class="button-primary">
	                <?php _e('Install WooCommerce', 'smart-product-showcase'); ?>
	            </a>
	        </p>
	    </div>
	    <?php
	}

	/**
	 * Register Elementor Widget for Smart Product Showcase.
	 *
	 * @param \Elementor\Widgets_Manager $widgets_manager Elementor widgets manager.
	 */
	function register_pic_smartwoo_elementor_widget($widgets_manager) {
	    // Notice if Elementor is not active
	    if (!did_action('elementor/loaded')) {
	        return;
	    }

	    require_once PIC_SMARTWOO_PLUGIN_DIR . 'widgets/pic-smart-wooshowcase-widget.php';
	    $widgets_manager->register(new \Elementor_PicsmartwooProduct_Widget());
	}
	add_action('elementor/widgets/register', 'register_pic_smartwoo_elementor_widget');