<?php
/**
 * Reads and writes the "Image keywords" terms of an attachment.
 *
 * @package TagDuck
 */

namespace TagDuck;

defined( 'ABSPATH' ) || exit;

/**
 * Thin wrapper over the term functions so Review, the import writer and the Review list share one code path
 * (tests replace the class with an in-memory one).
 */
class KeywordTerms {

	/**
	 * IDs of the terms the image has now.
	 *
	 * @param int $id Attachment ID.
	 * @return list<int>
	 */
	public function ids( int $id ): array {
		$found = wp_get_object_terms( $id, Taxonomy::SLUG, array( 'fields' => 'ids' ) );

		return is_wp_error( $found ) ? array() : array_values( array_unique( array_map( 'intval', (array) $found ) ) );
	}

	/**
	 * Replaces the image's terms with exactly these IDs (IDs of deleted terms are skipped by WordPress).
	 *
	 * @param int   $id  Attachment ID.
	 * @param int[] $ids Term IDs.
	 * @return bool
	 */
	public function set( int $id, array $ids ): bool {
		return ! is_wp_error( wp_set_object_terms( $id, array_map( 'intval', $ids ), Taxonomy::SLUG, false ) );
	}

	/**
	 * Term IDs for keyword names; missing terms are created. An existing term is found by its name the way
	 * WordPress compares names (case-insensitive; accents distinguish: "Kraków" is not "Krakow"), so keywords
	 * are reused and never duplicated.
	 *
	 * @param string[] $names Normalised keywords.
	 * @return list<int> Same order, no duplicates, failures skipped.
	 */
	public function resolve( array $names ): array {
		$ids = array();
		foreach ( $names as $name ) {
			$id = $this->find_or_create( $name );
			if ( $id > 0 && ! in_array( $id, $ids, true ) ) {
				$ids[] = $id;
			}
		}

		return $ids;
	}

	/**
	 * Like resolve(), but all-or-nothing: null when any keyword could not get a term (a failed insert), so a
	 * caller never writes a partial keyword set by accident.
	 *
	 * @param string[] $names Normalised keywords.
	 * @return list<int>|null
	 */
	public function resolve_all( array $names ): ?array {
		$ids = array();
		foreach ( $names as $name ) {
			$id = $this->find_or_create( $name );
			if ( $id < 1 ) {
				return null;
			}
			if ( ! in_array( $id, $ids, true ) ) {
				$ids[] = $id;
			}
		}

		return $ids;
	}

	/**
	 * The term ID for one keyword; the term is created when missing.
	 *
	 * @param string $name Keyword.
	 * @return int Term ID, 0 on failure.
	 */
	private function find_or_create( string $name ): int {
		$created = wp_insert_term( wp_slash( $name ), Taxonomy::SLUG );
		if ( is_wp_error( $created ) ) {
			// "term_exists": the error data is the ID of the term with that name.
			return 'term_exists' === $created->get_error_code() ? (int) $created->get_error_data() : 0;
		}

		return (int) $created['term_id'];
	}

	/**
	 * Names of terms by ID (one query); IDs that do not exist any more are left out.
	 *
	 * @param int[] $ids Term IDs.
	 * @return list<string>
	 */
	public function names_for_ids( array $ids ): array {
		if ( array() === $ids ) {
			return array();
		}
		$terms = get_terms(
			array(
				'taxonomy'   => Taxonomy::SLUG,
				'include'    => array_map( 'intval', $ids ),
				'hide_empty' => false,
				'orderby'    => 'name',
			)
		);

		return self::names_of( $terms );
	}

	/**
	 * Names of the terms the image has now. Reads the object term cache: call prime() for a page of images
	 * first and nothing here touches the database.
	 *
	 * @param int $id Attachment ID.
	 * @return list<string>
	 */
	public function names( int $id ): array {
		return self::names_of( get_the_terms( $id, Taxonomy::SLUG ) );
	}

	/**
	 * Loads the terms of many images into the object cache with one query.
	 *
	 * @param int[] $ids Attachment IDs.
	 * @return void
	 */
	public function prime( array $ids ): void {
		if ( array() !== $ids ) {
			update_object_term_cache( $ids, 'attachment' );
		}
	}

	/**
	 * Term names, sorted, with the HTML entities WordPress stores in names ("&amp;") decoded.
	 *
	 * @param mixed $terms Terms or false/WP_Error.
	 * @return list<string>
	 */
	private static function names_of( $terms ): array {
		if ( ! is_array( $terms ) ) {
			return array();
		}
		$names = array();
		foreach ( $terms as $term ) {
			if ( is_object( $term ) && isset( $term->name ) && is_string( $term->name ) ) {
				$names[] = html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' );
			}
		}
		natcasesort( $names );

		return array_values( $names );
	}
}
