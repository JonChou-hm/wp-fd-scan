<?php
/**
 * Classic widget for themes without block widgets.
 *
 * @package GruVer\Calendar
 */

namespace GruVer\Calendar;

use GruVer\Calendar\Feeds\Settings;
use GruVer\Calendar\Render\View;

/**
 * Title, calendar, view, number of events and compact list.
 */
final class Widget extends \WP_Widget {

	/**
	 * Register the widget type.
	 */
	public function __construct() {
		parent::__construct(
			'gruver_calendar',
			__( 'GruVer Calendar', 'gruver-calendar' ),
			array(
				'description'                 => __( 'Events from your GruVer calendar as a list or month view.', 'gruver-calendar' ),
				'customize_selective_refresh' => true,
			)
		);
	}

	/**
	 * Front end.
	 *
	 * @param array<string, mixed> $args     Sidebar arguments.
	 * @param array<string, mixed> $instance Widget settings.
	 */
	public function widget( $args, $instance ): void {
		$instance = self::defaults( $instance );
		$output   = View::render( $instance );
		if ( '' === $output ) {
			return;
		}
		$title = apply_filters( 'widget_title', $instance['title'], $instance, $this->id_base );

		echo wp_kses_post( $args['before_widget'] ?? '' );
		if ( '' !== (string) $title ) {
			echo wp_kses_post( ( $args['before_title'] ?? '' ) . esc_html( (string) $title ) . ( $args['after_title'] ?? '' ) );
		}
		echo $output; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped while rendering.
		echo wp_kses_post( $args['after_widget'] ?? '' );
	}

	/**
	 * Admin form.
	 *
	 * @param array<string, mixed> $instance Widget settings.
	 */
	public function form( $instance ): string {
		$instance = self::defaults( $instance );
		$feeds    = Settings::feeds();
		?>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"><?php esc_html_e( 'Title:', 'gruver-calendar' ); ?></label>
			<input class="widefat" type="text" id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>" value="<?php echo esc_attr( $instance['title'] ); ?>">
		</p>
		<?php if ( count( $feeds ) > 1 ) : ?>
			<p>
				<label for="<?php echo esc_attr( $this->get_field_id( 'feed' ) ); ?>"><?php esc_html_e( 'Calendar:', 'gruver-calendar' ); ?></label>
				<select class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'feed' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'feed' ) ); ?>">
					<?php foreach ( $feeds as $feed ) : ?>
						<option value="<?php echo esc_attr( $feed->key ); ?>" <?php selected( $instance['feed'], $feed->key ); ?>><?php echo esc_html( $feed->label ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
		<?php elseif ( array() === $feeds ) : ?>
			<p>
				<?php
				printf(
					/* translators: %s: link to the settings page */
					esc_html__( 'First add your calendar link in the %s.', 'gruver-calendar' ),
					'<a href="' . esc_url( Admin\SettingsPage::url() ) . '">' . esc_html__( 'settings', 'gruver-calendar' ) . '</a>'
				);
				?>
			</p>
		<?php endif; ?>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'view' ) ); ?>"><?php esc_html_e( 'View:', 'gruver-calendar' ); ?></label>
			<select class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'view' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'view' ) ); ?>">
				<option value="" <?php selected( $instance['view'], '' ); ?>><?php esc_html_e( 'Default from the settings', 'gruver-calendar' ); ?></option>
				<option value="list" <?php selected( $instance['view'], 'list' ); ?>><?php esc_html_e( 'Event list', 'gruver-calendar' ); ?></option>
				<option value="month" <?php selected( $instance['view'], 'month' ); ?>><?php esc_html_e( 'Month view', 'gruver-calendar' ); ?></option>
			</select>
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'count' ) ); ?>"><?php esc_html_e( 'Number of events in the list:', 'gruver-calendar' ); ?></label>
			<input class="tiny-text" type="number" min="1" max="100" step="1" id="<?php echo esc_attr( $this->get_field_id( 'count' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'count' ) ); ?>" value="<?php echo esc_attr( (string) $instance['count'] ); ?>">
		</p>
		<p>
			<input class="checkbox" type="checkbox" id="<?php echo esc_attr( $this->get_field_id( 'compact' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'compact' ) ); ?>" value="1" <?php checked( $instance['compact'] ); ?>>
			<label for="<?php echo esc_attr( $this->get_field_id( 'compact' ) ); ?>"><?php esc_html_e( 'Compact list (date and title only)', 'gruver-calendar' ); ?></label>
		</p>
		<?php

		return '';
	}

	/**
	 * Save the settings.
	 *
	 * @param array<string, mixed> $new_instance Submitted settings.
	 * @param array<string, mixed> $old_instance Previous settings.
	 * @return array<string, mixed>
	 */
	public function update( $new_instance, $old_instance ): array {
		return self::defaults(
			array(
				'title'   => sanitize_text_field( (string) ( $new_instance['title'] ?? '' ) ),
				'feed'    => sanitize_key( (string) ( $new_instance['feed'] ?? '' ) ),
				'view'    => sanitize_key( (string) ( $new_instance['view'] ?? '' ) ),
				'count'   => absint( $new_instance['count'] ?? 5 ),
				'compact' => ! empty( $new_instance['compact'] ),
			)
		);
	}

	/**
	 * Settings with defaults and valid values.
	 *
	 * @param mixed $instance Stored settings.
	 * @return array{title: string, feed: string, view: string, count: int, compact: bool}
	 */
	private static function defaults( mixed $instance ): array {
		$instance = is_array( $instance ) ? $instance : array();
		$view     = (string) ( $instance['view'] ?? '' );

		return array(
			'title'   => (string) ( $instance['title'] ?? '' ),
			'feed'    => (string) ( $instance['feed'] ?? '' ),
			'view'    => in_array( $view, Settings::VIEWS, true ) ? $view : '',
			'count'   => max( 1, min( 100, (int) ( $instance['count'] ?? 5 ) ) ),
			'compact' => (bool) ( $instance['compact'] ?? false ),
		);
	}
}
