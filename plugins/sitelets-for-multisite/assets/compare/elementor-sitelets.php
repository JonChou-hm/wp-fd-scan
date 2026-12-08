<?php

namespace SiteletsWP;

if (!defined('ABSPATH')) {
	exit; // Exit if accessed directly.
}

define('MULTISITE_SITELETS_PERMISSIONS_SLUG', 'multisite_sitelet');
define('MULTISITE_SITELETS_PERMISSIONS_SLUGFULL', '_multisite_sitelet_permissions');

class Elementor_Sitelets {
	protected $admin = false;

	// Hold an instance of the class
	private static $instance;

	// The singleton method
	public static function instance()
	{
		if (!isset(self::$instance)) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function __construct()
	{
		if (!isset(self::$instance)) {
			self::$instance = $this;
		}

		//$this->wp_hooks();
	}

	public function wp_hooks() {
		// WP Hooks
		add_filter( 'register_post_type_args', array($this, 'register_post_type_args'), 10, 2 );

		// Elementor Hooks
		add_action( 'elementor/init', array($this, 'restrict_widgets'), 999 );
		add_action( 'elementor/element/after_section_start', array($this, 'section_controls'), 10, 3 );
		add_action( 'elementor/elements/elements_registered', array($this, 'register_elements'), 999 );
		add_action( 'elementor/widgets/register', array($this, 'fully_restricted_widgets'), 1000 );
		add_action( 'elementor/controls/register', array($this, 'sitelet_switcher_control') );

		add_action( 'elementor/editor/before_enqueue_scripts', array($this, 'before_enqueue_scripts') );
		add_action( 'elementor/preview/enqueue_scripts', array($this,'enqueue_scripts') );
		add_action( 'elementor/editor/after_enqueue_styles', array($this,'after_enqueue_styles') );

		if(MULTISITE_SITELETS_MODE === 'sitelet')
		{
			add_action( 'wp_enqueue_scripts', array($this, 'wp_enqueue_scripts'), 999 );
		}
	}

	public function wp_enqueue_scripts() {
		// $post = get_post();

		// if($post->post_type !== MULTISITE_SITELETS_CUSTOM_POST_TYPE)
		// 	return;

		// $original_id = get_post_meta($post->ID, '_original_post_id', true);
		
		// switch_to_blog( get_main_site_id() );

		// $active_kit_id = \Elementor\Plugin::$instance->kits_manager->get_active_id();
		// \Elementor\Core\Files\CSS\Post::create( $active_kit_id )->enqueue();

		// \Elementor\Core\Files\CSS\Post::create( $original_id )->enqueue();

		// restore_current_blog();

		if (!is_main_site()) {
			switch_to_blog(get_main_site_id());
	
			// Get the Additional CSS from the theme mod.
			$additional_css = wp_get_custom_css();

			// Restore the current site.
			restore_current_blog();
	
			// If Additional CSS exists, enqueue it.
			if (!empty($additional_css)) {
			    wp_register_style('global-css', false);
			    wp_enqueue_style('global-css');
				wp_add_inline_style('global-css', $additional_css);
			}
		}
	}

	public function register_post_type_args($args, $post_type) {
		if($post_type == MULTISITE_SITELETS_CUSTOM_POST_TYPE) {
			$args['supports'][] = 'elementor';
		}

		return $args;
	}

	public function update_meta_for_publish($post_id, $meta) {

		delete_post_meta( $post_id, '_elementor_element_cache' );

		if ( isset($meta['_elementor_data']) ) {
			$data = json_decode( $meta['_elementor_data'][0] );

			// echo "<pre>";
			// print_r($data);exit();

			foreach($data as $k => $element) {
				if($element->elType == 'container') {
					if(is_array($data[$k]->settings)) {
						$data[$k]->settings = new \stdClass();
					}

					$data[$k]->settings->{'_' . MULTISITE_SITELETS_PERMISSIONS_SLUG . '_admin_container'} = 'yes';

					if(isset($element->settings->_advanced_sitelet_hide) && $element->settings->_advanced_sitelet_hide == 'admin')
						unset($data[$k]);
				}
			}

			$data = wp_slash(wp_json_encode($data));

			update_post_meta( $post_id, '_elementor_data', $data );
		}

		if ( isset($meta['_elementor_version']) ) {
			update_post_meta( $post_id, '_elementor_version', $meta['_elementor_version'][0] );
		}

		if ( isset($meta['_elementor_controls_usage']) ) {
			update_post_meta( $post_id, '_elementor_controls_usage', $meta['_elementor_controls_usage'][0] );
		}

		if ( isset($meta['_elementor_edit_mode']) ) {
			update_post_meta( $post_id, '_elementor_edit_mode', $meta['_elementor_edit_mode'][0] );
		}

		if ( isset($meta['_elementor_template_type']) ) {
			update_post_meta( $post_id, '_elementor_template_type', $meta['_elementor_template_type'][0] );
		}

		if ( isset($meta['_elementor_page_assets']) ) {
			update_post_meta( $post_id, '_elementor_page_assets', unserialize($meta['_elementor_page_assets'][0]));
		}

		if ( isset($meta['_elementor_page_settings']) ) {
			update_post_meta( $post_id, '_elementor_page_settings', unserialize($meta['_elementor_page_settings'][0]));
		}
	}

	function verify_elementor_editor() {

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return (
			get_post_type(get_the_ID()) == MULTISITE_SITELETS_CUSTOM_POST_TYPE || 
			(
				isset($_GET['post']) && 
				get_post_type(sanitize_text_field(wp_unslash($_GET['post']))) == MULTISITE_SITELETS_CUSTOM_POST_TYPE
			) || 
			(
				isset($_POST['post']) && 
				get_post_type(sanitize_text_field($_POST['post'])) == MULTISITE_SITELETS_CUSTOM_POST_TYPE
			) ||
			(
				isset($_GET['editor_post_id']) && 
				get_post_type(sanitize_text_field($_GET['editor_post_id'])) == MULTISITE_SITELETS_CUSTOM_POST_TYPE
			) ||
			(
				isset($_POST['editor_post_id']) && 
				get_post_type(sanitize_text_field($_POST['editor_post_id'])) == MULTISITE_SITELETS_CUSTOM_POST_TYPE
			)
		);
	}

	public function can_be_copied_to_sitelet_pages($post_id) {
		$elementor = \Elementor\Plugin::instance();
		$document = $elementor->documents->get( $post_id );

		if ( ! $document || !$document->is_built_with_elementor() || !$document->is_editable_by_current_user() ) {
			return false;
		}

		return true;
	}

	public function get_all_widgets() {
		return $this->get_all_elementor_widgets();
	}

	public function get_all_elementor_widgets() {
		$widgets = \Elementor\Plugin::$instance->widgets_manager->get_widget_types();

		$sorted_widgets = [];

		foreach ( $widgets as $widget ) {
			if(!isset($sorted_widgets[$widget->get_categories()[0]]) || !is_array($sorted_widgets[$widget->get_categories()[0]]))
				$sorted_widgets[$widget->get_categories()[0]] = [];

			$sorted_widgets[$widget->get_categories()[0]][] = $widget->get_name();
			unset($widget);
		}
		
		return $sorted_widgets;
	}

	public function fully_restricted_widgets( $widgets_manager ) {
		if(!$this->verify_elementor_editor())
			return;

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['page'] ) && $_GET['page'] === MULTISITE_SITELETS_PERMISSIONS_SLUG . '-dashboard' && isset( $_GET['tab'] ) && $_GET['tab'] === 'settings' ) {
			return;
		}

		if(!is_main_site()) {
			switch_to_blog( get_main_site_id() );
			$options = get_option( MULTISITE_SITELETS_PERMISSIONS_SLUG . '_elementor_widgets_restrictor_options', false );
			restore_current_blog();
		}
		else
        	$options = get_option( MULTISITE_SITELETS_PERMISSIONS_SLUG . '_elementor_widgets_restrictor_options', false );

		if(!$options)
			return;
		
        $all_widgets = $this->get_all_elementor_widgets();

		$index = 0;

		foreach($all_widgets as $category) {
			foreach ( $category as $widget ) {
				if ( ! in_array( $widget, $options ) && $widget != 'common' ) {

					$widgets_manager->unregister( $widget );

				}
			}
        }
    }

	public function restrict_widgets() {
		//$kit = \Elementor\Plugin::instance()->kits_manager->get_active_kit();
		//print_r($kit);
		//exit();

		if(!$this->verify_elementor_editor())
			return;

		require_once( __DIR__ . '/get_sitelet_widget_class.php' );

		$widgets = \Elementor\Plugin::instance()->widgets_manager->get_widget_types();

		$index = 0;

		foreach ($widgets as $widget) {
			$className = $widget->get_class_name();

			if($className == 'Elementor\Modules\Promotions\Widgets\Pro_Widget_Promotion' || $className == 'Essential_Addons_Elementor\Pro\Elements\Advanced_Menu')
				continue;

			$index++;

			$widget_extended = get_sitelet_widget_class($index, $className);

			\Elementor\Plugin::instance()->widgets_manager->register( $widget_extended );
		}
	}

	public function section_controls($element, $section_id, $args) {

		if(!$this->verify_elementor_editor())
			return;

		if(MULTISITE_SITELETS_MODE === 'admin' && $section_id !== 'sitelet_section_advanced') {
			$closure = function($section_id, $args) {
				parent::add_control($section_id, $args);
			};

			$closure = $closure->bindTo($element, $element::class);

			$closure(
				$section_id . '_' . MULTISITE_SITELETS_PERMISSIONS_SLUG . '_permissions',
				[
					'label' => '<div style="display:flex;align-items:center"><img src="' . MULTISITE_SITELETS_PLUGIN_URL . 'assets/img/icoLogo.svg">&nbsp;' . (isset($args['label'])?$args['label']:'') . ' Section</div>', 'textdomain',
					'type' => 'sitelet_switcher',
					'return_value' => 'yes',
					'default' => '',
					'condition' => (isset($args['condition'])?$args['condition']:'')
				]
			);

			// Add option for show only on sitelets
			if($section_id == 'document_settings') {
				$closure(
					$section_id . '_' . MULTISITE_SITELETS_PERMISSIONS_SLUG . '_showonly',
					[
						'label' => 'Only Show on', 'textdomain',
						'type' => \Elementor\Controls_Manager::SELECT,
						'options' => [
							'' => 'Both',
							'admin' => 'Admin',
							'sitelet' => 'Sitelets',
						],
						'default' => '',
						'condition' => (isset($args['condition'])?$args['condition']:'')
					]
				);
			}
		}
	}

	function register_elements($manager) {
		if(!$this->verify_elementor_editor())
			return;

		require_once( __DIR__ . '/elements/container-extended.php' );

		$manager->register_element_type( new \SiteletsWP\Container() );
	}

	public function sitelet_switcher_control($controls_manager) {
		require_once( __DIR__ . '/controls/sitelet_switch.php' );

		$controls_manager->register_control( 'sitelet_switcher', new \SiteletsWP\Control_Sitelet_Switcher() );
	}

	public function before_enqueue_scripts() {
		if(!$this->verify_elementor_editor())
			return;

		if(MULTISITE_SITELETS_MODE === 'sitelet') {
			wp_enqueue_script( 'elementor-addon', plugins_url( '/js/panel-open-editor-hook.js', __FILE__ ), array( 'jquery' ), "0.0.1", true );

			$params = array('sitelet_prefix' => MULTISITE_SITELETS_PERMISSIONS_SLUG, 'sitelet_permissions' => MULTISITE_SITELETS_PERMISSIONS_SLUGFULL);
			wp_localize_script( 'elementor-addon', 'sitelet_params', $params );
		}
	}

	public function after_enqueue_scripts() {

	}

	public function enqueue_scripts() {
		if(!$this->verify_elementor_editor())
			return;

		if(MULTISITE_SITELETS_MODE === 'sitelet') {
			wp_enqueue_script( 'elementor-addon', plugins_url( '/js/editor-preview-script.js', __FILE__ ), array( 'jquery' ), "0.0.1", true );

			// UNFINISHED

			return;

			wp_enqueue_style( 'sitelet-hover-effect', plugins_url( '/assets/css/hover-effect.css', __FILE__ ), null, "0.0.1" );
			wp_enqueue_script( 'sitelet-hover-effect', plugins_url( '/js/hover-effect.js', __FILE__ ), array( 'jquery' ), "0.0.1", true );
		}
	}

	// public function register_sitelet_editor_css() {
	// 	wp_enqueue_style( 'sitelet-editor-css', plugin_dir_url(__FILE__) . 'assets/css/sitelet-editor.css', null, "0.0.1" );
	// }

	function after_enqueue_styles() {
		if(!$this->verify_elementor_editor())
			return;

		if( MULTISITE_SITELETS_MODE === 'admin' ) {
			wp_enqueue_style('sitelet-controls-css', plugin_dir_url(__FILE__) . 'assets/css/sitelet-controls.css');
		}
	}
}

new Elementor_Sitelets();