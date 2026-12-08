<?php
/**
 * The list of leads on the Leads screen.
 *
 * @package AdEfficiency
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Leads, newest first, filterable by status. Click ids are never shown, only
 * whether the lead has one.
 */
class AEFF_Leads_Table extends WP_List_Table {

	/**
	 * Leads per page.
	 */
	const PER_PAGE = 20;

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'lead',
				'plural'   => 'leads',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Status labels.
	 *
	 * @return array
	 */
	public static function status_labels() {
		return array(
			'new'       => __( 'New', 'ad-efficiency' ),
			'qualified' => __( 'Qualified', 'ad-efficiency' ),
			'customer'  => __( 'Customer', 'ad-efficiency' ),
			'lost'      => __( 'Lost', 'ad-efficiency' ),
			'spam'      => __( 'Spam', 'ad-efficiency' ),
		);
	}

	/**
	 * Form source labels.
	 *
	 * @return array
	 */
	public static function source_labels() {
		return array(
			'cf7'          => 'Contact Form 7',
			'wpforms'      => 'WPForms',
			'gravityforms' => 'Gravity Forms',
			'elementor'    => 'Elementor Pro',
		);
	}

	/**
	 * The status filter of this request.
	 *
	 * @return string
	 */
	private function current_status() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A list filter.
		$status = isset( $_GET['lead_status'] ) ? sanitize_key( wp_unslash( $_GET['lead_status'] ) ) : '';
		return in_array( $status, AEFF_Leads::STATUSES, true ) ? $status : '';
	}

	/**
	 * Columns.
	 *
	 * @return array
	 */
	public function get_columns() {
		return array(
			'cb'      => '<input type="checkbox" />',
			'created' => __( 'Date', 'ad-efficiency' ),
			'form'    => __( 'Form', 'ad-efficiency' ),
			'entry'   => __( 'Entry', 'ad-efficiency' ),
			'landing' => __( 'Page', 'ad-efficiency' ),
			'click'   => __( 'Google Ads click', 'ad-efficiency' ),
			'consent' => __( 'Consent', 'ad-efficiency' ),
			'status'  => __( 'Status', 'ad-efficiency' ),
			'value'   => __( 'Value', 'ad-efficiency' ),
			'upload'  => __( 'Sent to Google Ads', 'ad-efficiency' ),
		);
	}

	/**
	 * Bulk actions: set the status.
	 *
	 * @return array
	 */
	protected function get_bulk_actions() {
		$actions = array();
		foreach ( self::status_labels() as $status => $label ) {
			/* translators: %s: a lead status, such as Qualified. */
			$actions[ 'status_' . $status ] = sprintf( __( 'Set status: %s', 'ad-efficiency' ), $label );
		}
		return $actions;
	}

	/**
	 * Views: all and each status, with counts.
	 *
	 * @return array
	 */
	protected function get_views() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table.
		$counts  = $wpdb->get_results( $wpdb->prepare( 'SELECT status, COUNT(*) AS n FROM %i GROUP BY status', AEFF_Leads::table() ), ARRAY_A );
		$by      = array();
		$total   = 0;
		$current = $this->current_status();
		foreach ( (array) $counts as $count ) {
			$by[ $count['status'] ] = (int) $count['n'];
			$total                 += (int) $count['n'];
		}
		$base  = admin_url( 'options-general.php?page=' . AEFF_Leads_Admin::PAGE );
		$views = array(
			'all' => sprintf( '<a href="%1$s"%2$s>%3$s <span class="count">(%4$s)</span></a>', esc_url( $base ), '' === $current ? ' class="current" aria-current="page"' : '', esc_html__( 'All', 'ad-efficiency' ), esc_html( number_format_i18n( $total ) ) ),
		);
		foreach ( self::status_labels() as $status => $label ) {
			$views[ $status ] = sprintf( '<a href="%1$s"%2$s>%3$s <span class="count">(%4$s)</span></a>', esc_url( add_query_arg( 'lead_status', $status, $base ) ), $current === $status ? ' class="current" aria-current="page"' : '', esc_html( $label ), esc_html( number_format_i18n( isset( $by[ $status ] ) ? $by[ $status ] : 0 ) ) );
		}
		return $views;
	}

	/**
	 * Load the page of leads.
	 */
	public function prepare_items() {
		global $wpdb;
		$this->_column_headers = array( $this->get_columns(), array(), array() );
		$status                = $this->current_status();
		$page                  = $this->get_pagenum();
		$offset                = ( $page - 1 ) * self::PER_PAGE;
		$table                 = AEFF_Leads::table();
		if ( '' === $status ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table.
			$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- As above.
			$this->items = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY created DESC, row_id DESC LIMIT %d OFFSET %d', $table, self::PER_PAGE, $offset ), ARRAY_A );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- As above.
			$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE status = %s', $table, $status ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- As above.
			$this->items = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE status = %s ORDER BY created DESC, row_id DESC LIMIT %d OFFSET %d', $table, $status, self::PER_PAGE, $offset ), ARRAY_A );
		}
		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => self::PER_PAGE,
			)
		);
	}

	/**
	 * Message without leads.
	 */
	public function no_items() {
		esc_html_e( 'No leads yet.', 'ad-efficiency' );
	}

	/**
	 * Checkbox column.
	 *
	 * @param array $item Lead row.
	 * @return string
	 */
	protected function column_cb( $item ) {
		return sprintf( '<input type="checkbox" name="lead[]" value="%s" />', esc_attr( $item['lead_id'] ) );
	}

	/**
	 * Date column, with the row actions.
	 *
	 * @param array $item Lead row.
	 * @return string
	 */
	protected function column_created( $item ) {
		$time    = strtotime( $item['created'] . ' UTC' );
		$date    = false === $time ? '' : wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time );
		$actions = array(
			'edit' => sprintf( '<a href="%1$s">%2$s</a>', esc_url( AEFF_Leads_Admin::edit_url( $item['lead_id'] ) ), esc_html__( 'Edit', 'ad-efficiency' ) ),
		);
		foreach ( self::status_labels() as $status => $label ) {
			if ( $status !== $item['status'] ) {
				$actions[ 'status_' . $status ] = sprintf( '<a href="%1$s">%2$s</a>', esc_url( AEFF_Leads_Admin::status_url( $item['lead_id'], $status ) ), esc_html( $label ) );
			}
		}
		return esc_html( $date ) . $this->row_actions( $actions );
	}

	/**
	 * Default column renderer.
	 *
	 * @param array  $item        Lead row.
	 * @param string $column_name Column.
	 * @return string
	 */
	protected function column_default( $item, $column_name ) {
		switch ( $column_name ) {
			case 'form':
				$sources = self::source_labels();
				$source  = isset( $sources[ $item['form_source'] ] ) ? $sources[ $item['form_source'] ] : $item['form_source'];
				$title   = '' !== $item['form_title'] ? $item['form_title'] : $item['form_id'];
				return esc_html( $title ) . '<br /><span class="description">' . esc_html( $source ) . '</span>';
			case 'entry':
				$url = AEFF_Leads_Admin::entry_url( $item );
				return '' === $url ? esc_html__( 'None', 'ad-efficiency' ) : sprintf( '<a href="%1$s">%2$s</a>', esc_url( $url ), esc_html__( 'Open entry', 'ad-efficiency' ) );
			case 'landing':
				return '<code>' . esc_html( '' === $item['landing_path'] ? '/' : $item['landing_path'] ) . '</code>';
			case 'click':
				return $item['gclid'] || $item['gbraid'] || $item['wbraid'] ? esc_html__( 'Yes', 'ad-efficiency' ) : esc_html__( 'No', 'ad-efficiency' );
			case 'consent':
				/* translators: 1: ad_user_data consent, 2: ad_personalization consent (granted, denied or unknown). */
				return esc_html( sprintf( __( 'User data: %1$s; personalisation: %2$s', 'ad-efficiency' ), self::consent_label( $item['consent_ad_user_data'] ), self::consent_label( $item['consent_ad_personalization'] ) ) );
			case 'status':
				$labels = self::status_labels();
				return esc_html( isset( $labels[ $item['status'] ] ) ? $labels[ $item['status'] ] : $item['status'] );
			case 'value':
				return null === $item['lead_value'] || '' === $item['lead_value'] ? esc_html__( 'None', 'ad-efficiency' ) : esc_html( number_format_i18n( (float) $item['lead_value'], 2 ) . ' ' . $item['currency'] );
			case 'upload':
				$labels = array(
					'uploaded'  => __( 'Sent to Google Ads', 'ad-efficiency' ),
					'refused'   => __( 'Refused by Google Ads', 'ad-efficiency' ),
					'retracted' => __( 'Retracted from Google Ads', 'ad-efficiency' ),
				);
				if ( isset( $labels[ $item['upload_status'] ] ) ) {
					$time  = strtotime( (string) $item['upload_at'] . ' UTC' );
					$label = $labels[ $item['upload_status'] ];
					$out   = esc_html( $label . ( $time ? ', ' . wp_date( get_option( 'date_format' ), $time ) : '' ) );
					if ( '' !== (string) $item['upload_message'] ) {
						$out .= '<br /><span class="description">' . esc_html( $item['upload_message'] ) . '</span>';
					}
					return $out;
				}
				return esc_html__( 'Not sent', 'ad-efficiency' );
		}
		return '';
	}

	/**
	 * A consent value in words.
	 *
	 * @param string $value granted, denied or unknown.
	 * @return string
	 */
	public static function consent_label( $value ) {
		if ( 'granted' === $value ) {
			return __( 'granted', 'ad-efficiency' );
		}
		if ( 'denied' === $value ) {
			return __( 'denied', 'ad-efficiency' );
		}
		return __( 'unknown', 'ad-efficiency' );
	}
}
