<?php
/** List and report-detail presentation, independent from list querying. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
final class CBAH_List_Renderer {
	private $admit_build;
	public function __construct( $admit_build ) { $this->admit_build = $admit_build; }
	/**
	 * Tags and attributes permitted in list-row markup built by this class.
	 * Used with wp_kses() at output so cached rows are escaped late.
	 *
	 * @return array
	 */
	public static function allowed_html() {
		$common = array( 'class' => true, 'data-*' => true );
		return array(
			'tr'     => $common,
			'td'     => $common + array( 'colspan' => true ),
			'th'     => $common + array( 'colspan' => true, 'scope' => true ),
			'strong' => $common,
			'span'   => $common,
			'a'      => $common + array( 'href' => true, 'target' => true, 'rel' => true, 'download' => true ),
			'nav'    => $common + array( 'aria-label' => true ),
		);
	}

	/**
	 * Pager container; buttons are built by cbah-public.js.
	 *
	 * @param string $tab  Tab slug.
	 * @param array  $list Result of get_list_page().
	 * @return string
	 */
	public function render_pager( $tab, $list ) {
		$hidden = ( $list['total_pages'] <= 1 ) ? ' cbah-is-hidden' : '';
		return '<nav class="cbah-pager' . esc_attr( $hidden ) . '" aria-label="' . esc_attr__( 'Pagination', 'spindle-market-research' ) . '" data-tab="' . esc_attr( $tab ) . '" data-page="' . (int) $list['page'] . '" data-pages="' . (int) $list['total_pages'] . '" data-total="' . (int) $list['total'] . '"></nav>';
	}

	/* ------------------------------------------------------------------
	 * Row markup. Every value is escaped at the point of output.
	 * ---------------------------------------------------------------- */

	public function render_row( $tab, $post ) {
		switch ( $tab ) {
			case 'reports':
				return $this->row_report( $post );
			case 'sector':
				return $this->row_sector( $post );
			case 'macro':
				return $this->row_macro( $post );
			case 'fixed':
				return $this->row_fixed( $post );
			case 'corporate':
				return $this->row_corporate( $post );
			case 'dividend':
				return $this->row_dividend( $post );
		}
		return '';
	}

	/**
	 * The date displayed for a post is always its WordPress post date.
	 */
	private function post_date( $post, $format ) {
		return get_the_date( $format, $post );
	}

	public function file_link_markup( $url, $label, $classes ) {
		if ( '' === (string) $url || '#' === $url ) {
			return '<span class="cbah-inline-4283c1b7">' . esc_html__( 'No File', 'spindle-market-research' ) . '</span>';
		}
		return '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer" class="' . esc_attr( $classes ) . '">' . esc_html( $label ) . '</a>';
	}

	/**
	 * ACF url/file fields may return a string or a file array.
	 */
	private function file_url( $value ) {
		if ( is_array( $value ) && ! empty( $value['url'] ) ) {
			return (string) $value['url'];
		}
		return is_string( $value ) ? $value : '';
	}

	private function row_report( $post ) {
		$analysis = get_post_meta( $post->ID, 'company_analysis', true ) ?: __( 'No summary provided.', 'spindle-market-research' );
		$file     = get_post_meta( $post->ID, 'report_file_url', true ) ?: '#';

		return '<tr data-cbah-loader="report" data-title="' . esc_attr( $post->post_title ) . '" data-desc="' . esc_attr( $analysis ) . '" data-file="' . esc_attr( $file ) . '">'
			. '<td>' . esc_html( $post->post_title ) . '</td>'
			. '<td class="cbah-inline-80d5e1cf">' . esc_html( $this->post_date( $post, 'M d, Y' ) ) . '</td>'
			. '</tr>';
	}

	/** Slim public list row. Full report content is fetched only when selected. */
	private function row_macro( $post ) {
		$file = get_post_meta( $post->ID, 'macro_report_url', true ) ?: '#';
		return '<tr data-cbah-loader="macro" data-report-id="' . absint( $post->ID ) . '" data-title="' . esc_attr( $post->post_title ) . '" data-file="' . esc_attr( $file ) . '">'
			. '<td>' . esc_html( $post->post_title ) . '</td><td class="cbah-inline-80d5e1cf">' . esc_html( $this->post_date( $post, 'M d, Y' ) ) . '</td></tr>';
	}

	private function row_sector( $post ) {
		$pdf = get_post_meta( $post->ID, 'main_sector_report_url', true ) ?: '#';
		return '<tr data-cbah-loader="sector" data-report-id="' . absint( $post->ID ) . '" data-title="' . esc_attr( $post->post_title ) . '" data-mainpdf="' . esc_attr( $pdf ) . '">'
			. '<td><strong>' . esc_html( $post->post_title ) . '</strong></td><td class="cbah-inline-80d5e1cf">' . esc_html( $this->post_date( $post, 'M d, Y' ) ) . '</td></tr>';
	}

	/** Read-only public master-detail content, cached separately from list rows. */
	public function report_detail( $request ) {
		$type = sanitize_key( $request->get_param( 'type' ) );
		$id = absint( $request->get_param( 'id' ) );
		$expected = 'macro' === $type ? 'cbah_macro' : ( 'sector' === $type ? 'cbah_sector' : '' );
		if ( ! $expected || get_post_type( $id ) !== $expected || get_post_status( $id ) !== 'publish' ) {
			return new WP_Error( 'cbah_not_found', __( 'Report not found.', 'spindle-market-research' ), array( 'status' => 404 ) );
		}
		$key = 'cbah_detail_' . md5( $type . '|' . $id . '|' . get_option( CBAH_List_Tabs::CACHE_VERSION_OPTION, '0' ) );
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) { return rest_ensure_response( $cached ); }
		if ( ! call_user_func( $this->admit_build ) ) {
			return new WP_Error( 'cbah_rate_limited', __( 'Request limit reached. Please retry shortly.', 'spindle-market-research' ), array( 'status' => 429 ) );
		}
		$lock = 'cbah_detail_lock_' . md5( $type . '|' . $id );
		if ( ! add_option( $lock, time() + 60, '', 'no' ) ) {
			if ( (int) get_option( $lock ) < time() ) {
				delete_option( $lock );
				if ( ! add_option( $lock, time() + 60, '', 'no' ) ) {
					return new WP_Error( 'cbah_busy', __( 'Report is being prepared. Please retry.', 'spindle-market-research' ), array( 'status' => 503 ) );
				}
			} else {
			$cached = get_transient( $key );
			if ( is_array( $cached ) ) { return rest_ensure_response( $cached ); }
			return new WP_Error( 'cbah_busy', __( 'Report is being prepared. Please retry.', 'spindle-market-research' ), array( 'status' => 503 ) );
			}
		}
		try {
			$post = get_post( $id );
			if ( ! $post ) {
				return new WP_Error( 'cbah_not_found', __( 'Report not found.', 'spindle-market-research' ), array( 'status' => 404 ) );
			}
			$content = '<div class="' . ( 'sector' === $type ? 'sp-content' : 'mac-content' ) . '">' . wp_kses_post( wpautop( $post->post_content ) ) . '</div>';
			if ( 'sector' === $type ) {
				$content .= '<div class="sp-sectors">';
				$rows = cbah_get_field( 'sector_breakdown_reports', $id );
				foreach ( is_array( $rows ) ? $rows : array() as $row ) { $content .= $this->sector_card( $row ); }
				$content .= '</div>';
			} else {
				foreach ( array( 'mac-inf' => 'macro_inflation', 'mac-int' => 'macro_interest_rate', 'mac-crude' => 'macro_crude_oil' ) as $class => $field ) {
					$content .= '<div class="' . esc_attr( $class ) . '">' . esc_html( get_post_meta( $id, $field, true ) ?: 'N/A' ) . '</div>';
				}
				$content .= '<div class="mac-gov">' . wp_kses_post( wpautop( get_post_meta( $id, 'government_policies', true ) ) ) . '</div>';
			}
			$result = array( 'html' => $content );
			set_transient( $key, $result, 10 * MINUTE_IN_SECONDS );
			return rest_ensure_response( $result );
		} finally {
			delete_option( $lock );
		}
	}

	private function sector_card( $row ) {
		$name     = ! empty( $row['sector_name'] ) ? $row['sector_name'] : __( 'Sector', 'spindle-market-research' );
		$rec      = ! empty( $row['recommendation'] ) ? $row['recommendation'] : __( 'Neutral', 'spindle-market-research' );
		$drivers  = ! empty( $row['growth_drivers'] ) ? $row['growth_drivers'] : '';
		$outlook  = ! empty( $row['sector_outlook'] ) ? $row['sector_outlook'] : '';
		$pdf      = ! empty( $row['sector_pdf'] ) ? $this->file_url( $row['sector_pdf'] ) : '';

		$badge = 'cbah-txt-green';
		if ( false !== stripos( $rec, 'underweight' ) ) {
			$badge = 'cbah-txt-red';
		}
		if ( false !== stripos( $rec, 'neutral' ) ) {
			$badge = '';
		}

		$html  = '<div class="cbah-sector-toggle-card" data-name="' . esc_attr( $name ) . '">';
		$html .= '<div class="cbah-inline-8be405a4"><h3 class="cbah-inline-0ee55f72">' . esc_html( $name ) . '</h3>';
		$html .= '<span class="' . esc_attr( trim( $badge . ' cbah-inline-b29070cf' ) ) . '">' . esc_html( $rec ) . '</span></div>';

		if ( $drivers ) {
			$html .= '<h4 class="cbah-inline-0e3f0bdd">' . esc_html__( 'Growth Drivers', 'spindle-market-research' ) . '</h4>';
			$html .= '<div class="cbah-inline-7a4f9370">' . wp_kses_post( wpautop( $drivers ) ) . '</div>';
		}
		if ( $outlook ) {
			$html .= '<h4 class="cbah-inline-0e3f0bdd">' . esc_html__( 'Sector Outlook', 'spindle-market-research' ) . '</h4>';
			$html .= '<div class="cbah-inline-b6156395">' . wp_kses_post( wpautop( $outlook ) ) . '</div>';
		}
		if ( $pdf ) {
			$html .= '<div class="cbah-inline-41cce30b">';
			$html .= '<a href="' . esc_url( $pdf ) . '" target="_blank" rel="noopener noreferrer" class="cbah-btn-view cbah-inline-d44ac06b"><span class="dashicons dashicons-visibility cbah-inline-b8d09f84"></span> ' . esc_html__( 'View Report', 'spindle-market-research' ) . '</a>';
			$html .= '<a href="' . esc_url( $pdf ) . '" target="_blank" rel="noopener noreferrer" class="cbah-btn-large cbah-btn-download cbah-inline-05add553" download><span class="dashicons dashicons-download cbah-inline-b8d09f84"></span> ' . esc_html__( 'Download Report', 'spindle-market-research' ) . '</a>';
			$html .= '</div>';
		}
		$html .= '</div>';

		return $html;
	}

	private function row_fixed( $post ) {
		$type  = get_post_meta( $post->ID, 'fi_type', true ) ?: 'Bonds';
		$tenor = get_post_meta( $post->ID, 'tenor', true ) ?: $post->post_title;
		$link  = get_post_meta( $post->ID, 'action_link', true ) ?: '#';

		return '<tr data-type="' . esc_attr( $type ) . '">'
			. '<td>' . esc_html( $type ) . '</td>'
			. '<td><strong>' . esc_html( $tenor ) . '</strong></td>'
			. '<td>' . esc_html( $this->post_date( $post, 'Y-m-d' ) ) . '</td>'
			. '<td class="cbah-inline-a527bac1">' . $this->file_link_markup( $link, __( 'Download', 'spindle-market-research' ), 'cbah-btn-large cbah-btn-download' ) . '</td>'
			. '</tr>';
	}

	private function row_corporate( $post ) {
		$ticker = get_post_meta( $post->ID, 'corp_ticker', true ) ?: 'N/A';
		$period = get_post_meta( $post->ID, 'corp_period', true ) ?: 'N/A';
		$url    = $this->file_url( get_post_meta( $post->ID, 'corp_url', true ) );

		return '<tr>'
			. '<td><strong>' . esc_html( $ticker ) . '</strong></td>'
			. '<td>' . esc_html( $period ) . '</td>'
			. '<td>' . esc_html( $this->post_date( $post, 'Y-m-d' ) ) . '</td>'
			. '<td class="cbah-inline-a527bac1">' . $this->file_link_markup( $url, __( 'Download', 'spindle-market-research' ), 'cbah-btn-large cbah-btn-download' ) . '</td>'
			. '</tr>';
	}

	/**
	 * Preserve ACF date-picker display formatting when reading raw post meta.
	 */
	private function date_label( $raw ) {
		$value = trim( (string) $raw );
		if ( preg_match( '/^[0-9]{8}$/', $value ) ) {
			$date = DateTimeImmutable::createFromFormat( '!Ymd', $value, new DateTimeZone( 'UTC' ) );
			$errors = DateTimeImmutable::getLastErrors();
			if ( $date && ( false === $errors || ( 0 === $errors['warning_count'] && 0 === $errors['error_count'] ) ) ) {
				return $date->format( 'Y-m-d' );
			}
		}
		return $value;
	}

	private function row_dividend( $post ) {
		$ticker = get_post_meta( $post->ID, 'div_ticker', true ) ?: 'N/A';
		$amount = get_post_meta( $post->ID, 'div_amount', true ) ?: 'N/A';
		$close  = $this->date_label( get_post_meta( $post->ID, 'div_closure', true ) ?: 'N/A' );
		$pay    = $this->date_label( get_post_meta( $post->ID, 'div_payment', true ) ?: 'N/A' );

		return '<tr>'
			. '<td><strong>' . esc_html( $ticker ) . '</strong></td>'
			. '<td class="cbah-txt-green">₦' . esc_html( $amount ) . '</td>'
			. '<td>' . esc_html( $close ) . '</td>'
			. '<td>' . esc_html( $pay ) . '</td>'
			. '</tr>';
	}

	/* ------------------------------------------------------------------
	 * Cache and REST
	 * ---------------------------------------------------------------- */

}
