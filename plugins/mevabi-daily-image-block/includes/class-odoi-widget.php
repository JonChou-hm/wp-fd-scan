<?php
/**
 * Classic widget support.
 *
 * @package ODOI_Daily_Image_Block
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Classic (non-block) widget for the daily image.
 */
class ODOI_Widget extends WP_Widget {
	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			'odoi_daily_image_widget',
			__( 'One Day, One Image', 'mevabi-daily-image-block' ),
			array(
				'description'                 => __( 'Displays the daily image with optional title and description.', 'mevabi-daily-image-block' ),
				'customize_selective_refresh' => true,
			)
		);
	}

	/**
	 * Front-end display.
	 *
	 * @param array<string,mixed> $args Widget args.
	 * @param array<string,mixed> $instance Saved values.
	 * @return void
	 */
	public function widget( $args, $instance ) {
		$title         = ! empty( $instance['title'] ) ? sanitize_text_field( $instance['title'] ) : '';
		$forced_id     = ! empty( $instance['forced_post_id'] ) ? absint( $instance['forced_post_id'] ) : 0;
		$extra_classes = ! empty( $instance['extra_classes'] ) ? sanitize_text_field( $instance['extra_classes'] ) : '';

		echo wp_kses_post( $args['before_widget'] );

		if ( '' !== $title ) {
			echo wp_kses_post( $args['before_title'] . apply_filters( 'widget_title', $title, $instance, $this->id_base ) . $args['after_title'] );
		}

		echo do_shortcode(
			sprintf(
				'[odoi_daily_image id="%d" class="%s"]',
				$forced_id,
				esc_attr( $extra_classes )
			)
		);

		echo wp_kses_post( $args['after_widget'] );
	}

	/**
	 * Admin form.
	 *
	 * @param array<string,mixed> $instance Saved values.
	 * @return void
	 */
	public function form( $instance ) {
		$title         = isset( $instance['title'] ) ? sanitize_text_field( $instance['title'] ) : '';
		$forced_id     = isset( $instance['forced_post_id'] ) ? absint( $instance['forced_post_id'] ) : 0;
		$extra_classes = isset( $instance['extra_classes'] ) ? sanitize_text_field( $instance['extra_classes'] ) : '';
		?>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"><?php esc_html_e( 'Title:', 'mevabi-daily-image-block' ); ?></label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>" type="text" value="<?php echo esc_attr( $title ); ?>" />
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'forced_post_id' ) ); ?>"><?php esc_html_e( 'Force Daily Image post ID (optional):', 'mevabi-daily-image-block' ); ?></label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'forced_post_id' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'forced_post_id' ) ); ?>" type="number" min="0" value="<?php echo esc_attr( $forced_id ); ?>" />
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'extra_classes' ) ); ?>"><?php esc_html_e( 'Extra CSS classes:', 'mevabi-daily-image-block' ); ?></label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'extra_classes' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'extra_classes' ) ); ?>" type="text" value="<?php echo esc_attr( $extra_classes ); ?>" />
		</p>
		<?php
	}

	/**
	 * Save handler.
	 *
	 * @param array<string,mixed> $new_instance New values.
	 * @param array<string,mixed> $old_instance Old values.
	 * @return array<string,mixed>
	 */
	public function update( $new_instance, $old_instance ) {
		$instance                    = array();
		$instance['title']           = isset( $new_instance['title'] ) ? sanitize_text_field( $new_instance['title'] ) : '';
		$instance['forced_post_id']  = isset( $new_instance['forced_post_id'] ) ? absint( $new_instance['forced_post_id'] ) : 0;
		$instance['extra_classes']   = isset( $new_instance['extra_classes'] ) ? sanitize_text_field( $new_instance['extra_classes'] ) : '';

		return $instance;
	}
}
