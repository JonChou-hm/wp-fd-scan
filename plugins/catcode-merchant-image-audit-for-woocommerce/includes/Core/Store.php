<?php
/**
 * Audit tables: writing the result of one product, summaries, the list and the CSV rows.
 *
 * Verdict of a product or variation — what Google Merchant Center would get as image_link:
 *  - ok:      the main image is large enough;
 *  - fixable: the main image is not, but another image of the product (gallery, parent) is;
 *  - small:   no image of the product is large enough;
 *  - bad:     the main image cannot be used at all (missing file, unsupported format, over Google's limits)
 *             and no other image is large enough;
 *  - none:    the product has no image.
 *
 * @package CatcodeMia
 */

namespace CatcodeMia\Core;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own audit tables.
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- the only SQL put together in code are fixed fragments of this class and runs of %d / %s placeholders; every value goes through $wpdb->prepare().

class Store {

	public const VERDICTS = array( 'ok', 'fixable', 'small', 'bad', 'none' );

	public const PER_PAGE = 50;

	public static function images_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'catcode_mia_images';
	}

	public static function products_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'catcode_mia_products';
	}

	public static function truncate(): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', self::images_table() ) );
		$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', self::products_table() ) );
	}

	/** Forget a product and its variations. */
	public static function delete_product( int $product_id ): void {
		global $wpdb;
		foreach ( array( self::images_table(), self::products_table() ) as $table ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE product_id = %d OR parent_id = %d', $table, $product_id, $product_id ) );
		}
	}

	/**
	 * Replace everything stored for one product (and its variations).
	 *
	 * @param array<int,array<string,mixed>> $images Image rows.
	 * @param array<int,array<string,mixed>> $items  Product / variation rows.
	 */
	public static function save_product( int $product_id, array $images, array $items ): void {
		global $wpdb;
		self::delete_product( $product_id );
		foreach ( $images as $row ) {
			$wpdb->insert(
				self::images_table(),
				array(
					'product_id'    => (int) $row['product_id'],
					'parent_id'     => (int) $row['parent_id'],
					'attachment_id' => (int) $row['attachment_id'],
					'role'          => (string) $row['role'],
					'pos'           => (int) $row['pos'],
					'width'         => (int) $row['width'],
					'height'        => (int) $row['height'],
					'bytes'         => (int) $row['bytes'],
					'mime'          => substr( (string) $row['mime'], 0, 50 ),
					'status'        => (string) $row['status'],
					'below_rec'     => (int) $row['below_rec'],
					'better_id'     => (int) $row['better_id'],
					'better_w'      => (int) $row['better_w'],
					'better_h'      => (int) $row['better_h'],
					'better_kind'   => (string) $row['better_kind'],
					'better_file'   => substr( (string) $row['better_file'], 0, 255 ),
				),
				array( '%d', '%d', '%d', '%s', '%d', '%d', '%d', '%d', '%s', '%s', '%d', '%d', '%d', '%d', '%s', '%s' )
			);
		}
		foreach ( $items as $row ) {
			$wpdb->replace(
				self::products_table(),
				array(
					'product_id'  => (int) $row['product_id'],
					'parent_id'   => (int) $row['parent_id'],
					'ptype'       => substr( (string) $row['ptype'], 0, 20 ),
					'verdict'     => (string) $row['verdict'],
					'main_id'     => (int) $row['main_id'],
					'main_w'      => (int) $row['main_w'],
					'main_h'      => (int) $row['main_h'],
					'best_id'     => (int) $row['best_id'],
					'images'      => (int) $row['images'],
					'bad_extra'   => (int) $row['bad_extra'],
					'library_fix' => (int) $row['library_fix'],
					'scanned'     => time(),
				),
				array( '%d', '%d', '%s', '%s', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%d' )
			);
		}
	}

	/**
	 * Counters for the overview. "Items" are what a feed sends to Google: simple products and
	 * variations; the parent of a variable product is counted separately.
	 *
	 * @return array<string,int>
	 */
	public static function summary(): array {
		global $wpdb;
		$out = array(
			'items'        => 0,
			'products'     => 0,
			'images'       => 0,
			'img_small'    => 0,
			'img_bad'      => 0,
			'img_rec'      => 0,
			'better'       => 0,
			'better_lib'   => 0,
			'better_file'  => 0,
			'better_edit'  => 0,
			'extra_bad'    => 0,
		);
		foreach ( self::VERDICTS as $v ) {
			$out[ 'v_' . $v ] = 0;
		}

		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT verdict, COUNT(*) AS n FROM %i WHERE ptype <> 'variable' GROUP BY verdict", self::products_table() ), ARRAY_A );
		foreach ( (array) $rows as $r ) {
			if ( isset( $out[ 'v_' . $r['verdict'] ] ) ) {
				$out[ 'v_' . $r['verdict'] ] = (int) $r['n'];
			}
			$out['items'] += (int) $r['n'];
		}
		$out['products']  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE parent_id = 0', self::products_table() ) );
		$out['extra_bad'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE ptype <> 'variable' AND bad_extra > 0", self::products_table() ) );

		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT status, better_kind, below_rec, COUNT(DISTINCT attachment_id) AS n FROM %i WHERE attachment_id > 0 GROUP BY status, better_kind, below_rec', self::images_table() ), ARRAY_A );
		foreach ( (array) $rows as $r ) {
			$n              = (int) $r['n'];
			$out['images'] += $n;
			if ( 'small' === $r['status'] ) {
				$out['img_small'] += $n;
			} elseif ( 'ok' !== $r['status'] ) {
				$out['img_bad'] += $n;
			}
			if ( (int) $r['below_rec'] && 'ok' === $r['status'] ) {
				$out['img_rec'] += $n;
			}
			if ( 'library' === $r['better_kind'] ) {
				$out['better_lib'] += $n;
			} elseif ( 'file' === $r['better_kind'] ) {
				$out['better_file'] += $n;
			} elseif ( 'edited' === $r['better_kind'] ) {
				$out['better_edit'] += $n;
			}
		}
		$out['better'] = $out['better_lib'] + $out['better_file'] + $out['better_edit'];
		return $out;
	}

	/**
	 * Products and variations for the list screen.
	 *
	 * @param string $filter problems | fixable | small | bad | none | better | extra | all.
	 * @return array{rows:array<int,array<string,mixed>>,total:int}
	 */
	public static function items( string $filter, int $page, int $per_page = self::PER_PAGE ): array {
		global $wpdb;
		list( $where, $args ) = self::filter_sql( $filter );
		$offset = max( 0, ( $page - 1 ) * $per_page );

		$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE ' . $where, array_merge( array( self::products_table() ), $args ) ) );
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE ' . $where . ' ORDER BY FIELD(verdict, \'none\', \'bad\', \'small\', \'fixable\', \'ok\'), product_id LIMIT %d OFFSET %d',
				array_merge( array( self::products_table() ), $args, array( $per_page, $offset ) )
			),
			ARRAY_A
		);
		return array(
			'rows'  => is_array( $rows ) ? $rows : array(),
			'total' => $total,
		);
	}

	/**
	 * @return array{0:string,1:array<int,mixed>}
	 */
	private static function filter_sql( string $filter ): array {
		$base = "ptype <> 'variable'";
		switch ( $filter ) {
			case 'all':
				return array( $base, array() );
			case 'fixable':
			case 'small':
			case 'bad':
			case 'none':
				return array( $base . ' AND verdict = %s', array( $filter ) );
			case 'better':
				return array( $base . ' AND library_fix > 0', array() );
			case 'extra':
				return array( $base . ' AND bad_extra > 0', array() );
			default: // problems.
				return array( $base . " AND (verdict <> 'ok' OR bad_extra > 0)", array() );
		}
	}

	/**
	 * Image rows of a set of products / variations, keyed by product_id. A variation also gets the
	 * images of its parent (main and gallery), which Google receives for it.
	 *
	 * @param array<int,array<string,mixed>> $items Rows from items().
	 * @return array<int,array<int,array<string,mixed>>>
	 */
	public static function images_for( array $items ): array {
		global $wpdb;
		$ids = array();
		foreach ( $items as $item ) {
			$ids[] = (int) $item['product_id'];
			if ( (int) $item['parent_id'] > 0 ) {
				$ids[] = (int) $item['parent_id'];
			}
		}
		$ids = array_values( array_unique( array_filter( $ids ) ) );
		if ( ! $ids ) {
			return array();
		}
		$place = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE product_id IN (' . $place . ') ORDER BY product_id, pos', array_merge( array( self::images_table() ), $ids ) ), ARRAY_A );
		$by    = array();
		foreach ( (array) $rows as $r ) {
			$by[ (int) $r['product_id'] ][] = $r;
		}
		$out = array();
		foreach ( $items as $item ) {
			$pid  = (int) $item['product_id'];
			$own  = isset( $by[ $pid ] ) ? $by[ $pid ] : array();
			$par  = (int) $item['parent_id'] > 0 && isset( $by[ (int) $item['parent_id'] ] ) ? $by[ (int) $item['parent_id'] ] : array();
			$out[ $pid ] = array_merge( $own, $par );
		}
		return $out;
	}

	/**
	 * The product row and its variation rows.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function items_of_product( int $product_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE product_id = %d OR parent_id = %d ORDER BY parent_id, product_id', self::products_table(), $product_id, $product_id ), ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}

	/** Verdict of one product or variation, '' when it was not audited. */
	public static function verdict_of( int $product_id ): string {
		global $wpdb;
		return (string) $wpdb->get_var( $wpdb->prepare( 'SELECT verdict FROM %i WHERE product_id = %d', self::products_table(), $product_id ) );
	}

	/** @return array<int,string> product_id => verdict for a page of the Products list. */
	public static function verdicts_of( array $product_ids ): array {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'intval', $product_ids ) ) );
		if ( ! $ids ) {
			return array();
		}
		$place = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		// A variable product is as good as its worst variation that Google receives.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT product_id, parent_id, ptype, verdict, bad_extra FROM %i WHERE product_id IN (' . $place . ') OR parent_id IN (' . $place . ')', array_merge( array( self::products_table() ), $ids, $ids ) ), ARRAY_A );
		$rank   = array_flip( array( 'none', 'bad', 'small', 'fixable', 'ok' ) );
		$worst  = array();
		$parent = array();
		foreach ( (array) $rows as $r ) {
			$key = (int) $r['parent_id'] > 0 ? (int) $r['parent_id'] : (int) $r['product_id'];
			if ( 'variable' === $r['ptype'] ) {
				$parent[ $key ] = (string) $r['verdict'];
				continue;
			}
			if ( ! isset( $worst[ $key ] ) || $rank[ $r['verdict'] ] < $rank[ $worst[ $key ] ] ) {
				$worst[ $key ] = (string) $r['verdict'];
			}
		}
		// A variable product with no variation Google receives keeps its own verdict.
		$out = $worst + $parent;
		return $out;
	}

	/**
	 * Rows for the CSV, one per image slot, in pages.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function csv_page( bool $problems_only, int $after_id, int $limit ): array {
		global $wpdb;
		$where = "p.ptype <> 'variable' AND p.product_id > %d";
		if ( $problems_only ) {
			$where .= " AND (p.verdict <> 'ok' OR p.bad_extra > 0)";
		}
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT p.* FROM %i p WHERE ' . $where . ' ORDER BY p.product_id LIMIT %d', self::products_table(), $after_id, $limit ), ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}

	/** Products (parents) that use an attachment — re-audited when the image changes. */
	public static function products_using( int $attachment_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT product_id, parent_id FROM %i WHERE attachment_id = %d OR better_id = %d', self::images_table(), $attachment_id, $attachment_id ), ARRAY_A );
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$out[] = (int) $r['parent_id'] > 0 ? (int) $r['parent_id'] : (int) $r['product_id'];
		}
		return array_values( array_unique( $out ) );
	}
}
// phpcs:enable
