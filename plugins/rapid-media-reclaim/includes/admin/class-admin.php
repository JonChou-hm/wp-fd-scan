<?php
/**
 * Admin screen (Media → Rapid Media Reclaim) and plugin list link.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner\Admin;

use SafeMediaCleaner\Index;
use SafeMediaCleaner\Plugin;
use SafeMediaCleaner\Rest\Controller;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Admin service. */
final class Admin {

	const SLUG = 'rapid-media-reclaim';

	/**
	 * Hook suffix of our screen, set when the page is registered.
	 *
	 * @var string
	 */
	private $hook = '';

	/**
	 * Register WordPress hooks.
	 */
	public function init(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SAFE_MEDIA_CLEANER_FILE ), array( $this, 'action_links' ) );

		( new Media_Library() )->init();
	}

	/**
	 * Return the cleanup admin page URL.
	 *
	 * @param array $args Args.
	 */
	public static function page_url( array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'upload.php' ) );
	}

	/**
	 * Register the media cleanup admin page.
	 */
	public function add_page(): void {
		$this->hook = (string) add_media_page(
			__( 'Rapid Media Reclaim', 'rapid-media-reclaim' ),
			__( 'Rapid Media Reclaim', 'rapid-media-reclaim' ),
			Plugin::capability(),
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Add the plugin settings action link.
	 *
	 * @param array $links Links.
	 */
	public function action_links( array $links ): array {
		if ( current_user_can( Plugin::capability() ) ) {
			array_unshift(
				$links,
				sprintf( '<a href="%s">%s</a>', esc_url( self::page_url() ), esc_html__( 'Open', 'rapid-media-reclaim' ) )
			);
		}
		return $links;
	}

	/**
	 * Render the authorized cleanup admin screen.
	 */
	public function render(): void {
		if ( ! current_user_can( Plugin::capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'rapid-media-reclaim' ) );
		}
		require SAFE_MEDIA_CLEANER_PATH . 'admin/views/app.php';
	}

	/**
	 * Enqueue the assets needed by this screen.
	 *
	 * @param string $hook Hook.
	 */
	public function enqueue( string $hook ): void {
		if ( ! $this->hook || $hook !== $this->hook ) {
			return;
		}

		wp_enqueue_style( 'rapid-media-reclaim-app', SAFE_MEDIA_CLEANER_URL . 'assets/css/app.css', array(), self::asset_version( 'assets/css/app.css' ) );

		$deps = array( 'wp-api-fetch', 'wp-i18n' );
		foreach ( array( 'util', 'ui', 'app' ) as $name ) {
			$handle = 'rapid-media-reclaim-' . $name;
			wp_enqueue_script( $handle, SAFE_MEDIA_CLEANER_URL . 'assets/js/' . $name . '.js', $deps, self::asset_version( 'assets/js/' . $name . '.js' ), true );
			wp_set_script_translations( $handle, 'rapid-media-reclaim', SAFE_MEDIA_CLEANER_PATH . 'languages' );
			$deps = array( $handle );
		}

		wp_add_inline_script( 'rapid-media-reclaim-util', 'window.safeMediaCleanerBoot = ' . wp_json_encode( $this->boot_data() ) . ';', 'before' );
	}

	/**
	 * Everything the first paint needs, so the screen never opens on a spinner.
	 */
	private function boot_data(): array {
		$payload = Controller::summary_payload();
		$initial = null;
		if ( ! empty( $payload['summary']['scanned'] ) ) {
			$initial = array(
				'query'  => Controller::default_query( 'unused' ),
				'result' => Index::query( Controller::default_query( 'unused' ) ),
			);
		}

		return array(
			'version'    => SAFE_MEDIA_CLEANER_VERSION,
			'restPath'   => '/' . Controller::NS,
			'locale'     => str_replace( '_', '-', get_user_locale() ),
			'pageUrl'    => self::page_url(),
			'reviewUrl'  => 'https://wordpress.org/support/plugin/rapid-media-reclaim/reviews/#new-post',
			'sourceUrl'  => 'https://wordpress.org/plugins/rapid-media-reclaim/',
			'maxIds'     => Controller::MAX_IDS,
			'maxFileIds' => Controller::MAX_FILE_IDS,
			'maxSelect'  => Controller::MAX_SELECT,
			'summary'    => $payload['summary'],
			'scan'       => $payload['scan'],
			'settings'   => $payload['settings'],
			'initial'    => $initial,
		);
	}

	/**
	 * Plugin version plus file time, so browsers never keep a stale asset after an update.
	 *
	 * @param string $relative Relative.
	 */
	public static function asset_version( string $relative ): string {
		$time = @filemtime( SAFE_MEDIA_CLEANER_PATH . $relative ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		return $time ? SAFE_MEDIA_CLEANER_VERSION . '.' . $time : SAFE_MEDIA_CLEANER_VERSION;
	}
}
