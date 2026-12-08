<?php
/**
 * Heartbeat — daily reverse sync that pushes site health snapshot to SaaS.
 *
 * Phase 6C: Runs via wp-cron once every 24 hours. Captures site state
 * (plugin versions, theme, PHP, WP, page counts) and sends to backend.
 *
 * Enables proactive alerts: theme changed, plugin deactivated, critical
 * plugin added/removed. Also verifies our fixes are still live.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Autorankme_Heartbeat {

	const CRON_HOOK    = 'autorankme_heartbeat';
	const LAST_KEY     = 'autorankme_last_heartbeat';
	const INTERVAL     = 'autorankme_daily';

	/**
	 * Schedule the daily heartbeat if not already scheduled.
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time(), self::INTERVAL, self::CRON_HOOK );
		}
	}

	/**
	 * Remove the scheduled heartbeat (on plugin deactivation).
	 */
	public static function unschedule(): void {
		$timestamp = wp_next_scheduled( self::CRON_HOOK );
		if ( $timestamp ) {
			wp_unschedule_event( $timestamp, self::CRON_HOOK );
		}
	}

	/**
	 * Register our custom cron interval.
	 */
	public static function add_cron_interval( array $schedules ): array {
		$schedules[ self::INTERVAL ] = array(
			'interval' => DAY_IN_SECONDS,
			'display'  => 'AutoRankMe Daily Heartbeat',
		);
		return $schedules;
	}

	/**
	 * Execute the heartbeat — collect and send site snapshot.
	 */
	public static function run(): void {
		$snapshot = self::collect_snapshot();
		$previous = get_option( self::LAST_KEY, array() );

		// Detect changes since last heartbeat
		$changes = self::detect_changes( $previous, $snapshot );

		// Send to backend
		$client = new Autorankme_API_Client();
		$site_id = Autorankme_Plugin::get_site_id();
		if ( $site_id ) {
			$client->post( "/api/sites/{$site_id}/heartbeat", array(
				'snapshot' => $snapshot,
				'changes'  => $changes,
				'sent_at'  => gmdate( 'c' ),
			) );
		}

		// Store for next comparison
		update_option( self::LAST_KEY, $snapshot, false );
	}

	/**
	 * Collect the full site health snapshot.
	 */
	public static function collect_snapshot(): array {
		// Active plugins
		$active_plugins = array();
		foreach ( get_option( 'active_plugins', array() ) as $plugin_file ) {
			$data = get_plugin_data( WP_PLUGIN_DIR . '/' . $plugin_file, false, false );
			$active_plugins[] = array(
				'file'    => $plugin_file,
				'name'    => $data['Name'] ?? $plugin_file,
				'version' => $data['Version'] ?? 'unknown',
			);
		}

		// Theme
		$theme = wp_get_theme();
		$parent = $theme->parent();

		// Post/page counts
		$post_counts = array();
		foreach ( array( 'post', 'page' ) as $type ) {
			$counts = wp_count_posts( $type );
			$post_counts[ $type ] = array(
				'publish' => $counts->publish ?? 0,
				'draft'   => $counts->draft ?? 0,
				'total'   => array_sum( (array) $counts ),
			);
		}

		// SEO plugin detection
		$seo_plugin = 'none';
		if ( defined( 'WPSEO_VERSION' ) ) $seo_plugin = 'yoast';
		elseif ( class_exists( 'RankMath' ) ) $seo_plugin = 'rankmath';
		elseif ( defined( 'SEOPRESS_VERSION' ) ) $seo_plugin = 'seopress';

		// Cache plugin detection
		require_once AUTORANKME_PLUGIN_DIR . 'includes/class-cache-flusher.php';
		$cache_info = Autorankme_Cache_Flusher::detect();

		// Page builder
		require_once AUTORANKME_PLUGIN_DIR . 'includes/class-page-builder-detector.php';
		$page_builder = Autorankme_Page_Builder_Detector::detect();

		// CWV settings
		require_once AUTORANKME_PLUGIN_DIR . 'includes/class-cwv-optimizer.php';
		$cwv_settings = Autorankme_CWV_Optimizer::get_settings();

		return array(
			'plugin_version'  => AUTORANKME_VERSION,
			'wp_version'      => get_bloginfo( 'version' ),
			'php_version'     => PHP_VERSION,
			'site_url'        => home_url(),
			'admin_email'     => get_option( 'admin_email' ),
			'theme'           => array(
				'name'    => $theme->get( 'Name' ),
				'version' => $theme->get( 'Version' ),
				'parent'  => $parent ? $parent->get( 'Name' ) : null,
			),
			'page_builder'    => $page_builder,
			'seo_plugin'      => $seo_plugin,
			'cache_plugin'    => $cache_info['plugin'],
			'active_plugins'  => $active_plugins,
			'post_counts'     => $post_counts,
			'cwv_settings'    => $cwv_settings,
			'is_multisite'    => is_multisite(),
			'memory_limit'    => WP_MEMORY_LIMIT,
			'ssl_enabled'     => is_ssl(),
			'collected_at'    => gmdate( 'c' ),
		);
	}

	/**
	 * Detect significant changes between two snapshots.
	 *
	 * @return array List of { type, severity, detail } change records
	 */
	private static function detect_changes( array $previous, array $current ): array {
		if ( empty( $previous ) ) return array(); // First heartbeat, no comparison

		$changes = array();

		// Theme changed
		$prev_theme = $previous['theme']['name'] ?? '';
		$curr_theme = $current['theme']['name'] ?? '';
		if ( $prev_theme && $curr_theme && $prev_theme !== $curr_theme ) {
			$changes[] = array(
				'type'     => 'theme_changed',
				'severity' => 'warning',
				'detail'   => "Theme changed from '{$prev_theme}' to '{$curr_theme}'. SEO settings may need review.",
			);
		}

		// SEO plugin changed
		$prev_seo = $previous['seo_plugin'] ?? 'none';
		$curr_seo = $current['seo_plugin'] ?? 'none';
		if ( $prev_seo !== $curr_seo ) {
			$changes[] = array(
				'type'     => 'seo_plugin_changed',
				'severity' => $curr_seo === 'none' ? 'critical' : 'warning',
				'detail'   => "SEO plugin changed from '{$prev_seo}' to '{$curr_seo}'.",
			);
		}

		// Cache plugin changed
		$prev_cache = $previous['cache_plugin'] ?? 'none';
		$curr_cache = $current['cache_plugin'] ?? 'none';
		if ( $prev_cache !== $curr_cache ) {
			$changes[] = array(
				'type'     => 'cache_plugin_changed',
				'severity' => 'info',
				'detail'   => "Cache plugin changed from '{$prev_cache}' to '{$curr_cache}'.",
			);
		}

		// Plugins added or removed
		$prev_plugins = array_column( $previous['active_plugins'] ?? array(), 'name' );
		$curr_plugins = array_column( $current['active_plugins'] ?? array(), 'name' );
		$added = array_diff( $curr_plugins, $prev_plugins );
		$removed = array_diff( $prev_plugins, $curr_plugins );

		foreach ( $added as $p ) {
			$changes[] = array( 'type' => 'plugin_added', 'severity' => 'info', 'detail' => "Plugin added: {$p}" );
		}
		foreach ( $removed as $p ) {
			$sev = ( stripos( $p, 'autorankme' ) !== false ) ? 'critical' : 'info';
			$changes[] = array( 'type' => 'plugin_removed', 'severity' => $sev, 'detail' => "Plugin removed: {$p}" );
		}

		// PHP version changed
		if ( ( $previous['php_version'] ?? '' ) !== ( $current['php_version'] ?? '' ) ) {
			$changes[] = array(
				'type'     => 'php_version_changed',
				'severity' => 'info',
				'detail'   => "PHP version changed to {$current['php_version']}",
			);
		}

		// SSL status changed
		if ( isset( $previous['ssl_enabled'] ) && $previous['ssl_enabled'] !== $current['ssl_enabled'] ) {
			$changes[] = array(
				'type'     => 'ssl_changed',
				'severity' => $current['ssl_enabled'] ? 'info' : 'critical',
				'detail'   => $current['ssl_enabled'] ? 'SSL enabled' : 'SSL disabled!',
			);
		}

		return $changes;
	}

	/**
	 * Get the last heartbeat snapshot (for display in settings/debug).
	 */
	public static function get_last(): array {
		return get_option( self::LAST_KEY, array() );
	}
}

// Register cron interval
add_filter( 'cron_schedules', array( 'Autorankme_Heartbeat', 'add_cron_interval' ) );

// Register heartbeat action
add_action( Autorankme_Heartbeat::CRON_HOOK, array( 'Autorankme_Heartbeat', 'run' ) );
