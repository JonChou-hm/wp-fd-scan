<?php defined( 'WPINC' ) || exit;

/**
 * The public-facing functionality of the plugin.
 *
 * @link       https://icopydoc.ru
 * @since      0.1.0
 * @version    0.1.0 (10-04-2026)
 *
 * @package    ENGO
 * @subpackage ENGO/public
 */

/**
 * The public-facing functionality of the plugin.
 *
 * Defines the plugin name, version, and two examples hooks for how to
 * enqueue the public-facing stylesheet and JavaScript.
 * 
 * @since      0.1.0
 * @package    ENGO
 * @subpackage ENGO/public
 * @author     Maxim Glazunov <icopydoc@gmail.com>
 */
class ENGO_Public {

	/**
	 * The ID of this plugin.
	 *
	 * @since    0.1.0
	 * @access   private
	 * @var      string    $plugin_name    The ID of this plugin.
	 */
	private $plugin_name;

	/**
	 * The version of this plugin.
	 *
	 * @since    0.1.0
	 * @access   private
	 * @var      string    $version    The current version of this plugin.
	 */
	private $version;

	/**
	 * Initialize the class and set its properties.
	 *
	 * @since    0.1.0
	 * @param      string    $plugin_name       The name of the plugin.
	 * @param      string    $version    The version of this plugin.
	 */
	public function __construct( $plugin_name, $version ) {

		$this->plugin_name = $plugin_name;
		$this->version = $version;

	}

	/**
	 * Registers all frontend-related hooks through the given loader instance.
	 *
	 * This method attaches the necessary actions to enqueue styles and scripts 
	 * on the frontend of the website. It uses the provided loader to properly 
	 * bind callbacks, ensuring correct execution within the WordPress hook system.
	 *
	 * @since   0.1.0
	 * @access  public
	 *
	 * @param ENGO_Loader $loader The loader object responsible for managing WordPress hooks.
	 *
	 * @return void
	 */
	public function init_hooks( ENGO_Loader $loader ) {

		$loader->add_action( 'wp_enqueue_scripts', $this, 'enqueue_styles' );
		$loader->add_action( 'wp_enqueue_scripts', $this, 'enqueue_scripts' );

		// Регистрируем endpoint для трекинга
		$loader->add_action( 'init', $this, 'register_tracking_endpoint', 0 );
		$loader->add_filter( 'query_vars', $this, 'add_tracking_query_var' );
		$loader->add_action( 'template_redirect', $this, 'handle_tracking_request' );

	}

	/**
	 * Register the stylesheets for the public-facing side of the site.
	 *
	 * @since    0.1.0
	 */
	public function enqueue_styles() {

		/**
		 * This function is provided for demonstration purposes only.
		 *
		 * An instance of this class should be passed to the run() function
		 * defined in ENGO_Loader as all of the hooks are defined
		 * in that particular class.
		 *
		 * The ENGO_Loader will then create the relationship
		 * between the defined hooks and the functions defined in this
		 * class.
		 */

		wp_enqueue_style( $this->plugin_name, plugin_dir_url( __FILE__ ) . 'css/engo-public.css', [], $this->version, 'all' );

	}

	/**
	 * Register the JavaScript for the public-facing side of the site.
	 *
	 * @since    0.1.0
	 */
	public function enqueue_scripts() {

		/**
		 * This function is provided for demonstration purposes only.
		 *
		 * An instance of this class should be passed to the run() function
		 * defined in ENGO_Loader as all of the hooks are defined
		 * in that particular class.
		 *
		 * The ENGO_Loader will then create the relationship
		 * between the defined hooks and the functions defined in this
		 * class.
		 */

		wp_enqueue_script( $this->plugin_name, plugin_dir_url( __FILE__ ) . 'js/engo-public.js', [ 'jquery' ], $this->version, false );

	}

	/**
	 * Добавляет кастомную query переменную для трекинга.
	 *
	 * @param array $vars Список query vars.
	 * @return array Обновлённый список.
	 */
	public function add_tracking_query_var( $vars ) {

		$vars[] = 'engo_track';
		return $vars;
	}


	/**
	 * Регистрируем rewrite rule для пикселя и кликов.
	 */
	public function register_tracking_endpoint() {

		// Пиксель открытия
		add_rewrite_rule(
			'^engo-tracking/open\.png/?$',
			'index.php?engo_track=open',
			'top'
		);

		// Клик по ссылке
		add_rewrite_rule(
			'^engo-tracking/click/?$',
			'index.php?engo_track=click',
			'top'
		);

		// Отписка
		add_rewrite_rule(
			'^engo-tracking/unsubscribe/?$',
			'index.php?engo_track=unsubscribe',
			'top'
		);

	}

	/**
	 * Обрабатываем запрос к пикселю.
	 */
	public function handle_tracking_request() {

		$action = get_query_var( 'engo_track' );

		if ( ! $action ) {
			return;
		}

		// Защита: только один раз
		if ( did_action( 'engo_tracking_handled' ) ) {
			return;
		}

		switch ( $action ) {
			case 'open':
				include_once plugin_dir_path( __FILE__ ) . '../public/tracking-handler.php';
				break;

			case 'click':
				include_once plugin_dir_path( __FILE__ ) . '../public/click-handler.php';
				break;

			case 'unsubscribe':
				include_once plugin_dir_path( __FILE__ ) . 'unsubscribe-handler.php';
				break;

			default:
				return;
		}

		do_action( 'engo_tracking_handled' );
		exit;

	}

}
