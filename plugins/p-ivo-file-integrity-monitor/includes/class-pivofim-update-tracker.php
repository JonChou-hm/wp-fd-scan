<?php
defined( 'ABSPATH' ) || exit;

/**
 * Whitelists legitimate WP updates. 'upgrader_process_complete' fires for
 * core/plugin/theme updates whether triggered from wp-admin, WP-CLI, or
 * background auto-updates — all go through the same Upgrader classes — so
 * this one hook covers every "official" update path. Not gated on
 * is_admin() because background auto-updates run via WP-Cron.
 */
class Pivofim_Update_Tracker {

	public static function register() {
		add_action( 'upgrader_process_complete', array( __CLASS__, 'handle_update' ), 10, 2 );
	}

	public static function handle_update( $upgrader, $hook_extra ) {
		if ( ! class_exists( 'Pivofim_Scanner' ) || empty( $hook_extra['type'] ) ) {
			return;
		}

		switch ( $hook_extra['type'] ) {
			case 'core':
				Pivofim_Scanner::refresh_source( 'core' );
				break;

			case 'plugin':
				self::refresh_plugins( self::extract( $hook_extra, 'plugins', 'plugin' ) );
				break;

			case 'theme':
				self::refresh_themes( self::extract( $hook_extra, 'themes', 'theme' ) );
				break;
		}
	}

	private static function extract( array $hook_extra, $bulk_key, $single_key ) {
		if ( ! empty( $hook_extra[ $bulk_key ] ) && is_array( $hook_extra[ $bulk_key ] ) ) {
			return $hook_extra[ $bulk_key ];
		}

		if ( ! empty( $hook_extra[ $single_key ] ) ) {
			return array( $hook_extra[ $single_key ] );
		}

		return array();
	}

	private static function refresh_plugins( array $basenames ) {
		foreach ( $basenames as $basename ) {
			$slug = self::plugin_basename_to_slug( $basename );

			if ( '' !== $slug ) {
				Pivofim_Scanner::refresh_source( 'plugin', $slug );
			}
		}
	}

	private static function refresh_themes( array $stylesheets ) {
		foreach ( $stylesheets as $stylesheet ) {
			if ( '' !== $stylesheet ) {
				Pivofim_Scanner::refresh_source( 'theme', $stylesheet );
			}
		}
	}

	/**
	 * 'my-plugin/my-plugin.php' -> 'my-plugin'. Single-file plugins with no
	 * subfolder (e.g. 'hello.php') have no directory to refresh here and
	 * pick up their update on the next routine scan cycle instead.
	 */
	private static function plugin_basename_to_slug( $basename ) {
		$slash_pos = strpos( $basename, '/' );

		return false !== $slash_pos ? substr( $basename, 0, $slash_pos ) : '';
	}
}
