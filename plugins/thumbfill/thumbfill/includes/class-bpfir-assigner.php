<?php
/**
 * Hands out pool images as featured images.
 *
 * @package BPFIR
 */

defined( 'ABSPATH' ) || exit;

class BPFIR_Assigner {

	/**
	 * @var BPFIR_Pool
	 */
	private $pool;

	/**
	 * @param BPFIR_Pool $pool Image pool.
	 */
	public function __construct( BPFIR_Pool $pool ) {
		$this->pool = $pool;
	}

	/**
	 * @return string Content type of the pool.
	 */
	public function type(): string {
		return $this->pool->type();
	}

	/**
	 * @return BPFIR_Pool
	 */
	public function pool(): BPFIR_Pool {
		return $this->pool;
	}

	/**
	 * Returns the next image from a shuffled queue of the pool, so every image
	 * is used once before any is used again, and the same image is never
	 * handed out twice in a row while the pool has two or more images.
	 * The queue lives in an option so the spread holds across requests.
	 *
	 * @return int|null Attachment ID, or null when the pool is empty.
	 */
	public function next_image() {
		$pool = $this->pool->get();
		if ( array() === $pool ) {
			return null;
		}

		$queue = get_option( bpfir_option( BPFIR_OPT_QUEUE, $this->type() ), array() );
		$items = isset( $queue['items'] ) && is_array( $queue['items'] ) ? array_map( 'intval', $queue['items'] ) : array();
		$last  = isset( $queue['last'] ) ? (int) $queue['last'] : 0;
		$items = array_values( array_intersect( $items, $pool ) );

		if ( array() === $items ) {
			$items = $pool;
			shuffle( $items );
			if ( count( $items ) >= 2 && $items[0] === $last ) {
				$items[0] = $items[1];
				$items[1] = $last;
			}
		}

		$id = array_shift( $items );
		update_option(
			bpfir_option( BPFIR_OPT_QUEUE, $this->type() ),
			array(
				'items' => $items,
				'last'  => $id,
			),
			false
		);
		return $id;
	}

	/**
	 * @param int $post_id Post ID.
	 * @return bool True when the post's featured image points at an existing attachment.
	 */
	public function has_valid_thumbnail( $post_id ) {
		$thumb = (int) get_post_meta( $post_id, '_thumbnail_id', true );
		return $thumb > 0 && 'attachment' === get_post_type( $thumb );
	}

	/**
	 * Published items of the pool's type with no featured image, or one that points at a missing attachment.
	 *
	 * The "needs an image" rule is written out in each query below, so every query is prepared whole:
	 * LEFT JOIN the post's _thumbnail_id meta and the attachment it points at, then keep published items
	 * of the pool's type where the meta is missing or the attachment is. needing_image_clauses() holds
	 * the same rule for the Posts and Pages screens.
	 *
	 * @param int $limit Maximum number of IDs.
	 * @return int[] Post IDs, ascending.
	 */
	public function posts_needing_image( $limit ) {
		global $wpdb;
		$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- live list that changes with every batch.
			$wpdb->prepare(
				"SELECT DISTINCT p.ID FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_thumbnail_id' LEFT JOIN {$wpdb->posts} a ON a.ID = pm.meta_value AND a.post_type = 'attachment' WHERE p.post_type = %s AND p.post_status = 'publish' AND ( pm.meta_id IS NULL OR a.ID IS NULL ) ORDER BY p.ID ASC LIMIT %d",
				$this->type(),
				(int) $limit
			)
		);
		return array_map( 'intval', $ids );
	}

	/**
	 * @return int Number of published items of the pool's type that need an image.
	 */
	public function count_needing_image() {
		global $wpdb;
		return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- live count that changes with every batch.
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_thumbnail_id' LEFT JOIN {$wpdb->posts} a ON a.ID = pm.meta_value AND a.post_type = 'attachment' WHERE p.post_type = %s AND p.post_status = 'publish' AND ( pm.meta_id IS NULL OR a.ID IS NULL )",
				$this->type()
			)
		);
	}

	/**
	 * Rows for the items that need an image, newest first.
	 *
	 * @param int[]|null $ids   Limit to these IDs, or null for all.
	 * @param int        $limit Maximum number of rows, or 0 for no limit.
	 * @return array<int, array{id:int, title:string, date:string, iso:string}>
	 */
	public function needing_image_items( $ids = null, $limit = 0 ) {
		global $wpdb;
		$cap = $limit > 0 ? (int) $limit : PHP_INT_MAX;
		if ( is_array( $ids ) ) {
			$ids = array_values(
				array_filter(
					array_map( 'intval', $ids ),
					function ( $id ) {
						return $id > 0;
					}
				)
			);
			if ( array() === $ids ) {
				return array();
			}
			$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- live list that changes with every batch.
				$wpdb->prepare(
					"SELECT DISTINCT p.ID, p.post_title, p.post_date FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_thumbnail_id' LEFT JOIN {$wpdb->posts} a ON a.ID = pm.meta_value AND a.post_type = 'attachment' WHERE p.post_type = %s AND p.post_status = 'publish' AND ( pm.meta_id IS NULL OR a.ID IS NULL ) AND p.ID IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ') ORDER BY p.post_date DESC, p.ID DESC LIMIT %d',
					array_merge( array( $this->type() ), $ids, array( $cap ) )
				)
			);
		} else {
			$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- live list that changes with every batch.
				$wpdb->prepare(
					"SELECT DISTINCT p.ID, p.post_title, p.post_date FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_thumbnail_id' LEFT JOIN {$wpdb->posts} a ON a.ID = pm.meta_value AND a.post_type = 'attachment' WHERE p.post_type = %s AND p.post_status = 'publish' AND ( pm.meta_id IS NULL OR a.ID IS NULL ) ORDER BY p.post_date DESC, p.ID DESC LIMIT %d",
					$this->type(),
					$cap
				)
			);
		}
		$items = array();
		foreach ( $rows as $row ) {
			$items[] = array(
				'id'    => (int) $row->ID,
				'title' => '' === $row->post_title ? __( '(no title)', 'thumbfill' ) : $row->post_title,
				'date'  => mysql2date( get_option( 'date_format' ), $row->post_date ),
				'iso'   => mysql2date( 'Y-m-d', $row->post_date ),
			);
		}
		return $items;
	}

	/**
	 * Gives one post the next pool image and marks it as assigned by the plugin.
	 *
	 * @param int $post_id Post ID.
	 * @return int|null The image ID, or null when the pool is empty or saving failed.
	 */
	public function assign( $post_id ) {
		$image_id = $this->next_image();
		if ( null === $image_id ) {
			return null;
		}
		if ( ! set_post_thumbnail( $post_id, $image_id ) ) {
			return null;
		}
		update_post_meta( $post_id, BPFIR_META_ASSIGNED, $image_id );
		return $image_id;
	}

	/**
	 * Assigns images to the next items that need one, or only to the given IDs.
	 *
	 * With IDs, done_ids lists every given ID that no longer needs an image after
	 * the batch: assigned now, set elsewhere, of another type, unpublished or missing.
	 * An assign that fails still needs an image, so its ID stays out.
	 * Without IDs, done_ids lists the IDs assigned in this batch.
	 *
	 * @param int        $limit Posts to handle in this batch.
	 * @param int[]|null $ids   Only these IDs (at most $limit of them), or null for the next ones.
	 * @return array{processed:int, skipped:int, remaining:int, done_ids:int[]}
	 */
	public function assign_batch( $limit = BPFIR_BATCH_SIZE, $ids = null ) {
		$processed = 0;
		$skipped   = 0;
		$done      = array();
		if ( is_array( $ids ) ) {
			$sent = array_map( 'intval', array_slice( $ids, 0, $limit ) );
			$todo = wp_list_pluck( $this->needing_image_items( $sent ), 'id' );
		} else {
			$todo = $this->posts_needing_image( $limit );
		}
		foreach ( $todo as $post_id ) {
			if ( null === $this->assign( $post_id ) ) {
				$skipped++;
			} else {
				$processed++;
				$done[] = $post_id;
			}
		}
		if ( is_array( $ids ) ) {
			$done = array_values( array_diff( $sent, wp_list_pluck( $this->needing_image_items( $sent ), 'id' ) ) );
		}
		return array(
			'processed' => $processed,
			'skipped'   => $skipped,
			'remaining' => $this->count_needing_image(),
			'done_ids'  => $done,
		);
	}

	/**
	 * Items of the pool's type, any status, that carry the plugin's marker.
	 *
	 * @param int $limit Maximum number of IDs.
	 * @return int[] Post IDs, ascending.
	 */
	public function posts_assigned_by_plugin( $limit ) {
		global $wpdb;
		$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- reads the plugin's own marker; results change with every batch.
			$wpdb->prepare(
				"SELECT DISTINCT pm.post_id FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = %s AND p.post_type = %s ORDER BY pm.post_id ASC LIMIT %d",
				BPFIR_META_ASSIGNED,
				$this->type(),
				(int) $limit
			)
		);
		return array_map( 'intval', $ids );
	}

	/**
	 * @return int Number of items of the pool's type that carry the plugin's marker.
	 */
	public function count_assigned() {
		global $wpdb;
		return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- live count of the plugin's own marker.
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT pm.post_id) FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = %s AND p.post_type = %s",
				BPFIR_META_ASSIGNED,
				$this->type()
			)
		);
	}

	/**
	 * Removes the featured image only if it is still the one the plugin set,
	 * so images a user picked since are kept. Always clears the marker.
	 *
	 * @param int $post_id Post ID.
	 * @return bool True when the featured image was removed.
	 */
	public function unassign( $post_id ) {
		$marker  = (int) get_post_meta( $post_id, BPFIR_META_ASSIGNED, true );
		$removed = false;
		if ( $marker > 0 && (int) get_post_meta( $post_id, '_thumbnail_id', true ) === $marker ) {
			delete_post_thumbnail( $post_id );
			$removed = true;
		}
		delete_post_meta( $post_id, BPFIR_META_ASSIGNED );
		return $removed;
	}

	/**
	 * @param int $limit Posts to handle in this batch.
	 * @return array{processed:int, removed:int, remaining:int}
	 */
	public function unassign_batch( $limit = BPFIR_BATCH_SIZE ) {
		$processed = 0;
		$removed   = 0;
		foreach ( $this->posts_assigned_by_plugin( $limit ) as $post_id ) {
			$processed++;
			if ( $this->unassign( $post_id ) ) {
				$removed++;
			}
		}
		return array(
			'processed' => $processed,
			'removed'   => $removed,
			'remaining' => $this->count_assigned(),
		);
	}

	/**
	 * JOIN and WHERE for the posts_clauses filter on the Posts and Pages screens, which limit the
	 * screen's query on the posts table to published items of the pool's type with no featured image,
	 * or one that points at a missing attachment. Same rule as the queries above.
	 *
	 * @return array{join:string, where:string} Clauses; WHERE starts with " AND".
	 */
	public function needing_image_clauses() {
		global $wpdb;
		return array(
			'join'  => " LEFT JOIN {$wpdb->postmeta} bpfir_pm ON bpfir_pm.post_id = {$wpdb->posts}.ID AND bpfir_pm.meta_key = '_thumbnail_id'"
				. " LEFT JOIN {$wpdb->posts} bpfir_a ON bpfir_a.ID = bpfir_pm.meta_value AND bpfir_a.post_type = 'attachment'",
			'where' => $wpdb->prepare( " AND {$wpdb->posts}.post_type = %s AND {$wpdb->posts}.post_status = 'publish' AND ( bpfir_pm.meta_id IS NULL OR bpfir_a.ID IS NULL )", $this->type() ),
		);
	}
}
