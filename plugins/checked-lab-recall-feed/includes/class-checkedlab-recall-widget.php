<?php
/**
 * Classic widget (also usable in block-based widget areas via the Legacy Widget block).
 *
 * @package CheckedLabRecallFeed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Widget showing the latest recall news from Checked Lab.
 */
class Checkedlab_Recall_Widget extends WP_Widget {

	/**
	 * Set up the widget.
	 */
	public function __construct() {
		parent::__construct(
			'checkedlab_recalls',
			__( 'Checked Lab Recalls', 'checked-lab-recall-feed' ),
			array(
				'classname'                   => 'widget_checkedlab_recalls',
				'description'                 => __( 'Latest product recall news from Checked Lab.', 'checked-lab-recall-feed' ),
				'show_instance_in_rest'       => true,
				'customize_selective_refresh' => false,
			)
		);
	}

	/**
	 * Output the widget.
	 *
	 * @param array $args     Widget area arguments.
	 * @param array $instance Saved settings.
	 */
	public function widget( $args, $instance ) {
		$title     = isset( $instance['title'] ) ? $instance['title'] : __( 'Latest recalls', 'checked-lab-recall-feed' );
		$count     = isset( $instance['count'] ) ? (int) $instance['count'] : 5;
		$show_date = ! isset( $instance['show_date'] ) || ! empty( $instance['show_date'] );

		/** This filter is documented in wp-includes/widgets/class-wp-widget-pages.php */
		$title = apply_filters( 'widget_title', $title, $instance, $this->id_base );

		echo wp_kses_post( $args['before_widget'] );
		if ( ! empty( $title ) ) {
			echo wp_kses_post( $args['before_title'] ) . esc_html( $title ) . wp_kses_post( $args['after_title'] );
		}
		// Escaped inside checkedlab_recall_render().
		echo checkedlab_recall_render( $count, $show_date ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo wp_kses_post( $args['after_widget'] );
	}

	/**
	 * Settings form.
	 *
	 * @param array $instance Saved settings.
	 * @return void
	 */
	public function form( $instance ) {
		$title     = isset( $instance['title'] ) ? $instance['title'] : __( 'Latest recalls', 'checked-lab-recall-feed' );
		$count     = isset( $instance['count'] ) ? (int) $instance['count'] : 5;
		$show_date = ! isset( $instance['show_date'] ) || ! empty( $instance['show_date'] );
		?>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"><?php esc_html_e( 'Title:', 'checked-lab-recall-feed' ); ?></label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>" type="text" value="<?php echo esc_attr( $title ); ?>">
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'count' ) ); ?>"><?php esc_html_e( 'Number of recalls (1 to 20):', 'checked-lab-recall-feed' ); ?></label>
			<input class="tiny-text" id="<?php echo esc_attr( $this->get_field_id( 'count' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'count' ) ); ?>" type="number" min="1" max="20" step="1" value="<?php echo esc_attr( $count ); ?>">
		</p>
		<p>
			<input class="checkbox" type="checkbox" id="<?php echo esc_attr( $this->get_field_id( 'show_date' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'show_date' ) ); ?>" value="1" <?php checked( $show_date ); ?>>
			<label for="<?php echo esc_attr( $this->get_field_id( 'show_date' ) ); ?>"><?php esc_html_e( 'Show dates', 'checked-lab-recall-feed' ); ?></label>
		</p>
		<?php
	}

	/**
	 * Sanitize settings on save.
	 *
	 * @param array $new_instance New settings.
	 * @param array $old_instance Old settings.
	 * @return array
	 */
	public function update( $new_instance, $old_instance ) {
		$instance              = array();
		$instance['title']     = isset( $new_instance['title'] ) ? sanitize_text_field( $new_instance['title'] ) : '';
		$instance['count']     = isset( $new_instance['count'] ) ? max( 1, min( 20, (int) $new_instance['count'] ) ) : 5;
		$instance['show_date'] = empty( $new_instance['show_date'] ) ? 0 : 1;
		return $instance;
	}
}
