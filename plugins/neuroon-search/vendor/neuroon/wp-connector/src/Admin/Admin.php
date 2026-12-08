<?php

namespace Neuroon\Connector\Admin;

defined( 'ABSPATH' ) || exit;

final class Admin {
	public const NOTICE        = 'nrn_connector_admin_notice';
	private const LEGACY_PAGES = array( 'mail' => Menu::MAIL );

	private $screen;
	private $actions;
	private $sections = array();
	private $pages    = array();

	public function __construct( Screen $screen, Actions $actions ) {
		$this->screen  = $screen;
		$this->actions = $actions;
	}

	public function boot(): void {
		add_action( 'init', array( $this, 'register_core_sections' ), 2 );
		add_action( 'admin_menu', array( Menu::class, 'ensure_parent' ), 9 );
		add_action( 'admin_menu', array( $this, 'register_legacy_pages' ), 10 );
		add_action( 'admin_menu', array( $this, 'register_connection_page' ), 10 );
		add_action( 'admin_menu', array( Menu::class, 'tidy' ), 999 );
		add_action( 'admin_post_nrn_connector_accept', array( $this, 'handle_accept' ) );
		add_action( 'admin_post_nrn_connector_revoke', array( $this, 'handle_revoke' ) );
		add_action( 'admin_post_nrn_connector_refresh', array( $this, 'handle_refresh' ) );
		add_action( 'admin_post_nrn_connector_connect', array( $this, 'handle_connect' ) );
		add_action( 'admin_post_nrn_connector_disconnect', array( $this, 'handle_disconnect' ) );
		add_action( 'admin_post_nrn_connector_site_copy', array( $this, 'handle_site_copy' ) );
		add_action( 'admin_notices', array( $this, 'show_notice' ) );
		add_action( 'admin_notices', array( $this, 'show_site_url_notice' ) );
	}

	public function register_core_sections(): void {
		$this->add_section( 'capabilities', __( 'What your plan allows', 'neuroon-connector' ), array( $this->screen, 'render_capabilities' ) );
	}

	public function add_section( string $slug, string $title, callable $render, bool $wide = false, ?string $page = null ): void {
		$this->sections[ $slug ] = array(
			'title'  => $title,
			'render' => $render,
			'wide'   => $wide,
			'page'   => $page ?? ( self::LEGACY_PAGES[ $slug ] ?? null ),
		);
	}

	public function sections(): array {
		return $this->sections;
	}

	public function add_page( string $page, string $label, callable $content ): void {
		$this->pages[ $page ] = true;
		add_submenu_page(
			Menu::PARENT,
			$label,
			$label,
			Menu::CAPABILITY,
			$page,
			function () use ( $page, $label, $content ) {
				$this->render_page( $page, $label, $content );
			}
		);
	}

	public function register_connection_page(): void {
		add_submenu_page(
			Menu::PARENT,
			__( 'Neuroon connection', 'neuroon-connector' ),
			__( 'Neuroon connection', 'neuroon-connector' ),
			Menu::CAPABILITY,
			Menu::CONNECTION_PAGE,
			function () {
				$this->render_connection_page();
			}
		);
	}

	public function render_connection_page(): void {
		$this->actions->open_screen();
		echo '<div class="wrap"><h1>' . esc_html__( 'Neuroon connection', 'neuroon-connector' ) . '</h1>';
		$this->screen->render_connection_page();
		echo '</div>';
	}

	public function register_legacy_pages(): void {
		if ( isset( $this->pages[ Menu::MAIL ] ) ) {
			return;
		}
		foreach ( $this->sections as $section ) {
			if ( Menu::MAIL === $section['page'] ) {
				$this->add_page( Menu::MAIL, __( 'Mail', 'neuroon-connector' ), static function () {} );
				return;
			}
		}
	}

	public function render_page( string $page, string $title, callable $content ): void {
		echo '<div class="wrap"><h1>' . esc_html( $title ) . '</h1>';
		$this->render_gem_header( $page );
		call_user_func( $content );
		$this->render_gem_sections( $page );
		echo '</div>';
	}

	public function render_gem_header( string $page ): void {
		$this->actions->open_screen();
		$this->screen->render_header( Menu::SEARCH === $page );
	}

	public function render_connect_block(): void {
		$this->screen->render_connect_block();
	}

	public function render_gem_sections( string $page ): void {
		if ( ! $this->screen->is_connected() ) {
			return;
		}
		$first = Menu::first_gem();
		foreach ( $this->sections as $section ) {
			$owned = null === $section['page'] ? $first === $page : $section['page'] === $page;
			if ( ! $owned ) {
				continue;
			}
			echo '<div class="card"' . ( $section['wide'] ? ' style="max-width:none"' : '' ) . '><h2>' . esc_html( $section['title'] ) . '</h2>';
			call_user_func( $section['render'] );
			echo '</div>';
		}
	}

	public function handle_accept(): void {
		$this->require_capability();
		check_admin_referer( 'nrn_connector_accept', 'nrn_connector_nonce' );
		$post = array(
			'nrn_connector_accept_notice'  => isset( $_POST['nrn_connector_accept_notice'] ) ? sanitize_text_field( wp_unslash( $_POST['nrn_connector_accept_notice'] ) ) : '',
			'nrn_connector_notice_version' => isset( $_POST['nrn_connector_notice_version'] ) ? sanitize_text_field( wp_unslash( $_POST['nrn_connector_notice_version'] ) ) : '',
		);
		$return = isset( $_POST['nrn_connector_return'] ) ? sanitize_key( wp_unslash( $_POST['nrn_connector_return'] ) ) : '';
		$notice = $this->actions->accept( $post, get_current_user_id() );
		$this->finish( $notice, $this->return_gem_after_accept( $notice, $return ) );
	}

	private function return_gem_after_accept( array $notice, string $return ): string {
		if ( 'success' !== $notice['type'] || ! in_array( $return, Menu::GEMS, true ) ) {
			return '';
		}
		return Menu::return_url( $return );
	}

	public function handle_revoke(): void {
		$this->guard( 'nrn_connector_revoke' );
		$this->finish( $this->actions->revoke() );
	}

	public function handle_refresh(): void {
		$this->guard( 'nrn_connector_refresh' );
		$this->finish( $this->actions->refresh_capabilities() );
	}

	public function handle_connect(): void {
		$this->require_capability();
		check_admin_referer( 'nrn_connector_connect', 'nrn_connector_nonce' );
		$key = isset( $_POST['nrn_connector_api_key'] ) ? sanitize_text_field( wp_unslash( $_POST['nrn_connector_api_key'] ) ) : '';
		$this->finish( $this->actions->connect( array( 'nrn_connector_api_key' => $key ) ) );
	}

	public function handle_disconnect(): void {
		$this->guard( 'nrn_connector_disconnect' );
		$this->finish( $this->actions->disconnect() );
	}

	public function handle_site_copy(): void {
		$this->guard( 'nrn_connector_site_copy' );
		$this->finish( $this->actions->site_copy() );
	}

	public function show_site_url_notice(): void {
		if ( ! current_user_can( Menu::CAPABILITY ) || ! $this->on_neuroon_screen() ) {
			return;
		}
		$this->screen->render_site_url_notice();
	}

	private function on_neuroon_screen(): bool {
		$screen = get_current_screen();
		if ( null !== $screen && 'dashboard' === $screen->id ) {
			return true;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only check of the page being shown
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		return 0 === strpos( $page, Menu::PARENT );
	}

	public function show_notice(): void {
		$notice = get_transient( self::NOTICE );
		if ( ! is_array( $notice ) ) {
			return;
		}
		delete_transient( self::NOTICE );
		echo '<div class="notice notice-' . esc_attr( $notice['type'] ) . ' is-dismissible"><p>' . esc_html( $notice['message'] );
		if ( isset( $notice['link'] ) ) {
			echo ' <a href="' . esc_url( $notice['link']['url'] ) . '">' . esc_html( $notice['link']['text'] ) . '</a>';
		}
		echo '</p></div>';
	}

	public function guard( string $action ): void {
		$this->require_capability();
		check_admin_referer( $action, 'nrn_connector_nonce' );
	}

	private function require_capability(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to perform this action.', 'neuroon-connector' ) );
		}
	}

	public function finish( array $notice, string $target = '' ): void {
		set_transient( self::NOTICE, $notice, 45 );
		if ( '' !== $target ) {
			wp_safe_redirect( $target );
			exit;
		}
		$back = wp_get_referer();
		wp_safe_redirect( false === $back ? Menu::gem_url( Menu::PARENT ) : $back );
		exit;
	}
}
