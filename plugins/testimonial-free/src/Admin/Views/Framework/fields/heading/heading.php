<?php
/**
 *
 * Field: heading
 *
 * @since 1.0.0
 * @version 1.0.0
 * @package Testimonial_free
 */

if ( ! defined( 'ABSPATH' ) ) {
	die; } // Cannot access directly.

if ( ! class_exists( 'SPFTESTIMONIAL_Field_heading' ) ) {

	/**
	 * Field: heading
	 */
	class SPFTESTIMONIAL_Field_heading extends SPFTESTIMONIAL_Fields {

		/**
		 * Field constructor.
		 *
		 * @param array  $field The field type.
		 * @param string $value The values of the field.
		 * @param string $unique The unique ID for the field.
		 * @param string $where To where show the output CSS.
		 * @param string $parent The parent args.
		 */
		public function __construct( $field, $value = '', $unique = '', $where = '', $parent = '' ) {
			parent::__construct( $field, $value, $unique, $where, $parent );
		}

		/**
		 * Render field
		 *
		 * @return void
		 */
		public function render() {

			$version = ! empty( $this->field['version'] ) ? $this->field['version'] : '';
			echo ( ! empty( $this->field['content'] ) ) ? wp_kses_post( $this->field['content'] ) : '';
			echo ( ! empty( $this->field['image'] ) ) ? '<div class="heading-wrapper"><img src="' . esc_url( $this->field['image'] ) . '"><span class="sp-testimonial-version">' . esc_html( $version ) . '</span></div>' : '';

			echo ( ! empty( $this->field['after'] ) && ! empty( $this->field['link'] ) ) ? '<span class="spftestimonial-support-area"><span class="support">' . $this->field['after'] . '</span><div class="spftestimonial-help-text  spftestimonial-support"><div class="spftestimonial-info-label">' . esc_html__( 'Documentation', 'testimonial-free' ) . '</div>' . esc_html__( 'Check out our documentation and more information about what you can do with the Real Testimonials.', 'testimonial-free' ) . '<a class="spftestimonial-open-docs browser-docs" href="https://docs.realtestimonials.io/guide/introduction" target="_blank">' . esc_html__( 'Browse Docs', 'testimonial-free' ) . '</a><div class="spftestimonial-info-label">' . esc_html__( 'Need Help or Missing a Feature?', 'testimonial-free' ) . '</div>' . esc_html__( 'Feel free to get help from our friendly support team or request a new feature if needed. We appreciate your suggestions to make the plugin better.', 'testimonial-free' ) . '<a class="spftestimonial-open-docs support" href="' . esc_url( $this->field['link'] ) . '" target="_blank">' . esc_html__( 'Get Help', 'testimonial-free' ) . '</a><a class="spftestimonial-open-docs feature-request" href="https://shapedplugin.com/contact-us/" target="_blank">' . esc_html__( 'Request a Feature', 'testimonial-free' ) . '</a></div></span>' : '';//phpcs:ignore
		}
	}
}
