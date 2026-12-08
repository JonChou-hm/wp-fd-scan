<?php
/**
 * Base admin screen. Registers the menu item, loads assets only on its own screen,
 * and routes POSTs with a verified nonce to handle_post().
 *
 * @package Flowvia\AutoPrintPackingSlips
 */

namespace Flowvia\AutoPrintPackingSlips\Framework\Admin;

use Flowvia\AutoPrintPackingSlips\Framework\Plugin;

defined( 'ABSPATH' ) || exit;

abstract class AdminPage {

	protected string $hook_suffix = '';

	public function __construct( protected Plugin $plugin ) {}

	/** Page slug (?page=...). */
	abstract public function slug(): string;

	abstract public function title(): string;

	abstract public function render(): void;

	public function menu_title(): string {
		return $this->title();
	}

	/** Parent menu slug for a submenu (e.g. "options-general.php" or another page slug); null for a top-level menu. */
	public function parent(): ?string {
		return null;
	}

	public function capability(): string {
		return $this->plugin->capability();
	}

	public function icon(): string {
		return 'dashicons-admin-generic';
	}

	public function position(): ?int {
		return null;
	}

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
	}

	public function add_menu(): void {
		$parent = $this->parent();

		$this->hook_suffix = (string) ( null === $parent
			? add_menu_page( $this->title(), $this->menu_title(), $this->capability(), $this->slug(), array( $this, 'render' ), $this->icon(), $this->position() )
			: add_submenu_page( $parent, $this->title(), $this->menu_title(), $this->capability(), $this->slug(), array( $this, 'render' ), $this->position() ) );

		if ( $this->hook_suffix ) {
			add_action( 'load-' . $this->hook_suffix, array( $this, 'load' ) );
		}
	}

	/** Runs before output on this screen only. */
	public function load(): void {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		$this->plugin->brand()->activate();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified below.
		if ( 'POST' === sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) && isset( $_POST[ $this->nonce_field() ] ) ) {
			check_admin_referer( $this->nonce_action(), $this->nonce_field() );
			if ( ! current_user_can( $this->capability() ) ) {
				wp_die( esc_html__( 'You are not allowed to do that.', 'flowvia-auto-print-packing-slips' ), 403 );
			}
			$this->handle_post();
		}
	}

	/** Override to handle form submissions (nonce + capability already verified). */
	protected function handle_post(): void {}

	public function enqueue(): void {
		$this->plugin->assets()->style( 'admin', 'assets/css/admin.css' );
		$this->plugin->assets()->script(
			'admin',
			'assets/js/admin.js',
			array( 'wp-api-fetch' ),
			array(
				'restNamespace' => $this->plugin->rest_namespace(),
				'nonce'         => wp_create_nonce( 'wp_rest' ),
			)
		);
	}

	/** Branded page header (logo, page title, version, documentation + support links). */
	public function brand_header( string $title = '' ): void {
		$this->plugin->brand()->header( '' !== $title ? $title : $this->title() );

		/**
		 * Fires after the branded header of a plugin screen, e.g. to print tabs.
		 *
		 * @param AdminPage $page
		 */
		do_action( 'flowvia_auto_print_packing_slips_after_page_header', $this );
	}

	public function url( array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => $this->slug() ), $args ), admin_url( 'admin.php' ) );
	}

	protected function nonce_action(): string {
		return $this->plugin->prefix() . '_' . $this->slug();
	}

	protected function nonce_field(): string {
		return '_' . $this->plugin->prefix() . '_nonce';
	}

	/** Echo inside <form method="post">. */
	protected function nonce(): void {
		wp_nonce_field( $this->nonce_action(), $this->nonce_field() );
	}

	protected function redirect_back( array $args = array() ): never {
		wp_safe_redirect( $this->url( $args ) );
		exit;
	}
}
