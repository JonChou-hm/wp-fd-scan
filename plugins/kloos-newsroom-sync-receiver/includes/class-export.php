<?php
/**
 * Configuration export (SPEC §106).
 *
 * @package WPNewsSync\Receiver
 */

namespace WPNewsSync\Receiver;

defined( 'ABSPATH' ) || exit;

/**
 * The configuration WITHOUT secrets: no API key, no key ID. The category mapping is exported by category slug and
 * name (local term IDs mean nothing on another site).
 */
final class Export {

	/**
	 * The export document.
	 *
	 * @return array<string, mixed>
	 */
	public static function build(): array {
		$settings = Settings::all();
		$mapping  = array();

		foreach ( (array) $settings['category_map'] as $central_slug => $term_id ) {
			$term = get_term( (int) $term_id, Categories::TAXONOMY );

			if ( $term instanceof \WP_Term ) {
				$mapping[ $central_slug ] = array(
					'slug' => $term->slug,
					'name' => $term->name,
				);
			}
		}

		unset( $settings['category_map'] );

		return array(
			'plugin'           => 'kloos-newsroom-sync-receiver',
			'plugin_version'   => KNSRCV_VERSION,
			'protocol_version' => KNSRCV_PROTOCOL_VERSION,
			'exported_at'      => gmdate( 'c' ),
			'note'             => 'The API key is never exported. Generate a new one on the target site.',
			'settings'         => $settings,
			'category_mapping' => $mapping,
		);
	}
}
