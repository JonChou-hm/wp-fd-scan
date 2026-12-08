<?php
/**
 * Classic widget.
 *
 * Uses the same widget base ID (`wpsp_widget`) and the same instance keys
 * (`title`, `wpsp_id`) as WP Show Posts, so widgets placed with the original
 * keep showing after the switch. Registered only when the original's own
 * widget class is not loaded.
 *
 * @package PostShelf
 */

defined( 'ABSPATH' ) || exit;

/**
 * "PostShelf list" widget.
 */
class PostShelf_Widget extends WP_Widget {

	/**
	 * Set up the widget with the legacy base ID.
	 */
	public function __construct() {
		parent::__construct(
			'wpsp_widget',
			__( 'PostShelf list', 'postshelf' ),
			array( 'description' => __( 'Show one of your post lists.', 'postshelf' ) )
		);
	}

	/**
	 * Front-end output.
	 *
	 * @param array $args     Sidebar arguments.
	 * @param array $instance Saved widget values.
	 */
	public function widget( $args, $instance ) {
		$list_id = isset( $instance['wpsp_id'] ) ? absint( $instance['wpsp_id'] ) : 0;
		$title   = isset( $instance['title'] ) ? $instance['title'] : '';

		// Sidebar markup comes from the theme; it is passed through wp_kses_post() too.
		echo wp_kses_post( $args['before_widget'] );
		if ( '' !== $title ) {
			echo wp_kses_post( $args['before_title'] ) . esc_html( apply_filters( 'widget_title', $title, $instance, $this->id_base ) ) . wp_kses_post( $args['after_title'] );
		}
		postshelf_print_list( $list_id );
		echo wp_kses_post( $args['after_widget'] );
	}

	/**
	 * Admin form.
	 *
	 * @param array $instance Saved widget values.
	 * @return string
	 */
	public function form( $instance ) {
		$title   = isset( $instance['title'] ) ? $instance['title'] : '';
		$list_id = isset( $instance['wpsp_id'] ) ? absint( $instance['wpsp_id'] ) : 0;
		?>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"><?php esc_html_e( 'Title:', 'postshelf' ); ?></label>
			<input class="widefat" type="text" id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>" value="<?php echo esc_attr( $title ); ?>">
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'wpsp_id' ) ); ?>"><?php esc_html_e( 'List:', 'postshelf' ); ?></label>
			<select class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'wpsp_id' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'wpsp_id' ) ); ?>">
				<option value=""><?php esc_html_e( '— Select —', 'postshelf' ); ?></option>
				<?php foreach ( postshelf_get_lists() as $id => $name ) : ?>
					<option value="<?php echo esc_attr( $id ); ?>" <?php selected( $list_id, $id ); ?>><?php echo esc_html( $name ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<?php
		return '';
	}

	/**
	 * Sanitize values on save.
	 *
	 * @param array $new_instance New values.
	 * @param array $old_instance Old values.
	 * @return array
	 */
	public function update( $new_instance, $old_instance ) {
		return array(
			'title'   => isset( $new_instance['title'] ) ? sanitize_text_field( $new_instance['title'] ) : '',
			'wpsp_id' => ! empty( $new_instance['wpsp_id'] ) ? absint( $new_instance['wpsp_id'] ) : '',
		);
	}
}

add_action( 'widgets_init', 'postshelf_register_widget' );
/**
 * Register the widget unless WP Show Posts already registered its own.
 */
function postshelf_register_widget() {
	if ( ! class_exists( 'WPSP_Widget' ) && ! postshelf_original_active() ) {
		register_widget( 'PostShelf_Widget' );
	}
}
