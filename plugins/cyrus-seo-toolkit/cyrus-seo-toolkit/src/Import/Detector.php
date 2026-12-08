<?php
/**
 * Detects which competing SEO plugins have data present.
 *
 * @package Seooptimierung\Toolkit
 */

declare(strict_types=1);

namespace Seooptimierung\Toolkit\Import;

use Seooptimierung\Toolkit\Support\ErrorLog;

/**
 * Detects Yoast SEO, Rank Math and AIOSEO data available for import,
 * including whether any redirect data exists (redirects are never
 * migrated by this plugin — Batch logs their presence instead).
 */
final class Detector {

	/**
	 * Post and term meta keys Rank Math writes for data this plugin imports.
	 *
	 * @var string[]
	 */
	private const RANK_MATH_META_KEYS = array(
		'rank_math_title',
		'rank_math_description',
		'rank_math_robots',
		'rank_math_canonical_url',
		'rank_math_facebook_title',
		'rank_math_facebook_description',
	);

	/**
	 * Sources that are active on this site or have importable data. An
	 * active source plugin is always listed, even before it has stored
	 * anything, so the wizard never hides a plugin the site owner can see
	 * in their plugin list; the dry run then reports what there is.
	 *
	 * @return string[]
	 */
	public function detected(): array {
		$found = array();

		if ( $this->yoast_present() || '' !== PluginRegistry::active_plugin_file( 'yoast' ) ) {
			$found[] = 'yoast';
		}

		if ( $this->rank_math_present() || '' !== PluginRegistry::active_plugin_file( 'rank_math' ) ) {
			$found[] = 'rank_math';
		}

		if ( $this->aioseo_present() || '' !== PluginRegistry::active_plugin_file( 'aioseo' ) ) {
			$found[] = 'aioseo';
		}

		return $found;
	}

	/**
	 * Whether Yoast SEO object or term meta is present.
	 */
	public function yoast_present(): bool {
		return $this->postmeta_key_exists( '_yoast_wpseo_title' )
			|| false !== get_option( 'wpseo_titles', false )
			|| is_array( get_option( 'wpseo_taxonomy_meta', false ) );
	}

	/**
	 * Whether Rank Math data is present: its global title settings, or
	 * any post or term meta it writes. A post often has only a custom
	 * description (its title follows the global template), so the title
	 * key alone is not enough.
	 */
	public function rank_math_present(): bool {
		return false !== get_option( 'rank-math-options-titles', false )
			|| $this->meta_key_exists( 'postmeta', self::RANK_MATH_META_KEYS )
			|| $this->meta_key_exists( 'termmeta', self::RANK_MATH_META_KEYS );
	}

	/**
	 * Whether AIOSEO's own tables exist and hold data.
	 */
	public function aioseo_present(): bool {
		return $this->table_has_rows( 'aioseo_posts' ) || $this->table_has_rows( 'aioseo_terms' );
	}

	/**
	 * Whether Yoast has any redirect data. Best-effort: Yoast Premium's
	 * redirect storage has changed across versions (a legacy option, or a
	 * dedicated table in newer releases), so both are checked.
	 */
	public function yoast_redirects_present(): bool {
		$legacy = get_option( 'wpseo-redirects', array() );

		return ( is_array( $legacy ) && array() !== $legacy ) || $this->table_has_rows( 'yoast_redirects' );
	}

	/**
	 * Whether Rank Math's Redirections module has any redirects.
	 */
	public function rank_math_redirects_present(): bool {
		return $this->table_has_rows( 'rank_math_redirections' );
	}

	/**
	 * Whether AIOSEO's Redirects module has any redirects.
	 */
	public function aioseo_redirects_present(): bool {
		return $this->table_has_rows( 'aioseo_redirects' );
	}

	/**
	 * Whether a given source has any redirect data at all.
	 *
	 * @param string $source 'yoast', 'rank_math' or 'aioseo'.
	 */
	public function redirects_present( string $source ): bool {
		switch ( $source ) {
			case 'yoast':
				return $this->yoast_redirects_present();
			case 'rank_math':
				return $this->rank_math_redirects_present();
			case 'aioseo':
				return $this->aioseo_redirects_present();
			default:
				return false;
		}
	}

	/**
	 * Whether at least one row in wp_postmeta or wp_termmeta uses one of
	 * the given meta keys.
	 *
	 * @param string   $table     'postmeta' or 'termmeta'.
	 * @param string[] $meta_keys Meta keys to look for.
	 */
	private function meta_key_exists( string $table, array $meta_keys ): bool {
		global $wpdb;

		$table_name   = 'termmeta' === $table ? $wpdb->termmeta : $wpdb->postmeta;
		$placeholders = implode( ', ', array_fill( 0, count( $meta_keys ), '%s' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- one-off detection; the table is a core table property and the IN list is built only from %s placeholders.
		$result = $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$table_name} WHERE meta_key IN ( {$placeholders} ) LIMIT 1", $meta_keys ) );

		$this->maybe_record_db_error( "detector:meta_key_exists:{$table}" );

		return (bool) $result;
	}

	/**
	 * Whether at least one row in wp_postmeta uses the given meta key.
	 *
	 * @param string $meta_key Meta key to look for.
	 */
	private function postmeta_key_exists( string $meta_key ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off detection, no WP API exists for "does any row use this meta key".
		$result = $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key = %s LIMIT 1", $meta_key ) );

		$this->maybe_record_db_error( "detector:postmeta_key_exists:{$meta_key}" );

		return (bool) $result;
	}

	/**
	 * Whether a custom table (without the wp_ prefix) exists and has at
	 * least one row.
	 *
	 * @param string $table_suffix Table name, without the site's prefix.
	 */
	private function table_has_rows( string $table_suffix ): bool {
		global $wpdb;

		$table = $wpdb->prefix . $table_suffix;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names cannot be parameterised; $table is built from a fixed suffix, not user input.
		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );

		if ( $exists !== $table ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- table name already validated to exist just above, not user input; passed as an identifier placeholder.
		$result = $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i LIMIT 1', $table ) );

		$this->maybe_record_db_error( "detector:table_has_rows:{$table_suffix}" );

		return (bool) $result;
	}

	/**
	 * Records $wpdb's last error, if any, so a broken/unexpected table
	 * schema surfaces in the error log instead of just quietly detecting
	 * "not present".
	 *
	 * @param string $context Identifies which query this was.
	 */
	private function maybe_record_db_error( string $context ): void {
		global $wpdb;

		if ( '' !== $wpdb->last_error ) {
			ErrorLog::record( $context, $wpdb->last_error );
		}
	}
}
