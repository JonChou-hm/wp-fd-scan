<?php

/**
 * Trips By Type Grid class.
 *
 * @category   Class
 * @package    WTWidgetsElementor
 * @author     WP Travel
 * @license    https://opensource.org/licenses/GPL-2.0 GPL-2.0-only
 * @since      1.0.0
 * php version 7.4
 */

namespace WTWE\Widgets;

use WP_Query;
use WP_Travel_Helpers_Trips;
use WP_Travel_Helpers_Pricings;
use WP_Travel_Helpers_Trip_Dates;

use Elementor\Widget_Base;
use Elementor\Utils;
use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;
use Elementor\Group_Control_Text_Stroke;
use Elementor\Group_Control_Text_Shadow;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Box_Shadow;
use Elementor\Group_Control_Background;

// Security Note: Blocks direct access to the plugin PHP files.
defined('ABSPATH') || exit;

/**
 * Trips By Type widget class.
 *
 * @since 1.0.0
 */
if (! class_exists('WTWE_Trips_By_Type_Grid')) {
	class WTWE_Trips_By_Type_Grid extends Widget_Base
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
			$prefixed = defined(WP_DEBUG) ? '.min' : '';
			wp_register_style('trips-by-type-grid', plugins_url('assets/css/trips-by-type-grid' . $prefixed . '.css', WTWE_PLUGIN_FILE), array());
			wp_register_script('match-height-script', plugin_dir_url(WTWE_PLUGIN_FILE) . 'assets/js/match-height' . $prefixed . '.js', array('jquery'), WTWE_VERSION, true);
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
			return 'wp-travel-trip-by-type-grid';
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
			return esc_html__('Trips By Type ( Grid )', 'wt-widgets-elementor');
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
			return 'eicon-post-list';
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
			return array('wp-travel');
		}

		public function get_script_depends()
		{
			return array('jquery', 'match-height-script');
		}

		/**
		 * Enqueue styles.
		 */
		public function get_style_depends()
		{
			return array('trips-by-type-grid');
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
		public function wtwe_handle_content_type($content_type)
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
					$id             = ! empty($term->term_id) ? $term->term_id : '';
					$content[$id] = ! empty($term->name) ? $term->name : '';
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
			$get_trips = get_posts(
				array(
					'post_type'   => 'itineraries',
					'numberposts' => -1,
				)
			);

			$trips_ids = array();
			foreach ($get_trips as $trip) {
				$trips_ids[$trip->ID] = $trip->post_title;
			}

			$this->start_controls_section(
				'general_content',
				array(
					'label' => esc_html__('General', 'wt-widgets-elementor'),
					'tab'   => Controls_Manager::TAB_CONTENT,
				)
			);

			$this->add_responsive_control(
				'trips_type_design_grid',
				array(
					'label'   => esc_html__('Design', 'wt-widgets-elementor'),
					'type'    => Controls_Manager::SELECT,
					'default' => 'design-1',
					'options' => array(
						'design-1' => esc_html__('Design 1', 'wt-widgets-elementor'),
						'design-2' => esc_html__('Design 2', 'wt-widgets-elementor'),
						'design-3' => esc_html__('Design 3 ', 'wt-widgets-elementor'),
						'design-4' => esc_html__('Design 4 ', 'wt-widgets-elementor'),
						'design-5' => esc_html__('Design 5 ', 'wt-widgets-elementor'),
						'design-6' => esc_html__('Design 6 ', 'wt-widgets-elementor'),
						'custom-layout' => esc_html__('Custom Design ', 'wt-widgets-elementor'),
					),
				)
			);

			$this->add_control(
				'template_id',
				array(
					'label'       => __( 'Elementor Template ID', 'wt-widgets-elementor' ),
					'type'        => Controls_Manager::TEXTAREA,
					'placeholder' => __( 'Enter Elementor template ID', 'wt-widgets-elementor' ),
					'condition'   => array(
						'trips_type_design_grid' => 'custom-layout',
					),
					'description' => __( 'Enter the Elementor template ID.', 'wt-widgets-elementor' ),
				)
			);


			$this->add_control(
				'content_type',
				array(
					'label'   => esc_html__('Content Type', 'wt-widgets-elementor'),
					'type'    => Controls_Manager::SELECT,
					'default' => 'trips_ids',
					'options' => array(
						'inherit'        	=> esc_html__('Inherit Form Template', 'wt-widgets-elementor'),
						'trips_ids'        => esc_html__('Trips', 'wt-widgets-elementor'),
						'featured_trips'   => esc_html__('Featured Trips', 'wt-widgets-elementor'),
						'itinerary_types'  => esc_html__('Trip Types', 'wt-widgets-elementor'),
						'travel_locations' => esc_html__('Trip Destinations', 'wt-widgets-elementor'),
						'activity'         => esc_html__('Activity', 'wt-widgets-elementor'),
					),
				)
			);

			$this->add_control(
				'content_type_sorting_orderby',
				array(
					'label'   => esc_html__('Order By', 'wt-widgets-elementor'),
					'type'    => Controls_Manager::SELECT,
					'default' => 'date',
					'options' => array(
						'date'   => esc_html__('Date', 'wt-widgets-elementor'),
						'title'  => esc_html__('Title', 'wt-widgets-elementor'),
						'rand'   => esc_html__('Random', 'wt-widgets-elementor'),
						'ID'     => esc_html__('Post ID', 'wt-widgets-elementor'),
					),
				)
			);

			$this->add_control(
				'content_type_sorting_order',
				array(
					'label'   => esc_html__('Sort', 'wt-widgets-elementor'),
					'type'    => Controls_Manager::SELECT,
					'default' => 'ASC',
					'options' => array(
						'ASC'        => esc_html__('Ascending (ASC)', 'wt-widgets-elementor'),
						'DESC'       => esc_html__('Descending (DESC)', 'wt-widgets-elementor'),
					),
				)
			);

			$this->add_control(
				'trips_ids',
				array(
					'label'     => esc_html__('Select Trips', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::SELECT2,
					'multiple'  => true,
					'default'   => array_keys(array_slice($trips_ids, 0, 3, true)),
					'options'   => $trips_ids,
					'condition' => array(
						'content_type' => 'trips_ids',
					),
				)
			);

			$this->add_control(
				'trips_type',
				array(
					'label'     => esc_html__('Select Trips Type', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::SELECT,
					'default'   => esc_html(array_key_first(self::wtwe_handle_content_type('itinerary_types'))),
					'options'   => self::wtwe_handle_content_type('itinerary_types'),
					'condition' => array(
						'content_type' => 'itinerary_types',
					),
				)
			);

			$this->add_control(
				'trips_destination',
				array(
					'label'     => esc_html__('Select Trips Destination', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::SELECT,
					'default'   => esc_html(array_key_first(self::wtwe_handle_content_type('travel_locations'))),
					'options'   => self::wtwe_handle_content_type('travel_locations'),
					'condition' => array(
						'content_type' => 'travel_locations',
					),
				)
			);

			$this->add_control(
				'trips_activity',
				array(
					'label'     => esc_html__('Select Trips Activity', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::SELECT,
					'default'   => esc_html(array_key_first(self::wtwe_handle_content_type('activity'))),
					'options'   => self::wtwe_handle_content_type('activity'),
					'condition' => array(
						'content_type' => 'activity',
					),
				)
			);

			$this->add_responsive_control(
				'trips_count',
				array(
					'label'   => esc_html__('Trips To Show', 'wt-widgets-elementor'),
					'type'    => Controls_Manager::NUMBER,
					'default' => 3,
					'min'     => 1,
					'max'     => 99,
					'step'    => 1,
				),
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

			$this->add_responsive_control(
				'trips_type_grid_column',
				array(
					'label'     => esc_html__('Column', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::SELECT,
					'default'   => 'repeat(3, 1fr)',
					'options'   => array(
						'repeat(1, 1fr)' => esc_html__('1', 'wt-widgets-elementor'),
						'repeat(2, 1fr)' => esc_html__('2', 'wt-widgets-elementor'),
						'repeat(3, 1fr)' => esc_html__('3', 'wt-widgets-elementor'),
						'repeat(4, 1fr)' => esc_html__('4', 'wt-widgets-elementor'),
						'repeat(5, 1fr)' => esc_html__('5', 'wt-widgets-elementor'),
						'repeat(6, 1fr)' => esc_html__('6', 'wt-widgets-elementor'),
					),
					'selectors' => array(
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper' => 'grid-template-columns:{{VALUE}};align-items:unset;',
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper .wp-travel-itinerary-items.wptravel-archive-wrapper.grid-view' => 'grid-template-columns:{{VALUE}};align-items:unset;',
						'{{WRAPPER}} .wptravel-archive-wrapper.grid-view' => 'grid-template-columns:{{VALUE}};align-items:unset;',

					),
					'condition' => array(
						'trips_type_layout' => 'grid',
					),
				)
			);

			$this->add_responsive_control(
				'trips_gap',
				array(
					'label'      => esc_html__('Cards spacing', 'wt-widgets-elementor'),
					'type'       => Controls_Manager::SLIDER,
					'default'    => array(
						'size' => 20,
						'unit' => 'px',
					),
					'size_units' => array('px', 'rem'),
					'range'      => array(
						'px'  => array(
							'min'  => 0,
							'max'  => 100,
							'step' => 1,
						),
						'rem' => array(
							'min'  => 0,
							'max'  => 100,
							'step' => 1,
						),
					),
					'selectors'  => array(
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper' => 'gap: {{SIZE}}{{UNIT}};',
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper .wp-travel-itinerary-items.wptravel-archive-wrapper.grid-view' => 'gap: {{SIZE}}{{UNIT}};',
						'{{WRAPPER}} .wptravel-archive-wrapper.grid-view' => 'gap: {{SIZE}}{{UNIT}};',

					),
				)
			);

			$this->end_controls_section();

		

			// Trip Meta Design Three
			$this->start_controls_section(
				'trip_meta_design_three',
				array(
					'label'     => esc_html__('Trip Meta', 'wt-widgets-elementor'),
					'tab'       => Controls_Manager::TAB_CONTENT,
					'condition' => array(
						'trips_type_design_grid' =>  'design-3',
					),
				)
			);
			$this->add_control(
				'show_meta_design_two',
				array(
					'label'     => esc_html__('Show Trip Meta', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::SWITCHER,
					'label_on'  => esc_html__('Show', 'wt-widgets-elementor'),
					'label_off' => esc_html__('Hide', 'wt-widgets-elementor'),
					'default'   => 'yes',
					'condition' => array(
						'trips_type_design_grid' => 'design-3',
					),
				),
			);
			$this->add_control(
				'show_trip_meta_location_design_three',
				array(
					'label'     => esc_html__('Show Location', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::SWITCHER,
					'label_on'  => esc_html__('Show', 'wt-widgets-elementor'),
					'label_off' => esc_html__('Hide', 'wt-widgets-elementor'),
					'default'   => 'yes',
					'condition' => array(
						'show_meta_design_two' => 'yes',
					),
				),
			);
			$this->add_control(
				'show_trip_meta_duration_design_three',
				array(
					'label'     => esc_html__('Show Date', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::SWITCHER,
					'label_on'  => esc_html__('Show', 'wt-widgets-elementor'),
					'label_off' => esc_html__('Hide', 'wt-widgets-elementor'),
					'default'   => 'yes',
					'condition' => array(
						'show_meta_design_two' => 'yes',

					),
				),
			);
			$this->add_control(
				'show_trip_meta_pax_design_three',
				array(
					'label'     => esc_html__('Show Pax Size', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::SWITCHER,
					'label_on'  => esc_html__('Show', 'wt-widgets-elementor'),
					'label_off' => esc_html__('Hide', 'wt-widgets-elementor'),
					'default'   => 'yes',
					'condition' => array(
						'show_meta_design_two' => 'yes',

					),
				),
			);

			$this->end_controls_section();

			$this->start_controls_section(
				'card_image_content',
				array(
					'label'     => esc_html__('Card Image', 'wt-widgets-elementor'),
					'tab'       => Controls_Manager::TAB_CONTENT,
					'condition' => array(
						'trips_type_design_grid' => array('design-2', 'design-3', 'design-4'),
					),
				)
			);

			$this->add_control(
				'show_image',
				array(
					'label'     => esc_html__('Show Image', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::SWITCHER,
					'label_on'  => esc_html__('Show', 'wt-widgets-elementor'),
					'label_off' => esc_html__('Hide', 'wt-widgets-elementor'),
					'default'   => 'yes',
					'condition' => array(
						'trips_type_design_grid' => array('design-2', 'design-3', 'design-4'),
					),
				),
			);

			$this->end_controls_section();

			$this->start_controls_section(
				'card_body_content',
				array(
					'label'     => esc_html__('Card Body', 'wt-widgets-elementor'),
					'tab'       => Controls_Manager::TAB_CONTENT,
					'condition' => array(
						'trips_type_design_grid' => array('design-2', 'design-3' ),
					),
				)
			);

			$this->add_control(
				'show_body',
				array(
					'label'     => esc_html__('Show Body', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::SWITCHER,
					'label_on'  => esc_html__('Show', 'wt-widgets-elementor'),
					'label_off' => esc_html__('Hide', 'wt-widgets-elementor'),
					'default'   => 'yes',
				),
			);


			$this->add_control(
				'show_trip_excerpt_design_three',
				array(
					'label'     => esc_html__('Show Excerpt', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::SWITCHER,
					'label_on'  => esc_html__('Show', 'wt-widgets-elementor'),
					'label_off' => esc_html__('Hide', 'wt-widgets-elementor'),
					'default'   => 'yes',
					'condition' => array(
						'trips_type_design_grid' => array('design-3', 'design-4'),
						'show_body' => 'yes',
					),
				),
			);

			$this->add_control(
				'show_trip_rating_design_three',
				array(
					'label'     => esc_html__('Show Rating', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::SWITCHER,
					'label_on'  => esc_html__('Show', 'wt-widgets-elementor'),
					'label_off' => esc_html__('Hide', 'wt-widgets-elementor'),
					'default'   => 'yes',
					'condition' => array(
						'trips_type_design_grid' => array('design-3', 'design-4'),
						'show_body' => 'yes',
					),
				),
			);

			$this->add_control(
				'show_trip_save_price_design_three',
				array(
					'label'     => esc_html__('Show Save Price', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::SWITCHER,
					'label_on'  => esc_html__('Show', 'wt-widgets-elementor'),
					'label_off' => esc_html__('Hide', 'wt-widgets-elementor'),
					'default'   => 'yes',
					'condition' => array(
						'trips_type_design_grid' => array('design-3', 'design-4'),
						'show_body' => 'yes',
					),
				),
			);

			$this->end_controls_section();

			$this->start_controls_section(
				'card_trip_sale_badge_content',
				array(
					'label'     => esc_html__('Sale Badge', 'wt-widgets-elementor'),
					'tab'       => Controls_Manager::TAB_CONTENT,
					'condition' => array(
						'trips_type_design_grid' => 'design-2',
					),
				)
			);

			$this->add_responsive_control(
				'show_trip_sale_badge',
				array(
					'label'     => esc_html__('Show Sale Badge', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::SWITCHER,
					'label_on'  => esc_html__('Show', 'wt-widgets-elementor'),
					'label_off' => esc_html__('Hide', 'wt-widgets-elementor'),
					'default'   => 'yes',
				),
			);

			$this->add_control(
				'show_trip_minimal_badge',
				array(
					'label'     => esc_html__('Minimal Badge', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::SWITCHER,
					'label_on'  => esc_html__('On', 'wt-widgets-elementor'),
					'label_off' => esc_html__('Off', 'wt-widgets-elementor'),
					'default'   => 'yes',
				),
			);

			$this->add_control(
				'minimal_badge_custom_text',
				array(
					'label'       => esc_html__('Custom Text', 'wt-widgets-elementor'),
					'type'        => Controls_Manager::TEXT,
					'label_block' => true,
					'default'     => 'Sale',
				)
			);

			$this->add_responsive_control(
				'trip_sale_badge_location',
				array(
					'label'     => esc_html__('Badge Location', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::SELECT,
					'default'   => 'top:0;left:0;',
					'options'   => array(
						'top:0;right:0;'    => esc_html__('Top Right', 'wt-widgets-elementor'),
						'bottom:0;right:0;' => esc_html__('Bottom Right', 'wt-widgets-elementor'),
						'top:0;left:0;'     => esc_html__('Top Left', 'wt-widgets-elementor'),
						'bottom:0;left:0'   => esc_html__('Bottom Left', 'wt-widgets-elementor'),
					),
					'selectors' => array(
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-img-container .wtwe-trips-by-type-discount' => '{{VALUE}}',
					),
				)
			);

			$this->end_controls_section();

			$this->start_controls_section(
				'card_trip_title_content',
				array(
					'label'     => esc_html__('Trip Title', 'wt-widgets-elementor'),
					'tab'       => Controls_Manager::TAB_CONTENT,
					'condition' => array(
						'trips_type_design_grid' => 'design-2',
					),
				)
			);

			$this->add_responsive_control(
				'show_trip_title',
				array(
					'label'     => esc_html__('Show Trip Title', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::SWITCHER,
					'label_on'  => esc_html__('Show', 'wt-widgets-elementor'),
					'label_off' => esc_html__('Hide', 'wt-widgets-elementor'),
					'default'   => 'yes',
				),
			);

			$this->add_responsive_control(
				'card_trip_title_position',
				array(
					'label'     => esc_html__('Title Position', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::SELECT,
					'default'   => 'row',
					'options'   => array(
						'row-reverse' => esc_html__('Right', 'wt-widgets-elementor'),
						'row'         => esc_html__('Left', 'wt-widgets-elementor'),
					),
					'selectors' => array(
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-header .wtwe-trips-by-type-inner-header' => 'flex-direction: {{VALUE}}',
					),
					'condition' => array(
						'trips_type_design_grid' => 'design-2',
					),
				)
			);

			$this->end_controls_section();

			$this->start_controls_section(
				'card_trip_rating_content',
				array(
					'label'     => esc_html__('Trip Rating', 'wt-widgets-elementor'),
					'tab'       => Controls_Manager::TAB_CONTENT,
					'condition' => array(
						'trips_type_design_grid' => array('design-2', 'design-4'),
					),
				)
			);

			$this->add_responsive_control(
				'show_trip_rating',
				array(
					'label'     => esc_html__('Show Trip Rating', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::SWITCHER,
					'label_on'  => esc_html__('Show', 'wt-widgets-elementor'),
					'label_off' => esc_html__('Hide', 'wt-widgets-elementor'),
					'default'   => 'yes',
					'condition' => array(
						'trips_type_design_grid' => array('design-2'),
					),
				),
			);

			$this->add_control(
				'trip_rating_icon',
				array(
					'label'       => esc_html__('Rating Icon', 'wt-widgets-elementor'),
					'type'        => Controls_Manager::ICONS,
					'default'     => array(
						'value'   => 'fa fa-star',
						'library' => 'fa-solid',
					),
					'recommended' => array(
						'fa-solid'   => array(
							'circle',
							'dot-circle',
							'square-full',
						),
						'fa-regular' => array(
							'circle',
							'dot-circle',
							'square-full',
						),
					),
					'condition' => array(
						'trips_type_design_grid' => array('design-2', 'design-4'),
						'show_trip_rating' => 'yes',
					),
				)
			);

			$this->add_responsive_control(
				'show_trip_rating_icon',
				array(
					'label'     => esc_html__('Show Rating Icon', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::SWITCHER,
					'label_on'  => esc_html__('Show', 'wt-widgets-elementor'),
					'label_off' => esc_html__('Hide', 'wt-widgets-elementor'),
					'default'   => 'yes',
					'condition' => array(
						'trips_type_design_grid' => array('design-2', 'design-4'),
						'show_trip_rating' => 'yes',
					),
				),
			);

			$this->add_control(
				'trip_rating_icon_color',
				array(
					'label'   => esc_html__('Icon Color', 'wt-widgets-elementor'),
					'type'    => Controls_Manager::COLOR,
					'condition' => array(
						'trips_type_design_grid' => array('design-2', 'design-4'),
						'show_trip_rating' => 'yes',
					),
				)
			);

			$this->add_responsive_control(
				'trip_rating_icon_size',
				array(
					'label'      => esc_html__('Size', 'wt-widgets-elementor'),
					'type'       => Controls_Manager::SLIDER,
					'size_units' => array('px', '%', 'rem', 'vw'),
					'range'      => array(
						'px'  => array(
							'min'  => 1,
							'max'  => 300,
							'step' => 1,
						),
						'%'   => array(
							'min'  => 1,
							'max'  => 100,
							'step' => 1,
						),
						'rem' => array(
							'min'  => 10,
							'max'  => 20,
							'step' => 1,
						),
						'vw'  => array(
							'min'  => 1,
							'max'  => 100,
							'step' => 1,
						),
					),
					'default'    => array(
						'unit' => 'px',
						'size' => 13,
					),
					'condition' => array(
						'trips_type_design_grid' => array('design-2', 'design-4'),
						'show_trip_rating' => 'yes',
					),
				)
			);

			$this->add_responsive_control(
				'show_trip_max_rating',
				array(
					'label'       => esc_html__('Show Trip Max Rating (out of 5)', 'wt-widgets-elementor'),
					'type'        => Controls_Manager::SWITCHER,
					'label_on'    => esc_html__('Show', 'wt-widgets-elementor'),
					'label_off'   => esc_html__('Hide', 'wt-widgets-elementor'),
					'default'     => 'yes',
					'label_block' => true,
					'condition' => array(
						'trips_type_design_grid' => array('design-2', 'design-4'),
						'show_trip_rating' => 'yes',
					),
				),
			);

			$this->end_controls_section();

			$this->start_controls_section(
				'trip_tag_content',
				array(
					'label'     => esc_html__('Trip Tag', 'wt-widgets-elementor'),
					'tab'       => Controls_Manager::TAB_CONTENT,
					'condition' => array(
						'trips_type_design_grid' => array('design-2', 'design-4'),
					),
				)
			);

			$this->add_responsive_control(
				'show_tags',
				array(
					'label'     => esc_html__('Show Tags', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::SWITCHER,
					'label_on'  => esc_html__('Show', 'wt-widgets-elementor'),
					'label_off' => esc_html__('Hide', 'wt-widgets-elementor'),
					'default'   => 'yes',
				),
			);

			$this->end_controls_section();

			$this->start_controls_section(
				'trip_excerpt_content',
				array(
					'label'     => esc_html__('Trip Excerpt', 'wt-widgets-elementor'),
					'tab'       => Controls_Manager::TAB_CONTENT,
					'condition' => array(
						'trips_type_design_grid' => 'design-2',
					),
				)
			);

			$this->add_responsive_control(
				'show_excerpt',
				array(
					'label'     => esc_html__('Show Excerpt', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::SWITCHER,
					'label_on'  => esc_html__('Show', 'wt-widgets-elementor'),
					'label_off' => esc_html__('Hide', 'wt-widgets-elementor'),
					'default'   => 'yes',
				),
			);
			$this->add_responsive_control(
				'trip_exerpt_length',
				array(
					'label'   => esc_html__('Excerpt Length', 'wt-widgets-elementor'),
					'type'    => Controls_Manager::NUMBER,
					'default' => 25,
					'min'     => 1,
					'max'     => 200,
					'step'    => 1,
				),
			);

			$this->end_controls_section();

			$this->start_controls_section(
				'trip_details_content',
				array(
					'label'     => esc_html__('Trip Details', 'wt-widgets-elementor'),
					'tab'       => Controls_Manager::TAB_CONTENT,
					'condition' => array(
						'trips_type_design_grid' => 'design-2',
					),
				)
			);

			$this->add_responsive_control(
				'show_trip_details',
				array(
					'label'     => esc_html__('Show Trip Details', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::SWITCHER,
					'label_on'  => esc_html__('Show', 'wt-widgets-elementor'),
					'label_off' => esc_html__('Hide', 'wt-widgets-elementor'),
					'default'   => 'yes',
				),
			);

			$this->add_responsive_control(
				'show_price_label',
				array(
					'label'     => esc_html__('Show Price Label', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::SWITCHER,
					'label_on'  => esc_html__('Show', 'wt-widgets-elementor'),
					'label_off' => esc_html__('Hide', 'wt-widgets-elementor'),
					'default'   => 'yes',
				),
			);

			$this->add_control(
				'price_label',
				array(
					'label'       => esc_html__('Price Label', 'wt-widgets-elementor'),
					'type'        => Controls_Manager::TEXT,
					'label_block' => true,
					'default'     => 'Starting From',
					'condition'   => array(
						'show_price_label' => 'yes',
					),
				)
			);

			$this->end_controls_section();

			$this->start_controls_section(
				'card_styles',
				array(
					'label'     => esc_html__('Card', 'wt-widgets-elementor'),
					'tab'       => Controls_Manager::TAB_STYLE,
					'condition' => array(
						'trips_type_design_grid' => array('design-2', 'design-3'),
					),
				)
			);

			$this->add_control(
				'card_margin',
				array(
					'label'      => esc_html__('Margin', 'wt-widgets-elementor'),
					'type'       => Controls_Manager::DIMENSIONS,
					'size_units' => array('px', '%', 'em', 'rem'),
					'selectors'  => array(
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
						'{{WRAPPER}} .wptravel-widget-trips-list.layout-three .wptravel-widget-trip-card' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
					),
				)
			);

			$this->add_control(
				'card_padding',
				array(
					'label'      => esc_html__('Padding', 'wt-widgets-elementor'),
					'type'       => Controls_Manager::DIMENSIONS,
					'size_units' => array('px', '%', 'em', 'rem'),
					'selectors'  => array(
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
						'{{WRAPPER}} .wptravel-widget-trips-list.layout-three .wptravel-widget-trip-card' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
					),
				)
			);

			$this->add_group_control(
				Group_Control_Border::get_type(),
				array(
					'name'     => 'card_border',
					'selector' => '{{WRAPPER}} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type, {{WRAPPER}} .wptravel-widget-trips-list.layout-three .wptravel-widget-trip-card',
				)
			);

			$this->add_control(
				'card_border_radius',
				array(
					'label'      => esc_html__('Border Radius', 'wt-widgets-elementor'),
					'type'       => Controls_Manager::DIMENSIONS,
					'size_units' => array('px', '%', 'em', 'rem'),
					'selectors'  => array(
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
						'{{WRAPPER}} .wptravel-widget-trips-list.layout-three .wptravel-widget-trip-card' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}} !important;',
					),
				)
			);

			$this->add_group_control(
				Group_Control_Box_Shadow::get_type(),
				array(
					'name'     => 'card_box_shadow',
					'selector' => '{{WRAPPER}} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type, {{WRAPPER}} .wptravel-widget-trips-list.layout-three .wptravel-widget-trip-card, {{WRAPPER}} #wptravel-widget-trips-list.wptravel-widget-wrapper.layout-three .wptravel-archive-wrapper.grid-view .wptravel-widget-trip-card',
				)
			);

			$this->add_responsive_control(
				'card_overflow',
				array(
					'label'     => esc_html__('Overflow', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::SELECT,
					'default'   => 'visible',
					'options'   => array(
						'visible' => esc_html__('Visible', 'wt-widgets-elementor'),
						'hidden'  => esc_html__('Hidden', 'wt-widgets-elementor'),
					),
					'selectors' => array(
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type' => 'overflow:{{VALUE}}',
						'{{WRAPPER}} .wptravel-widget-trips-list.layout-three .wptravel-widget-trip-card' => 'overflow:{{VALUE}}',
					),
				),
			);

			$this->end_controls_section();

			$this->start_controls_section(
				'card_body_styles',
				array(
					'label'     => esc_html__('Card Body', 'wt-widgets-elementor'),
					'tab'       => Controls_Manager::TAB_STYLE,
					'condition' => array(
						'trips_type_design_grid' => array('design-2', 'design-3'),
					),
				)
			);

			$this->add_control(
				'card_body_margin',
				array(
					'label'      => esc_html__('Margin', 'wt-widgets-elementor'),
					'type'       => Controls_Manager::DIMENSIONS,
					'size_units' => array('px', '%', 'em', 'rem'),
					'selectors'  => array(
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-body' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
						'{{WRAPPER}} .wptravel-widget-trips-list.layout-three .wptravel-widget-card-body' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
					),
				)
			);

			$this->add_control(
				'card_body_padding',
				array(
					'label'      => esc_html__('Padding', 'wt-widgets-elementor'),
					'type'       => Controls_Manager::DIMENSIONS,
					'size_units' => array('px', '%', 'em', 'rem'),
					'selectors'  => array(
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-body' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
						'{{WRAPPER}} .wptravel-widget-trips-list.layout-three .wptravel-widget-card-body' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}} !important;',
					),
				)
			);

			$this->add_group_control(
				Group_Control_Border::get_type(),
				array(
					'name'     => 'card_body_border',
					'selector' => '{{WRAPPER}} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-body, {{WRAPPER}} .wptravel-widget-trips-list.layout-three .wptravel-widget-card-body',
				)
			);

			$this->add_control(
				'card_body_border_radius',
				array(
					'label'      => esc_html__('Border Radius', 'wt-widgets-elementor'),
					'type'       => Controls_Manager::DIMENSIONS,
					'size_units' => array('px', '%', 'em', 'rem'),
					'selectors'  => array(
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-body' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
						'{{WRAPPER}} .wptravel-widget-trips-list.layout-three .wptravel-widget-card-body' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
					),
				)
			);

			$this->add_group_control(
				Group_Control_Box_Shadow::get_type(),
				array(
					'name'     => 'card_body_box_shadow',
					'selector' => '{{WRAPPER}} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-body, {{WRAPPER}} .wptravel-widget-trips-list.layout-three .wptravel-widget-card-body',
				)
			);

			$this->end_controls_section();

			$this->start_controls_section(
				'card_image_styles',
				array(
					'label'     => esc_html__('Card Image', 'wt-widgets-elementor'),
					'tab'       => Controls_Manager::TAB_STYLE,
					'condition' => array(
						'trips_type_design_grid' => 'design-2',
					),
				)
			);

			$this->add_control(
				'card_image_border_radius',
				array(
					'label'      => esc_html__('Border Radius', 'wt-widgets-elementor'),
					'type'       => Controls_Manager::DIMENSIONS,
					'size_units' => array('px', '%', 'em', 'rem'),
					'selectors'  => array(
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-img-container' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
					),
				)
			);

			$this->add_group_control(
				Group_Control_Box_Shadow::get_type(),
				array(
					'name'     => 'card_image_box_shadow',
					'selector' => '{{WRAPPER}} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-img-container',
				)
			);

			$this->add_responsive_control(
				'card_image_height',
				array(
					'label'      => esc_html__('Height', 'wt-widgets-elementor'),
					'type'       => Controls_Manager::SLIDER,
					'default'    => array(
						'size' => 300,
						'unit' => 'px',
					),
					'size_units' => array('px', '%', 'rem'),
					'range'      => array(
						'px'  => array(
							'min'  => 0,
							'max'  => 1000,
							'step' => 1,
						),
						'%'   => array(
							'min'  => 0,
							'max'  => 100,
							'step' => 1,
						),
						'rem' => array(
							'min'  => 0,
							'max'  => 100,
							'step' => 1,
						),
					),
					'selectors'  => array(
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-img-container' => 'height: {{SIZE}}{{UNIT}};',
					),
				)
			);

			$this->end_controls_section();

			$this->start_controls_section(
				'trip_sale_badge_styles',
				array(
					'label'     => esc_html__('Sale Badge', 'wt-widgets-elementor'),
					'tab'       => Controls_Manager::TAB_STYLE,
					'condition' => array(
						'trips_type_design_grid' => 'design-2',
					),
				)
			);

			$this->add_responsive_control(
				'trip_sale_badge_margin',
				array(
					'label'      => esc_html__('Margin', 'wt-widgets-elementor'),
					'type'       => Controls_Manager::DIMENSIONS,
					'size_units' => array('px', '%', 'em', 'rem'),
					'selectors'  => array(
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-img-container .wtwe-trips-by-type-discount' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
					),
				)
			);

			$this->add_responsive_control(
				'trip_sale_badge_padding',
				array(
					'label'      => esc_html__('Padding', 'wt-widgets-elementor'),
					'type'       => Controls_Manager::DIMENSIONS,
					'size_units' => array('px', '%', 'em', 'rem'),
					'selectors'  => array(
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-img-container .wtwe-trips-by-type-discount' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
					),
				)
			);

			$this->add_group_control(
				Group_Control_Background::get_type(),
				array(
					'name'     => 'trip_sale_badge_background',
					'types'    => array('classic', 'gradient' ),
					'selector' => '{{WRAPPER}} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-img-container .wtwe-trips-by-type-discount',
				)
			);

			$this->add_control(
				'trip_sale_badge_border_radius',
				array(
					'label'      => esc_html__('Border Radius', 'wt-widgets-elementor'),
					'type'       => Controls_Manager::DIMENSIONS,
					'size_units' => array('px', '%', 'em', 'rem'),
					'selectors'  => array(
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-img-container .wtwe-trips-by-type-discount' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
					),
				)
			);

			$this->add_control(
				'trip_sale_badge_hr',
				array(
					'type' => Controls_Manager::DIVIDER,
				)
			);

			$this->add_group_control(
				Group_Control_Typography::get_type(),
				array(
					'name'     => 'trip_sale_badge_typography',
					'selector' => '{{ WRAPPER }} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-img-container .wtwe-trips-by-type-discount',
				)
			);

			$this->add_group_control(
				Group_Control_Text_Stroke::get_type(),
				array(
					'name'     => 'trip_sale_badge_stroke',
					'selector' => '{{ WRAPPER }} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-img-container .wtwe-trips-by-type-discount',
				)
			);

			$this->add_group_control(
				Group_Control_Text_Shadow::get_type(),
				array(
					'name'     => 'trip_sale_badge_shadow',
					'selector' => '{{ WRAPPER }} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-img-container .wtwe-trips-by-type-discount',
				)
			);

			$this->end_controls_section();

			$this->start_controls_section(
				'card_trip_title_styles',
				array(
					'label'     => esc_html__('Trip Title', 'wt-widgets-elementor'),
					'tab'       => Controls_Manager::TAB_STYLE,
					'condition' => array(
						'trips_type_design_grid' => array('design-2', 'design-3'),
					),
				)
			);

			$this->add_control(
				'card_trip_title_color',
				array(
					'label'     => esc_html__('Text Color', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::COLOR,
					'selectors' => array(
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-grid-title' => 'color: {{VALUE}}',
						'{{WRAPPER}} .wptravel-widget-trips-list.layout-three .wptravel-widget-card-title a' => 'color: {{VALUE}}',
						'{{WRAPPER}} .wtwe-trips-layout-grid.design-2 .wtwe-trips-by-type-grid-title a' => 'color: {{VALUE}} !important',
					),
				),
			);
			$this->add_control(
				'card_trip_title_hover_color',
				array(
					'label'     => esc_html__('Text Hover Color', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::COLOR,
					'selectors' => array(
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-grid-title:hover' => 'color: {{VALUE}} !important',
						'{{WRAPPER}} .wptravel-widget-trips-list.layout-three .wptravel-widget-card-title a:hover' => 'color: {{VALUE}} !important',
						'{{WRAPPER}} .wtwe-trips-layout-grid.design-2 .wtwe-trips-by-type-grid-title a:hover' => 'color: {{VALUE}} !important',
					),
				),
			);

			$this->add_group_control(
				Group_Control_Typography::get_type(),
				array(
					'name'     => 'card_trip_title_typography',
					'selector' => '{{ WRAPPER }} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type-grid-title a, {{ WRAPPER }} .wptravel-widget-trips-list.layout-three .wptravel-widget-card-title a, {{WRAPPER}} .wtwe-trips-layout-grid.design-2 .wtwe-trips-by-type-grid-title a',
				)
			);

			$this->add_group_control(
				Group_Control_Text_Stroke::get_type(),
				array(
					'name'     => 'card_trip_title_stroke',
					'selector' => '{{ WRAPPER }} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-grid-title, {{ WRAPPER }} .wptravel-widget-trips-list.layout-three .wptravel-widget-card-title a, .wptravel-widget-card-title a, {{WRAPPER}} .wtwe-trips-layout-grid.design-2 .wtwe-trips-by-type-grid-title a',
				)
			);

			$this->add_group_control(
				Group_Control_Text_Shadow::get_type(),
				array(
					'name'     => 'card_trip_title_shadow',
					'selector' => '{{ WRAPPER }} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-grid-title, {{ WRAPPER }} .wptravel-widget-trips-list.layout-three .wptravel-widget-card-title a, .wptravel-widget-card-title a, {{WRAPPER}} .wtwe-trips-layout-grid.design-2 .wtwe-trips-by-type-grid-title a ',
				)
			);

			$this->end_controls_section();

			$this->start_controls_section(
				'card_trip_tag_styles',
				array(
					'label'     => esc_html__('Trip Tag', 'wt-widgets-elementor'),
					'tab'       => Controls_Manager::TAB_STYLE,
					'condition' => array(
						'trips_type_design_grid' => 'design-2',
					),
				)
			);

			$this->add_control(
				'card_trip_tag_padding',
				array(
					'label'      => esc_html__('Padding', 'wt-widgets-elementor'),
					'type'       => Controls_Manager::DIMENSIONS,
					'size_units' => array('px', '%', 'em', 'rem'),
					'selectors'  => array(
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-grid-trip-tag' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
					),
				)
			);

			$this->add_control(
				'card_trip_tag_color',
				array(
					'label'     => esc_html__('Text Color', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::COLOR,
					'default'   => '#fff',
					'selectors' => array(
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-grid-trip-tag' => 'color: {{VALUE}}',
					),
				),
			);

			$this->add_group_control(
				Group_Control_Typography::get_type(),
				array(
					'name'     => 'card_trip_tag_typography',
					'selector' => '{{ WRAPPER }} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-grid-trip-tag',
				)
			);

			$this->add_group_control(
				Group_Control_Text_Stroke::get_type(),
				array(
					'name'     => 'card_trip_tag_stroke',
					'selector' => '{{ WRAPPER }} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-grid-trip-tag',
				)
			);

			$this->add_group_control(
				Group_Control_Text_Shadow::get_type(),
				array(
					'name'     => 'card_trip_tag_shadow',
					'selector' => '{{ WRAPPER }} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-grid-trip-tag',
				)
			);

			$this->add_group_control(
				Group_Control_Background::get_type(),
				array(
					'name'     => 'card_trip_tag_background',
					'types'    => array('classic', 'gradient'),
					'selector' => '{{WRAPPER}} .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-inner-body .wtwe-trips-by-type-header .wtwe-trips-by-type-trip-category .wtwe-trips-by-type-grid-trip-tag',
				)
			);

			$this->add_control(
				'card_trip_tag_border_radius',
				array(
					'label'      => esc_html__('Border Radius', 'wt-widgets-elementor'),
					'type'       => Controls_Manager::DIMENSIONS,
					'size_units' => array('px', '%', 'em', 'rem'),
					'selectors'  => array(
						'{{WRAPPER}} .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-inner-body .wtwe-trips-by-type-header .wtwe-trips-by-type-trip-category .wtwe-trips-by-type-grid-trip-tag' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
					),
				)
			);

			$this->end_controls_section();

			$this->start_controls_section(
				'card_trip_rating_styles',
				array(
					'label'     => esc_html__('Trip Rating', 'wt-widgets-elementor'),
					'tab'       => Controls_Manager::TAB_STYLE,
					'condition' => array(
						'trips_type_design_grid' => 'design-2',
					),
				)
			);

			$this->add_control(
				'card_trip_rating_padding',
				array(
					'label'      => esc_html__('Padding', 'wt-widgets-elementor'),
					'type'       => Controls_Manager::DIMENSIONS,
					'size_units' => array('px', '%', 'em', 'rem'),
					'selectors'  => array(
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-header .wtwe-trips-by-type-inner-header .wtwe-trips-by-type-grid-trip-rating' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
					),
				)
			);

			$this->add_control(
				'card_trip_rating_color',
				array(
					'label'     => esc_html__('Text Color', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::COLOR,
					'default'   => '#fff',
					'selectors' => array(
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-header .wtwe-trips-by-type-inner-header .wtwe-trips-by-type-grid-trip-rating' => 'color: {{VALUE}}',
					),
				),
			);

			$this->add_group_control(
				Group_Control_Typography::get_type(),
				array(
					'name'     => 'card_trip_rating_typography',
					'selector' => '{{ WRAPPER }} .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-header .wtwe-trips-by-type-inner-header .wtwe-trips-by-type-grid-trip-rating',
				)
			);

			$this->add_group_control(
				Group_Control_Text_Stroke::get_type(),
				array(
					'name'     => 'card_trip_rating_stroke',
					'selector' => '{{ WRAPPER }} .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-header .wtwe-trips-by-type-inner-header .wtwe-trips-by-type-grid-trip-rating',
				)
			);

			$this->add_group_control(
				Group_Control_Text_Shadow::get_type(),
				array(
					'name'     => 'card_trip_rating_shadow',
					'selector' => '{{ WRAPPER }} .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-header .wtwe-trips-by-type-inner-header .wtwe-trips-by-type-grid-trip-rating',
				)
			);

			$this->add_group_control(
				Group_Control_Background::get_type(),
				array(
					'name'     => 'card_trip_rating_background',
					'types'    => array('classic', 'gradient'),
					'selector' => '{{WRAPPER}} .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-header .wtwe-trips-by-type-inner-header .wtwe-trips-by-type-grid-trip-rating',
				)
			);

			$this->add_control(
				'card_trip_rating_border_radius',
				array(
					'label'      => esc_html__('Border Radius', 'wt-widgets-elementor'),
					'type'       => Controls_Manager::DIMENSIONS,
					'size_units' => array('px', '%', 'em', 'rem'),
					'selectors'  => array(
						'{{WRAPPER}} .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-header .wtwe-trips-by-type-inner-header .wtwe-trips-by-type-grid-trip-rating' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
					),
				)
			);

			$this->end_controls_section();

			$this->start_controls_section(
				'card_trip_wishlist_styles',
				array(
					'label'     => esc_html__('Trip Wishlist', 'wt-widgets-elementor'),
					'tab'       => Controls_Manager::TAB_STYLE,
					'condition' => array(
						'trips_type_design_grid' => 'design-3',
					),
				)
			);
			$this->add_control(
				'card_trip_wishlist_color',
				array(
					'label'     => esc_html__('Color', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::COLOR,
					'default'   => '#777',
					'selectors' => array(
						'{{WRAPPER}} .wptravel-widget-trips-list.layout-three .wp-travel-add-to-wishlists i' => 'color: {{VALUE}}',
					),
				),
			);
			$this->add_control(
				'card_trip_wishlist_icon_size',
				[
					'label' => __('Icon Size', 'wt-widgets-elementor'),
					'type' => Controls_Manager::SLIDER,
					'size_units' => ['px', 'em', 'rem'],
					'range' => [
						'px' => [
							'min' => 10,
							'max' => 100,
						],
					],
					'selectors' => [
						'{{WRAPPER}} .wptravel-widget-trips-list.layout-three .wp-travel-add-to-wishlists i' => 'font-size: {{SIZE}}{{UNIT}} !important;',
					],
				]
			);

			$this->end_controls_section();


			$this->start_controls_section(
				'card_trip_excerpt_styles',
				array(
					'label'     => esc_html__('Trip Excerpt', 'wt-widgets-elementor'),
					'tab'       => Controls_Manager::TAB_STYLE,
					'condition' => array(
						'trips_type_design_grid' => array('design-2', 'design-3'),
					),
				)
			);

			$this->add_control(
				'card_trip_excerpt_color',
				array(
					'label'     => esc_html__('Text Color', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::COLOR,
					'default'   => '#777',
					'selectors' => array(
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-content .wtwe-trips-by-type-excerpt p' => 'color: {{VALUE}}',
						'{{WRAPPER}} .wptravel-widget-trips-list.layout-three .wptravel-widget-trip-excerpt' => 'color: {{VALUE}}',
					),
				),
			);

			$this->add_group_control(
				Group_Control_Typography::get_type(),
				array(
					'name'     => 'card_trip_excerpt_typography',
					'selector' => '{{ WRAPPER }} .wtwe-trips-layout-grid .wtwe-trips-by-type .wtwe-trips-by-type-excerpt p, {{ WRAPPER }} .wptravel-widget-trips-list.layout-three .wptravel-widget-trip-excerpt, {{ WRAPPER }} .wtwe-trips-layout-grid.design-2 .wtwe-trips-by-type-excerpt p',
					// 'selector' => '{{ WRAPPER }} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-content .wtwe-trips-by-type-excerpt p,{{ WRAPPER }} .wptravel-widget-trips-list.layout-three .wptravel-widget-trip-excerpt',
				)
			);

			$this->add_group_control(
				Group_Control_Text_Stroke::get_type(),
				array(
					'name'     => 'card_trip_excerpt_stroke',
					'selector' => '{{ WRAPPER }} .wtwe-trips-layout-grid .wtwe-trips-by-type .wtwe-trips-by-type-excerpt p',
				)
			);

			$this->add_group_control(
				Group_Control_Text_Shadow::get_type(),
				array(
					'name'     => 'card_trip_excerpt_shadow',
					'selector' => '{{ WRAPPER }} .wtwe-trips-layout-grid .wtwe-trips-by-type .wtwe-trips-by-type-excerpt p',
				)
			);

			$this->end_controls_section();

			$this->start_controls_section(
				'card_rating_color_design_three',
				array(
					'label'     => esc_html__('Trip Rating', 'wt-widgets-elementor'),
					'tab'       => Controls_Manager::TAB_STYLE,
					'condition' => array(
						'trips_type_design_grid' => 'design-3',
					),
				)
			);
			$this->add_control(
				'card_trip_rating_color_design_three',
				array(
					'label'     => esc_html__('Color', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::COLOR,
					'selectors' => array(
						'{{WRAPPER}} .wptravel-widget-trips-list.layout-three .wp-travel-average-review span' => 'color: {{VALUE}}',
						'{{WRAPPER}} .wptravel-widget-trips-list.layout-three .wp-travel-average-review:before' => 'color: {{VALUE}}',
					),
					'condition' => array(
						'trips_type_design_grid' => 'design-3',
					),
				),
			);
			$this->end_controls_section();

			$this->start_controls_section(
				'card_trip_details_styles',
				array(
					'label'     => esc_html__('Trip Details', 'wt-widgets-elementor'),
					'tab'       => Controls_Manager::TAB_STYLE,
					'condition' => array(
						'trips_type_design_grid' => 'design-2',
					),
				)
			);

			$this->add_control(
				'trip_details_pax_icon_color',
				array(
					'label' => 'Pax Icon Color',
					'type'  => Controls_Manager::COLOR,
				)
			);

			$this->add_control(
				'hr',
				array(
					'type' => Controls_Manager::DIVIDER,
				)
			);

			$this->add_control(
				'trip_details_duration_icon_color',
				array(
					'label' => 'Duration Icon Color',
					'type'  => Controls_Manager::COLOR,
				)
			);

			$this->end_controls_section();

			$this->start_controls_section(
				'card_trip_price_styles',
				array(
					'label'     => esc_html__('Trip Price', 'wt-widgets-elementor'),
					'tab'       => Controls_Manager::TAB_STYLE,
					'condition' => array(
						'trips_type_design_grid' => array('design-2', 'design-3'),
					),
				)
			);

			$this->add_control(
				'card_trip_price_label_color',
				array(
					'label'     => esc_html__('Price Label Text Color', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::COLOR,
					'default'   => '#000',
					'selectors' => array(
						'{{WRAPPER}} .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-footer .wtwe-trips-by-type-pricing .wtwe-trips-by-type-pricing-text' => 'color: {{VALUE}}',
						'{{WRAPPER}} .wptravel-widget-trips-list.layout-three .wptravel-widget-trip-offer-price' => 'color: {{VALUE}}',
					),
				),
			);

			$this->add_group_control(
				Group_Control_Typography::get_type(),
				array(
					'label'    => esc_html__('Price Label Typography', 'wt-widgets-elementor'),
					'name'     => 'card_trip_price_label_typography',
					'selector' => '{{ WRAPPER }} .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-footer .wtwe-trips-by-type-pricing .wtwe-trips-by-type-pricing-text, {{WRAPPER}} #wptravel-widget-trips-list.wptravel-widget-wrapper.layout-three .wptravel-archive-wrapper.grid-view .wptravel-widget-trip-card .wptravel-widget-card-body .wptravel-widget-card-footer .wptravel-widget-footer-right .wptravel-widget-trip-offer-price',
					'condition' => array(
						'trips_type_design_grid' => array('design-2', 'design-3'),
					),
				)
			);

			$this->add_control(
				'regular_card_trip_price_label_color',
				array(
					'label'     => esc_html__('Regular Price Color', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::COLOR,
					'selectors' => array(
						'{{WRAPPER}} #wptravel-widget-trips-list.wptravel-widget-wrapper.layout-three .wptravel-archive-wrapper.grid-view .wptravel-widget-trip-card .wptravel-widget-card-body .wptravel-widget-card-footer .wptravel-widget-footer-right .wptravel-widget-trip-original-price' => 'color: {{VALUE}}',
					),
					'condition' => array(
						'trips_type_design_grid' => 'design-3',
					),
				),
			);
			$this->add_group_control(
				Group_Control_Typography::get_type(),
				array(
					'label'    => esc_html__('Regular Price Typography', 'wt-widgets-elementor'),
					'name'     => 'orginal_card_trip_price_label_typography',
					'selector' => '{{WRAPPER}} #wptravel-widget-trips-list.wptravel-widget-wrapper.layout-three .wptravel-archive-wrapper.grid-view .wptravel-widget-trip-card .wptravel-widget-card-body .wptravel-widget-card-footer .wptravel-widget-footer-right .wptravel-widget-trip-original-price',
					'condition' => array(
						'trips_type_design_grid' => 'design-3',
					),
				)
			);

			$this->add_control(
				'card_trip_save_price_label__color',
				array(
					'label'     => esc_html__('Save Price Color', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::COLOR,
					'selectors' => array(
						'{{WRAPPER}} #wptravel-widget-trips-list.wptravel-widget-wrapper.layout-three .wptravel-archive-wrapper.grid-view .wptravel-widget-trip-card .wptravel-widget-card-body .wptravel-widget-card-footer .wptravel-widget-footer-right .wptravel-widget-trip-offer' => 'color: {{VALUE}} !important',
					),
					'condition' => array(
						'trips_type_design_grid' => 'design-3',
					),
				),
			);
			$this->add_control(
				'card_trip_save_price_label_background_color',
				array(
					'label'     => esc_html__('Save Price Background Color', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::COLOR,
					'selectors' => array(
						'{{WRAPPER}} #wptravel-widget-trips-list.wptravel-widget-wrapper.layout-three .wptravel-archive-wrapper.grid-view .wptravel-widget-trip-card .wptravel-widget-card-body .wptravel-widget-card-footer .wptravel-widget-footer-right .wptravel-widget-trip-offer' => 'background-color: {{VALUE}} !important',
					),
					'condition' => array(
						'trips_type_design_grid' => 'design-3',
					),
				),
			);
			$this->add_group_control(
				Group_Control_Typography::get_type(),
				array(
					'label'    => esc_html__('Save Price Typography', 'wt-widgets-elementor'),
					'name'     => 'save_label_typography',
					'selector' => '{{WRAPPER}} #wptravel-widget-trips-list.wptravel-widget-wrapper.layout-three .wptravel-archive-wrapper.grid-view .wptravel-widget-trip-card .wptravel-widget-card-body .wptravel-widget-card-footer .wptravel-widget-footer-right .wptravel-widget-trip-offer',
					'condition' => array(
						'trips_type_design_grid' => 'design-3',
					),
				)
			);

			$this->add_control(
				'card_trip_button_background_color',
				array(
					'label'     => esc_html__('Button Background Color', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::COLOR,
					'selectors' => array(
						'{{WRAPPER}} #wptravel-widget-trips-list.wptravel-widget-wrapper.layout-three .wptravel-archive-wrapper.grid-view .wptravel-widget-trip-card .wptravel-widget-card-body .wptravel-widget-card-footer .wptravel-widget-footer-left .wptravel-widget-trip-explore a button' => 'background-color: {{VALUE}} !important',
					),
					'condition' => array(
						'trips_type_design_grid' => 'design-3',
					),
				),
			);

			$this->add_control(
				'card_trip_button_color',
				array(
					'label'     => esc_html__('Button Color', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::COLOR,
					'selectors' => array(
						'{{WRAPPER}} #wptravel-widget-trips-list.wptravel-widget-wrapper.layout-three .wptravel-archive-wrapper.grid-view .wptravel-widget-trip-card .wptravel-widget-card-body .wptravel-widget-card-footer .wptravel-widget-footer-left .wptravel-widget-trip-explore a button' => 'color: {{VALUE}} !important',
					),
					'condition' => array(
						'trips_type_design_grid' => 'design-3',
					),
				),
			);

			$this->add_group_control(
				Group_Control_Text_Stroke::get_type(),
				array(
					'label'    => esc_html__('Price Label Stroke', 'wt-widgets-elementor'),
					'name'     => 'card_trip_price_label_stroke',
					'selector' => '{{ WRAPPER }} .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-footer .wtwe-trips-by-type-pricing .wtwe-trips-by-type-pricing-text',
					'condition' => array(
						'trips_type_design_grid' => 'design-2',
					),
				)
			);

			$this->add_group_control(
				Group_Control_Text_Shadow::get_type(),
				array(
					'label'    => esc_html__('Price Label Shadow', 'wt-widgets-elementor'),
					'name'     => 'card_trip_price_label_shadow',
					'selector' => '{{ WRAPPER }} .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-footer .wtwe-trips-by-type-pricing .wtwe-trips-by-type-pricing-text',
					'condition' => array(
						'trips_type_design_grid' => 'design-2',
					),
				)
			);

			$this->add_control(
				'price_hr',
				array(
					'type' => Controls_Manager::DIVIDER,
				)
			);

			$this->add_control(
				'card_trip_price_color',
				array(
					'label'     => esc_html__('Price Text Color', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::COLOR,
					'default'   => '#000',
					'selectors' => array(
						'{{WRAPPER}} .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-footer .wtwe-trips-by-type-pricing .wtwe-trips-by-type-price .wtwe-trips-by-type-regular-price' => 'color: {{VALUE}}',
					),
					'condition' => array(
						'trips_type_design_grid' => 'design-2',
					),
				),
			);

			$this->add_group_control(
				Group_Control_Typography::get_type(),
				array(
					'label'    => esc_html__('Price Text Typography', 'wt-widgets-elementor'),
					'name'     => 'card_trip_price_typography',
					'selector' => '{{ WRAPPER }} .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-footer .wtwe-trips-by-type-pricing .wtwe-trips-by-type-price .wtwe-trips-by-type-regular-price',
					'condition' => array(
						'trips_type_design_grid' => 'design-2',
					),
				)
			);

			$this->add_group_control(
				Group_Control_Text_Stroke::get_type(),
				array(
					'label'    => esc_html__('Price Text Stroke', 'wt-widgets-elementor'),
					'name'     => 'card_trip_price_stroke',
					'selector' => '{{ WRAPPER }} .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-footer .wtwe-trips-by-type-pricing .wtwe-trips-by-type-price .wtwe-trips-by-type-regular-price',
					'condition' => array(
						'trips_type_design_grid' => 'design-2',
					),
				)
			);

			$this->add_group_control(
				Group_Control_Text_Shadow::get_type(),
				array(
					'label'    => esc_html__('Price Text Shadow', 'wt-widgets-elementor'),
					'name'     => 'card_trip_price_shadow',
					'selector' => '{{ WRAPPER }} .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-footer .wtwe-trips-by-type-pricing .wtwe-trips-by-type-price .wtwe-trips-by-type-regular-price',
					'condition' => array(
						'trips_type_design_grid' => 'design-2',
					),
				)
			);

			$this->end_controls_section();


			$this->start_controls_section(
				'load_more',
				array(
					'label'     => esc_html__('Pagination ( Load More )', 'wt-widgets-elementor'),
					'tab'       => Controls_Manager::TAB_CONTENT,
					'condition' => array(
						'content_type' => array('itinerary_types', 'travel_locations', 'activity'),
					),
				)
			);

			$this->add_control(
				'show_load_more_btn',
				array(
					'label'     => esc_html__('Show Load More Button', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::SWITCHER,
					'label_on'  => esc_html__('Show', 'wt-widgets-elementor'),
					'label_off' => esc_html__('Hide', 'wt-widgets-elementor'),
					'default'   => 'no',
				),
			);

			$this->add_control(
				'load_more_label',
				array(
					'label'       => esc_html__('Load More Button Label', 'wt-widgets-elementor'),
					'type'        => Controls_Manager::TEXT,
					'label_block' => true,
					'default'     => esc_html__('Load More', 'wt-widgets-elementor'),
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

			if ($settings['content_type'] == 'trips_ids') {
				$query = new WP_Query(
					array(
						'posts_per_page' => $settings['trips_count'],
						'post_type'      => 'itineraries',
						'post_status'    => 'publish',
						'post__in'       => $settings['trips_ids'],
						'orderby'        => $settings['content_type_sorting_orderby'],
						'order'          => $settings['content_type_sorting_order'],
					)
				);
			} elseif ($settings['content_type'] == 'featured_trips') {
				$query = new WP_Query(
					array(
						'posts_per_page' => $settings['trips_count'],
						'meta_key'       => 'wp_travel_featured',
						'meta_value'     => 'yes',
						'post_type'      => 'itineraries',
						'post_status'    => 'publish',
						'orderby'        => $settings['content_type_sorting_orderby'],
						'order'          => $settings['content_type_sorting_order'],
					)
				);
			} else {
				$query_term = '';

				if ($settings['content_type'] == 'itinerary_types') {
					$query_term = $settings['trips_type'];
				} elseif ($settings['content_type'] == 'travel_locations') {
					$query_term = $settings['trips_destination'];
				} elseif ($settings['content_type'] == 'activity') {
					$query_term = $settings['trips_activity'];
				}
				$query = new WP_Query(
					array(
						'posts_per_page' => $settings['trips_count'],
						'offset'         => 0,
						'orderby'        => $settings['content_type_sorting_orderby'],
						'order'          => $settings['content_type_sorting_order'],
						'post_type'      => 'itineraries',
						'post_status'    => 'publish',
						// 'suppress_filters' => true,
						'tax_query'      => array(
							array(
								'taxonomy' => $settings['content_type'],
								'field'    => 'term_id',
								'terms'    => $query_term,
							),
						),
					)
				);
			}

			if ($settings['content_type'] == 'inherit') {
				global $wp_query;
				$query = $wp_query;
			}
	
			?>
			<div id="wp-travel-trip-grid"
				data-type="grid"
				data-setting="<?php echo esc_attr( wp_json_encode( $settings ) ); ?>"
				data-posts_per_page="<?php echo esc_attr($settings['trips_count']); ?>"
				data-orderby="<?php echo esc_attr($settings['content_type_sorting_orderby']); ?>"
				data-order="<?php echo esc_attr($settings['content_type_sorting_order']); ?>"
				data-content_type="<?php echo esc_attr($settings['content_type']); ?>"
				data-query_term="<?php echo esc_attr(is_array($query_term) ? implode(',', $query_term) : $query_term); ?>"
			>
			<?php
			if ($settings['trips_type_design_grid'] == 'design-2') :
				include(WTWE_PLUGIN_PATH . '/inc/widgets/layouts/grid-layouts/trip-by-type-design-two.php');
			endif;

			if ($settings['trips_type_design_grid'] == 'design-3') :
				include(WTWE_PLUGIN_PATH . '/inc/widgets/layouts/grid-layouts/trip-by-type-design-three.php');
			endif;

			if ($settings['trips_type_design_grid'] == 'design-1') :
				include(WTWE_PLUGIN_PATH . '/inc/widgets/layouts/grid-layouts/trip-by-type-design-one.php');
			endif;
			if ($settings['trips_type_design_grid'] == 'design-4') :
				include(WTWE_PLUGIN_PATH . '/inc/widgets/layouts/grid-layouts/trip-by-type-design-four.php');
			endif;

			if ($settings['trips_type_design_grid'] == 'design-5') :
				include(WTWE_PLUGIN_PATH . '/inc/widgets/layouts/grid-layouts/trip-by-type-design-five.php');
			endif;

			if ($settings['trips_type_design_grid'] == 'design-6') :
				include(WTWE_PLUGIN_PATH . '/inc/widgets/layouts/grid-layouts/trip-by-type-design-six.php');
			endif;

			if ( $settings['trips_type_design_grid'] == 'custom-layout' ) {
				include(WTWE_PLUGIN_PATH . '/inc/widgets/layouts/grid-layouts/trip-by-type-custom.php');
				
			}
			?>
			<?php if ($settings['show_load_more_btn'] == 'yes') : ?>
				<div class="load-more-btn-wrapper" style="text-align: center; margin-top: 30px;">
					<button id="load-more-trips" class="btn-load-more" data-offset="<?php echo esc_attr($settings['trips_count']); ?>" data-label="<?php echo esc_attr( $settings['load_more_label'] ); ?>">
						<?php echo esc_html( $settings['load_more_label'] ); ?>
					</button>
				</div>
				
			<?php endif; ?>
			
			</div>
			<?php
			
		}

	}
}
