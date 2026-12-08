<?php
/**
 * Smart Search form storage.
 *
 * @package KeyideasUniversalFilterSearch
 */

namespace KeyideasUniversalFilterSearch\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes rows of the search forms table. Each row is one search box with its own shortcode.
 */
class SearchForms {

	/**
	 * Return the search forms table name.
	 *
	 * @return string
	 */
	private static function table() {
		return Installer::get_table_names()['search_forms'];
	}

	/**
	 * Return every search form, oldest first.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function get_all() {
		global $wpdb;

		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id ASC', self::table() ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Return one search form, or an empty array when it does not exist.
	 *
	 * @param int $id Search form ID.
	 * @return array<string,mixed>
	 */
	public static function get( $id ) {
		global $wpdb;

		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table(), absint( $id ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		return is_array( $row ) ? $row : array();
	}

	/**
	 * Create a search form and return its ID, or 0 on failure or when the limit is reached.
	 *
	 * @param string              $name   Form name.
	 * @param array<string,mixed> $config Form settings.
	 * @param string              $status active or inactive.
	 * @return int
	 */
	public static function create( $name, $config = array(), $status = 'active' ) {
		global $wpdb;

		$now    = current_time( 'mysql' );
		$result = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			Installer::get_table_names()['search_forms'],
			array(
				'name'                 => self::sanitize_name( $name ),
				'status'               => 'inactive' === $status ? 'inactive' : 'active',
				'is_theme_replacement' => 0,
				'config_json'          => wp_json_encode( is_array( $config ) && ! empty( $config ) ? $config : self::get_default_config() ),
				'created_at'           => $now,
				'updated_at'           => $now,
			),
			array( '%s', '%s', '%d', '%s', '%s', '%s' )
		);

		return false === $result ? 0 : (int) $wpdb->insert_id;
	}

	/**
	 * Copy a search form. The copy starts inactive and never replaces the theme search box.
	 *
	 * @param int $id Search form ID to copy.
	 * @return int New form ID, or 0 on failure.
	 */
	public static function duplicate( $id ) {
		$form = self::get( $id );

		if ( empty( $form ) ) {
			return 0;
		}

		/* translators: %s: name of the search form being copied. */
		return self::create( sprintf( __( '%s (copy)', 'keyideas-universal-filter-search' ), $form['name'] ), self::decode_config( $form ), 'inactive' );
	}

	/**
	 * Delete a search form.
	 *
	 * @param int $id Search form ID.
	 * @return bool
	 */
	public static function delete( $id ) {
		global $wpdb;

		return (bool) $wpdb->delete( Installer::get_table_names()['search_forms'], array( 'id' => absint( $id ) ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * Set a search form active or inactive.
	 *
	 * @param int    $id     Search form ID.
	 * @param string $status active or inactive.
	 * @return bool
	 */
	public static function set_status( $id, $status ) {
		global $wpdb;

		if ( ! in_array( $status, array( 'active', 'inactive' ), true ) ) {
			return false;
		}

		$result = $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			Installer::get_table_names()['search_forms'],
			array(
				'status'     => $status,
				'updated_at' => current_time( 'mysql' ),
			),
			array( 'id' => absint( $id ) ),
			array( '%s', '%s' ),
			array( '%d' )
		);

		return false !== $result;
	}

	/**
	 * Return the settings a new search form starts with.
	 *
	 * @return array<string,mixed>
	 */
	public static function get_default_config() {
		$config = array(
			// General.
			'placeholder'      => __( 'Search products...', 'keyideas-universal-filter-search' ),
			'minChars'         => 2,
			'typingDelay'      => 300,
			'hideOutOfStock'   => false,
			// Search and relevance.
			'searchIn'         => \kufs_can_search_all_fields() ? array( 'title', 'sku' ) : array( 'title', 'excerpt' ),
			'matchMode'        => 'all',
			'partialWords'     => true,
			'defaultSort'      => 'relevance',
			// Suggestions shown when the search box is clicked while empty.
			'showRecent'       => true,
			'recentLimit'      => 5,
			// Display.
			'layout'           => 'bar',
			'maxResults'       => 5,
			'showImage'        => true,
			'showPrice'        => true,
			'highlight'        => true,
			'viewAll'          => true,
			// Results page.
			'resultsTarget'    => 'shop',
			'resultsHeading'   => __( 'Search results for "{term}"', 'keyideas-universal-filter-search' ),
			'noResultsMessage' => __( 'We could not find "{term}"', 'keyideas-universal-filter-search' ),
		);
return $config;
	}

	/**
	 * Return a form's settings with defaults filled in for anything not saved yet.
	 *
	 * @param array<string,mixed> $form Search form row.
	 * @return array<string,mixed>
	 */
	public static function get_config( $form ) {
		return array_merge( self::get_default_config(), self::decode_config( $form ) );
	}

	/**
	 * Save a form's name, status, theme search choice and changed settings.
	 *
	 * Settings not in $config_changes are kept, so each editor tab saves only its own keys.
	 * Turning on the theme search replacement turns it off on every other form.
	 *
	 * @param int                 $id                   Search form ID.
	 * @param string              $name                 Form name.
	 * @param string              $status               active or inactive.
	 * @param bool                $is_theme_replacement Whether this form replaces the theme search box.
	 * @param array<string,mixed> $config_changes       Settings to change.
	 * @return bool
	 */
	public static function update( $id, $name, $status, $is_theme_replacement, $config_changes ) {
		global $wpdb;

		$form = self::get( $id );

		if ( empty( $form ) ) {
			return false;
		}

		$table = Installer::get_table_names()['search_forms'];

		if ( $is_theme_replacement ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE ' . esc_sql( $table ) . ' SET is_theme_replacement = 0 WHERE id <> %d', absint( $id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		}

		$result = $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$table,
			array(
				'name'                 => self::sanitize_name( $name ),
				'status'               => 'inactive' === $status ? 'inactive' : 'active',
				'is_theme_replacement' => $is_theme_replacement ? 1 : 0,
				'config_json'          => wp_json_encode( array_merge( self::decode_config( $form ), $config_changes ) ),
				'updated_at'           => current_time( 'mysql' ),
			),
			array( 'id' => absint( $id ) ),
			array( '%s', '%s', '%d', '%s', '%s' ),
			array( '%d' )
		);

		return false !== $result;
	}

	/**
	 * Decode a form's stored settings.
	 *
	 * @param array<string,mixed> $form Search form row.
	 * @return array<string,mixed>
	 */
	private static function decode_config( $form ) {
		$config = isset( $form['config_json'] ) ? json_decode( (string) $form['config_json'], true ) : array();

		return is_array( $config ) ? $config : array();
	}

	/**
	 * Return the shortcode that renders a search form.
	 *
	 * @param int $id Search form ID.
	 * @return string
	 */
	public static function get_shortcode( $id ) {
		return '[kufs_live_search id="' . absint( $id ) . '"]';
	}

	/**
	 * Sanitize a form name, falling back to a default when empty.
	 *
	 * @param string $name Raw name.
	 * @return string
	 */
	private static function sanitize_name( $name ) {
		$name = sanitize_text_field( (string) $name );

		return '' !== $name ? mb_substr( $name, 0, 190 ) : __( 'Search form', 'keyideas-universal-filter-search' );
	}
}
