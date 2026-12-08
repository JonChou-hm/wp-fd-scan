<?php
/**
 * Results tab: every link occurrence of the reported scan.
 *
 * @package Linkastra
 */

namespace Linkastra\BrokenLinkScanner\Admin;

use Linkastra\BrokenLinkScanner\Reports\ReportRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Link results list table.
 */
class ResultsTable extends \WP_List_Table {

	/**
	 * Reports.
	 *
	 * @var ReportRepository
	 */
	private $reports;

	/**
	 * Reported scan.
	 *
	 * @var int
	 */
	private $job_id;

	/**
	 * Tab counts.
	 *
	 * @var array<string,int>
	 */
	private $tab_counts = array();

	/**
	 * Constructor.
	 *
	 * @param ReportRepository $reports Reports.
	 * @param int              $job_id  Reported scan.
	 */
	public function __construct( ReportRepository $reports, $job_id ) {
		$this->reports = $reports;
		$this->job_id  = (int) $job_id;

		parent::__construct(
			array(
				'singular' => 'linkastra-result',
				'plural'   => 'linkastra-results',
				'ajax'     => false,
				'screen'   => get_current_screen() ? get_current_screen()->id : null,
			)
		);
	}

	/**
	 * Current filter values from the request (sanitised, whitelisted).
	 *
	 * @return array
	 */
	public static function filters() {
		return ResultFilters::from_request();
	}

	/**
	 * Columns.
	 *
	 * @return array<string,string>
	 */
	public function get_columns() {
		return array(
			'cb'           => '<input type="checkbox" />',
			'url'          => __( 'URL', 'linkastra-broken-link-scanner' ),
			'status'       => __( 'Status', 'linkastra-broken-link-scanner' ),
			'http_code'    => __( 'HTTP', 'linkastra-broken-link-scanner' ),
			'anchor'       => __( 'Link text', 'linkastra-broken-link-scanner' ),
			'post'         => __( 'Found in', 'linkastra-broken-link-scanner' ),
			'occurrences'  => __( 'Times', 'linkastra-broken-link-scanner' ),
			'last_checked' => __( 'Last checked', 'linkastra-broken-link-scanner' ),
		);
	}

	/**
	 * Sortable columns.
	 *
	 * @return array
	 */
	protected function get_sortable_columns() {
		return array(
			'url'          => array( 'url', false ),
			'status'       => array( 'status', false ),
			'http_code'    => array( 'http_code', false ),
			'post'         => array( 'post', false ),
			'occurrences'  => array( 'occurrences', true ),
			'last_checked' => array( 'last_checked', true ),
		);
	}

	/**
	 * Bulk actions.
	 *
	 * @return array<string,string>
	 */
	protected function get_bulk_actions() {
		return array(
			'recheck'  => __( 'Recheck now', 'linkastra-broken-link-scanner' ),
			'ignore'   => __( 'Ignore URL', 'linkastra-broken-link-scanner' ),
			'unignore' => __( 'Stop ignoring', 'linkastra-broken-link-scanner' ),
			'export'   => __( 'Export selected (CSV)', 'linkastra-broken-link-scanner' ),
		);
	}

	/**
	 * Load rows.
	 *
	 * @return void
	 */
	public function prepare_items() {
		$f        = self::filters();
		$per_page = $this->get_items_per_page( AdminPage::PER_PAGE_OPTION, 20 );
		$per_page = max( 1, min( 500, (int) $per_page ) );

		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'url' );
		$this->tab_counts      = $this->job_id ? $this->reports->tab_counts( $this->job_id ) : array_fill_keys( ReportRepository::TABS, 0 );

		if ( ! $this->job_id ) {
			$this->items = array();
			$this->set_pagination_args(
				array(
					'total_items' => 0,
					'per_page'    => $per_page,
				)
			);
			return;
		}

		$result = $this->reports->results(
			array_merge(
				$f,
				array(
					'job_id'   => $this->job_id,
					'per_page' => $per_page,
					'page'     => $this->get_pagenum(),
				)
			)
		);

		$this->items = $result['rows'];

		$post_ids = array_unique( array_map( 'intval', wp_list_pluck( $this->items, 'post_id' ) ) );
		if ( $post_ids && function_exists( '_prime_post_caches' ) ) {
			_prime_post_caches( $post_ids, false, false );
		}

		$this->set_pagination_args(
			array(
				'total_items' => (int) $result['total'],
				'per_page'    => $per_page,
				'total_pages' => (int) ceil( $result['total'] / $per_page ),
			)
		);
	}

	/**
	 * Base URL of the results tab, keeping filters.
	 *
	 * @param array $args Overrides.
	 * @return string Unescaped URL.
	 */
	private function base_url( array $args = array() ) {
		$f    = self::filters();
		$keep = array_filter(
			array(
				'page'      => AdminPage::SLUG,
				'tab'       => 'results',
				'status'    => 'all' === $f['tab'] ? '' : $f['tab'],
				'post_type' => $f['post_type'],
				'host'      => $f['host'],
				'source'    => $f['source'],
				'checked'   => $f['checked'] ? (string) $f['checked'] : '',
				's'         => $f['search'],
			),
			function ( $value ) {
				return '' !== $value;
			}
		);

		return add_query_arg( array_merge( $keep, $args ), admin_url( 'tools.php' ) );
	}

	/**
	 * Status tabs with counts.
	 *
	 * @return array<string,string>
	 */
	protected function get_views() {
		$current = self::filters()['tab'];
		$views   = array();

		foreach ( ReportRepository::TABS as $tab ) {
			$count = isset( $this->tab_counts[ $tab ] ) ? (int) $this->tab_counts[ $tab ] : 0;

			if ( 0 === $count && ! in_array( $tab, array( 'all', 'broken' ), true ) && $tab !== $current ) {
				continue;
			}

			$url           = $this->base_url( array( 'status' => 'all' === $tab ? false : $tab ) );
			$url           = remove_query_arg( 'paged', $url );
			$views[ $tab ] = sprintf(
				'<a href="%1$s"%2$s>%3$s <span class="count">(%4$s)</span></a>',
				esc_url( $url ),
				$tab === $current ? ' class="current" aria-current="page"' : '',
				esc_html( Labels::status( $tab ) ),
				/* translators: %s: number of places (rows: one link in one post or page). */
				esc_html( sprintf( _n( '%s place', '%s places', $count, 'linkastra-broken-link-scanner' ), number_format_i18n( $count ) ) )
			);
		}

		return $views;
	}

	/**
	 * Explains above the table that rows are places, not unique links.
	 *
	 * @return void
	 */
	public function render_summary() {
		if ( ! $this->job_id ) {
			return;
		}

		$f      = self::filters();
		$tab    = $f['tab'];
		$places = isset( $this->tab_counts[ $tab ] ) ? (int) $this->tab_counts[ $tab ] : 0;

		if ( 0 === $places ) {
			return;
		}

		$unique = $this->reports->counts( $this->job_id );
		$links  = 'all' === $tab ? array_sum( $unique ) : ( isset( $unique[ $tab ] ) ? (int) $unique[ $tab ] : 0 );
		$narrow = '' !== $f['post_type'] || '' !== $f['host'] || '' !== $f['source'] || 0 !== $f['checked'] || '' !== $f['search'];

		if ( 'all' === $tab ) {
			/* translators: 1: number of unique links, 2: number of places. */
			$text = _n( 'Each row is one place where a link is used. %1$s unique link appears in %2$s places in your content.', 'Each row is one place where a link is used. %1$s unique links appear in %2$s places in your content.', $links, 'linkastra-broken-link-scanner' );
		} else {
			/* translators: 1: number of unique links, 2: number of places. */
			$text = _n( 'Each row is one place where a link is used. %1$s unique link with this status appears in %2$s places in your content.', 'Each row is one place where a link is used. %1$s unique links with this status appear in %2$s places in your content.', $links, 'linkastra-broken-link-scanner' );
		}

		echo '<p class="linkastra-results-summary">' . esc_html( sprintf( $text, number_format_i18n( $links ), number_format_i18n( max( $links, $places ) ) ) );
		if ( $narrow ) {
			echo ' ' . esc_html__( 'Your filters or search show only some of them.', 'linkastra-broken-link-scanner' );
		}
		echo '</p>';
	}

	/**
	 * Filters above the table.
	 *
	 * @param string $which top|bottom.
	 * @return void
	 */
	protected function extra_tablenav( $which ) {
		if ( 'top' !== $which ) {
			return;
		}

		$f = self::filters();

		echo '<div class="alignleft actions">';

		// Content type.
		echo '<label class="screen-reader-text" for="linkastra-filter-post-type">' . esc_html__( 'Filter by content type', 'linkastra-broken-link-scanner' ) . '</label>';
		echo '<select name="post_type" id="linkastra-filter-post-type"><option value="">' . esc_html__( 'All content types', 'linkastra-broken-link-scanner' ) . '</option>';
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			echo '<option value="' . esc_attr( $type->name ) . '"' . selected( $f['post_type'], $type->name, false ) . '>' . esc_html( $type->labels->name ) . '</option>';
		}
		if ( post_type_exists( 'elementor_library' ) ) {
			echo '<option value="elementor_library"' . selected( $f['post_type'], 'elementor_library', false ) . '>' . esc_html__( 'Elementor templates', 'linkastra-broken-link-scanner' ) . '</option>';
		}
		echo '</select>';

		// Domain.
		$hosts = $this->job_id ? $this->reports->hosts( $this->job_id ) : array();
		echo '<label class="screen-reader-text" for="linkastra-filter-host">' . esc_html__( 'Filter by domain', 'linkastra-broken-link-scanner' ) . '</label>';
		echo '<select name="host" id="linkastra-filter-host"><option value="">' . esc_html__( 'All domains', 'linkastra-broken-link-scanner' ) . '</option>';
		if ( '' !== $f['host'] && ! in_array( $f['host'], $hosts, true ) ) {
			$hosts[] = $f['host'];
		}
		foreach ( $hosts as $host ) {
			echo '<option value="' . esc_attr( $host ) . '"' . selected( $f['host'], $host, false ) . '>' . esc_html( $host ) . '</option>';
		}
		echo '</select>';

		// Source.
		echo '<label class="screen-reader-text" for="linkastra-filter-source">' . esc_html__( 'Filter by where the link was found', 'linkastra-broken-link-scanner' ) . '</label>';
		echo '<select name="source" id="linkastra-filter-source"><option value="">' . esc_html__( 'All sources', 'linkastra-broken-link-scanner' ) . '</option>';
		foreach ( array( 'html', 'block', 'elementor' ) as $source ) {
			echo '<option value="' . esc_attr( $source ) . '"' . selected( $f['source'], $source, false ) . '>' . esc_html( Labels::source( $source ) ) . '</option>';
		}
		echo '</select>';

		// Date checked.
		$periods = array(
			0  => __( 'Any check date', 'linkastra-broken-link-scanner' ),
			1  => __( 'Checked in the last 24 hours', 'linkastra-broken-link-scanner' ),
			7  => __( 'Checked in the last 7 days', 'linkastra-broken-link-scanner' ),
			30 => __( 'Checked in the last 30 days', 'linkastra-broken-link-scanner' ),
		);
		echo '<label class="screen-reader-text" for="linkastra-filter-checked">' . esc_html__( 'Filter by check date', 'linkastra-broken-link-scanner' ) . '</label>';
		echo '<select name="checked" id="linkastra-filter-checked">';
		foreach ( $periods as $value => $label ) {
			echo '<option value="' . esc_attr( (string) $value ) . '"' . selected( $f['checked'], $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';

		submit_button( __( 'Filter', 'linkastra-broken-link-scanner' ), '', 'filter_action', false );
		echo '</div>';
	}

	/**
	 * Export controls for the current view (rendered above the table).
	 *
	 * @return void
	 */
	public function render_export() {
		if ( ! $this->job_id ) {
			return;
		}

		$f     = self::filters();
		$total = (int) $this->_pagination_args['total_items'];

		if ( 0 === $total ) {
			return;
		}

		echo '<p class="linkastra-export">';
		printf(
			'<a class="button" href="%1$s">%2$s</a>',
			esc_url( Actions::export_url( $f ) ),
			/* translators: %s: number of rows. */
			esc_html( sprintf( _n( 'Export %s row (CSV)', 'Export these %s rows (CSV)', $total, 'linkastra-broken-link-scanner' ), number_format_i18n( min( $total, \Linkastra\BrokenLinkScanner\Export\CsvExporter::max_rows() ) ) ) )
		);
		if ( 'all' !== $f['tab'] || '' !== $f['post_type'] || '' !== $f['host'] || '' !== $f['source'] || $f['checked'] || '' !== $f['search'] ) {
			echo ' <a href="' . esc_url( Actions::export_url( $f, true ) ) . '">' . esc_html__( 'Export everything', 'linkastra-broken-link-scanner' ) . '</a>';
		}
		echo '</p>';
	}

	/**
	 * Message when there are no rows.
	 *
	 * @return void
	 */
	public function no_items() {
		if ( ! $this->job_id ) {
			esc_html_e( 'No scan results yet. Start a scan on the Dashboard tab.', 'linkastra-broken-link-scanner' );
			return;
		}

		esc_html_e( 'No links match these filters.', 'linkastra-broken-link-scanner' );
	}

	/**
	 * Checkbox column (value = URL ID; actions apply to the URL everywhere it is used).
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_cb( $item ) {
		return sprintf(
			'<label class="screen-reader-text" for="linkastra-cb-%2$d">%1$s</label><input type="checkbox" name="url[]" id="linkastra-cb-%2$d" value="%3$d" />',
			/* translators: %s: URL. */
			esc_html( sprintf( __( 'Select %s', 'linkastra-broken-link-scanner' ), $item->url ) ),
			(int) $item->link_id,
			(int) $item->url_id
		);
	}

	/**
	 * URL column with details panel.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_url( $item ) {
		$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		$out    = '<a href="' . esc_url( $item->url ) . '" class="linkastra-url" target="_blank" rel="noopener noreferrer nofollow">' . esc_html( $item->url ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'linkastra-broken-link-scanner' ) . '</span></a>';

		if ( ! empty( $item->final_url ) && $item->final_url !== $item->url ) {
			/* translators: %s: final URL after redirects. */
			$out .= '<br><span class="linkastra-final">' . esc_html( sprintf( __( '→ %s', 'linkastra-broken-link-scanner' ), $item->final_url ) ) . '</span>';
		}

		$rows = array(
			__( 'Checked with', 'linkastra-broken-link-scanner' ) => Labels::method( (string) $item->checked_method ),
			__( 'Failed checks', 'linkastra-broken-link-scanner' ) => number_format_i18n( (int) $item->fail_count ),
			__( 'First failed', 'linkastra-broken-link-scanner' ) => $item->first_failed_at ? wp_date( $format, strtotime( $item->first_failed_at . ' UTC' ) ) : '—',
			__( 'Next check', 'linkastra-broken-link-scanner' ) => (int) $item->ignored ? __( 'Never (ignored)', 'linkastra-broken-link-scanner' ) : ( $item->next_check_at ? wp_date( $format, max( time(), strtotime( $item->next_check_at . ' UTC' ) ) ) : '—' ),
			__( 'Final address', 'linkastra-broken-link-scanner' ) => ! empty( $item->final_url ) ? (string) $item->final_url : __( 'Same as link (no redirect)', 'linkastra-broken-link-scanner' ),
		);

		$out .= '<details class="linkastra-details"><summary>' . esc_html__( 'Details', 'linkastra-broken-link-scanner' ) . '</summary><dl>';
		foreach ( $rows as $label => $value ) {
			$out .= '<dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $value ) . '</dd>';
		}
		$out .= '</dl></details>';

		return $out;
	}

	/**
	 * Row actions on the URL column.
	 *
	 * @param object $item        Row.
	 * @param string $column_name Column.
	 * @param string $primary     Primary column.
	 * @return string
	 */
	protected function handle_row_actions( $item, $column_name, $primary ) {
		if ( $column_name !== $primary ) {
			return '';
		}

		$id      = (int) $item->url_id;
		$actions = array(
			'recheck' => '<a href="' . esc_url( Actions::url( 'recheck_url', $id ) ) . '">' . esc_html__( 'Recheck now', 'linkastra-broken-link-scanner' ) . '</a>',
		);

		if ( (int) $item->ignored ) {
			$actions['unignore'] = '<a href="' . esc_url( Actions::url( 'unignore_url', $id ) ) . '">' . esc_html__( 'Stop ignoring', 'linkastra-broken-link-scanner' ) . '</a>';
		} else {
			$actions['ignore'] = '<a href="' . esc_url( Actions::url( 'ignore_url', $id ) ) . '">' . esc_html__( 'Ignore URL', 'linkastra-broken-link-scanner' ) . '</a>';
		}

		if ( current_user_can( 'edit_post', (int) $item->post_id ) ) {
			$edit = get_edit_post_link( (int) $item->post_id, 'raw' );
			if ( $edit ) {
				$actions['edit'] = '<a href="' . esc_url( $edit ) . '">' . esc_html__( 'Edit post', 'linkastra-broken-link-scanner' ) . '</a>';
			}
		}

		$actions['copy'] = '<button type="button" class="button-link linkastra-copy hide-if-no-js" data-copy="' . esc_attr( $item->url ) . '">' . esc_html__( 'Copy URL', 'linkastra-broken-link-scanner' ) . '</button>';

		return $this->row_actions( $actions );
	}

	/**
	 * Status column: badge (text, not colour alone) and reason.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_status( $item ) {
		$status = (int) $item->ignored ? 'ignored' : (string) $item->status;
		$out    = '<span class="linkastra-badge linkastra-badge--' . esc_attr( $status ) . '">' . esc_html( Labels::status( $status ) ) . '</span>';
		$reason = Labels::reason( (string) $item->error_code );

		if ( '' !== $reason ) {
			$out .= '<br><span class="linkastra-reason">' . esc_html( $reason ) . '</span>';
		}

		return $out;
	}

	/**
	 * HTTP code column.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_http_code( $item ) {
		return (int) $item->http_code ? esc_html( (string) (int) $item->http_code ) : '<span aria-hidden="true">—</span><span class="screen-reader-text">' . esc_html__( 'None', 'linkastra-broken-link-scanner' ) . '</span>';
	}

	/**
	 * Anchor text column.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_anchor( $item ) {
		$text = trim( (string) $item->anchor_text );

		return '' !== $text ? esc_html( $text ) : '<em>' . esc_html__( '(no text)', 'linkastra-broken-link-scanner' ) . '</em>';
	}

	/**
	 * Found-in column: post title, view link, type and source.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_post( $item ) {
		$post = get_post( (int) $item->post_id );

		if ( ! $post ) {
			/* translators: %d: post ID. */
			return esc_html( sprintf( __( 'Deleted item #%d', 'linkastra-broken-link-scanner' ), (int) $item->post_id ) );
		}

		$title = get_the_title( $post );
		$title = '' !== trim( $title ) ? $title : __( '(no title)', 'linkastra-broken-link-scanner' );
		$type  = get_post_type_object( $post->post_type );
		$label = $type ? $type->labels->singular_name : $post->post_type;

		if ( 'elementor_library' === $post->post_type ) {
			$template_type = get_post_meta( $post->ID, '_elementor_template_type', true );
			/* translators: %s: Elementor template type, e.g. "header" or "popup". */
			$label = $template_type ? sprintf( __( 'Elementor template (%s)', 'linkastra-broken-link-scanner' ), $template_type ) : __( 'Elementor template', 'linkastra-broken-link-scanner' );
		}

		$link = get_permalink( $post );
		$out  = $link && 'elementor_library' !== $post->post_type
			? '<a href="' . esc_url( $link ) . '">' . esc_html( $title ) . '</a>'
			: '<strong>' . esc_html( $title ) . '</strong>';

		return $out . '<br><span class="linkastra-meta">' . esc_html( $label . ' · ' . Labels::source( (string) $item->source ) ) . '</span>';
	}

	/**
	 * Occurrences column.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_occurrences( $item ) {
		return esc_html( number_format_i18n( (int) $item->occurrences ) );
	}

	/**
	 * Last-checked column.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_last_checked( $item ) {
		if ( empty( $item->last_checked_at ) ) {
			return esc_html( Labels::status( 'pending' ) );
		}

		$ts = strtotime( $item->last_checked_at . ' UTC' );

		return '<time datetime="' . esc_attr( gmdate( 'c', $ts ) ) . '" title="' . esc_attr( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $ts ) ) . '">'
			/* translators: %s: human-readable time difference. */
			. esc_html( sprintf( __( '%s ago', 'linkastra-broken-link-scanner' ), human_time_diff( $ts ) ) ) . '</time>';
	}

	/**
	 * Fallback column renderer.
	 *
	 * @param object $item        Row.
	 * @param string $column_name Column.
	 * @return string
	 */
	protected function column_default( $item, $column_name ) {
		return '';
	}
}
