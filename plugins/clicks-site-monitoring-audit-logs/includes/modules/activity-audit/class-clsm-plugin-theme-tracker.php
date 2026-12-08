<?php
/**
 * Plugin, Theme, and Core lifecycle tracker.
 *
 * @link       https://clicks.com.pk/clicks-site-monitoring-audit-logs
 * @since      1.0.0
 * @package    Clicks_Site_Monitoring_And_Audit_Logs\Modules\Activity_Audit
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Class CLSM_Plugin_Theme_Tracker
 *
 * Logs installation, activation, deactivation, and updates of plugins and themes.
 */
class CLSM_Plugin_Theme_Tracker {

	/**
	 * Log plugin activation.
	 *
	 * @param string $plugin       Path to the plugin file, relative to the plugins directory.
	 * @param bool   $network_wide Whether the plugin is activated network-wide.
	 */
	public function log_plugin_activation( $plugin, $network_wide ) {
		global $wpdb;

		$table_name = $wpdb->prefix . 'clsm_activity_log';
		$actor_id   = get_current_user_id();
		$plugin_dir = dirname( $plugin );
		$slug       = ( $plugin_dir !== '.' ) ? $plugin_dir : $plugin;
		$now        = current_time( 'mysql', 1 );

		$desc = sprintf(
			/* translators: %s: Plugin path or slug */
			__( 'Plugin "%s" was activated.', 'clicks-site-monitoring-audit-logs' ),
			$slug
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			$table_name,
			array(
				'event_type'  => 'plugin_activated',
				'user_id'     => $actor_id ? $actor_id : null,
				'ip_address'  => $this->get_ip_address(),
				'user_agent'  => $this->get_user_agent(),
				'description' => $desc,
				'meta'        => wp_json_encode( array( 'plugin' => $plugin, 'network_wide' => $network_wide ) ),
				'created_at'  => $now,
			),
			array( '%s', '%d', '%s', '%s', '%s', '%s', '%s' )
		);

		CLSM_Alert_Manager::trigger_alert( 'plugin_theme', $desc, array( 'plugin' => $slug, 'action' => 'activated' ) );
	}

	/**
	 * Log plugin deactivation.
	 *
	 * @param string $plugin       Path to the plugin file, relative to the plugins directory.
	 * @param bool   $network_wide Whether the plugin is deactivated network-wide.
	 */
	public function log_plugin_deactivation( $plugin, $network_wide ) {
		global $wpdb;

		$table_name = $wpdb->prefix . 'clsm_activity_log';
		$actor_id   = get_current_user_id();
		$plugin_dir = dirname( $plugin );
		$slug       = ( $plugin_dir !== '.' ) ? $plugin_dir : $plugin;
		$now        = current_time( 'mysql', 1 );

		$desc = sprintf(
			/* translators: %s: Plugin path or slug */
			__( 'Plugin "%s" was deactivated.', 'clicks-site-monitoring-audit-logs' ),
			$slug
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			$table_name,
			array(
				'event_type'  => 'plugin_deactivated',
				'user_id'     => $actor_id ? $actor_id : null,
				'ip_address'  => $this->get_ip_address(),
				'user_agent'  => $this->get_user_agent(),
				'description' => $desc,
				'meta'        => wp_json_encode( array( 'plugin' => $plugin, 'network_wide' => $network_wide ) ),
				'created_at'  => $now,
			),
			array( '%s', '%d', '%s', '%s', '%s', '%s', '%s' )
		);

		CLSM_Alert_Manager::trigger_alert( 'plugin_theme', $desc, array( 'plugin' => $slug, 'action' => 'deactivated' ) );
	}

	/**
	 * Log theme switches.
	 *
	 * @param string   $new_name  Name of the new theme.
	 * @param WP_Theme $new_theme WP_Theme object of the new theme.
	 */
	public function log_theme_switch( $new_name, $new_theme ) {
		global $wpdb;

		$table_name = $wpdb->prefix . 'clsm_activity_log';
		$actor_id   = get_current_user_id();
		$stylesheet = $new_theme->get_stylesheet();
		$now        = current_time( 'mysql', 1 );

		$desc = sprintf(
			/* translators: %s: Theme name */
			__( 'Theme switched to "%s".', 'clicks-site-monitoring-audit-logs' ),
			$new_name
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			$table_name,
			array(
				'event_type'  => 'theme_switched',
				'user_id'     => $actor_id ? $actor_id : null,
				'ip_address'  => $this->get_ip_address(),
				'user_agent'  => $this->get_user_agent(),
				'description' => $desc,
				'meta'        => wp_json_encode( array( 'theme_name' => $new_name, 'theme_slug' => $stylesheet ) ),
				'created_at'  => $now,
			),
			array( '%s', '%d', '%s', '%s', '%s', '%s', '%s' )
		);

		CLSM_Alert_Manager::trigger_alert( 'plugin_theme', $desc, array( 'theme' => $new_name, 'action' => 'switched' ) );
	}

	/**
	 * Log completed upgrades (plugin, theme, core).
	 *
	 * @param object $upgrader WP_Upgrader instance.
	 * @param array  $options  Array of upgrade parameters.
	 */
	public function log_upgrades( $upgrader, $options ) {
		global $wpdb;

		if ( ! is_array( $options ) || ! isset( $options['action'] ) || ! isset( $options['type'] ) ) {
			return;
		}

		$action = $options['action']; // update, install
		$type   = $options['type'];   // plugin, theme, core
		
		if ( $action !== 'update' ) {
			return;
		}

		$table_name = $wpdb->prefix . 'clsm_activity_log';
		$actor_id   = get_current_user_id();
		$now        = current_time( 'mysql', 1 );
		$ip         = $this->get_ip_address();
		$ua         = $this->get_user_agent();

		if ( $type === 'plugin' && isset( $options['plugins'] ) ) {
			foreach ( (array) $options['plugins'] as $plugin ) {
				$plugin_dir = dirname( $plugin );
				$slug       = ( $plugin_dir !== '.' ) ? $plugin_dir : $plugin;
				
				$desc = sprintf(
					/* translators: %s: Plugin slug */
					__( 'Plugin "%s" was updated.', 'clicks-site-monitoring-audit-logs' ),
					$slug
				);

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
				$wpdb->insert(
					$table_name,
					array(
						'event_type'  => 'plugin_updated',
						'user_id'     => $actor_id ? $actor_id : null,
						'ip_address'  => $ip,
						'user_agent'  => $ua,
						'description' => $desc,
						'meta'        => wp_json_encode( array( 'plugin' => $plugin ) ),
						'created_at'  => $now,
					),
					array( '%s', '%d', '%s', '%s', '%s', '%s', '%s' )
				);

				CLSM_Alert_Manager::trigger_alert( 'plugin_theme', $desc, array( 'plugin' => $slug, 'action' => 'updated' ) );
			}
		} elseif ( $type === 'theme' && isset( $options['themes'] ) ) {
			foreach ( (array) $options['themes'] as $theme ) {
				$desc = sprintf(
					/* translators: %s: Theme slug */
					__( 'Theme "%s" was updated.', 'clicks-site-monitoring-audit-logs' ),
					$theme
				);

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
				$wpdb->insert(
					$table_name,
					array(
						'event_type'  => 'theme_updated',
						'user_id'     => $actor_id ? $actor_id : null,
						'ip_address'  => $ip,
						'user_agent'  => $ua,
						'description' => $desc,
						'meta'        => wp_json_encode( array( 'theme' => $theme ) ),
						'created_at'  => $now,
					),
					array( '%s', '%d', '%s', '%s', '%s', '%s', '%s' )
				);

				CLSM_Alert_Manager::trigger_alert( 'plugin_theme', $desc, array( 'theme' => $theme, 'action' => 'updated' ) );
			}
		} elseif ( $type === 'core' ) {
			$desc = __( 'WordPress core was updated.', 'clicks-site-monitoring-audit-logs' );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$wpdb->insert(
				$table_name,
				array(
					'event_type'  => 'core_updated',
					'user_id'     => $actor_id ? $actor_id : null,
					'ip_address'  => $ip,
					'user_agent'  => $ua,
					'description' => $desc,
					'created_at'  => $now,
				),
				array( '%s', '%d', '%s', '%s', '%s', '%s' )
			);

			CLSM_Alert_Manager::trigger_alert( 'plugin_theme', $desc, array( 'core' => 'WordPress', 'action' => 'updated' ) );
		}
	}

	/**
	 * Retrieve IP.
	 */
	private function get_ip_address() {
		return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '0.0.0.0';
	}

	/**
	 * Retrieve User Agent.
	 */
	private function get_user_agent() {
		return isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 255 ) : 'unknown';
	}
}



