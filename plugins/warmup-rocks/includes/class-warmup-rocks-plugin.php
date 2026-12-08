<?php
/**
 * Change detection and scheduled warming.
 *
 * @package WarmupRocks
 */

defined( 'ABSPATH' ) || exit;

final class Warmup_Rocks_Plugin {
	const CRON_HOOK = 'warmup_rocks_trigger_warming';
	const OPTION_AUTO = 'warmup_rocks_auto_warm';
	const OPTION_LAST_RESULT = 'warmup_rocks_last_result';
	const OPTION_INSTALLED_AT = 'warmup_rocks_installed_at';
	const OPTION_REVIEW_STATE = 'warmup_rocks_review_state';
	const DELAY_SECONDS = 90;

	private static $instance;

	public static function instance() {
		if ( ! self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_option( self::OPTION_INSTALLED_AT, time() );
		add_action( 'save_post', array( $this, 'on_save_post' ), 20, 3 );
		add_action( 'deleted_post', array( $this, 'schedule_content_change' ) );
		add_action( 'transition_post_status', array( $this, 'on_status_change' ), 20, 3 );
		add_action( 'created_term', array( $this, 'schedule_content_change' ) );
		add_action( 'edited_term', array( $this, 'schedule_content_change' ) );
		add_action( 'delete_term', array( $this, 'schedule_content_change' ) );
		add_action( 'switch_theme', array( $this, 'schedule_site_change' ) );
		add_action( 'activated_plugin', array( $this, 'schedule_site_change' ) );
		add_action( 'deactivated_plugin', array( $this, 'schedule_site_change' ) );
		add_action( 'upgrader_process_complete', array( $this, 'schedule_site_change' ) );
		add_action( self::CRON_HOOK, array( $this, 'run_scheduled_warming' ) );

		if ( is_admin() ) {
			new Warmup_Rocks_Admin();
		}
	}

	public static function activate() {
		add_option( self::OPTION_AUTO, '1' );
		add_option( self::OPTION_INSTALLED_AT, time() );
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/** Detect public sitemap endpoints exposed by WordPress or Yoast SEO. */
	public static function detected_sitemaps() {
		$urls = array();
		if ( defined( 'WPSEO_VERSION' ) ) {
			$urls[] = home_url( '/sitemap_index.xml' );
		}
		if ( function_exists( 'wp_sitemaps_get_server' ) ) {
			$urls[] = home_url( '/wp-sitemap.xml' );
		}
		return array_values( array_unique( array_map( 'esc_url_raw', $urls ) ) );
	}

	public function on_save_post( $post_id, $post, $update ) {
		unset( $update );
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || 'publish' !== $post->post_status ) {
			return;
		}
		if ( ! is_post_type_viewable( $post->post_type ) ) {
			return;
		}
		$this->schedule( 'content' );
	}

	public function on_status_change( $new_status, $old_status, $post ) {
		if ( $new_status === $old_status || ( 'publish' !== $new_status && 'publish' !== $old_status ) || ! is_post_type_viewable( $post->post_type ) ) {
			return;
		}
		$this->schedule( 'status' );
	}

	public function schedule_content_change() {
		$this->schedule( 'content' );
	}

	public function schedule_site_change() {
		$this->schedule( 'site' );
	}

	private function schedule( $reason ) {
		if ( '1' !== get_option( self::OPTION_AUTO, '1' ) || ! Warmup_Rocks_API::hook_url() ) {
			return;
		}
		if ( wp_next_scheduled( self::CRON_HOOK ) ) {
			return;
		}
		wp_schedule_single_event( time() + self::DELAY_SECONDS, self::CRON_HOOK, array( sanitize_key( $reason ) ) );
	}

	public function run_scheduled_warming( $reason = 'wordpress-change' ) {
		$result = Warmup_Rocks_API::trigger( $reason );
		update_option(
			self::OPTION_LAST_RESULT,
			array(
				'time'    => time(),
				'success' => ! is_wp_error( $result ),
				'message' => is_wp_error( $result ) ? $result->get_error_message() : self::result_message( $result ),
			),
			false
		);
	}

	private static function result_message( $result ) {
		if ( ! empty( $result['runId'] ) ) {
			return sprintf( /* translators: %d: warming run ID. */ __( 'Run #%d started.', 'warmup-rocks' ), (int) $result['runId'] );
		}
		if ( ! empty( $result['skipped'] ) ) {
			return sprintf( /* translators: %s: skip reason. */ __( 'No new run: %s.', 'warmup-rocks' ), sanitize_text_field( $result['skipped'] ) );
		}
		return __( 'Warming request accepted.', 'warmup-rocks' );
	}
}
