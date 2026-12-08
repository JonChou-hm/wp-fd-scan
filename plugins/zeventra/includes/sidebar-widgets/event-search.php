<?php
/**
 * Event Search Sidebar Widget
 */

namespace Zeventra\WP_Sidebar\Widgets;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use WP_Widget;

class Event_Search extends WP_Widget {

	public function __construct() {

		parent::__construct(
			'zozo_event_search',
			esc_html__(
				'Zeventra – Search',
				'zeventra'
			),
			array(
				'description' => esc_html__(
					'Search Events',
					'zeventra'
				),
			)
		);
	}

	public function widget( $args, $instance ) {

		echo wp_kses_post( $args['before_widget'] );

		if ( ! empty( $args['before_title'] ) ) {
			echo wp_kses_post( $args['before_title'] );

			echo esc_html__(
				'Search Events',
				'zeventra'
			);

			echo wp_kses_post( $args['after_title'] );
		}

		/*
		 * Get the registered archive URL for the Event Builder
		 * custom post type.
		 */
		$archive_url = get_post_type_archive_link( 'zozo_event' );

		/*
		 * If the CPT has no archive URL, show a safe message.
		 */
		if ( empty( $archive_url ) ) {
			?>
			<div class="zozo-event-sidebar-search">
				<p class="zozo-event-sidebar-search-notice">
					<?php esc_html_e(
						'Event archive is not available.',
						'zeventra'
					); ?>
				</p>
			</div>
			<?php

			echo wp_kses_post( $args['after_widget'] );

			return;
		}
		?>

		<div class="zozo-event-sidebar-search">

			<form
				role="search"
				method="get"
				class="zozo-event-sidebar-search-form"
				action="<?php echo esc_url( $archive_url ); ?>"
			>

				<label
					class="screen-reader-text"
					for="<?php echo esc_attr(
						$this->get_field_id( 'search' )
					); ?>"
				>
					<?php esc_html_e(
						'Search Events',
						'zeventra'
					); ?>
				</label>

				<div class="zozo-event-sidebar-search-field">

					<input
						type="search"
						id="<?php echo esc_attr(
							$this->get_field_id( 'search' )
						); ?>"
						class="zozo-event-sidebar-search-input"
						name="s"
						value="<?php echo esc_attr(
							get_search_query()
						); ?>"
						placeholder="<?php echo esc_attr__(
							'Search Events',
							'zeventra'
						); ?>"
					/>

					<input
						type="hidden"
						name="post_type"
						value="zozo_event"
					/>

					<button
						type="submit"
						class="zozo-event-sidebar-search-submit"
						aria-label="<?php esc_attr_e(
							'Search Events',
							'zeventra'
						); ?>"
					>
						<span class="fa-solid fa-magnifying-glass" aria-hidden="true"></span>

						<span class="screen-reader-text">
							<?php esc_html_e(
								'Search',
								'zeventra'
							); ?>
						</span>
					</button>

				</div>

			</form>

		</div>

		<?php

		echo wp_kses_post( $args['after_widget'] );
	}
}

/**
 * Register the sidebar widget.
 */

add_action( 'widgets_init', function () {
	register_widget( 'Zeventra\WP_Sidebar\Widgets\Event_Search' );
} );
