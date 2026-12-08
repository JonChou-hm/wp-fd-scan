<?php

/**
 * Trip Custom Content class.
 *
 * @category   Class
 * @package    WTWidgetsElementor
 * @author     WP Travel
 * @license    https://opensource.org/licenses/GPL-2.0 GPL-2.0-only
 * @since      1.0.0
 * php version 7.4
 */

namespace WTWE\Widgets\Single_Page_Trip_Custom_Content;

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
if (! class_exists('WTWE_Trip_Custom_Content')) {
	class WTWE_Trip_Custom_Content extends Widget_Base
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

			// add_action('elementor/frontend/after_enqueue_scripts', array($this, 'register_search_scripts'));
		}

		// public function register_search_scripts()
		// {
		// 	$prefixed = defined(WP_DEBUG) ? '.min' : '';
		// 	wp_register_style('trips-custom-content-style', plugins_url('assets/css/trip-custom-content.css', WTWE_PLUGIN_FILE), array(), WTWE_VERSION);
		// }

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
			return 'wp-travel-trip-custom-content';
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
			return esc_html__('Custom Content', 'wt-widgets-elementor');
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
			return 'eicon-text';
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

			$this->add_responsive_control(
				'trip_custom_content_number',
				array(
					'label'   => esc_html__('Select Content From', 'wt-widgets-elementor'),
					'type'    => Controls_Manager::SELECT,
					'default' => '',
					'options' => array(
						'1' => esc_html__('Custom Tab 1', 'wt-widgets-elementor'),
						'2' => esc_html__('Custom Tab 2', 'wt-widgets-elementor'),
						'3' => esc_html__('Custom Tab 3', 'wt-widgets-elementor'),
						'4' => esc_html__('Custom Tab 4', 'wt-widgets-elementor'),
						'5' => esc_html__('Custom Tab 4', 'wt-widgets-elementor'),
					),
				)
			);

			$this->end_controls_section();

			

			$this->start_controls_section(
				'trip_custom_content_style',
				array(
					'label' => esc_html__('Style Settings', 'wt-widgets-elementor'),
					'tab'   => Controls_Manager::TAB_STYLE,
				),
			);

			$this->add_group_control(
				Group_Control_Typography::get_type(),
				[
					'name'     => 'trip_custom_content_typography',
					'selector' => '{{WRAPPER}} #wptravel-widget-trip-custom-content',
				]
			);

			$this->add_control(
				'trip_custom_content_text_color',
				array(
					'label'     => __( 'Text Color', 'wt-widgets-elementor' ),
					'type'      => Controls_Manager::COLOR,
					'selectors' => array(
						'{{WRAPPER}} #wptravel-widget-trip-custom-content' => 'color: {{VALUE}} !important;',
					),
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

            $tab_custom_contents = get_post_meta( $trip_id, 'wp_travel_itinerary_custom_tab_cnt_' )[0];

            $custom_contents = array();
            foreach( $tab_custom_contents as $content ){
                $custom_contents[] = $content['content'];
            }
            
            if( get_the_id()  ){ 
                if( isset( $custom_contents[ (int)$settings['trip_custom_content_number'] -1 ] ) ){

            ?>
                <div id="wptravel-widget-trip-custom-content" class="wptravel-block-wrapper wptravel-widget-trip-custom-content">
                    <?php echo wp_kses_post( $custom_contents[ (int)$settings['trip_custom_content_number'] -1 ] ); ?>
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
			?>
				<div id="wptravel-widget-trip-custom-content" class="wptravel-block-wrapper wptravel-widget-trip-custom-content">
                   Lorem ipsum dolor sit amet, consectetur adipiscing elit, sed do eiusmod tempor incididunt ut labore et dolore magna aliqua. Ut enim ad minim veniam, quis nostrud exercitation ullamco laboris nisi ut aliquip ex ea commodo consequat. Duis aute irure dolor in reprehenderit in voluptate velit esse cillum dolore eu fugiat nulla pariatur. Excepteur sint occaecat cupidatat non proident, sunt in culpa qui officia deserunt mollit anim id est laborum.
                </div>
			<?php
		}
	}
}
