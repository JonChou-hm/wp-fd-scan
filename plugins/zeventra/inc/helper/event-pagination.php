<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Zeventra_Widget_Pagination {

	public static function render( $query, $current_page = 1, $settings = [] ) {

		if ( empty( $query ) || $query->max_num_pages <= 1 ) {
			return;
		}

		$total_pages  = (int) $query->max_num_pages;
		$current_page = max( 1, (int) $current_page );

		$prev_icon = $settings['ec_pagination_prev_icon'] ?? [];
		$next_icon = $settings['ec_pagination_next_icon'] ?? [];

		echo '<div class="zozo-event-pagination-wrapper">';
		echo '<ul class="zozo-event-pagination">';

		/* PREV */
		if ( $current_page > 1 ) {

			echo '<li><a href="' . esc_url( get_pagenum_link( $current_page - 1 ) ) . '" class="zozo-page-link prev">';

			// ICON BEFORE TEXT
			if ( ! empty( $prev_icon['value'] ) ) {
				\Elementor\Icons_Manager::render_icon(
					$prev_icon,
					[ 'aria-hidden' => 'true' ]
				);
			}

			echo '<span class="zozo-page-text">Prev</span>';

			echo '</a></li>';
		}

		/* NUMBERS */
		for ( $i = 1; $i <= $total_pages; $i++ ) {

			$class = 'zozo-page-link page-' . $i;

			if ( $i === $current_page ) {
				printf(
					'<li class="active"><span>%02d</span></li>',
					esc_html( $i )
				);
			} else {
				printf(
					'<li><a href="%s" class="%s">%02d</a></li>',
					esc_url( get_pagenum_link( $i ) ),
					esc_attr( $class ),
					esc_html( $i )
				);
			}
		}

		/* NEXT */
		if ( $current_page < $total_pages ) {

			echo '<li><a href="' . esc_url( get_pagenum_link( $current_page + 1 ) ) . '" class="zozo-page-link next">';

			echo '<span class="zozo-page-text">Next</span>';

			// ICON AFTER TEXT
			if ( ! empty( $next_icon['value'] ) ) {
				\Elementor\Icons_Manager::render_icon(
					$next_icon,
					[ 'aria-hidden' => 'true' ]
				);
			}

			echo '</a></li>';
		}

		echo '</ul></div>';
	}
}