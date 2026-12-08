<?php
/**
 * Settings migration for legacy 2.x options.
 *
 * @package JetpackSocialPostCustomizer
 */

namespace JetpackSocialPostCustomizer\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Migration {

	/**
	 * Migration marker option.
	 *
	 * @var string
	 */
	private const OPTION = 'jspc_migration_version';

	/**
	 * Current migration version.
	 *
	 * @var string
	 */
	private const VERSION = '3.0.0';

	/**
	 * Run the legacy settings migration once.
	 *
	 * Existing 3.0 settings always win. Legacy values are used only when
	 * the corresponding new setting is not already present.
	 *
	 * @return bool True when migration is complete or unnecessary.
	 */
	public static function migrate() {
		if ( get_option( self::OPTION, '' ) === self::VERSION ) {
			return true;
		}

		$legacy = get_option( 'jspc_settings', false );
		$current = get_option( 'jspc_options', array() );

		if ( false === $legacy || ! is_array( $legacy ) ) {
			update_option( self::OPTION, self::VERSION );
			return true;
		}

		if ( ! is_array( $current ) ) {
			$current = array();
		}

		$map = array(
			'prefix'             => 'facebook_prefix',
			'show_url'           => 'show_url',
			'use_categories'    => 'use_categories',
			'use_category_tags' => 'use_categories',
			'use_post_tags'     => 'use_post_tags',
			'use_tags'          => 'use_post_tags',
			'max_hashtags'      => 'max_hashtags',
			'hashtag_limit'     => 'max_hashtags',
			'enable_logging'    => 'enable_logging',
			'logging_enabled'   => 'enable_logging',
			'template'          => 'template',
		);

		foreach ( $map as $old_key => $new_key ) {
			if ( array_key_exists( $new_key, $current ) ) {
				continue;
			}

			if ( ! array_key_exists( $old_key, $legacy ) ) {
				continue;
			}

			$current[ $new_key ] = $legacy[ $old_key ];
		}

		update_option( 'jspc_options', $current );

		update_option( self::OPTION, self::VERSION );

		return true;
	}
}
