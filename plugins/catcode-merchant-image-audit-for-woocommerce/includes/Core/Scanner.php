<?php
/**
 * Audit run: walks the catalogue in small batches (admin AJAX, WP-CLI or the scheduled run) and
 * re-checks a single product whenever it or one of its images is saved.
 *
 * Which images a product sends follows Google for WooCommerce: the main image (or, without one,
 * the first gallery image) is image_link, the gallery images are additional_image_link; a
 * variation uses its own image and falls back to the parent's main image and gallery.
 *
 * @package CatcodeMia
 */

namespace CatcodeMia\Core;

defined( 'ABSPATH' ) || exit;

class Scanner {

	/** Products queued for a re-check at the end of this request. */
	private static $queue = array();

	/** True while this plugin itself saves a product — those saves are not re-checked again. */
	public static $saving = false;

	/** @return array<string,mixed> */
	public static function state(): array {
		$state = get_option( Installer::SCAN_OPTION, array() );
		return wp_parse_args(
			is_array( $state ) ? $state : array(),
			array(
				'status'   => '',  // '' never ran | running | done.
				'cursor'   => 0,
				'done'     => 0,
				'total'    => 0,
				'started'  => 0,
				'finished' => 0,
				'source'   => '',
			)
		);
	}

	/** @param array<string,mixed> $state Scan state. */
	private static function put_state( array $state ): void {
		update_option( Installer::SCAN_OPTION, $state, false );
	}

	/** A full audit finished at least once — only then single products are kept up to date. */
	public static function has_results(): bool {
		$state = self::state();
		return 'done' === $state['status'] || (int) $state['finished'] > 0;
	}

	/** Start a new full audit; the previous results are cleared. */
	public static function start( string $source = 'admin' ): array {
		Store::truncate();
		$state = array(
			'status'   => 'running',
			'cursor'   => 0,
			'done'     => 0,
			'total'    => self::count_products(),
			'started'  => time(),
			'finished' => 0,
			'source'   => $source,
		);
		self::put_state( $state );
		return $state;
	}

	/**
	 * Audit the next batch. Returns the state after the batch.
	 *
	 * @return array<string,mixed>
	 */
	public static function step( int $batch = 0 ): array {
		$state = self::state();
		if ( 'running' !== $state['status'] ) {
			return $state;
		}
		$batch = $batch > 0 ? $batch : max( 1, min( 200, Settings::int( 'batch' ) ) );
		$ids   = self::product_ids( (int) $state['cursor'], $batch );

		foreach ( $ids as $id ) {
			self::scan_product( $id );
			$state['cursor'] = $id;
			++$state['done'];
		}
		Inspector::flush();

		if ( count( $ids ) < $batch ) {
			$state['status']   = 'done';
			$state['finished'] = time();
			$state['done']     = max( (int) $state['done'], 0 );
			$state['total']    = max( (int) $state['total'], (int) $state['done'] );
			self::put_state( $state );
			/**
			 * A full audit has finished.
			 *
			 * @param array<string,mixed> $state Scan state.
			 */
			do_action( 'catcode_mia_scan_finished', $state );
			return $state;
		}

		self::put_state( $state );
		return $state;
	}

	public static function count_products(): int {
		global $wpdb;
		$statuses = Settings::statuses();
		$place    = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- a count over the catalogue; IN () is a run of %s placeholders.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status IN ($place)", $statuses ) );
		// phpcs:enable
	}

	/** @return array<int,int> */
	private static function product_ids( int $after, int $limit ): array {
		global $wpdb;
		$statuses = Settings::statuses();
		$place    = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- keyset pagination over the catalogue; IN () is a run of %s placeholders.
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status IN ($place) AND ID > %d ORDER BY ID ASC LIMIT %d", array_merge( $statuses, array( $after, $limit ) ) ) );
		// phpcs:enable
		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Audit one product (with its variations) and store the result.
	 *
	 * @return array<int,array<string,mixed>> The product / variation rows written.
	 */
	public static function scan_product( int $product_id ): array {
		$product = wc_get_product( $product_id );
		if ( ! $product || $product->is_type( 'variation' ) || ! in_array( $product->get_status(), Settings::statuses(), true ) || $product->is_type( 'grouped' ) ) {
			// A grouped product has no offer of its own; a draft or a deleted product is not audited.
			Store::delete_product( $product_id );
			return array();
		}

		$main_id = (int) $product->get_image_id( 'edit' );
		$gallery = array_values( array_filter( array_map( 'intval', (array) $product->get_gallery_image_ids( 'edit' ) ) ) );

		$variations = array();
		if ( $product->is_type( 'variable' ) ) {
			foreach ( (array) $product->get_children() as $vid ) {
				$variation = wc_get_product( (int) $vid );
				// Disabled variations are private posts: no feed sends them.
				if ( $variation && 'publish' === $variation->get_status() ) {
					$variations[] = $variation;
				}
			}
		}

		// Warm the caches for every attachment of this product in two queries.
		$all = array_merge( array( $main_id ), $gallery );
		foreach ( $variations as $variation ) {
			$all[] = (int) $variation->get_image_id( 'edit' );
		}
		$all = array_values( array_unique( array_filter( $all ) ) );
		if ( $all ) {
			_prime_post_caches( $all, false, true );
		}

		$images = array();
		$parent = self::image_rows( $product_id, 0, $main_id, $gallery, $images );

		$items   = array();
		$items[] = self::verdict_row( $product_id, 0, (string) $product->get_type(), $main_id, $gallery, $parent, $images );

		foreach ( $variations as $variation ) {
			$vid = (int) $variation->get_id();
			$own = (int) $variation->get_image_id( 'edit' );
			if ( $own > 0 && $own !== $main_id ) {
				$m        = Inspector::measure( $own );
				$images[] = self::image_row( $vid, $product_id, 'variation', 0, $m );
				$parent[ $own ] = $m;
			}
			$v_main = $own > 0 ? $own : $main_id;
			$items[] = self::verdict_row( $vid, $product_id, 'variation', $v_main, $gallery, $parent, $images );
		}

		Store::save_product( $product_id, $images, $items );

		/**
		 * One product has been audited.
		 *
		 * @param int                            $product_id Product ID (never a variation).
		 * @param array<int,array<string,mixed>> $items      The product row and one row per variation.
		 */
		do_action( 'catcode_mia_product_scanned', $product_id, $items );

		return $items;
	}

	/**
	 * Measure the main and gallery images of a product into $images.
	 *
	 * @param array<int,int>                 $gallery Gallery attachment IDs.
	 * @param array<int,array<string,mixed>> $images  Collected image rows.
	 * @return array<int,array<string,mixed>> attachment_id => measurement.
	 */
	private static function image_rows( int $product_id, int $parent_id, int $main_id, array $gallery, array &$images ): array {
		$seen = array();
		if ( $main_id > 0 ) {
			$seen[ $main_id ] = Inspector::measure( $main_id );
			$images[]         = self::image_row( $product_id, $parent_id, 'main', 0, $seen[ $main_id ] );
		}
		foreach ( $gallery as $i => $gid ) {
			if ( isset( $seen[ $gid ] ) ) {
				continue; // The same image twice is sent once.
			}
			$seen[ $gid ] = Inspector::measure( $gid );
			$images[]     = self::image_row( $product_id, $parent_id, 'gallery', $i + 1, $seen[ $gid ] );
		}
		return $seen;
	}

	/**
	 * @param array<string,mixed> $m Measurement.
	 * @return array<string,mixed>
	 */
	private static function image_row( int $product_id, int $parent_id, string $role, int $pos, array $m ): array {
		return array(
			'product_id'    => $product_id,
			'parent_id'     => $parent_id,
			'attachment_id' => (int) $m['id'],
			'role'          => $role,
			'pos'           => $pos,
			'width'         => (int) $m['width'],
			'height'        => (int) $m['height'],
			'bytes'         => (int) $m['bytes'],
			'mime'          => (string) $m['mime'],
			'status'        => (string) $m['status'],
			'below_rec'     => (int) $m['below_rec'],
			'better_id'     => (int) $m['better_id'],
			'better_w'      => (int) $m['better_w'],
			'better_h'      => (int) $m['better_h'],
			'better_kind'   => (string) $m['better_kind'],
			'better_file'   => (string) $m['better_file'],
		);
	}

	/**
	 * What Google would get for this product or variation.
	 *
	 * @param array<int,int>                 $gallery  Gallery IDs (the parent's for a variation).
	 * @param array<int,array<string,mixed>> $measured attachment_id => measurement.
	 * @param array<int,array<string,mixed>> $images   Image rows, to count the fixes from the library.
	 * @return array<string,mixed>
	 */
	private static function verdict_row( int $id, int $parent_id, string $ptype, int $main_id, array $gallery, array $measured, array $images ): array {
		$extra = $gallery;
		if ( $main_id <= 0 && $extra ) {
			$main_id = (int) array_shift( $extra ); // Feeds promote the first gallery image.
		}
		$extra = array_values( array_diff( array_unique( $extra ), array( $main_id ) ) );

		$row = array(
			'product_id'  => $id,
			'parent_id'   => $parent_id,
			'ptype'       => $ptype,
			'verdict'     => 'none',
			'main_id'     => $main_id,
			'main_w'      => 0,
			'main_h'      => 0,
			'best_id'     => 0,
			'images'      => ( $main_id > 0 ? 1 : 0 ) + count( $extra ),
			'bad_extra'   => 0,
			'library_fix' => 0,
		);
		if ( $main_id <= 0 ) {
			return $row;
		}

		$main = isset( $measured[ $main_id ] ) ? $measured[ $main_id ] : Inspector::measure( $main_id );

		$row['main_w'] = (int) $main['width'];
		$row['main_h'] = (int) $main['height'];

		foreach ( $extra as $gid ) {
			if ( isset( $measured[ $gid ] ) && 'ok' !== $measured[ $gid ]['status'] ) {
				++$row['bad_extra'];
			}
		}

		$used = array_merge( array( $main_id ), $extra );
		foreach ( $images as $img ) {
			if ( in_array( (int) $img['attachment_id'], $used, true ) && '' !== $img['better_kind'] ) {
				++$row['library_fix'];
			}
		}

		if ( 'ok' === $main['status'] ) {
			$row['verdict'] = 'ok';
			return $row;
		}
		foreach ( $extra as $gid ) {
			if ( isset( $measured[ $gid ] ) && 'ok' === $measured[ $gid ]['status'] ) {
				$row['verdict'] = 'fixable';
				$row['best_id'] = $gid;
				return $row;
			}
		}
		$row['verdict'] = 'small' === $main['status'] ? 'small' : 'bad';
		return $row;
	}

	/* ------------------------------------------------------------ keeping results fresh */

	public static function register_live_updates(): void {
		add_action( 'woocommerce_new_product', array( __CLASS__, 'queue' ), 50 );
		add_action( 'woocommerce_update_product', array( __CLASS__, 'queue' ), 50 );
		add_action( 'woocommerce_new_product_variation', array( __CLASS__, 'queue_variation' ), 50 );
		add_action( 'woocommerce_update_product_variation', array( __CLASS__, 'queue_variation' ), 50 );
		add_action( 'before_delete_post', array( __CLASS__, 'forget' ) );
		add_action( 'wp_trash_post', array( __CLASS__, 'forget' ) );
		add_filter( 'wp_update_attachment_metadata', array( __CLASS__, 'attachment_changed' ), 50, 2 );
		add_action( 'shutdown', array( __CLASS__, 'flush_queue' ) );
	}

	/** @param mixed $product_id Product ID. */
	public static function queue( $product_id ): void {
		if ( self::$saving || ! Settings::is_on( 'rescan_on_save' ) || ! self::has_results() ) {
			return;
		}
		self::$queue[ (int) $product_id ] = true;
	}

	/** @param mixed $variation_id Variation ID. */
	public static function queue_variation( $variation_id ): void {
		$parent = (int) wp_get_post_parent_id( (int) $variation_id );
		if ( $parent > 0 ) {
			self::queue( $parent );
		}
	}

	/** @param mixed $post_id Post ID. */
	public static function forget( $post_id ): void {
		$post_id = (int) $post_id;
		$type    = get_post_type( $post_id );
		if ( 'product' === $type ) {
			Store::delete_product( $post_id );
		} elseif ( 'product_variation' === $type ) {
			self::queue_variation( $post_id );
		}
	}

	/**
	 * An image was edited or regenerated: the products that use it are re-checked.
	 *
	 * @param mixed $data          Attachment metadata.
	 * @param mixed $attachment_id Attachment ID.
	 * @return mixed
	 */
	public static function attachment_changed( $data, $attachment_id ) {
		if ( self::has_results() && Settings::is_on( 'rescan_on_save' ) ) {
			foreach ( Store::products_using( (int) $attachment_id ) as $pid ) {
				self::$queue[ $pid ] = true;
			}
		}
		return $data;
	}

	public static function flush_queue(): void {
		if ( ! self::$queue ) {
			return;
		}
		$ids         = array_keys( self::$queue );
		self::$queue = array();
		Inspector::flush();
		foreach ( array_slice( $ids, 0, 200 ) as $id ) {
			if ( 'running' === self::state()['status'] && $id > (int) self::state()['cursor'] ) {
				continue; // The running audit will get there.
			}
			self::scan_product( (int) $id );
		}
	}
}
