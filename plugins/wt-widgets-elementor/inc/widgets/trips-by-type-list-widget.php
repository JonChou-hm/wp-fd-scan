<?php

/**
 * Trips By Type List class.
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
defined( 'ABSPATH' ) || exit;

/**
 * Trips By Type widget class.
 *
 * @since 1.0.0
 */
if ( ! class_exists( 'WTWE_Trips_By_Type_List' ) ) {
	class WTWE_Trips_By_Type_List extends Widget_Base {

		/**
		 * Class constructor.
		 *
		 * @param array $data Widget data.
		 * @param array $args Widget arguments.
		 */
		public function __construct( $data = array(), $args = null ) {
			parent::__construct( $data, $args );
			$prefixed = defined( WP_DEBUG ) ? '.min' : '';
			wp_register_style( 'trips-by-type-list', plugins_url( 'assets/css/trips-by-type-list' . $prefixed . '.css', WTWE_PLUGIN_FILE ), array() );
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
		public function get_name() {
			return 'wp-travel-trip-by-type-list';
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
		public function get_title() {
			return esc_html__( 'Trips By Type ( List )', 'wt-widgets-elementor' );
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
		public function get_icon() {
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
		public function get_categories() {
			return array( 'wp-travel' );
		}

		/**
		 * Enqueue styles.
		 */
		public function get_style_depends() {
			return array( 'trips-by-type-list' );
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
		public function wtwe_handle_content_type( $content_type ) {
			$content = array();
			$terms   = get_terms(
				array(
					'taxonomy'   => $content_type,
					'hide_empty' => false,
				)
			);

			if ( is_array( $terms ) && count( $terms ) > 0 ) {
				foreach ( $terms as $key => $term ) {
					$id             = ! empty( $term->term_id ) ? $term->term_id : '';
					$content[ $id ] = ! empty( $term->name ) ? $term->name : '';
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
		protected function _register_controls() {
			$get_trips = get_posts(
				array(
					'post_type'   => 'itineraries',
					'numberposts' => -1,
				)
			);

			$trips_ids = array();
			foreach ( $get_trips as $trip ) {
				$trips_ids[ $trip->ID ] = $trip->post_title;
			}

			$this->start_controls_section(
				'general_content',
				array(
					'label' => esc_html__( 'General', 'wt-widgets-elementor' ),
					'tab'   => Controls_Manager::TAB_CONTENT,
				)
			);

			$this->add_responsive_control(
				'trips_type_design',
				array(
					'label'   => esc_html__( 'Design', 'wt-widgets-elementor' ),
					'type'    => Controls_Manager::SELECT,
					'default' => 'design-1',
					'options' => array(
						'design-1' => esc_html__( 'Design 1', 'wt-widgets-elementor' ),
						'design-2' => esc_html__( 'Design 2', 'wt-widgets-elementor' ),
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
						'trips_type_design' => 'custom-layout',
					),
					'description' => __( 'Enter the Elementor template ID.', 'wt-widgets-elementor' ),
				)
			);

			$this->add_control(
				'content_type',
				array(
					'label'   => esc_html__( 'Content Type', 'wt-widgets-elementor' ),
					'type'    => Controls_Manager::SELECT,
					'default' => 'trips_ids',
					'options' => array(
						'trips_ids'        => esc_html__( 'Trips', 'wt-widgets-elementor' ),
						'featured_trips'   => esc_html__( 'Featured Trips', 'wt-widgets-elementor' ),
						'itinerary_types'  => esc_html__( 'Trip Types', 'wt-widgets-elementor' ),
						'travel_locations' => esc_html__( 'Trip Destinations', 'wt-widgets-elementor' ),
						'activity'         => esc_html__( 'Activity', 'wt-widgets-elementor' ),
					),
				)
			);

			$this->add_control(
				'trips_ids',
				array(
					'label'     => esc_html__( 'Select Trips', 'wt-widgets-elementor' ),
					'type'      => Controls_Manager::SELECT2,
					'multiple'  => true,
					'default'   => array_keys( array_slice( $trips_ids, 0, 3, true ) ),
					'options'   => $trips_ids,
					'condition' => array(
						'content_type' => 'trips_ids',
					),
				)
			);

			$this->add_control(
				'trips_type',
				array(
					'label'     => esc_html__( 'Select Trips Type', 'wt-widgets-elementor' ),
					'type'      => Controls_Manager::SELECT,
					'default'   => esc_html( array_key_first( self::wtwe_handle_content_type( 'itinerary_types' ) ) ),
					'options'   => self::wtwe_handle_content_type( 'itinerary_types' ),
					'condition' => array(
						'content_type' => 'itinerary_types',
					),
				)
			);

			$this->add_control(
				'trips_destination',
				array(
					'label'     => esc_html__( 'Select Trips Destination', 'wt-widgets-elementor' ),
					'type'      => Controls_Manager::SELECT,
					'default'   => esc_html( array_key_first( self::wtwe_handle_content_type( 'travel_locations' ) ) ),
					'options'   => self::wtwe_handle_content_type( 'travel_locations' ),
					'condition' => array(
						'content_type' => 'travel_locations',
					),
				)
			);

			$this->add_control(
				'trips_activity',
				array(
					'label'     => esc_html__( 'Select Trips Activity', 'wt-widgets-elementor' ),
					'type'      => Controls_Manager::SELECT,
					'default'   => esc_html( array_key_first( self::wtwe_handle_content_type( 'activity' ) ) ),
					'options'   => self::wtwe_handle_content_type( 'activity' ),
					'condition' => array(
						'content_type' => 'activity',
					),
				)
			);

			$this->add_responsive_control(
				'trips_count',
				array(
					'label'   => esc_html__( 'Trips To Show', 'wt-widgets-elementor' ),
					'type'    => Controls_Manager::NUMBER,
					'default' => 3,
					'min'     => 1,
					'max'     => 99,
					'step'    => 1,
				),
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

			$this->add_responsive_control(
				'trips_type_layout',
				array(
					'label'     => esc_html__( 'Layout', 'wt-widgets-elementor' ),
					'type'      => Controls_Manager::SELECT,
					'default'   => 'flex',
					'options'   => array(
						'flex' => esc_html__( 'List', 'wt-widgets-elementor' ),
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
				'trips_gap',
				array(
					'label'      => esc_html__( 'Cards spacing', 'wt-widgets-elementor' ),
					'type'       => Controls_Manager::SLIDER,
					'default'    => array(
						'size' => 20,
						'unit' => 'px',
					),
					'size_units' => array( 'px', 'rem' ),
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
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper.design-1 .wptravel-archive-wrapper .wtwe-elementor-manage-controlClass' => 'gap: {{SIZE}}{{UNIT}};',
					),

				)
			);

			$this->end_controls_section();

			$this->start_controls_section(
				'card_content',
				array(
					'label' => esc_html__( 'Card', 'wt-widgets-elementor' ),
					'tab'   => Controls_Manager::TAB_CONTENT,
				)
			);

			$this->add_responsive_control(
				'card_width',
				array(
					'label'      => esc_html__( 'Width', 'wt-widgets-elementor' ),
					'type'       => Controls_Manager::SLIDER,
					'size_units' => array( 'px', '%', 'vw' ),
					'range'      => array(
						'px' => array(
							'min' => 0,
							'max' => 2048,
						),
						'%'  => array(
							'min' => 0,
							'max' => 100,
						),
					),
					'selectors'  => array(
						'{{WRAPPER}} .wtwe-trips-by-type' => 'width: {{SIZE}}{{UNIT}};',
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper.design-1 .wptravel-archive-wrapper.list-view' => 'width: {{SIZE}}{{UNIT}};',
					),
				)
			);

			$this->add_responsive_control(
				'card_direction',
				array(
					'label'     => esc_html__( 'Direction', 'wt-widgets-elementor' ),
					'type'      => Controls_Manager::SELECT,
					'default'   => 'row',
					'options'   => array(
						'row'            => esc_html__( 'Row', 'wt-widgets-elementor' ),
						'column'         => esc_html__( 'Column', 'wt-widgets-elementor' ),
						'row-reverse'    => esc_html__( 'Row Reverse', 'wt-widgets-elementor' ),
						'column-reverse' => esc_html__( 'Column Reverse', 'wt-widgets-elementor' ),
					),
					'selectors' => array(
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type' => 'flex-direction: {{VALUE}}',
					),
					'condition' => array(
						'trips_type_design' => 'design-2',
					),
				)
			);

			$this->end_controls_section();

			$this->start_controls_section(
				'card_image_content',
				array(
					'label' => esc_html__( 'Card Image', 'wt-widgets-elementor' ),
					'tab'   => Controls_Manager::TAB_CONTENT,
				)
			);

			$this->add_responsive_control(
				'show_image',
				array(
					'label'     => esc_html__( 'Show Image', 'wt-widgets-elementor' ),
					'type'      => Controls_Manager::SWITCHER,
					'label_on'  => esc_html__( 'Show', 'wt-widgets-elementor' ),
					'label_off' => esc_html__( 'Hide', 'wt-widgets-elementor' ),
					'default'   => 'yes',
				),
			);

			$this->add_responsive_control(
				'image_width',
				array(
					'label'      => esc_html__( 'Width', 'wt-widgets-elementor' ),
					'type'       => Controls_Manager::SLIDER,
					'size_units' => array( 'px', '%', 'vw' ),
					'range'      => array(
						'px' => array(
							'min' => 0,
							'max' => 2048,
						),
						'%'  => array(
							'min' => 0,
							'max' => 100,
						),
					),
					'selectors'  => array(
						'{{WRAPPER}} .wtwe-trips-by-type .wtwe-trips-by-type-img-container' => 'width: {{SIZE}}{{UNIT}};',
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper.design-1 .wptravel-archive-wrapper.list-view .view-box .view-image' => 'width: {{SIZE}}{{UNIT}};',
					),
				)
			);

			$this->end_controls_section();

			$this->start_controls_section(
				'card_body_content',
				array(
					'label' => esc_html__( 'Card Body', 'wt-widgets-elementor' ),
					'tab'   => Controls_Manager::TAB_CONTENT,
				)
			);

			$this->add_responsive_control(
				'show_body',
				array(
					'label'     => esc_html__( 'Show Body', 'wt-widgets-elementor' ),
					'type'      => Controls_Manager::SWITCHER,
					'label_on'  => esc_html__( 'Show', 'wt-widgets-elementor' ),
					'label_off' => esc_html__( 'Hide', 'wt-widgets-elementor' ),
					'default'   => 'yes',
				),
			);

			$this->add_responsive_control(
				'body_width',
				array(
					'label'      => esc_html__( 'Width', 'wt-widgets-elementor' ),
					'type'       => Controls_Manager::SLIDER,
					'size_units' => array( 'px', '%', 'vw' ),
					'range'      => array(
						'px' => array(
							'min' => 0,
							'max' => 2048,
						),
						'%'  => array(
							'min' => 0,
							'max' => 100,
						),
						'vw' => array(
							'min' => 0,
							'max' => 100,
						),
					),
					'selectors'  => array(
						'{{WRAPPER}} .wtwe-trips-by-type .wtwe-trips-by-type-body' => 'width: {{SIZE}}{{UNIT}};',
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper.design-1 .wptravel-archive-wrapper.list-view .view-box .view-content' => 'width: {{SIZE}}{{UNIT}};',
					),
				)
			);

			$this->end_controls_section();

			$this->start_controls_section(
				'card_trip_sale_badge_content',
				array(
					'label' => esc_html__( 'Sale Badge', 'wt-widgets-elementor' ),
					'tab'   => Controls_Manager::TAB_CONTENT,
				)
			);

			$this->add_responsive_control(
				'show_trip_sale_badge',
				array(
					'label'     => esc_html__( 'Show Sale Badge', 'wt-widgets-elementor' ),
					'type'      => Controls_Manager::SWITCHER,
					'label_on'  => esc_html__( 'Show', 'wt-widgets-elementor' ),
					'label_off' => esc_html__( 'Hide', 'wt-widgets-elementor' ),
					'default'   => 'yes',
				),
			);

			$this->add_control(
				'show_trip_minimal_badge',
				array(
					'label'     => esc_html__( 'Minimal Badge', 'wt-widgets-elementor' ),
					'type'      => Controls_Manager::SWITCHER,
					'label_on'  => esc_html__( 'On', 'wt-widgets-elementor' ),
					'label_off' => esc_html__( 'Off', 'wt-widgets-elementor' ),
					'default'   => 'yes',
					'condition' => array(
						'trips_type_design' => 'design-2',
					),
				),
			);

			$this->add_control(
				'minimal_badge_custom_text',
				array(
					'label'       => esc_html__( 'Custom Text', 'wt-widgets-elementor' ),
					'type'        => Controls_Manager::TEXT,
					'label_block' => true,
					'default'     => 'Sale',
					'condition'   => array(
						'trips_type_design' => 'design-2',
					),
				)
			);

			$this->add_responsive_control(
				'trip_sale_badge_location',
				array(
					'label'     => esc_html__( 'Badge Location', 'wt-widgets-elementor' ),
					'type'      => Controls_Manager::SELECT,
					'default'   => 'top:0;left:0;',
					'options'   => array(
						'top:0;right:0;'    => esc_html__( 'Top Right', 'wt-widgets-elementor' ),
						'bottom:0;right:0;' => esc_html__( 'Bottom Right', 'wt-widgets-elementor' ),
						'top:0;left:0;'     => esc_html__( 'Top Left', 'wt-widgets-elementor' ),
						'bottom:0;left:0'   => esc_html__( 'Bottom Left', 'wt-widgets-elementor' ),
					),
					'selectors' => array(
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-img-container .wtwe-trips-by-type-discount' => '{{VALUE}}',
					),
					'condition' => array(
						'trips_type_design' => 'design-2',
					),
				)
			);

			$this->end_controls_section();

			$this->start_controls_section(
				'card_trip_title_content',
				array(
					'label' => esc_html__( 'Trip Title', 'wt-widgets-elementor' ),
					'tab'   => Controls_Manager::TAB_CONTENT,
				)
			);

			$this->add_responsive_control(
				'show_trip_title',
				array(
					'label'     => esc_html__( 'Show Trip Title', 'wt-widgets-elementor' ),
					'type'      => Controls_Manager::SWITCHER,
					'label_on'  => esc_html__( 'Show', 'wt-widgets-elementor' ),
					'label_off' => esc_html__( 'Hide', 'wt-widgets-elementor' ),
					'default'   => 'yes',
				),
			);

			$this->add_responsive_control(
				'card_trip_title_position',
				array(
					'label'     => esc_html__( 'Title Position', 'wt-widgets-elementor' ),
					'type'      => Controls_Manager::SELECT,
					'default'   => 'row',
					'options'   => array(
						'row-reverse' => esc_html__( 'Right', 'wt-widgets-elementor' ),
						'row'         => esc_html__( 'Left', 'wt-widgets-elementor' ),
					),
					'selectors' => array(
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-header .wtwe-trips-by-type-inner-header' => 'flex-direction: {{VALUE}}',
					),
					'condition' => array(
						'trips_type_design' => 'design-2',
					),
				)
			);

			$this->end_controls_section();

			$this->start_controls_section(
				'card_trip_rating_content',
				array(
					'label' => esc_html__( 'Trip Rating', 'wt-widgets-elementor' ),
					'tab'   => Controls_Manager::TAB_CONTENT,
				)
			);

			$this->add_responsive_control(
				'show_trip_rating',
				array(
					'label'     => esc_html__( 'Show Trip Rating', 'wt-widgets-elementor' ),
					'type'      => Controls_Manager::SWITCHER,
					'label_on'  => esc_html__( 'Show', 'wt-widgets-elementor' ),
					'label_off' => esc_html__( 'Hide', 'wt-widgets-elementor' ),
					'default'   => 'yes',
				),
			);

			$this->add_control(
				'trip_rating_icon',
				array(
					'label'       => esc_html__( 'Rating Icon', 'wt-widgets-elementor' ),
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
					'condition'   => array(
						'trips_type_design' => 'design-2',
					),
				)
			);

			$this->add_responsive_control(
				'show_trip_rating_icon',
				array(
					'label'     => esc_html__( 'Show Rating Icon', 'wt-widgets-elementor' ),
					'type'      => Controls_Manager::SWITCHER,
					'label_on'  => esc_html__( 'Show', 'wt-widgets-elementor' ),
					'label_off' => esc_html__( 'Hide', 'wt-widgets-elementor' ),
					'default'   => 'yes',
					'condition' => array(
						'trips_type_design' => 'design-2',
					),
				),
			);

			$this->add_control(
				'trip_rating_icon_color',
				array(
					'label'     => 'Icon Color',
					'type'      => Controls_Manager::COLOR,
					'default'   => '#fff',
					'condition' => array(
						'trips_type_design' => 'design-2',
					),
				)
			);

			$this->add_responsive_control(
				'trip_rating_icon_size',
				array(
					'label'      => 'Size',
					'type'       => Controls_Manager::SLIDER,
					'size_units' => array( 'px', '%', 'rem', 'vw' ),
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
					'condition'  => array(
						'trips_type_design' => 'design-2',
					),
				)
			);

			$this->add_responsive_control(
				'show_trip_max_rating',
				array(
					'label'       => esc_html__( 'Show Trip Max Rating (out of 5)', 'wt-widgets-elementor' ),
					'type'        => Controls_Manager::SWITCHER,
					'label_on'    => esc_html__( 'Show', 'wt-widgets-elementor' ),
					'label_off'   => esc_html__( 'Hide', 'wt-widgets-elementor' ),
					'default'     => 'yes',
					'label_block' => true,
					'condition'   => array(
						'trips_type_design' => 'design-2',
					),
				),
			);

			$this->end_controls_section();

			$this->start_controls_section(
				'trip_tag_content',
				array(
					'label'     => esc_html__( 'Trip Tag', 'wt-widgets-elementor' ),
					'tab'       => Controls_Manager::TAB_CONTENT,
					'condition' => array(
						'trips_type_design' => 'design-2',
					),
				)
			);

			$this->add_responsive_control(
				'show_tags',
				array(
					'label'     => esc_html__( 'Show Tags', 'wt-widgets-elementor' ),
					'type'      => Controls_Manager::SWITCHER,
					'label_on'  => esc_html__( 'Show', 'wt-widgets-elementor' ),
					'label_off' => esc_html__( 'Hide', 'wt-widgets-elementor' ),
					'default'   => 'yes',
				),
			);

			$this->end_controls_section();

			$this->start_controls_section(
				'trip_excerpt_content',
				array(
					'label' => esc_html__( 'Trip Excerpt', 'wt-widgets-elementor' ),
					'tab'   => Controls_Manager::TAB_CONTENT,
				)
			);

			$this->add_responsive_control(
				'show_excerpt',
				array(
					'label'     => esc_html__( 'Show Excerpt', 'wt-widgets-elementor' ),
					'type'      => Controls_Manager::SWITCHER,
					'label_on'  => esc_html__( 'Show', 'wt-widgets-elementor' ),
					'label_off' => esc_html__( 'Hide', 'wt-widgets-elementor' ),
					'default'   => 'yes',
				),
			);
			$this->add_responsive_control(
				'trip_exerpt_length',
				array(
					'label'     => esc_html__( 'Excerpt Length', 'wt-widgets-elementor' ),
					'type'      => Controls_Manager::NUMBER,
					'default'   => 25,
					'min'       => 1,
					'max'       => 200,
					'step'      => 1,
					'condition' => array(
						'trips_type_design' => 'design-2',
					),
				),
			);

			$this->end_controls_section();

			$this->start_controls_section(
				'trip_details_content',
				array(
					'label' => esc_html__( 'Trip Details', 'wt-widgets-elementor' ),
					'tab'   => Controls_Manager::TAB_CONTENT,
				)
			);

			$this->add_responsive_control(
				'show_trip_details',
				array(
					'label'     => esc_html__( 'Show Trip Details', 'wt-widgets-elementor' ),
					'type'      => Controls_Manager::SWITCHER,
					'label_on'  => esc_html__( 'Show', 'wt-widgets-elementor' ),
					'label_off' => esc_html__( 'Hide', 'wt-widgets-elementor' ),
					'default'   => 'yes',
				),
			);

			$this->add_responsive_control(
				'show_price_label',
				array(
					'label'     => esc_html__( 'Show Price Label', 'wt-widgets-elementor' ),
					'type'      => Controls_Manager::SWITCHER,
					'label_on'  => esc_html__( 'Show', 'wt-widgets-elementor' ),
					'label_off' => esc_html__( 'Hide', 'wt-widgets-elementor' ),
					'default'   => 'yes',
					'condition' => array(
						'trips_type_design' => 'design-2',
					),
				),
			);

			$this->add_responsive_control(
				'show_price',
				array(
					'label'     => esc_html__( 'Show Price', 'wt-widgets-elementor' ),
					'type'      => Controls_Manager::SWITCHER,
					'label_on'  => esc_html__( 'Show', 'wt-widgets-elementor' ),
					'label_off' => esc_html__( 'Hide', 'wt-widgets-elementor' ),
					'default'   => 'yes',
					'condition' => array(
						'trips_type_design' => 'design-2',
					),
				),
			);

			$this->add_control(
				'price_label',
				array(
					'label'       => esc_html__( 'Price Label', 'wt-widgets-elementor' ),
					'type'        => Controls_Manager::TEXT,
					'label_block' => true,
					'default'     => 'Starting From',
					'condition'   => array(
						'show_price_label'  => 'yes',
						'trips_type_design' => 'design-2',
					),
				)
			);

			$this->add_responsive_control(
				'card_price_position',
				array(
					'label'     => esc_html__( 'Price Position', 'wt-widgets-elementor' ),
					'type'      => Controls_Manager::SELECT,
					'default'   => 'row',
					'options'   => array(
						'row'         => esc_html__( 'Right', 'wt-widgets-elementor' ),
						'row-reverse' => esc_html__( 'Left', 'wt-widgets-elementor' ),
					),
					'selectors' => array(
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-footer' => 'flex-direction: {{VALUE}}',
					),
					'condition' => array(
						'trips_type_design' => 'design-2',
					),
				)
			);

			$this->end_controls_section();

			$this->start_controls_section(
				'card_styles',
				array(
					'label' => esc_html__( 'Card', 'wt-widgets-elementor' ),
					'tab'   => Controls_Manager::TAB_STYLE,
				)
			);

			$this->add_control(
				'card_margin',
				array(
					'label'      => esc_html__( 'Margin', 'wt-widgets-elementor' ),
					'type'       => Controls_Manager::DIMENSIONS,
					'size_units' => array( 'px', '%', 'em', 'rem' ),
					'selectors'  => array(
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper.design-1 .view-box'  => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
					),
				)
			);

			$this->add_control(
				'card_padding',
				array(
					'label'      => esc_html__( 'Padding', 'wt-widgets-elementor' ),
					'type'       => Controls_Manager::DIMENSIONS,
					'size_units' => array( 'px', '%', 'em', 'rem' ),
					'selectors'  => array(
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper.design-1 .view-box'  => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
					),
				)
			);

			$this->add_group_control(
				Group_Control_Border::get_type(),
				array(
					'name'     => 'card_border',
					'selector' => '{{WRAPPER}} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type, {{WRAPPER}} .wtwe-trips-by-type-wrapper.design-1 .view-box',
				)
			);

			$this->add_control(
				'card_border_radius',
				array(
					'label'      => esc_html__( 'Border Radius', 'wt-widgets-elementor' ),
					'type'       => Controls_Manager::DIMENSIONS,
					'size_units' => array( 'px', '%', 'em', 'rem' ),
					'selectors'  => array(
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper.design-1 .view-box'  => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',

					),
				)
			);

			$this->add_group_control(
				Group_Control_Box_Shadow::get_type(),
				array(
					'name'     => 'card_box_shadow',
					'selector' => '{{WRAPPER}} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type, {{WRAPPER}} .wtwe-trips-by-type-wrapper.design-1 .view-box',
				)
			);

			$this->add_responsive_control(
				'card_overflow',
				array(
					'label'     => esc_html__( 'Overflow', 'wt-widgets-elementor' ),
					'type'      => Controls_Manager::SELECT,
					'default'   => 'visible',
					'options'   => array(
						'visible' => esc_html__( 'Visible', 'wt-widgets-elementor' ),
						'hidden'  => esc_html__( 'Hidden', 'wt-widgets-elementor' ),
					),
					'selectors' => array(
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type' => 'overflow:{{VALUE}}',
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper.design-1 .view-box'  => 'overflow:{{VALUE}}',

					),
				),
			);

			$this->end_controls_section();

			$this->start_controls_section(
				'card_body_styles',
				array(
					'label' => esc_html__( 'Card Body', 'wt-widgets-elementor' ),
					'tab'   => Controls_Manager::TAB_STYLE,
				)
			);

			$this->add_control(
				'card_body_margin',
				array(
					'label'      => esc_html__( 'Margin', 'wt-widgets-elementor' ),
					'type'       => Controls_Manager::DIMENSIONS,
					'size_units' => array( 'px', '%', 'em', 'rem' ),
					'selectors'  => array(
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-body' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper.design-1 .view-box .view-content' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',

					),
				)
			);

			$this->add_control(
				'card_body_padding',
				array(
					'label'      => esc_html__( 'Padding', 'wt-widgets-elementor' ),
					'type'       => Controls_Manager::DIMENSIONS,
					'size_units' => array( 'px', '%', 'em', 'rem' ),
					'selectors'  => array(
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-body' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper.design-1 .view-box .view-content' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',

					),
				)
			);

			$this->add_group_control(
				Group_Control_Border::get_type(),
				array(
					'name'     => 'card_body_border',
					'selector' => '{{WRAPPER}} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-body, .wtwe-trips-by-type-wrapper.design-1 .view-box .view-content',
				)
			);

			$this->add_control(
				'card_body_border_radius',
				array(
					'label'      => esc_html__( 'Border Radius', 'wt-widgets-elementor' ),
					'type'       => Controls_Manager::DIMENSIONS,
					'size_units' => array( 'px', '%', 'em', 'rem' ),
					'selectors'  => array(
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-body' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper.design-1 .view-box .view-content' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',

					),
				)
			);

			$this->add_group_control(
				Group_Control_Box_Shadow::get_type(),
				array(
					'name'     => 'card_body_box_shadow',
					'selector' => '{{WRAPPER}} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-body, {{WRAPPER}} .wtwe-trips-by-type-wrapper.design-1 .view-box .view-content',
				)
			);

			$this->end_controls_section();

			$this->start_controls_section(
				'card_image_styles',
				array(
					'label' => esc_html__( 'Card Image', 'wt-widgets-elementor' ),
					'tab'   => Controls_Manager::TAB_STYLE,
				)
			);

			$this->add_control(
				'card_image_border_radius',
				array(
					'label'      => esc_html__( 'Border Radius', 'wt-widgets-elementor' ),
					'type'       => Controls_Manager::DIMENSIONS,
					'size_units' => array( 'px', '%', 'em', 'rem' ),
					'selectors'  => array(
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-img-container' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper.design-1 .view-box .view-image'     => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper.design-1 .view-box .view-image img' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',

					),
				)
			);

			$this->add_group_control(
				Group_Control_Box_Shadow::get_type(),
				array(
					'name'     => 'card_image_box_shadow',
					'selector' => '{{WRAPPER}} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-img-container,{{WRAPPER}} .wtwe-trips-by-type-wrapper.design-1 .view-box .view-image',
				)
			);

			$this->add_responsive_control(
				'card_image_height',
				array(
					'label'      => esc_html__( 'Height', 'wt-widgets-elementor' ),
					'type'       => Controls_Manager::SLIDER,
					'default'    => array(
						'size' => 300,
						'unit' => 'px',
					),
					'size_units' => array( 'px', '%', 'rem' ),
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
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper.design-1 .view-box .view-image' => 'height: {{SIZE}}{{UNIT}};',
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper.design-1 .view-box .view-image img' => 'height: {{SIZE}}{{UNIT}};',
					),
				)
			);

			$this->end_controls_section();

			$this->start_controls_section(
				'trip_sale_badge_styles',
				array(
					'label' => esc_html__( 'Sale Badge', 'wt-widgets-elementor' ),
					'tab'   => Controls_Manager::TAB_STYLE,
				)
			);

			$this->add_responsive_control(
				'trip_sale_badge_margin',
				array(
					'label'      => esc_html__( 'Margin', 'wt-widgets-elementor' ),
					'type'       => Controls_Manager::DIMENSIONS,
					'size_units' => array( 'px', '%', 'em', 'rem' ),
					'selectors'  => array(
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-img-container .wtwe-trips-by-type-discount' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper.design-1 .view-box .view-content .discount' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',

					),
				)
			);

			$this->add_responsive_control(
				'trip_sale_badge_padding',
				array(
					'label'      => esc_html__( 'Padding', 'wt-widgets-elementor' ),
					'type'       => Controls_Manager::DIMENSIONS,
					'size_units' => array( 'px', '%', 'em', 'rem' ),
					'selectors'  => array(
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-img-container .wtwe-trips-by-type-discount' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper.design-1 .view-box .view-content .discount' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',

					),
				)
			);

			$this->add_group_control(
				Group_Control_Background::get_type(),
				array(
					'name'     => 'trip_sale_badge_background',
					'types'    => array( 'classic', 'gradient', 'video' ),
					'selector' => '{{WRAPPER}} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-img-container .wtwe-trips-by-type-discount, {{WRAPPER}} .wtwe-trips-by-type-wrapper.design-1 .view-box .view-content .discount',
				)
			);

			$this->add_control(
				'trip_sale_badge_border_radius',
				array(
					'label'      => esc_html__( 'Border Radius', 'wt-widgets-elementor' ),
					'type'       => Controls_Manager::DIMENSIONS,
					'size_units' => array( 'px', '%', 'em', 'rem' ),
					'selectors'  => array(
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-img-container .wtwe-trips-by-type-discount' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper.design-1 .view-box .view-content .discount' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',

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
					'selector' => '{{ WRAPPER }} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-img-container .wtwe-trips-by-type-discount, {{WRAPPER}} .wtwe-trips-by-type-wrapper.design-1 .view-box .view-content .discount',
				)
			);
			$this->add_control(
				'trip_sale_badge_color',
				array(
					'label'     => esc_html__( 'Text Color', 'wt-widgets-elementor' ),
					'type'      => Controls_Manager::COLOR,
					'default'   => '#000',
					'selectors' => array(
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper.design-1 .view-box .view-content .discount' => 'color: {{VALUE}}',
						'{{WRAPPER}} .wtwe-trips-layout-list .wtwe-trips-by-type .wtwe-trips-by-type-img-container .wtwe-trips-by-type-discount' => 'color: {{VALUE}}',

					),
				),
			);

			$this->add_group_control(
				Group_Control_Text_Stroke::get_type(),
				array(
					'name'     => 'trip_sale_badge_stroke',
					'selector' => '{{ WRAPPER }} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-img-container .wtwe-trips-by-type-discount, {{WRAPPER}} .wtwe-trips-by-type-wrapper.design-1 .view-box .view-content .discount',
				)
			);

			$this->add_group_control(
				Group_Control_Text_Shadow::get_type(),
				array(
					'name'     => 'trip_sale_badge_shadow',
					'selector' => '{{ WRAPPER }} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-img-container .wtwe-trips-by-type-discount, {{WRAPPER}} .wtwe-trips-by-type-wrapper.design-1 .view-box .view-content .discount',
				)
			);

			$this->end_controls_section();

			$this->start_controls_section(
				'card_trip_title_styles',
				array(
					'label' => esc_html__( 'Trip Title', 'wt-widgets-elementor' ),
					'tab'   => Controls_Manager::TAB_STYLE,
				)
			);

			$this->add_control(
				'card_trip_title_color',
				array(
					'label'     => esc_html__( 'Text Color', 'wt-widgets-elementor' ),
					'type'      => Controls_Manager::COLOR,
					'default'   => '#000',
					'selectors' => array(
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-link' => 'color: {{VALUE}}',
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper.design-1 .view-box .view-content .entry-title a' => 'color: {{VALUE}}',

					),
				),
			);

			$this->add_control(
				'card_trip_title_hover_color',
				array(
					'label'     => esc_html__('Text Hover Color', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::COLOR,
					'selectors' => array(
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-link:hover' => 'color: {{VALUE}}',
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper.design-1 .view-box .view-content .entry-title a:hover' => 'color: {{VALUE}}',
					),
				),
			);

			$this->add_group_control(
				Group_Control_Typography::get_type(),
				array(
					'name'     => 'card_trip_title_typography',
					'selector' => '{{WRAPPER}} .wtwe-trips-by-type-wrapper.design-1 .view-box .view-content .entry-title a',
				)
			);

			$this->add_group_control(
				Group_Control_Text_Stroke::get_type(),
				array(
					'name'     => 'card_trip_title_stroke',
					'selector' => '{{ WRAPPER }} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-list-title, .wtwe-trips-by-type-wrapper.design-1 .view-box .view-content .entry-title a',
				)
			);

			$this->add_group_control(
				Group_Control_Text_Shadow::get_type(),
				array(
					'name'     => 'card_trip_title_shadow',
					'selector' => '{{ WRAPPER }} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-list-title, .wtwe-trips-by-type-wrapper.design-1 .view-box .view-content .entry-title a',
				)
			);

			$this->end_controls_section();

			$this->start_controls_section(
				'card_trip_tag_styles',
				array(
					'label'     => esc_html__( 'Trip Tag', 'wt-widgets-elementor' ),
					'tab'       => Controls_Manager::TAB_STYLE,
					'condition' => array(
						'trips_type_design' => 'design-2',
					),
				)
			);

			$this->add_control(
				'card_trip_tag_padding',
				array(
					'label'      => esc_html__( 'Padding', 'wt-widgets-elementor' ),
					'type'       => Controls_Manager::DIMENSIONS,
					'size_units' => array( 'px', '%', 'em', 'rem' ),
					'selectors'  => array(
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-list-trip-tag' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
					),
				)
			);

			$this->add_control(
				'card_trip_tag_color',
				array(
					'label'     => esc_html__( 'Text Color', 'wt-widgets-elementor' ),
					'type'      => Controls_Manager::COLOR,
					'default'   => '#fff',
					'selectors' => array(
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-list-trip-tag' => 'color: {{VALUE}}',
					),
				),
			);

			$this->add_group_control(
				Group_Control_Typography::get_type(),
				array(
					'name'     => 'card_trip_tag_typography',
					'selector' => '{{ WRAPPER }} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-body a.wtwe-trips-by-type-list-trip-tag',
				)
			);

			$this->add_group_control(
				Group_Control_Text_Stroke::get_type(),
				array(
					'name'     => 'card_trip_tag_stroke',
					'selector' => '{{ WRAPPER }} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-list-trip-tag',
				)
			);

			$this->add_group_control(
				Group_Control_Text_Shadow::get_type(),
				array(
					'name'     => 'card_trip_tag_shadow',
					'selector' => '{{ WRAPPER }} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-list-trip-tag',
				)
			);

			$this->add_group_control(
				Group_Control_Background::get_type(),
				array(
					'name'     => 'card_trip_tag_background',
					'types'    => array( 'classic', 'gradient', 'video' ),
					'selector' => '{{WRAPPER}} .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-inner-body .wtwe-trips-by-type-header .wtwe-trips-by-type-trip-category .wtwe-trips-by-type-list-trip-tag',
				)
			);

			$this->add_control(
				'card_trip_tag_border_radius',
				array(
					'label'      => esc_html__( 'Border Radius', 'wt-widgets-elementor' ),
					'type'       => Controls_Manager::DIMENSIONS,
					'size_units' => array( 'px', '%', 'em', 'rem' ),
					'selectors'  => array(
						'{{WRAPPER}} .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-inner-body .wtwe-trips-by-type-header .wtwe-trips-by-type-trip-category .wtwe-trips-by-type-list-trip-tag' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
					),
				)
			);

			$this->end_controls_section();

			$this->start_controls_section(
				'card_trip_rating_styles',
				array(
					'label'     => esc_html__( 'Trip Rating', 'wt-widgets-elementor' ),
					'tab'       => Controls_Manager::TAB_STYLE,
					'condition' => array(
						'trips_type_design' => 'design-2',
					),
				)
			);

			$this->add_control(
				'card_trip_rating_padding',
				array(
					'label'      => esc_html__( 'Padding', 'wt-widgets-elementor' ),
					'type'       => Controls_Manager::DIMENSIONS,
					'size_units' => array( 'px', '%', 'em', 'rem' ),
					'selectors'  => array(
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-header .wtwe-trips-by-type-inner-header .wtwe-trips-by-type-list-trip-rating' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
					),
				)
			);

			$this->add_control(
				'card_trip_rating_color',
				array(
					'label'     => esc_html__( 'Text Color', 'wt-widgets-elementor' ),
					'type'      => Controls_Manager::COLOR,
					'default'   => '#fff',
					'selectors' => array(
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-header .wtwe-trips-by-type-inner-header .wtwe-trips-by-type-list-trip-rating' => 'color: {{VALUE}}',
					),
				),
			);

			$this->add_group_control(
				Group_Control_Typography::get_type(),
				array(
					'name'     => 'card_trip_rating_typography',
					'selector' => '{{ WRAPPER }} .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-header .wtwe-trips-by-type-inner-header .wtwe-trips-by-type-list-trip-rating',
				)
			);

			$this->add_group_control(
				Group_Control_Text_Stroke::get_type(),
				array(
					'name'     => 'card_trip_rating_stroke',
					'selector' => '{{ WRAPPER }} .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-header .wtwe-trips-by-type-inner-header .wtwe-trips-by-type-list-trip-rating',
				)
			);

			$this->add_group_control(
				Group_Control_Text_Shadow::get_type(),
				array(
					'name'     => 'card_trip_rating_shadow',
					'selector' => '{{ WRAPPER }} .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-header .wtwe-trips-by-type-inner-header .wtwe-trips-by-type-list-trip-rating',
				)
			);

			$this->add_group_control(
				Group_Control_Background::get_type(),
				array(
					'name'     => 'card_trip_rating_background',
					'types'    => array( 'classic', 'gradient', 'video' ),
					'selector' => '{{WRAPPER}} .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-header .wtwe-trips-by-type-inner-header .wtwe-trips-by-type-list-trip-rating',
				)
			);

			$this->add_control(
				'card_trip_rating_border_radius',
				array(
					'label'      => esc_html__( 'Border Radius', 'wt-widgets-elementor' ),
					'type'       => Controls_Manager::DIMENSIONS,
					'size_units' => array( 'px', '%', 'em', 'rem' ),
					'selectors'  => array(
						'{{WRAPPER}} .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-header .wtwe-trips-by-type-inner-header .wtwe-trips-by-type-list-trip-rating' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
					),
				)
			);

			$this->end_controls_section();

			$this->start_controls_section(
				'card_trip_excerpt_styles',
				array(
					'label' => esc_html__( 'Trip Excerpt', 'wt-widgets-elementor' ),
					'tab'   => Controls_Manager::TAB_STYLE,
				)
			);

			$this->add_control(
				'card_trip_excerpt_color',
				array(
					'label'     => esc_html__( 'Text Color', 'wt-widgets-elementor' ),
					'type'      => Controls_Manager::COLOR,
					'default'   => '#777',
					'selectors' => array(
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper.design-2 .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-content .wtwe-trips-by-type-excerpt p' => 'color: {{VALUE}}',
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper.design-1 .view-box .view-content .trip-desc p' => 'color: {{VALUE}}',

					),
				),
			);

			$this->add_group_control(
				Group_Control_Typography::get_type(),
				array(
					'name'     => 'card_trip_excerpt_typography',
					'selector' => '{{ WRAPPER }} .wtwe-trips-by-type-wrapper.design-2 .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-content .wtwe-trips-by-type-excerpt p, {{WRAPPER}} .wtwe-trips-by-type-wrapper.design-1 .view-box .view-content .trip-desc p',
				)
			);

			$this->add_group_control(
				Group_Control_Text_Stroke::get_type(),
				array(
					'name'     => 'card_trip_excerpt_stroke',
					'selector' => '{{ WRAPPER }} .wtwe-trips-by-type-wrapper.design-2 .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-content .wtwe-trips-by-type-excerpt p, {{WRAPPER}} .wtwe-trips-by-type-wrapper.design-1 .view-box .view-content .trip-desc p',
				)
			);

			$this->add_group_control(
				Group_Control_Text_Shadow::get_type(),
				array(
					'name'     => 'card_trip_excerpt_shadow',
					'selector' => '{{ WRAPPER }} .wtwe-trips-by-type-wrapper.design-2 .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-content .wtwe-trips-by-type-excerpt p, {{WRAPPER}} .wtwe-trips-by-type-wrapper.design-1 .view-box .view-content .trip-desc p',
				)
			);

			$this->end_controls_section();

			$this->start_controls_section(
				'card_trip_details_styles',
				array(
					'label'     => esc_html__( 'Trip Details', 'wt-widgets-elementor' ),
					'tab'       => Controls_Manager::TAB_STYLE,
					'condition' => array(
						'trips_type_design' => 'design-2',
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
					'label' => esc_html__( 'Trip Price', 'wt-widgets-elementor' ),
					'tab'   => Controls_Manager::TAB_STYLE,
				)
			);

			$this->add_control(
				'card_trip_price_label_color',
				array(
					'label'     => esc_html__( 'Price Label Text Color', 'wt-widgets-elementor' ),
					'type'      => Controls_Manager::COLOR,
					'default'   => '#000',
					'selectors' => array(
						'{{WRAPPER}} .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-footer .wtwe-trips-by-type-pricing .wtwe-trips-by-type-pricing-text' => 'color: {{VALUE}}',
					),
					'condition' => array(
						'trips_type_design' => 'design-2',
					),

				),
			);

			$this->add_group_control(
				Group_Control_Typography::get_type(),
				array(
					'label'     => esc_html__( 'Price Label Typography', 'wt-widgets-elementor' ),
					'name'      => 'card_trip_price_label_typography',
					'selector'  => '{{ WRAPPER }} .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-footer .wtwe-trips-by-type-pricing .wtwe-trips-by-type-pricing-text',
					'condition' => array(
						'trips_type_design' => 'design-2',
					),
				)
			);

			$this->add_group_control(
				Group_Control_Text_Stroke::get_type(),
				array(
					'label'     => esc_html__( 'Price Label Stroke', 'wt-widgets-elementor' ),
					'name'      => 'card_trip_price_label_stroke',
					'selector'  => '{{ WRAPPER }} .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-footer .wtwe-trips-by-type-pricing .wtwe-trips-by-type-pricing-text',
					'condition' => array(
						'trips_type_design' => 'design-2',
					),
				)
			);

			$this->add_group_control(
				Group_Control_Text_Shadow::get_type(),
				array(
					'label'     => esc_html__( 'Price Label Shadow', 'wt-widgets-elementor' ),
					'name'      => 'card_trip_price_label_shadow',
					'selector'  => '{{ WRAPPER }} .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-footer .wtwe-trips-by-type-pricing .wtwe-trips-by-type-pricing-text',
					'condition' => array(
						'trips_type_design' => 'design-2',
					),
				)
			);

			$this->add_control(
				'price_hr',
				array(
					'type'      => Controls_Manager::DIVIDER,
					'condition' => array(
						'trips_type_design' => 'design-2',
					),
				)
			);

			$this->add_control(
				'card_trip_price_color',
				array(
					'label'     => esc_html__( 'Price Text Color', 'wt-widgets-elementor' ),
					'type'      => Controls_Manager::COLOR,
					'default'   => '#000',
					'selectors' => array(
						'{{WRAPPER}} .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-footer .wtwe-trips-by-type-pricing .wtwe-trips-by-type-price .wtwe-trips-by-type-regular-price' => 'color: {{VALUE}}',
						'{{WRAPPER}} .wtwe-trips-by-type-wrapper.design-1 .view-box .right-content .price-here' => 'color: {{VALUE}}',

					),
				),
			);

			$this->add_group_control(
				Group_Control_Typography::get_type(),
				array(
					'label'    => esc_html__( 'Price Text Typography', 'wt-widgets-elementor' ),
					'name'     => 'card_trip_price_typography',
					'selector' => '{{ WRAPPER }} .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-footer .wtwe-trips-by-type-pricing .wtwe-trips-by-type-price .wtwe-trips-by-type-regular-price, {{WRAPPER}} .wtwe-trips-by-type-wrapper.design-1 .view-box .right-content .price-here',
				)
			);

			$this->add_group_control(
				Group_Control_Text_Stroke::get_type(),
				array(
					'label'    => esc_html__( 'Price Text Stroke', 'wt-widgets-elementor' ),
					'name'     => 'card_trip_price_stroke',
					'selector' => '{{ WRAPPER }} .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-footer .wtwe-trips-by-type-pricing .wtwe-trips-by-type-price .wtwe-trips-by-type-regular-price, {{WRAPPER}} .wtwe-trips-by-type-wrapper.design-1 .view-box .right-content .price-here',
				)
			);

			$this->add_group_control(
				Group_Control_Text_Shadow::get_type(),
				array(
					'label'    => esc_html__( 'Price Text Shadow', 'wt-widgets-elementor' ),
					'name'     => 'card_trip_price_shadow',
					'selector' => '{{ WRAPPER }} .wtwe-trips-by-type .wtwe-trips-by-type-body .wtwe-trips-by-type-footer .wtwe-trips-by-type-pricing .wtwe-trips-by-type-price .wtwe-trips-by-type-regular-price, {{WRAPPER}} .wtwe-trips-by-type-wrapper.design-1 .view-box .right-content .price-here',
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
		protected function render() {
			$settings = $this->get_settings_for_display();

			if ( $settings['content_type'] == 'trips_ids' ) {
				$query = new WP_Query(
					array(
						'posts_per_page' => $settings['trips_count'],
						'post_type'      => 'itineraries',
						'post_status'    => 'publish',
						'orderby'        => $settings['content_type_sorting_orderby'],
						'order'          => $settings['content_type_sorting_order'],
						'post__in'       => $settings['trips_ids'],
					)
				);
			} elseif ( $settings['content_type'] == 'featured_trips' ) {
				$query = new WP_Query(
					array(
						'posts_per_page' => $settings['trips_count'],
						'meta_key'       => 'wp_travel_featured',
						'meta_value'     => 'yes',
						'post_type'      => 'itineraries',
						'orderby'        => $settings['content_type_sorting_orderby'],
						'order'          => $settings['content_type_sorting_order'],
						'post_status'    => 'publish',
					)
				);
			} else {
				$query_term = '';

				if ( $settings['content_type'] == 'itinerary_types' ) {
					$query_term = $settings['trips_type'];
				} elseif ( $settings['content_type'] == 'travel_locations' ) {
					$query_term = $settings['trips_destination'];
				} elseif ( $settings['content_type'] == 'activity' ) {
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

			?>
			<?php if ( $settings['trips_type_design'] == 'design-2' ) : ?>
				<div id="wp-travel-trip-list" class="wtwe-trips-by-type-wrapper wtwe-trips-layout-list design-2"
					data-type="list" 
					data-setting="<?php echo esc_attr( wp_json_encode( $settings ) ); ?>"
					data-posts_per_page="<?php echo esc_attr($settings['trips_count']); ?>"
					data-content_type="<?php echo esc_attr($settings['content_type']); ?>"
					data-query_term="<?php echo esc_attr(is_array($query_term) ? implode(',', $query_term) : $query_term); ?>"
				>
					<div class="design-two">
					<?php
					if ( $query->have_posts() ) {
						while ( $query->have_posts() ) {
							$query->the_post();

							$trip_id                          = get_the_ID();
							$args                             = $args_regular = array( 'trip_id' => $trip_id );
							$trip_price                       = WP_Travel_Helpers_Pricings::get_price( $args );
							$args_regular                     = $args;
							$args_regular['is_regular_price'] = true;
							$regular_price                    = WP_Travel_Helpers_Pricings::get_price( $args_regular );
							$enable_sale                      = WP_Travel_Helpers_Trips::is_sale_enabled(
								array(
									'trip_id' => $trip_id,
									'from_price_sale_enable' => true,
								)
							);
							$is_fixed_departure               = \WP_Travel_Helpers_Trip_Dates::is_fixed_departure( $trip_id );

							?>
							<div class="wtwe-trips-by-type">
								<div class="wtwe-trips-by-type-img-container 
								<?php
								if ( $settings['show_image'] != 'yes' ) {
									echo 'wtwe-hidden';}
								?>
								">
									<a href="<?php esc_url( the_permalink( $trip_id ) ); ?>" class="wtwe-trips-by-type-link">
										<?php echo wp_kses_post( wptravel_get_post_thumbnail( $trip_id, 'wp_travel_thumbnail' ) ); ?>
										<?php
										if ( $trip_price > 0 && $regular_price > $trip_price ) {
											$save = ( 1 - ( (float) $trip_price / (float) $regular_price ) ) * 100;
											$save = number_format( $save, 2, '.', ',' );
											if ( $settings['show_trip_minimal_badge'] == 'yes' ) {
												?>
												<div class="wtwe-trips-by-type-discount 
												<?php
												if ( $settings['show_trip_sale_badge'] != 'yes' ) {
													echo 'wtwe-hidden';}
												?>
												">
													<?php echo esc_html( $settings['minimal_badge_custom_text'] ); ?>
												</div>
											<?php } else { ?>
												<div class="wtwe-trips-by-type-discount 
												<?php
												if ( $settings['show_trip_sale_badge'] != 'yes' ) {
													echo 'wtwe-hidden';}
												?>
												">
													<?php echo esc_html( $save ) . '% off'; ?>
												</div>
												<?php
											}
										}
										?>
									</a>
								</div>
								<div class="wtwe-trips-by-type-body 
								<?php
								if ( $settings['show_body'] != 'yes' ) {
									echo 'wtwe-hidden';}
								?>
								">
									<div class="wtwe-trips-by-type-inner-body">
										<div class="wtwe-trips-by-type-header">
											<div class="wtwe-trips-by-type-inner-header">
												<div class="wtwe-trips-by-type-title-container 
												<?php
												if ( $settings['show_trip_title'] != 'yes' ) {
													echo 'wtwe-hidden';}
												?>
												">
													<a href="<?php esc_url( the_permalink( $trip_id ) ); ?>" class="wtwe-trips-by-type-link">
														<h2 class="wtwe-trips-by-type-list-title"><?php esc_html( the_title() ); ?></h2>
													</a>
												</div>
												<div class="wtwe-trips-by-type-list-trip-rating 
												<?php
												if ( $settings['show_trip_rating'] != 'yes' ) {
													echo 'wtwe-hidden';}
												?>
												">
													<i class="<?php echo esc_attr( $settings['trip_rating_icon']['value'] ); ?> <?php
													if ( $settings['show_trip_rating_icon'] != 'yes' ) {
														echo 'wtwe-hidden';}
													?>
													" style="font-size:<?php echo esc_html( $settings['trip_rating_icon_size']['size'] ) . esc_html( $settings['trip_rating_icon_size']['unit'] ); ?>; color:<?php echo esc_html( $settings['trip_rating_icon_color'] ); ?>;"></i>
													<?php
													echo esc_html( wptravel_get_average_rating( $trip_id ) );
													if ( $settings['show_trip_max_rating'] ) {
														echo '/5';
													}
													?>
												</div>
											</div>
											<div class="wtwe-trips-by-type-trip-category 
											<?php
											if ( $settings['show_tags'] != 'yes' ) {
												echo 'wtwe-hidden';}
											?>
											">
												<?php
												$trip_type_list = get_the_terms( $trip_id, 'itinerary_types', true );

												if ( is_array( $trip_type_list ) && count( $trip_type_list ) > 0 ) {
													?>
													<?php
													foreach ( $trip_type_list as $tax ) {
														$term_link = get_term_link( $tax );
														if ( ! is_wp_error( $term_link ) ) {
															echo '<a href="' . esc_url( $term_link ) . '" class="wtwe-trips-by-type-list-trip-tag">' . esc_html( $tax->name ) . '</a>';
														} else {
															echo '<span class="wtwe-trips-by-type-list-trip-tag">' . esc_html( $tax->name ) . '</span>';
														}
														?>

														<?php
													}
												}
												?>
											</div>
										</div>
										<div class="wtwe-trips-by-type-content 
										<?php
										if ( $settings['show_excerpt'] != 'yes' ) {
											echo 'wtwe-hidden';}
										?>
										">
											<div class="wtwe-trips-by-type-excerpt">
												<?php
												// esc_html( the_excerpt() );
												$excerpt_length  = ! empty( $settings['trip_exerpt_length'] ) ? $settings['trip_exerpt_length'] : 25;
												$content         = get_the_excerpt( $trip_id );
												$trimmed_content = wp_trim_words( $content, $excerpt_length, '...' );
												?>
												<p>
													<?php esc_html( the_excerpt() ); ?>

												</p>
											</div>
										</div>
									</div>
									<div class="wtwe-trips-by-type-footer">
										<?php if ( $settings['show_trip_details'] == 'yes' ) { ?>
											<div class="wtwe-trips-by-type-details">
												<div class="wtwe-trips-by-type-pax">
													<i class="fa fa-user wtwe-trips-by-type-pax-icon" style="color:<?php echo esc_html( $settings['trip_details_pax_icon_color'] ); ?>;"></i>
													<div class="wtwe-trips-by-type-details-value">
														<?php echo esc_html( wptravel_get_group_size( $trip_id ) ); ?>
													</div>
												</div>
												<div class="wtwe-trips-by-type-datetime">
													<?php if ( $is_fixed_departure ) { ?>
														<i class="fa fa-calendar wtwe-trips-by-type-pax-icon" style="color:<?php echo esc_html( $settings['trip_details_duration_icon_color'] ); ?>;"></i>
														<div class="wtwe-trips-by-type-details-value">
															<?php echo wp_kses_post( wptravel_get_fixed_departure_date( $trip_id ) ); ?>
														</div>
													<?php } else { ?>
														<i class="fa fa-clock wtwe-trips-by-type-pax-icon" style="color:<?php echo esc_html( $settings['trip_details_duration_icon_color'] ); ?>;"></i>
														<div class="wtwe-trips-by-type-details-value">
															<?php echo wp_kses_post( wp_travel_get_trip_durations( $trip_id ) ); ?>
														</div>
													<?php } ?>
												</div>
											</div>
										<?php } ?>

										<div class="wtwe-trips-by-type-pricing">
											<div class="wtwe-trips-by-type-pricing-text 
											<?php
											if ( $settings['show_price_label'] != 'yes' ) {
												echo 'wtwe-hidden';}
											?>
											<?php
											if ( $settings['card_price_position'] == 'row-reverse' ) {
												echo esc_html( 'wtwe-price-left' );}
											?>
">
												<?php echo esc_html( $settings['price_label'] ); ?>
											</div>
											<div class="wtwe-trips-by-type-price 
											<?php
											if ( $settings['card_price_position'] == 'row-reverse' ) {
												echo esc_html( 'wtwe-price-left' );}
											?>
											<?php
											if ( $settings['show_price'] != 'yes' ) {
												echo ' wtwe-hidden';}
											?>
											">
												<?php if ( isset( $regular_price ) && $regular_price > $trip_price ) { ?>
													<del class="wtwe-trips-by-type-sale-price">
														<?php echo wp_kses_post( wptravel_get_formated_price_currency( $regular_price ) ); ?>
													</del>

													<div class="wtwe-trips-by-type-regular-price">
														<?php echo wp_kses_post( wptravel_get_formated_price_currency( $trip_price ) ); ?>
													</div>
													<?php
												} else {
													?>
													<div class="wtwe-trips-by-type-regular-price">
														<?php echo wp_kses_post( wptravel_get_formated_price_currency( $trip_price ) ); ?>
													</div>
												<?php } ?>
											</div>
										</div>
							
									</div>
								</div>
							</div>
							<?php
						}
					}
					wp_reset_postdata();
					?>
					</div>
					<?php if( in_array($settings['content_type'], array('itinerary_types', 'travel_locations', 'activity')) && $settings['show_load_more_btn'] ): ?>
						<div class="load-more-btn-wrapper" style="text-align: center; margin-top: 30px;">
							<button id="load-more-trips-list" class="btn-load-more" data-offset="<?php echo esc_attr($settings['trips_count']); ?>" data-label="<?php echo esc_attr( $settings['load_more_label'] ); ?>">
								<?php echo esc_html( $settings['load_more_label'] ); ?>
							</button>
						</div>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<?php if ( $settings['trips_type_design'] == 'design-1' ) : ?>

				<div id="wp-travel-trip-list" class="wtwe-trips-by-type-wrapper wtwe-trips-layout-list design-1"
					data-type="list"
					data-setting="<?php echo esc_attr( wp_json_encode( $settings ) ); ?>"
					data-posts_per_page="<?php echo esc_attr($settings['trips_count']); ?>"
					data-content_type="<?php echo esc_attr($settings['content_type']); ?>"
					data-query_term="<?php echo esc_attr(is_array($query_term) ? implode(',', $query_term) : $query_term); ?>"
				>
					<div class="wptravel-archive-wrapper  list-view">
						<div class="wp-travel-itinerary-items wtwe-elementor-manage-controlClass 
						<?php
						if ( $settings['show_image'] != 'yes' ) {
							echo 'wtwe-hidden-image-class ';
						}
						if ( $settings['show_body'] != 'yes' ) {
							echo 'wtwe-hidden-body-class ';
						}
						if ( $settings['show_trip_title'] != 'yes' ) {
							echo 'wtwe-hidden-trip-title-class ';
						}
						if ( $settings['show_trip_rating'] != 'yes' ) {
							echo 'wtwe-hidden-trip-rating-class ';
						}
						if ( $settings['show_excerpt'] != 'yes' ) {
							echo 'wtwe-hidden-trip-excerpt';
						}
						if ( $settings['show_trip_sale_badge'] != 'yes' ) {
							echo ' wtwe-hidden-sale-badge-class';
						}
						if ( $settings['show_trip_details'] != 'yes' ) {
							echo ' wtwe-hidden-trip-details-class ';
						}
						?>
">
							<?php
							while ( $query->have_posts() ) :
								$query->the_post();
								wptravel_get_template_part( 'v2/content', 'archive-itineraries' );
								endwhile;
							?>
						</div>
		
						<?php if( in_array($settings['content_type'], array('itinerary_types', 'travel_locations', 'activity'))  && $settings['show_load_more_btn'] ): ?>
							<div class="load-more-btn-wrapper" style="text-align: center; margin-top: 30px;">
								<button id="load-more-trips-list" class="btn-load-more" data-offset="<?php echo esc_attr($settings['trips_count']); ?>" data-label="<?php echo esc_attr( $settings['load_more_label'] ); ?>">
									<?php echo esc_html( $settings['load_more_label'] ); ?>
								</button>
							</div>
						<?php endif; ?>
					</div>

				</div>

			<?php endif; ?>

			<?php if ( $settings['trips_type_design'] == 'custom-layout' ) : ?>
				<div id="wp-travel-trip-list" class="wtwe-trips-by-type-wrapper wtwe-trips-layout-list custom-layout"
					data-type="list"
					data-setting="<?php echo esc_attr( wp_json_encode( $settings ) ); ?>"
					data-posts_per_page="<?php echo esc_attr($settings['trips_count']); ?>"
					data-content_type="<?php echo esc_attr($settings['content_type']); ?>"
					data-query_term="<?php echo esc_attr(is_array($query_term) ? implode(',', $query_term) : $query_term); ?>"
				>
					<?php
					while ( $query->have_posts() ) :
						$query->the_post();
						?>
							<?php 
								$template_id = absint( $settings['template_id'] );

								if ( $template_id ) {

									// Load Elementor template CSS.
									if ( class_exists( '\Elementor\Core\Files\CSS\Post' ) ) {
										$css_file = new \Elementor\Core\Files\CSS\Post( $template_id );
										$css_file->enqueue();
									}

									// Render Elementor template with CSS.
									echo \Elementor\Plugin::instance()
										->frontend
										->get_builder_content_for_display( $template_id, true );
								}
							?>
						<?php
						endwhile;
					?>
					<?php if( in_array($settings['content_type'], array('itinerary_types', 'travel_locations', 'activity')) && $settings['show_load_more_btn'] ): ?>
						<div class="load-more-btn-wrapper" style="text-align: center; margin-top: 30px;">
							<button id="load-more-trips-list" class="btn-load-more" data-offset="<?php echo esc_attr($settings['trips_count']); ?>" data-label="<?php echo esc_attr( $settings['load_more_label'] ); ?>">
								<?php echo esc_html( $settings['load_more_label'] ); ?>
							</button>
						</div>
					<?php endif; ?>

				</div>
			<?php endif; ?>
			<?php
		}

	}
}
