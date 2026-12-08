<?php
// disable direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class daquote_widget extends WP_Widget {
	// constructor 
	public function __construct() {
		$widget_ops = array( 'classname' => 'daquote-widget', 'description' => __( 'Display your random quote in a widget.', 'display-a-quote' ) );
		parent::__construct( 'daquote_widget', __( 'Display a Quote', 'display-a-quote' ), $widget_ops );
	}

	// set widget in dashboard
	function form( $instance ) {
		$instance = wp_parse_args( $instance, array(
			'daquote_title' => '',
			'daquote_text' => '',
			'daquote_attributes' => '',
		) );
		$daquote_title = ! empty( $instance['daquote_title'] ) ? $instance['daquote_title'] : __( 'Display a Quote', 'display-a-quote' );
		$daquote_text = $instance['daquote_text'];
		$daquote_attributes = $instance['daquote_attributes'];
		// widget input fields
		?>
		<p><label for="<?php echo esc_attr( $this->get_field_id( 'daquote_title' ) ); ?>"><?php esc_html_e( 'Title', 'display-a-quote' ); ?>:</label>
		<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'daquote_title' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'daquote_title' ) ); ?>" type="text" value="<?php echo esc_attr( $daquote_title ); ?>"></p>
		<p><label for="<?php echo esc_attr( $this->get_field_id( 'daquote_text' ) ); ?>"><?php esc_html_e( 'Text above quote', 'display-a-quote' ); ?>:</label>
		<textarea class="widefat monospace" rows="6" cols="20" id="<?php echo esc_attr( $this->get_field_id( 'daquote_text' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'daquote_text' ) ); ?>"><?php echo wp_kses_post( $daquote_text ); ?></textarea></p>
		<p><label for="<?php echo esc_attr( $this->get_field_id( 'daquote_attributes' ) ); ?>"><?php esc_html_e( 'Attributes', 'display-a-quote' ); ?>:</label>
		<textarea class="widefat monospace" rows="3" cols="20" id="<?php echo esc_attr( $this->get_field_id( 'daquote_attributes' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'daquote_attributes' ) ); ?>" placeholder="<?php esc_attr_e( 'Example', 'display-a-quote' ); ?>: quote_cat=&quot;<?php esc_attr_e( 'your-category-slug', 'display-a-quote' ); ?>&quot;"><?php echo esc_textarea( $daquote_attributes ); ?></textarea></p>
		<p><?php esc_html_e( 'For info and available attributes', 'display-a-quote' ); ?> <?php echo '<a href="https://wordpress.org/plugins/display-a-quote" rel="noopener noreferrer" target="_blank">'.esc_html__( 'click here', 'display-a-quote' ).'</a>'; ?>.</p>
		<?php
	}

	// update widget
	function update( $new_instance, $old_instance ) {
		$instance = array();
		// sanitize input
		$instance['daquote_title'] = sanitize_text_field( $new_instance['daquote_title'] );
		$instance['daquote_text'] = wp_kses_post( $new_instance['daquote_text'] );
		$instance['daquote_attributes'] = sanitize_text_field( $new_instance['daquote_attributes'] );
		return $instance;
	}

	// display widget with quote in frontend
	function widget( $args, $instance ) {
		echo wp_kses_post( $args['before_widget'] );
		if ( ! empty( $instance['daquote_title'] ) ) {
			echo wp_kses_post( $args['before_title'] ) . esc_html( apply_filters( 'widget_title', $instance['daquote_title'] ) ) . wp_kses_post( $args['after_title'] );
		}
		if ( ! empty( $instance['daquote_text'] ) ) {
			echo '<div class="daquote-widget-text">'.wp_kses_post( wpautop( $instance['daquote_text'] ) ).'</div>';
		}
		$content = '[daquote';
		if ( ! empty( $instance['daquote_attributes'] ) ) {
			$content .= ' '.wp_strip_all_tags( $instance['daquote_attributes'], true );
		}
		$content .= ']';
		echo do_shortcode( $content );
		echo wp_kses_post( $args['after_widget'] );
	}
}
