<?php

namespace SoftTent\TodoX\Assets;

defined( 'ABSPATH' ) || exit;

/**
 * Asset manager — registers and enqueues scripts/styles.
 *
 * @since 0.1.0
 */
class Manager {

	public function __construct() {
		add_action( 'init', [ $this, 'register_all' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_admin' ] );
		add_filter( 'admin_body_class', [ $this, 'add_body_class' ] );
		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_frontend' ] );
	}

	/**
	 * Add todox body class when on the plugin page.
	 *
	 * @since 0.1.0
	 *
	 * @param string $classes Space-separated body class string.
	 */
	public function add_body_class( string $classes ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['page'] ) && sanitize_text_field( wp_unslash( $_GET['page'] ) ) === \ST_TODOX_SLUG ) {
			$classes .= ' todox';
		}

		return $classes;
	}

	/**
	 * Register all scripts and styles on init — register only, do not enqueue.
	 *
	 * @since 0.1.0
	 */
	public function register_all(): void {
		$this->register_i18n_loader();
		$this->register_styles();
		$this->register_scripts();
	}

	/**
	 * Register i18n loader script (chunk translation support).
	 *
	 * Enqueuing happens in enqueue_admin() / enqueue_frontend() — not here.
	 *
	 * @since 0.1.0
	 */
	private function register_i18n_loader(): void {
		$asset_file = \ST_TODOX_DIR . '/build/i18n-loader.asset.php';

		if ( ! file_exists( $asset_file ) ) {
			return;
		}

		$asset = require $asset_file;

		wp_register_script(
			'st-todox-i18n-loader',
			\ST_TODOX_ASSETS . '/i18n-loader.js',
			$asset['dependencies'],
			$asset['version'],
			true
		);
	}

	/**
	 * Register main CSS bundle.
	 *
	 * @since 0.1.0
	 */
	private function register_styles(): void {
		$css_file = \ST_TODOX_DIR . '/build/index.css';

		if ( ! file_exists( $css_file ) ) {
			return;
		}

		wp_register_style(
			'softtent-todox',
			\ST_TODOX_ASSETS . '/index.css',
			[],
			\ST_TODOX_VERSION
		);
	}

	/**
	 * Register main JS bundle.
	 *
	 * @since 0.1.0
	 */
	private function register_scripts(): void {
		$asset_file = \ST_TODOX_DIR . '/build/index.asset.php';

		if ( ! file_exists( $asset_file ) ) {
			return;
		}

		$asset = require $asset_file;

		wp_register_script(
			'softtent-todox',
			\ST_TODOX_ASSETS . '/index.js',
			$asset['dependencies'],
			$asset['version'],
			true
		);
	}

	/**
	 * Enqueue assets only on the plugin's admin page.
	 *
	 * @since 0.1.0
	 */
	public function enqueue_admin(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! is_admin() || ! isset( $_GET['page'] ) || sanitize_text_field( wp_unslash( $_GET['page'] ) ) !== \ST_TODOX_SLUG ) {
			return;
		}

		wp_enqueue_media();
		wp_enqueue_style( 'softtent-todox' );
		wp_enqueue_script( 'softtent-todox' );

		wp_localize_script( 'softtent-todox', 'stTodoxParams', $this->get_script_data() );

		$this->maybe_enqueue_live_chat_support();
	}

	/**
	 * Enqueue assets on the frontend app page.
	 *
	 * @since 0.2.0
	 */
	public function enqueue_frontend(): void {
		if ( ! \SoftTent\TodoX\Frontend\App::is_app_page() ) {
			return;
		}

		wp_enqueue_style( 'wp-components' );
		wp_enqueue_style( 'softtent-todox' );
		wp_enqueue_script( 'softtent-todox' );
		wp_localize_script( 'softtent-todox', 'stTodoxParams', $this->get_script_data() );

		$this->maybe_enqueue_live_chat_support();
	}

	/**
	 * Inline the tawk.to live chat embed when the "Live Chat" setting is on.
	 *
	 * Attaches to the already-enqueued main script handle so it only loads
	 * where the TodoX app loads. Defaults to enabled when the option is unset.
	 *
	 * @since 0.2.4
	 */
	private function maybe_enqueue_live_chat_support(): void {
		$settings  = get_option( \SoftTent\TodoX\Helpers\Keys::SETTINGS, [] );
		$live_chat_support = isset( $settings['live_chat_support'] ) ? (bool) $settings['live_chat_support'] : true;

		if ( ! $live_chat_support ) {
			return;
		}

		$tawk_script = "var Tawk_API=Tawk_API||{},Tawk_LoadStart=new Date();"
			. "Tawk_API.onLoad=function(){"
			. "Tawk_API.setAttributes({source:'TodoX Plugin',page:window.location.href},function(err){});"
			. "};"
			. "(function(){"
			. "var s1=document.createElement('script'),s0=document.getElementsByTagName('script')[0];"
			. "s1.async=true;"
			. "s1.src='https://embed.tawk.to/6772180149e2fd8dfe005081/1igaqriis';"
			. "s1.charset='UTF-8';"
			. "s1.setAttribute('crossorigin','*');"
			. "s0.parentNode.insertBefore(s1,s0);"
			. "})();";

		wp_add_inline_script( 'softtent-todox', $tawk_script );
	}

	/**
	 * Build the data object passed to the React app.
	 *
	 * @since 0.1.0
	 *
	 * @return array<string, mixed>
	 */
	private function get_script_data(): array {
		$current_user = wp_get_current_user();

		return apply_filters(
			'st_todox_script_data',
			[
				'nonce'        => wp_create_nonce( 'wp_rest' ),
				'isLoggedIn'   => is_user_logged_in(),
				'restUrl'      => esc_url_raw( rest_url() ),
				'adminUrl'     => esc_url_raw( admin_url() ),
				'pluginUrl'    => esc_url_raw( \ST_TODOX_URL ),
				'version'      => \ST_TODOX_VERSION,
				'isPro'        => \SoftTent\TodoX\Helpers\Pro::is_active(),
				'proInstalled' => \SoftTent\TodoX\Helpers\Pro::is_installed(),
				'features'     => \SoftTent\TodoX\Helpers\Pro::features(),
				'limits'       => \SoftTent\TodoX\Helpers\Pro::limits(),
				'upgradeUrl'   => \SoftTent\TodoX\Helpers\Pro::upgrade_url(),
				'currentUser'  => [
					'id'     => $current_user->ID,
					'name'   => $current_user->display_name,
					'email'  => $current_user->user_email,
					'avatar' => get_avatar_url( $current_user->ID, [ 'size' => 64 ] ),
					'roles'  => $current_user->roles,
				],
			]
		);
	}
}
