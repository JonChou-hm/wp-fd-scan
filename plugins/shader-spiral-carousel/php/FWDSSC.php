<?php
/**
 * Main class.
 *
 * @package fwdssc
 * @since fwdssc 1.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) exit;

class FWDSSC{
	
	const MIN_WP_VER =  "3.5.0";
	const CAPABILITY = "edit_fwdssc";
	const VERSION = '1.0';

	public static $INIT = false;

	private $_msg;
	private $data;
	private $_dir_url;
	private static $_instances_count = 0;
	private $_preset_name;
	private	$_gallery_name;
	private $_is_woocommerce;
	private static $_shortcode_calls = 0;


	// Caption allowed tags used for wp_kses.
	private $allowed_tags = [
		'p'      => ['class' => []], 
		'strong' => [], 
		'em'     => [], 
		'br'     => [], 
		'span'   => ['class' => []], 
		'a'      => ['href' => [], 'title' => []], 
		'img'    => ['src' => [], 'alt' => [], 'width' => [], 'height' => [], 'class' => []] 
	];


	/**
	 * Initialize.
	 */
    public function init(){
		
    	$this->_dir_url = plugin_dir_url(dirname(__FILE__));
	
    	// Set data.
    	$this->data = new FWDSSCData();
    	$this->data->init();


		// Set hooks.
    	add_action("admin_menu", array($this, "fwdssc_add_plugin_menu"));
		add_action('admin_enqueue_scripts', array($this, "fwdssc_enqueue_admin_files"));
		add_action("wp_enqueue_scripts", array($this, "fwdssc_enque_front"));


		// Shortcode.
		add_shortcode("fwdssc", array($this, "fwdssc_shortcode"));


		// CSS Ajax calls.
		add_action('wp_ajax_nopriv_fwdssc_update_presets', array($this, "fwdssc_update_presets"));
		add_action('wp_ajax_fwdssc_update_presets', array($this, "fwdssc_update_presets"));

		add_action('wp_ajax_nopriv_fwdssc_update_galleries', array($this, "fwdssc_update_galleries"));
		add_action('wp_ajax_fwdssc_update_galleries', array($this, "fwdssc_update_galleries"));

		// Make plugin available for translation.
		load_textdomain(
			'shader-spiral-carousel',
			plugin_dir_path( __FILE__ ) . 'languages/fwdssc-' . get_locale() . '.mo'
		);

		// WooComerce.
		add_action('wp', array($this, 'fwdssc_check_current_post'));
    }

	/**
	 * Woocomerce logic.
	 */

	// Get the shortcode id if found in the current product.
	public function fwdssc_check_current_post() {
		
		if (is_single() && 'product' === get_post_type()){
			
			global $post;
			$gallery_name = $post->ID;
			$product = wc_get_product($gallery_name);

			if ($product) {
				$pattern = '/\[fwdssc\s+preset_name="([^"]+)"\s+gallery_name="([^"]+)"\]/';
				$product_description = $product->get_description();
			
				$this->_is_woocommerce = true;
			
				if (preg_match($pattern, $product_description, $matches)) {
					
					$this->_preset_name = $matches[1];
					$this->_gallery_name = $matches[2];

					// Add hooks.
					add_action('woocommerce_before_single_product_summary', array($this, 'fwdssc_remove_default_gallery'), 20);
					add_filter('woocommerce_single_product_image_thumbnail_html', array($this, 'fwdssc_replace_woocommerce_gallery'), 10, 19);
					add_filter('woocommerce_single_product_image_gallery_classes', array($this, 'fwdssc_add_custom_class'), 21 );
				}
			}
		}
	}

	// Remove default gallery.
	public function fwdssc_remove_default_gallery() {
		remove_action('woocommerce_before_single_product_summary', 'woocommerce_show_product_images', 20);
	}

	// Replace default gallery with the shortcode.
	public function fwdssc_replace_woocommerce_gallery() {
		$gallery = do_shortcode('[fwdssc preset_name="' . $this->_preset_name . '" gallery_name="' . $this->_gallery_name . '"]');
		return $gallery;
	}

	// Add custom class to the gallery.
	public function fwdssc_add_custom_class($classes ){
		$className = NULL;

		// Check presets.
		$modelFound = NULL;
	
		foreach ($this->data->presets_ar as $set){
		
    		if($set["name"] == $this->_preset_name){
    		 	$modelFound = $set;
    		}
    	}
		
		// Ensure $classes is a string before appending
		if(is_array($classes) && $modelFound) {
			$classes[] = $modelFound['woo_commerce_display_type']; // Add the class to the array
		}
		
		return $classes;
	}


	/**
	 * Set actions link.
	 */
	public static function fwdssc_set_action_links($links){
		$settings_link = "<a href='" . get_admin_url(null, "admin.php?page=fwdssc-menu-presets-manager") . "'>" . esc_html__('Settings', 'shader-spiral-carousel') . "</a>";
   		array_unshift($links, $settings_link);
   		
   		return $links;
	}


	/**
	 * Set custom shortcode metabox.
	 */
	public function fwdssc_set_custom_meta_box($post){
		
		// Add and escape required js vars.
		$galleries_ar = $this->data->galleries_ar;
		
		// Presets.
		$presetsNamesAr = array();
		foreach ($this->data->presets_ar as $setting){
    		$el = array(
				"id" => $setting["name"]
		   	);
    		array_push($presetsNamesAr, $el);
    	}
    	
    	// Galleries.
		$mainGalleriesNamesAr = array();
		if(isset($this->data->galleries_ar)){
			foreach ($this->data->galleries_ar as $gallery){
	    		$el = array(
					"id" => $gallery["name"]
			   	);
	    				   
	    		array_push($mainGalleriesNamesAr, $el);
	    	}
		}

		// Output JSON objects directly (no wrapping quotes) to prevent caption mutation on repeated saves
		$vars = 'let fwdsscPresetsAr = ' . wp_json_encode($presetsNamesAr) . ';';
		$vars .= 'let fwdsscGalleriesNamesAr = ' . wp_json_encode($mainGalleriesNamesAr) . ';';
		$vars .= 'let fwdsscGalleries_ar = ' . wp_json_encode($galleries_ar) . ';';
		wp_add_inline_script('fwdssc-shortcode', $vars);

    	include_once "fwdssc_meta_box.php";
	}


	/**
	 * Add backend files.
	 */
    public function fwdssc_enqueue_admin_files($hook){
	
    	// Gallery manager.
    	if($hook == 'shader-spiral-carousel_page_fwdssc-menu-galleries-manager'){

			wp_enqueue_style("font", esc_url_raw('https://fonts.googleapis.com/css2?family=Roboto:ital,wght@0,300;0,400;0,500;0,700;0,900;1,300;1,400;1,500;1,700;1,900&display=swap'), array(), FWDSSC::VERSION);
			
			wp_enqueue_script("fwdsscEventDispatcher", esc_url_raw($this->_dir_url) . "js/FWDSSCEventDispather.js", array(), FWDSSC::VERSION, false);
			wp_enqueue_script("fwdsscUtils", esc_url_raw($this->_dir_url) . "js/FWDSSCUtils.js", array(), FWDSSC::VERSION, false);
			wp_enqueue_style("fwdssc-dialog", esc_url_raw($this->_dir_url) . "css/fwdssc-dialog.css", array(), '1.0', false);
			wp_enqueue_style("fwdssc-gallery", esc_url_raw($this->_dir_url) . "css/fwdssc_gallery.css", array(), '5.65.15', false);
			wp_enqueue_style("fwdssc-tooltip", esc_url_raw($this->_dir_url) . "css/fwdssc_tooltip.css", array(), '1.0', false);
			wp_enqueue_style("fwdssc-header", esc_url_raw($this->_dir_url) . "css/fwdssc_header.css", array(), '1.0', false);

			wp_enqueue_script("fwdssc-message", esc_url_raw($this->_dir_url) . "js/FWDSSCMessage.js", array(), '1.0', false);
			wp_enqueue_script("fwdssc-tooltip", esc_url_raw($this->_dir_url) . "js/FWDSSCTooltip.js", array(), '1.0', false);
			wp_enqueue_script("fwdssc-dialog", esc_url_raw($this->_dir_url) . "js/FWDSSCDialog.js", array(), '1.0', false);
    		wp_enqueue_script("fwdssc-gallery", esc_url_raw($this->_dir_url) . "js/fwdssc_gallery.js", array(), FWDSSC::VERSION, false);
			wp_enqueue_media();
			wp_enqueue_script('wp-tinymce');
			wp_enqueue_editor();
			wp_enqueue_script("jquery-ui-sortable");

			// Add and escape required js vars.
			// Pass JSON directly (avoid double encoding that produced stray \n artifacts in captions)
			$vars = 'let fwdsscGalleriesAr = ' . wp_json_encode($this->data->galleries_ar) . ';';
			$vars .= 'let ajaxURL = "' . esc_html(admin_url('admin-ajax.php')) . '";';
    		$vars .= 'let fwdsscNonce = "' . esc_js(wp_create_nonce("pap-ajax")) . '";';
			$vars .= 'let fwdsscGenericImagePath = "' . esc_url($this->_dir_url . 'content/images/generic.png') . '";';
			$vars .= 'let fwdsscGalleriesManager__ = "' . esc_html__('Galleries Manager', 'shader-spiral-carousel') . '";';
			$vars .= 'let fwdsscGalleryUpdate__ = "' . esc_html__('Galleries update successful', 'shader-spiral-carousel') . '";';
			$vars .= 'let fwdsscChooseMedia__ = "' . esc_html__('Choose Media', 'shader-spiral-carousel') . '";';
			$vars .= 'let fwdsscChooseImage__ = "' . esc_html__('Choose Image', 'shader-spiral-carousel') . '";';
			$vars .= 'let fwdsscOk__ = "' . esc_html__('OK', 'shader-spiral-carousel') . '";';
			$vars .= 'let fwdsscAdd__ = "' . esc_html__('Add', 'shader-spiral-carousel') . '";';
			$vars .= 'let fwdsscCancel__ = "' . esc_html__('Cancel', 'shader-spiral-carousel') . '";';
			$vars .= 'let fwdsscEditGallery__ = "' . esc_html__('Edit Gallery', 'shader-spiral-carousel') . '";';
			$vars .= 'let fwdsscDeleteItem__ = "' . esc_html__('Delete Item', 'shader-spiral-carousel') . '";';
			$vars .= 'let fwdsscEditItem__ = "' . esc_html__('Edit Item', 'shader-spiral-carousel') . '";';
			$vars .= 'let fwdsscDeleteGallery__ = "' . esc_html__('Delete Gallery', 'shader-spiral-carousel') . '";';
			$vars .= 'let fwdsscGalleryItems__ = "' . esc_html__('Edit Gallery Items', 'shader-spiral-carousel') . '";';
			$vars .= 'let fwdsscValidWholeNumber__ = "' . esc_html__('Please enter valid whole number.', 'shader-spiral-carousel') . '";';
			$vars .= 'let fwdsscValidString__ = "' . esc_html__('Please enter valid string.', 'shader-spiral-carousel') . '";';
			$vars .= 'let fwdsscValidFloatOrWholeNumber__ = "' . esc_html__('Please enter valid float number.', 'shader-spiral-carousel') . '";';
			$vars .= 'let fwdsscValidFloatNumber__ = "' . esc_html__('Please enter valid whole or float number.', 'shader-spiral-carousel') . '";';
			$vars .= 'let fwdsscValidLength__ = "' . esc_html__('The length must be between', 'shader-spiral-carousel') . '";';
			$vars .= 'let fwdsscAnd__ = "' . esc_html__('and', 'shader-spiral-carousel') . '";';
			$vars .= 'let fwdsscDuplicateGalleryName__ = "' . esc_html__('The gallery name must be unique.', 'shader-spiral-carousel') . '";';
			$vars .= 'let fwdsscDuplicateItemName__ = "' . esc_html__('The item name must be unique.', 'shader-spiral-carousel') . '";';
			$vars .= 'let fwdsscItems__ = "' . esc_html__('Items', 'shader-spiral-carousel') . '";';
			$vars .= 'let fwdsscAvailableGalleries__ = "' . esc_html__(' galleries are available.', 'shader-spiral-carousel') . '";';
			$vars .= 'let fwdsscNoAvailableGalleries__ = "' . esc_html__('No galleries are available.', 'shader-spiral-carousel') . '";';
			$vars .= 'let fwdsscAvailableItems__ = "' . esc_html__(' items are available.', 'shader-spiral-carousel') . '";';
			$vars .= 'let fwdsscInit = ' . ( FWDSSC::$INIT ? 'true' : 'false' ) . ';';
			$vars .= 'let fwdsscNoAvailableItems__ = "' . esc_html__('No items are available.', 'shader-spiral-carousel') . '";';
			
			wp_add_inline_script('fwdssc-gallery', $vars);

	    
		// Presets Manager.
    	}else if($hook == 'toplevel_page_fwdssc-menu-presets-manager'){

			wp_enqueue_style("font", esc_url_raw('https://fonts.googleapis.com/css2?family=Roboto:ital,wght@0,300;0,400;0,500;0,700;0,900;1,300;1,400;1,500;1,700;1,900&display=swap'), array(), FWDSSC::VERSION, false);
			wp_enqueue_style("fwdssc-presets", esc_url_raw($this->_dir_url) . "css/fwdssc_presets.css", array(), '5.65.15', false);
			wp_enqueue_style("fwdssc-dialog", esc_url_raw($this->_dir_url) . "css/fwdssc-dialog.css", array(), '1.0', false);
			wp_enqueue_style("fwdssc-tooltip", esc_url_raw($this->_dir_url) . "css/fwdssc_tooltip.css", array(), '1.0', false);
			wp_enqueue_style("fwdssc-header", esc_url_raw($this->_dir_url) . "css/fwdssc_header.css", array(), '1.0', false);
			wp_enqueue_style("fwdssc-dialog", esc_url_raw($this->_dir_url) . "css/fwdssc-dialog.css", array(), '1.0', false);
			wp_enqueue_style("spectrum", esc_url_raw($this->_dir_url) . "css/spectrum.css", array(), FWDSSC::VERSION, false);
			
			wp_enqueue_script("fwdsscEventDispatcher", esc_url_raw($this->_dir_url) . "js/FWDSSCEventDispather.js", array(), FWDSSC::VERSION, false);
			wp_enqueue_script("fwdsscUtils", esc_url_raw($this->_dir_url) . "js/FWDSSCUtils.js", array(), FWDSSC::VERSION, false);
			wp_enqueue_script("spectrum", esc_url_raw($this->_dir_url) . "js/spectrum.js", array(), FWDSSC::VERSION, false);
			wp_enqueue_script("fwdssc-dialog", esc_url_raw($this->_dir_url) . "js/FWDSSCDialog.js", array(), '1.0', false);
			wp_enqueue_script("fwdssc-tabs-manager", esc_url_raw($this->_dir_url) . "js/FWDSSCTabManager.js", array(), '1.0', false);
			wp_enqueue_script("fwdssc-tooltip", esc_url_raw($this->_dir_url) . "js/FWDSSCTooltip.js", array(), '1.0', false);
			wp_enqueue_script("fwdssc-message", esc_url_raw($this->_dir_url) . "js/FWDSSCMessage.js", array(), '1.0', false);
			wp_enqueue_script("fwdssc-presets", esc_url_raw($this->_dir_url) . "js/fwdssc_presets.js", array(), '1.0', false);
			
			wp_enqueue_media();

			// Add and escape required js vars.
			// Pass default presets as native JSON object
			$vars = 'let fwdsscDefaultPresetsAr = ' . wp_json_encode($this->data->default_presets_ar) . ';';
			$vars .= 'let fwdsscPresetsAr = ' . wp_json_encode($this->data->presets_ar) . ';';
			$vars .= 'let ajaxURL = "' . esc_html(admin_url('admin-ajax.php')) . '";';
    		$vars .= 'let fwdsscNonce = "' .  esc_js(wp_create_nonce("pap-ajax")) . '";';
			$vars .= 'let fwdsscPresetUpdate__ = "' . esc_html__('Preset update successful', 'shader-spiral-carousel') . '";';
			$vars .= 'let fwdsscValidWholeNumber__ = "' . esc_html__('Please enter valid whole number.', 'shader-spiral-carousel') . '";';
			$vars .= 'let fwdsscValidString__ = "' . esc_html__('Please enter valid string.', 'shader-spiral-carousel') . '";';
			$vars .= 'let fwdsscValidFloatOrWholeNumber__ = "' . esc_html__('Please enter valid float number.', 'shader-spiral-carousel') . '";';
			$vars .= 'let fwdsscValidFloatNumber__ = "' . esc_html__('Please enter valid whole or float number.', 'shader-spiral-carousel') . '";';
			$vars .= 'let fwdsscValidLength__ = "' . esc_html__('The length must be between', 'shader-spiral-carousel') . '";';
			$vars .= 'let fwdsscChooseMedia__ = "' . esc_html__('Choose Media', 'shader-spiral-carousel') . '";';
			$vars .= 'let fwdsscChooseImage__ = "' . esc_html__('Choose Image', 'shader-spiral-carousel') . '";';
			$vars .= 'let fwdsscAnd__ = "' . esc_html__('and', 'shader-spiral-carousel') . '";';
			$vars .= 'let fwdsscOk__ = "' . esc_html__('OK', 'shader-spiral-carousel') . '";';
			$vars .= 'let fwdsscAdd__ = "' . esc_html__('Add', 'shader-spiral-carousel') . '";';
			$vars .= 'let fwdsscCancel__ = "' . esc_html__('Cancel', 'shader-spiral-carousel') . '";';
			$vars .= 'let fwdsscChoose__ = "' . esc_html__('Choose', 'shader-spiral-carousel') . '";';
			
			wp_add_inline_script('fwdssc-presets', $vars);
	     
	    
		// CSS editor.
    	}else if ( $hook === 'shader-spiral-carousel_page_fwdssc-menu-css-editor' ) {

			// Google font
			wp_enqueue_style(
				'fwdssc-font',
				'https://fonts.googleapis.com/css2?family=Roboto:ital,wght@0,300;0,400;0,500;0,700;0,900;1,300;1,400;1,500;1,700;1,900&display=swap',
				array(),
				FWDSSC::VERSION
			);

			// Ask WP to load the built-in CodeMirror for CSS
			// (returns settings array you can pass to JS if you want)
			$editor_settings = wp_enqueue_code_editor( array(
				'type'       => 'text/css',
				'codemirror' => array(
					'lineNumbers'   => true,
					'matchBrackets' => true,
				),
			) );

			// These are registered as dependencies of 'code-editor', but enqueuing is harmless/safe:
			wp_enqueue_script( 'wp-codemirror' );
			wp_enqueue_style( 'wp-codemirror' );

			// Your plugin styles
			wp_enqueue_style( 'fwdssc-dialog', $this->_dir_url . 'css/fwdssc-dialog.css', array(), '1.0', false );
			wp_enqueue_style( 'fwdssc-header', $this->_dir_url . 'css/fwdssc_header.css', array(), '1.0', false );
			wp_enqueue_style( 'fwdssc-css-editor', $this->_dir_url . 'css/fwdssc_css_editor.css', array(), FWDSSC::VERSION, false );

			// Your plugin scripts
			wp_enqueue_script( 'fwdssc-message', $this->_dir_url . 'js/FWDSSCMessage.js', array( 'jquery' ), '1.0', true );
			// Make the CSS editor depend on 'code-editor' so CM is ready before your init code runs.
			wp_enqueue_script( 'fwdssc-css-editor', $this->_dir_url . 'js/fwdssc_css_editor.js', array( 'jquery', 'code-editor' ), FWDSSC::VERSION, true );
			wp_enqueue_script( 'shader-spiral-carousel', $this->_dir_url . 'js/FWDSSC.js', array( 'jquery' ), FWDSSC::VERSION, true );

			// Pass variables to JS (keep your original global variable names to avoid changing JS)
			$vars  = 'let ajaxURL = ' . wp_json_encode( admin_url( 'admin-ajax.php' ) ) . ';';
			// NOTE: Use a single, consistent nonce action string across your AJAX handlers.
			$vars .= 'let fwdsscNonce = ' . wp_json_encode( wp_create_nonce( 'pap-ajax' ) ) . ';';
			$vars .= 'let fwdsscCSSUpdate__ = ' . wp_json_encode( esc_html__( 'CSS file update successful', 'shader-spiral-carousel' ) ) . ';';

			// If you want to use WP's suggested settings in JS: expose them too (optional)
			if ( $editor_settings ) {
				$vars .= 'window.fwdsscEditorSettings = ' . wp_json_encode( $editor_settings ) . ';';
			}

			wp_add_inline_script( 'fwdssc-css-editor', $vars, 'before' );
		
		// Shortcode.
    	}else if($hook == 'post.php' || $hook == 'post-new.php'){
     		wp_enqueue_style("fwdssc-schortcode", esc_url_raw($this->_dir_url) . "css/fwdssc_shortcode.css", array(), FWDSSC::VERSION, false);
			wp_enqueue_script("fwdssc-shortcode", esc_url_raw($this->_dir_url) . "js/fwdssc_shortcode.js", array(), FWDSSC::VERSION, true);
    	}
	}


	/**
	 * Add plugin menu.
	 */
    public function fwdssc_add_plugin_menu(){

    	// Add menus.
        add_menu_page("Grid Title", "Shader Spiral Carousel", fwdssc::CAPABILITY, "fwdssc-menu-presets-manager", array($this, "fwdssc_set_presets"), esc_url_raw($this->_dir_url) . "content/icons/menu-icon.png");
       	add_submenu_page("fwdssc-menu-presets-manager", __('Presets Manager', 'shader-spiral-carousel'), __('Presets Manager', 'shader-spiral-carousel'), fwdssc::CAPABILITY, "fwdssc-menu-presets-manager");
       	add_submenu_page("fwdssc-menu-presets-manager", __('Galleries Manager', 'shader-spiral-carousel'), __('Galleries Manager', 'shader-spiral-carousel'), fwdssc::CAPABILITY, "fwdssc-menu-galleries-manager", array($this, "fwdssc_set_galleries_manager")); 	
       	
		// Add meta boxes.
       	$post_type_screens = array("post", "page");
       	$args = array(
	       'public'   => true,
	       '_builtin' => false,
	    );

       	$custom_post_types = get_post_types($args);
       	foreach ($custom_post_types as $screen){
       		$post_type_screens[] = $screen;
       	}

    	foreach ($post_type_screens as $screen){
       		add_meta_box("fwdssc-shortcode-generator", "Shader Spiral Carousel",  array($this, "fwdssc_set_custom_meta_box"), $screen, "side", "default");
    	}
    }


	/**
	 * Set general settings.
	 */
    public function fwdssc_set_presets(){

		$fwdsscIconPath =  esc_url_raw($this->_dir_url . "content/icons/");
		$fwdsscImagePath =  esc_url_raw($this->_dir_url . "content/images/");

		include 'fwdssc_header.php';
		include 'fwdssc_presets.php';
    }

	public function fwdssc_update_presets() {
		check_ajax_referer( 'pap-ajax', 'security' );

		// Retrieve raw JSON safely (avoid FILTER_UNSAFE_RAW); sanitize early.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Raw JSON is validated below
		$raw = isset( $_POST['content'] ) ? wp_unslash( $_POST['content'] ) : '';
		if ( $raw === '' || ! is_string( $raw ) ) {
			wp_send_json_error( array( 'message' => 'Missing content.' ), 400 );
		}
		// Basic length guard (512KB)
		if ( strlen( $raw ) > 524288 ) {
			wp_send_json_error( array( 'message' => 'Payload too large.' ), 413 );
		}
		$content = json_decode( $raw, true );

		if ( json_last_error() !== JSON_ERROR_NONE || ! is_array( $content ) ) {
			wp_send_json_error( array( 'message' => 'Invalid JSON payload.' ), 400 );
		}

		// Sanitize input per key (you already had this; kept as-is, with minor hardening)
        foreach ( $content as $key => $value ) {
            $content[ $key ]['rlShareButtons']          = sanitize_text_field( $this->fwdssc_clean_name( $content[ $key ]['rlShareButtons'] ?? '' ) );
            $content[ $key ]['rlShareText']             = sanitize_text_field( $this->fwdssc_clean_name( $content[ $key ]['rlShareText'] ?? '' ) );
            $content[ $key ]['rlVideoAutoPlayText']     = sanitize_text_field( $this->fwdssc_clean_name( $content[ $key ]['rlVideoAutoPlayText'] ?? '' ) );

            $content[ $key ]['rlLogoPath']              = esc_url_raw( $content[ $key ]['rlLogoPath'] ?? '' );
            $content[ $key ]['logoPath']                = esc_url_raw( $content[ $key ]['logoPath'] ?? '' );
            $content[ $key ]['rlLogoLink']              = esc_url_raw( $content[ $key ]['rlLogoLink'] ?? '' );

            $content[ $key ]['rlSkipToVideoText']       = sanitize_text_field( $this->fwdssc_clean_name( $content[ $key ]['rlSkipToVideoText'] ?? '' ) );
            $content[ $key ]['rlSkipToVideoButtonText'] = sanitize_text_field( $this->fwdssc_clean_name( $content[ $key ]['rlSkipToVideoButtonText'] ?? '' ) );

            // Numeric validation for width/height
            if (isset($content[$key]['rlDefaultItemWidth'])) {
                $content[$key]['rlDefaultItemWidth'] = is_numeric($content[$key]['rlDefaultItemWidth']) ? absint($content[$key]['rlDefaultItemWidth']) : 0;
            }
            if (isset($content[$key]['rlDefaultItemHeight'])) {
                $content[$key]['rlDefaultItemHeight'] = is_numeric($content[$key]['rlDefaultItemHeight']) ? absint($content[$key]['rlDefaultItemHeight']) : 0;
            }
            // Boolean and enum whitelisting
            $bool_keys = ['rlShowLogo','rlShowThumbnails','rlShowSlideShowButton','rlShowCloseButton','rlShowFullscreenButton','rlShowZoomButton','rlShowCounter','rlShowNextAndPrevBtns','rlUseKeyboard','rlUseDoubleClick','rlShowDefaultControllerForVimeo','rlShowScrubberWhenControllerIsHidden','rlShowRewindButton','rlShowVolumeButton','rlShowChromecastButton','rlShowPlaybackRateButton','rlShowQualityButton','rlShowFullScreenButton','rlShowScrubberToolTipLabel','rlShowTime','rlMediaLazyLoading','rlUseDrag','rlUseAsModal','rlSlideShowAutoPlay','rlSlideShowAutoStop','rlUseVideo','rlFillEntireScreenWithPoster','rlVideoAutoPlay','rlNextVideoAutoPlay'];
            foreach ($bool_keys as $bk) {
                if (isset($content[$key][$bk])) {
                    $content[$key][$bk] = in_array($content[$key][$bk], ['yes','no','true','false','1','0'], true) ? $content[$key][$bk] : 'no';
                }
            }
            // Share buttons: sanitize and validate as comma-separated list
            if (isset($content[$key]['rlShareButtons'])) {
                $shareBtns = explode(',', $content[$key]['rlShareButtons']);
                $validBtns = array();
                $allowedBtns = [
                    'facebook','twitter','linkedin','tumblr','pinterest','reddit','buffer','digg','blogger','email','whatsapp'
                ];
                foreach ($shareBtns as $btn) {
                    $btn = sanitize_key(trim($btn));
                    if (in_array($btn, $allowedBtns, true)) {
                        $validBtns[] = $btn;
                    }
                }
                $content[$key]['rlShareButtons'] = implode(',', $validBtns);
            }
        }

		$this->data->presets_ar = $content;
		$this->data->set_data();

		die();
	}



	/**
	 * Set plylists.
	 */
 	public function fwdssc_set_galleries_manager(){

		$fwdsscIconPath =  esc_url_raw($this->_dir_url . "content/icons/");
		$fwdsscImagePath =  esc_url_raw($this->_dir_url . "content/images/");

		include 'fwdssc_header.php';
		include 'fwdssc_gallery.php';
 	}


	public function fwdssc_update_galleries() {
		check_ajax_referer( 'pap-ajax', 'security' );

		// Prefer filter_input to avoid PHPCS "InputNotSanitized" on $_POST.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Raw JSON is validated below
		$raw = isset( $_POST['content'] ) ? wp_unslash( $_POST['content'] ) : '';
		if ( $raw === '' || ! is_string( $raw ) ) {
			wp_send_json_error( array( 'message' => 'Missing content.' ), 400 );
		}
		if ( strlen( $raw ) > 524288 ) {
			wp_send_json_error( array( 'message' => 'Payload too large.' ), 413 );
		}
		$content = json_decode( $raw, true );

		if ( json_last_error() !== JSON_ERROR_NONE || ! is_array( $content ) ) {
			wp_send_json_error( array( 'message' => 'Invalid JSON payload.' ), 400 );
		}

		// Sanitize input.
		foreach ( $content as &$gallery ) {
			// Ensure expected structure
			if ( ! is_array( $gallery ) ) {
				$gallery = array();
			}

			// Main settings for each gallery
			$gallery['name']       = sanitize_text_field( $this->fwdssc_clean_name( $gallery['name']       ?? '' ) );
			$gallery['artworkSrc'] = esc_url_raw( $gallery['artworkSrc'] ?? '' );

			// Items array
			if ( ! isset( $gallery['itemsAr'] ) || ! is_array( $gallery['itemsAr'] ) ) {
				$gallery['itemsAr'] = array();
			}

			foreach ( $gallery['itemsAr'] as &$item ) {
				if ( ! is_array( $item ) ) {
					$item = array();
				}

				$item['name']               = sanitize_text_field( $this->fwdssc_clean_name( $item['name']               ?? '' ) );
				$item['source']             = esc_url_raw( $item['source']             ?? '' );
				$item['artworkSrc']         = esc_url_raw( $item['artworkSrc']         ?? '' );
				$item['rlLink']             = esc_url_raw( $item['rlLink']             ?? '' );
				$item['caption']            = wp_kses( $item['caption'] ?? '', $this->allowed_tags );

                $item['rlThumbnailLabel']   = sanitize_text_field( $this->fwdssc_clean_name( $item['rlThumbnailLabel']   ?? '' ) );
                $item['rlSrc']              = esc_url_raw( $item['rlSrc']              ?? '' );
                $item['rlVideoPosterSrc']   = esc_url_raw( $item['rlVideoPosterSrc']   ?? '' );
                $item['rlVastSrc']          = esc_url_raw( $item['rlVastSrc']          ?? '' );
                $item['rlSubtitleSource']   = esc_url_raw( $item['rlSubtitleSource']   ?? '' );

                // Duplicated 'name' in original—keeping it as you had it:
                $item['name']               = sanitize_text_field( $this->fwdssc_clean_name( $item['name']               ?? '' ) );

                // Note: key appears as 'rlVideoPassowrd' in your code; preserved as-is.
                $item['rlVideoPassowrd']    = sanitize_text_field( $this->fwdssc_clean_name( $item['rlVideoPassowrd']    ?? '' ) );
                $item['rlItemWidth']        = is_numeric($item['rlItemWidth'] ?? '') ? absint($item['rlItemWidth']) : 0;
                $item['rlItemHeight']       = is_numeric($item['rlItemHeight'] ?? '') ? absint($item['rlItemHeight']) : 0;
                $item['rlCaption']          = wp_kses( $item['rlCaption'] ?? '', $this->allowed_tags );

				// Refined cleanup: remove only empty or artifact paragraphs; preserve valid markup.
				if (isset($item['rlCaption'])) {
					// Strip paragraphs that contain only whitespace, &nbsp;, literal escaped \n, or actual newline characters.
					$item['rlCaption'] = preg_replace('/<p[^>]*>\s*(?:&nbsp;|\\n|\r?\n)*\s*<\/p>/i', '', $item['rlCaption']);
					// Remove paragraphs that contain only one or more solitary n characters (artifact of double-encoding).
					$item['rlCaption'] = preg_replace('/<p[^>]*>\s*n+\s*<\/p>/i', '', $item['rlCaption']);
					// Replace literal backslash-n and real newlines with a single space (inside remaining content).
					$item['rlCaption'] = preg_replace('/\\n|\r?\n/', ' ', $item['rlCaption']);
					// Collapse excessive whitespace.
					$item['rlCaption'] = preg_replace('/\s{2,}/', ' ', $item['rlCaption']);
					$item['rlCaption'] = trim($item['rlCaption']);
				}

                // Remove unwanted newlines from item title and caption
                if (isset($item['name'])) {
                    $item['name'] = preg_replace('/[\r\n]+/', ' ', $item['name']);
                }
                if (isset($item['rlCaption'])) {
                    $item['rlCaption'] = preg_replace('/[\r\n]+/', ' ', $item['rlCaption']);
                }

                // Boolean and enum whitelisting for item keys
                $item_bool_keys = ['isFeatured','isVideo','isImage','isAudio','isExternal','isPasswordProtected'];
                foreach ($item_bool_keys as $ibk) {
                    if (isset($item[$ibk])) {
                        $item[$ibk] = in_array($item[$ibk], ['yes','no','true','false','1','0'], true) ? $item[$ibk] : 'no';
                    }
                }
            }
            unset( $item );
		}
		unset( $gallery );

		$this->data->galleries_ar = $content;
		$this->data->set_data();

		die();
	}




	/**
	 * Enqueue front JS and CSS. 
	 */
	public function fwdssc_enque_front() {
		if ( is_admin() ) return;
		if ( ! is_singular() ) return;

		$post = get_queried_object();
		if ( empty( $post ) || empty( $post->ID ) ) return;

		$found   = false;
		$content = isset( $post->post_content ) ? (string) $post->post_content : '';

		// Detect shortcode in post content.
		if ( $content && ( has_shortcode( $content, 'shader-carousel' ) || strpos( $content, '[fwdssc' ) !== false ) ) {
			$found = true;
		}

		// Elementor.
		if ( ! $found ) {
			$elementor = get_post_meta( $post->ID, '_elementor_data', true );
			if ( is_string( $elementor ) && strpos( $elementor, 'shader-carousel' ) !== false ) {
				$found = true;
			}
		}

		// Other builders.
		if ( ! $found ) {
			foreach ( array( '_wpb_shortcodes_custom_css', '_et_builder_version', '_fl_builder_data', '_oxygen_vsb_components_json' ) as $k ) {
				$v = get_post_meta( $post->ID, $k, true );
				if ( is_string( $v ) && strpos( $v, 'shader-carousel' ) !== false ) { $found = true; break; }
			}
		}

		if ( ! $found ) return;

		// Global front CSS.
		wp_register_style(
			'shader-carousel-fwdssc-global',
			esc_url( trailingslashit( $this->_dir_url ) . 'css/global.css' ),
			array(),
			FWDSSC::VERSION,
			'all'
		);
		wp_enqueue_style( 'shader-carousel-fwdssc-global' );

		// Front script.
		wp_register_script(
			'shader-carousel-fwdssc',
			esc_url( trailingslashit( $this->_dir_url ) . 'js/FWDSSC.js' ),
			array( 'jquery' ),
			FWDSSC::VERSION,
			true
		);
		wp_enqueue_script( 'shader-carousel-fwdssc' );
	}


	/**
	 * Extract shortcode.
	 */
	public function fwdssc_shortcode( $attributes ) {
		// Ensure we render inside the main content, not excerpts/other filters
		if ( ! doing_filter('the_content') ) {
			return '';
		}

		if ( $this->_is_woocommerce && FWDSSC::$_instances_count > 0 ) {
			return '';
		}

		// Limit renders to the actual occurrences in the main post content
		$expected = 1;
		global $post;
		if ( isset($post->post_content) && is_string($post->post_content) ) {
			$matches = array();
			preg_match_all('/\[fwdos\b[^\]]*\]/', $post->post_content, $matches);
			$expected = max(1, intval( is_array($matches) ? count($matches[0]) : 1 ));
		}
		self::$_shortcode_calls++;
		if ( self::$_shortcode_calls > $expected ) {
			return '';
		}

		// Get shortcode atts safely (sanitize for internal use; escape on output later).
		$atts = shortcode_atts(
			array(
				'preset_name'  => '',
				'gallery_name' => '',
			),
			$attributes,
			'fwdssc'
		);

		$preset_name  = sanitize_text_field( (string) $atts['preset_name'] );
		$gallery_name = sanitize_text_field( (string) $atts['gallery_name'] );

		// Find preset.
		$preset = null;
		foreach ( $this->data->presets_ar as $_preset ) {
			if ( isset( $_preset['name'] ) && $_preset['name'] === $preset_name ) {
				$preset = $_preset;
				break;
			}
		}

		if ( is_null( $preset ) ) {
			if ( $this->_is_woocommerce ) {
				FWDSSC::$_instances_count++;
			}
			return '<p class="fwdssc-no-data">Preset with id <strong>' . esc_html( $preset_name ) . '</strong> does not exist!</p>';
		}

		// Find gallery.
		$gallery = null;
		foreach ( $this->data->galleries_ar as $_gallery ) {
			if ( isset( $_gallery['name'] ) && $_gallery['name'] === $gallery_name ) {
				$gallery = $_gallery;
				break;
			}
		}

		if ( is_null( $gallery ) ) {
			if ( $this->_is_woocommerce ) {
				FWDSSC::$_instances_count++;
			}
			return '<p class="fwdssc-no-data">Gallery with id <strong>' . esc_html( $gallery_name ) . '</strong> does not exist!</p>';
		}

		// Build gallery HTML (this method already escapes per-attribute/context).
		$gallery_html = $this->fwdssc_get_gallery( $gallery, $gallery_name );

		// Unique container id (HTML context -> esc_attr when printing).
		$instance_index = (int) FWDSSC::$_instances_count;
		$div_id         = 'fwdsscDiv' . $instance_index;
		$div_html       = '<div id="' . esc_attr( $div_id ) . '"></div>';

		// Prepare JS config with proper, late escaping for the JS context ONLY via JSON.
		// fwdssc_get_constructor() already returns raw JS that uses wp_json_encode() internally.
		$inline_js = (string) $this->fwdssc_get_constructor( $preset, $gallery, $preset_name, $gallery_name );

		// Increment after using the index.
		FWDSSC::$_instances_count++;

		// Register & enqueue the main script.
		wp_register_style(
			'shader-carousel-fwdssc-global',
			esc_url( trailingslashit( $this->_dir_url ) . 'css/global.css' ),
			array(),
			FWDSSC::VERSION,
			'all'
		);
		wp_enqueue_style( 'shader-carousel-fwdssc-global' );

		wp_register_script(
			'shader-carousel-fwdssc',
			esc_url( $this->_dir_url . 'js/FWDSSC.js' ),
			array( 'jquery' ),
			FWDSSC::VERSION,
			true
		);
		wp_enqueue_script( 'shader-carousel-fwdssc' );

		/**
		 * LATE, CONTEXTUAL ESCAPING FOR JS:
		 * - Do NOT esc_html() or esc_js() the whole script string.
		 * - $inline_js already JSON-encodes dynamic data (proper for JS context).
		 * - Pass RAW JS to wp_add_inline_script (WordPress will print it inside <script> safely).
		 */
		wp_add_inline_script( 'shader-carousel-fwdssc', $inline_js, 'after' );

		// Output container + data (HTML escaping was done inside builders / here with esc_attr()).
		return $div_html . $gallery_html;
	}
	

	/**
	 * Get constructor.
	 */
	private function fwdssc_get_constructor( $preset, $gallery, $preset_name, $gallery_name ) {

		// Prepare share buttons.
		$shareButtons = preg_replace('/\s+/', '', $preset['rlShareButtons']);
		$shareLength = strlen($shareButtons);
		$shareButtons = explode(",", $shareButtons);

		$shareButtonsF = '';
		foreach($shareButtons as $key => $value) {
			$shareButtonsF .= "'" . $value . "',";
		}
		$shareButtonsF = mb_substr($shareButtonsF, 0, -1);
		if($shareLength < 2){
			$shareButtonsF = '';
		}

		$useLightbox = $preset['useLightbox'];
		if( FWDSSC::$INIT){
			$useLightbox = 'no';
		}
		

		$data = 'window["fwdsscPluginUrl"] = "' . esc_url_raw($this->_dir_url) . '";'
. 'if (document.readyState === "complete") {fwdsscInit' . esc_html(FWDSSC::$_instances_count) . '();} '
. 'else {document.addEventListener("DOMContentLoaded", function() {fwdsscInit' . esc_html(FWDSSC::$_instances_count) . '();});}'
. 'function fwdsscInit' . esc_html(FWDSSC::$_instances_count) . '() {new FWDSSC({'
. 'wpPluginPath: "' . esc_url($this->_dir_url) . '",'
. 'instance: "fwdssc' . esc_html(FWDSSC::$_instances_count) . '",'
. 'parentId: "fwdsscDiv' . esc_html(FWDSSC::$_instances_count) . '",'
. 'carouselDataId: "carouselData' . esc_html($gallery_name) . '",'

. 'initializeWhenVisible: "' . esc_html($preset['initializeWhenVisible']) . '",'
. 'logoPath: "' . esc_html($preset['logoPath']) . '",'
. 'maxWidth: ' . esc_html($preset['maxWidth']) . ','
. 'maxHeight: ' . esc_html($preset['maxHeight']) . ','
. 'autoScaleStartWidth: ' . esc_html($preset['autoScaleStartWidth']) . ','
. 'autoScale: "' . esc_html($preset['autoScale']) . '",'
. 'stats: "' . esc_html($preset['stats']) . '",'
. 'gui: "' . esc_html($preset['gui']) . '",'
. 'showPreloader: "' . esc_html($preset['showPreloader']) . '",'
. 'preloaderColor: "' . esc_html($preset['preloaderColor']) . '",'
. 'backgroundColor: "' . esc_html($preset['backgroundColor']) . '",'

. 'spiralOrientation: "' . esc_html($preset['spiralOrientation']) . '",'
. 'infinite: "' . esc_html($preset['infinite']) . '",'
. 'inverseTexture: "' . esc_html($preset['inverseTexture']) . '",'
. 'mouseRotation: "' . esc_html($preset['mouseRotation']) . '",'

. 'radius: ' . esc_html($preset['radius']) . ','
. 'verticalGap: ' . esc_html($preset['verticalGap']) . ','
. 'horizontalGap: ' . esc_html($preset['horizontalGap']) . ','
. 'planeWidth: ' . esc_html($preset['planeWidth']) . ','
. 'planeHeight: ' . esc_html($preset['planeHeight']) . ','

. 'showMaskGradient: "' . esc_html($preset['showMaskGradient']) . '",'
. 'useCaption: "' . esc_html($preset['useCaption']) . '",'
. 'useBlackAndWhite: "' . esc_html($preset['useBlackAndWhite']) . '",'
. 'opacityStrength: ' . esc_html($preset['opacityStrength']) . ','
. 'limitOpacity: "' . esc_html($preset['limitOpacity']) . '",'
. 'rgbShiftStrength: ' . esc_html($preset['rgbShiftStrength']) . ','
. 'snap: "' . esc_html($preset['snap']) . '",'
. 'scrollSpeedStrength: ' . esc_html($preset['scrollSpeedStrength']) . ','
. 'scrollScaleStrength: ' . esc_html($preset['scrollScaleStrength']) . ','
. 'curveDistortionStrength: ' . esc_html($preset['curveDistortionStrength']) . ','
. 'liquidDistortionStrength: ' . esc_html($preset['liquidDistortionStrength']) . ','
. 'x: ' . esc_html($preset['x']) . ','
. 'y: ' . esc_html($preset['y']) . ','
. 'z: ' . esc_html($preset['z']) . ','
. 'rotationX: ' . esc_html($preset['rotationX']) . ','
. 'rotationY: ' . esc_html($preset['rotationY']) . ','
. 'rotationZ: ' . esc_html($preset['rotationZ']) . ','

. 'antialias: "' . esc_html($preset['antialias']) . '",'
. 'useNoise: "' . esc_html($preset['useNoise']) . '",'
. 'noiseSize: ' . esc_html($preset['noiseSize']) . ','
. 'noiseFadeSize: ' . esc_html($preset['noiseFadeSize']) . ','
. 'noiseBlurStrength: ' . esc_html($preset['noiseBlurStrength']) . ','
. 'noiseFadeColor: "' . esc_html($preset['noiseFadeColor']) . '",'

. 'mouseRippleStrength: ' . esc_html($preset['mouseRippleStrength']) . ','
. 'waveFrequency: ' . esc_html($preset['waveFrequency']) . ','
. 'waveAmplitude: ' . esc_html($preset['waveAmplitude']) . ','

. 'glitch: "' . esc_html($preset['glitch']) . '",'
. 'buldge: "' . esc_html($preset['buldge']) . '",'
. 'buldgeDirection: "' . esc_html($preset['buldgeDirection']) . '",'
. 'buldgeFixed: "' . esc_html($preset['buldgeFixed']) . '",'
. 'buldgeStrength: ' . esc_html($preset['buldgeStrength']) . ','

. 'rippleDistortion: "' . esc_html($preset['rippleDistortion']) . '",'
. 'rippleDistortionStrength: ' . esc_html($preset['rippleDistortionStrength']) . ','
. 'rippleDistortionSize: ' . esc_html($preset['rippleDistortionSize']) . ','

. 'grid: "' . esc_html($preset['grid']) . '",'
. 'gridAddRGBDistortion: "' . esc_html($preset['gridAddRGBDistortion']) . '",'
. 'gridSize: ' . esc_html($preset['gridSize']) . ','
. 'gridMouseRadiusFactor: ' . esc_html($preset['gridMouseRadiusFactor']) . ','
. 'gridMouseStrengthFactor: ' . esc_html($preset['gridMouseStrengthFactor']) . ','
. 'gridMouseRelaxation: ' . esc_html($preset['gridMouseRelaxation']) . ','

. 'afterImage: "' . esc_html($preset['afterImage']) . '",'
. 'afterImageDumping: ' . esc_html($preset['afterImageDumping']) . ','

// lightbox
. 'rlPath: "' . esc_url($this->_dir_url . 'content/rl') . '",'
. 'genericThumbnailPath: "' . esc_url($preset['genericThumbnailPath']) . '",'
. 'useLightbox: "' . esc_html($useLightbox) . '",'
. 'rlUseDeepLinking: "' . esc_html($preset['rlUseDeepLinking']) . '",'
. 'rlItemBackgroundColor: "' . esc_html($preset['rlItemBackgroundColor']) . '",'
. 'rlDefaultItemWidth: ' . esc_html($preset['rlDefaultItemWidth']) . ','
. 'rlDefaultItemHeight: ' . esc_html($preset['rlDefaultItemHeight']) . ','
. 'rlItemOffsetHeight: ' . esc_html($preset['rlItemOffsetHeight']) . ','
. 'rlItemOffsetHeightButtonsTop: ' . esc_html($preset['rlItemOffsetHeightButtonsTop']) . ','
. 'rlItemBorderSize: ' . esc_html($preset['rlItemBorderSize']) . ','
. 'rlItemBorderColor: "' . esc_html($preset['rlItemBorderColor']) . '",'
. 'rlMaxZoom: ' . esc_html($preset['rlMaxZoom']) . ','
. 'rlPreloaderBkColor: "' . esc_html($preset['rlPreloaderBkColor']) . '",'
. 'rlPreloaderFillColor: "' . esc_html($preset['rlPreloaderFillColor']) . '",'
. 'rlButtonsAlignment: "' . esc_html($preset['rlButtonsAlignment']) . '",'
. 'rlButtonsHideDelay: ' . esc_html($preset['rlButtonsHideDelay']) . ','
. 'rlMediaLazyLoading: "' . esc_html($preset['rlMediaLazyLoading']) . '",'
. 'rlUseDrag: "' . esc_html($preset['rlUseDrag']) . '",'
. 'rlUseAsModal: "' . esc_html($preset['rlUseAsModal']) . '",'
. 'rlShowSlideShowButton: "' . esc_html($preset['rlShowSlideShowButton']) . '",'
. 'rlShowSlideShowAnimation: "' . esc_html($preset['rlShowSlideShowAnimation']) . '",'
. 'rlSlideShowAutoPlay: "' . esc_html($preset['rlSlideShowAutoPlay']) . '",'
. 'rlSlideShowAutoStop: "' . esc_html($preset['rlSlideShowAutoStop']) . '",'
. 'rlSlideShowDelay: ' . esc_html($preset['rlSlideShowDelay']) . ','
. 'rlSlideShowBkColor: "' . esc_html($preset['rlSlideShowBkColor']) . '",'
. 'rlSlideShowFillColor: "' . esc_html($preset['rlSlideShowFillColor']) . '",'
. 'rlUseKeyboard: "' . esc_html($preset['rlUseKeyboard']) . '",'
. 'rlUseDoubleClick: "' . esc_html($preset['rlUseDoubleClick']) . '",'
. 'rlShowCloseButton: "' . esc_html($preset['rlShowCloseButton']) . '",'
. 'rlShowFullscreenButton: "' . esc_html($preset['rlShowFullscreenButton']) . '",'
. 'rlShowZoomButton: "' . esc_html($preset['rlShowZoomButton']) . '",'
. 'rlShowCounter: "' . esc_html($preset['rlShowCounter']) . '",'
. 'rlShowNextAndPrevBtns: "' . esc_html($preset['rlShowNextAndPrevBtns']) . '",'
. 'rlSpaceBetweenBtns: ' . esc_html($preset['rlSpaceBetweenBtns']) . ','
. 'rlButtonsOffsetIn: ' . esc_html($preset['rlButtonsOffsetIn']) . ','
. 'rlButtonsOffsetOut: ' . esc_html($preset['rlButtonsOffsetOut']) . ','
. 'rlBackgroundColor: "' . esc_html($preset['rlBackgroundColor']) . '",'
. 'rlShareButtons: [' . wp_kses_post($shareButtonsF) . '],'
. 'rlShareText: "' . esc_html($preset['rlShareText']) . '",'
. 'rlSharedURL: "' . esc_html($preset['rlSharedURL']) . '",'
. 'rlShareMainBackgroundColor: "' . esc_html($preset['rlShareMainBackgroundColor']) . '",'
. 'rlShareBackgroundColor: "' . esc_html($preset['rlShareBackgroundColor']) . '",'
. 'rlShowThumbnails: "' . esc_html($preset['rlShowThumbnails']) . '",'
. 'rlShowThumbnailsIcon: "' . esc_html($preset['rlShowThumbnailsIcon']) . '",'
. 'rlThumbnailsHeight: ' . esc_html($preset['rlThumbnailsHeight']) . ','
. 'rlThumbnailsOverlayColor: "' . esc_html($preset['rlThumbnailsOverlayColor']) . '",'
. 'rlThumbnailsBorderSize: ' . esc_html($preset['rlThumbnailsBorderSize']) . ','
. 'rlThumbnailsBorderColor: "' . esc_html($preset['rlThumbnailsBorderColor']) . '",'
. 'rlSpaceBetweenThumbnailsAndItem: ' . esc_html($preset['rlSpaceBetweenThumbnailsAndItem']) . ','
. 'rlThumbnailsOffsetBottom: ' . esc_html($preset['rlThumbnailsOffsetBottom']) . ','
. 'rlSpaceBetweenThumbnails: ' . esc_html($preset['rlSpaceBetweenThumbnails']) . ','
. 'rlShowCaption: "' . esc_html($preset['rlShowCaption']) . '",'
. 'rlCaptionPosition: "' . esc_html($preset['rlCaptionPosition']) . '",'
. 'rlShowCaptionOnSmallScreens: "' . esc_html($preset['rlShowCaptionOnSmallScreens']) . '",'
. 'rlCaptionAnimationType: "' . esc_html($preset['rlCaptionAnimationType']) . '",'
. 'rlUseVideo: "' . esc_html($preset['rlUseVideo']) . '",'
. 'rlFillEntireScreenWithPoster: "' . esc_html($preset['rlFillEntireScreenWithPoster']) . '",'
. 'rlVolume: ' . esc_html($preset['rlVolume']) . ','
. 'rlVideoAutoPlay: "' . esc_html($preset['rlVideoAutoPlay']) . '",'
. 'rlNextVideoAutoPlay: "' . esc_html($preset['rlNextVideoAutoPlay']) . '",'
. 'rlVideoAutoPlayText: "' . esc_html($preset['rlVideoAutoPlayText']) . '",'
. 'rlShowLogo: "' . esc_html($preset['rlShowLogo']) . '",'
. 'rlLogoPath: "' . esc_html($preset['rlLogoPath']) . '",'
. 'rlLogoLink: "' . esc_html($preset['rlLogoLink']) . '",'
. 'rlShowDefaultControllerForVimeo: "' . esc_html($preset['rlShowDefaultControllerForVimeo']) . '",'
. 'rlShowScrubberWhenControllerIsHidden: "' . esc_html($preset['rlShowScrubberWhenControllerIsHidden']) . '",'
. 'rlShowRewindButton: "' . esc_html($preset['rlShowRewindButton']) . '",'
. 'rlShowVolumeButton: "' . esc_html($preset['rlShowVolumeButton']) . '",'
. 'rlShowChromecastButton: "' . esc_html($preset['rlShowChromecastButton']) . '",'
. 'rlShowPlaybackRateButton: "' . esc_html($preset['rlShowPlaybackRateButton']) . '",'
. 'rlShowQualityButton: "' . esc_html($preset['rlShowQualityButton']) . '",'
. 'rlShowFullScreenButton: "' . esc_html($preset['rlShowFullScreenButton']) . '",'
. 'rlShowScrubberToolTipLabel: "' . esc_html($preset['rlShowScrubberToolTipLabel']) . '",'
. 'rlShowTime: "' . esc_html($preset['rlShowTime']) . '",'
. 'rlTimeColor: "' . esc_html($preset['rlTimeColor']) . '",'
. 'rlYoutubeQualityButtonNormalColor: "' . esc_html($preset['rlYoutubeQualityButtonNormalColor']) . '",'
. 'rlYoutubeQualityButtonSelectedColor: "' . esc_html($preset['rlYoutubeQualityButtonSelectedColor']) . '",'
. 'rlScrubbersToolTipLabelBackgroundColor: "' . esc_html($preset['rlScrubbersToolTipLabelBackgroundColor']) . '",'
. 'rlScrubbersToolTipLabelFontColor: "' . esc_html($preset['rlScrubbersToolTipLabelFontColor']) . '",'
. 'rlAudioVisualizerLinesColor: "' . esc_html($preset['rlAudioVisualizerLinesColor']) . '",'
. 'rlAudioVisualizerCircleColor: "' . esc_html($preset['rlAudioVisualizerCircleColor']) . '",'
. 'rlThumbnailsPreviewWidth: ' . esc_html($preset['rlThumbnailsPreviewWidth']) . ','
. 'rlThumbnailsPreviewBackgroundColor: "' . esc_html($preset['rlThumbnailsPreviewBackgroundColor']) . '",'
. 'rlThumbnailsPreviewBorderColor: "' . esc_html($preset['rlThumbnailsPreviewBorderColor']) . '",'
. 'rlThumbnailsPreviewLabelBackgroundColor: "' . esc_html($preset['rlThumbnailsPreviewLabelBackgroundColor']) . '",'
. 'rlThumbnailsPreviewLabelFontColor: "' . esc_html($preset['rlThumbnailsPreviewLabelFontColor']) . '",'
. 'rlSkipToVideoText: "' . esc_html($preset['rlSkipToVideoText']) . '",'
. 'rlSkipToVideoButtonText: "' . esc_html($preset['rlSkipToVideoButtonText']) . '"'
. '});}';



		return $data; // All data was escaped.
	}



	/**
	 * Get gallery.
	 */
	private function fwdssc_get_gallery( $gallery, $gallery_name ) {

			$generic_image_path = esc_url_raw( $this->_dir_url ) . 'content/images/generic.png';

			$data = '<div id="carouselData' . html_entity_decode( esc_html( $gallery_name ), ENT_QUOTES ) . '" class="fwdssc-data-gallery">';

			foreach ( $gallery['itemsAr'] as $item ) {
				// A: item wrapper
				$data .= '<div>';

				// B: media wrapper
				$data .= '<div data-src="' . esc_url_raw( $item['source'] ) . '"';
				$data .= ' data-width="' . esc_attr( $item['mediaWidth'] ) . '"';
				$data .= ' data-height="' . esc_attr( $item['mediaHeight'] ) . '"';

		
				$data .= '>';

				if($item['type'] === 'none'){
					$data .= '<div data-rl-src="none"></div>';
				}else if ( $item['type'] === 'link' ) {
					$data .= '<div data-rl-src="link:' . esc_url_raw( $item['rlLink'] ) . '" data-rl-target="' . esc_html( $item['rlLinkTarget'] ) . '"></div>';
				} else {
					// C: rl inner div
					$data .= '<div data-rl-src="' . wp_kses_post( $item['rlSrc'] ) . '"';

					if ( ! empty( $item['rlVideoPosterSrc'] ) ) {
						$data .= ' data-rl-poster-src="' . esc_url_raw( $item['rlVideoPosterSrc'] ) . '"';
					}
					if ( ! empty( $item['rlSubtitleSource'] ) ) {
						$data .= ' data-rl-subtitle-src="' . esc_url_raw( $item['rlSubtitleSource'] ) . '"';
					}
					if ( ! empty( $item['rlThumbnailLabel'] ) ) {
						$data .= ' data-rl-preview-src="' . wp_kses_post( $item['rlThumbnailLabel'] ) . '"';
					}
					if ( ! empty( $item['rlVastSrc'] ) ) {
						$data .= ' data-rl-vast-src="' . esc_url_raw( $item['rlVastSrc'] ) . '"';
					}
					if ( ! empty( $item['rlVideoPassowrd'] ) ) {
						$data .= ' data-rl-password="' . esc_html( md5( $item['rlVideoPassowrd'] ) ) . '"';
					}

					$hasWidth  = ! empty( $item['rlItemWidth'] ) 
								&& is_numeric( $item['rlItemWidth'] )
								&& ! is_nan( (float) $item['rlItemWidth'] );

					$hasHeight = ! empty( $item['rlItemHeight'] ) 
								&& is_numeric( $item['rlItemHeight'] )
								&& ! is_nan( (float) $item['rlItemHeight'] );

					if ( $hasWidth && $hasHeight ) {
						// Use esc_attr for attribute values and the correct keys
						$data .= ' data-rl-width="'  . esc_attr( $item['rlItemWidth'] )  . '"';
						$data .= ' data-rl-height="' . esc_attr( $item['rlItemHeight'] ) . '"';
					}
			
					$data .= '></div>'; // close C
				}

				if ( ! empty( $item['caption'] ) ) {
					$data .= '<div data-caption="">' . wp_kses( $item['caption'], wp_kses_allowed_html( 'post' ) ) . '</div>';
				}

				if ( ! empty( $item['rlCaption'] ) ) {
					$data .= '<div data-rl-caption="">' . wp_kses( $item['rlCaption'], wp_kses_allowed_html( 'post' ) ) . '</div>';
				}

				$data .= '</div>'; // close B: media wrapper
				$data .= '</div>'; // close A: item wrapper
			}

			$data .= '</div>'; // close root .fwdssc-data-gallery

			return $data; // All data was escaped.
		}



	/**
	 * Utils.
	 */
	private function fwdssc_clean_name($string) {
		$string = preg_replace('/"/', '\'', $string);
	   	return preg_replace('/[\[\]\&\/<>|\\\\]/', '', $string);
	}

	private function fwdssc_clean_folder_name($string) {
		$string = preg_replace('/"/', '\'', $string);
	   	return preg_replace('/[\/<>|\\\\]/', '', $string);
	}
}