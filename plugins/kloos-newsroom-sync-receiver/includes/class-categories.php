<?php
/**
 * Category resolution.
 *
 * @package WPNewsSync\Receiver
 */

namespace WPNewsSync\Receiver;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves a central category to a LOCAL term ID. Central category IDs are never used as local IDs.
 *
 * Resolution order (SPEC §8, §9, §10/47, §48):
 *  1. explicit mapping configured on this site (central slug => local term);
 *  2. the target category the Publisher's per-site mapping names (`category.target`), by slug then name, and if it
 *     does not exist, created when "allow automatic category creation" is on;
 *  3. local category with the same slug as the central one;
 *  4. local category with the same name;
 *  5. create the central category, if "allow automatic category creation" is on and there is no target;
 *  6. first existing category of the configured fallback list;
 *  7. create the first fallback category, if enabled;
 *  8. give up: the post keeps WordPress' default category. This is a warning, never an error.
 */
final class Categories {

	public const TAXONOMY = 'category';

	/**
	 * Resolves the category for an imported post.
	 *
	 * @param array{id: int, name: string, slug: string, target?: array{name: string, slug: string}|null}|null $category Payload category (null when none was sent).
	 * @return array{term_id: int, method: string, warnings: string[]} term_id 0 means "leave the WordPress default".
	 */
	public static function resolve( ?array $category ): array {
		$warnings = array();

		if ( null !== $category ) {
			$target  = $category['target'] ?? null;
			$term_id = self::find_mapped( $category['slug'] );
			$method  = 'mapping';

			if ( 0 === $term_id && null !== $target ) {
				$term_id = self::find_existing( $target['slug'], $target['name'] );
				$method  = 'target';

				// The Publisher explicitly says what this category is called here: create it (when allowed) instead of
				// silently falling back to an automatic match of the central category.
				if ( 0 === $term_id && Settings::get( 'allow_category_creation' ) ) {
					$term_id = self::create( $target['name'], $target['slug'] );
					$method  = 'created';
				}
			}

			if ( 0 === $term_id ) {
				$term_id = self::find_existing( $category['slug'], $category['name'] );
				$method  = 'match';
			}

			if ( 0 === $term_id && null === $target && Settings::get( 'allow_category_creation' ) ) {
				$term_id = self::create( $category['name'], $category['slug'] );
				$method  = 'created';
			}

			if ( $term_id > 0 ) {
				return array(
					'term_id'  => $term_id,
					'method'   => $method,
					'warnings' => $warnings,
				);
			}

			$label      = '' !== $category['slug'] ? $category['slug'] : $category['name'];
			$warnings[] = sprintf(
				/* translators: %s: central category slug or name. */
				__( 'Central category "%s" not found locally.', 'kloos-newsroom-sync-receiver' ),
				$label
			);
		}

		return self::fallback( $warnings );
	}

	/**
	 * Option holding the central categories seen in imports (slug => name), for the mapping screen.
	 */
	public const SEEN_OPTION = 'knsrcv_seen_categories';

	/**
	 * Remembers a central category so the mapping screen can list it. Writes only when something changed.
	 *
	 * @param string $slug Central slug.
	 * @param string $name Central name.
	 * @return void
	 */
	public static function remember_central( string $slug, string $name ): void {
		if ( '' === $slug ) {
			return;
		}

		$seen = self::seen();

		if ( ( $seen[ $slug ] ?? null ) === $name || ( count( $seen ) >= 500 && ! isset( $seen[ $slug ] ) ) ) {
			return;
		}

		$seen[ $slug ] = $name;
		update_option( self::SEEN_OPTION, $seen, false );
	}

	/**
	 * Central categories seen so far.
	 *
	 * @return array<string, string> Slug => name.
	 */
	public static function seen(): array {
		$seen = get_option( self::SEEN_OPTION, array() );

		return is_array( $seen ) ? array_map( 'strval', $seen ) : array();
	}

	/**
	 * Applies the fallback chain.
	 *
	 * @param string[] $warnings Warnings collected so far.
	 * @return array{term_id: int, method: string, warnings: string[]}
	 */
	private static function fallback( array $warnings ): array {
		$slugs = (array) Settings::get( 'fallback_categories' );

		foreach ( $slugs as $slug ) {
			$term_id = self::find_existing( (string) $slug, '' );

			if ( $term_id > 0 ) {
				$warnings[] = sprintf(
					/* translators: %s: fallback category slug. */
					__( 'Fallback category "%s" selected.', 'kloos-newsroom-sync-receiver' ),
					$slug
				);
				return array(
					'term_id'  => $term_id,
					'method'   => 'fallback',
					'warnings' => $warnings,
				);
			}
		}

		if ( Settings::get( 'create_fallback_category' ) && ! empty( $slugs ) ) {
			$slug    = (string) reset( $slugs );
			$term_id = self::create( self::label_from_slug( $slug ), $slug );

			if ( $term_id > 0 ) {
				$warnings[] = sprintf(
					/* translators: %s: fallback category slug. */
					__( 'Fallback category "%s" did not exist and was created.', 'kloos-newsroom-sync-receiver' ),
					$slug
				);
				return array(
					'term_id'  => $term_id,
					'method'   => 'fallback_created',
					'warnings' => $warnings,
				);
			}
		}

		$warnings[] = __( 'No category could be assigned; the WordPress default category was kept.', 'kloos-newsroom-sync-receiver' );

		return array(
			'term_id'  => 0,
			'method'   => 'none',
			'warnings' => $warnings,
		);
	}

	/**
	 * Finds the explicitly mapped local term for a central slug.
	 *
	 * @param string $central_slug Central category slug.
	 * @return int Term ID, 0 when there is no mapping or the mapped term no longer exists.
	 */
	private static function find_mapped( string $central_slug ): int {
		$map = (array) Settings::get( 'category_map' );

		if ( '' === $central_slug || empty( $map[ $central_slug ] ) ) {
			return 0;
		}

		$term = get_term( (int) $map[ $central_slug ], self::TAXONOMY );

		return ( $term instanceof \WP_Term ) ? (int) $term->term_id : 0;
	}

	/**
	 * Finds a local category by slug, then by name.
	 *
	 * @param string $slug Slug (may be empty).
	 * @param string $name Name (may be empty).
	 * @return int Term ID or 0.
	 */
	public static function find_existing( string $slug, string $name ): int {
		if ( '' !== $slug ) {
			$term = get_term_by( 'slug', $slug, self::TAXONOMY );
			if ( $term instanceof \WP_Term ) {
				return (int) $term->term_id;
			}
		}

		if ( '' !== $name ) {
			$term = get_term_by( 'name', $name, self::TAXONOMY );
			if ( $term instanceof \WP_Term ) {
				return (int) $term->term_id;
			}
		}

		return 0;
	}

	/**
	 * Finds a local category ignoring case and diacritics (used by the "Auto match" tool, never by imports).
	 * Slug and exact name matches win; anything looser must be unambiguous.
	 *
	 * @param string $slug Central slug.
	 * @param string $name Central name.
	 * @return int Term ID or 0 when there is no unique match.
	 */
	public static function auto_match( string $slug, string $name ): int {
		$term_id = self::find_existing( $slug, $name );

		if ( $term_id > 0 ) {
			return $term_id;
		}

		$wanted  = array_filter( array( self::normalise( $slug ), self::normalise( $name ) ) );
		$matches = array();

		$terms = get_terms(
			array(
				'taxonomy'   => self::TAXONOMY,
				'hide_empty' => false,
			)
		);

		if ( is_wp_error( $terms ) ) {
			return 0;
		}

		foreach ( $terms as $term ) {
			if ( in_array( self::normalise( $term->name ), $wanted, true ) || in_array( self::normalise( $term->slug ), $wanted, true ) ) {
				$matches[] = (int) $term->term_id;
			}
		}

		return 1 === count( $matches ) ? $matches[0] : 0;
	}

	/**
	 * Lower-cases and strips diacritics with WordPress' own function.
	 *
	 * @param string $value Input.
	 * @return string
	 */
	private static function normalise( string $value ): string {
		return strtolower( trim( remove_accents( $value ) ) );
	}

	/**
	 * Creates a category. WordPress builds the slug (diacritics included) from the given values.
	 *
	 * @param string $name Term name.
	 * @param string $slug Term slug.
	 * @return int Term ID or 0 on failure.
	 */
	private static function create( string $name, string $slug ): int {
		$name = '' !== $name ? $name : self::label_from_slug( $slug );

		if ( '' === $name ) {
			return 0;
		}

		$args = '' !== $slug ? array( 'slug' => $slug ) : array();
		$term = wp_insert_term( $name, self::TAXONOMY, $args );

		if ( is_wp_error( $term ) ) {
			// Lost a race with another request, or the slug is taken by a differently named term: reuse it.
			$existing = $term->get_error_data( 'term_exists' );

			return is_numeric( $existing ) ? (int) $existing : 0;
		}

		return (int) $term['term_id'];
	}

	/**
	 * Human label for a slug: "stiri" becomes "Stiri".
	 *
	 * @param string $slug Slug.
	 * @return string
	 */
	private static function label_from_slug( string $slug ): string {
		return ucfirst( str_replace( '-', ' ', $slug ) );
	}
}
