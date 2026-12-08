<?php

// Widget Dashinfo_Text_Widget class

class Dashinfo_Text_Widget extends WP_Widget {

	public function __construct() {

		parent::__construct(
			'dashinfo_text_widget',
			__( 'DW Text Widget', 'dashboard-wiget' ),
			array(
				'description' => __( 'Text content from Dashboard Widget Plugin.', 'dashboard-wiget' ),
				'classname'   => 'widget_text',
			)
		);

	}

	public function widget( $args, $instance ) {

		$title = apply_filters( 'widget_title', empty( $instance['dashinfo_title'] ) ? '' : $instance['dashinfo_title'], $instance, $this->id_base );
		$text  = apply_filters( 'widget_text',  empty( $instance['dashinfo_text']  ) ? '' : $instance['dashinfo_text'],  $instance );
		$checkuserid  = apply_filters( 'widget_userid',  empty( $instance['dashinfo_userid']  ) ? '' : $instance['dashinfo_userid'],  $instance );
		$checkuserrole  = apply_filters( 'widget_userrole',  empty( $instance['dashinfo_userrole']  ) ? '' : $instance['dashinfo_userrole'],  $instance );
		
		$current_user = wp_get_current_user();
		
		if ($current_user->roles[0]=='administrator' || $current_user->user_login==$checkuserid || $current_user->roles[0]==$checkuserrole || empty( $checkuserid )&&empty( $checkuserrole )){
		
			// Before widget tag
			echo $args['before_widget'];
		
			// Title
			if ( ! empty( $title ) ) {
				echo $args['before_title'] . $title . $args['after_title'];
			}
		
			// Text
			echo '<div class="textwidget">' . $text . '</div>';
			// After widget tag
			echo $args['after_widget'];
		}
		else{ printf( esc_html( _n( 'Sorry, you do not have permission to see this widget', 'dashboard-wiget')));}
	}

	public function form( $instance ) {

		// Set default values
		$instance = wp_parse_args( (array) $instance, array( 
			'dashinfo_title' => '',
			'dashinfo_text' => '',
			'dashinfo_userid' => '',
			'dashinfo_userrole' => '',
		) );

		// Retrieve an existing value from the database
		$dashinfo_title = !empty( $instance['dashinfo_title'] ) ? $instance['dashinfo_title'] : '';
		$dashinfo_text = !empty( $instance['dashinfo_text'] ) ? $instance['dashinfo_text'] : '';
		$dashinfo_userid = !empty( $instance['dashinfo_userid'] ) ? $instance['dashinfo_userid'] : '';
		$dashinfo_userrole = !empty( $instance['dashinfo_userrole'] ) ? $instance['dashinfo_userrole'] : '';

		// Form fields
		echo '<p>';
		echo '	<label for="' . $this->get_field_id( 'dashinfo_title' ) . '" class="dashinfo_title_label">' . __( 'Title', 'dashboard-wiget' ) . '</label>';
		echo '	<input type="text" id="' . $this->get_field_id( 'dashinfo_title' ) . '" name="' . $this->get_field_name( 'dashinfo_title' ) . '" class="widefat" placeholder="' . esc_attr__( '', 'dashinfo' ) . '" value="' . esc_attr( $dashinfo_title ) . '">';
		echo '</p>';

		echo '<p>';
		echo '	<label for="' . $this->get_field_id( 'dashinfo_text' ) . '" class="dashinfo_text_label">' . __( 'Content', 'dashboard-wiget' ) . '</label>';
		echo '	<textarea id="' . $this->get_field_id( 'dashinfo_text' ) . '" name="' . $this->get_field_name( 'dashinfo_text' ) . '" class="widefat" placeholder="' . esc_attr__( '', 'dashinfo' ) . '">' . $dashinfo_text . '</textarea>';
		echo '</p>';
		
		echo '<p>';
		echo '	<label for="' . $this->get_field_id( 'dashinfo_userid' ) . '" class="dashinfo_userid_label">' . __( 'User name', 'dashboard-wiget' ) . '</label>';
		echo '	<textarea id="' . $this->get_field_id( 'dashinfo_userid' ) . '" name="' . $this->get_field_name( 'dashinfo_userid' ) . '" class="widefat" placeholder="' . esc_attr__( '', 'dashinfo' ) . '">' . $dashinfo_userid . '</textarea>';
		echo '</p>';
		
		echo '<p>';
		echo '	<label for="' . $this->get_field_id( 'dashinfo_userrole' ) . '" class="dashinfo_userrole_label">' . __( 'Role - editor, author, contributor, subscriber', 'dashboard-wiget' ) . '</label>';
		echo '	<textarea id="' . $this->get_field_id( 'dashinfo_userrole' ) . '" name="' . $this->get_field_name( 'dashinfo_userrole' ) . '" class="widefat" placeholder="' . esc_attr__( '', 'dashinfo' ) . '">' . $dashinfo_userrole . '</textarea>';
		echo '</p>';
	}

	// Handles updating settings for the current widget instance.

	public function update( $new_instance, $old_instance ) {

		$instance = $old_instance;

		$instance['dashinfo_title'] = !empty( $new_instance['dashinfo_title'] ) ? strip_tags( $new_instance['dashinfo_title'] ) : '';
		$instance['dashinfo_text'] = !empty( $new_instance['dashinfo_text'] ) ? strip_tags( $new_instance['dashinfo_text'] ) : '';
		$instance['dashinfo_userid'] = !empty( $new_instance['dashinfo_userid'] ) ? strip_tags( $new_instance['dashinfo_userid'] ) : '';
		$instance['dashinfo_userrole'] = !empty( $new_instance['dashinfo_userrole'] ) ? strip_tags( $new_instance['dashinfo_userrole'] ) : '';
		return $instance;

	}

}

// Add function

function dashinfo_register_widgets() {
	register_widget( 'Dashinfo_Text_Widget' );
}
add_action( 'widgets_init', 'dashinfo_register_widgets' );

?>