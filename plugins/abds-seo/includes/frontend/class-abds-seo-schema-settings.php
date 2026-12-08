<?php
/**
 * Normalisation of the site-entity settings the Global tab of Search
 * Appearance stores for the structured-data graph (organization or person,
 * name, logo, profile links). Pure PHP: the REST controller calls it on the
 * way in, so what reaches the option is already clean, and the tests pin the
 * rules.
 *
 * Stored under abds_seo_settings['global']:
 *  - schema_entity  'organization' | 'person'
 *  - org_name       string ('' = use the site name)
 *  - org_logo       attachment ID (0 = use the theme's logo, if any)
 *  - org_profiles   list of http(s) URLs (social profiles, Wikipedia, ...)
 *
 * @package ABDS_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pure normalisers for the schema entity settings.
 */
class ABDS_SEO_Schema_Settings {

	const ENTITIES     = array( 'organization', 'person' );
	const MAX_PROFILES = 20;

	/**
	 * Entity kind, defaulting to organization for anything unexpected.
	 *
	 * @param mixed $value Submitted value.
	 * @return string
	 */
	public static function entity( $value ): string {
		return in_array( $value, self::ENTITIES, true ) ? (string) $value : 'organization';
	}

	/**
	 * Profile links from a textarea (one per line) or an array: trimmed,
	 * http(s) only, valid URL syntax, de-duplicated, order kept, capped. An
	 * empty line or a non-URL never becomes an empty string in the JSON.
	 *
	 * @param mixed $input Submitted lines or list.
	 * @return array<int,string>
	 */
	public static function profiles( $input ): array {
		$lines = is_array( $input ) ? $input : preg_split( '/\R/', (string) $input );
		$out   = array();

		foreach ( (array) $lines as $line ) {
			$url = trim( (string) preg_replace( '/[\x00-\x1F\x7F]/', '', (string) $line ) );

			if ( '' === $url || strlen( $url ) > 2048 || ! preg_match( '#^https?://#i', $url ) || false === filter_var( $url, FILTER_VALIDATE_URL ) ) {
				continue;
			}

			if ( ! in_array( $url, $out, true ) ) {
				$out[] = $url;
			}

			if ( count( $out ) >= self::MAX_PROFILES ) {
				break;
			}
		}

		return $out;
	}
}
