<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Pages list table for the Cyclone Static admin.
 *
 * Uses DB-level pagination so it stays fast on sites with 4000+ posts.
 * Never loads more than $per_page post objects at once.
 */
class Cyclone_Pages_List_Table extends WP_List_Table {

	const PER_PAGE = 50;

	public function __construct() {
		parent::__construct( [
			'singular' => 'item',
			'plural'   => __( 'posts and pages', 'cyclone-static' ),
			'ajax'     => false,
		] );
	}

	public function get_columns(): array {
		return [
			'cb'        => '<input type="checkbox" />',
			'title'     => __( 'Title', 'cyclone-static' ),
			'url'       => __( 'URL', 'cyclone-static' ),
			'status'    => __( 'Cache Status', 'cyclone-static' ),
			'generated' => __( 'Last Cached', 'cyclone-static' ),
			'size'      => __( 'File Size', 'cyclone-static' ),
		];
	}

	protected function get_sortable_columns(): array {
		return [];
	}

	protected function get_bulk_actions(): array {
		return [
			'regenerate' => __( 'Regenerate Selected', 'cyclone-static' ),
			'delete'     => __( 'Delete Cache for Selected', 'cyclone-static' ),
		];
	}

	public function prepare_items(): void {
		$this->_column_headers = [
			$this->get_columns(),
			[],
			$this->get_sortable_columns(),
		];

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only search parameter; no state change
		$search = isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : '';
		$page   = $this->get_pagenum();

		if ( $search !== '' ) {
			[ $items, $total ] = $this->get_search_items( $page, $search );
		} else {
			// Count totals using wp_count_posts (cheap, cached by WordPress)
			$post_counts = wp_count_posts( 'post' );
			$page_counts = wp_count_posts( 'page' );
			$total       = (int) $post_counts->publish + (int) $page_counts->publish + 1; // +1 for home page
			$items       = $this->get_paged_items( $page );
		}

		$this->set_pagination_args( [
			'total_items' => $total,
			'per_page'    => self::PER_PAGE,
		] );

		$this->items = $items;
	}

	/**
	 * Search posts/pages by title, excerpt, or content using WP_Query's native search.
	 * Returns [ items[], total_found_int ].
	 */
	private function get_search_items( int $page, string $search ): array {
		$query = new WP_Query( [
			'post_type'              => [ 'post', 'page' ],
			'post_status'            => 'publish',
			'posts_per_page'         => self::PER_PAGE,
			'paged'                  => $page,
			's'                      => $search,
			'no_found_rows'          => false, // need found_posts for pagination
			'update_post_term_cache' => false,
			'update_post_meta_cache' => false,
			'orderby'                => 'date',
			'order'                  => 'DESC',
		] );

		$items = [];
		foreach ( $query->posts as $post ) {
			$url    = get_permalink( $post );
			$path   = $url ? Cyclone_Generator::get_file_path( $url ) : '';
			$exists = $path && file_exists( $path );

			$items[] = [
				'post_id' => $post->ID,
				'title'   => $post->post_title ?: "(ID: {$post->ID})",
				'url'     => $url ?: '',
				'cached'  => $exists,
				'mtime'   => $exists ? (int) filemtime( $path ) : 0,
				'size'    => $exists ? (int) filesize( $path ) : 0,
			];
		}

		return [ $items, (int) $query->found_posts ];
	}

	/**
	 * Load only the current page's worth of posts from the DB.
	 * Page 1 gets the home page row + (PER_PAGE - 1) posts.
	 * Subsequent pages get PER_PAGE posts each, offset to account for the home page slot.
	 */
	private function get_paged_items( int $page ): array {
		$items  = [];
		$limit  = self::PER_PAGE;
		$offset = 0;

		if ( $page === 1 ) {
			// First slot on page 1 is always the home page
			$home_url    = home_url( '/' );
			$home_path   = Cyclone_Generator::get_file_path( $home_url );
			$home_exists = $home_path && file_exists( $home_path );

			$items[] = [
				'post_id' => 0,
				'title'   => __( 'Home Page', 'cyclone-static' ),
				'url'     => $home_url,
				'cached'  => $home_exists,
				'mtime'   => $home_exists ? (int) filemtime( $home_path ) : 0,
				'size'    => $home_exists ? (int) filesize( $home_path ) : 0,
			];

			$limit  = self::PER_PAGE - 1; // one slot used by home page
			$offset = 0;
		} else {
			// Page 2 onwards: offset by (page-1)*PER_PAGE - 1
			// (page 1 only showed PER_PAGE-1 posts, so subsequent pages shift back by 1)
			$offset = ( $page - 1 ) * self::PER_PAGE - 1;
		}

		$query = new WP_Query( [
			'post_type'              => [ 'post', 'page' ],
			'post_status'            => 'publish',
			'posts_per_page'         => $limit,
			'offset'                 => $offset,
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
			'update_post_meta_cache' => false,
			'orderby'                => 'date',
			'order'                  => 'DESC',
		] );

		foreach ( $query->posts as $post ) {
			$url    = get_permalink( $post ); // uses already-loaded post object
			$path   = $url ? Cyclone_Generator::get_file_path( $url ) : '';
			$exists = $path && file_exists( $path );

			$items[] = [
				'post_id' => $post->ID,
				'title'   => $post->post_title ?: "(ID: {$post->ID})",
				'url'     => $url ?: '',
				'cached'  => $exists,
				'mtime'   => $exists ? (int) filemtime( $path ) : 0,
				'size'    => $exists ? (int) filesize( $path ) : 0,
			];
		}

		return $items;
	}

	protected function column_cb( $item ): string {
		return sprintf( '<input type="checkbox" name="url[]" value="%s" />', esc_attr( $item['url'] ) );
	}

	protected function column_title( $item ): string {
		$title   = esc_html( $item['title'] );
		$url_enc = esc_attr( $item['url'] );
		$nonce   = wp_create_nonce( 'cyclone_row_action' );

		$actions = [
			'regenerate' => sprintf(
				'<a href="#" class="cyclone-row-regen" data-url="%s" data-nonce="%s">' . __( 'Regenerate', 'cyclone-static' ) . '</a>',
				$url_enc,
				$nonce
			),
		];

		if ( $item['cached'] ) {
			$actions['delete'] = sprintf(
				'<a href="#" class="cyclone-row-delete" data-url="%s" data-nonce="%s" style="color:#b32d2e;">' . __( 'Delete Cache', 'cyclone-static' ) . '</a>',
				$url_enc,
				$nonce
			);
		}

		return $title . $this->row_actions( $actions );
	}

	protected function column_url( $item ): string {
		if ( empty( $item['url'] ) ) {
			return '—';
		}
		return sprintf(
			'<a href="%s" target="_blank">%s</a>',
			esc_url( $item['url'] ),
			esc_html( wp_parse_url( $item['url'], PHP_URL_PATH ) ?: '/' )
		);
	}

	protected function column_status( $item ): string {
		if ( $item['cached'] ) {
			return '<span class="cyclone-badge cyclone-badge-cached">&#10003; ' . esc_html__( 'Cached', 'cyclone-static' ) . '</span>';
		}
		if ( empty( $item['url'] ) ) {
			return '<span class="cyclone-badge cyclone-badge-na">' . esc_html__( 'N/A', 'cyclone-static' ) . '</span>';
		}
		return '<span class="cyclone-badge cyclone-badge-missing">' . esc_html__( 'Not cached', 'cyclone-static' ) . '</span>';
	}

	protected function column_generated( $item ): string {
		if ( ! $item['mtime'] ) {
			return '—';
		}
		return sprintf(
			'<span title="%s">%s</span>',
			esc_attr( gmdate( 'Y-m-d H:i:s', $item['mtime'] ) . ' UTC' ),
			/* translators: %s: human-readable time difference, e.g. "5 minutes" */
			esc_html( sprintf( __( '%s ago', 'cyclone-static' ), human_time_diff( $item['mtime'] ) ) )
		);
	}

	protected function column_size( $item ): string {
		if ( ! $item['size'] ) {
			return '—';
		}
		return Cyclone_Stats::format_bytes( (int) $item['size'] );
	}

	protected function column_default( $item, $column_name ): string {
		return esc_html( $item[ $column_name ] ?? '' );
	}
}
