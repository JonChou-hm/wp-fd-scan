<?php
namespace DigitalMarketingTemplates;

/**
 * Class Plugin
 *
 * Mdmen Plugin class
 * @since 1.2.0
 */
class Plugin {

	/**
	 * Instance
	 *
	 * @since 1.2.0
	 * @access private
	 * @static
	 *
	 * @var Plugin The single instance of the class.
	 */
	private static $_instance = null;

	/**
	 * Instance
	 *
	 * Ensures only one instance of the class is loaded or can be loaded.
	 *
	 * @since 1.2.0
	 * @access public
	 *
	 * @return Plugin An instance of the class.
	 */
	public static function instance() {
		if ( is_null( self::$_instance ) ) {
			self::$_instance = new self();
		}
		return self::$_instance;
	}


	/** @var \Elementor\Elements_Manager $elements_manager */
	public function dme_category_registered($elements_manager){
		$categories = $elements_manager->get_categories();
		if (!key_exists('dme-elements',$categories)) {
			$elements_manager->add_category(
				'dme-elements',
				array(
					'title' => esc_html__('Digital Widgets', 'dme-elementor'),
					'icon'  => 'fa fa-plug'
				)
			);
		}
	}

	/**
	 * widget_scripts
	 *
	 * Load required plugin core files.
	 *
	 * @since 1.2.0
	 * @access public
	 */
	public function widget_scripts() {
		wp_enqueue_style( 'dme-animate', DME_ASSETS_URL . 'css/animate.min.css', DME_VERSION );
		wp_enqueue_style( 'dme-bootstrap', DME_ASSETS_URL . 'css/bootstrap.min.css', DME_VERSION );
		wp_enqueue_style( 'dme-magnific-popup', DME_ASSETS_URL . 'css/magnific-popup.css', DME_VERSION );
		wp_enqueue_style( 'dme-themify-icons', DME_ASSETS_URL . 'css/themify-icons.css', DME_VERSION );
		wp_enqueue_style( 'dme-fontawesome', DME_ASSETS_URL . 'css/all.min.css', DME_VERSION );
		wp_enqueue_style( 'dme-YTPlayer', DME_ASSETS_URL . 'css/jquery.mb.YTPlayer.min.css', DME_VERSION );
		wp_enqueue_style( 'dme-owl-carousel', DME_ASSETS_URL . 'css/owl.carousel.min.css', DME_VERSION );
		wp_enqueue_style( 'dme-owl-carousel-default', DME_ASSETS_URL . 'css/owl.theme.default.min.css', DME_VERSION );
		wp_enqueue_style( 'dme-style', DME_ASSETS_URL . 'css/style.css', DME_VERSION );
		wp_enqueue_style( 'dme-responsive', DME_ASSETS_URL . 'css/responsive.css', DME_VERSION );

		wp_enqueue_script( 'dme-popper', DME_ASSETS_URL . 'js/popper.min.js', array('jquery'), DME_VERSION, true );
		wp_enqueue_script( 'dme-bootstrap', DME_ASSETS_URL . 'js/bootstrap.min.js', array('jquery'), DME_VERSION, true );
		wp_enqueue_script( 'dme-easing', DME_ASSETS_URL . 'js/jquery.easing.min.js', array('jquery'), DME_VERSION, true );
		wp_enqueue_script( 'dme-magnific-popup', DME_ASSETS_URL . 'js/jquery.magnific-popup.min.js', array('jquery'), DME_VERSION, true );
		wp_enqueue_script( 'dme-YTPlayer', DME_ASSETS_URL . 'js/jquery.mb.YTPlayer.min.js', array('jquery'), DME_VERSION, true );
		wp_enqueue_script( 'dme-carousel', DME_ASSETS_URL . 'js/owl.carousel.min.js', array('jquery'), DME_VERSION, true );
		wp_enqueue_script( 'dme-countdown', DME_ASSETS_URL . 'js/jquery.countdown.min.js', array('jquery'), DME_VERSION, true );
		wp_enqueue_script( 'dme-easy-pie-chart', DME_ASSETS_URL . 'js/jquery.easy-pie-chart.js', array('jquery'), DME_VERSION, true );
		wp_enqueue_script( 'dme-scripts', DME_ASSETS_URL . 'js/scripts.js', array('jquery'), DME_VERSION, true );
	}

	/**
	 * Include Widgets files
	 *
	 * Load widgets files
	 *
	 * @since 1.2.0
	 * @access private
	 */
	private function include_widgets_files() {
		require_once( DME_PATH . '/widgets/heading.php' );
		require_once( DME_PATH . '/widgets/hero-section.php' );
		require_once( DME_PATH . '/widgets/promo.php' );
		require_once( DME_PATH . '/widgets/aboutus.php' );
		require_once( DME_PATH . '/widgets/services.php' );
		require_once( DME_PATH . '/widgets/call-to-action.php' );
		require_once( DME_PATH . '/widgets/pricing.php' );
		require_once( DME_PATH . '/widgets/testimonial.php' );
		require_once( DME_PATH . '/widgets/clients-logo.php' );
		require_once( DME_PATH . '/widgets/team-member.php' );
		require_once( DME_PATH . '/widgets/call-to-action-two.php' );
		require_once( DME_PATH . '/widgets/hero-section-2.php' );
		require_once( DME_PATH . '/widgets/hero-section-3.php' );
		require_once( DME_PATH . '/widgets/promo-2.php' );
		require_once( DME_PATH . '/widgets/promo-3.php' );
		require_once( DME_PATH . '/widgets/progressbar.php' );
	}

	/**
	 * Register Widgets
	 *
	 * Register new Elementor widgets.
	 *
	 * @since 1.2.0
	 * @access public
	 */
	public function register_widgets() {
		// Its is now safe to include Widgets files
		$this->include_widgets_files();

		// Register Widgets
		\Elementor\Plugin::instance()->widgets_manager->register_widget_type( new Widgets\HeroSection() );
        \Elementor\Plugin::instance()->widgets_manager->register_widget_type( new Widgets\DME_Hero_Section_Two() );
        \Elementor\Plugin::instance()->widgets_manager->register_widget_type( new Widgets\DME_Hero_Section_Three() );
		\Elementor\Plugin::instance()->widgets_manager->register_widget_type( new Widgets\DME_Promo() );
		\Elementor\Plugin::instance()->widgets_manager->register_widget_type( new Widgets\DME_Promo_Two() );
		\Elementor\Plugin::instance()->widgets_manager->register_widget_type( new Widgets\DME_Promo_Three() );
		\Elementor\Plugin::instance()->widgets_manager->register_widget_type( new Widgets\DME_Heading() );
		\Elementor\Plugin::instance()->widgets_manager->register_widget_type( new Widgets\DME_AboutUs() );
		\Elementor\Plugin::instance()->widgets_manager->register_widget_type( new Widgets\DME_Services() );
		\Elementor\Plugin::instance()->widgets_manager->register_widget_type( new Widgets\DME_CTA() );
        \Elementor\Plugin::instance()->widgets_manager->register_widget_type( new Widgets\DME_CTA_Two() );
		\Elementor\Plugin::instance()->widgets_manager->register_widget_type( new Widgets\DME_Pricing() );
		\Elementor\Plugin::instance()->widgets_manager->register_widget_type( new Widgets\DME_Testimonial() );
		\Elementor\Plugin::instance()->widgets_manager->register_widget_type( new Widgets\DME_Clients() );
		\Elementor\Plugin::instance()->widgets_manager->register_widget_type( new Widgets\DME_Team() );
		\Elementor\Plugin::instance()->widgets_manager->register_widget_type( new Widgets\DME_ProgressBar() );



	}

	/**
	 *  Plugin class constructor
	 *
	 * Register plugin action hooks and filters
	 *
	 * @since 1.2.0
	 * @access public
	 */
	public function __construct() {

		// Register widget scripts
		add_action( 'elementor/frontend/after_register_scripts', array(&$this, 'widget_scripts') );
        // Register Category
		add_action( 'elementor/elements/categories_registered', array(&$this, 'dme_category_registered') );
		// Register widgets
		add_action( 'elementor/widgets/widgets_registered', array(&$this, 'register_widgets') );

	}
}

// Instantiate Plugin Class
Plugin::instance();
