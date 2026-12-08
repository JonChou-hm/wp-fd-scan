<?php
/** Main admin shell, navigation and tab routing. */

namespace CepCerto\Presentation\Admin;

final class AdminPageController {
	/** @var array<string,array{label:string,render:callable}> */
	private $routes;
	/** @var callable */
	private $debug_provider;
	/** @var callable */
	private $setup_provider;

	public function __construct( array $routes, callable $debug_provider, callable $setup_provider ) {
		$this->routes         = $routes;
		$this->debug_provider = $debug_provider;
		$this->setup_provider = $setup_provider;
	}

	public function register() {
		add_menu_page( 'CepCerto', 'CepCerto', 'manage_woocommerce', 'cepcerto', array( $this, 'render' ), CEPCERTO_PLUGIN_URL . 'assets/menu-icon.svg' );
		add_submenu_page( 'cepcerto', 'Painel central — CepCerto', 'Painel central', 'manage_woocommerce', 'cepcerto', array( $this, 'render' ) );

		foreach ( $this->submenu_routes() as $key => $route ) {
			if ( 'sender' === $key ) {
				continue;
			}
			add_submenu_page(
				'cepcerto',
				$route['label'] . ' — CepCerto',
				$route['label'],
				'manage_woocommerce',
				'cepcerto&tab=' . $key,
				array( $this, 'render' )
			);
		}
	}

	/** @return array<string,array{label:string,render:callable}> */
	public function submenu_routes() {
		return $this->visible_routes();
	}

	public function select_tab( $requested ) {
		$requested = is_scalar( $requested ) ? (string) $requested : '';
		return isset( $this->routes[ $requested ] ) ? $requested : 'sender';
	}

	public function render() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$requested = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'sender'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab       = $this->select_tab( $requested );
		$routes    = $this->visible_routes();
		$model     = array(
			'tab' => $tab,
			'routes' => $routes,
			'base_url' => add_query_arg( array( 'page' => 'cepcerto' ), admin_url( 'admin.php' ) ),
			'setup_complete' => (bool) call_user_func( $this->setup_provider ),
			'render' => $this->routes[ $tab ]['render'],
		);
		$view = CEPCERTO_PLUGIN_DIR . 'views/admin/page.php';
		if ( is_readable( $view ) ) {
			require $view;
		}
	}

	/** @return array */
	private function visible_routes() {
		$routes = $this->routes;
		if ( ! $this->debug_enabled( call_user_func( $this->debug_provider ) ) ) {
			unset( $routes['logs'] );
		}
		return $routes;
	}

	private function debug_enabled( $value ) {
		return in_array( $value, array( true, 1, '1', 'yes', 'true' ), true );
	}
}
