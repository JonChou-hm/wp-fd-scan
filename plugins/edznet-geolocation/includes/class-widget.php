<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EDZNET_Geo_Widget extends WP_Widget {

	public function __construct() {
		$options = array(
			'classname'   => 'edznet-geo-widget',
			'description' => 'Display the current visitor\'s location. (Classic themes only — use the EDZNET Geo Gutenberg block or [edznet_geo] shortcode in block themes.)',
		);
		parent::__construct( 'edznet_geo', 'EDZNET Geolocation', $options );
	}

	public function widget( $args, $instance ) {
		echo wp_kses_post( $args['before_widget'] );

		$title = ! empty( $instance['title'] ) ? $instance['title'] : '';
		if ( $title ) {
			echo wp_kses_post( $args['before_title'] ) . esc_html( $title ) . wp_kses_post( $args['after_title'] );
		}

		$fields = ! empty( $instance['fields'] ) ? $instance['fields'] : 'flag,country,city,region,isp,timezone,currency';
		$class  = ! empty( $instance['class'] ) ? $instance['class'] : '';

		echo do_shortcode( '[edznet_geo fields="' . esc_attr( $fields ) . '" class="' . esc_attr( $class ) . '"]' );

		echo wp_kses_post( $args['after_widget'] );
	}

	public function form( $instance ) {
		$title  = ! empty( $instance['title'] ) ? $instance['title'] : '';
		$fields = ! empty( $instance['fields'] ) ? $instance['fields'] : 'flag,country,city,region,isp,timezone,currency';
		$class  = ! empty( $instance['class'] ) ? $instance['class'] : '';
		?>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>">Title:</label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>" type="text" value="<?php echo esc_attr( $title ); ?>" />
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'fields' ) ); ?>">Fields (comma-separated):</label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'fields' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'fields' ) ); ?>" type="text" value="<?php echo esc_attr( $fields ); ?>" />
			<span class="description">Available: flag, country, city, region, isp, timezone, currency, continent, postal, coordinates, asn, connection, proxy, currency_symbol</span>
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'class' ) ); ?>">CSS Class:</label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'class' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'class' ) ); ?>" type="text" value="<?php echo esc_attr( $class ); ?>" />
		</p>
		<?php
	}

	public function update( $new_instance, $old_instance ) {
		$instance          = array();
		$instance['title'] = sanitize_text_field( $new_instance['title'] ?? '' );
		$instance['fields'] = sanitize_text_field( $new_instance['fields'] ?? 'flag,country,city,region,isp,timezone,currency' );
		$instance['class']  = sanitize_text_field( $new_instance['class'] ?? '' );
		return $instance;
	}
}
