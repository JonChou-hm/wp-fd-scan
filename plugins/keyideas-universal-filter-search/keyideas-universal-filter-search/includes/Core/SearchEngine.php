<?php
/**
 * Smart Search engine.
 *
 * @package KeyideasUniversalFilterSearch
 */

namespace KeyideasUniversalFilterSearch\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Turns a search term and a search form's settings into a sorted list of product IDs.
 *
 * The live search box, the results page and theme search all call search(), so they always agree.
 * Searches title, SKU, descriptions, categories, tags, attributes and custom fields with all-words,
 * any-word or exact-phrase matching, partial words, sorting, hide out of stock and a result cache.
 */
class SearchEngine {

	/**
	 * Most products one search looks at before sorting. Keeps huge catalogs fast.
	 */
	const MAX_CANDIDATES = 1000;

	/**
	 * Most words of a search term that are used.
	 */
	const MAX_WORDS = 10;

	/**
	 * Most characters of a search term that are used.
	 */
	const MAX_LENGTH = 100;

	/**
	 * Option holding a number that changes whenever cached results must be thrown away.
	 */
	const CACHE_VERSION_OPTION = 'kufs_search_cache_version';

	/**
	 * Most search results kept in the options table. Public searches reuse these slots, so they cannot fill it.
	 */
	const CACHE_SLOTS = 200;

	/**
	 * Object cache group, used when the site has a persistent object cache.
	 */
	const CACHE_GROUP = 'kufs_search';
/**
	 * Search products.
	 *
	 * Returns:
	 * - term: the cleaned term that was searched.
	 * - ids: matching product IDs, best first.
	 * - redirect: a URL to send the shopper to instead of showing results, or ''.
	 * - corrected: the term actually used when typo tolerance changed it, or ''.
	 * - suggestion: a "did you mean" term when nothing was found, or ''.
	 *
	 * @param string              $term   Search term as typed.
	 * @param array<string,mixed> $config Search form settings from SearchForms::get_config().
	 * @return array{term: string, ids: array<int,int>, redirect: string, corrected: string, suggestion: string}
	 */
	public static function search( $term, $config ) {
		$term   = self::clean_term( $term );
		$result = array(
			'term'       => $term,
			'ids'        => array(),
			'redirect'   => '',
			'corrected'  => '',
			'suggestion' => '',
		);

		$min_chars = isset( $config['minChars'] ) ? max( 1, (int) $config['minChars'] ) : 2;

		if ( '' === $term || self::length( $term ) < $min_chars || ! function_exists( 'wc_get_product' ) ) {
			return $result;
		}

		$options   = self::get_options( $config );
		$cache_key = self::get_cache_key( $term, $options );
		$settings  = \KeyideasUniversalFilterSearch\Admin\SmartSearchPage::get_settings();
		$minutes   = (int) $settings['cacheMinutes'];

		if ( $minutes > 0 ) {
			$cached = self::read_cache( $cache_key );

			if ( null !== $cached ) {
				return $cached;
			}
		}

		$result = self::run( $term, $options, $result );

		if ( $minutes > 0 ) {
			self::write_cache( $cache_key, $result, $minutes * MINUTE_IN_SECONDS );
		}

		return $result;
	}

	/**
	 * Read a cached search result.
	 *
	 * @param string $cache_key Cache key.
	 * @return array<string,mixed>|null
	 */
	private static function read_cache( $cache_key ) {
		if ( wp_using_ext_object_cache() ) {
			$result = wp_cache_get( $cache_key, self::CACHE_GROUP );

			return is_array( $result ) ? $result : null;
		}

		$cached = get_transient( self::get_cache_slot( $cache_key ) );

		// A slot is shared by many searches; the stored key says which one it holds.
		return is_array( $cached ) && isset( $cached['key'], $cached['result'] ) && $cache_key === $cached['key'] && is_array( $cached['result'] ) ? $cached['result'] : null;
	}

	/**
	 * Cache a search result.
	 *
	 * @param string              $cache_key  Cache key.
	 * @param array<string,mixed> $result     Search result.
	 * @param int                 $expiration Seconds to keep it.
	 * @return void
	 */
	private static function write_cache( $cache_key, $result, $expiration ) {
		if ( wp_using_ext_object_cache() ) {
			wp_cache_set( $cache_key, $result, self::CACHE_GROUP, $expiration );
			return;
		}

		set_transient(
			self::get_cache_slot( $cache_key ),
			array(
				'key'    => $cache_key,
				'result' => $result,
			),
			$expiration
		);
	}

	/**
	 * Return the transient that holds a cache key.
	 *
	 * @param string $cache_key Cache key.
	 * @return string
	 */
	private static function get_cache_slot( $cache_key ) {
		return 'kufs_ss_' . ( hexdec( substr( md5( $cache_key ), 0, 6 ) ) % self::CACHE_SLOTS );
	}

	/**
	 * Throw away every cached search result, for example after a rule or synonym changes.
	 *
	 * @return void
	 */
	public static function flush_cache() {
		update_option( self::CACHE_VERSION_OPTION, (string) microtime( true ), false );
	}

	/**
	 * Register hooks that keep cached data correct.
	 *
	 * @return void
	 */
	public static function register() {
}

	/**
	 * Run the search without the cache.
	 *
	 * @param string              $term    Cleaned term.
	 * @param array<string,mixed> $options Options from get_options().
	 * @param array<string,mixed> $result  Empty result to fill.
	 * @return array<string,mixed>
	 */
	private static function run( $term, $options, $result ) {
		$rules = array(
			'pin'  => array(),
			'hide' => array(),
		);
$units = self::get_units( $term, $options );
		$rows  = self::find( $units, $options );
$ids = self::sort_rows( $rows, '' !== $result['corrected'] ? $result['corrected'] : $term, $units, $options );

		if ( ! empty( $rules['hide'] ) ) {
			$ids = array_values( array_diff( $ids, $rules['hide'] ) );
		}

		if ( ! empty( $rules['pin'] ) ) {
			$pinned = array_values( array_diff( self::filter_searchable( $rules['pin'], $options ), $rules['hide'] ) );
			$ids    = array_values( array_unique( array_merge( $pinned, $ids ) ) );
		}

		$result['ids'] = array_map( 'intval', $ids );

		return $result;
	}

	/**
	 * Read the settings search needs from a search form's config.
	 *
	 * @param array<string,mixed> $config Search form settings.
	 * @return array<string,mixed>
	 */
	private static function get_options( $config ) {
		$pro        = false;
		// Without Pro, only the title and short description are searched; Pro adds the other fields.
		$fields     = \kufs_can_search_all_fields() ? array( 'title', 'sku', 'excerpt', 'content', 'categories', 'tags', 'attributes', 'meta' ) : array( 'title', 'excerpt' );
		$match_mode = array( 'all', 'any', 'exact' );
$search_in = array_values( array_intersect( $fields, isset( $config['searchIn'] ) ? (array) $config['searchIn'] : array() ) );
		$mode      = isset( $config['matchMode'] ) ? (string) $config['matchMode'] : 'all';
		$sort      = isset( $config['defaultSort'] ) ? (string) $config['defaultSort'] : 'relevance';

		$options = array(
			'pro'            => $pro,
			'searchIn'       => empty( $search_in ) ? array( 'title' ) : $search_in,
			'matchMode'      => in_array( $mode, $match_mode, true ) ? $mode : 'all',
			'partialWords'   => ! isset( $config['partialWords'] ) || ! empty( $config['partialWords'] ),
			'hideOutOfStock' => ! empty( $config['hideOutOfStock'] ),
			'defaultSort'    => in_array( $sort, array( 'relevance', 'newest', 'price_asc', 'price_desc' ), true ) ? $sort : 'relevance',
			'useIndex'       => false,
		);
return $options;
	}

	/**
	 * Split the term into units. A product matches a unit when it contains any of the unit's words.
	 *
	 * "All words" needs every unit, "any word" needs one, "exact phrase" is one unit holding the phrase.
	 * Synonyms add words to a unit; stop words are dropped.
	 *
	 * @param string              $term    Cleaned term.
	 * @param array<string,mixed> $options Search options.
	 * @return array<int,array<int,string>>
	 */
	private static function get_units( $term, $options ) {
		$words = 'exact' === $options['matchMode'] ? array( $term ) : array_slice( array_values( array_unique( preg_split( '/\s+/u', $term, -1, PREG_SPLIT_NO_EMPTY ) ) ), 0, self::MAX_WORDS );
return array_map(
			static function ( $word ) {
				return array( $word );
			},
			$words
		);
	}

	/**
	 * Find matching products. Each row has id, title, sku, date, price, sales, stock and onsale.
	 *
	 * @param array<int,array<int,string>> $units   Units from get_units().
	 * @param array<string,mixed>          $options Search options.
	 * @return array<int,array<string,mixed>>
	 */
	private static function find( $units, $options ) {
		global $wpdb;

		if ( empty( $units ) ) {
			return array();
		}

		$lookup = $wpdb->prefix . 'wc_product_meta_lookup';

		if ( $options['useIndex'] ) {
			$from = Installer::get_table_names()['search_index'] . ' i';
			$id   = 'i.product_id';
			$cols = 'i.product_id AS id, i.title AS title, i.product_date AS date';
		} else {
			$from = "{$wpdb->posts} i";
			$id   = 'i.ID';
			$cols = 'i.ID AS id, i.post_title AS title, i.post_date AS date';
		}

		$args       = array();
		$unit_where = array();

		foreach ( $units as $unit ) {
			$parts = array();

			foreach ( $unit as $word ) {
				foreach ( $options['searchIn'] as $field ) {
					$part = self::field_condition( $field, $word, $options, $id );

					if ( null !== $part ) {
						$parts[] = $part[0];
						$args    = array_merge( $args, $part[1] );
					}
				}
			}

			if ( ! empty( $parts ) ) {
				$unit_where[] = '(' . implode( ' OR ', $parts ) . ')';
			}
		}

		if ( empty( $unit_where ) ) {
			return array();
		}

		$where = array( '(' . implode( 'any' === $options['matchMode'] ? ' OR ' : ' AND ', $unit_where ) . ')' );

		if ( ! $options['useIndex'] ) {
			// The index only holds published products shoppers can find, so these checks are for the posts table.
			// Like WordPress search, leave out password-protected products so their text cannot be probed.
			$where[] = "i.post_type = 'product' AND i.post_status = 'publish' AND i.post_password = ''";
			$hidden  = get_term_by( 'name', 'exclude-from-search', 'product_visibility' );

			if ( $hidden ) {
				$where[] = "NOT EXISTS (SELECT 1 FROM {$wpdb->term_relationships} vr WHERE vr.object_id = i.ID AND vr.term_taxonomy_id = %d)";
				$args[]  = (int) $hidden->term_taxonomy_id;
			}
		}
// WooCommerce's lookup table can miss rows on older or imported stores, so product meta fills the gaps.
		$stock = "COALESCE(l.stock_status, (SELECT ms.meta_value FROM {$wpdb->postmeta} ms WHERE ms.post_id = {$id} AND ms.meta_key = '_stock_status' LIMIT 1), 'instock')";

		if ( $options['hideOutOfStock'] ) {
			$where[] = "{$stock} <> 'outofstock'";
		}

		// Products whose title starts with the term come first, so the candidate limit keeps the best ones.
		$args[] = $wpdb->esc_like(
			implode(
				' ',
				array_map(
					static function ( $unit ) {
						return $unit[0];
					},
					$units
				)
			)
		) . '%';

		$sql = "SELECT {$cols}, {$stock} AS stock, l.onsale AS onsale"
			. ", COALESCE(l.sku, (SELECT mk.meta_value FROM {$wpdb->postmeta} mk WHERE mk.post_id = {$id} AND mk.meta_key = '_sku' LIMIT 1)) AS sku"
			. ", COALESCE(l.min_price, (SELECT MIN(mp.meta_value + 0) FROM {$wpdb->postmeta} mp WHERE mp.post_id = {$id} AND mp.meta_key = '_price')) AS price"
			. ", COALESCE(l.total_sales, (SELECT mt.meta_value + 0 FROM {$wpdb->postmeta} mt WHERE mt.post_id = {$id} AND mt.meta_key = 'total_sales' LIMIT 1)) AS sales"
			. " FROM {$from} LEFT JOIN {$lookup} l ON l.product_id = {$id}"
			. ' WHERE ' . implode( ' AND ', $where )
			. ( $options['useIndex'] ? ' ORDER BY (i.title LIKE %s) DESC, i.product_date DESC' : ' ORDER BY (i.post_title LIKE %s) DESC, i.post_date DESC' )
			. ' LIMIT ' . self::MAX_CANDIDATES;

		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Build the SQL that checks one field for one word.
	 *
	 * With the search index, title, SKU, attributes and text are read from its row. Category and tag
	 * names share one column there, so it is used only when both are searched; the same goes for
	 * short description and description.
	 *
	 * @param string              $field   Field key from searchIn.
	 * @param string              $word    Word or phrase.
	 * @param array<string,mixed> $options Search options.
	 * @param string              $id      SQL expression of the product ID.
	 * @return array{0: string, 1: array<int,mixed>}|null
	 */
	private static function field_condition( $field, $word, $options, $id ) {
		global $wpdb;

		$index = $options['useIndex'];
switch ( $field ) {
			case 'title':
				return self::match( $index ? 'i.title' : 'i.post_title', $word, $options );

			case 'sku':
				if ( $index ) {
					return self::match( 'i.sku', $word, $options );
				}

				$match = self::match( 'sm.meta_value', $word, $options );

				// The product's SKU or any of its variations' SKUs.
				return array(
					"EXISTS (SELECT 1 FROM {$wpdb->postmeta} sm WHERE sm.meta_key = '_sku' AND {$match[0]} AND (sm.post_id = {$id} OR sm.post_id IN (SELECT sv.ID FROM {$wpdb->posts} sv WHERE sv.post_parent = {$id} AND sv.post_type = 'product_variation')))",
					$match[1],
				);
		}

		switch ( $field ) {
			case 'excerpt':
			case 'content':
$match = self::match( 'excerpt' === $field ? 'px.post_excerpt' : 'px.post_content', $word, $options );

				return array( "EXISTS (SELECT 1 FROM {$wpdb->posts} px WHERE px.ID = {$id} AND {$match[0]})", $match[1] );

			case 'categories':
			case 'tags':
return self::taxonomy_condition( array( 'categories' === $field ? 'product_cat' : 'product_tag' ), $word, $options, $id );

			case 'attributes':
return function_exists( 'wc_get_attribute_taxonomy_names' ) && wc_get_attribute_taxonomy_names()
					? self::taxonomy_condition( wc_get_attribute_taxonomy_names(), $word, $options, $id )
					: null;

			case 'meta':
				// Custom fields are the meta keys shown to people: keys that do not start with "_".
				$match = self::match( 'cm.meta_value', $word, $options );

				return array( "EXISTS (SELECT 1 FROM {$wpdb->postmeta} cm WHERE cm.post_id = {$id} AND cm.meta_key NOT LIKE '\\_%' AND {$match[0]})", $match[1] );
		}

		return null;
	}

	/**
	 * Build the SQL that checks term names of the given taxonomies for one word.
	 *
	 * @param array<int,string>   $taxonomies Taxonomy names.
	 * @param string              $word       Word or phrase.
	 * @param array<string,mixed> $options    Search options.
	 * @param string              $id         SQL expression of the product ID.
	 * @return array{0: string, 1: array<int,mixed>}
	 */
	private static function taxonomy_condition( $taxonomies, $word, $options, $id ) {
		global $wpdb;

		$match = self::match( 'tn.name', $word, $options );

		return array(
			"EXISTS (SELECT 1 FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id INNER JOIN {$wpdb->terms} tn ON tn.term_id = tt.term_id WHERE tr.object_id = {$id} AND tt.taxonomy IN (" . implode( ',', array_fill( 0, count( $taxonomies ), '%s' ) ) . ") AND {$match[0]})",
			array_merge( array_values( $taxonomies ), $match[1] ),
		);
	}

	/**
	 * Build the SQL that checks a column for a word: anywhere in the text, or as a whole word.
	 *
	 * @param string              $column  SQL column.
	 * @param string              $word    Word or phrase.
	 * @param array<string,mixed> $options Search options.
	 * @return array{0: string, 1: array<int,string>}
	 */
	private static function match( $column, $word, $options ) {
		global $wpdb;

		if ( $options['partialWords'] ) {
			return array( "{$column} LIKE %s", array( '%' . $wpdb->esc_like( $word ) . '%' ) );
		}

		return array( "{$column} REGEXP %s", array( '(^|[^[:alnum:]])' . self::regex_quote( $word ) . '([^[:alnum:]]|$)' ) );
	}

	/**
	 * Make a word safe inside a MySQL regular expression. Every symbol is wrapped in brackets,
	 * which works the same in MySQL 5.7, MySQL 8 and MariaDB.
	 *
	 * @param string $word Word.
	 * @return string
	 */
	private static function regex_quote( $word ) {
		$quoted = '';

		foreach ( preg_split( '//u', $word, -1, PREG_SPLIT_NO_EMPTY ) as $char ) {
			if ( preg_match( '/^[\p{L}\p{N} ]$/u', $char ) ) {
				$quoted .= $char;
			} elseif ( in_array( $char, array( '^', '\\', ']' ), true ) ) {
				$quoted .= '.';
			} else {
				$quoted .= '[' . $char . ']';
			}
		}

		return $quoted;
	}

	/**
	 * Sort matching rows by the form's sort setting and return their IDs.
	 *
	 * @param array<int,array<string,mixed>> $rows    Rows from find().
	 * @param string                         $term    Term that was searched.
	 * @param array<int,array<int,string>>   $units   Units that were searched.
	 * @param array<string,mixed>            $options Search options.
	 * @return array<int,int>
	 */
	private static function sort_rows( $rows, $term, $units, $options ) {
		if ( empty( $rows ) ) {
			return array();
		}

		$featured = array();
foreach ( $rows as $key => $row ) {
			$rows[ $key ]['score'] = 'relevance' === $options['defaultSort'] ? self::score( $row, $term, $units, $options, $featured ) : 0;
		}

		$sort = $options['defaultSort'];

		usort(
			$rows,
			static function ( $a, $b ) use ( $sort ) {
				if ( 'price_asc' === $sort || 'price_desc' === $sort ) {
					$diff = (float) $a['price'] <=> (float) $b['price'];

					if ( 0 !== $diff ) {
						return 'price_asc' === $sort ? $diff : -$diff;
					}
				} elseif ( 'relevance' === $sort && $a['score'] !== $b['score'] ) {
					return $b['score'] <=> $a['score'];
				}

				// Newest first, then the higher ID, so the order never changes between requests.
				$date = strcmp( (string) $b['date'], (string) $a['date'] );

				return 0 !== $date ? $date : (int) $b['id'] <=> (int) $a['id'];
			}
		);

		return array_map( 'intval', array_column( $rows, 'id' ) );
	}

	/**
	 * Score one product for relevance. Title and SKU matches count most.
	 *
	 * @param array<string,mixed>          $row      Product row.
	 * @param string                       $term     Term that was searched.
	 * @param array<int,array<int,string>> $units    Units that were searched.
	 * @param array<string,mixed>          $options  Search options.
	 * @param array<int,int>               $featured Featured product IDs as keys.
	 * @return float
	 */
	private static function score( $row, $term, $units, $options, $featured ) {
		$title = self::lower( (string) $row['title'] );
		$sku   = self::lower( (string) $row['sku'] );
		$score = 0.0;

		if ( $title === $term ) {
			$score += 100;
		} elseif ( 0 === strpos( $title, $term ) ) {
			$score += 60;
		} elseif ( false !== strpos( $title, $term ) ) {
			$score += 40;
		}

		if ( '' !== $sku && $sku === $term ) {
			$score += 80;
		}

		foreach ( $units as $unit ) {
			foreach ( $unit as $word ) {
				if ( false === strpos( $title, $word ) ) {
					continue;
				}

				// A whole-word match beats part of a longer word.
				$score += preg_match( '/(^|[^\p{L}\p{N}])' . preg_quote( $word, '/' ) . '($|[^\p{L}\p{N}])/u', $title ) ? 15 : 10;
				break;
			}
		}
return $score;
	}

	/**
	 * Keep only products a shopper can find: published, not hidden from search, and in stock when required.
	 *
	 * @param array<int,int>      $ids     Product IDs.
	 * @param array<string,mixed> $options Search options.
	 * @return array<int,int> IDs in the given order.
	 */
	private static function filter_searchable( $ids, $options ) {
		$kept = array();

		foreach ( $ids as $id ) {
			$product = wc_get_product( $id );

			if ( ! $product || 'publish' !== $product->get_status() || ! in_array( $product->get_catalog_visibility(), array( 'visible', 'search' ), true ) ) {
				continue;
			}

			if ( $options['hideOutOfStock'] && ! $product->is_in_stock() ) {
				continue;
			}

			$kept[] = (int) $id;
		}

		return $kept;
	}
/**
	 * Return the cache key for a search. It changes when the term, the options or the cache version change.
	 *
	 * @param string              $term    Cleaned term.
	 * @param array<string,mixed> $options Search options.
	 * @return string
	 */
	private static function get_cache_key( $term, $options ) {
		return 'kufs_ss_' . md5( $term . '|' . wp_json_encode( $options ) . '|' . (string) get_option( self::CACHE_VERSION_OPTION, '0' ) );
	}

	/**
	 * Lowercase, trim, squeeze spaces and cut a term to the allowed length.
	 *
	 * @param mixed $term Raw term.
	 * @return string
	 */
	public static function clean_term( $term ) {
		$term = self::lower( trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $term ) ) ) );

		return function_exists( 'mb_substr' ) ? mb_substr( $term, 0, self::MAX_LENGTH ) : substr( $term, 0, self::MAX_LENGTH );
	}

	/**
	 * Lowercase text, multibyte-safe.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function lower( $text ) {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text ) : strtolower( $text );
	}

	/**
	 * Count characters, multibyte-safe.
	 *
	 * @param string $text Text.
	 * @return int
	 */
	private static function length( $text ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $text ) : strlen( $text );
	}
}
