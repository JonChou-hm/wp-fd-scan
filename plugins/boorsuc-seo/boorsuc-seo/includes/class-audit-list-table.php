<?php
/**
 * Admin list table for audit results.
 *
 * @package BoorsucSEO
 */

namespace BoorsucSEO;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class Audit_List_Table extends \WP_List_Table {

	/** @var array<int, array<string, mixed>> */
	private array $audit_rows = array();

	/** @var array<int, array<string, string>> */
	private array $status_cache = array();

	/** @var int Rows matching current filters (before pagination). */
	private int $filtered_total = 0;

	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'audit_row',
				'plural'   => 'audit_rows',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Build audit list URL preserving active filters.
	 *
	 * @param array<string, mixed> $args Query args to merge.
	 */
	public static function filter_url( array $args = array() ): string {
		$base = array(
			'page' => 'boorsuc-seo',
		);

		// Admin list-table filter URLs are read-only GET state (no state change); sanitize + validate below.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['issue_filter'] ) ) {
			$issue_filter = sanitize_key( wp_unslash( (string) $_GET['issue_filter'] ) );
			if ( in_array( $issue_filter, array( 'with_issues', 'clean' ), true ) ) {
				$base['issue_filter'] = $issue_filter;
			}
		}

		if ( isset( $_GET['issue_code'] ) ) {
			$issue_code = sanitize_key( wp_unslash( (string) $_GET['issue_code'] ) );
			if ( Issue_Display::is_issue_code( $issue_code ) ) {
				$base['issue_code'] = $issue_code;
			}
		}

		if ( isset( $_GET['post_type_filter'] ) ) {
			$post_type = sanitize_key( wp_unslash( (string) $_GET['post_type_filter'] ) );
			if ( '' !== $post_type && post_type_exists( $post_type ) ) {
				$base['post_type_filter'] = $post_type;
			}
		}

		if ( isset( $_REQUEST['s'] ) ) {
			$search = sanitize_text_field( wp_unslash( (string) $_REQUEST['s'] ) );
			if ( '' !== $search ) {
				$base['s'] = $search;
			}
		}

		if ( isset( $_GET['orderby'] ) ) {
			$orderby = sanitize_key( wp_unslash( (string) $_GET['orderby'] ) );
			if ( in_array( $orderby, array( 'title', 'issue_count', 'health_score', 'modified' ), true ) ) {
				$base['orderby'] = $orderby;
			}
		}

		if ( isset( $_GET['order'] ) ) {
			$order = strtolower( sanitize_key( wp_unslash( (string) $_GET['order'] ) ) );
			if ( in_array( $order, array( 'asc', 'desc' ), true ) ) {
				$base['order'] = $order;
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$query = array_merge( $base, $args );

		foreach ( $query as $key => $value ) {
			if ( false === $value || null === $value ) {
				unset( $query[ $key ] );
			}
		}

		return add_query_arg( $query, admin_url( 'admin.php' ) );
	}

	public function get_filtered_total(): int {
		return $this->filtered_total;
	}

	public function get_audit_total(): int {
		return count( $this->audit_rows );
	}

	/**
	 * @param array<int, array<string, mixed>> $items Audit rows.
	 */
	public function set_items( array $items ): void {
		$this->audit_rows     = $this->apply_issue_statuses( $items );
	}

	public function get_columns(): array {
		return array(
			'title'        => __( 'Title', 'boorsuc-seo' ),
			'post_type'    => __( 'Type', 'boorsuc-seo' ),
			'modified'     => __( 'Updated', 'boorsuc-seo' ),
			'health_score' => __( 'SEO Health', 'boorsuc-seo' ),
			'issue_count'  => __( 'Issues', 'boorsuc-seo' ),
			'details'      => __( 'Findings', 'boorsuc-seo' ),
		);
	}

	protected function get_sortable_columns(): array {
		return array(
			'title'        => array( 'title', false ),
			'health_score' => array( 'health_score', false ),
			'issue_count'  => array( 'issue_count', true ),
			'modified'     => array( 'modified', false ),
		);
	}

	public function prepare_items(): void {
		$this->_column_headers = array(
			$this->get_columns(),
			array(),
			$this->get_sortable_columns(),
		);

		$orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( (string) $_GET['orderby'] ) ) : 'issue_count'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$order   = isset( $_GET['order'] ) ? strtolower( sanitize_key( wp_unslash( (string) $_GET['order'] ) ) ) : 'desc'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( ! in_array( $orderby, array( 'title', 'issue_count', 'health_score', 'modified' ), true ) ) {
			$orderby = 'issue_count';
		}
		if ( ! in_array( $order, array( 'asc', 'desc' ), true ) ) {
			$order = 'desc';
		}

		$items = $this->audit_rows;

		$issue_filter = isset( $_GET['issue_filter'] ) ? sanitize_key( wp_unslash( (string) $_GET['issue_filter'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$issue_code   = isset( $_GET['issue_code'] ) ? sanitize_key( wp_unslash( (string) $_GET['issue_code'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( ! Issue_Display::is_issue_code( $issue_code ) ) {
			$issue_code = '';
		}

		if ( '' !== $issue_code ) {
			$items = array_filter(
				$items,
				static function ( array $row ) use ( $issue_code ): bool {
					$issues = $row['open_issues'] ?? ( $row['issues'] ?? array() );
					if ( ! is_array( $issues ) ) {
						return false;
					}
					foreach ( $issues as $issue ) {
						if ( is_array( $issue ) && $issue_code === sanitize_key( (string) ( $issue['code'] ?? '' ) ) ) {
							return true;
						}
					}
					return false;
				}
			);
		} elseif ( 'with_issues' === $issue_filter ) {
			$items = array_filter(
				$items,
				static fn( array $row ): bool => ( $row['open_issue_count'] ?? ( $row['issue_count'] ?? 0 ) ) > 0
			);
		} elseif ( 'clean' === $issue_filter ) {
			$items = array_filter(
				$items,
				static fn( array $row ): bool => 0 === ( $row['open_issue_count'] ?? ( $row['issue_count'] ?? 0 ) )
			);
		}

		$post_type_filter = isset( $_GET['post_type_filter'] ) ? sanitize_key( wp_unslash( (string) $_GET['post_type_filter'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( '' !== $post_type_filter && post_type_exists( $post_type_filter ) ) {
			$items = array_filter(
				$items,
				static fn( array $row ): bool => (string) ( $row['post_type'] ?? '' ) === $post_type_filter
			);
		}

		$search = isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( (string) $_REQUEST['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( '' !== $search ) {
			$needle = strtolower( $search );
			$items  = array_filter(
				$items,
				static function ( array $row ) use ( $needle ): bool {
					$title = strtolower( (string) ( $row['title'] ?? '' ) );
					return str_contains( $title, $needle );
				}
			);
		}

		$items = array_values( $items );

		usort(
			$items,
			static function ( array $a, array $b ) use ( $orderby, $order ): int {
				$va = $a[ $orderby ] ?? '';
				$vb = $b[ $orderby ] ?? '';

				if ( 'modified' === $orderby ) {
					$va = strtotime( (string) $va );
					$vb = strtotime( (string) $vb );
				}

				if ( 'issue_count' === $orderby ) {
					$va = (int) ( $a['open_issue_count'] ?? ( $a['issue_count'] ?? 0 ) );
					$vb = (int) ( $b['open_issue_count'] ?? ( $b['issue_count'] ?? 0 ) );
				}

				if ( 'health_score' === $orderby ) {
					$va = (int) ( $a['health_score'] ?? 100 );
					$vb = (int) ( $b['health_score'] ?? 100 );
				}

				$cmp = $va <=> $vb;

				return 'asc' === $order ? $cmp : -$cmp;
			}
		);

		$this->filtered_total = count( $items );

		$per_page     = $this->get_items_per_page( 'boorsuc_seo_audit_per_page', 20 );
		$per_page     = max( 1, min( 100, $per_page ) );
		$current_page = max( 1, $this->get_pagenum() );
		$total_pages  = $this->filtered_total > 0 ? (int) ceil( $this->filtered_total / $per_page ) : 0;

		if ( $total_pages > 0 && $current_page > $total_pages ) {
			$current_page = $total_pages;
		}

		$offset = ( $current_page - 1 ) * $per_page;

		$this->set_pagination_args(
			array(
				'total_items' => $this->filtered_total,
				'per_page'    => $per_page,
				'total_pages' => $total_pages,
			)
		);

		$this->items = array_slice( $items, $offset, $per_page );
	}

	/**
	 * @param string $which top|bottom.
	 */
	protected function display_tablenav( $which ): void {
		if ( 'top' === $which ) {
			$this->display_top_toolbar();
			return;
		}

		$total_pages = (int) ( $this->_pagination_args['total_pages'] ?? 0 );
		if ( $total_pages <= 1 ) {
			return;
		}

		parent::display_tablenav( $which );
	}

	/**
	 * Filter (left) and search (right) on one row — no top pagination when a single page.
	 */
	private function display_top_toolbar(): void {
		$has_active_filter = ! empty( $_REQUEST['s'] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			|| ! empty( $_GET['issue_code'] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			|| ! empty( $_GET['post_type_filter'] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			|| ! empty( $_GET['issue_filter'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( ! $this->has_items() && ! $has_active_filter ) {
			return;
		}

		echo '<div class="boorsuc-seo-audit-toolbar">';
		echo '<div class="boorsuc-seo-audit-toolbar__filters">';
		$this->render_issue_type_filter();
		$this->render_post_type_filter();
		echo '</div>';
		echo '<div class="boorsuc-seo-audit-toolbar__actions">';
		$this->search_box( __( 'Search posts', 'boorsuc-seo' ), 'boorsuc-audit' );
		echo '</div>';
		echo '</div>';
	}

	/**
	 * Issue type dropdown (filter by audit issue code).
	 */
	private function render_issue_type_filter(): void {
		$codes   = $this->get_available_issue_codes();
		$current = isset( $_GET['issue_code'] ) ? sanitize_key( wp_unslash( (string) $_GET['issue_code'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( ! Issue_Display::is_issue_code( $current ) ) {
			$current = '';
		}

		if ( empty( $codes ) && '' === $current ) {
			return;
		}

		echo '<div class="boorsuc-seo-issue-type-filter">';
		echo '<label for="boorsuc-seo-issue-code-filter" class="screen-reader-text">';
		esc_html_e( 'Filter by issue type', 'boorsuc-seo' );
		echo '</label>';
		echo '<select name="issue_code" id="boorsuc-seo-issue-code-filter">';
		echo '<option value="">' . esc_html__( 'All issue types', 'boorsuc-seo' ) . '</option>';

		foreach ( $codes as $code => $meta ) {
			$label = Issue_Display::code_label( $code );
			$count = (int) ( $meta['count'] ?? 0 );
			$option_label = $count > 0
				? sprintf(
					/* translators: 1: issue type label, 2: issue count */
					__( '%1$s (%2$d)', 'boorsuc-seo' ),
					$label,
					$count
				)
				: $label;

			printf(
				'<option value="%1$s" %2$s>%3$s</option>',
				esc_attr( $code ),
				selected( $current, $code, false ),
				esc_html( $option_label )
			);
		}

		echo '</select>';
		echo '</div>';
	}

	/**
	 * Hide pagination when everything fits on one page.
	 *
	 * @param string $which top|bottom.
	 */
	protected function pagination( $which = 'top' ): void {
		$total_pages = (int) ( $this->_pagination_args['total_pages'] ?? 0 );

		if ( $total_pages <= 1 ) {
			return;
		}

		parent::pagination( $which );
	}

	/**
	 * Post type dropdown and Filter button.
	 */
	private function render_post_type_filter(): void {
		$types   = $this->get_available_post_types();
		$current = isset( $_GET['post_type_filter'] ) ? sanitize_key( wp_unslash( (string) $_GET['post_type_filter'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$has_issue_filter = ! empty( $this->get_available_issue_codes() )
			|| ( isset( $_GET['issue_code'] ) && Issue_Display::is_issue_code( sanitize_key( wp_unslash( (string) $_GET['issue_code'] ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( count( $types ) < 2 && ! $has_issue_filter ) {
			return;
		}

		echo '<div class="boorsuc-seo-post-type-filter">';
		if ( count( $types ) >= 2 ) {
			echo '<label for="boorsuc-seo-post-type-filter" class="screen-reader-text">';
			esc_html_e( 'Filter by post type', 'boorsuc-seo' );
			echo '</label>';
			echo '<select name="post_type_filter" id="boorsuc-seo-post-type-filter">';
			echo '<option value="">' . esc_html__( 'All post types', 'boorsuc-seo' ) . '</option>';

			foreach ( $types as $type => $label ) {
				printf(
					'<option value="%1$s" %2$s>%3$s</option>',
					esc_attr( $type ),
					selected( $current, $type, false ),
					esc_html( $label )
				);
			}

			echo '</select>';
		}
		submit_button( __( 'Filter', 'boorsuc-seo' ), '', 'filter_action', false, array( 'id' => 'boorsuc-seo-filter-submit' ) );
		echo '</div>';
	}

	public function no_items(): void {
		if ( isset( $_REQUEST['s'] ) && '' !== sanitize_text_field( wp_unslash( (string) $_REQUEST['s'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			esc_html_e( 'No posts match your search.', 'boorsuc-seo' );
			return;
		}

		$issue_filter = isset( $_GET['issue_filter'] ) ? sanitize_key( wp_unslash( (string) $_GET['issue_filter'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$issue_code   = isset( $_GET['issue_code'] ) ? sanitize_key( wp_unslash( (string) $_GET['issue_code'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$post_filter  = isset( $_GET['post_type_filter'] ) ? sanitize_key( wp_unslash( (string) $_GET['post_type_filter'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( '' !== $issue_filter || '' !== $issue_code || '' !== $post_filter ) {
			esc_html_e( 'No posts match the current filters.', 'boorsuc-seo' );
			return;
		}

		esc_html_e( 'No audit results found.', 'boorsuc-seo' );
	}

	/**
	 * Issue codes present in the current audit (open / score-affecting), sorted by count.
	 *
	 * @return array<string, array{count:int}>
	 */
	private function get_available_issue_codes(): array {
		$counts = array();

		foreach ( $this->audit_rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$issues = $row['open_issues'] ?? ( $row['issues'] ?? array() );
			if ( ! is_array( $issues ) ) {
				continue;
			}

			foreach ( $issues as $issue ) {
				if ( ! is_array( $issue ) ) {
					continue;
				}
				$code = sanitize_key( (string) ( $issue['code'] ?? '' ) );
				if ( ! Issue_Display::is_issue_code( $code ) ) {
					continue;
				}
				$counts[ $code ] = (int) ( $counts[ $code ] ?? 0 ) + 1;
			}
		}

		arsort( $counts );

		$out = array();
		foreach ( $counts as $code => $count ) {
			$out[ $code ] = array( 'count' => (int) $count );
		}

		return $out;
	}

	/**
	 * @return array<string, string> Post type slug => label.
	 */
	private function get_available_post_types(): array {
		$types = array();

		foreach ( $this->audit_rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$slug = (string) ( $row['post_type'] ?? '' );
			if ( '' === $slug || isset( $types[ $slug ] ) ) {
				continue;
			}

			$obj = get_post_type_object( $slug );
			$types[ $slug ] = (string) ( $obj->labels->name ?? $slug );
		}

		asort( $types );

		return $types;
	}

	public function column_default( $item, $column_name ) {
		return '';
	}

	/**
	 * @param array<string, mixed> $item Row.
	 */
	public function column_title( array $item ): string {
		$post_id = (int) ( $item['post_id'] ?? 0 );
		$title   = esc_html( (string) ( $item['title'] ?? '' ) );
		$view    = (string) ( $item['view_link'] ?? '' );
		$edit    = Audit_Runner::edit_link_for_post(
			$post_id,
			(string) ( $item['post_type'] ?? '' )
		);
		if ( '' === $edit ) {
			$edit = (string) ( $item['edit_link'] ?? '' );
		}

		$actions = array();

		if ( '' !== $view ) {
			$actions['view'] = sprintf(
				'<a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>',
				esc_url( $view ),
				esc_html__( 'View page', 'boorsuc-seo' )
			);
		}

		if ( '' !== $edit ) {
			$actions['edit'] = sprintf(
				'<a href="%1$s">%2$s</a>',
				esc_url( $edit ),
				esc_html__( 'Edit page', 'boorsuc-seo' )
			);
		}

		if ( $post_id > 0 ) {
			$actions['issues'] = sprintf(
				'<a href="%1$s">%2$s</a>',
				esc_url( Issue_Display::issues_url( $post_id ) ),
				esc_html__( 'View issues', 'boorsuc-seo' )
			);
		}

		$title_html = '<strong>' . $title . '</strong>';

		if ( empty( $actions ) ) {
			return $title_html;
		}

		return sprintf(
			'%1$s%2$s',
			$title_html,
			$this->row_actions( $actions, true )
		);
	}

	/**
	 * @param array<string, mixed> $item Row.
	 */
	public function column_post_type( array $item ): string {
		$type = (string) ( $item['post_type'] ?? '' );
		$obj  = get_post_type_object( $type );

		return esc_html( $obj->labels->singular_name ?? $type );
	}

	/**
	 * @param array<string, mixed> $item Row.
	 */
	public function column_modified( array $item ): string {
		$modified = (string) ( $item['modified'] ?? '' );

		if ( '' === $modified ) {
			return '—';
		}

		return esc_html( mysql2date( get_option( 'date_format' ), $modified ) );
	}

	/**
	 * @param array<string, mixed> $item Row.
	 */
	public function column_health_score( array $item ): string {
		$score = (int) ( $item['health_score'] ?? 100 );

		return Issue_Display::health_score_compact( $score );
	}

	/**
	 * @param array<string, mixed> $item Row.
	 */
	public function column_issue_count( array $item ): string {
		$count = (int) ( $item['open_issue_count'] ?? ( $item['issue_count'] ?? 0 ) );

		if ( 0 === $count ) {
			return '<span class="boorsuc-seo-badge boorsuc-seo-badge--ok">0</span>';
		}

		$score = (int) ( $item['health_score'] ?? 100 );
		$class = 'warning';
		if ( $score >= 80 ) {
			$class = 'ok';
		} elseif ( $score < 60 ) {
			$class = 'error';
		}

		return sprintf(
			'<span class="boorsuc-seo-badge boorsuc-seo-badge--%1$s">%2$d</span>',
			esc_attr( $class ),
			$count
		);
	}

	/**
	 * @param array<string, mixed> $item Row.
	 */
	public function column_details( array $item ): string {
		$issues  = $item['open_issues'] ?? ( $item['issues'] ?? array() );
		$post_id = (int) ( $item['post_id'] ?? 0 );

		if ( empty( $issues ) ) {
			$any_issues = $item['issues'] ?? array();
			if ( ! empty( $any_issues ) ) {
				return '<span class="boorsuc-seo-muted">' . esc_html__( 'All issues marked resolved', 'boorsuc-seo' ) . '</span>';
			}

			return '<span class="boorsuc-seo-muted">' . esc_html__( 'No issues', 'boorsuc-seo' ) . '</span>';
		}

		$issues = Health_Score::sort_issues_by_tier( $issues );

		$lines = array();
		foreach ( array_slice( $issues, 0, 2 ) as $issue ) {
			if ( is_array( $issue ) ) {
				$lines[] = Issue_Display::issue_row_preview( $issue );
			}
		}

		$more = count( $issues ) - 2;
		if ( $more > 0 && $post_id > 0 ) {
			$lines[] = sprintf(
				'<li class="boorsuc-seo-finding-preview boorsuc-seo-muted"><a href="%1$s">%2$s</a></li>',
				esc_url( Issue_Display::issues_url( $post_id ) ),
				esc_html(
					sprintf(
						/* translators: %d: additional issue count */
						_n( '+%d more issue…', '+%d more issues…', $more, 'boorsuc-seo' ),
						$more
					)
				)
			);
		} elseif ( $post_id > 0 ) {
			$lines[] = sprintf(
				'<li class="boorsuc-seo-finding-preview"><a href="%1$s">%2$s</a></li>',
				esc_url( Issue_Display::issues_url( $post_id ) ),
				esc_html__( 'View all issues', 'boorsuc-seo' )
			);
		}

		return '<ul class="boorsuc-seo-findings-preview">' . implode( '', $lines ) . '</ul>';
	}

	/**
	 * @param array<int, array<string, mixed>> $items
	 * @return array<int, array<string, mixed>>
	 */
	private function apply_issue_statuses( array $items ): array {
		$out = array();

		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			$post_id = (int) ( $item['post_id'] ?? 0 );
			$issues  = is_array( $item['issues'] ?? null ) ? $item['issues'] : array();

			if ( $post_id > 0 && ! empty( $issues ) ) {
				$status_map = $this->status_cache[ $post_id ] ?? null;
				if ( null === $status_map ) {
					$status_map                 = Issue_Status::get_map( $post_id );
					$this->status_cache[ $post_id ] = $status_map;
				}

				$with_status              = Issue_Status::with_status( $issues, $status_map );
				$score                    = Issue_Status::affects_score( $with_status );
				$item['issues']           = $with_status;
				$item['open_issues']      = Health_Score::sort_issues_by_tier( $score );
				$item['issue_count']      = count( $with_status );
				$item['open_issue_count'] = count( $score );
				$item['health_score']     = Health_Score::calculate( $score )['score'];
			} else {
				$item['open_issues']      = Health_Score::sort_issues_by_tier( $issues );
				$item['open_issue_count'] = (int) ( $item['issue_count'] ?? count( $issues ) );
				$item['health_score']     = Health_Score::calculate( $issues )['score'];
			}

			$out[] = $item;
		}

		return $out;
	}
}
