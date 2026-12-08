<?php
/**
 * Turns a Library filter into a WordPress query.
 *
 * @package TagDuck
 */

namespace TagDuck\Library;

use TagDuck\Queue\AttachmentStore;
use TagDuck\Queue\FileSelector;
use TagDuck\Queue\State;

defined( 'ABSPATH' ) || exit;

/**
 * One `WP_Query` for IDs only (meta clauses for alt text and TagDuck state, `m` for the month, a few
 * fixed `posts_where` fragments for search and "attached to"); rows are filled in afterwards in
 * batches by LibraryItems. Nothing here reads files or scans post content.
 *
 * Scope: `author` (int, 0 = everyone), `selectable` (only images TagDuck can take now: supported
 * format, not in the queue), `exclude` (IDs), `cursor` (only IDs below it), `described` (only
 * images that already have a suggestion or an accepted one).
 */
class LibraryQuery {

	private const ALT_KEY = '_wp_attachment_image_alt';

	/** Query variable that marks our own query, so other plugins' queries never get our WHERE fragments. */
	private const MARKER = 'tagduck_library';

	/**
	 * Woo gallery index.
	 *
	 * @var GalleryIndex
	 */
	private GalleryIndex $gallery;

	/**
	 * Constructor.
	 *
	 * @param GalleryIndex|null $gallery Gallery index.
	 */
	public function __construct( ?GalleryIndex $gallery = null ) {
		$this->gallery = $gallery ?? new GalleryIndex();
	}

	/**
	 * Whether the "products" attachment filter exists (WooCommerce registered the post type).
	 *
	 * @return bool
	 */
	public static function woo_active(): bool {
		return post_type_exists( 'product' );
	}

	/**
	 * Builds a scope.
	 *
	 * @param int   $author     Only this author's uploads (0 = everyone's).
	 * @param bool  $selectable Only images that can be queued now.
	 * @param int[] $exclude    IDs to leave out.
	 * @param int   $cursor     Only IDs below this one (0 = no cursor).
	 * @param bool  $described  Only images with a suggestion or an accepted one.
	 * @return array{author:int,selectable:bool,exclude:list<int>,cursor:int,described:bool}
	 */
	public static function scope( int $author = 0, bool $selectable = false, array $exclude = array(), int $cursor = 0, bool $described = false ): array {
		return array(
			'author'     => $author,
			'selectable' => $selectable,
			'exclude'    => array_values( array_map( 'intval', $exclude ) ),
			'cursor'     => $cursor,
			'described'  => $described,
		);
	}

	/**
	 * Scope for the current user: people who may not edit other people's media only see their own uploads.
	 *
	 * @param bool  $selectable Only images that can be queued now.
	 * @param int[] $exclude    IDs to leave out.
	 * @param int   $cursor     Only IDs below this one (0 = no cursor).
	 * @param bool  $described  Only images with a suggestion or an accepted one.
	 * @return array{author:int,selectable:bool,exclude:list<int>,cursor:int,described:bool}
	 */
	public static function scope_for_current_user( bool $selectable = false, array $exclude = array(), int $cursor = 0, bool $described = false ): array {
		return self::scope( current_user_can( 'edit_others_posts' ) ? 0 : get_current_user_id(), $selectable, $exclude, $cursor, $described );
	}

	/**
	 * The given image IDs that the scope lets the person see, in the given order. Always confirms with one query per
	 * 1000 IDs that they are existing attachments with a status the Library lists ('inherit', 'private', 'publish'),
	 * so a made-up or foreign (post, product, trashed) ID is never passed on. Without `edit_others_posts` (an `author`
	 * in the scope) the attachment must also be the person's own upload.
	 *
	 * @param int[]                                                                         $ids   Attachment IDs.
	 * @param array{author:int,selectable:bool,exclude:list<int>,cursor:int,described:bool} $scope Scope.
	 * @return list<int>
	 */
	public static function limit_to_scope( array $ids, array $scope ): array {
		global $wpdb;
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ), static fn( int $id ): bool => $id > 0 ) ) );
		if ( array() === $ids ) {
			return $ids;
		}
		$allowed = array();
		foreach ( array_chunk( $ids, 1000 ) as $chunk ) {
			$marks = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
			$mine  = $scope['author'] > 0 ? ' AND post_author = %d' : '';
			$args  = $scope['author'] > 0 ? array_merge( array( $scope['author'] ), $chunk ) : $chunk;
			$rows  = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_status IN ( 'inherit', 'private', 'publish' ){$mine} AND ID IN ( {$marks} )", ...$args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Core table; the optional condition is a fixed fragment, placeholders built from a count.
			foreach ( (array) $rows as $id ) {
				$allowed[ (int) $id ] = true;
			}
		}

		return array_values( array_filter( $ids, static fn( int $id ): bool => isset( $allowed[ $id ] ) ) );
	}

	/**
	 * `WP_Query` arguments.
	 *
	 * @param array<string,string>                                                          $filter Normalised filter.
	 * @param array{author:int,selectable:bool,exclude:list<int>,cursor:int,described:bool} $scope  Scope.
	 * @param int                                                                           $page   Page (1-based).
	 * @param int                                                                           $per_page Page size (-1 = all).
	 * @param bool                                                                          $count_rows Whether to count all matches (batches do not need it).
	 * @return array<string,mixed>
	 */
	public function args( array $filter, array $scope, int $page, int $per_page, bool $count_rows = true ): array {
		$groups = array();

		if ( Filter::ALT_MISSING === $filter['alt'] ) {
			$groups[] = array(
				'relation' => 'OR',
				array(
					'key'     => self::ALT_KEY,
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => self::ALT_KEY,
					'value'   => '',
					'compare' => '=',
				),
			);
		} elseif ( Filter::ALT_HAS === $filter['alt'] ) {
			$groups[] = array(
				'key'     => self::ALT_KEY,
				'value'   => '',
				'compare' => '!=',
			);
		}

		switch ( $filter['status'] ) {
			case Filter::STATUS_NONE:
				$groups[] = array(
					'relation' => 'OR',
					array(
						'key'     => AttachmentStore::META_STATE,
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => AttachmentStore::META_STATE,
						'value'   => array( State::ERROR, State::SKIPPED, State::CANCELED ),
						'compare' => 'IN',
					),
				);
				break;
			case Filter::STATUS_READY:
				$groups[] = array(
					'key'     => AttachmentStore::META_STATE,
					'value'   => State::SUGGESTED,
					'compare' => '=',
				);
				break;
			case Filter::STATUS_ACCEPTED:
				$groups[] = array(
					'key'     => AttachmentStore::META_STATE,
					'value'   => State::ACCEPTED,
					'compare' => '=',
				);
				break;
			default:
				if ( $scope['selectable'] ) {
					// "All" still never selects what is already in the queue.
					$groups[] = array(
						'relation' => 'OR',
						array(
							'key'     => AttachmentStore::META_STATE,
							'compare' => 'NOT EXISTS',
						),
						array(
							'key'     => AttachmentStore::META_STATE,
							'value'   => State::in_pipeline(),
							'compare' => 'NOT IN',
						),
					);
				}
		}

		if ( $scope['described'] ) {
			$groups[] = array(
				'key'     => AttachmentStore::META_STATE,
				'value'   => array( State::SUGGESTED, State::ACCEPTED ),
				'compare' => 'IN',
			);
		}

		$args = array(
			'post_type'              => 'attachment',
			'post_status'            => array( 'inherit', 'private', 'publish' ),
			'post_mime_type'         => $scope['selectable'] ? FileSelector::ALLOWED_MIME : 'image',
			'fields'                 => 'ids',
			'posts_per_page'         => $per_page,
			'paged'                  => $page,
			'orderby'                => 'ID',
			'order'                  => 'DESC',
			'update_post_term_cache' => false,
			'update_post_meta_cache' => false,
			'ignore_sticky_posts'    => true,
			'no_found_rows'          => ! $count_rows,
			self::MARKER             => 1,
		);
		if ( array() !== $groups ) {
			$args['meta_query'] = array_merge( array( 'relation' => 'AND' ), $groups ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Filtering by alt text and plugin state is the purpose of this class.
		}
		if ( '' !== $filter['month'] ) {
			$args['m'] = $filter['month'];
		}
		if ( $scope['author'] > 0 ) {
			$args['author'] = $scope['author'];
		}
		if ( array() !== $scope['exclude'] ) {
			$args['post__not_in'] = $scope['exclude']; // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- Bounded to Filter::MAX_EXCLUDE.
		}

		return $args;
	}

	/**
	 * Extra `WHERE` fragments (each begins with AND) for search, "attached to" and the cursor.
	 *
	 * @param array<string,string>                                                          $filter Normalised filter.
	 * @param array{author:int,selectable:bool,exclude:list<int>,cursor:int,described:bool} $scope  Scope.
	 * @return list<string>
	 */
	public function where_clauses( array $filter, array $scope ): array {
		global $wpdb;
		$posts    = $wpdb->posts;
		$postmeta = $wpdb->postmeta;
		$out      = array();

		if ( '' !== $filter['search'] ) {
			$like  = '%' . $wpdb->esc_like( $filter['search'] ) . '%';
			$out[] = $wpdb->prepare(
				" AND ( {$posts}.post_title LIKE %s OR {$posts}.ID IN ( SELECT post_id FROM {$postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value LIKE %s ) )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Core table names.
				$like,
				$like
			);
		}

		$featured_any = "SELECT CAST( meta_value AS UNSIGNED ) FROM {$postmeta} WHERE meta_key = '_thumbnail_id' AND meta_value <> ''";
		if ( Filter::ATTACHED_UNATTACHED === $filter['attached'] ) {
			$clause = " AND {$posts}.post_parent = 0 AND {$posts}.ID NOT IN ( {$featured_any} )";
			$ids    = $this->gallery_ids();
			if ( array() !== $ids ) {
				$clause .= " AND {$posts}.ID NOT IN ( " . implode( ',', $ids ) . ' )';
			}
			$out[] = $clause;
		} elseif ( Filter::ATTACHED_ANY !== $filter['attached'] ) {
			$type = $filter['attached'];
			// A product's variation images count as product images (the same definition the product context uses).
			// Products in the trash (and variations of them) do not count, like in the product context.
			$is_product = Filter::ATTACHED_PRODUCT === $type;
			$owners     = $is_product ? "pp.post_status <> 'trash' AND ( pp.post_type = 'product' OR ( pp.post_type = 'product_variation' AND pp.post_parent IN ( SELECT ID FROM {$posts} WHERE post_type = 'product' AND post_status <> 'trash' ) ) )" : $wpdb->prepare( 'pp.post_type = %s', $type ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Core table names.
			$any        = array(
				$wpdb->prepare( "{$posts}.post_parent IN ( SELECT ID FROM {$posts} WHERE post_type = %s" . ( $is_product ? " AND post_status <> 'trash'" : '' ) . ' )', $type ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- Core table names, fixed fragment.
				"{$posts}.ID IN ( SELECT CAST( pm.meta_value AS UNSIGNED ) FROM {$postmeta} pm INNER JOIN {$posts} pp ON pp.ID = pm.post_id WHERE pm.meta_key = '_thumbnail_id' AND pm.meta_value <> '' AND {$owners} )",
			);
			if ( Filter::ATTACHED_PRODUCT === $type ) {
				$ids = $this->gallery_ids();
				if ( array() !== $ids ) {
					$any[] = "{$posts}.ID IN ( " . implode( ',', $ids ) . ' )';
				}
			}
			$out[] = ' AND ( ' . implode( ' OR ', $any ) . ' )';
		}

		if ( $scope['cursor'] > 0 ) {
			$out[] = $wpdb->prepare( " AND {$posts}.ID < %d", $scope['cursor'] ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Core table name.
		}

		return $out;
	}

	/**
	 * One page of IDs and the number of matches.
	 *
	 * @param array<string,string>                                                          $filter   Normalised filter.
	 * @param array{author:int,selectable:bool,exclude:list<int>,cursor:int,described:bool} $scope    Scope.
	 * @param int                                                                           $page     Page (1-based).
	 * @param int                                                                           $per_page Page size.
	 * @param bool                                                                          $count_rows Whether to count all matches (false: `total` is not reliable).
	 * @return array{ids:list<int>,total:int}
	 */
	public function page( array $filter, array $scope, int $page, int $per_page, bool $count_rows = true ): array {
		return $this->run( $this->args( $filter, $scope, $page, $per_page, $count_rows ), $this->where_clauses( $filter, $scope ) );
	}

	/**
	 * Number of matches (no rows fetched).
	 *
	 * @param array<string,string>                                                          $filter Normalised filter.
	 * @param array{author:int,selectable:bool,exclude:list<int>,cursor:int,described:bool} $scope  Scope.
	 * @return int
	 */
	public function count( array $filter, array $scope ): int {
		return $this->run( $this->args( $filter, $scope, 1, 1 ), $this->where_clauses( $filter, $scope ) )['total'];
	}

	/**
	 * Runs the query with the extra WHERE fragments attached for this call only.
	 *
	 * @param array<string,mixed> $args  `WP_Query` arguments.
	 * @param string[]            $where Fragments.
	 * @return array{ids:list<int>,total:int}
	 */
	protected function run( array $args, array $where ): array {
		$callback = static function ( $sql, $query = null ) use ( $where ) {
			if ( is_object( $query ) && method_exists( $query, 'get' ) && 1 !== (int) $query->get( self::MARKER ) ) {
				return $sql; // Someone else's query run while ours is being built.
			}
			return $sql . implode( '', $where );
		};
		add_filter( 'posts_where', $callback, 10, 2 );
		try {
			$query = new \WP_Query( $args );
		} finally {
			remove_filter( 'posts_where', $callback );
		}

		return array(
			'ids'   => array_values( array_map( 'intval', $query->posts ) ),
			'total' => (int) $query->found_posts,
		);
	}

	/**
	 * IDs of images in WooCommerce galleries (empty without WooCommerce).
	 *
	 * @return list<int>
	 */
	private function gallery_ids(): array {
		return self::woo_active() ? array_keys( $this->gallery->map() ) : array();
	}
}
