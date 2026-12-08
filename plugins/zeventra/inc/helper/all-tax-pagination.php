<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Zeventra_All_Tax_Pagination {

	private static function get_page_link( $page, $widget_id ) {

		$url = remove_query_arg( ['zozo_org_page', 'zozo_widget'] );

		return add_query_arg(
			[
				'zozo_org_page' => $page,
				'zozo_widget'  => $widget_id,
			],
			$url
		);
	}

	public static function render( $current_page, $total_pages, $widget_id ) {

		if ( $total_pages <= 1 ) {
			return;
		}

		echo '<div class="zozo-event-pagination-wrapper">';
		echo '<ul class="zozo-event-pagination">';

		if ( $current_page > 1 ) {
			echo '<li><a href="' . esc_url( self::get_page_link( $current_page - 1, $widget_id ) ) . '">« Prev</a></li>';
		}

		for ( $i = 1; $i <= $total_pages; $i++ ) {
			if ( $i === $current_page ) {
				echo '<li class="active"><span>' . esc_html( $i ) . '</span></li>';
			} else {
				echo '<li><a href="' . esc_url( self::get_page_link( $i, $widget_id ) ) . '">' . esc_html( $i ) . '</a></li>';
			}
		}

		if ( $current_page < $total_pages ) {
			echo '<li><a href="' . esc_url( self::get_page_link( $current_page + 1, $widget_id ) ) . '">Next »</a></li>';
		}

		echo '</ul></div>';
	}
}