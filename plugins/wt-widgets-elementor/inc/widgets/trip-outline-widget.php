<?php

/**
 * This file use to fetch trip outline using id or global post
 */

namespace WTWE\Widgets\Single_Page_Trip_Outline;

/**
 * @uses elementor widget namespce
 */

use Elementor\Widget_Base;
use Elementor\Utils;
use Elementor\Controls_Manager;
use Elementor\Controls_Stack;
use WP_Travel_Itinerary;

// Security Note: Blocks direct access to the plugin PHP files.
defined('ABSPATH') || exit;

/**
 * create class for register widget
 */
if (! class_exists('WTWE_Trip_Outline')) {
	class WTWE_Trip_Outline extends Widget_Base
	{
		public function __construct($data = array(), $args = array())
		{
			parent::__construct($data, $args);
			add_action('elementor/frontend/after_enqueue_scripts', array($this, 'register_outline_styles'));
			wp_register_script('trips-outline-script', plugin_dir_url(WTWE_PLUGIN_FILE) . 'assets/js/trip-outline' .  '.js', array('jquery'), WTWE_VERSION, true);
		}
		// create widget name
		public function get_name()
		{
			return 'wp-travel-trip-outline';
		}
		// Create title of trip-outline widget name
		public function get_title()
		{
			return esc_html__('Trip Outline', 'wt-widgets-elementor');
		}
		// set icon
		public function get_icon()
		{
			return 'eicon-post-excerpt';
		}
		// set widget under the wp-travel category widgets
		public function get_categories()
		{
			return array('wp-travel-single');
		}
		public function register_outline_styles()
		{
			$prefixed = defined(WP_DEBUG) ? '.min' : '';
			wp_register_style('trips-outline-style', plugins_url('assets/css/trip-outline' . $prefixed . '.css', WTWE_PLUGIN_FILE), array(), WTWE_VERSION);
		}
		public function get_style_depends()
		{
			return array('trips-outline-style');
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
			return array('jquery', 'trips-outline-script');
		}

		// Register and setup control setting for trip outline
		public function _register_controls()
		{
			// register controller for trip_id



			$this->start_controls_section(
				'general_content',
				array(
					'label' => esc_html__('General', 'wt-widgets-elementor'),
					'tab'   => Controls_Manager::TAB_CONTENT,
				)
			);

			$this->add_responsive_control(
				'wtwe_trip_outline_design',
				array(
					'label'   => esc_html__('Design', 'wt-widgets-elementor'),
					'type'    => Controls_Manager::SELECT,
					'default' => 'design-1',
					'options' => array(
						'design-1' => esc_html__('Design 1', 'wt-widgets-elementor'),
						'design-2' => esc_html__('Design 2', 'wt-widgets-elementor'),
					),
				)
			);

			$this->add_responsive_control(
				'trips_type_layout',
				array(
					'label'     => esc_html__('Layout', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::SELECT,
					'default'   => 'grid',
					'options'   => array(
						'grid' => esc_html__('Grid', 'wt-widgets-elementor'),
					),
					'selectors' => array(
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper' => 'display:{{VALUE}}',
					),
					'condition' => array(
						'trips_type_layout' => 'no', // This condition will always be false, so the control will not show
					),
				)
			);

			$this->end_controls_section();




			/**
			 * start itinerary heading
			 */

			// register controller for itinerary heading section
			$this->start_controls_section(
				'itinerary_heading',
				array(
					'label' => esc_html__('Itinerary Heading', 'wt-widgets-elementor'),
					'tab'   => Controls_Manager::TAB_CONTENT,
				)
			);


			// itinerary heading enable disable
			$this->add_control(
				'enable_heading',
				array(
					'label'        => esc_html__('Enable Heading', 'wt-widgets-elementor'),
					'type'         => Controls_Manager::SWITCHER,
					'label_on'     => esc_html__('Show', 'wt-widgets-elementor'),
					'label_off'    => esc_html__('Hide', 'wt-widgets-elementor'),
					'return_value' => 'yes',
					'default'      => 'yes',
					'condition' => [
						'wtwe_trip_outline_design' => 'design-1',
					],
				)
			);

			$this->add_control(
				'enable_heading_design_two',
				array(
					'label'        => esc_html__('Enable Heading', 'wt-widgets-elementor'),
					'type'         => Controls_Manager::SWITCHER,
					'label_on'     => esc_html__('Show', 'wt-widgets-elementor'),
					'label_off'    => esc_html__('Hide', 'wt-widgets-elementor'),
					'return_value' => 'yes',
					'default'      => 'yes',
					'condition' => [
						'wtwe_trip_outline_design' => 'design-2',
					],
				)
			);
			// itinerary heading text
			$this->add_control(
				'heading_itinerary',
				array(
					'label'   => esc_html__('Heading', 'wt-widgets-elementor'),
					'type'    => Controls_Manager::TEXT,
					'default' => esc_html__('Itineraries', 'wt-widgets-elementor'),
					'condition' => [
						'wtwe_trip_outline_design' => 'design-1',
					],
				)
			);
			$this->add_control(
				'heading_itinerary_design_two',
				array(
					'label'   => esc_html__('Heading', 'wt-widgets-elementor'),
					'type'    => Controls_Manager::TEXT,
					'default' => esc_html__('Itineraries', 'wt-widgets-elementor'),
					'condition' => [
						'enable_heading_design_two' => 'yes',
						'wtwe_trip_outline_design' => 'design-2',
					],
				)
			);
			// itineary heading tag
			if (is_plugin_active('wp-travel-pro/wp-travel-pro.php')) {
				$this->add_control(
					'itinerary_tag',
					array(
						'label'   => esc_html__('Tag', 'wt-widgets-elementor'),
						'type'    => Controls_Manager::SELECT2,
						'options' => array(
							'h1' => esc_html__('H1', 'wt-widgets-elementor'),
							'h2' => esc_html__('H2', 'wt-widgets-elementor'),
							'h3' => esc_html__('H3', 'wt-widgets-elementor'),
							'h4' => esc_html__('H4', 'wt-widgets-elementor'),
							'h5' => esc_html__('H5', 'wt-widgets-elementor'),
							'h6' => esc_html__('H6', 'wt-widgets-elementor'),
						),
						'default' => 'h5',
						'condition' => [
						'enable_heading_design_two' => 'yes',
						'enable_heading' => 'yes',
					],
					)
				);
			} else {
				$this->add_control(
					'itinerary_tag',
					array(
						'label'     => esc_html__('Tag', 'wt-widgets-elementor'),
						'type'      => Controls_Manager::SELECT2,
						'options'   => array(
							'h5' => esc_html__('H5', 'wt-widgets-elementor'),
						),
						'default'   => 'h5',
						'condition' => array(
							'editor_view' => '0', // Specify the condition to hide the control in the editor
							'enable_heading_design_two' => 'yes',
							'wtwe_trip_outline_design' => 'design-2',
						),
					)
				);
			}
			$this->add_responsive_control(
				'itinerary_heading_alignment_design_two',
				[
					'label' => esc_html__('Text Alignment', 'wt-widgets-elementor'),
					'type' => \Elementor\Controls_Manager::CHOOSE,
					'options' => [
						'left' => [
							'title' => esc_html__('Left', 'wt-widgets-elementor'),
							'icon' => 'eicon-text-align-left',
						],
						'center' => [
							'title' => esc_html__('Center', 'wt-widgets-elementor'),
							'icon' => 'eicon-text-align-center',
						],
						'right' => [
							'title' => esc_html__('Right', 'wt-widgets-elementor'),
							'icon' => 'eicon-text-align-right',
						],
					],
					'selectors' => [
						'{{WRAPPER}} .wp-travel-itinerary-heading-design-two' => 'text-align: {{VALUE}};',
					],
					'condition' => [
						'wtwe_trip_outline_design' => 'design-2',
						'enable_heading_design_two' => 'yes',
					],
					'toggle' => true,
				]
			);

			$this->end_controls_section();
			// end itinerary heading section
			$this->start_controls_section(
				'outline_style',
				array(
					'label' => esc_html__('Itinerary Heading', 'wt-widgets-elementor'),
					'tab'   => Controls_Manager::TAB_STYLE,
				)
			);
			// Heading dimentional 
			$this->add_responsive_control(
				'itinerary_heading_text_margin',
				[
					'label' => esc_html__('Text Margin', 'wt-widgets-elementor'),
					'type' => \Elementor\Controls_Manager::DIMENSIONS,
					'size_units' => ['px', 'em', '%'],
					'selectors' => [
						'{{WRAPPER}} .wp-travel-itinerary-heading-design-two' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
					],
					'condition' => [
						'wtwe_trip_outline_design' => 'design-2',
					],
				]
			);

			// Add Padding Control
			$this->add_responsive_control(
				'itinerary_heading_text_padding',
				[
					'label' => esc_html__('Text Padding', 'wt-widgets-elementor'),
					'type' => \Elementor\Controls_Manager::DIMENSIONS,
					'size_units' => ['px', 'em', '%'], // Units for padding
					'selectors' => [
						'{{WRAPPER}} .wp-travel-itinerary-heading-design-two' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
					],
					'condition' => [
						'wtwe_trip_outline_design' => 'design-2',
					],
				]
			);

			// css color
			$this->add_control(
				'itinerary_heading_text_color',
				array(
					'label'     => esc_html__('Text Color', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::COLOR,
					'default'   => '#000000',
					'selectors' => array(
						'{{WRAPPER}} .wp-travel-itinerary-heading' => 'color: {{VALUE}}',
					),
					'condition' => [
						'wtwe_trip_outline_design' => 'design-1',
					],
				)
			);
			$this->add_control(
				'itinerary_heading_design_two_text_color',
				array(
					'label'     => esc_html__('Text Color', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::COLOR,
					'default'   => '#000000',
					'selectors' => array(
						'{{WRAPPER}} .wp-travel-itinerary-heading-design-two' => 'color: {{VALUE}}',
					),
					'condition' => [
						'wtwe_trip_outline_design' => 'design-2',
					],
				)
			);
			if (is_plugin_active('wp-travel-pro/wp-travel-pro.php')) {
				// css typography
				$this->add_group_control(
					\Elementor\Group_Control_Typography::get_type(),
					array(
						'name'     => 'content_typography',
						'label'    => 'Typography',
						'selector' => '{{WRAPPER}} .wp-travel-itinerary-heading',
						'condition' => [
							'wtwe_trip_outline_design' => 'design-1',
						],
					)
				);
				$this->add_group_control(
					\Elementor\Group_Control_Typography::get_type(),
					array(
						'name'     => 'content_typography_design_two',
						'label'    => 'Typography',
						'selector' => '{{WRAPPER}} .wp-travel-itinerary-heading-design-two',
						'condition' => [
							'wtwe_trip_outline_design' => 'design-2',
						],
					)
				);
				// css custom css filter
				$this->add_group_control(
					\Elementor\Group_Control_Css_Filter::get_type(),
					array(
						'name'     => 'custom_css_filters',
						'label'    => 'CSS',
						'selector' => '{{WRAPPER}} .wp-travel-itinerary-heading',
						'condition' => [
							'wtwe_trip_outline_design' => 'design-1',
						],
					)
				);
				$this->add_group_control(
					\Elementor\Group_Control_Css_Filter::get_type(),
					array(
						'name'     => 'custom_css_filters_design_two',
						'label'    => 'CSS',
						'selector' => '{{WRAPPER}} .wp-travel-itinerary-heading-design-two',
						'condition' => [
							'wtwe_trip_outline_design' => 'design-2',
						],
					)
				);
				// css text stroke
				$this->add_group_control(
					\Elementor\Group_Control_Text_Stroke::get_type(),
					array(
						'name'     => 'text_stroke',
						'selector' => '{{WRAPPER}} .wp-travel-itinerary-heading',
						'condition' => [
							'wtwe_trip_outline_design' => 'design-1',
						],
					)
				);
				$this->add_group_control(
					\Elementor\Group_Control_Text_Stroke::get_type(),
					array(
						'name'     => 'text_stroke_design_two',
						'selector' => '{{WRAPPER}} .wp-travel-itinerary-heading-design-two',
						'condition' => [
							'wtwe_trip_outline_design' => 'design-2',
						],
					)
				);
			}

			$this->end_controls_section();
			/**
			 * end itinrary heading
			 *
			 * start itinerary label section
			 */
			// register controller for itinerary label section
			$this->start_controls_section(
				'itinerary_label',
				array(
					'label' => esc_html__('Itinerary Label', 'wt-widgets-elementor'),
					'tab'   => Controls_Manager::TAB_CONTENT,
					'condition' => [
						'wtwe_trip_outline_design' => 'design-1',
					],
				)
			);
			// itinerary label enable disable
			$this->add_control(
				'enable_label',
				array(
					'label'        => esc_html__('Enable Label', 'wt-widgets-elementor'),
					'type'         => Controls_Manager::SWITCHER,
					'label_on'     => esc_html__('Show', 'wt-widgets-elementor'),
					'label_off'    => esc_html__('Hide', 'wt-widgets-elementor'),
					'return_value' => 'yes',
					'default'      => 'yes',
					'condition' => [
						'wtwe_trip_outline_design' => 'design-1',
					],
				)
			);
			// itineary label tag

			if (is_plugin_active('wp-travel-pro/wp-travel-pro.php')) {
				$this->add_control(
					'itinerary_label_tag',
					array(
						'label'   => esc_html__('Label Tag', 'wt-widgets-elementor'),
						'type'    => Controls_Manager::SELECT2,
						'options' => array(
							'h1' => esc_html__('H1', 'wt-widgets-elementor'),
							'h2' => esc_html__('H2', 'wt-widgets-elementor'),
							'h3' => esc_html__('H3', 'wt-widgets-elementor'),
							'h4' => esc_html__('H4', 'wt-widgets-elementor'),
							'h5' => esc_html__('H5', 'wt-widgets-elementor'),
							'h6' => esc_html__('H6', 'wt-widgets-elementor'),
						),
						'default' => 'h4',
					)
				);
			} else {
				$this->add_control(
					'itinerary_label_tag',
					array(
						'label'     => esc_html__('Label Tag', 'wt-widgets-elementor'),
						'type'      => Controls_Manager::SELECT2,
						'options'   => array(
							'h6' => esc_html__('H6', 'wt-widgets-elementor'),
						),
						'default'   => 'h5',
						'condition' => array(
							'editor_view' => '0', // Specify the condition to hide the control in the editor
						),
					)
				);
			}

			$this->end_controls_section();
			// end itinerary label section for content
			$this->start_controls_section(
				'itinerary_label_style',
				array(
					'label' => esc_html__('Itinerary Label', 'wt-widgets-elementor'),
					'tab'   => Controls_Manager::TAB_STYLE,
				)
			);

			// Label dimentional 
			$this->add_responsive_control(
				'itinerary_label_text_margin',
				[
					'label' => esc_html__('Text Margin', 'wt-widgets-elementor'),
					'type' => \Elementor\Controls_Manager::DIMENSIONS,
					'size_units' => ['px', 'em', '%'], // Units for margin
					'selectors' => [
						'{{WRAPPER}} #wptravel-block-trip-outline .second-design a.wp-travel-itinerary-label-design-two' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}} !important;',
					],
					'condition' => [
						'wtwe_trip_outline_design' => 'design-2',
					],
				]
			);

			// Add Padding Control
			$this->add_responsive_control(
				'itinerary_label_text_padding',
				[
					'label' => esc_html__('Text Padding', 'wt-widgets-elementor'),
					'type' => \Elementor\Controls_Manager::DIMENSIONS,
					'size_units' => ['px', 'em', '%'], // Units for padding
					'selectors' => [
						'{{WRAPPER}} #wptravel-block-trip-outline .second-design a.wp-travel-itinerary-label-design-two' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}} !important;',
					],
					'condition' => [
						'wtwe_trip_outline_design' => 'design-2',
					],
				]
			);
			// css color
			$this->add_control(
				'itinerary_label_text_color',
				array(
					'label'     => esc_html__('Text Color', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::COLOR,
					'default'   => '#000000',
					'selectors' => array(
						'{{WRAPPER}} .wp-travel-itinerary-label' => 'color: {{VALUE}}',
					),
					'condition' => [
						'wtwe_trip_outline_design' => 'design-1',
					],
				)
			);
			$this->add_control(
				'itinerary_label_text_color_design_two',
				array(
					'label'     => esc_html__('Text Color', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::COLOR,
					'default'   => '#000000',
					'selectors' => array(
						'{{WRAPPER}} .wp-travel-itinerary-label-design-two' => 'color: {{VALUE}}',
					),
					'condition' => [
						'wtwe_trip_outline_design' => 'design-2',
					],
				)
			);
			$this->add_control(
				'itinerary_label_text_hover_color_design_two',
				array(
					'label'     => esc_html__('Text Hover Color', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::COLOR,
					'selectors' => array(
						'{{WRAPPER}} .wp-travel-itinerary-label-design-two:hover' => 'color: {{VALUE}} !important',
					),
					'condition' => [
						'wtwe_trip_outline_design' => 'design-2',
					],
				)
			);

			if (is_plugin_active('wp-travel-pro/wp-travel-pro.php')) {
				// css typography
				$this->add_group_control(
					\Elementor\Group_Control_Typography::get_type(),
					array(
						'name'     => 'label_typography',
						'label'    => 'Typography',
						'selector' => '{{WRAPPER}} .wp-travel-itinerary-label',
						'condition' => [
							'wtwe_trip_outline_design' => 'design-1',
						],
					)
				);
				$this->add_group_control(
					\Elementor\Group_Control_Typography::get_type(),
					array(
						'name'     => 'label_typography_design_two',
						'label'    => 'Typography',
						'selector' => '{{WRAPPER}} #faq .wp-travel-itinerary-label-design-two',
						'condition' => [
							'wtwe_trip_outline_design' => 'design-2',
						],
					)
				);
				// css custom css filter
				$this->add_group_control(
					\Elementor\Group_Control_Css_Filter::get_type(),
					array(
						'name'     => 'itinerary_label_css_filters',
						'label'    => 'CSS',
						'selector' => '{{WRAPPER}} .wp-travel-itinerary-label',
						'condition' => [
							'wtwe_trip_outline_design' => 'design-1',
						],
					)
				);
				$this->add_group_control(
					\Elementor\Group_Control_Css_Filter::get_type(),
					array(
						'name'     => 'itinerary_label_css_filters_design_two',
						'label'    => 'CSS',
						'selector' => '{{WRAPPER}} .wp-travel-itinerary-label-design-two',
						'condition' => [
							'wtwe_trip_outline_design' => 'design-2',
						],
					)
				);
				// css text stroke
				$this->add_group_control(
					\Elementor\Group_Control_Text_Stroke::get_type(),
					array(
						'name'     => 'itinerary_label_text_stroke',
						'selector' => '{{WRAPPER}} .wp-travel-itinerary-label',
						'condition' => [
							'wtwe_trip_outline_design' => 'design-1',
						],
					)
				);
				$this->add_group_control(
					\Elementor\Group_Control_Text_Stroke::get_type(),
					array(
						'name'     => 'itinerary_label_text_stroke_design_two',
						'selector' => '{{WRAPPER}} .wp-travel-itinerary-label-design-two',
						'condition' => [
							'wtwe_trip_outline_design' => 'design-2',
						],
					)
				);
			}

			$this->end_controls_section();
			/**
			 * end itinerary label section
			 *
			 * start itinerary date section
			 */
			// register controller for itinerary date section
			$this->start_controls_section(
				'itinerary_date',
				array(
					'label' => esc_html__('Itinerary Date', 'wt-widgets-elementor'),
					'tab'   => Controls_Manager::TAB_CONTENT,
				)
			);
			// itinerary date enable disable
			$this->add_control(
				'enable_date',
				array(
					'label'        => esc_html__('Enable Date', 'wt-widgets-elementor'),
					'type'         => Controls_Manager::SWITCHER,
					'label_on'     => esc_html__('Show', 'wt-widgets-elementor'),
					'label_off'    => esc_html__('Hide', 'wt-widgets-elementor'),
					'return_value' => 'yes',
					'default'      => 'yes',
				)
			);
			// itineary date tag
			if (is_plugin_active('wp-travel-pro/wp-travel-pro.php')) {
				$this->add_control(
					'itinerary_date_tag',
					array(
						'label'   => esc_html__('Date Tag', 'wt-widgets-elementor'),
						'type'    => Controls_Manager::SELECT2,
						'options' => array(
							'h1' => esc_html__('H1', 'wt-widgets-elementor'),
							'h2' => esc_html__('H2', 'wt-widgets-elementor'),
							'h3' => esc_html__('H3', 'wt-widgets-elementor'),
							'h4' => esc_html__('H4', 'wt-widgets-elementor'),
							'h5' => esc_html__('H5', 'wt-widgets-elementor'),
							'h6' => esc_html__('H6', 'wt-widgets-elementor'),
						),
						'default' => 'h3',
						'condition' => [
						'enable_date' => 'yes',
					],
					)
				);
			} else {
				$this->add_control(
					'itinerary_date_tag',
					array(
						'label'     => esc_html__('Date Tag', 'wt-widgets-elementor'),
						'type'      => Controls_Manager::SELECT2,
						'options'   => array(
							'h5' => esc_html__('H5', 'wt-widgets-elementor'),

						),
						'default'   => 'h5',
						'condition' => array(
							'editor_view' => '0', // Specify the condition to hide the control in the editor
							'enable_date' => 'yes',
						),
					)
				);
			}

			$this->end_controls_section();
			// end itinerary date section for content
			$this->start_controls_section(
				'itinerary_date_style',
				array(
					'label' => esc_html__('Itinerary Date', 'wt-widgets-elementor'),
					'tab'   => Controls_Manager::TAB_STYLE,
				)
			);
			// date dimentional 
			$this->add_responsive_control(
				'itinerary_date_text_margin',
				[
					'label' => esc_html__('Text Margin', 'wt-widgets-elementor'),
					'type' => \Elementor\Controls_Manager::DIMENSIONS,
					'size_units' => ['px', 'em', '%'], // Units for margin
					'selectors' => [
						'{{WRAPPER}} #wptravel-block-trip-outline .second-design .wp-travel-itinerary-date-design-two' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}} !important;',
					],
					'condition' => [
						'wtwe_trip_outline_design' => 'design-2',
					],
				]
			);

			// Add Padding Control
			$this->add_responsive_control(
				'itinerary_date_text_padding',
				[
					'label' => esc_html__('Text Padding', 'wt-widgets-elementor'),
					'type' => \Elementor\Controls_Manager::DIMENSIONS,
					'size_units' => ['px', 'em', '%'], // Units for padding
					'selectors' => [
						'{{WRAPPER}} #wptravel-block-trip-outline .second-design .wp-travel-itinerary-date-design-two' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}} !important;',
					],
					'condition' => [
						'wtwe_trip_outline_design' => 'design-2',
					],
				]
			);

			// css color
			$this->add_control(
				'itinerary_date_text_color',
				array(
					'label'     => esc_html__('Text Color', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::COLOR,
					'default'   => '#000000',
					'selectors' => array(
						'{{WRAPPER}} .wp-travel-itinerary-date' => 'color: {{VALUE}}',
					),
					'condition' => [
						'wtwe_trip_outline_design' => 'design-1',
					],
				)
			);
			$this->add_control(
				'itinerary_date_text_color_design_two',
				array(
					'label'     => esc_html__('Text Color', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::COLOR,
					'default'   => '#000000',
					'selectors' => array(
						'{{WRAPPER}} .wp-travel-itinerary-date-design-two' => 'color: {{VALUE}}',
					),
					'condition' => [
						'wtwe_trip_outline_design' => 'design-2',
					],
				)
			);
			if (is_plugin_active('wp-travel-pro/wp-travel-pro.php')) {
				// css typography
				$this->add_group_control(
					\Elementor\Group_Control_Typography::get_type(),
					array(
						'name'     => 'date_typography',
						'label'    => 'Typography',
						'selector' => '{{WRAPPER}} .wp-travel-itinerary-date',
						'condition' => [
							'wtwe_trip_outline_design' => 'design-1',
						],
					)
				);
				$this->add_group_control(
					\Elementor\Group_Control_Typography::get_type(),
					array(
						'name'     => 'date_typography_design_two',
						'label'    => 'Typography',
						'selector' => '{{WRAPPER}} .wp-travel-itinerary-date-design-two',
						'condition' => [
							'wtwe_trip_outline_design' => 'design-2',
						],
					)
				);
				// css custom css filter
				$this->add_group_control(
					\Elementor\Group_Control_Css_Filter::get_type(),
					array(
						'name'     => 'itinerary_date_css_filters',
						'label'    => 'CSS',
						'selector' => '{{WRAPPER}} .wp-travel-itinerary-date',
						'condition' => [
							'wtwe_trip_outline_design' => 'design-1',
						],
					)
				);
				$this->add_group_control(
					\Elementor\Group_Control_Css_Filter::get_type(),
					array(
						'name'     => 'itinerary_date_css_filters_design_two',
						'label'    => 'CSS',
						'selector' => '{{WRAPPER}} .wp-travel-itinerary-date-design-two',
						'condition' => [
							'wtwe_trip_outline_design' => 'design-2',
						],
					)
				);
				// css text stroke
				$this->add_group_control(
					\Elementor\Group_Control_Text_Stroke::get_type(),
					array(
						'name'     => 'itinerary_date_text_stroke',
						'selector' => '{{WRAPPER}} .wp-travel-itinerary-date',
						'condition' => [
							'wtwe_trip_outline_design' => 'design-1',
						],
					)
				);
				$this->add_group_control(
					\Elementor\Group_Control_Text_Stroke::get_type(),
					array(
						'name'     => 'itinerary_date_text_stroke_design_two',
						'selector' => '{{WRAPPER}} .wp-travel-itinerary-date-design-two',
						'condition' => [
							'wtwe_trip_outline_design' => 'design-2',
						],
					)
				);
			}

			$this->end_controls_section();
			/**
			 * end itinerary date section
			 *
			 * start itinerary time section
			 */
			// register controller for itinerary date section
			$this->start_controls_section(
				'itinerary_time',
				array(
					'label' => esc_html__('Itinerary Time', 'wt-widgets-elementor'),
					'tab'   => Controls_Manager::TAB_CONTENT,
				)
			);
			// itinerary time enable disable
			$this->add_control(
				'enable_time',
				array(
					'label'        => esc_html__('Enable Time', 'wt-widgets-elementor'),
					'type'         => Controls_Manager::SWITCHER,
					'label_on'     => esc_html__('Show', 'wt-widgets-elementor'),
					'label_off'    => esc_html__('Hide', 'wt-widgets-elementor'),
					'return_value' => 'yes',
					'default'      => 'yes',
					'condition' => [
						'wtwe_trip_outline_design' => 'design-1',
					],
				)
			);
			$this->add_control(
				'enable_time_design_two',
				array(
					'label'        => esc_html__('Enable Time', 'wt-widgets-elementor'),
					'type'         => Controls_Manager::SWITCHER,
					'label_on'     => esc_html__('Show', 'wt-widgets-elementor'),
					'label_off'    => esc_html__('Hide', 'wt-widgets-elementor'),
					'return_value' => 'yes',
					'default'      => 'yes',
					'condition' => [
						'wtwe_trip_outline_design' => 'design-2',
					],
				)
			);
			// itineary time tag
			if (is_plugin_active('wp-travel-pro/wp-travel-pro.php')) {
				$this->add_control(
					'itinerary_time_tag',
					array(
						'label'   => esc_html__('Time Tag', 'wt-widgets-elementor'),
						'type'    => Controls_Manager::SELECT2,
						'options' => array(
							'h1' => esc_html__('H1', 'wt-widgets-elementor'),
							'h2' => esc_html__('H2', 'wt-widgets-elementor'),
							'h3' => esc_html__('H3', 'wt-widgets-elementor'),
							'h4' => esc_html__('H4', 'wt-widgets-elementor'),
							'h5' => esc_html__('H5', 'wt-widgets-elementor'),
							'h6' => esc_html__('H6', 'wt-widgets-elementor'),
						),
						'default' => 'h3',
						'condition' => [
						'enable_time_design_two' => 'yes',
						'wtwe_trip_outline_design' => array('design-1','design-2'),
					],
					)
				);
			} else {
				$this->add_control(
					'itinerary_time_tag',
					array(
						'label'     => esc_html__('Time Tag', 'wt-widgets-elementor'),
						'type'      => Controls_Manager::SELECT2,
						'options'   => array(
							'h5' => esc_html__('H5', 'wt-widgets-elementor'),

						),
						'default'   => 'h5',
						'condition' => array(
							'editor_view' => '0', // Specify the condition to hide the control in the editor
						),
					)
				);
			}

			$this->end_controls_section();
			// end itinerary time section for content
			$this->start_controls_section(
				'itinerary_time_style',
				array(
					'label' => esc_html__('Itinerary Time', 'wt-widgets-elementor'),
					'tab'   => Controls_Manager::TAB_STYLE,
				)
			);
			// time dimentional 
			$this->add_responsive_control(
				'itinerary_time_text_margin',
				[
					'label' => esc_html__('Text Margin', 'wt-widgets-elementor'),
					'type' => \Elementor\Controls_Manager::DIMENSIONS,
					'size_units' => ['px', 'em', '%'], // Units for margin
					'selectors' => [
						'{{WRAPPER}} #wptravel-block-trip-outline .second-design .wp-travel-itinerary-time-design-two' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}} !important;',
					],
					'condition' => [
						'wtwe_trip_outline_design' => 'design-2',
					],
				]
			);

			// Add Padding Control
			$this->add_responsive_control(
				'itinerary_time_text_padding',
				[
					'label' => esc_html__('Text Padding', 'wt-widgets-elementor'),
					'type' => \Elementor\Controls_Manager::DIMENSIONS,
					'size_units' => ['px', 'em', '%'], // Units for padding
					'selectors' => [
						'{{WRAPPER}} #wptravel-block-trip-outline .second-design .wp-travel-itinerary-time-design-two' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}} !important;',
					],
					'condition' => [
						'wtwe_trip_outline_design' => 'design-2',
					],
				]
			);
			// css color
			$this->add_control(
				'itinerary_time_text_color',
				array(
					'label'     => esc_html__('Text Color', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::COLOR,
					'default'   => '#000000',
					'selectors' => array(
						'{{WRAPPER}} .wp-travel-itinerary-time' => 'color: {{VALUE}}',
					),
					'condition' => [
						'wtwe_trip_outline_design' => 'design-1',
					],
				)
			);
			$this->add_control(
				'itinerary_time_text_color_design_two',
				array(
					'label'     => esc_html__('Text Color', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::COLOR,
					'default'   => '#000000',
					'selectors' => array(
						'{{WRAPPER}} .wp-travel-itinerary-time-design-two' => 'color: {{VALUE}}',
					),
					'condition' => [
						'wtwe_trip_outline_design' => 'design-2',
					],
				)
			);
			if (is_plugin_active('wp-travel-pro/wp-travel-pro.php')) {
				// css typography
				$this->add_group_control(
					\Elementor\Group_Control_Typography::get_type(),
					array(
						'name'     => 'time_typography',
						'label'    => 'Typography',
						'selector' => '{{WRAPPER}} .wp-travel-itinerary-time',
						'condition' => [
							'wtwe_trip_outline_design' => 'design-1',
						],
					)
				);
				$this->add_group_control(
					\Elementor\Group_Control_Typography::get_type(),
					array(
						'name'     => 'time_typography_design_two',
						'label'    => 'Typography',
						'selector' => '{{WRAPPER}} .wp-travel-itinerary-time-design-two',
						'condition' => [
							'wtwe_trip_outline_design' => 'design-2',
						],
					)
				);
				// css custom css filter
				$this->add_group_control(
					\Elementor\Group_Control_Css_Filter::get_type(),
					array(
						'name'     => 'itinerary_time_css_filters',
						'label'    => 'CSS',
						'selector' => '{{WRAPPER}} .wp-travel-itinerary-time',
						'condition' => [
							'wtwe_trip_outline_design' => 'design-1',
						],
					)
				);
				$this->add_group_control(
					\Elementor\Group_Control_Css_Filter::get_type(),
					array(
						'name'     => 'itinerary_time_css_filters_design_two',
						'label'    => 'CSS',
						'selector' => '{{WRAPPER}} .wp-travel-itinerary-time-design-two',
						'condition' => [
							'wtwe_trip_outline_design' => 'design-2',
						],
					)
				);
				// css text stroke
				$this->add_group_control(
					\Elementor\Group_Control_Text_Stroke::get_type(),
					array(
						'name'     => 'itinerary_time_text_stroke',
						'selector' => '{{WRAPPER}} .wp-travel-itinerary-time',
						'condition' => [
							'wtwe_trip_outline_design' => 'design-1',
						],
					)
				);
				$this->add_group_control(
					\Elementor\Group_Control_Text_Stroke::get_type(),
					array(
						'name'     => 'itinerary_time_text_stroke_design_two',
						'selector' => '{{WRAPPER}} .wp-travel-itinerary-time-design-two',
						'condition' => [
							'wtwe_trip_outline_design' => 'design-2',
						],
					)
				);
			}

			$this->end_controls_section();
			/**
			 * end itinerary time section
			 *
			 * start itierary title section
			 */
			// register controller for itinerary title section
			$this->start_controls_section(
				'itinerary_title',
				array(
					'label' => esc_html__('Itinerary Title', 'wt-widgets-elementor'),
					'tab'   => Controls_Manager::TAB_CONTENT,
					'condition' => [
						'wtwe_trip_outline_design' => 'design-1',
					],
				)
			);
			// itinerary title enable disable
			$this->add_control(
				'enable_title',
				array(
					'label'        => esc_html__('Enable Title', 'wt-widgets-elementor'),
					'type'         => Controls_Manager::SWITCHER,
					'label_on'     => esc_html__('Show', 'wt-widgets-elementor'),
					'label_off'    => esc_html__('Hide', 'wt-widgets-elementor'),
					'return_value' => 'yes',
					'default'      => 'yes',
				)
			);
			// itineary title tag
			if (is_plugin_active('wp-travel-pro/wp-travel-pro.php')) {
				$this->add_control(
					'itinerary_title_tag',
					array(
						'label'   => esc_html__('Title Tag', 'wt-widgets-elementor'),
						'type'    => Controls_Manager::SELECT2,
						'options' => array(
							'h1' => esc_html__('H1', 'wt-widgets-elementor'),
							'h2' => esc_html__('H2', 'wt-widgets-elementor'),
							'h3' => esc_html__('H3', 'wt-widgets-elementor'),
							'h4' => esc_html__('H4', 'wt-widgets-elementor'),
							'h5' => esc_html__('H5', 'wt-widgets-elementor'),
							'h6' => esc_html__('H6', 'wt-widgets-elementor'),
						),
						'default' => 'h3',
					)
				);
			} else {

				$this->add_control(
					'itinerary_title_tag',
					array(
						'label'     => esc_html__('Title Tag', 'wt-widgets-elementor'),
						'type'      => Controls_Manager::SELECT2,
						'options'   => array(
							'h5' => esc_html__('H5', 'wt-widgets-elementor'),
						),
						'default'   => 'h5',
						'condition' => array(
							'editor_view' => '0', // Specify the condition to hide the control in the editor
						),
					)
				);
			}

			$this->end_controls_section();
			// end itinerary title section for content
			$this->start_controls_section(
				'itinerary_title_style',
				array(
					'label' => esc_html__('Itinerary Title', 'wt-widgets-elementor'),
					'tab'   => Controls_Manager::TAB_STYLE,
					'condition' => [
						'wtwe_trip_outline_design' => 'design-1',
					],
				)
			);
			// css color
			$this->add_control(
				'itinerary_title_text_color',
				array(
					'label'     => esc_html__('Text Color', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::COLOR,
					'default'   => '#000000',
					'selectors' => array(
						'{{WRAPPER}} .wp-travel-itinerary-title' => 'color: {{VALUE}}',
					),
				)
			);
			if (is_plugin_active('wp-travel-pro/wp-travel-pro.php')) {
				// css typography
				$this->add_group_control(
					\Elementor\Group_Control_Typography::get_type(),
					array(
						'name'     => 'title_typography',
						'label'    => 'Typography',
						'selector' => '{{WRAPPER}} .wp-travel-itinerary-title',
					)
				);
				// css custom css filter
				$this->add_group_control(
					\Elementor\Group_Control_Css_Filter::get_type(),
					array(
						'name'     => 'itinerary_title_css_filters',
						'label'    => 'CSS',
						'selector' => '{{WRAPPER}} .wp-travel-itinerary-title',
					)
				);
				// css text stroke
				$this->add_group_control(
					\Elementor\Group_Control_Text_Stroke::get_type(),
					array(
						'name'     => 'itinerary_title_text_stroke',
						'selector' => '{{WRAPPER}} .wp-travel-itinerary-title',
					)
				);
			}

			$this->end_controls_section();
			/**
			 * end itinerary title section
			 *
			 * start itinerary description section
			 */
			$this->start_controls_section(
				'itinerary_desc',
				array(
					'label' => esc_html__('Itinerary Description', 'wt-widgets-elementor'),
					'tab'   => Controls_Manager::TAB_CONTENT,
				)
			);
			// itinerary desc enable disable
			$this->add_control(
				'enable_desc',
				array(
					'label'        => esc_html__('Enable Description', 'wt-widgets-elementor'),
					'type'         => Controls_Manager::SWITCHER,
					'label_on'     => esc_html__('Show', 'wt-widgets-elementor'),
					'label_off'    => esc_html__('Hide', 'wt-widgets-elementor'),
					'return_value' => 'yes',
					'default'      => 'yes',
					'condition' => [
						'wtwe_trip_outline_design' => 'design-1',
					],
				)
			);
			$this->add_control(
				'enable_desc_design_two',
				array(
					'label'        => esc_html__('Enable Description', 'wt-widgets-elementor'),
					'type'         => Controls_Manager::SWITCHER,
					'label_on'     => esc_html__('Show', 'wt-widgets-elementor'),
					'label_off'    => esc_html__('Hide', 'wt-widgets-elementor'),
					'return_value' => 'yes',
					'default'      => 'yes',
					'condition' => [
						'wtwe_trip_outline_design' => 'design-2',
					],
				)
			);

			$this->end_controls_section();
			// end itinerary desc section for content
			$this->start_controls_section(
				'itinerary_desc_style',
				array(
					'label' => esc_html__('Itinerary Description', 'wt-widgets-elementor'),
					'tab'   => Controls_Manager::TAB_STYLE,
				)
			);
			// description dimentional 
			$this->add_responsive_control(
				'itinerary_description_text_margin',
				[
					'label' => esc_html__('Text Margin', 'wt-widgets-elementor'),
					'type' => \Elementor\Controls_Manager::DIMENSIONS,
					'size_units' => ['px', 'em', '%'], // Units for margin
					'selectors' => [
						'{{WRAPPER}} #wptravel-block-trip-outline .second-design .wtwe-itinerary-description' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}} !important;',
					],
					'condition' => [
						'wtwe_trip_outline_design' => 'design-2',
					],
				]
			);

			// Add Padding Control
			$this->add_responsive_control(
				'itinerary_description_text_padding',
				[
					'label' => esc_html__('Text Padding', 'wt-widgets-elementor'),
					'type' => \Elementor\Controls_Manager::DIMENSIONS,
					'size_units' => ['px', 'em', '%'], // Units for padding
					'selectors' => [
						'{{WRAPPER}} #wptravel-block-trip-outline .second-design .wtwe-itinerary-description' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}} !important;',
					],
					'condition' => [
						'wtwe_trip_outline_design' => 'design-2',
					],
				]
			);
			// css color
			$this->add_control(
				'itinerary_desc_text_color',
				array(
					'label'     => esc_html__('Text Color', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::COLOR,
					'default'   => '#000000',
					'selectors' => array(
						'{{WRAPPER}} .wp-travel-itinerary-desc' => 'color: {{VALUE}}',
					),
					'condition' => [
						'wtwe_trip_outline_design' => 'design-1',
					],
				)
			);
			$this->add_control(
				'itinerary_desc_text_color_design_two',
				array(
					'label'     => esc_html__('Text Color', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::COLOR,
					'default'   => '#777',
					'selectors' => array(
						'{{WRAPPER}} .wtwe-itinerary-description p' => 'color: {{VALUE}}',
					),
					'condition' => [
						'wtwe_trip_outline_design' => 'design-2',
					],
				)
			);
			if (is_plugin_active('wp-travel-pro/wp-travel-pro.php')) {
				// css typography
				$this->add_group_control(
					\Elementor\Group_Control_Typography::get_type(),
					array(
						'name'     => 'desc_typography',
						'label'    => 'Typography',
						'selector' => '{{WRAPPER}} .wp-travel-itinerary-desc',
						'condition' => [
							'wtwe_trip_outline_design' => 'design-1',
						],
					)
				);
				$this->add_group_control(
					\Elementor\Group_Control_Typography::get_type(),
					array(
						'name'     => 'desc_typography_design_two',
						'label'    => 'Typography',
						'selector' => '{{WRAPPER}} .wtwe-itinerary-description p',
						'condition' => [
							'wtwe_trip_outline_design' => 'design-2',
						],
					)
				);
				// css custom css filter
				$this->add_group_control(
					\Elementor\Group_Control_Css_Filter::get_type(),
					array(
						'name'     => 'itinerary_desc_css_filters',
						'label'    => 'CSS',
						'selector' => '{{WRAPPER}} .wp-travel-itinerary-desc',
						'condition' => [
							'wtwe_trip_outline_design' => 'design-1',
						],
					)
				);
				$this->add_group_control(
					\Elementor\Group_Control_Css_Filter::get_type(),
					array(
						'name'     => 'itinerary_desc_css_filters_design_two',
						'label'    => 'CSS',
						'selector' => '{{WRAPPER}} .wtwe-itinerary-description p',
						'condition' => [
							'wtwe_trip_outline_design' => 'design-2',
						],
					)
				);
				// css text stroke
				$this->add_group_control(
					\Elementor\Group_Control_Text_Stroke::get_type(),
					array(
						'name'     => 'itinerary_desc_text_stroke',
						'selector' => '{{WRAPPER}} .wp-travel-itinerary-desc',
						'condition' => [
							'wtwe_trip_outline_design' => 'design-1',
						],
					)
				);
				$this->add_group_control(
					\Elementor\Group_Control_Text_Stroke::get_type(),
					array(
						'name'     => 'itinerary_desc_text_stroke_design_two',
						'selector' => '{{WRAPPER}} .wtwe-itinerary-description p',
						'condition' => [
							'wtwe_trip_outline_design' => 'design-2',
						],
					)
				);
			}

			$this->end_controls_section();

			/*
			 * start itinerary Image section
			 */
			$this->start_controls_section(
				'itinerary_image_design_two',
				array(
					'label' => esc_html__('Itinerary Image', 'wt-widgets-elementor'),
					'tab'   => Controls_Manager::TAB_CONTENT,
					'condition' => [
						'wtwe_trip_outline_design' => 'design-2',
					],
				)
			);
			// itinerary image enable disable
			$this->add_control(
				'enable_image_design_two',
				array(
					'label'        => esc_html__('Enable Image', 'wt-widgets-elementor'),
					'type'         => Controls_Manager::SWITCHER,
					'label_on'     => esc_html__('Show', 'wt-widgets-elementor'),
					'label_off'    => esc_html__('Hide', 'wt-widgets-elementor'),
					'return_value' => 'yes',
					'default'      => 'yes',
					'condition' => [
						'wtwe_trip_outline_design' => 'design-2',
					],
				)
			);
			$this->end_controls_section();

			// icon
			$this->start_controls_section(
				'trip_timeline_icon_selection',
				[
					'label' => esc_html__('Trip Timeline Icons', 'wt-widgets-elementor'),
					'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
					'condition' => [
						'wtwe_trip_outline_design' => 'design-2',
					],
				]
			);

			$this->add_control(
				'trip_icon',
				[
					'label' => esc_html__('Choose Initial Icon', 'wt-widgets-elementor'),
					'type'  => \Elementor\Controls_Manager::ICONS,
					'default' => [
						'value' => 'fas fa-map-marker-alt', // Default icon
						'library' => 'fa-solid',
					],
					'condition' => [
						'wtwe_trip_outline_design' => 'design-2',
					],
				]
			);

			$this->add_control(
				'end_trip_icon',
				[
					'label' => esc_html__('Choose Ending Icon', 'wt-widgets-elementor'),
					'type'  => \Elementor\Controls_Manager::ICONS,
					'default' => [
						'value' => 'fas fa-map-marker-alt', // Default icon
						'library' => 'fa-solid',
					],
					'condition' => [
						'wtwe_trip_outline_design' => 'design-2',
					],
				]
			);

			$this->add_control(
				'itinerary_trip_icons_text_color_design_two',
				array(
					'label'     => esc_html__('Trip Icons Background Color', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::COLOR,
					'default'   => '#000000',
					'selectors' => array(
						'{{WRAPPER}} .second-design .panel-default i.custom-trip-icon' => 'background-color: {{VALUE}} !important',
						'{{WRAPPER}} .second-design .panel-default:not(:last-child):before' => 'background-color: {{VALUE}} !important',
						'{{WRAPPER}} .second-design .wp-travel-itinerary-label-design-two .collapse-icon' => 'color: {{VALUE}} !important',
					),
					'condition' => [
						'wtwe_trip_outline_design' => 'design-2',
					],
				)
			);

			$this->end_controls_section();

			// itinerary image style
			$this->start_controls_section(
				'itinerary_image_size',
				[
					'label' => esc_html__('Itinerary Image', 'wt-widgets-elementor'),
					'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
					'condition' => [
						'wtwe_trip_outline_design' => 'design-2',
					],
				]
			);

			$this->add_control(
				'itinerary_image_quality',
				[
					'label' => esc_html__('Image Size', 'wt-widgets-elementor'),
					'type' => \Elementor\Controls_Manager::SELECT,
					'default' => 'full',
					'options' => [
						'full' => esc_html__('Full', 'wt-widgets-elementor'),
						'medium' => esc_html__('Medium', 'wt-widgets-elementor'),
						'large' => esc_html__('Large', 'wt-widgets-elementor'),
						'thumbnail' => esc_html__('Thumbnail', 'wt-widgets-elementor'),
					],
					'description' => esc_html__('Choose the size of the image.', 'wt-widgets-elementor'),
				]
			);

			$this->add_responsive_control(
				'trip_panel_image_width',
				[
					'label' => esc_html__('Image Width', 'wt-widgets-elementor'),
					'type' => \Elementor\Controls_Manager::SLIDER,
					'size_units' => ['%', 'px', 'vw'],
					'range' => [
						'%' => ['min' => 10, 'max' => 100],
						'px' => ['min' => 50, 'max' => 1000],
					],
					'default' => ['size' => 100, 'unit' => '%'],
					'selectors' => [
						'{{WRAPPER}} .wtwe-itinerary-image' => 'width: {{SIZE}}{{UNIT}};',
					],
				]
			);

			$this->add_responsive_control(
				'trip_panel_image_height',
				[
					'label' => esc_html__('Image Height', 'wt-widgets-elementor'),
					'type' => \Elementor\Controls_Manager::SLIDER,
					'size_units' => ['px', 'vh', '%'],
					'range' => [
						'px' => ['min' => 50, 'max' => 800],
						'vh' => ['min' => 10, 'max' => 100],
					],
					'default' => ['size' => 300, 'unit' => 'px'],
					'selectors' => [
						'{{WRAPPER}} .wtwe-itinerary-image' => 'height: {{SIZE}}{{UNIT}};',
					],
				]
			);

			$this->add_control(
				'trip_panel_image_object_fit',
				[
					'label' => esc_html__('Object Fit', 'wt-widgets-elementor'),
					'type' => \Elementor\Controls_Manager::SELECT,
					'default' => 'cover',
					'options' => [
						'fill' => esc_html__('Fill', 'wt-widgets-elementor'),
						'contain' => esc_html__('Contain', 'wt-widgets-elementor'),
						'cover' => esc_html__('Cover', 'wt-widgets-elementor'),
						'none' => esc_html__('None', 'wt-widgets-elementor'),
						'scale-down' => esc_html__('Scale Down', 'wt-widgets-elementor'),
					],
					'selectors' => [
						'{{WRAPPER}} .wtwe-itinerary-image' => 'object-fit: {{VALUE}};',
					],
				]
			);

			$this->add_responsive_control(
				'trip_panel_image_alignment',
				[
					'label' => esc_html__('Image Alignment', 'wt-widgets-elementor'),
					'type' => \Elementor\Controls_Manager::CHOOSE,
					'options' => [
						'left' => [
							'title' => esc_html__('Left', 'wt-widgets-elementor'),
							'icon' => 'eicon-text-align-left',
						],
						'center' => [
							'title' => esc_html__('Center', 'wt-widgets-elementor'),
							'icon' => 'eicon-text-align-center',
						],
						'right' => [
							'title' => esc_html__('Right', 'wt-widgets-elementor'),
							'icon' => 'eicon-text-align-right',
						],
					],
					'default' => 'center',
					'selectors' => [
						'{{WRAPPER}} .wtwe-itinerary-image' => 'display: block; margin: 0 auto;',
						'{{WRAPPER}} .wtwe-itinerary-image.left' => 'margin-left: 0; margin-right: auto;',
						'{{WRAPPER}} .wtwe-itinerary-image.right' => 'margin-left: auto; margin-right: 0;',
					],
				]
			);

			$this->end_controls_section();
		}
		protected function content_template()
		{
			$trip_id = get_the_ID();

?>
			<div class="wtwe-trip-outline">
				<h5 class="wtwe-trip-outline"><?php echo esc_html__('Trip Outline', 'wt-widgets-elementor'); ?></h5>
				<?php \WTWE\Helper\WTWE_Helper::wtwe_get_widget_notice(__('Only visible on Frontend.', 'wt-widgets-elementor'), 'info'); ?>
			</div>

			<?php
		}
		// Show content on frontend trip single page
		protected function render()
		{
			if (\Elementor\Plugin::$instance->editor->is_edit_mode()) {
				return;
			}
			global $post;

			$elementor_setting = $this->get_settings_for_display();
			$trip_id           = get_the_id();

			$enable_heading    = isset($elementor_setting['enable_heading']) ? $elementor_setting['enable_heading'] : 'yes';
			$heading_tag       = isset($elementor_setting['itinerary_tag']) ? $elementor_setting['itinerary_tag'] : 'h2';
			$itinerary_heading = isset($elementor_setting['heading_itinerary']) ? $elementor_setting['heading_itinerary'] : 'Itineraries';
			$itinerary_heading_two = isset($elementor_setting['heading_itinerary_design_two']) ? $elementor_setting['heading_itinerary_design_two'] : 'Itineraries';

			$enable_label = isset($elementor_setting['enable_label']) ? $elementor_setting['enable_label'] : 'yes';
			$label_tag    = isset($elementor_setting['itinerary_label_tag']) ? $elementor_setting['itinerary_label_tag'] : 'h4';

			$enable_date = isset($elementor_setting['enable_date']) ? $elementor_setting['enable_date'] : 'yes';
			$date_tag    = isset($elementor_setting['itinerary_date_tag']) ? $elementor_setting['itinerary_date_tag'] : 'h3';

			$enable_time = isset($elementor_setting['enable_time']) ? $elementor_setting['enable_time'] : 'yes';
			$enable_time_two = isset($elementor_setting['enable_time_design_two']) ? $elementor_setting['enable_time_design_two'] : 'yes';
			$time_tag    = isset($elementor_setting['itinerary_time_tag']) ? $elementor_setting['itinerary_time_tag'] : 'h3';

			$enable_title = isset($elementor_setting['enable_title']) ? $elementor_setting['enable_title'] : 'yes';
			$title_tag    = isset($elementor_setting['itinerary_title_tag']) ? $elementor_setting['itinerary_title_tag'] : 'h3';

			$enable_desc = isset($elementor_setting['enable_desc']) ? $elementor_setting['enable_desc'] : 'yes';
			$enable_desc_design_two = isset($elementor_setting['enable_desc_design_two']) ? $elementor_setting['enable_desc_design_two'] : 'yes';
			$desc_tag    = isset($elementor_setting['itinerary_desc_tag']) ? $elementor_setting['itinerary_desc_tag'] : 'p';

			$tab_data = wptravel_get_frontend_tabs();
			$content  = is_array($tab_data) && isset($tab_data['trip_outline']) && isset($tab_data['trip_outline']['content']) ? $tab_data['trip_outline']['content'] : '';

			$enable_image_design_two = isset($elementor_setting['enable_image_design_two']) ? $elementor_setting['enable_image_design_two'] : 'yes';




			// Design 1
			if (isset($elementor_setting['wtwe_trip_outline_design']) && $elementor_setting['wtwe_trip_outline_design'] == 'design-1') {
				if (! empty(get_the_ID()) && get_the_ID() > 0 && get_post_type(get_the_ID()) == 'itineraries') {
					$wptravel_trip_id     = get_the_ID();
					$wptravel_itineraries = get_post_meta($wptravel_trip_id, 'wp_travel_trip_itinerary_data', true);

					if (isset($wptravel_itineraries) && ! empty($wptravel_itineraries)) :
						echo '<div id="wptravel-block-trip-outline" class="wptravel-block-wrapper wptravel-block-trip-outline">'; //@phpcs:ignore
						echo wpautop(do_shortcode($content));
			?>
						<div class="itenary clearfix">
							<div class="timeline-contents clearfix">
								<?php
								if ($enable_heading == 'yes') {
									echo '<' . esc_html($heading_tag) . ' style="text-align:center" class="wp-travel-itinerary-heading" >';
									printf(
										esc_html__(apply_filters('wp_travel_ititneraries_trip_outline_tab', '%s', '%d'), 'wt-widgets-elementor'),
										esc_html($itinerary_heading),
										esc_html($wptravel_trip_id)
									);
									echo '</' . esc_html($heading_tag) . '>';
								} else {
									echo '';
								}
								$wptravel_index = 1;
								foreach ($wptravel_itineraries as $wptravel_itinerary) :
									if (0 == $wptravel_index % 2) :
										$wptravel_first_class  = 'right';
										$wptravel_second_class = 'left';
										$wptravel_row_reverse  = 'row-reverse';
									else :
										$wptravel_first_class  = 'left';
										$wptravel_second_class = 'right';
										$wptravel_row_reverse  = '';
									endif;
									$wptravel_time_format = get_option('time_format');

									$wptravel_itinerary_label = '';
									$wptravel_itinerary_title = '';
									$wptravel_itinerary_desc  = '';
									$wptravel_itinerary_date  = '';
									$wptravel_itinerary_time  = '';
									if (isset($wptravel_itinerary['label']) && '' !== $wptravel_itinerary['label']) {
										$wptravel_itinerary_label = stripslashes($wptravel_itinerary['label']);
									}
									if (isset($wptravel_itinerary['title']) && '' !== $wptravel_itinerary['title']) {
										$wptravel_itinerary_title = stripslashes($wptravel_itinerary['title']);
									}
									if (isset($wptravel_itinerary['desc']) && '' !== $wptravel_itinerary['desc']) {
										$wptravel_itinerary_desc = stripslashes($wptravel_itinerary['desc']);
									}
									if (isset($wptravel_itinerary['date']) && '' !== $wptravel_itinerary['date'] && 'invalid date' !== strtolower($wptravel_itinerary['date'])) {
										$wptravel_itinerary_date = wptravel_format_date($wptravel_itinerary['date']);
									}
									if (isset($wptravel_itinerary['time']) && '' !== $wptravel_itinerary['time']) {
										$wptravel_itinerary_time = stripslashes($wptravel_itinerary['time']);
										$wptravel_itinerary_time = date($wptravel_time_format, strtotime($wptravel_itinerary_time)); // @phpcs:ignore
									}
								?>
									<div class="col clearfix <?php echo esc_attr($wptravel_row_reverse); ?>">
										<div class="tc-heading <?php echo esc_attr($wptravel_first_class); ?> clearfix">
											<?php
											if ('' !== $wptravel_itinerary_label) :
												if ($enable_label == 'yes') {
													echo '<' . esc_html($label_tag) . ' style="text-align:' . esc_attr($wptravel_second_class) . '" class="wp-travel-itinerary-label" >';
													printf(
														esc_html__(apply_filters('wp_travel_ititneraries_trip_outline_label_tab', '%s', '%d'), 'wt-widgets-elementor'),
														esc_html($wptravel_itinerary_label),
														esc_html($wptravel_trip_id)
													);
													echo '</' . esc_html($label_tag) . '>';
												} else {
													echo '';
												}
											endif;
											if ($wptravel_itinerary_date) :
											?>
											<?php
												if ($enable_date == 'yes') {
													echo '<' . esc_html($date_tag) . ' style="text-align:' . esc_attr($wptravel_second_class) . '" class="arrival wp-travel-itinerary-date" >' . esc_html__('Date : ', 'wt-widgets-elementor');
													printf(
														esc_html__(apply_filters('wp_travel_ititneraries_trip_outline_date_tab', '%s', '%d'), 'wt-widgets-elementor'),
														esc_html($wptravel_itinerary_date),
														esc_html($wptravel_trip_id)
													);
													echo '</' . esc_html($date_tag) . '>';
												} else {
													echo '';
												}
											endif;
											?>
											<?php if ($wptravel_itinerary_time) : ?>
											<?php
												if ($enable_time == 'yes') {
													echo '<' . esc_html($time_tag) . ' style="text-align:' . esc_attr($wptravel_second_class) . '" class="wp-travel-itinerary-time" >' . esc_html__('Time : ', 'wt-widgets-elementor');
													printf(
														esc_html__(apply_filters('wp_travel_ititneraries_trip_outline_time_tab', '%s', '%d'), 'wt-widgets-elementor'),
														esc_html($wptravel_itinerary_time),
														esc_html($wptravel_trip_id)
													);
													echo '</' . esc_html($time_tag) . '>';
												} else {
													echo '';
												}
											endif;
											?>
										</div><!-- tc-content -->
										<div class="tc-content <?php echo esc_attr($wptravel_second_class); ?> clearfix">
											<?php if ('' !== $wptravel_itinerary_title) : ?>
											<?php
												if ($enable_title == 'yes') {
													echo '<' . esc_html($title_tag) . ' style="text-align:' . esc_attr($wptravel_first_class) . '" class="wp-travel-itinerary-title" >';
													printf(
														esc_html__(apply_filters('wp_travel_ititneraries_trip_outline_title_tab', '%s', '%d'), 'wt-widgets-elementor'),
														esc_html($wptravel_itinerary_title),
														esc_html($wptravel_trip_id)
													);
													echo '</' . esc_html($title_tag) . '>';
												} else {
													echo '';
												}
											endif;
											?>
											<?php do_action('wp_travel_itineraries_after_title', $wptravel_itinerary); ?>
											<div style="text-align:<?php echo esc_attr($wptravel_first_class); ?>" class="wp-travel-itinerary-desc">
												<?php
												if ($enable_desc == 'yes') {
													printf(
														esc_html__(apply_filters('wp_travel_ititneraries_trip_outline_desc_tab', '%s', '%d'), 'wt-widgets-elementor'),
														wp_kses_post(wpautop($wptravel_itinerary_desc)),
														esc_html($wptravel_trip_id)
													);
												} else {
													echo '';
												}
												?>
											</div>
											<div class="image"></div>
										</div><!-- tc-content -->
									</div><!-- first-content -->
									<?php ++$wptravel_index; ?>
								<?php endforeach; ?>
							</div><!-- timeline-contents -->
						</div><!-- itinerary -->
						</div>
					<?php
					endif;
				} elseif ($trip_id > 0 && get_post_type($trip_id) == 'itineraries') {
					$wptravel_trip_id     = $trip_id;
					$wptravel_itineraries = get_post_meta($wptravel_trip_id, 'wp_travel_trip_itinerary_data', true);

					if (isset($wptravel_itineraries) && ! empty($wptravel_itineraries)) :
					?>
						<div class="itenary clearfix">
							<div class="timeline-contents clearfix">
								<?php
								if ($enable_heading == 'yes') {
									echo '<' . esc_html($heading_tag) . ' style="text-align:center" class="wp-travel-itinerary-heading" >';
									printf(
										esc_html__(apply_filters('wp_travel_ititneraries_trip_outline_tab', '%s', '%d'), 'wt-widgets-elementor'),
										esc_html($itinerary_heading),
										esc_html($wptravel_trip_id)
									);
									echo '</' . esc_html($heading_tag) . '>';
								} else {
									echo '';
								}

								$wptravel_index = 1;
								foreach ($wptravel_itineraries as $wptravel_itinerary) :
									if (0 == $wptravel_index % 2) :
										$wptravel_first_class  = 'right';
										$wptravel_second_class = 'left';
										$wptravel_row_reverse  = 'row-reverse';
									else :
										$wptravel_first_class  = 'left';
										$wptravel_second_class = 'right';
										$wptravel_row_reverse  = '';
									endif;
									// print_r($wptravel_index);
									$wptravel_time_format = get_option('time_format');

									$wptravel_itinerary_label = '';
									$wptravel_itinerary_title = '';
									$wptravel_itinerary_desc  = '';
									$wptravel_itinerary_date  = '';
									$wptravel_itinerary_time  = '';
									if (isset($wptravel_itinerary['label']) && '' !== $wptravel_itinerary['label']) {
										$wptravel_itinerary_label = stripslashes($wptravel_itinerary['label']);
									}
									if (isset($wptravel_itinerary['title']) && '' !== $wptravel_itinerary['title']) {
										$wptravel_itinerary_title = stripslashes($wptravel_itinerary['title']);
									}
									if (isset($wptravel_itinerary['desc']) && '' !== $wptravel_itinerary['desc']) {
										$wptravel_itinerary_desc = stripslashes($wptravel_itinerary['desc']);
									}
									if (isset($wptravel_itinerary['date']) && '' !== $wptravel_itinerary['date'] && 'invalid date' !== strtolower($wptravel_itinerary['date'])) {
										$wptravel_itinerary_date = wptravel_format_date($wptravel_itinerary['date']);
									}
									if (isset($wptravel_itinerary['time']) && '' !== $wptravel_itinerary['time']) {
										$wptravel_itinerary_time = stripslashes($wptravel_itinerary['time']);
										$wptravel_itinerary_time = date($wptravel_time_format, strtotime($wptravel_itinerary_time)); // @phpcs:ignore
									}
								?>
									<div class="col clearfix <?php echo esc_attr($wptravel_row_reverse); ?>">
										<div class="tc-heading <?php echo esc_attr($wptravel_first_class); ?> clearfix">
											<?php if ('' !== $wptravel_itinerary_label) : ?>
												<?php
												if ($enable_label == 'yes') {
													echo '<' . esc_html($label_tag) . ' style="text-align:' . esc_attr($wptravel_second_class) . '" class="wp-travel-itinerary-label" >';
													printf(
														esc_html__(apply_filters('wp_travel_ititneraries_trip_outline_label_tab', '%s', '%d'), 'wt-widgets-elementor'),
														esc_html($wptravel_itinerary_label),
														esc_html($wptravel_trip_id)
													);
													echo '</' . esc_html($label_tag) . '>';
												} else {
													echo '';
												}
												?>
											<?php endif; ?>
											<?php if ($wptravel_itinerary_date) : ?>
											<?php
												if ($enable_date == 'yes') {
													echo '<' . esc_html($date_tag) . ' style="text-align:' . esc_attr($wptravel_second_class) . '" class="arrival wp-travel-itinerary-date" >' . esc_html__('Date : ', 'wt-widgets-elementor');
													printf(
														esc_html__(apply_filters('wp_travel_ititneraries_trip_outline_date_tab', '%s', '%d'), 'wt-widgets-elementor'),
														esc_html($wptravel_itinerary_date),
														esc_html($wptravel_trip_id)
													);
													echo '</' . esc_html($date_tag) . '>';
												} else {
													echo '';
												}
											endif;
											?>
											<?php if ($wptravel_itinerary_time) : ?>
											<?php
												if ($enable_time == 'yes') {
													echo '<' . esc_html($time_tag) . ' style="text-align:' . esc_attr($wptravel_second_class) . '" class="wp-travel-itinerary-time" >' . esc_html__('Time : ', 'wt-widgets-elementor');
													printf(
														esc_html__(apply_filters('wp_travel_ititneraries_trip_outline_time_tab', '%s', '%d'), 'wt-widgets-elementor'),
														esc_html($wptravel_itinerary_time),
														esc_html($wptravel_trip_id)
													);
													echo '</' . esc_html($time_tag) . '>';
												} else {
													echo '';
												}
											endif;
											?>
										</div><!-- tc-content -->
										<div class="tc-content <?php echo esc_attr($wptravel_second_class); ?> clearfix">
											<?php if ('' !== $wptravel_itinerary_title) : ?>
											<?php
												if ($enable_title == 'yes') {
													echo '<' . esc_html($title_tag) . ' style="text-align:' . esc_attr($wptravel_first_class) . '" class="wp-travel-itinerary-title" >';
													printf(
														esc_html__(apply_filters('wp_travel_ititneraries_trip_outline_title_tab', '%s', '%d'), 'wt-widgets-elementor'),
														esc_html($wptravel_itinerary_title),
														esc_html($wptravel_trip_id)
													);
													echo '</' . esc_html($title_tag) . '>';
												} else {
													echo '';
												}
											endif;
											?>
											<?php do_action('wp_travel_itineraries_after_title', $wptravel_itinerary); ?>
											<div style="text-align:<?php echo esc_attr($wptravel_first_class); ?>" class="wp-travel-itinerary-desc">
												<?php
												if ($enable_desc_design_two == 'yes') {
													printf(
														esc_html__(apply_filters('wp_travel_ititneraries_trip_outline_desc_tab', '%s', '%d'), 'wt-widgets-elementor'),
														wp_kses_post(wpautop($wptravel_itinerary_desc)),
														esc_html($wptravel_trip_id)
													);
												} else {
													echo '';
												}
												?>
											</div>
											<div class="image"></div>
										</div><!-- tc-content -->
									</div><!-- first-content -->
									<?php ++$wptravel_index; ?>
								<?php endforeach; ?>
							</div><!-- timeline-contents -->
						</div><!-- itinerary -->
				<?php
					endif;
				}
			}



			// Design 2
			if (isset($elementor_setting['wtwe_trip_outline_design']) && $elementor_setting['wtwe_trip_outline_design'] == 'design-2') { ?>
				<div id="wptravel-block-trip-outline" class="wptravel-block-wrapper wptravel-block-trip-outline">
					<?php
					$current_id = get_the_ID();

					if ($current_id > 0 && 'itineraries' === get_post_type($current_id)) {
						$wptravel_trip_id = $current_id;
						$wptravel_itineraries = get_post_meta($wptravel_trip_id, 'wp_travel_trip_itinerary_data', true);

						if (!empty($wptravel_itineraries)) {
							echo wpautop(do_shortcode($content));
						}
					}
					?>
					<div id="faq" class="wptravel-block-wrapper wptravel-block-trip-faqs second-design">
						<div class="wp-collapse-open clearfix">
							<a href="#" class="open-all-itinerary-link"><span class="open-all" id="open-all"><?php esc_html_e('Open All', 'wt-widgets-elementor'); ?></span></a>
							<a href="#" class="close-all-itinerary-link" style="display:none;"><span class="close-all" id="close-all"><?php esc_html_e('Close All', 'wt-widgets-elementor'); ?></span></a>
						</div>
						<!-- Heading -->
						<?php if ('design-2' == ($elementor_setting['wtwe_trip_outline_design'] ?? '') && 'yes' == ($elementor_setting['enable_heading_design_two'] ?? '')) {
							echo '<' . esc_html($heading_tag) . '  class="wp-travel-itinerary-heading-design-two" >';
							printf(
								esc_html__(apply_filters('wp_travel_ititneraries_trip_outline_tab', '%s', '%d'), 'wt-widgets-elementor'),
								esc_html($itinerary_heading_two),
								esc_html($wptravel_trip_id)
							);
							echo '</' . esc_html($heading_tag) . '>';
						}

						?>
						<div class="panel-group" id="accordion">
							<?php
							$itineraries = get_post_meta(get_the_ID(), 'wp_travel_trip_itinerary_data', true);

							if (!empty($itineraries) && is_array($itineraries)) :
								$index = 1;

								$image_size = isset($elementor_setting['itinerary_image_quality']) ? $elementor_setting['itinerary_image_quality'] : 'full';
								$valid_sizes = ['full', 'medium', 'large', 'thumbnail'];
								$total_itineraries = count($itineraries);

								if (!in_array($image_size, $valid_sizes)) {
									$image_size = 'full'; // Default to 'full' if invalid size is selected
								}
								$icon_class = isset($elementor_setting['trip_icon']['value']) ? $elementor_setting['trip_icon']['value'] : 'fas fa-map-marker-alt';
								$last_icon_class  = isset($elementor_setting['end_trip_icon']['value']) ? $elementor_setting['end_trip_icon']['value'] : 'fas fa-bell';
								foreach ($itineraries as $itinerary) :

									$day_label = isset($itinerary['label']) ? esc_html(stripslashes($itinerary['label'])) : sprintf(__('Day %d', 'wt-widgets-elementor'), $index);
									$title = isset($itinerary['title']) ? esc_html(stripslashes($itinerary['title'])) : '';
									$desc = isset($itinerary['desc']) ? wpautop(stripslashes($itinerary['desc'])) : '';
									$image_url = '';
									if (!empty($itinerary['image']) && is_numeric($itinerary['image'])) {
										$image_url = wp_get_attachment_image_url($itinerary['image'], $image_size);
										$image_alt = get_post_meta($itinerary['image'], '_wp_attachment_image_alt', true);
									} else {
										$image_url = $itinerary['image'];
										$image_alt = '';
									}
									$image = $image_url;

									$wptravel_time_format = get_option('time_format');

									$wptravel_itinerary_date  = '';
									$wptravel_itinerary_time  = '';

									if (isset($itinerary['date']) && '' !== $itinerary['date'] && 'invalid date' !== strtolower($itinerary['date'])) {
										$wptravel_itinerary_date = wptravel_format_date($itinerary['date']);
									}

									if (isset($itinerary['time']) && '' !== $itinerary['time']) {
										$wptravel_itinerary_time = stripslashes($itinerary['time']);
										$wptravel_itinerary_time = date($wptravel_time_format, strtotime($wptravel_itinerary_time)); // @phpcs:ignore
									}




							?>
									<div class="panel panel-default">
										<!-- Dynamically Add Icon -->
										<?php if ($index === 1) : ?>
											<i class="<?php echo esc_attr($icon_class); ?> custom-trip-icon"></i>
										<?php endif; ?>

										<!-- Show Icon Only in Last Panel -->
										<?php if ($index === $total_itineraries) : ?>
											<i class="<?php echo esc_attr($last_icon_class); ?> custom-trip-icon last-icon"></i>
										<?php endif; ?>
										<div class="panel-heading">
											<h4 class="panel-title">
												<a class="accordion-toggle collapsed wp-travel-itinerary-label-design-two"
													data-toggle="collapse"
													data-parent="#accordion"
													href="#collapse-itinerary<?php echo absint($index); ?>">
													<?php echo esc_html($day_label); ?> : <?php echo esc_html($title); ?>
													<span class="collapse-icon"></span>
												</a>
											</h4>
										</div>
										<div id="collapse-itinerary<?php echo $index; ?>" class="panel-collapse collapse">
											<div class="panel-body">
												<p class="itinerary-meta"></p>
												<!-- Date -->
												<?php if ($wptravel_itinerary_date) : ?>
												<?php
													if ($enable_date == 'yes') {
														echo '<' . esc_html($date_tag) . ' style="text-align:left" class="arrival wp-travel-itinerary-date-design-two" >' . esc_html__('Date : ', 'wt-widgets-elementor');
														printf(
															esc_html__(apply_filters('wp_travel_ititneraries_trip_outline_date_tab', '%s', '%d'), 'wt-widgets-elementor'),
															esc_html($wptravel_itinerary_date),
															esc_html($wptravel_trip_id)
														);
														echo '</' . esc_html($date_tag) . '>';
													} else {
														echo '';
													}
												endif;
												?>


												<!-- time -->
												<?php if ($wptravel_itinerary_time) : ?>
												<?php
													if ($enable_time_two == 'yes') {
														echo '<' . esc_html($time_tag) . ' style="text-align:left" class="wp-travel-itinerary-time-design-two" >' . esc_html__('Time : ', 'wt-widgets-elementor');
														printf(
															esc_html__(apply_filters('wp_travel_ititneraries_trip_outline_time_tab', '%s', '%d'), 'wt-widgets-elementor'),
															esc_html($wptravel_itinerary_time),
															esc_html($wptravel_trip_id)
														);
														echo '</' . esc_html($time_tag) . '>';
													} else {
														echo '';
													}
												endif;
												?>

												<?php if (!empty($enable_desc_design_two) && 'yes' === $enable_desc_design_two) : ?>
													<?php if ($desc) : ?>
														<div class="wtwe-itinerary-description">
															<?php echo wp_kses_post($desc); ?>
														</div>
													<?php endif; ?>
												<?php endif; ?>

												<?php if (!empty($enable_image_design_two) && 'yes' === $enable_image_design_two && !empty($image)) : ?>
													<img
														src="<?php echo esc_url($image); ?>"
														alt="<?php echo esc_attr($title); ?>"
														class="wtwe-itinerary-image <?php echo esc_attr($elementor_setting['trip_panel_image_alignment']); ?>
														">
												<?php endif; ?>


											</div>
										</div>
									</div>
							<?php
									$index++;
								endforeach;
							endif;
							?>
						</div>
					</div>
				</div>
<?php
			}
		}
	}
}
