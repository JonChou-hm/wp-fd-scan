<?php
/**
 * Classic widget (kept for backwards compatibility with existing sites).
 *
 * @package CategoryAccordionForWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Tpcafw_Category_Accordion_Widget extends WP_Widget {

	/**
	 * Constructor. The id base is unchanged from 1.x so existing widgets keep working.
	 */
	public function __construct() {
		parent::__construct(
			'category_accordion_widget',
			__( 'Category Accordion Widget WooCommerce', 'category-accordion-for-woocommerce' ),
			array(
				'description'                 => __( 'Displays product categories and subcategories as an accordion.', 'category-accordion-for-woocommerce' ),
				'customize_selective_refresh' => true,
			)
		);
	}

	/**
	 * Map settings saved by version 1.x to the current keys.
	 *
	 * @param array $instance Saved instance.
	 * @return array
	 */
	private function migrate( array $instance ) {
		$map = array(
			'sort_by'                  => 'orderby',
			'tp_woo_font_size'         => 'font_size',
			'tp_woo_text_color'        => 'text_color',
			'tp_woo_link_hover_color'  => 'hover_color',
			'tp_woo_link_active_color' => 'active_color',
			'tp_woo_border_color'      => 'border_color',
		);
		foreach ( $map as $old => $new ) {
			if ( isset( $instance[ $old ] ) && ! isset( $instance[ $new ] ) ) {
				$instance[ $new ] = $instance[ $old ];
			}
		}
		if ( isset( $instance['orderby'] ) ) {
			$instance['orderby'] = strtolower( (string) $instance['orderby'] );
		}
		return $instance;
	}

	/**
	 * Front-end output.
	 *
	 * @param array $args     Widget area args.
	 * @param array $instance Saved settings.
	 */
	public function widget( $args, $instance ) {
		$instance = $this->migrate( (array) $instance );

		echo wp_kses_post( $args['before_widget'] );

		if ( ! empty( $instance['title'] ) ) {
			$title = apply_filters( 'widget_title', $instance['title'], $instance, $this->id_base );
			echo wp_kses_post( $args['before_title'] ) . esc_html( $title ) . wp_kses_post( $args['after_title'] );
		}

		echo Tpcafw_Renderer::render( $instance ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped while building.

		echo wp_kses_post( $args['after_widget'] );
	}

	/**
	 * Admin form.
	 *
	 * @param array $instance Saved settings.
	 */
	public function form( $instance ) {
		$instance = $this->migrate( (array) $instance );
		$values   = Tpcafw_Options::sanitize( $instance );
		$title    = isset( $instance['title'] ) ? $instance['title'] : __( 'Category Accordion', 'category-accordion-for-woocommerce' );

		echo '<p><label for="' . esc_attr( $this->get_field_id( 'title' ) ) . '">' . esc_html__( 'Title:', 'category-accordion-for-woocommerce' ) . '</label>';
		echo '<input class="widefat" type="text" id="' . esc_attr( $this->get_field_id( 'title' ) ) . '" name="' . esc_attr( $this->get_field_name( 'title' ) ) . '" value="' . esc_attr( $title ) . '" /></p>';

		$groups = Tpcafw_Options::groups();
		foreach ( $groups as $group => $group_label ) {
			echo '<p><strong>' . esc_html( $group_label ) . '</strong></p>';
			foreach ( Tpcafw_Options::schema() as $key => $field ) {
				if ( $field['group'] === $group ) {
					Tpcafw_Options::render_field( $key, $field, $values[ $key ], $this->get_field_id( $key ), $this->get_field_name( $key ) );
				}
			}
		}
	}

	/**
	 * Save settings.
	 *
	 * @param array $new_instance New values.
	 * @param array $old_instance Old values.
	 * @return array
	 */
	public function update( $new_instance, $old_instance ) {
		$instance          = Tpcafw_Options::sanitize( $new_instance, true );
		$instance['title'] = isset( $new_instance['title'] ) ? wp_strip_all_tags( $new_instance['title'] ) : '';
		return $instance;
	}
}
