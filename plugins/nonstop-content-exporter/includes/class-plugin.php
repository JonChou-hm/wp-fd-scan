<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Plugin bootstrap singleton — wires hooks, enqueues assets, exposes upgrade_url().
 */
class WPEXPC_Plugin {

	private static ?self $instance = null;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		new WPEXPC_Admin();
		new WPEXPC_Settings();
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
		add_filter( 'plugin_action_links_' . plugin_basename( WPEXPC_FILE ), [ $this, 'action_links' ] );
	}

	public function enqueue_assets( string $hook ): void {
		if ( false === strpos( $hook, WPEXPC_SLUG ) ) return;

		wp_enqueue_style(
			'wpexpc-admin',
			WPEXPC_URL . 'assets/css/admin.css',
			[ 'dashicons' ],
			WPEXPC_VERSION
		);
		wp_enqueue_script(
			'wpexpc-admin',
			WPEXPC_URL . 'assets/js/admin.js',
			[ 'jquery' ],
			WPEXPC_VERSION,
			true
		);
		wp_localize_script( 'wpexpc-admin', 'wpexpc', [
			'ajaxurl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( WPEXPC_Admin::AJAX_NONCE ),
			'strings' => [
				'noSelection'  => __( 'Please select at least one item to export.', 'nonstop-content-exporter' ),
				'loadingPosts' => __( 'Loading…', 'nonstop-content-exporter' ),
				'loadError'    => __( 'Could not load items. Please try again.', 'nonstop-content-exporter' ),
				'noItems'      => __( 'No published items found.', 'nonstop-content-exporter' ),
			],
		] );
	}

	public function action_links( array $links ): array {
		array_unshift(
			$links,
			'<a href="' . esc_url( admin_url( 'tools.php?page=' . WPEXPC_SLUG ) ) . '">'
				. esc_html__( 'Export', 'nonstop-content-exporter' )
				. '</a>'
		);
		$links[] = '<a href="' . esc_url( self::upgrade_url() ) . '" style="color:#d63638;font-weight:600;">'
			. esc_html__( 'Upgrade to Pro', 'nonstop-content-exporter' )
			. '</a>';
		return $links;
	}

	/**
	 * URL for the Pro upgrade — the plugin's marketing/landing page.
	 * (The free edition bundles no licensing SDK.)
	 */
	public static function upgrade_url(): string {
		return defined( 'WPEXPC_PRO_URL' ) ? WPEXPC_PRO_URL : 'https://nonstopdev.us/plugin/nonstop-content-exporter/';
	}
}
