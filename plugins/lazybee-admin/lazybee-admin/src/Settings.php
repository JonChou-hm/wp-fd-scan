<?php
/**
 * Settings reader and stored-data migrations.
 *
 * @package Lazybee\Admin
 */

namespace Lazybee\Admin;

use Lazybee\Core\Settings\Repository;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Reads the plugin's single option and migrates stored values of older versions.
 *
 * The option is grouped by section, for example
 * array( 'frontend' => array( 'remove_generator' => true ) ). Values are read
 * as stored, without defaults; the defaults are merged in only where the
 * settings page renders. Writing happens through the settings page's sanitize
 * callback. Every migration runs on admin_init only, so no request outside
 * the admin writes to the database.
 *
 * @since 0.5.0
 */
final class Settings {

	/**
	 * Returns the shared repository for the plugin's option.
	 *
	 * @since 0.5.0
	 *
	 * @return Repository Repository bound to the option, without defaults.
	 */
	private static function repository() {
		return Repository::for_option( LAZYBEE_ADMIN_OPTION, '__return_empty_array' );
	}

	/**
	 * Returns every stored setting.
	 *
	 * @since 0.5.0
	 *
	 * @return array Stored settings, grouped by section.
	 */
	public static function get_all() {
		return self::repository()->all();
	}

	/**
	 * Tells whether a boolean setting is switched on.
	 *
	 * @since 0.5.0
	 *
	 * @param string $group Section key.
	 * @param string $key   Setting key within the section.
	 * @return bool True if the stored value is truthy.
	 */
	public static function is_enabled( $group, $key ) {
		return self::repository()->is_enabled( $group, $key );
	}

	/**
	 * Returns one stored setting.
	 *
	 * @since 0.5.0
	 *
	 * @param string $group   Section key.
	 * @param string $key     Setting key within the section.
	 * @param mixed  $default Value returned when nothing is stored.
	 * @return mixed Stored value or the default.
	 */
	public static function get( $group, $key, $default = false ) {
		return self::repository()->get( $group, $key, $default );
	}

	/**
	 * Settings whose storage path changed, as 'old_group.key' => 'new_group.key'.
	 *
	 * Read by migrate_legacy_keys(), which moves the stored value, and by
	 * Plugin::load_features(), which falls back to the old path until then.
	 * Several old paths may point at the same new path.
	 *
	 * @since 0.5.0
	 * @var array<string,string>
	 */
	const MOVED_KEYS = array(
		'security.standardize_login_errors' => 'login.standardize_login_errors',

		'seo.remove_shortlink'              => 'frontend.remove_shortlink',
		'seo.disable_search'                => 'frontend.disable_search',

		// The editor switches can be stored at either of two older paths.
		'updates.disable_plugin_editor'       => 'security.disable_plugin_editor',
		'updates.disable_theme_editor'        => 'security.disable_theme_editor',
		'administration.disable_plugin_editor' => 'security.disable_plugin_editor',
		'administration.disable_theme_editor'  => 'security.disable_theme_editor',

		'performance.disable_wptexturize'     => 'content.disable_wptexturize',

		'frontend.disable_wp_embed'           => 'performance.disable_wp_embed',
		'frontend.remove_admin_bar_css'       => 'performance.remove_admin_bar_css',

		'performance.searchwp_disabled_assets'        => 'integrations.searchwp_disabled_assets',
		'performance.ultimate_member_disabled_assets' => 'integrations.ultimate_member_disabled_assets',
	);

	/**
	 * Folds the former content and comment feed switches into `disable_feeds`.
	 *
	 * Only a pair with both switches on becomes "disable all feeds"; a pair
	 * with one switch on folds to off, so no feed that was being served stops
	 * answering after an update. The obsolete keys `remove_feed_discovery_links`
	 * (under `feeds` and `seo`) and `mode` are removed. An existing
	 * `disable_feeds` value is kept.
	 *
	 * @since 0.11.0
	 */
	public static function migrate_feeds_flags() {

		$stored = get_option( LAZYBEE_ADMIN_OPTION, array() );

		if ( ! is_array( $stored ) ) {
			return;
		}

		$had_pair = isset( $stored['feeds']['disable_content_feeds'] ) || isset( $stored['feeds']['disable_comment_feeds'] );
		$had_dead = isset( $stored['feeds']['remove_feed_discovery_links'] )
			|| isset( $stored['feeds']['mode'] )
			|| isset( $stored['seo']['remove_feed_discovery_links'] );

		if ( ! $had_pair && ! $had_dead ) {
			return;
		}

		if ( $had_pair && ! isset( $stored['feeds']['disable_feeds'] ) ) {
			$stored['feeds']['disable_feeds'] = ! empty( $stored['feeds']['disable_content_feeds'] )
				&& ! empty( $stored['feeds']['disable_comment_feeds'] );
		}

		unset(
			$stored['feeds']['disable_content_feeds'],
			$stored['feeds']['disable_comment_feeds'],
			$stored['feeds']['remove_feed_discovery_links'],
			$stored['feeds']['mode'],
			// The key was stored under `seo` before it moved to `feeds`.
			$stored['seo']['remove_feed_discovery_links']
		);

		update_option( LAZYBEE_ADMIN_OPTION, $stored );
	}

	/**
	 * Moves stored values from their old path to their new one, as listed in MOVED_KEYS.
	 *
	 * A value already stored at the new path was saved later and is kept. The
	 * repository drops its cache when the option is updated.
	 *
	 * @since 0.5.0
	 */
	public static function migrate_legacy_keys() {

		$stored = get_option( LAZYBEE_ADMIN_OPTION, array() );

		if ( ! is_array( $stored ) ) {
			return;
		}

		$changed = false;

		foreach ( self::MOVED_KEYS as $from => $to ) {

			list( $old_group, $old_key ) = explode( '.', $from, 2 );
			list( $new_group, $new_key ) = explode( '.', $to, 2 );

			if ( ! isset( $stored[ $old_group ][ $old_key ] ) ) {
				continue;
			}

			$value = $stored[ $old_group ][ $old_key ];
			unset( $stored[ $old_group ][ $old_key ] );
			$changed = true;

			if ( ! isset( $stored[ $new_group ] ) || ! is_array( $stored[ $new_group ] ) ) {
				$stored[ $new_group ] = array();
			}

			if ( ! isset( $stored[ $new_group ][ $new_key ] ) ) {
				$stored[ $new_group ][ $new_key ] = $value;
			}
		}

		if ( $changed ) {
			update_option( LAZYBEE_ADMIN_OPTION, $stored );
		}
	}
}
