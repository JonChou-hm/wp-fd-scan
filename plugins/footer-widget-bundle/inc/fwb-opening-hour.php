<?php
/**
 * @package Footer Widget Bundle
 * USE: Opening Hour Widget.
 * DESCRIPTION: Opening Hour Widget.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Opening Hour Widget
 */
class FWB_Opening_Hour extends WP_Widget {

	/**
	 * Constructor
	 */
	public function __construct() {

		parent::__construct(
			'fwb-opening-hour',
			'FWB Opening Hour',
			array(
				'description' => 'This widget shows opening hour and vacation of any company',
			)
		);
	}

	/**
	 * Frontend Output
	 */
	public function widget( $args, $instance ) {

		$defaults = array(
			'title'     => '',
			'saturday'  => '',
			'sunday'    => '',
			'monday'    => '',
			'tuesday'   => '',
			'wednesday' => '',
			'thursday'  => '',
			'friday'    => '',
		);

		$instance = wp_parse_args( (array) $instance, $defaults );

		$current_day = wp_date( 'l' );

		echo wp_kses_post( $args['before_widget'] );

		if ( ! empty( $instance['title'] ) ) {
			echo wp_kses_post( $args['before_title'] );
			echo esc_html( $instance['title'] );
			echo wp_kses_post( $args['after_title'] );
		}

		$days = array(
			'Monday'    => $instance['monday'],
			'Tuesday'   => $instance['tuesday'],
			'Wednesday' => $instance['wednesday'],
			'Thursday'  => $instance['thursday'],
			'Friday'    => $instance['friday'],
			'Saturday'  => $instance['saturday'],
			'Sunday'    => $instance['sunday'],
		);
		?>

		<ul class="opening-hour">

			<?php foreach ( $days as $day_name => $hours ) : ?>

				<li class="<?php echo esc_attr( $current_day === $day_name ? 'active' : '' ); ?>">
					<span><?php echo esc_html( $day_name ); ?></span>
					<?php echo esc_html( $hours ); ?>
				</li>

			<?php endforeach; ?>

		</ul>

		<?php

		echo wp_kses_post( $args['after_widget'] );
	}

	/**
	 * Widget Form
	 */
	public function form( $instance ) {

		$defaults = array(
			'title'     => '',
			'saturday'  => '',
			'sunday'    => '',
			'monday'    => '',
			'tuesday'   => '',
			'wednesday' => '',
			'thursday'  => '',
			'friday'    => '',
		);

		$instance = wp_parse_args( (array) $instance, $defaults );

		$fields = array(
			'title'     => 'Title',
			'saturday'  => 'Saturday',
			'sunday'    => 'Sunday',
			'monday'    => 'Monday',
			'tuesday'   => 'Tuesday',
			'wednesday' => 'Wednesday',
			'thursday'  => 'Thursday',
			'friday'    => 'Friday',
		);

		foreach ( $fields as $key => $label ) :
			?>

			<p>
				<label for="<?php echo esc_attr( $this->get_field_id( $key ) ); ?>">
					<?php echo esc_html( $label ); ?>
				</label>

				<input
					type="text"
					class="widefat"
					id="<?php echo esc_attr( $this->get_field_id( $key ) ); ?>"
					name="<?php echo esc_attr( $this->get_field_name( $key ) ); ?>"
					value="<?php echo esc_attr( $instance[ $key ] ); ?>">
			</p>

			<?php
		endforeach;
	}

	/**
	 * Save Widget Data
	 */
	public function update( $new_instance, $old_instance ) {

		$instance = array();

		$instance['title']     = sanitize_text_field( $new_instance['title'] );
		$instance['saturday']  = sanitize_text_field( $new_instance['saturday'] );
		$instance['sunday']    = sanitize_text_field( $new_instance['sunday'] );
		$instance['monday']    = sanitize_text_field( $new_instance['monday'] );
		$instance['tuesday']   = sanitize_text_field( $new_instance['tuesday'] );
		$instance['wednesday'] = sanitize_text_field( $new_instance['wednesday'] );
		$instance['thursday']  = sanitize_text_field( $new_instance['thursday'] );
		$instance['friday']    = sanitize_text_field( $new_instance['friday'] );

		return $instance;
	}
}