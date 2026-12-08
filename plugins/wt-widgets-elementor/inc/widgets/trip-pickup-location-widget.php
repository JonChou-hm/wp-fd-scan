<?php

/**
 * Trip Pickup LOcation class.
 *
 * @category   Class
 * @package    WTWidgetsElementor
 * @author     WP Travel
 * @license    https://opensource.org/licenses/GPL-2.0 GPL-2.0-only
 * @since      1.0.0
 * php version 7.4
 */

namespace WTWE\Widgets\Single_Page_Trip_Pickup_Location;

use Elementor\Widget_Base;
use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;
use Elementor\Group_Control_Text_Stroke;
use Elementor\Group_Control_Text_Shadow;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Background;
use Elementor\Group_Control_Box_Shadow;

// Security Note: Blocks direct access to the plugin PHP files.
defined('ABSPATH') || exit;

/**
 * Trip Search widget class.
 *
 * @since 1.0.0
 */
if (! class_exists('WTWE_Trip_Pickup_Location')) {
	class WTWE_Trip_Pickup_Location extends Widget_Base
	{
		/**
		 * Class constructor.
		 *
		 * @param array $data Widget data.
		 * @param array $args Widget arguments.
		 */
		public function __construct($data = array(), $args = null)
		{
			parent::__construct($data, $args);

			add_action('elementor/frontend/after_enqueue_scripts', array($this, 'register_search_scripts'));
		}

		public function register_search_scripts()
		{
			$prefixed = defined(WP_DEBUG) ? '.min' : '';
			wp_register_style('trips-pickup-location-style', plugins_url('assets/css/trip-pickup-location.css', WTWE_PLUGIN_FILE), array(), WTWE_VERSION);
		}

		/**
		 * Retrieve the widget name.
		 *
		 * @since 1.0.0
		 *
		 * @access public
		 *
		 * @return string Widget name
		 */
		public function get_name()
		{
			return 'wp-travel-trip-pickup-location';
		}

		/**
		 * Retrieve the widget title.
		 *
		 * @since 1.0.0
		 *
		 * @access public
		 *
		 * @return string Widget title
		 */
		public function get_title()
		{
			return esc_html__('Pickup Location', 'wt-widgets-elementor');
		}

		/**
		 * Retrieve the widget icon.
		 *
		 * @since 1.0.0
		 *
		 * @access public
		 *
		 * @return string Widget icon
		 */
		public function get_icon()
		{
			return 'eicon-image-hotspot';
		}

		/**
		 * Retrieve the list of categories the widget belongs to.
		 *
		 * Used to determine where to display the widget in the editor.
		 *
		 * Note that currently Elementor supports only one category.
		 * When multiple categories passed, Elementor uses the first one.
		 *
		 * @since 1.0.0
		 *
		 * @access public
		 *
		 * @return array Widget categories.
		 */
		public function get_categories()
		{
			return array('wp-travel-single');
		}

		/**
		 * Enqueue the scripts that the widget depends on.
		 *
		 * @since 1.0.0
		 *
		 * @access public
		 *
		 * @return array dependency scripts.
		 */
		public function get_script_depends()
		{
			return array('jquery', 'trips-pickup-location-script');
		}

		public function get_style_depends()
		{
			return array('trips-pickup-location-style');
		}

		/**
		 * Get terms from taxonomy
		 *
		 * @since 1.0.0
		 *
		 * @access public
		 *
		 * @return array terms array
		 */
		public static function wtwe_handle_content_type($content_type)
		{
			$content = array();
			$terms   = get_terms(
				array(
					'taxonomy'   => $content_type,
					'hide_empty' => false,
				)
			);

			if (is_array($terms) && count($terms) > 0) {
				foreach ($terms as $key => $term) {
					$slug             = ! empty($term->slug) ? $term->slug : '';
					$content['']      = 'All';
					$content[$slug] = ! empty($term->name) ? $term->name : '';
				}
			}

			return $content;
		}


		/**
		 * Register the widget controls.
		 *
		 * Adds different input fields to allow the user to change and customize the widget settings.
		 *
		 * @since 1.0.0
		 *
		 * @access protected
		 */
		protected function _register_controls()
		{
			$this->start_controls_section(
				'general_content',
				array(
					'label' => esc_html__('General', 'wt-widgets-elementor'),
				)
			);

			$this->add_control(
				'trip_pickup_location_label',
				array(
					'label'   => esc_html__('Pickup Location Label', 'wt-widgets-elementor'),
					'type'    => Controls_Manager::TEXT,
					'default' => esc_html__('Pickup Locations', 'wt-widgets-elementor'),
				)
			);

			$this->end_controls_section();

			

			$this->start_controls_section(
				'pickup_location_style',
				array(
					'label' => esc_html__('Style Settings', 'wt-widgets-elementor'),
					'tab'   => Controls_Manager::TAB_STYLE,
				),
			);

			$this->add_group_control(
				Group_Control_Typography::get_type(),
				[
					'name'     => 'pickup_location_typography',
					'selector' => '{{WRAPPER}} #wp-travel-trip-pickup-location.wp-travel-trip-pickup-location-widget, {{WRAPPER}} #wp-travel-trip-pickup-location.wp-travel-trip-pickup-location-widget .pickup-location-label::after',
				]
			);


			$this->add_group_control(
				Group_Control_Text_Stroke::get_type(),
				array(
					'name'     => 'pickup_location_text_stroke',
					'selector' => '{{WRAPPER}} #wp-travel-trip-pickup-location.wp-travel-trip-pickup-location-widget, {{WRAPPER}} #wp-travel-trip-pickup-location.wp-travel-trip-pickup-location-widget .pickup-location-label::after',
				)
			);

			$this->add_group_control(
				Group_Control_Text_Shadow::get_type(),
				array(
					'name'     => 'pickup_location_text_shadow',
					'selector' => '{{WRAPPER}} #wp-travel-trip-pickup-location.wp-travel-trip-pickup-location-widget, {{WRAPPER}} #wp-travel-trip-pickup-location.wp-travel-trip-pickup-location-widget .pickup-location-label::after',
				)
			);

			$this->add_control(
				'pickup_location_label_color',
				array(
					'label'     => __( 'Label Text Color', 'wt-widgets-elementor' ),
					'type'      => Controls_Manager::COLOR,
					'selectors' => array(
						'{{WRAPPER}} #wp-travel-trip-pickup-location.wp-travel-trip-pickup-location-widget .pickup-location-label' => 'color: {{VALUE}} !important;',
					),
				)
			);

			$this->add_control(
				'pickup_location_bg_color',
				array(
					'label'     => __( 'Container Background Color', 'wt-widgets-elementor' ),
					'type'      => Controls_Manager::COLOR,
					'selectors' => array(
						'{{WRAPPER}} #wp-travel-trip-pickup-location.wp-travel-trip-pickup-location-widget .location-lists' => 'background: {{VALUE}} !important;',
					),
				)
			);

			$this->add_control(
				'pickup_location_text_color',
				array(
					'label'     => __( 'Countainer Text Color', 'wt-widgets-elementor' ),
					'type'      => Controls_Manager::COLOR,
					'selectors' => array(
						'{{WRAPPER}} #wp-travel-trip-pickup-location.wp-travel-trip-pickup-location-widget .location-lists li' => 'color: {{VALUE}} !important;',
					),
				)
			);

			$this->add_control(
				'pickup_location_border_radius',
				array(
					'label'      => esc_html__('Container Border Radius', 'wt-widgets-elementor'),
					'type'       => Controls_Manager::DIMENSIONS,
					'size_units' => array('px', '%'),
					'selectors'  => array(
						'{{WRAPPER}} #wp-travel-trip-pickup-location.wp-travel-trip-pickup-location-widget .location-lists' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}} !important;',
					),
				)
			);

			$this->add_group_control(
				Group_Control_Border::get_type(),
				array(
					'name'     => 'pickup_location_border',
					'selector' => '{{WRAPPER}} #wp-travel-trip-pickup-location.wp-travel-trip-pickup-location-widget .location-lists',
				)
			);

			$this->add_group_control(
				Group_Control_Box_Shadow::get_type(),
				array(
					'name'     => 'pickup_location_box_shadow',
					'selector' => '{{WRAPPER}} #wp-travel-trip-pickup-location.wp-travel-trip-pickup-location-widget .location-lists',
				)
			);
			
			$this->end_controls_section();

			
		}

		/**
		 * Render the widget output on the frontend.
		 *
		 * Written in PHP and used to generate the final HTML.
		 *
		 * @since 1.0.0
		 *
		 * @access protected
		 */
		protected function render()
		{
			$settings = $this->get_settings_for_display();

			$trip_id = get_the_ID();

			if($trip_id ){
				if( get_post_meta( $trip_id , 'wp_travel_trip_pickup_points', true ) ){
					?>
					<div id="wp-travel-trip-pickup-location" class="wp-travel-trip-pickup-location-widget">
				
						<span class="pickup-location-label">
							<?php echo esc_html($settings['trip_pickup_location_label']); ?>
						</span>
						<ul class="location-lists">
							<?php foreach( get_post_meta( $trip_id , 'wp_travel_trip_pickup_points', true ) as $location ): ?>
								<li class="location">
									<?php echo esc_html($location) ?>
								</li>
							<?php endforeach; ?>
						</ul>
					</div>
				<?php }
			}
		}

		/**
		 * Render the widget output in the editor.
		 *
		 * Written as a Backbone JavaScript template and used to generate the live preview.
		 *
		 * @since 1.0.0
		 *
		 * @access protected
		 */
		protected function content_template() {
			$pickupLocations = array( 'Location One', 'Location Two', 'Location Three', 'Location Four', 'Location Five' );
			?>
				<div id="wp-travel-trip-pickup-location" class="wp-travel-trip-pickup-location-widget">
				
					<span class="pickup-location-label">
						Pickup Location
					</span>
					<ul class="location-lists">
						<?php foreach( $pickupLocations as $location ): ?>
							<li class="location">
								<?php echo esc_html($location) ?>
							</li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php
		}
	}
}
