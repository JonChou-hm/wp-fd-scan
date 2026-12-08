<?php
/**
 * The plugin's settings.
 *
 * @package UPGeoSEO
 */

namespace UPGeoSEO;

defined( 'ABSPATH' ) || exit;

/**
 * One option, upgeoseo_settings, holds every setting. It is registered with a REST schema, so the settings screen
 * reads and saves it through /wp/v2/settings, which requires manage_options.
 */
final class Settings {

	/**
	 * Option name.
	 */
	const OPTION = 'upgeoseo_settings';

	/**
	 * Settings group (the settings screen's slug).
	 */
	const GROUP = 'upgeoseo';

	/**
	 * The defaults. IndexNow stays off until the site owner turns it on (WordPress.org guideline 7). An empty
	 * post_types list means every public post type except attachments.
	 *
	 * @return array{indexnow_enabled: bool, post_types: string[]}
	 */
	public static function defaults(): array {
		return array(
			'indexnow_enabled' => false,
			'post_types'       => array(),
		);
	}

	/**
	 * The current settings, complete and typed.
	 *
	 * @return array{indexnow_enabled: bool, post_types: string[]}
	 */
	public static function get(): array {
		return self::sanitize( get_option( self::OPTION, self::defaults() ) );
	}

	/**
	 * Registers the setting. Runs on admin_init and rest_api_init.
	 */
	public static function register(): void {
		register_setting(
			self::GROUP,
			self::OPTION,
			array(
				'type'              => 'object',
				'description'       => __( 'UPGeoSEO settings.', 'upgeoseo' ),
				'default'           => self::defaults(),
				'sanitize_callback' => array( self::class, 'sanitize' ),
				'show_in_rest'      => array(
					'name'   => self::OPTION,
					'schema' => array(
						'type'                 => 'object',
						'properties'           => array(
							'indexnow_enabled' => array(
								'description' => __( 'Submit URLs to IndexNow.', 'upgeoseo' ),
								'type'        => 'boolean',
								'default'     => false,
							),
							'post_types'       => array(
								'description' => __( 'Post types to submit; empty means every public post type.', 'upgeoseo' ),
								'type'        => 'array',
								'items'       => array(
									'type'    => 'string',
									'pattern' => '^[a-z0-9_-]{1,20}$',
								),
								'default'     => array(),
							),
						),
						'additionalProperties' => false,
					),
				),
			)
		);
	}

	/**
	 * Keeps the known keys with their types and fills in the defaults for missing ones.
	 *
	 * @param mixed $value The value about to be stored.
	 * @return array{indexnow_enabled: bool, post_types: string[]}
	 */
	public static function sanitize( $value ): array {
		$settings = self::defaults();
		if ( ! is_array( $value ) ) {
			return $settings;
		}
		if ( array_key_exists( 'indexnow_enabled', $value ) ) {
			// true, 1, "1", "true", "on" and "yes" mean on; anything else is off.
			$settings['indexnow_enabled'] = (bool) filter_var( $value['indexnow_enabled'], FILTER_VALIDATE_BOOLEAN );
		}
		if ( isset( $value['post_types'] ) && is_array( $value['post_types'] ) ) {
			$types                  = array_map( 'sanitize_key', array_filter( $value['post_types'], 'is_string' ) );
			$settings['post_types'] = array_values( array_unique( array_filter( $types ) ) );
		}
		return $settings;
	}
}
