<?php
/**
 * The rows of the Review screen.
 *
 * @package TagDuck
 */

namespace TagDuck\Queue;

use TagDuck\KeywordTerms;
use TagDuck\Woo\ProductImages;

defined( 'ABSPATH' ) || exit;

/**
 * Lists the images the plugin touched, per tab, only those the current user may edit. Accepted
 * images are not listed (they left the review). A row carries the image keywords as the Review screen shows them
 * (the edit or the suggested ones) and the keywords the image already has as terms.
 */
class ReviewList {

	public const TAB_READY      = 'ready';
	public const TAB_PROCESSING = 'processing';
	public const TAB_ERRORS     = 'errors';
	public const TAB_ALL        = 'all';

	public const PER_PAGE = array( 20, 50, 100 );

	/**
	 * Attachment store.
	 *
	 * @var AttachmentStore
	 */
	private AttachmentStore $attachments;

	/**
	 * Image keyword terms.
	 *
	 * @var KeywordTerms
	 */
	private KeywordTerms $terms;

	/**
	 * Product lookup (built lazily: only needed for rows that carry a stored product text).
	 *
	 * @var ProductImages|null
	 */
	private ?ProductImages $products;

	/**
	 * Image ID => whether the current person may see its stored product text (filled per page, or on demand).
	 *
	 * @var array<int,bool>
	 */
	private array $context_access = array();

	/**
	 * Constructor.
	 *
	 * @param AttachmentStore|null $attachments Attachment store.
	 * @param KeywordTerms|null    $terms       Image keyword terms.
	 * @param ProductImages|null   $products    Product lookup.
	 */
	public function __construct( ?AttachmentStore $attachments = null, ?KeywordTerms $terms = null, ?ProductImages $products = null ) {
		$this->attachments = $attachments ?? new AttachmentStore();
		$this->terms       = $terms ?? new KeywordTerms();
		$this->products    = $products;
	}

	/**
	 * States shown in a tab.
	 *
	 * @param string $tab Tab.
	 * @return list<string>
	 */
	public static function states_for( string $tab ): array {
		switch ( $tab ) {
			case self::TAB_PROCESSING:
				return State::in_pipeline();
			case self::TAB_ERRORS:
				return array( State::ERROR, State::SKIPPED, State::CANCELED );
			case self::TAB_ALL:
				return array_values( array_diff( State::all(), array( State::ACCEPTED ) ) );
		}

		return array( State::SUGGESTED );
	}

	/**
	 * Whether the value is a tab.
	 *
	 * @param string $tab Value.
	 * @return bool
	 */
	public static function is_tab( string $tab ): bool {
		return in_array( $tab, array( self::TAB_READY, self::TAB_PROCESSING, self::TAB_ERRORS, self::TAB_ALL ), true );
	}

	/**
	 * Counts per tab (one aggregate query for all of them).
	 *
	 * @return array{ready:int,processing:int,errors:int,all:int,accepted:int} accepted: images already accepted (not a tab).
	 */
	public function tab_counts(): array {
		$counts = $this->attachments->counts( current_user_can( 'edit_others_posts' ) ? null : get_current_user_id() );
		$sum    = static function ( array $states ) use ( $counts ): int {
			$total = 0;
			foreach ( $states as $state ) {
				$total += (int) ( $counts[ $state ] ?? 0 );
			}

			return $total;
		};

		return array(
			'ready'      => $sum( self::states_for( self::TAB_READY ) ),
			'processing' => $sum( self::states_for( self::TAB_PROCESSING ) ),
			'errors'     => $sum( self::states_for( self::TAB_ERRORS ) ),
			'all'        => $sum( self::states_for( self::TAB_ALL ) ),
			'accepted'   => $sum( array( State::ACCEPTED ) ),
		);
	}

	/**
	 * One page of rows.
	 *
	 * @param string $tab      Tab.
	 * @param bool   $has_alt  Only images that already have alt text.
	 * @param string $search   Search text.
	 * @param int    $page     Page (1-based).
	 * @param int    $per_page One of PER_PAGE.
	 * @return array{items:list<array<string,mixed>>,total:int,pages:int,page:int}
	 */
	public function page( string $tab, bool $has_alt, string $search, int $page, int $per_page ): array {
		$found = $this->query( $tab, $has_alt, $search, max( 1, $page ), $per_page );
		$items = array();
		// The query skips the term cache (update_post_term_cache => false): prime it for the whole page with one
		// query, so reading the terms of each row costs nothing (no N+1).
		$this->terms->prime( $found['ids'] );
		$this->prime_context_access( $found['ids'] );
		foreach ( $found['ids'] as $id ) {
			if ( current_user_can( 'edit_post', $id ) ) {
				$items[] = $this->row( $id );
			}
		}

		return array(
			'items' => $items,
			'total' => $found['total'],
			'pages' => max( 1, (int) ceil( $found['total'] / $per_page ) ),
			'page'  => max( 1, $page ),
		);
	}

	/**
	 * The page (1-based) on which an image appears for these filters; 1 when it is not in the list.
	 *
	 * @param int    $id       Attachment ID.
	 * @param string $tab      Tab.
	 * @param bool   $has_alt  Only images with alt text.
	 * @param string $search   Search text.
	 * @param int    $per_page Page size.
	 * @return int
	 */
	public function page_of( int $id, string $tab, bool $has_alt, string $search, int $per_page ): int {
		$position = array_search( $id, $this->all_ids( $tab, $has_alt, $search ), true );

		return false === $position ? 1 : (int) floor( $position / $per_page ) + 1;
	}

	/**
	 * Every ID of the list in display order (IDs only; used to locate one image).
	 *
	 * @param string $tab     Tab.
	 * @param bool   $has_alt Only images with alt text.
	 * @param string $search  Search text.
	 * @return list<int>
	 */
	protected function all_ids( string $tab, bool $has_alt, string $search ): array {
		$found = $this->query( $tab, $has_alt, $search, 1, -1 );

		return $found['ids'];
	}

	/**
	 * The query. People who may not edit other people's media only see their own uploads.
	 *
	 * @param string $tab      Tab.
	 * @param bool   $has_alt  Only images with alt text.
	 * @param string $search   Search text.
	 * @param int    $page     Page.
	 * @param int    $per_page Page size.
	 * @return array{ids:list<int>,total:int}
	 */
	protected function query( string $tab, bool $has_alt, string $search, int $page, int $per_page ): array {
		$meta_query = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Listing images by plugin state is the purpose of this class.
			array(
				'key'     => AttachmentStore::META_STATE,
				'value'   => self::states_for( $tab ),
				'compare' => 'IN',
			),
		);
		if ( $has_alt ) {
			$meta_query[] = array(
				'key'     => '_wp_attachment_image_alt',
				'value'   => '',
				'compare' => '!=',
			);
		}
		$args = array(
			'post_type'              => 'attachment',
			'post_status'            => array( 'inherit', 'private', 'publish' ),
			'fields'                 => 'ids',
			'posts_per_page'         => $per_page,
			'paged'                  => $page,
			'orderby'                => 'ID',
			'order'                  => 'DESC',
			'update_post_term_cache' => false,
			'meta_query'             => $meta_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- See above.
		);
		if ( '' !== $search ) {
			$args['s'] = $search;
		}
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			$args['author'] = get_current_user_id();
		}
		$query = new \WP_Query( $args );

		return array(
			'ids'   => array_values( array_map( 'intval', $query->posts ) ),
			'total' => (int) $query->found_posts,
		);
	}

	/**
	 * The stored product text of an image, or null when there is none or the person may not read the product it
	 * belongs to (a draft, pending or private product: its name must not leak through the image).
	 *
	 * @param int $id Attachment ID.
	 * @return string|null
	 */
	private function visible_product_context( int $id ): ?string {
		$context = $this->attachments->product_context( $id );
		if ( null === $context ) {
			return null;
		}
		if ( ! isset( $this->context_access[ $id ] ) ) {
			$this->prime_context_access( array( $id ) );
		}

		return $this->context_access[ $id ] ? $context : null;
	}

	/**
	 * Works out, with one batched product lookup for the whole page, whether the person may read the product of every
	 * image that carries a stored product text.
	 *
	 * @param int[] $ids Attachment IDs.
	 * @return void
	 */
	private function prime_context_access( array $ids ): void {
		$with = array();
		foreach ( $ids as $id ) {
			$id = (int) $id;
			if ( ! isset( $this->context_access[ $id ] ) && null !== $this->attachments->product_context( $id ) ) {
				$with[] = $id;
			}
		}
		if ( array() === $with ) {
			return;
		}
		$this->products ??= new ProductImages();
		$resolved         = $this->products->resolve( $with );
		foreach ( $with as $id ) {
			// An image that is no product image any more has nothing to protect.
			$this->context_access[ $id ] = ! isset( $resolved[ $id ] ) || current_user_can( 'read_post', $resolved[ $id ]['product'] );
		}
	}

	/**
	 * One row. No API details.
	 *
	 * `keywords` = what Accept would write (the edit, else the suggested ones; `keywordsEdited` says which),
	 * `suggestionKeywords` = the suggested ones, `currentKeywords` = the keyword terms the image has now.
	 * `page()` primes the term cache; a single call reads the terms with one query.
	 *
	 * @param int $id Attachment ID.
	 * @return array<string,mixed>
	 */
	public function row( int $id ): array {
		$state      = $this->attachments->state( $id );
		$suggestion = $this->attachments->suggestion( $id );
		$draft      = $this->attachments->draft( $id );
		$kw_draft   = $this->attachments->draft_keywords( $id );
		$suggested  = null === $suggestion ? array() : $suggestion['keywords'];
		$error      = $this->attachments->error( $id );
		$file       = get_attached_file( $id );
		$parent     = (int) wp_get_post_parent_id( $id );
		$context    = $this->visible_product_context( $id );

		return array(
			'id'                 => $id,
			'state'              => $state,
			'stateLabel'         => State::label( $state ),
			'filename'           => is_string( $file ) ? wp_basename( $file ) : '',
			'title'              => (string) get_the_title( $id ),
			'thumb'              => (string) wp_get_attachment_image_url( $id, 'medium' ),
			'full'               => (string) wp_get_attachment_image_url( $id, 'large' ),
			'currentAlt'         => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
			'suggestion'         => null === $suggestion ? '' : $suggestion['description'],
			'text'               => '' !== $draft ? $draft : ( null === $suggestion ? '' : $suggestion['description'] ),
			'edited'             => '' !== $draft,
			'keywords'           => $kw_draft ?? $suggested,
			'keywordsEdited'     => null !== $kw_draft,
			'suggestionKeywords' => $suggested,
			'currentKeywords'    => $this->terms->names( $id ),
			// The product details that went to TagDuck with the image (null = none).
			'productContext'     => $context,
			'error'              => null === $error ? null : array(
				'code'    => $error['code'],
				'message' => $error['message'],
			),
			'retryable'          => State::ERROR === $state && null !== $error && in_array( $error['code'], Review::RETRYABLE, true ),
			'parentTitle'        => ( $parent > 0 && current_user_can( 'read_post', $parent ) ) ? (string) get_the_title( $parent ) : '',
			'editLink'           => (string) get_edit_post_link( $id, 'raw' ),
		);
	}
}
