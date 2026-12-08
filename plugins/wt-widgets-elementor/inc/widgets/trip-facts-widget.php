<?php

/**
 * Trip Facts class.
 *
 * @category   Class
 * @package    WPTravelElementorWidgetsExtended
 * @author     WP Travel
 * @license    https://opensource.org/licenses/GPL-2.0 GPL-2.0-only
 * @since      1.0.0
 * php version 7.4
 */

namespace WTWE\Widgets\Single_page_Trip_Facts;

use Elementor\Widget_Base;
use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;
use Elementor\Group_Control_Text_Stroke;
use Elementor\Group_Control_Text_Shadow;
use WTWE\Helper\WTWE_Helper;

/**
 * Exit if access directly.
 */
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WTWE_Trip_Facts' ) ) {
	/**
	 * Class Declaration which extends Widget_Base.
	 */
	class WTWE_Trip_Facts extends Widget_Base {

		/**
		 * Widget Name.
		 */
		public function get_name() {
			return 'wp-travel-trip-facts';
		}
		/**
		 * Widget Title.
		 */
		public function get_title() {
			return 'Trip Facts';
		}
		/**
		 * Widget Icon.
		 */
		public function get_icon() {
			return 'eicon-tags';
		}
		/**
		 * Widget Categories.
		 */
		public function get_categories() {
			return array( 'wp-travel-single' );
		}
		/**
		 * Settings for widget.
		 */
		public function register_controls()
		{
			$this->start_controls_section(
				'style_section_trip_facts',
				[
					'label' => __('Facts Styles', 'wt-widgets-elementor'),
					'tab'   => Controls_Manager::TAB_STYLE,
				]
			);

			$this->add_control(
				'trip_facts_bg_color',
				[
					'label'     => __('Background', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::COLOR,
					'selectors' => [
						'{{WRAPPER}} .tour-info-box' => 'background: {{VALUE}};',
					],
				]
			);

			$this->add_control(
				'trip_facts_label_color',
				[
					'label'     => __('Facts Label Color', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::COLOR,
					'selectors' => [
						'{{WRAPPER}} .tour-info-box .trip-facts-label strong, {{WRAPPER}} .tour-info-box .tour-info-item strong' => 'color: {{VALUE}};',
					],
				]
			);

			$this->add_control(
				'trip_facts_icon_color',
				[
					'label'     => __('Facts Icon Color', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::COLOR,
					'selectors' => [
						'{{WRAPPER}} .tour-info-box .trip-facts-label i, {{WRAPPER}} .tour-info-box .tour-info-item i' => 'color: {{VALUE}};',
					],
				]
			);

			$this->add_control(
				'trip_facts_text_color',
				[
					'label'     => __('Facts Color', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::COLOR,
					'selectors' => [
						'{{WRAPPER}} .tour-info-box .trip-facts-value, {{WRAPPER}} .tour-info-box .tour-info-item' => 'color: {{VALUE}};',
					],
				]
			);

			$this->add_control(
				'trip_facts_border_radius',
				array(
					'label'     => __( 'Border Radius', 'wt-widgets-elementor' ),
					'type'      => Controls_Manager::DIMENSIONS,
					'selectors' => array(
						'{{WRAPPER}} .tour-info-box' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}} !important;',
					),
				)
			);

			$this->add_group_control(
				\Elementor\Group_Control_Border::get_type(),
				[
					'name'     => 'trip_facts_border',
					'selector' => '{{WRAPPER}} .wtwe-book-button',
					'fields_options' => [
						'border' => [
							'selectors' => [
								'{{WRAPPER}} .tour-info-box' => 'border: {{VALUE}} !important;',
							],
						],
						'width' => [
							'selectors' => [
								'{{WRAPPER}} .tour-info-box' => 'border-width: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}} !important;',
							],
						],
						'color' => [
							'selectors' => [
								'{{WRAPPER}} .tour-info-box' => 'border-color: {{VALUE}} !important;',
							],
						],
						'style' => [
							'selectors' => [
								'{{WRAPPER}} .tour-info-box' => 'border-style: {{VALUE}} !important;',
							],
						],
					],
				]
			);

			// Padding
			$this->add_responsive_control(
				'trip_facts_padding',
				[
					'label'      => __('Padding', 'wt-widgets-elementor'),
					'type'       => Controls_Manager::DIMENSIONS,
					'size_units' => ['px', '%', 'em'],
					'selectors'  => [
						'{{WRAPPER}} .tour-info-box' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
					],
				]
			);

			$this->end_controls_section();
		}
		/**
		 * PHP Render For Widget.
		 */
		protected function render() {
			if ( \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
				return;
			}
			$settings = $this->get_settings_for_display();
			if ( ! empty( get_the_ID() ) && get_the_ID() > 0 && get_post_type( get_the_ID() ) == 'itineraries' ) {

				$trip_id        = get_the_ID();
				$trip_fact_data = WTWE_Helper::wtwe_get_wp_travel_elementor_trips_facts_content();
				$html           = ! empty( $trip_fact_data[ $trip_id ] ) ? ( $trip_fact_data[ $trip_id ] ) : '';
				echo wp_kses_post( $html ); // phpcs:ignore WordPress.Security.EscapeOutput
			} else {
				WTWE_Helper::wtwe_get_widget_notice( __( 'Only works on Trip page.', 'wt-widgets-elementor' ), 'info' );
			}
		}
		/**
		 * JS Render for widget.
		 */
		protected function content_template() {
			?>
			<div class="wtwe-trip-facts">
				<h5 class="wtwe-trip-facts"><?php echo esc_html__( 'Trip Facts', 'wt-widgets-elementor' ); ?></h5>
			</div>
			<div class="tour-info">
				<div class="tour-info-box clearfix">
					<div class="tour-info-column ">
						<span class="tour-info-item tour-info-type">
							<i class="fas fa-american-sign-language-interpreting" aria-hidden="true"></i>
							<strong><?php echo esc_html__( 'Fact 1', 'wt-widgets-elementor' ); ?></strong>:
							<?php echo esc_html__( 'Value', 'wt-widgets-elementor' ); ?> </span>
						<span class="tour-info-item tour-info-type">
							<i class="fas fa-bowling-ball" aria-hidden="true"></i>
							<strong><?php echo esc_html__( 'Fact 2', 'wt-widgets-elementor' ); ?></strong>:
							<?php echo esc_html__( 'Value', 'wt-widgets-elementor' ); ?> </span>
						<span class="tour-info-item tour-info-type">
							<i class="fas fa-asterisk" aria-hidden="true"></i>
							<strong><?php echo esc_html__( 'Fact n', 'wt-widgets-elementor' ); ?></strong>:
							<?php echo esc_html__( 'Value...', 'wt-widgets-elementor' ); ?> </span>
					</div>
				</div>
			</div>

			<?php
		}
	}
}
