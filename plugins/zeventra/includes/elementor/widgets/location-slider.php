<?php

namespace Zeventra\Elementor\Widgets;

if ( ! defined( 'ABSPATH' ) ) exit;

use Elementor\Widget_Base;
use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Box_Shadow;
use Elementor\Group_Control_Image_Size;
use Elementor\Group_Control_Background;
use \Elementor\Group_Control_Css_Filter;

use Zeventra_Event_Builder\Helper\Event_Query_Helper;
use Zeventra\Helper;

class Location_Slider extends Widget_Base {

    public function get_name() {
        return 'zozo_location_slider';
    }

    public function get_title() {
        return __( 'Location Slider', 'zeventra' );
    }

    public function get_icon() {
        return 'eicon-slides zozo-ec-ele-icon';
    }

    public function get_categories() {
        return [ 'zozo-elements' ];
    }

    public function get_script_depends() {
        return [ 'zozo-swiper-el', 'zozo-event-filter', 'zozo-event-loadmore','infinite-scroll','magnific-popup' ];
    }

    public function get_style_depends() {
        return [ 'zozo-event-filter','zozo-font-awesome-el','zozo-swiper-el-styles', 'magnific-popup' ];
    }

protected function register_controls() {

    $helper = new Event_Query_Helper();

	$locations  = $helper->get_locations();
    $order_by    = $helper->get_orderby_options();

	$this->start_controls_section(
		"general_section",
		[
			"label"	=> esc_html__( "General", 'zeventra' ),
			"tab"	=> Controls_Manager::TAB_CONTENT,
			"description"	=> esc_html__( "Default event builder options.", 'zeventra' ),
		]
	);

	$this->add_control(
		"extra_class",
		[
			"type"        => Controls_Manager::TEXT,
			"label"       => esc_html__( "Extra Class", 'zeventra' ),
			"description" => esc_html__( "Add custom class for styling purpose.", 'zeventra' ),
			"default"     => "",
		]
	);

	$this->end_controls_section();

    /*  Query  */
	$this->start_controls_section(
		"query_section",
		[
			"label"	=> esc_html__( "Query", 'zeventra' ),
			"tab"	=> Controls_Manager::TAB_CONTENT,
			"description"	=> esc_html__( "Event calendar query options.", 'zeventra' ),
		]
	);
	$this->add_control(
		"ec_location_per_page",
		[
			"type"			=> Controls_Manager::TEXT,
			"label"			=> esc_html__( "Event Per Page", 'zeventra' ),
			"description"	=> esc_html__( "Here you can define post limits per page. Example 10", 'zeventra' ),
			"default" 		=> "10",
			"placeholder"	=> "10"
		]
    );
	
	$this->add_control(
		'location_description_length',
		[
			'label'       => esc_html__( 'Description Length', 'zeventra' ),
			'type'        => \Elementor\Controls_Manager::NUMBER,
			'min'         => 1,
			'max'         => 500,
			'step'        => 1,
			'default'     => 20,
		]
	);
    $this->add_control(
		'ec_include_location',
		[
			'label' 		=> esc_html__( 'location', 'zeventra' ),
			"description"	=> esc_html__( "This is filter locations events.", 'zeventra' ),
			'type' 			=> Controls_Manager::SELECT2,
			'multiple'	 	=> true,
			'label_block'	=> true,
			'options' 		=> $locations ,
			'default' 		=> '',
		]
	);
	$this->add_control(
		'ec_exclude_location',
		[
			'label' 		=> esc_html__( 'Exclude location', 'zeventra' ),
			"description"	=> esc_html__( "Here you can mention unwanted locations.", 'zeventra' ),
			'type' 			=> Controls_Manager::SELECT2,
			'multiple'	 	=> true,
			'label_block'	=> true,
			'options' 		=> $locations ,
			'default' 		=> '',
		]
	);
	$this->add_control(
		'ec_order',
		[
			'label' 		=> esc_html__( 'Order', 'zeventra' ),
			'type' 			=> Controls_Manager::SELECT,
			'label_block'	=> true,
			'options' => [
                'asc' => 'Ascending',
                'desc' => 'Descending',
            ],
			'default' 		=> 'desc',
		]
	);
    $this->add_control(
		'ec_hr4',
		[
			'type' => Controls_Manager::DIVIDER,
			'style' => 'thick',
		]
	);
	$this->add_control(
		'ec_head2',
		[
			'label' => esc_html__( 'Load More Options', 'zeventra' ),
			'type' => Controls_Manager::HEADING,
		]
	);
	$this->add_control(
		'ec_load_more_type',
		[	
			'label'	=> esc_html__( 'Load More Type', 'zeventra' ),
			'type'	=> Controls_Manager::SELECT,
			'options'	=> [
				'none'	 =>  esc_html__( 'None', 'zeventra' ),
				'button' =>  esc_html__( 'Button', 'zeventra' ),
				'scroll' =>  esc_html__( 'Scroll', 'zeventra' ),
				'pagination'=>  esc_html__( 'Pagination', 'zeventra' )	
			],
			'default' => 'none',
		]
	);
	$this->end_controls_section();


    /* Layouts */

	$this->start_controls_section(
		"ec_layouts_section",
		[
			"label"			=> esc_html__( "Layouts", 'zeventra' ),
			"tab"			=> Controls_Manager::TAB_CONTENT,
			"description"	=> esc_html__( "Post layout options here available.", 'zeventra' ),
		]
	);
	$this->add_control(
		"ec_layout",
		[
			"label"			=> esc_html__( "Post Layout", 'zeventra' ),
			"type"			=> Controls_Manager::SELECT,
			"default"		=> "default",
			"options"		=> [
				"default"		=> esc_html__( "Default", 'zeventra' ),
				"classic"		=> esc_html__( "Classic", 'zeventra' ),
				"modern"		=> esc_html__( "Modern", 'zeventra' ),
				"classic-pro"	=> esc_html__( "Classic Pro", 'zeventra' ),
			]
		]
	);
    $this->add_control(
		"ec_variation",
		[
			"type"			=> Controls_Manager::SELECT,
			"label"			=> esc_html__( "Post Variation", 'zeventra' ),
			"description"	=> esc_html__( "This is option for portfolio variatoin either dark or light.", 'zeventra' ),
			"default"		=> "light",
			"options"		=> [
				"light"			=> esc_html__( "Light", 'zeventra' ),
				"dark"			=> esc_html__( "Dark", 'zeventra' )
			]
		]
	);

	$this->add_control(
		"ec_post_items",
		[
			"label"       => esc_html__( "Post Items", 'zeventra' ),
			"description" => esc_html__(
				"This is settings for Event calendar event custom layout. Drag and drop needed items to Enabled part.",
				'zeventra'
			),
			"type"     => "dragdrop",
			"ddvalues" => [
				"Enabled" => [
					"loc_thumb"      => esc_html__( "Location Image", 'zeventra' ),
                    "location"      => esc_html__( "location ", 'zeventra' ),
					"loc_state"      => esc_html__( "location State", 'zeventra' ),
					"loc_city"    => esc_html__( "Location City", 'zeventra' ),
                    "loc_country"    => esc_html__( "Location Country", 'zeventra' ),
				],
				"disabled" => [
					"top-meta"    => esc_html__( "Top Meta", 'zeventra' ),
					"bottom-meta" => esc_html__( "Bottom Meta", 'zeventra' ),
					"description"    => esc_html__( "Location Description", 'zeventra' ),
					"loc_latitude"    => esc_html__( "Location Latitude", 'zeventra' ),
                    "loc_longitude"    => esc_html__( "Location Longitude", 'zeventra' ),
                    "more"    => esc_html__( "Read More", 'zeventra' ),
				],
			],
		]
	);
	$this->add_control(
		"top_meta",
		[
			"label"       => esc_html__( "Post Top Meta", 'zeventra' ),
			"description" => esc_html__( "Drag items into Left or Right to show them inside the Top Meta area.", 'zeventra' ),
			"type"        => "dragdrop",
			"ddvalues"    => zozo_eb_get_dragdrop_meta_options( zozo_eb_get_meta_default_fields( 'location' ) ),
		]
	);
	$this->add_control(
		"bottom_meta",
		[
			"label"       => esc_html__( "Post Bottom Meta", 'zeventra' ),
			"description" => esc_html__( "Drag items into Left or Right to show them inside the Bottom Meta area.", 'zeventra' ),
			"type"        => "dragdrop",
			"ddvalues"    => zozo_eb_get_dragdrop_meta_options( zozo_eb_get_meta_default_fields( 'location' ) ),
		]
	);
	$this->add_control(
		"ec_post_overlay_items_opt",
		[
			"label" 		=> esc_html__( "Post Overlay Items Options", 'zeventra' ),
			"type" 			=> Controls_Manager::SWITCHER,
			"default" 		=> "no"
		]
	);
	$this->add_responsive_control(
			'ec_show_overlay_on_hover',
			[
				'label'			=> esc_html__( 'Display Overlay on Hover?', 'zeventra'),
				'description'	=> esc_html__( 'Enable or Disable overlay display on hover or default.', 'zeventra' ),
				'type' 			=> Controls_Manager::SWITCHER,
				'default' 		=> 'yes',
				"condition" 	=> [
                    "ec_post_overlay_items_opt" 		=> "yes"
                ]
			]
	);	
	$this->add_control(
		"ec_post_overlay_items",
		[
			"label"			=> "Post Overlay Items",
			"description"	=> esc_html__( "This is settings for Event calendar event overlay items.", 'zeventra' ),
			"type"			=> "dragdrop",
			"ddvalues"		=> [
				esc_html__( "Enabled", 'zeventra' ) => [],
				esc_html__( "disabled", 'zeventra' ) => [
					'location'	=> esc_html__( 'Location Name', 'zeventra' ),
					'icons'	=> esc_html__( 'Zoom icon', 'zeventra' ),
					"loc_state"      => esc_html__( "location State", 'zeventra' ),
					"loc_city"    => esc_html__( "Location City", 'zeventra' ),
                    "loc_country"    => esc_html__( "Location Country", 'zeventra' ),
					"description"    => esc_html__( "Location Description", 'zeventra' ),
				]
			],
			"condition" 	=> [
				"ec_post_overlay_items_opt" 		=> "yes"
			]
		]
	);
    // $this->add_control(
	// 	"ec_post_heading",
	// 	[
	// 		"label"			=> esc_html__( "Post Heading Tag", 'zeventra' ),
	// 		"type"			=> Controls_Manager::SELECT,
	// 		"default"		=> "h3",
	// 		"options"		=> [
	// 			"h1"		=> esc_html__( "h1", 'zeventra' ),
	// 			"h2"		=> esc_html__( "h2", 'zeventra' ),
	// 			"h3"		=> esc_html__( "h3", 'zeventra' ),
	// 			"h4"		=> esc_html__( "h4", 'zeventra' ),
	// 			"h5"		=> esc_html__( "h5", 'zeventra' ),
	// 			"h6"		=> esc_html__( "h6", 'zeventra' ),
    //         ],
    //         'separator'     => 'before',
	// 	]
	// );
    $this->end_controls_section();


    /* Read More */
	$this->start_controls_section(
		'section_readmore',
		[
			'label' => esc_html__( 'Read More', 'zeventra' ),
			'tab'   => Controls_Manager::TAB_CONTENT,
		]
	);

	$this->add_control(
		'readmore_text',
		[
			'label'   => esc_html__( 'Button Text', 'zeventra' ),
			'type'    => Controls_Manager::TEXT,
			'default' => esc_html__( 'Read More', 'zeventra' ),
		]
	);

	$this->add_control(
		'readmore_icon',
		[
			'label' => esc_html__( 'Icon', 'zeventra' ),
			'type'  => \Elementor\Controls_Manager::ICONS,
		]
	);

	$this->add_control(
		'readmore_icon_position',
		[
			'label'   => esc_html__( 'Icon Position', 'zeventra' ),
			'type'    => \Elementor\Controls_Manager::SELECT,
			'default' => 'after',
			'options' => [
				'before' => esc_html__( 'Before Text', 'zeventra' ),
				'after'  => esc_html__( 'After Text', 'zeventra' ),
			],
			'condition' => [
				'readmore_icon[value]!' => '',
			],
		]
	);

	$this->add_responsive_control(
		'readmore_icon_spacing',
		[
			'label' => esc_html__( 'Icon Spacing', 'zeventra' ),
			'type'  => \Elementor\Controls_Manager::SLIDER,
			'size_units' => [ 'px' ],
			'range' => [
				'px' => [
					'min' => 0,
					'max' => 50,
				],
			],
			'selectors' => [
				'{{WRAPPER}} .eb-readmore-btn.icon-before i,
				{{WRAPPER}} .eb-readmore-btn.icon-before svg' => 'margin-right: {{SIZE}}{{UNIT}};',
				
				'{{WRAPPER}} .eb-readmore-btn.icon-after i,
				{{WRAPPER}} .eb-readmore-btn.icon-after svg' => 'margin-left: {{SIZE}}{{UNIT}};',
			],
			'condition' => [
				'readmore_icon[value]!' => '',
			],
		]
	);

	$this->end_controls_section();



    /* Image */
	$this->start_controls_section(
		"image_section",
		[
			"label"			=> esc_html__( "Image", 'zeventra' ),
			"tab"			=> Controls_Manager::TAB_CONTENT,
			"description"	=> esc_html__( "Image options here available.", 'zeventra' ),
		]
	);
	$this->add_group_control(
		Group_Control_Image_Size::get_type(),
		[
			'name' => 'thumbnail', // Usage: `{name}_size` and `{name}_custom_dimension`, in this case `thumbnail_size` and `thumbnail_custom_dimension`.
			'default' => 'full',
			'separator' => 'none',
		]
	);
	$this->end_controls_section();

		$this->start_controls_section(
    'ec_overlay_animation_section',
		[
			'label' => esc_html__('Overlay Animation', 'zeventra'),
			'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
		]
	);
		
	$this->add_control(
		'ec_overlay_animation_enable',
		[
			'label' => esc_html__( 'Enable Hover Animation', 'zeventra' ),
			'type' => \Elementor\Controls_Manager::SWITCHER,
			'label_on' => esc_html__( 'Yes', 'zeventra' ),
			'label_off' => esc_html__( 'No', 'zeventra' ),
			'return_value' => 'yes',
			'default' => 'no',
		]
	);

	$this->add_control(
		'ec_overlay_animation_type',
		[
			'label' => esc_html__('Animation Type', 'zeventra'),
			'type' => \Elementor\Controls_Manager::SELECT,
			'default' => 'shine-sweep',
			'options' => [
				'shine-sweep'   => esc_html__('Shine Sweep', 'zeventra'),
				'shine-circle'  => esc_html__('Radial Glow Sweep', 'zeventra'),
				'shine-blur'    => esc_html__('Blur Shine Sweep', 'zeventra'),
			],
			'condition' => [
				'ec_overlay_animation_enable' => 'yes'
			],
		]
	);

	$this->add_control(
		'ec_overlay_animation_speed',
		[
			'label' => esc_html__('Speed (ms)', 'zeventra'),
			'type' => \Elementor\Controls_Manager::NUMBER,
			'default' => 700,
			'min' => 100,
			'max' => 3000,
			'condition' => [
				'ec_overlay_animation_enable' => 'yes'
			],
		]
	);
	$this->end_controls_section();

    /* Slider-section */
    $this->start_controls_section(
    'ec_slider_section',
		[
			'label' => esc_html__('Slider', 'zeventra'),
			'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
		]
	);

    $this->add_control(
        'ec_slide_preview',
        [
            'type'        => Controls_Manager::TEXT,
            'label'       => esc_html__('Slides Per View', 'zeventra'),
			'label_block' => true,
            'description' => esc_html__('Define how many slides are visible at once. Example: 3', 'zeventra'),
            'default'     => '1',
            'placeholder' => '1',
        ]
    );
    $this->add_control(
        'ec_slide_preview_tab',
        [
            'type'        => Controls_Manager::TEXT,
            'label'       => esc_html__('Slides Per View ( in Tabs )', 'zeventra'),
			'label_block' => true,
            'description' => esc_html__('Define how many slides are visible at once in tablets. Example: 2', 'zeventra'),
            'default'     => '1',
            'placeholder' => '1',
        ]
    );
    $this->add_control(
        'ec_slide_preview_mbl',
        [
            'type'        => Controls_Manager::TEXT,
            'label'       => esc_html__('Slides Per View ( in Mobile )', 'zeventra'),
			'label_block' => true,
            'description' => esc_html__('Define how many slides are visible at once in mobiles. Example: 1', 'zeventra'),
            'default'     => '1',
            'placeholder' => '1',
        ]
    );
    $this->add_control(
		'ec_hr1',
		[
			'type' => \Elementor\Controls_Manager::DIVIDER,
			'style' => 'thick',
		]
	);
	$this->add_control(
        'ec_enable_loop',
        [
            'label' => esc_html__('Enable Loop?', 'zeventra'),
            'type' => \Elementor\Controls_Manager::SWITCHER,
            'label_on'     => esc_html__('Yes', 'zeventra'),
            'label_off'    => esc_html__('No', 'zeventra'),
            'return_value' => 'yes',
            'default'      => 'yes',
        ]
    );
    $this->add_control(
        'ec_space_between',
        [
            'label' => esc_html__('Space Between Slides', 'zeventra'),
            'type'  => \Elementor\Controls_Manager::NUMBER,
            'default' => 20,
        ]
    );
    $this->add_control(
        'ec_centered_slides',
        [
            'label'        => esc_html__('Center Slides', 'zeventra'),
            'type'         => \Elementor\Controls_Manager::SWITCHER,
            'label_on'     => esc_html__('Yes', 'zeventra'),
            'label_off'    => esc_html__('No', 'zeventra'),
            'return_value' => 'yes',
            'default'      => 'no',
        ]
    );
	$this->add_control(
		'ec_autoplay',
		[
			'label'        => esc_html__('Autoplay', 'zeventra'),
			'type'         => \Elementor\Controls_Manager::SWITCHER,
			'label_on'     => esc_html__('Yes', 'zeventra'),
			'label_off'    => esc_html__('No', 'zeventra'),
			'return_value' => 'yes',
			'default'      => 'no',
		]
	);
	$this->add_control(
		'ec_autoplay_direction',
		[
			'label'   => esc_html__('Autoplay Direction', 'zeventra'),
			'type'    => \Elementor\Controls_Manager::SELECT,
			'default' => 'forward',
			'options' => [
				'forward' => esc_html__('Forward', 'zeventra'),
				'reverse' => esc_html__('Reverse', 'zeventra'),
			],
			'condition' => [
				'ec_autoplay' => 'yes',
			],
		]
	);
	$this->add_control(
		'ec_autoplay_speed',
		[
			'label'       => esc_html__('Autoplay Speed', 'zeventra'),
			'type'        => \Elementor\Controls_Manager::NUMBER,
			'default'     => 5000,
			'description' => esc_html__('Speed in milliseconds. Default is 5000.', 'zeventra'),
			'condition'   => ['ec_autoplay' => 'yes'],
		]
	);
	$this->add_control(
		'ec_mouse_drag',
		[
			'label'        => esc_html__('Mouse Drag', 'zeventra'),
			'type'         => \Elementor\Controls_Manager::SWITCHER,
			'label_on'     => esc_html__('Yes', 'zeventra'),
			'label_off'    => esc_html__('No', 'zeventra'),
			'return_value' => 'yes',
			'default'      => 'yes',
		]
	);
    $this->add_control(
        'ec_enable_navigation',
        [
            'label' => esc_html__('Enable Navigation Arrows?', 'zeventra'),
            'type' => \Elementor\Controls_Manager::SWITCHER,
            'label_on' => esc_html__('Yes', 'zeventra'),
            'label_off' => esc_html__('No', 'zeventra'),
            'default' => 'no',
        ]
    );
    $this->add_control(
        'ec_enable_pagination',
        [
            'label' => esc_html__('Enable Pagination?', 'zeventra'),
            'type' => \Elementor\Controls_Manager::SWITCHER,
            'label_on' => esc_html__('Yes', 'zeventra'),
            'label_off' => esc_html__('No', 'zeventra'),
            'default' => 'no',
        ]
    );
    $this->add_control(
		'ec_hr2',
		[
			'type' => \Elementor\Controls_Manager::DIVIDER,
			'style' => 'thick',
		]
	);
    $this->end_controls_section();
    $this->start_controls_section(
    'ec_slider_effects',
		[
			'label' => esc_html__('Slider Effects', 'zeventra'),
			'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
		]
	);

    $this->add_control(
        'ec_swiper_effect',
        [
            'label' => esc_html__('Slider Effect', 'zeventra'),
            'type' => \Elementor\Controls_Manager::SELECT,
            'default' => 'slide',
            'options' => [
                'slide'     => esc_html__('Slide', 'zeventra'),
                'fade'      => esc_html__('Fade', 'zeventra'),
                'cube'      => esc_html__('Cube', 'zeventra'),
                'coverflow' => esc_html__('Coverflow', 'zeventra'),
                'flip'      => esc_html__('Flip', 'zeventra'),
                'cards'     => esc_html__('Cards', 'zeventra'),
            ],
        ]
    );
    $this->add_control(
        'ec_coverflow_rotate',
        [
            'label'     => esc_html__('Coverflow Rotate', 'zeventra'),
            'type'      => \Elementor\Controls_Manager::NUMBER,
            'default'   => 50,
            'condition' => ['ec_swiper_effect' => 'coverflow'],
        ]
    );
    $this->add_control(
        'ec_coverflow_stretch',
        [
            'label'     => esc_html__('Coverflow Stretch', 'zeventra'),
            'type'      => \Elementor\Controls_Manager::NUMBER,
            'default'   => 0,
            'condition' => ['ec_swiper_effect' => 'coverflow'],
        ]
    );
    $this->add_control(
        'ec_coverflow_depth',
        [
            'label'     => esc_html__('Coverflow Depth', 'zeventra'),
            'type'      => \Elementor\Controls_Manager::NUMBER,
            'default'   => 100,
            'condition' => ['ec_swiper_effect' => 'coverflow'],
        ]
    );
    $this->add_control(
        'ec_coverflow_modifier',
        [
            'label'     => esc_html__('Coverflow Modifier', 'zeventra'),
            'type'      => \Elementor\Controls_Manager::NUMBER,
            'default'   => 1,
            'step'      => 0.1,
            'condition' => ['ec_swiper_effect' => 'coverflow'],
        ]
    );
    $this->add_control(
        'ec_cube_shadow_offset',
        [
            'label'     => esc_html__('Cube Shadow Offset', 'zeventra'),
            'type'      => \Elementor\Controls_Manager::NUMBER,
            'default'   => 20,
            'condition' => ['ec_swiper_effect' => 'cube'],
        ]
    );
    $this->add_control(
        'ec_cube_shadow_scale',
        [
            'label'     => esc_html__('Cube Shadow Scale', 'zeventra'),
            'type'      => \Elementor\Controls_Manager::NUMBER,
            'default'   => 0.94,
            'step'      => 0.01,
            'condition' => ['ec_swiper_effect' => 'cube'],
        ]
    );
    $this->add_control(
        'ec_cards_offset',
        [
            'label'     => esc_html__('Cards Offset', 'zeventra'),
            'type'      => \Elementor\Controls_Manager::NUMBER,
            'default'   => 8,
            'condition' => ['ec_swiper_effect' => 'cards'],
        ]
    );
    $this->add_control(
        'ec_cards_rotate',
        [
            'label'     => esc_html__('Cards Rotate', 'zeventra'),
            'type'      => \Elementor\Controls_Manager::NUMBER,
            'default'   => 2,
            'condition' => ['ec_swiper_effect' => 'cards'],
        ]
    );
    $this->end_controls_section();

    /*
     STYLE TAB
    */
    /* Location Grid  */

    $this->start_controls_section(
		'ec_general_style',
		[
			'label' => esc_html__( 'General Styles', 'zeventra' ),
			'tab'   => Controls_Manager::TAB_STYLE,
		]
	);
    $this->start_controls_tabs( 'tabs_post_style' );
	$this->start_controls_tab(
		'ec_tab_post_normal',
		[
			'label' => esc_html__( 'Normal', 'zeventra' ),
		]
	);
	$this->add_control(
		'ec_post_bg_color',
		[
			'label' => esc_html__( 'Background', 'zeventra' ),
			'type' => Controls_Manager::COLOR,
			'default' => '',
			'selectors' => [
				'{{WRAPPER}}.elementor-widget .zozo-location-slider-wrapper .event-builder-inner' => 'background-color: {{VALUE}};',
			],
		]
	);
	$this->add_group_control(
		Group_Control_Box_Shadow::get_type(),
		[
			'name' => 'post_shadow',
			'selector' => '{{WRAPPER}}.elementor-widget .zozo-location-slider-wrapper .event-builder-inner',
		]
	);
	$this->end_controls_tab();
	$this->start_controls_tab(
		'ec_tab_post_hover',
		[
			'label' => esc_html__( 'Hover', 'zeventra' ),
		]
	);

	$this->add_control(
		'ec_post_bg_hcolor',
		[
			'label' => esc_html__( 'Background', 'zeventra' ),
			'type' => Controls_Manager::COLOR,
			'default' => '',
			'selectors' => [
				'{{WRAPPER}}.elementor-widget .zozo-location-slider-wrapper .event-builder-inner:hover' => 'background-color: {{VALUE}};',
			],
		]
	);
	$this->add_group_control(
		Group_Control_Box_Shadow::get_type(),
		[
			'name' => 'post_hshadow',
			'selector' => '{{WRAPPER}}.elementor-widget .zozo-location-slider-wrapper .event-builder-inner:hover',
		]
	);
	$this->end_controls_tab();
	$this->end_controls_tabs();
	$this->add_responsive_control(
		'ec_general_grid_padd',
		[
			'label' => esc_html__('Padding', 'zeventra'),
            'type' => \Elementor\Controls_Manager::DIMENSIONS,
			'size_units' => ['px', '%', 'rem', 'em'],
            'selectors' => [
                '{{WRAPPER}}.elementor-widget .zozo-location-slider-wrapper .event-builder-inner' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
            ],
			'separator' => 'before',
		]
	);
	$this->add_responsive_control(
			'ec_general_grid_margin',
			[
				'label' => esc_html__('Margin', 'zeventra'),
				'type' => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => ['px', '%', 'rem', 'em'],
				'selectors' => [
					'{{WRAPPER}}.elementor-widget .zozo-location-slider-wrapper .event-builder-inner' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
			]
		);

	$this->add_control(
		'ec_post_border_radius',
		[
			'label' => esc_html__( 'Border Radius', 'zeventra' ),
			'type' => Controls_Manager::DIMENSIONS,
			'size_units' => [ 'px', '%' ],
			'selectors' => [
				'{{WRAPPER}}.elementor-widget .zozo-location-slider-wrapper .event-builder-inner' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				'{{WRAPPER}}.elementor-widget .zozo-location-slider-wrapper .post-thumb' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
			],
		]
	);	
    $this->end_controls_section();
	
    // Style Title Section
	$this->start_controls_section(
		'section_style_title',
		[
			'label' => esc_html__( 'Title', 'zeventra' ),
			'tab'   => Controls_Manager::TAB_STYLE,
		]
	);
	$this->add_group_control(
		Group_Control_Typography::get_type(),
		[
			'name' 			=> 'title_typography',
			'selector' 		=> '{{WRAPPER}} .location-name'
		]
	);
	$this->add_control(
		'ec_title_align',
		[
			'label' => esc_html__( 'Location Name Alignment', 'zeventra' ),
			'type' => Controls_Manager::CHOOSE,
			'options' => [
				'left' => [
					'title' => esc_html__( 'Left', 'zeventra' ),
					'icon' => 'eicon-text-align-left',
				],
				'center' => [
					'title' => esc_html__( 'Center', 'zeventra' ),
					'icon' => 'eicon-text-align-center',
				],
				'right' => [
					'title' => esc_html__( 'Right', 'zeventra' ),
					'icon' => 'eicon-text-align-right',
				],
			],
			'toggle' => true,
			'selectors' => [
				'{{WRAPPER}} .location-name' => 'text-align: {{VALUE}};',
			],
			'separator' => 'after',
		]
	);
	$this->start_controls_tabs( 'tabs_title_style' );
	$this->start_controls_tab(
		'tab_title_normal',
		[
			'label' => esc_html__( 'Normal', 'zeventra' ),
		]
	);
	$this->add_control(
		'ec_title_color',
		[
			'label' => esc_html__( 'Color', 'zeventra' ),
			'type' => Controls_Manager::COLOR,
			'default' => '',
			'selectors' => [
				'{{WRAPPER}} .location-name a' => 'color: {{VALUE}};',
				'{{WRAPPER}} .location-name' => 'color: {{VALUE}};',
			],
		]
	);
	$this->add_responsive_control(
		'ec_title_scale',
		[
			'label' => esc_html__( 'Scale', 'zeventra' ),
			'type' => Controls_Manager::SLIDER,
			'default' => [
				'size' => 1,
			],
			'range' => [
				'px' => [
					'min' => 0.1,
					'max' => 5,
					'step' => 0.1,
				],
			],
			'selectors' => [
				'{{WRAPPER}} .location-name' => 'transform: scale({{SIZE}});'
			],
		]
	);	
	$this->end_controls_tab();
	$this->start_controls_tab(
		'tab_title_hover',
		[
			'label' => esc_html__( 'Hover', 'zeventra' ),
		]
	);		
	$this->add_control(
		'ec_title_hcolor',
		[
			'label' => esc_html__( 'Hover Color', 'zeventra' ),
			'type' => Controls_Manager::COLOR,
			'default' => '',
			'selectors' => [
				'{{WRAPPER}} .location-name a:hover' => 'color: {{VALUE}};',
			],
		]
	);
	$this->add_responsive_control(
		'ec_title_hscale',
		[
			'label' => esc_html__( 'Scale', 'zeventra' ),
			'type' => Controls_Manager::SLIDER,
			'default' => [
				'size' => 1,
			],
			'range' => [
				'px' => [
					'min' => 0.1,
					'max' => 5,
					'step' => 0.1,
				],
			],
			'selectors' => [
				'{{WRAPPER}} .event-builder-inner:hover .location-name' => 'transform: scale({{SIZE}});'
			],
		]
	);	
	$this->end_controls_tab();
	$this->end_controls_tabs();
	$this->add_responsive_control(
		'ec_title_margin',
		[
			'label' => esc_html__( 'Margin', 'zeventra' ),
			'type' => Controls_Manager::DIMENSIONS,
			'size_units' => [ 'px', 'em', '%' ],
			'selectors' => [
				'{{WRAPPER}} .location-name' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
			],
			'separator' => 'before',
		]
	);
	$this->add_responsive_control(
		'ec_title_padding',
		[
			'label' => esc_html__( 'Padding', 'zeventra' ),
			'type' => Controls_Manager::DIMENSIONS,
			'size_units' => [ 'px', 'em', '%' ],
			'selectors' => [
				'{{WRAPPER}} .location-name' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
			],
		]
	);
	$this->add_responsive_control(
		'ec_title_spacing',
		[
			'label' => esc_html__( 'Spacing', 'zeventra' ),
			'type' => Controls_Manager::SLIDER,
			'size_units' => [ 'px', 'rem', 'em', '%' ],
			'default' => [
				'size' => 5,
				'unit' => 'px',
			],
			'range' => [
				'px' => [
					'min' => 0,
					'max' => 100,
				],
				'rem' => [
					'min' => 0,
					'max' => 20,
				],
				'em' => [
					'min' => 0,
					'max' => 20,
				],
				'%' => [
					'min' => 0,
					'max' => 100,
				]
			],
			'selectors' => [
				'{{WRAPPER}} .location-name' => 'margin-bottom: {{SIZE}}{{UNIT}};',
				'(mobile){{WRAPPER}} .location-name' => 'margin-bottom: {{SIZE}}{{UNIT}};',
			],
		]
	);		
	$this->end_controls_section();

	$this->start_controls_section(
		'section_style_description',
		[
			'label' => esc_html__( 'Description', 'zeventra' ),
			'tab'   => Controls_Manager::TAB_STYLE,
		]
	);
	$this->add_group_control(
		Group_Control_Typography::get_type(),
		[
			'name'     => 'description_typography',
			'selector' => '{{WRAPPER}} .loc-description',
		]
	);
	$this->add_control(
		'ec_description_align',
		[
			'label' => esc_html__( 'Description Alignment', 'zeventra' ),
			'type' => Controls_Manager::CHOOSE,
			'options' => [
				'left' => [
					'title' => esc_html__( 'Left', 'zeventra' ),
					'icon'  => 'eicon-text-align-left',
				],
				'center' => [
					'title' => esc_html__( 'Center', 'zeventra' ),
					'icon'  => 'eicon-text-align-center',
				],
				'right' => [
					'title' => esc_html__( 'Right', 'zeventra' ),
					'icon'  => 'eicon-text-align-right',
				],
			],
			'toggle' => true,
			'selectors' => [
				'{{WRAPPER}} .loc-description' => 'text-align: {{VALUE}};',
			],
		]
	);

	$this->start_controls_tabs( 'tabs_description_style' );

	/* Normal */
	$this->start_controls_tab(
		'tab_description_normal',
		[
			'label' => esc_html__( 'Normal', 'zeventra' ),
		]
	);

	$this->add_control(
		'ec_description_color',
		[
			'label' => esc_html__( 'Color', 'zeventra' ),
			'type'  => Controls_Manager::COLOR,
			'selectors' => [
				'{{WRAPPER}} .loc-description' => 'color: {{VALUE}};',
			],
		]
	);

	$this->add_responsive_control(
		'ec_description_scale',
		[
			'label' => esc_html__( 'Scale', 'zeventra' ),
			'type'  => Controls_Manager::SLIDER,
			'default' => [
				'size' => 1,
			],
			'range' => [
				'px' => [
					'min'  => 0.1,
					'max'  => 5,
					'step' => 0.1,
				],
			],
			'selectors' => [
				'{{WRAPPER}} .loc-description' => 'transform: scale({{SIZE}});',
			],
		]
	);

	$this->end_controls_tab();

	/* Hover */
	$this->start_controls_tab(
		'tab_description_hover',
		[
			'label' => esc_html__( 'Hover', 'zeventra' ),
		]
	);

	$this->add_control(
		'ec_description_hcolor',
		[
			'label' => esc_html__( 'Hover Color', 'zeventra' ),
			'type'  => Controls_Manager::COLOR,
			'selectors' => [
				'{{WRAPPER}} .loc-description:hover' => 'color: {{VALUE}};',
			],
		]
	);

	$this->add_responsive_control(
		'ec_description_hscale',
		[
			'label' => esc_html__( 'Scale', 'zeventra' ),
			'type'  => Controls_Manager::SLIDER,
			'default' => [
				'size' => 1,
			],
			'range' => [
				'px' => [
					'min'  => 0.1,
					'max'  => 5,
					'step' => 0.1,
				],
			],
			'selectors' => [
				'{{WRAPPER}} .event-builder-inner:hover .loc-description' => 'transform: scale({{SIZE}});',
			],
		]
	);

	$this->end_controls_tab();

	$this->end_controls_tabs();

	$this->add_responsive_control(
		'ec_description_margin',
		[
			'label' => esc_html__( 'Margin', 'zeventra' ),
			'type'  => Controls_Manager::DIMENSIONS,
			'size_units' => [ 'px', 'em', '%' ],
			'selectors' => [
				'{{WRAPPER}} .loc-description' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
			],
			'separator' => 'before',
		]
	);

	$this->add_responsive_control(
		'ec_description_padding',
		[
			'label' => esc_html__( 'Padding', 'zeventra' ),
			'type'  => Controls_Manager::DIMENSIONS,
			'size_units' => [ 'px', 'em', '%' ],
			'selectors' => [
				'{{WRAPPER}} .loc-description' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
			],
		]
	);

	$this->add_responsive_control(
		'ec_description_spacing',
		[
			'label' => esc_html__( 'Spacing', 'zeventra' ),
			'type'  => Controls_Manager::SLIDER,
			'size_units' => [ 'px', 'rem', 'em', '%' ],
			'default' => [
				'size' => 5,
				'unit' => 'px',
			],
			'selectors' => [
				'{{WRAPPER}} .loc-description' => 'margin-bottom: {{SIZE}}{{UNIT}};',
			],
		]
	);
	$this->end_controls_section();
    // locaton state style
	$this->start_controls_section(
		'section_style_state',
		[
			'label' => esc_html__( 'State', 'zeventra' ),
			'tab'   => Controls_Manager::TAB_STYLE,
		]
	);
	$this->add_group_control(
		Group_Control_Typography::get_type(),
		[
			'name' 			=> 'state_typography',
			'selector' 		=> '{{WRAPPER}} .loc-state'
		]
	);
	$this->add_control(
		'ec_state_align',
		[
			'label' => esc_html__( 'State Alignment', 'zeventra' ),
			'type' => Controls_Manager::CHOOSE,
			'options' => [
				'start' => [
					'state' => esc_html__( 'Left', 'zeventra' ),
					'icon' => 'eicon-text-align-left',
				],
				'center' => [
					'state' => esc_html__( 'Center', 'zeventra' ),
					'icon' => 'eicon-text-align-center',
				],
				'end' => [
					'state' => esc_html__( 'Right', 'zeventra' ),
					'icon' => 'eicon-text-align-right',
				],
			],
			'default' => 'start',
			'toggle' => true,
			'selectors' => [
				'{{WRAPPER}} .loc-state' => 'justify-content: {{VALUE}};',
			],
			'separator' => 'after',
		]
	);
	$this->start_controls_tabs( 'tabs_state_style' );
	$this->start_controls_tab(
		'tab_state_normal',
		[
			'label' => esc_html__( 'Normal', 'zeventra' ),
		]
	);
	$this->add_control(
		'ec_state_color',
		[
			'label' => esc_html__( 'Color', 'zeventra' ),
			'type' => Controls_Manager::COLOR,
			'default' => '',
			'selectors' => [
				'{{WRAPPER}} .loc-state' => 'color: {{VALUE}};',
			],
		]
	);
	$this->add_responsive_control(
		'ec_state_scale',
		[
			'label' => esc_html__( 'Scale', 'zeventra' ),
			'type' => Controls_Manager::SLIDER,
			'default' => [
				'size' => 1,
			],
			'range' => [
				'px' => [
					'min' => 0.1,
					'max' => 5,
					'step' => 0.1,
				],
			],
			'selectors' => [
				'{{WRAPPER}} .loc-state' => 'transform: scale({{SIZE}});'
			],
		]
	);	
	$this->end_controls_tab();
	$this->start_controls_tab(
		'tab_state_hover',
		[
			'label' => esc_html__( 'Hover', 'zeventra' ),
		]
	);		
	$this->add_control(
		'ec_state_hcolor',
		[
			'label' => esc_html__( 'Hover Color', 'zeventra' ),
			'type' => Controls_Manager::COLOR,
			'default' => '',
			'selectors' => [
				'{{WRAPPER}} .loc-state:hover' => 'color: {{VALUE}};',
			],
		]
	);
	$this->add_responsive_control(
		'ec_state_hscale',
		[
			'label' => esc_html__( 'Scale', 'zeventra' ),
			'type' => Controls_Manager::SLIDER,
			'default' => [
				'size' => 1,
			],
			'range' => [
				'px' => [
					'min' => 0.1,
					'max' => 5,
					'step' => 0.1,
				],
			],
			'selectors' => [
				'{{WRAPPER}} .event-builder-inner:hover .loc-state' => 'transform: scale({{SIZE}});'
			],
		]
	);	
	$this->end_controls_tab();
	$this->end_controls_tabs();
	$this->add_responsive_control(
		'ec_state_margin',
		[
			'label' => esc_html__( 'Margin', 'zeventra' ),
			'type' => Controls_Manager::DIMENSIONS,
			'size_units' => [ 'px', 'em', '%' ],
			'selectors' => [
				'{{WRAPPER}} .loc-state' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
			],
			'separator' => 'before',
		]
	);
	$this->add_responsive_control(
		'ec_state_padding',
		[
			'label' => esc_html__( 'Padding', 'zeventra' ),
			'type' => Controls_Manager::DIMENSIONS,
			'size_units' => [ 'px', 'em', '%' ],
			'selectors' => [
				'{{WRAPPER}} .loc-state' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
			],
		]
	);
	$this->add_responsive_control(
		'ec_state_spacing',
		[
			'label' => esc_html__( 'Spacing', 'zeventra' ),
			'type' => Controls_Manager::SLIDER,
			'size_units' => [ 'px', 'rem', 'em', '%' ],
			'default' => [
				'size' => 5,
				'unit' => 'px',
			],
			'range' => [
				'px' => [
					'min' => 0,
					'max' => 100,
				],
				'rem' => [
					'min' => 0,
					'max' => 20,
				],
				'em' => [
					'min' => 0,
					'max' => 20,
				],
				'%' => [
					'min' => 0,
					'max' => 100,
				]
			],
			'selectors' => [
				'{{WRAPPER}} .loc-state' => 'margin-bottom: {{SIZE}}{{UNIT}};',
				'(mobile){{WRAPPER}} .loc-state' => 'margin-bottom: {{SIZE}}{{UNIT}};',
			],
		]
	);		
	$this->end_controls_section();

	// city style
	$this->start_controls_section(
		'section_style_city',
		[
			'label' => esc_html__( 'City', 'zeventra' ),
			'tab'   => Controls_Manager::TAB_STYLE,
		]
	);
	$this->add_group_control(
		Group_Control_Typography::get_type(),
		[
			'name' 			=> 'city_typography',
			'selector' 		=> '{{WRAPPER}} .loc-city'
		]
	);
	$this->add_control(
		'ec_city_align',
		[
			'label' => esc_html__( 'City Alignment', 'zeventra' ),
			'type' => Controls_Manager::CHOOSE,
			'options' => [
				'start' => [
					'city' => esc_html__( 'Left', 'zeventra' ),
					'icon' => 'eicon-text-align-left',
				],
				'center' => [
					'city' => esc_html__( 'Center', 'zeventra' ),
					'icon' => 'eicon-text-align-center',
				],
				'end' => [
					'city' => esc_html__( 'Right', 'zeventra' ),
					'icon' => 'eicon-text-align-right',
				],
			],
			'default' => 'start',
			'toggle' => true,
			'selectors' => [
				'{{WRAPPER}} .loc-city' => 'justify-content: {{VALUE}};',
			],
			'separator' => 'after',
		]
	);
	$this->start_controls_tabs( 'tabs_city_style' );
	$this->start_controls_tab(
		'tab_city_normal',
		[
			'label' => esc_html__( 'Normal', 'zeventra' ),
		]
	);
	$this->add_control(
		'ec_city_color',
		[
			'label' => esc_html__( 'Color', 'zeventra' ),
			'type' => Controls_Manager::COLOR,
			'default' => '',
			'selectors' => [
				'{{WRAPPER}} .loc-city' => 'color: {{VALUE}};',
			],
		]
	);
	$this->add_responsive_control(
		'ec_city_scale',
		[
			'label' => esc_html__( 'Scale', 'zeventra' ),
			'type' => Controls_Manager::SLIDER,
			'default' => [
				'size' => 1,
			],
			'range' => [
				'px' => [
					'min' => 0.1,
					'max' => 5,
					'step' => 0.1,
				],
			],
			'selectors' => [
				'{{WRAPPER}} .loc-city' => 'transform: scale({{SIZE}});'
			],
		]
	);	
	$this->end_controls_tab();
	$this->start_controls_tab(
		'tab_city_hover',
		[
			'label' => esc_html__( 'Hover', 'zeventra' ),
		]
	);		
	$this->add_control(
		'ec_city_hcolor',
		[
			'label' => esc_html__( 'Hover Color', 'zeventra' ),
			'type' => Controls_Manager::COLOR,
			'default' => '',
			'selectors' => [
				'{{WRAPPER}} .loc-city a:hover' => 'color: {{VALUE}};',
			],
		]
	);
	$this->add_responsive_control(
		'ec_city_hscale',
		[
			'label' => esc_html__( 'Scale', 'zeventra' ),
			'type' => Controls_Manager::SLIDER,
			'default' => [
				'size' => 1,
			],
			'range' => [
				'px' => [
					'min' => 0.1,
					'max' => 5,
					'step' => 0.1,
				],
			],
			'selectors' => [
				'{{WRAPPER}} .event-builder-inner:hover .loc-city' => 'transform: scale({{SIZE}});'
			],
		]
	);	
	$this->end_controls_tab();
	$this->end_controls_tabs();
	$this->add_responsive_control(
		'ec_city_margin',
		[
			'label' => esc_html__( 'Margin', 'zeventra' ),
			'type' => Controls_Manager::DIMENSIONS,
			'size_units' => [ 'px', 'em', '%' ],
			'selectors' => [
				'{{WRAPPER}} .loc-city' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
			],
			'separator' => 'before',
		]
	);
	$this->add_responsive_control(
		'ec_city_padding',
		[
			'label' => esc_html__( 'Padding', 'zeventra' ),
			'type' => Controls_Manager::DIMENSIONS,
			'size_units' => [ 'px', 'em', '%' ],
			'selectors' => [
				'{{WRAPPER}} .loc-city' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
			],
		]
	);
	$this->add_responsive_control(
		'ec_city_spacing',
		[
			'label' => esc_html__( 'Spacing', 'zeventra' ),
			'type' => Controls_Manager::SLIDER,
			'size_units' => [ 'px', 'rem', 'em', '%' ],
			'default' => [
				'size' => 5,
				'unit' => 'px',
			],
			'range' => [
				'px' => [
					'min' => 0,
					'max' => 100,
				],
				'rem' => [
					'min' => 0,
					'max' => 20,
				],
				'em' => [
					'min' => 0,
					'max' => 20,
				],
				'%' => [
					'min' => 0,
					'max' => 100,
				]
			],
			'selectors' => [
				'{{WRAPPER}} .loc-city' => 'margin-bottom: {{SIZE}}{{UNIT}};',
				'(mobile){{WRAPPER}} .loc-city' => 'margin-bottom: {{SIZE}}{{UNIT}};',
			],
		]
	);		
	$this->end_controls_section();

	// country Section
	$this->start_controls_section(
		'section_style_cuntry',
		[
			'label' => esc_html__( 'Country', 'zeventra' ),
			'tab'   => Controls_Manager::TAB_STYLE,
		]
	);
	$this->add_group_control(
		Group_Control_Typography::get_type(),
		[
			'name' 			=> 'country_typography',
			'selector' 		=> '{{WRAPPER}} .loc-country'
		]
	);
	$this->add_control(
		'ec_country_align',
		[
			'label' => esc_html__( 'Country Alignment', 'zeventra' ),
			'type' => Controls_Manager::CHOOSE,
			'options' => [
				'start' => [
					'country' => esc_html__( 'Left', 'zeventra' ),
					'icon' => 'eicon-text-align-left',
				],
				'center' => [
					'country' => esc_html__( 'Center', 'zeventra' ),
					'icon' => 'eicon-text-align-center',
				],
				'end' => [
					'country' => esc_html__( 'Right', 'zeventra' ),
					'icon' => 'eicon-text-align-right',
				],
			],
			'default' => 'start',
			'toggle' => true,
			'selectors' => [
				'{{WRAPPER}} .loc-country' => 'justify-content: {{VALUE}};',
			],
			'separator' => 'after',
		]
	);
	$this->start_controls_tabs( 'tabs_country_style' );
	$this->start_controls_tab(
		'tab_country_normal',
		[
			'label' => esc_html__( 'Normal', 'zeventra' ),
		]
	);
	$this->add_control(
		'ec_country_color',
		[
			'label' => esc_html__( 'Color', 'zeventra' ),
			'type' => Controls_Manager::COLOR,
			'default' => '',
			'selectors' => [
				'{{WRAPPER}} .loc-country' => 'color: {{VALUE}};',
			],
		]
	);
	$this->add_responsive_control(
		'ec_country_scale',
		[
			'label' => esc_html__( 'Scale', 'zeventra' ),
			'type' => Controls_Manager::SLIDER,
			'default' => [
				'size' => 1,
			],
			'range' => [
				'px' => [
					'min' => 0.1,
					'max' => 5,
					'step' => 0.1,
				],
			],
			'selectors' => [
				'{{WRAPPER}} .loc-country' => 'transform: scale({{SIZE}});'
			],
		]
	);	
	$this->end_controls_tab();
	$this->start_controls_tab(
		'tab_country_hover',
		[
			'label' => esc_html__( 'Hover', 'zeventra' ),
		]
	);		
	$this->add_control(
		'ec_country_hcolor',
		[
			'label' => esc_html__( 'Hover Color', 'zeventra' ),
			'type' => Controls_Manager::COLOR,
			'default' => '',
			'selectors' => [
				'{{WRAPPER}} .loc-countr:hover' => 'color: {{VALUE}};',
			],
		]
	);
	$this->add_responsive_control(
		'ec_country_hscale',
		[
			'label' => esc_html__( 'Scale', 'zeventra' ),
			'type' => Controls_Manager::SLIDER,
			'default' => [
				'size' => 1,
			],
			'range' => [
				'px' => [
					'min' => 0.1,
					'max' => 5,
					'step' => 0.1,
				],
			],
			'selectors' => [
				'{{WRAPPER}} .event-builder-inner:hover .loc-country' => 'transform: scale({{SIZE}});'
			],
		]
	);	
	$this->end_controls_tab();
	$this->end_controls_tabs();
	$this->add_responsive_control(
		'ec_counrty_margin',
		[
			'label' => esc_html__( 'Margin', 'zeventra' ),
			'type' => Controls_Manager::DIMENSIONS,
			'size_units' => [ 'px', 'em', '%' ],
			'selectors' => [
				'{{WRAPPER}} .loc-country' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
			],
			'separator' => 'before',
		]
	);
	$this->add_responsive_control(
		'ec_country_padding',
		[
			'label' => esc_html__( 'Padding', 'zeventra' ),
			'type' => Controls_Manager::DIMENSIONS,
			'size_units' => [ 'px', 'em', '%' ],
			'selectors' => [
				'{{WRAPPER}} .loc-country' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
			],
		]
	);
	$this->add_responsive_control(
		'ec_country_spacing',
		[
			'label' => esc_html__( 'Spacing', 'zeventra' ),
			'type' => Controls_Manager::SLIDER,
			'size_units' => [ 'px', 'rem', 'em', '%' ],
			'default' => [
				'size' => 5,
				'unit' => 'px',
			],
			'range' => [
				'px' => [
					'min' => 0,
					'max' => 100,
				],
				'rem' => [
					'min' => 0,
					'max' => 20,
				],
				'em' => [
					'min' => 0,
					'max' => 20,
				],
				'%' => [
					'min' => 0,
					'max' => 100,
				]
			],
			'selectors' => [
				'{{WRAPPER}} .loc-country' => 'margin-bottom: {{SIZE}}{{UNIT}};',
				'(mobile){{WRAPPER}} .loc-country' => 'margin-bottom: {{SIZE}}{{UNIT}};',
			],
		]
	);		
	$this->end_controls_section();

    // latitude Section
	$this->start_controls_section(
		'section_style_latitude',
		[
			'label' => esc_html__( 'Latitude', 'zeventra' ),
			'tab'   => Controls_Manager::TAB_STYLE,
		]
	);
	$this->add_group_control(
		Group_Control_Typography::get_type(),
		[
			'name' 			=> 'latitude_typography',
			'selector' 		=> '{{WRAPPER}} .loc-latitude'
		]
	);
	$this->add_control(
		'ec_latitude_align',
		[
			'label' => esc_html__( 'LatitudeAlignment', 'zeventra' ),
			'type' => Controls_Manager::CHOOSE,
			'options' => [
				'start' => [
					'latitude' => esc_html__( 'Left', 'zeventra' ),
					'icon' => 'eicon-text-align-left',
				],
				'center' => [
					'latitude' => esc_html__( 'Center', 'zeventra' ),
					'icon' => 'eicon-text-align-center',
				],
				'end' => [
					'latitude' => esc_html__( 'Right', 'zeventra' ),
					'icon' => 'eicon-text-align-right',
				],
			],
			'default' => 'start',
			'toggle' => true,
			'selectors' => [
				'{{WRAPPER}} .loc-latitude' => 'justify-content: {{VALUE}};',
			],
			'separator' => 'after',
		]
	);
	$this->start_controls_tabs( 'tabs_latitude_style' );
	$this->start_controls_tab(
		'tab_latitude_normal',
		[
			'label' => esc_html__( 'Normal', 'zeventra' ),
		]
	);
	$this->add_control(
		'ec_latitude_color',
		[
			'label' => esc_html__( 'Color', 'zeventra' ),
			'type' => Controls_Manager::COLOR,
			'default' => '',
			'selectors' => [
				'{{WRAPPER}} .loc-latitude' => 'color: {{VALUE}};',
			],
		]
	);
	$this->add_responsive_control(
		'ec_latitude_scale',
		[
			'label' => esc_html__( 'Scale', 'zeventra' ),
			'type' => Controls_Manager::SLIDER,
			'default' => [
				'size' => 1,
			],
			'range' => [
				'px' => [
					'min' => 0.1,
					'max' => 5,
					'step' => 0.1,
				],
			],
			'selectors' => [
				'{{WRAPPER}} .loc-latitude' => 'transform: scale({{SIZE}});'
			],
		]
	);	
	$this->end_controls_tab();
	$this->start_controls_tab(
		'tab_latitude_hover',
		[
			'label' => esc_html__( 'Hover', 'zeventra' ),
		]
	);		
	$this->add_control(
		'ec_latitude_hcolor',
		[
			'label' => esc_html__( 'Hover Color', 'zeventra' ),
			'type' => Controls_Manager::COLOR,
			'default' => '',
			'selectors' => [
				'{{WRAPPER}} .loc-latitude:hover' => 'color: {{VALUE}};',
			],
		]
	);
	$this->add_responsive_control(
		'ec_latitude_hscale',
		[
			'label' => esc_html__( 'Scale', 'zeventra' ),
			'type' => Controls_Manager::SLIDER,
			'default' => [
				'size' => 1,
			],
			'range' => [
				'px' => [
					'min' => 0.1,
					'max' => 5,
					'step' => 0.1,
				],
			],
			'selectors' => [
				'{{WRAPPER}} .event-builder-inner:hover .loc-latitude' => 'transform: scale({{SIZE}});'
			],
		]
	);	
	$this->end_controls_tab();
	$this->end_controls_tabs();
	$this->add_responsive_control(
		'ec_latitude_margin',
		[
			'label' => esc_html__( 'Margin', 'zeventra' ),
			'type' => Controls_Manager::DIMENSIONS,
			'size_units' => [ 'px', 'em', '%' ],
			'selectors' => [
				'{{WRAPPER}} .loc-latitude' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
			],
			'separator' => 'before',
		]
	);
	$this->add_responsive_control(
		'ec_latitude_padding',
		[
			'label' => esc_html__( 'Padding', 'zeventra' ),
			'type' => Controls_Manager::DIMENSIONS,
			'size_units' => [ 'px', 'em', '%' ],
			'selectors' => [
				'{{WRAPPER}} .loc-latitude' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
			],
		]
	);
	$this->add_responsive_control(
		'ec_latitude_spacing',
		[
			'label' => esc_html__( 'Spacing', 'zeventra' ),
			'type' => Controls_Manager::SLIDER,
			'size_units' => [ 'px', 'rem', 'em', '%' ],
			'default' => [
				'size' => 5,
				'unit' => 'px',
			],
			'range' => [
				'px' => [
					'min' => 0,
					'max' => 100,
				],
				'rem' => [
					'min' => 0,
					'max' => 20,
				],
				'em' => [
					'min' => 0,
					'max' => 20,
				],
				'%' => [
					'min' => 0,
					'max' => 100,
				]
			],
			'selectors' => [
				'{{WRAPPER}} .loc-latitude' => 'margin-bottom: {{SIZE}}{{UNIT}};',
				'(mobile){{WRAPPER}} .loc-latitude' => 'margin-bottom: {{SIZE}}{{UNIT}};',
			],
		]
	);		
	$this->end_controls_section();

    // longitude Section
	$this->start_controls_section(
		'section_style_longitude',
		[
			'label' => esc_html__( 'Longitude', 'zeventra' ),
			'tab'   => Controls_Manager::TAB_STYLE,
		]
	);
	$this->add_group_control(
		Group_Control_Typography::get_type(),
		[
			'name' 			=> 'longitude_typography',
			'selector' 		=> '{{WRAPPER}} .loc-longitude'
		]
	);
	$this->add_control(
		'ec_longitude_align',
		[
			'label' => esc_html__( 'Longitude Alignment', 'zeventra' ),
			'type' => Controls_Manager::CHOOSE,
			'options' => [
				'start' => [
					'longitude' => esc_html__( 'Left', 'zeventra' ),
					'icon' => 'eicon-text-align-left',
				],
				'center' => [
					'longitude' => esc_html__( 'Center', 'zeventra' ),
					'icon' => 'eicon-text-align-center',
				],
				'end' => [
					'longitude' => esc_html__( 'Right', 'zeventra' ),
					'icon' => 'eicon-text-align-right',
				],
			],
			'default' => 'start',
			'toggle' => true,
			'selectors' => [
				'{{WRAPPER}} .loc-longitude' => 'justify-content: {{VALUE}};',
			],
			'separator' => 'after',
		]
	);
	$this->start_controls_tabs( 'tabs_longitude_style' );
	$this->start_controls_tab(
		'tab_longitude_normal',
		[
			'label' => esc_html__( 'Normal', 'zeventra' ),
		]
	);
	$this->add_control(
		'ec_longitude_color',
		[
			'label' => esc_html__( 'Color', 'zeventra' ),
			'type' => Controls_Manager::COLOR,
			'default' => '',
			'selectors' => [
				'{{WRAPPER}} .loc-longitude' => 'color: {{VALUE}};',
			],
		]
	);
	$this->add_responsive_control(
		'ec_longitude_scale',
		[
			'label' => esc_html__( 'Scale', 'zeventra' ),
			'type' => Controls_Manager::SLIDER,
			'default' => [
				'size' => 1,
			],
			'range' => [
				'px' => [
					'min' => 0.1,
					'max' => 5,
					'step' => 0.1,
				],
			],
			'selectors' => [
				'{{WRAPPER}} .loc-longitude' => 'transform: scale({{SIZE}});'
			],
		]
	);	
	$this->end_controls_tab();
	$this->start_controls_tab(
		'tab_longitude_hover',
		[
			'label' => esc_html__( 'Hover', 'zeventra' ),
		]
	);		
	$this->add_control(
		'ec_longitude_hcolor',
		[
			'label' => esc_html__( 'Hover Color', 'zeventra' ),
			'type' => Controls_Manager::COLOR,
			'default' => '',
			'selectors' => [
				'{{WRAPPER}} .loc-longitude:hover' => 'color: {{VALUE}};',
			],
		]
	);
	$this->add_responsive_control(
		'ec_longitude_hscale',
		[
			'label' => esc_html__( 'Scale', 'zeventra' ),
			'type' => Controls_Manager::SLIDER,
			'default' => [
				'size' => 1,
			],
			'range' => [
				'px' => [
					'min' => 0.1,
					'max' => 5,
					'step' => 0.1,
				],
			],
			'selectors' => [
				'{{WRAPPER}} .event-builder-inner:hover .loc-longitude' => 'transform: scale({{SIZE}});'
			],
		]
	);	
	$this->end_controls_tab();
	$this->end_controls_tabs();
	$this->add_responsive_control(
		'ec_longitude_margin',
		[
			'label' => esc_html__( 'Margin', 'zeventra' ),
			'type' => Controls_Manager::DIMENSIONS,
			'size_units' => [ 'px', 'em', '%' ],
			'selectors' => [
				'{{WRAPPER}} .loc-longitude' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
			],
			'separator' => 'before',
		]
	);
	$this->add_responsive_control(
		'ec_longitude_padding',
		[
			'label' => esc_html__( 'Padding', 'zeventra' ),
			'type' => Controls_Manager::DIMENSIONS,
			'size_units' => [ 'px', 'em', '%' ],
			'selectors' => [
				'{{WRAPPER}} .loc-longitude' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
			],
		]
	);
	$this->add_responsive_control(
		'ec_longitude_spacing',
		[
			'label' => esc_html__( 'Spacing', 'zeventra' ),
			'type' => Controls_Manager::SLIDER,
			'size_units' => [ 'px', 'rem', 'em', '%' ],
			'default' => [
				'size' => 5,
				'unit' => 'px',
			],
			'range' => [
				'px' => [
					'min' => 0,
					'max' => 100,
				],
				'rem' => [
					'min' => 0,
					'max' => 20,
				],
				'em' => [
					'min' => 0,
					'max' => 20,
				],
				'%' => [
					'min' => 0,
					'max' => 100,
				]
			],
			'selectors' => [
				'{{WRAPPER}} .loc-longitude' => 'margin-bottom: {{SIZE}}{{UNIT}};',
				'(mobile){{WRAPPER}} .loc-longitude' => 'margin-bottom: {{SIZE}}{{UNIT}};',
			],
		]
	);		
	$this->end_controls_section();


    // Style Image Section
	$this->start_controls_section(
		'section_style_image',
		[
			'label' => esc_html__( 'Image', 'zeventra' ),
			'tab'   => Controls_Manager::TAB_STYLE,
		]
	);

    $this->add_control(
        "ec_resize_opt",
        [
            "label"   => esc_html__( "Resize Option", 'zeventra' ),
            "type"    => Controls_Manager::SWITCHER,
            "default" => "no"
        ]
    );
    $this->add_responsive_control(
        'ec_image_size',
        [
            'label' => esc_html__( 'Image Size', 'zeventra' ),
            'type'  => Controls_Manager::SLIDER,
            'size_units' => [ '%' ],
            'range' => [
                '%' => [ 'min' => 0, 'max' => 100 ],
            ],
            'default' => [
                'unit' => '%',
                'size' => 50,
            ],
            'condition' => [
                'ec_resize_opt' => 'yes',
            ],
            'selectors' => [
                '{{WRAPPER}} .post-thumb > a > img' =>
                    'width: {{SIZE}}% !important; max-width: {{SIZE}}% !important;',
            ],
        ]
    );
	$this->add_responsive_control(
		'ec_image_spacing',
		[
			'label' => esc_html__( 'Image Spacing', 'zeventra' ),
			'type' => Controls_Manager::SLIDER,
			'size_units' => [ 'px', 'rem', 'em', '%' ],
			'range' => [
				'px' => [
					'min' => 0,
					'max' => 100,
				],
				'rem' => [
					'min' => 0,
					'max' => 20,
				],
				'em' => [
					'min' => 0,
					'max' => 20,
				],
				'%' => [
					'min' => 0,
					'max' => 100,
				]
			],
			'selectors' => [
				'{{WRAPPER}} .post-thumb' => 'margin-bottom: {{SIZE}}{{UNIT}};'
			],
		]
	);	
	$this->add_control(
		'ec_img_bg_color',
		[
			'label' => esc_html__( 'Background Color', 'zeventra' ),
			'type' => Controls_Manager::COLOR,
			'default' => '',
			'selectors' => [
				'{{WRAPPER}} .post-thumb > a > img' => 'background-color: {{VALUE}};'
			]
		]
	);
	$this->add_responsive_control(
		'ec_img_padding',
		[
			'label' => esc_html__( 'Padding', 'zeventra' ),
			'type' => Controls_Manager::DIMENSIONS,
			'selectors' => [
				'{{WRAPPER}} .post-thumb > a > img' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
			]
		]
	);
	$this->add_responsive_control(
		'ec_img_margin',
		[
			'label' => esc_html__( 'Margin', 'zeventra' ),
			'type' => Controls_Manager::DIMENSIONS,
			'size_units' => [ 'px', 'em', '%' ],
			'selectors' => [
				'{{WRAPPER}} .event-builder-inner .post-thumb' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
			],
			'separator' => 'before',
		]
	);
	$this->add_control(
		'ec_img_border_radius',
		[
			'label' => esc_html__( 'Border Radius', 'zeventra' ),
			'type' => Controls_Manager::DIMENSIONS,
			'size_units' => [ 'px', '%' ],
			'selectors' => [
				'{{WRAPPER}} .post-thumb' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				'{{WRAPPER}} .post-thumb img' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
			],
		]
	);
	$this->add_group_control(
		Group_Control_Border::get_type(),
			[
				'name' => 'img_border',
				'label' => esc_html__( 'Border', 'zeventra' ),
				'selector' => '{{WRAPPER}} .post-thumb > a > img'
			]
	);
	$this->end_controls_section();
    //  Style Button Section
	$this->start_controls_section(
		'button_section_style',
		[
			'label' => esc_html__( 'Read More Button', 'zeventra' ),
			'tab' => Controls_Manager::TAB_STYLE,
		]
	);
	$this->add_responsive_control(
			'ec_button_alignment',
			[
				'label' => esc_html__( 'Alignment', 'zeventra' ),
				'type' => Controls_Manager::CHOOSE,
				'options' => [
					'left' => [
						'title' => esc_html__( 'Left', 'zeventra' ),
						'icon'  => 'eicon-text-align-left',
					],
					'center' => [
						'title' => esc_html__( 'Center', 'zeventra' ),
						'icon'  => 'eicon-text-align-center',
					],
					'right' => [
						'title' => esc_html__( 'Right', 'zeventra' ),
						'icon'  => 'eicon-text-align-right',
					],
				],
				'default' => 'left',
				'selectors' => [
					'{{WRAPPER}} .ec-read-more' => 'text-align: {{VALUE}};',
				],
				'separator' => 'before',
			]
		);
	$this->add_responsive_control(
		'ec_button_text_padding',
		[
			'label' => esc_html__( 'Padding', 'zeventra' ),
			'type' => Controls_Manager::DIMENSIONS,
			'size_units' => [ 'px', 'em', '%' ],
			'default' => [
				'top'	 => '10',
				'left'	 => '20',
				'bottom' => '10',
				'right'  => '20',
				'unit'	 => 'px'
			],
			'selectors' => [
				'{{WRAPPER}} .ec-read-more a' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
			],
			'separator' => 'before',
		]
	);
	$this->add_responsive_control(
		'ec_button_margin',
		[
			'label' => esc_html__( 'margin', 'zeventra' ),
			'type' => Controls_Manager::DIMENSIONS,
			'size_units' => [ 'px', 'em', '%' ],
			'selectors' => [
				'{{WRAPPER}} .ec-read-more' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
			],
			'separator' => 'before',
		]
	);
	$this->start_controls_tabs( 'tabs_button_style' );		
	$this->start_controls_tab(
		'tab_button_normal',
		[
			'label' => esc_html__( 'Normal', 'zeventra' ),
		]
	);
	$this->add_control(
		'ec_button_text_color',
		[
			'label' => esc_html__( 'Text Color', 'zeventra' ),
			'type' => Controls_Manager::COLOR,
			'default' => '#ffffff',
			'selectors' => [
				'{{WRAPPER}} .ec-read-more a' => 'fill: {{VALUE}}; color: {{VALUE}};',
			],
		]
	);
	$this->add_control(
		'ec_button_background_color',
		[
			'label' => esc_html__( 'Background Color', 'zeventra' ),
			'type' => Controls_Manager::COLOR,
			'default' => '#333333',
			'selectors' => [
				'{{WRAPPER}} .ec-read-more a' => 'background-color: {{VALUE}};',
			],
		]
	);
	$this->end_controls_tab();
	$this->start_controls_tab(
		'tab_button_hover',
		[
			'label' => esc_html__( 'Hover', 'zeventra' ),
		]
	);
	$this->add_control(
		'ec_button_hover_color',
		[
			'label' => esc_html__( 'Text Color', 'zeventra' ),
			'type' => Controls_Manager::COLOR,
			'selectors' => [
				'{{WRAPPER}} .ec-read-more a:hover, {{WRAPPER}} .ec-read-more a:focus' => 'color: {{VALUE}};',
			],
		]
	);
	$this->add_control(
		'ec_button_background_hover_color',
		[
			'label' => esc_html__( 'Background Color', 'zeventra' ),
			'type' => Controls_Manager::COLOR,
			'selectors' => [
				'{{WRAPPER}} .ec-read-more a:hover, {{WRAPPER}} .ec-read-more a:focus' => 'background-color: {{VALUE}};',
			],
		]
	);
	$this->end_controls_tab();
	$this->end_controls_tabs();
	$this->add_group_control(
		Group_Control_Border::get_type(),
		[
			'name' => 'border',
			'selector' => '{{WRAPPER}} .ec-read-more a',
			'separator' => 'before',
		]
	);
	$this->add_control(
		'ec_button_border_radius',
		[
			'label' => esc_html__( 'Border Radius', 'zeventra' ),
			'type' => Controls_Manager::DIMENSIONS,
			'size_units' => [ 'px', '%' ],
			'selectors' => [
				'{{WRAPPER}} .ec-read-more a' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
			],
		]
	);
	$this->add_group_control(
		Group_Control_Box_Shadow::get_type(),
		[
			'name' => 'button_box_shadow',
			'selector' => '{{WRAPPER}} .ec-read-more a',
		]
	);
	\Zeventra\Elementor\Controls\Widget_Styles::register_button_icon_size( $this, 'button_icon_size', array( '.ec-read-more' ) );
	$this->add_group_control(
		Group_Control_Typography::get_type(),
		[
			'name' 			=> 'button_typography',
			'selector' 		=> '{{WRAPPER}} .ec-read-more a'
		]
	);
	$this->add_responsive_control(
		'ec_readmore_alignment',
		[
			'label'   => esc_html__( 'Alignment', 'zeventra' ),
			'type'    => Controls_Manager::CHOOSE,
			'options' => [
				'left' => [
					'title' => esc_html__( 'Left', 'zeventra' ),
					'icon'  => 'eicon-text-align-left',
				],
				'center' => [
					'title' => esc_html__( 'Center', 'zeventra' ),
					'icon'  => 'eicon-text-align-center',
				],
				'right' => [
					'title' => esc_html__( 'Right', 'zeventra' ),
					'icon'  => 'eicon-text-align-right',
				],
			],
			'default' => 'left',
			'selectors' => [
				'{{WRAPPER}} .ec-read-more' => 'text-align: {{VALUE}};',
			],
		]
	);
	$this->end_controls_section();

    // Style Overlay Section
	$this->start_controls_section(
		'section_style_overlay',
		[
			'label' => esc_html__( 'Overlay', 'zeventra' ),
			'tab'   => Controls_Manager::TAB_STYLE,
		]
	);	
	$this->add_group_control(
		Group_Control_Typography::get_type(),
		[
			'name' 			=> 'ovelay_typography',
			'selector' 		=> '{{WRAPPER}} .post-overlay-items'
		]
	);	
	$this->add_responsive_control(
		'ec_overlay_padding',
		[
			'label' => esc_html__( 'Padding', 'zeventra' ),
			'type' => Controls_Manager::DIMENSIONS,
			'size_units' => [ 'px', 'em', '%' ],
			'selectors' => [
				'{{WRAPPER}} .post-overlay-items' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
			],
			'separator' => 'before',
		]
	);
	$this->add_responsive_control(
		'ec_overlay_border_radius',
		[
			'label' => esc_html__( 'Border Radius', 'zeventra' ),
			'type' => Controls_Manager::DIMENSIONS,
			'size_units' => [ 'px', '%', 'em' ],
			'selectors' => [
				'{{WRAPPER}} .event-builder-inner .post-overlay-items' =>'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				'{{WRAPPER}} .zozo-location-inner .post-overlay-items' =>'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
			],
		]
	);
	$this->add_responsive_control(
		'ec_overlay_position',
		[
			'label' => esc_html__( 'Overlay Position', 'zeventra' ),
			'type' => Controls_Manager::DIMENSIONS,
			'size_units' => [ 'px', '%', 'em' ],

			'default' => [
				'top'    => 0,
				'right'  => 0,
				'bottom' => 0,
				'left'   => 0,
				'unit'   => 'px',
				'isLinked' => false,
			],

			'selectors' => [
				'{{WRAPPER}} .post-overlay-items' =>
					'top: {{TOP}}{{UNIT}}; 
					right: {{RIGHT}}{{UNIT}}; 
					bottom: {{BOTTOM}}{{UNIT}}; 
					left: {{LEFT}}{{UNIT}};',
			],
		]
	);
	$this->add_responsive_control(
		'ec_overlay_item_align_x',
		[
			'label' => esc_html__( 'Horizontal Align', 'zeventra' ),
			'type' => Controls_Manager::CHOOSE,
			'options' => [
				'start' => [
					'title' => esc_html__( 'Left', 'zeventra' ),
					'icon' => 'eicon-text-align-left',
				],
				'center' => [
					'title' => esc_html__( 'Center', 'zeventra' ),
					'icon' => 'eicon-text-align-center',
				],
				'end' => [
					'title' => esc_html__( 'Right', 'zeventra' ),
					'icon' => 'eicon-text-align-right',
				],
			],
			'default' => 'center',
			'toggle' => true,
			'selectors' => [
				'{{WRAPPER}} .post-overlay-items' => 'align-items: {{VALUE}};',
			],
			'separator' => 'before',
		]
	);
	$this->add_responsive_control(
		'ec_overlay_item_align_y',
		[
			'label' => esc_html__( 'Vertical Align', 'zeventra' ),
			'type' => Controls_Manager::CHOOSE,
			'options' => [
				'start' => [
					'title' => esc_html__( 'Top', 'zeventra' ),
					'icon' => 'eicon-v-align-top',
				],
				'center' => [
					'title' => esc_html__( 'Middle', 'zeventra' ),
					'icon' => 'eicon-v-align-middle',
				],
				'end' => [
					'title' => esc_html__( 'Bottom', 'zeventra' ),
					'icon' => 'eicon-v-align-bottom',
				],
			],
			'default' => 'center',
			'toggle' => true,
			'selectors' => [
				'{{WRAPPER}} .post-overlay-items' => 'justify-content: {{VALUE}};',
			],
		]
	);
	$this->start_controls_tabs( 'tabs_overlay_style' );
	$this->start_controls_tab(
		'tab_overlay_normal',
		[
			'label' => esc_html__( 'Normal', 'zeventra' ),
		]
	);
	$this->add_control(
		'ec_overlay_bg_color',
		[
			'label' => esc_html__( 'Background', 'zeventra' ),
			'type' => Controls_Manager::COLOR,
			'default' => '#000000',
			'selectors' => [
				'{{WRAPPER}} .event-builder-inner .post-overlay-items' => 'background-color: {{VALUE}};',
			],
		]
	);
	$this->add_control(
	    'ec_backdrop_filter_blur',
	    [
	        'label' => esc_html__( 'Blur', 'zeventra' ),
	        'type' => Controls_Manager::SLIDER,
	        'range' => [
	            'px' => [
	                'min' => 0,
	                'max' => 10,
	                'step' => 0.1,
	            ],
	        ],
			'selectors' => [
				'{{WRAPPER}} .event-builder-inner .post-overlay-items' => 'backdrop-filter: blur({{SIZE}}px);',
			],
	    ]
	);
	$this->end_controls_tab();
	$this->start_controls_tab(
		'tab_overlay_hover',
		[
			'label' => esc_html__( 'Hover', 'zeventra' ),
		]
	);
	$this->add_control(
		'ec_overlay_bg_hcolor',
		[
			'label' => esc_html__( 'Background', 'zeventra' ),
			'type' => Controls_Manager::COLOR,
			'default' => '#00000091',
			'selectors' => [
				'{{WRAPPER}} .event-builder-inner:hover .post-overlay-items' => 'background-color: {{VALUE}};',
			],
		]
	);
	$this->add_control(
	    'ec_backdrop_filter_blur_hr',
	    [
	        'label' => esc_html__( 'Blur', 'zeventra' ),
	        'type' => Controls_Manager::SLIDER,
	        'range' => [
	            'px' => [
	                'min' => 0,
	                'max' => 10,
	                'step' => 0.1,
	            ],
	        ],
			'selectors' => [
				'{{WRAPPER}} .event-builder-inner:hover .post-overlay-items' => 'backdrop-filter: blur({{SIZE}}px);',
			],
	    ]
	);
	$this->end_controls_tab();
	$this->end_controls_tabs();
	$this->add_control(
		'hr2',
		[
			'type' => Controls_Manager::DIVIDER,
			'style' => 'thick',
		]
	);
	$this->add_control(
		'head1',
		[
			'label' => esc_html__( 'Zoom/Link Icon', 'zeventra' ),
			'type' => Controls_Manager::HEADING,
		]
	);
	$this->start_controls_tabs( 'tabs_overlay_icon' );
	$this->start_controls_tab(
		'icon_overlay_normal',
		[
			'label' => esc_html__( 'Normal', 'zeventra' ),
		]
	);
	$this->add_control(
		'ec_overlay_icon_clr',
		[
			'label' => esc_html__( 'Color', 'zeventra' ),
			'type' => Controls_Manager::COLOR,
			'default' => '',
			'selectors' => [
				'{{WRAPPER}} .event-builder-inner .post-overlay-items .post-icons a',
				'{{WRAPPER}} .event-builder-inner .post-overlay-items a'=> 'color: {{VALUE}};',
			],
		]
	);
	$this->add_control(
		'ec_overlay_bg_clr',
		[
			'label' => esc_html__( 'Background Color', 'zeventra' ),
			'type' => Controls_Manager::COLOR,
			'default' => '',
			'selectors' => [
				'{{WRAPPER}} .event-builder-inner .post-overlay-items .post-icons a' => 'background-color: {{VALUE}};',
			],
		]
	);
	$this->end_controls_tab();
	$this->start_controls_tab(
		'icon_overlay_hover',
		[
			'label' => esc_html__( 'Hover', 'zeventra' ),
		]
	);
	$this->add_control(
		'ec_overlay_icon_hr_clr',
		[
			'label' => esc_html__( 'Color', 'zeventra' ),
			'type' => Controls_Manager::COLOR,
			'default' => '',
			'selectors' => [
				'{{WRAPPER}} .event-builder-inner .post-overlay-items .post-icons a:hover',
				'{{WRAPPER}} .event-builder-inner .post-overlay-items a:hover'=> 'color: {{VALUE}};',
			],
		]
	);
	$this->add_control(
		'ec_overlay_icon_hr_bgclr',
		[
			'label' => esc_html__( 'Background Color', 'zeventra' ),
			'type' => Controls_Manager::COLOR,
			'default' => '',
			'selectors' => [
				'{{WRAPPER}} .event-builder-inner .post-overlay-items .post-icons a:hover' => 'background-color: {{VALUE}};',
			],
		]
	);
	$this->end_controls_tab();
	$this->end_controls_tabs();
	$this->add_control(
		'hr3',
		[
			'type' => Controls_Manager::DIVIDER,
			'style' => 'thick',
		]
	);
	$this->add_responsive_control(
		'icon_br_rad',
		[
			'label' => esc_html__( 'Border Radius', 'zeventra' ),
			'type' => Controls_Manager::DIMENSIONS,
			'size_units' => [ 'px', 'em', '%' ],
			'selectors' => [
				'{{WRAPPER}} .event-builder-inner .post-overlay-items .post-icons a' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
			],
		]
	);
	$this->end_controls_section();
	/* Slider-style */
    $this->start_controls_section(
		'ec_section_style',
		[
			'label' => esc_html__( 'Slider', 'zeventra' ),
			'tab'   => Controls_Manager::TAB_STYLE,
		]
	);
	$this->add_responsive_control(
        'ec_slide_width',
        [
            'label' => esc_html__('Slide Width', 'zeventra'),
			'type'  => \Elementor\Controls_Manager::SLIDER,
			'size_units' => ['px', '%', 'rem', 'em'],
			'range' => [
				'px' => [
					'min' => 0,
					'max' => 1000,
				],
				'%'  => [
					'min' => 0,
					'max' => 100,
				],
				'rem'=> [
					'min' => 0,
					'max' => 50,
				],
				'em'=> [
					'min' => 0,
					'max' => 50,
				]
			],
			'selectors' => [
				'{{WRAPPER}} .swiper' => 'width: {{SIZE}}{{UNIT}};',
			]
        ]
    );
	$this->add_responsive_control(
        'ec_slide_height',
        [
            'label' => esc_html__('Slide Height', 'zeventra'),
			'type'  => \Elementor\Controls_Manager::SLIDER,
			'size_units' => ['px', '%', 'rem', 'em'],
			'range' => [
				'px' => [
					'min' => 0,
					'max' => 1000,
				],
				'%'  => [
					'min' => 0,
					'max' => 100,
				],
				'rem'=> [
					'min' => 0,
					'max' => 50,
				],
				'em'=> [
					'min' => 0,
					'max' => 50,
				]
			],
			'selectors' => [
				'{{WRAPPER}} .swiper-slide' => 'height: {{SIZE}}{{UNIT}};',
			]
        ]
    );
	$this->add_control(
		'ec_hr5',
		[
			'type' => \Elementor\Controls_Manager::DIVIDER,
			'style' => 'thick',
		]
	);
	$this->add_control(
		'ec_head3',
		[
			'label' => esc_html__( 'Navigation Icon', 'zeventra' ),
			'type' => \Elementor\Controls_Manager::HEADING,
		]
	);
	$this->add_control(
		'ec_slider_nav_clr',
		[
			'label' => esc_html__( 'Color', 'zeventra' ),
			'type' => Controls_Manager::COLOR,
			'default' => '',
			'selectors' => [
				'{{WRAPPER}} .swiper-button-next' => 'color: {{VALUE}};',
				'{{WRAPPER}} .swiper-button-prev' => 'color: {{VALUE}};',
			],
		]
	);
	$this->add_control(
		'ec_slider_nav_bgclr',
		[
			'label' => esc_html__( 'Background Color', 'zeventra' ),
			'type' => Controls_Manager::COLOR,
			'default' => '',
			'selectors' => [
				'{{WRAPPER}} .swiper-button-next' => 'background-color: {{VALUE}};',
				'{{WRAPPER}} .swiper-button-prev' => 'background-color: {{VALUE}};',
			],
		]
	);
	$this->add_control(
		'ec_hr7',
		[
			'type' => \Elementor\Controls_Manager::DIVIDER,
			'style' => 'thick',
		]
	);
	$this->add_responsive_control(
		'ec_slide_nav_font_size',
		[
			'label'	=> esc_html__( 'Size', 'zeventra' ),
			'type'	=> Controls_Manager::SLIDER,
			'size_units' => [ 'px', 'rem', 'em', '%' ],
			'default' => [
				'size' => 30,
				'unit' => 'px',
			],
			'range' => [
				'px' => [
					'min' => 0,
					'max' => 100,
				],
				'rem' => [
					'min' => 0,
					'max' => 20,
				],
				'em' => [
					'min' => 0,
					'max' => 20,
				],
				'%' => [
					'min' => 0,
					'max' => 100,
				]
			],
			'selectors' => [
				'{{WRAPPER}} .swiper-button-next' => '--swiper-navigation-size: {{SIZE}}{{UNIT}};',
				'{{WRAPPER}} .swiper-button-prev' => '--swiper-navigation-size: {{SIZE}}{{UNIT}};',
				'{{WRAPPER}} .swiper-button-next svg' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
				'{{WRAPPER}} .swiper-button-prev svg' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
			],
		]
	);
	$this->add_responsive_control(
		'ec_slide_nav_padding',
		[
			'label' => esc_html__( 'Padding', 'zeventra' ),
			'type' => Controls_Manager::DIMENSIONS,
			'size_units' => [ 'px', 'em', '%' ],
			'selectors' => [
				'{{WRAPPER}} .swiper-button-next' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				'{{WRAPPER}} .swiper-button-prev' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
			],
		]
	);
	$this->add_responsive_control(
		'ec_slide_nav_margin',
		[
			'label' => esc_html__( 'Margin', 'zeventra' ),
			'type' => Controls_Manager::DIMENSIONS,
			'size_units' => [ 'px', 'em', '%' ],
			'selectors' => [
				'{{WRAPPER}} .swiper-button-next, {{WRAPPER}} .swiper-button-prev' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
			],
		]
	);
	$this->add_responsive_control(
		'nav_prev_top',
		[
			'label'     => __( 'Prev Top&Bottom', 'zeventra' ),
			'type'      => Controls_Manager::SLIDER,
			'range'     => ['px' => ['min' => -1500, 'max' => 1500]],
			'selectors' => [
				"{{WRAPPER}} .swiper-button-prev" => "top: {{SIZE}}{{UNIT}} !important;",
			],
		]
	);
	$this->add_responsive_control(
		'nav_prev_left',
		[
			'label'     => __( 'Prev Left&Right', 'zeventra' ),
			'type'      => Controls_Manager::SLIDER,
			'range'     => ['px' => ['min' => -1500, 'max' => 1500]],
			'selectors' => [
				"{{WRAPPER}} .swiper-button-prev" => "left: {{SIZE}}{{UNIT}} !important;",
			],
		]
	);
	$this->add_responsive_control(
		'nav_next_top',
		[
			'label'     => __( 'Next Top&Bottom', 'zeventra' ),
			'type'      => Controls_Manager::SLIDER,
			'range'     => ['px' => ['min' => -1500, 'max' => 1500]],
			'selectors' => [
				"{{WRAPPER}} .swiper-button-next" => "top: {{SIZE}}{{UNIT}} !important;",
			],
		]
	);
	$this->add_responsive_control(
		'nav_next_right',
		[
			'label'     => __( 'Next Right&Left', 'zeventra' ),
			'type'      => Controls_Manager::SLIDER,
			'range'     => ['px' => ['min' => -1500, 'max' => 1500]],
			'selectors' => [
				"{{WRAPPER}} .swiper-button-next" => "right: {{SIZE}}{{UNIT}} !important;",
			],
		]
	);
	$this->add_responsive_control(
		'ec_slide_nav_border_radius',
		[
			'label' => esc_html__( 'Border radius', 'zeventra' ),
			'type' => Controls_Manager::DIMENSIONS,
			'size_units' => [ 'px', 'em', '%' ],
			'selectors' => [
				'{{WRAPPER}} .swiper-button-next, {{WRAPPER}} .swiper-button-prev' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
			],
		]
	);
	$this->add_group_control(
		Group_Control_Border::get_type(),
		[
			'name' => 'slide_nav_border',
			'label' => esc_html__( 'Border', 'zeventra' ),
			'selector' => '{{WRAPPER}} .swiper-button-next, {{WRAPPER}} .swiper-button-prev',
		]
	);
	$this->add_group_control(
		Group_Control_Box_Shadow::get_type(),
		[
			'name' => 'slide_nav_shadow',
			'selector' => '{{WRAPPER}} .swiper-button-next, {{WRAPPER}} .swiper-button-prev',
		]
	);
	$this->add_control(
		'ec_hr6',
		[
			'type' => \Elementor\Controls_Manager::DIVIDER,
			'style' => 'thick',
		]
	);
	$this->add_control(
		'ec_page_head2',
		[
			'label' => esc_html__( 'Pagination', 'zeventra' ),
			'type' => \Elementor\Controls_Manager::HEADING,
		]
	);
	$this->start_controls_tabs( 'tabs_slide_pagination' );
	$this->start_controls_tab(
		'ec_tab_slide_page_normal',
		[
			'label' => esc_html__( 'Normal', 'zeventra' ),
		]
	);
	$this->add_control(
		'ec_slider_page_clr',
		[
			'label' => esc_html__( 'Color', 'zeventra' ),
			'type' => Controls_Manager::COLOR,
			'default' => '',
			'selectors' => [
				'{{WRAPPER}} .zozo-location-swiper .swiper-pagination-bullet' => 'background-color: {{VALUE}};',
			],
		]
	);
	$this->end_controls_tab();
	$this->start_controls_tab(
		'ec_tab_slide_page_active',
		[
			'label' => esc_html__( 'Active', 'zeventra' ),
		]
	);
	$this->add_control(
		'ec_slider_page_active_clr',
		[
			'label' => esc_html__( 'Color', 'zeventra' ),
			'type' => Controls_Manager::COLOR,
			'default' => '',
			'selectors' => [
				'{{WRAPPER}} .zozo-location-swiper .swiper-pagination-bullet-active' => 'background-color: {{VALUE}};',
			],
		]
	);
	$this->end_controls_tab();
	$this->end_controls_tabs();
	$this->add_control(
		'ec_hr8',
		[
			'type' => \Elementor\Controls_Manager::DIVIDER,
			'style' => 'thick',
		]
	);
	$this->add_responsive_control(
		'ec_slide_page_width',
		[
			'label'	=> esc_html__( 'Width', 'zeventra' ),
			'type'	=> Controls_Manager::SLIDER,
			'size_units' => [ 'px', 'rem', 'em' ],
			'default' => [
				'size' => 6,
				'unit' => 'px',
			],
			'range' => [
				'px' => [
					'min' => 0,
					'max' => 30,
				],
				'rem' => [
					'min' => 0,
					'max' => 5,
				],
				'em' => [
					'min' => 0,
					'max' => 5,
				],
			],
			'selectors' => [
				'{{WRAPPER}} .zozo-location-swiper .swiper-pagination-bullet' => 'width: {{SIZE}}{{UNIT}};',
			],
		]
	);
	$this->add_responsive_control(
		'ec_slide_page_height',
		[
			'label'	=> esc_html__( 'Height', 'zeventra' ),
			'type'	=> Controls_Manager::SLIDER,
			'size_units' => [ 'px', 'rem', 'em' ],
			'default' => [
				'size' => 6,
				'unit' => 'px',
			],
			'range' => [
				'px' => [
					'min' => 0,
					'max' => 30,
				],
				'rem' => [
					'min' => 0,
					'max' => 5,
				],
				'em' => [
					'min' => 0,
					'max' => 5,
				],
			],
			'selectors' => [
				'{{WRAPPER}} .zozo-location-swiper .swiper-pagination-bullet' => 'height: {{SIZE}}{{UNIT}};',
			],
		]
	);
	$this->add_responsive_control(
		'ec_slide_page_margin',
		[
			'label' => esc_html__( 'Margin', 'zeventra' ),
			'type' => Controls_Manager::DIMENSIONS,
			'size_units' => [ 'px', 'em', '%' ],
			'selectors' => [
				'{{WRAPPER}} .zozo-location-swiper .swiper-pagination-bullet' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
			],
		]
	);
	$this->add_responsive_control(
		'ec_slide_page_padding',
		[
			'label' => esc_html__( 'Padding', 'zeventra' ),
			'type' => Controls_Manager::DIMENSIONS,
			'size_units' => [ 'px', 'em', '%' ],
			'selectors' => [
				'{{WRAPPER}} .zozo-location-swiper .swiper-pagination-bullet' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
			],
		]
	);
	$this->add_responsive_control(
		'ec_slide_page_border_radius',
		[
			'label' => esc_html__( 'Border radius', 'zeventra' ),
			'type' => Controls_Manager::DIMENSIONS,
			'size_units' => [ 'px', 'em', '%' ],
			'selectors' => [
				'{{WRAPPER}} .zozo-location-swiper .swiper-pagination-bullet' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
			],
		]
	);
	$this->add_group_control(
		Group_Control_Box_Shadow::get_type(),
		[
			'name' => 'slide_page_shadow',
			'selector' => '{{WRAPPER}} .zozo-location-swiper .swiper-pagination-bullet',
		]
	);
	$this->end_controls_section();    
}

protected function render() {

    $settings = $this->get_settings_for_display();

	$widget_id = $this->get_id();
    $locations_per_page = ! empty($settings['ec_location_per_page'])
        ? absint($settings['ec_location_per_page'])
        : 6;

	$terms_args = [
		'taxonomy'   => 'zozo_location',
		'hide_empty' => false,
		'number'     => $locations_per_page,
		'orderby'    => 'name',
		'order'      => strtoupper($settings['ec_order'] ?? 'DESC'),
	];


	if ( ! empty($settings['ec_include_location']) ) {
		$terms_args['include'] = array_map('intval', (array) $settings['ec_include_location']);
	}

	if ( ! empty($settings['ec_exclude_location']) ) {
		// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- User-selected exclusions; small controlled dataset
		$terms_args['exclude'] = array_map('intval', (array) $settings['ec_exclude_location']);
	}

	// New WP_Term_Query
	$terms_query = new \WP_Term_Query($terms_args);
	$locations = $terms_query->get_terms();

	if ( empty($locations) || is_wp_error($locations) ) {
		echo '<p>' . esc_html__( 'No locations found.', 'zeventra' ) . '</p>';
		return;
	}


    /* LAYOUT */
	$layout = $settings['ec_layout'] ?? 'default';
    $allowed_layouts = [ 'default', 'classic', 'modern', 'classic-pro' ];
    if ( ! in_array($layout, $allowed_layouts, true) ) {
        $layout = 'default';
    }
	$variation      = $settings['ec_variation'] ?? 'light';
	$overlay_enabled = (
		isset($settings['ec_post_overlay_items_opt']) &&
		$settings['ec_post_overlay_items_opt'] === 'yes'
	);

    $overlay_hover = '';

	if ( $overlay_enabled ) {

		if (
			! empty( $settings['ec_show_overlay_on_hover'] ) &&
			'yes' === $settings['ec_show_overlay_on_hover']
		) {
			$overlay_hover = 'overlay-hover';
		} else {
			$overlay_hover = 'overlay-default';
		}
	}
	
	$readmore_text = ! empty($settings['readmore_text'])
        ? $settings['readmore_text']
        : '';
	$readmore_target = ! empty($settings['readmore_link']['is_external']) ? ' target="_blank"' : '';
	$readmore_nofollow = ! empty($settings['readmore_link']['nofollow']) ? ' rel="nofollow"' : '';
	$readmore_link = $settings['readmore_link']['url'] ?? '';
	$view_type = $settings['ec_layout_change'] ?? 'grid';
	$load_more_type = $settings['ec_load_more_type'] ?? 'none';	

    /*  SLIDER OPTIONS  */
    $swiper_direction = (
		($settings['ec_scroll_direction_enable'] ?? 'no') === 'yes' &&
		($settings['ec_scroll_direction'] ?? 'horizontal') === 'vertical'
	) ? 'vertical' : 'horizontal';
	$vertical_style = ($swiper_direction === 'vertical')
    ? 'style="height: 559px;"'
    : '';

    $swiper_effect   = $settings['ec_swiper_effect'] ?? 'slide';
    $space_between   = absint($settings['ec_space_between'] ?? 30);

    $slides_per_view = absint($settings['ec_slide_preview'] ?? 3);
    $slides_tab      = absint($settings['ec_slide_preview_tab'] ?? 2);
    $slides_mbl      = absint($settings['ec_slide_preview_mbl'] ?? 1);

    $centered_slides = (($settings['ec_centered_slides'] ?? 'no') === 'yes') ? 'true' : 'false';
    $loop            = (($settings['ec_enable_loop'] ?? 'no') === 'yes') ? 'true' : 'false';
    $autoplay        = (($settings['ec_autoplay'] ?? 'no') === 'yes') ? 'true' : 'false';
	$autoplay_direction = $settings['ec_autoplay_direction'] ?? 'forward';
    $autoplay_speed      = absint($settings['ec_autoplay_speed'] ?? 3000);
	$mouse_drag = ($settings['ec_mouse_drag'] ?? 'yes') === 'yes' ? 'true' : 'false';

    /* Coverflow */
    $coverflow_rotate   = absint($settings['ec_coverflow_rotate'] ?? 50);
    $coverflow_stretch  = absint($settings['ec_coverflow_stretch'] ?? 0);
    $coverflow_depth    = absint($settings['ec_coverflow_depth'] ?? 100);
    $coverflow_modifier = floatval($settings['ec_coverflow_modifier'] ?? 1);

    /* Cube */
    $cube_shadow_offset = absint($settings['ec_cube_shadow_offset'] ?? 20);
    $cube_shadow_scale  = floatval($settings['ec_cube_shadow_scale'] ?? 0.94);

    /* Cards */
    $cards_offset = absint($settings['ec_cards_offset'] ?? 20);
    $cards_rotate = absint($settings['ec_cards_rotate'] ?? 5);

	$extra_class = ! empty( $settings['extra_class'] )
    ? sanitize_html_class( $settings['extra_class'] )
    : '';


    /* NORMALIZE DRAG & DROP ITEMS */
	$elements = [];

	if ( ! empty($settings['ec_post_items']) ) {

		if ( is_string($settings['ec_post_items']) ) {

			$decoded = json_decode($settings['ec_post_items'], true);

			if ( json_last_error() === JSON_ERROR_NONE && is_array($decoded) ) {
				$elements = $decoded;
			}

		} elseif ( is_array($settings['ec_post_items']) ) {
			$elements = $settings['ec_post_items'];
		}
	}

	$elements = array_change_key_case($elements, CASE_LOWER);

	if ( empty($elements['enabled']) || ! is_array($elements['enabled']) ) {
		$elements['enabled'] = [
			'loc_thumb' => 'Location Image',
			'location'  => 'location',
			'loc_state'     => 'location State',
			'loc_city'     => 'Location City',
			'loc_country'   => 'Location Country',
			'loc_latitude'    => 'Location Latitude',
            'loc_longitude'    => 'Location Longitude',
		];
	}


    // Decode overlay settings
    $overlay_elements = [];
    if ( !empty($settings['ec_post_overlay_items']) ) {
        if ( is_string($settings['ec_post_overlay_items']) ) {
            $decoded = json_decode($settings['ec_post_overlay_items'], true);
            if ( json_last_error() === JSON_ERROR_NONE && is_array($decoded) ) {
                $overlay_elements = $decoded;
            }
        } elseif ( is_array($settings['ec_post_overlay_items']) ) {
            $overlay_elements = $settings['ec_post_overlay_items'];
        }
    }
	$overlay_elements = array_change_key_case($overlay_elements, CASE_LOWER);

	if (
		empty( $overlay_elements['enabled'] ) ||
		! is_array( $overlay_elements['enabled'] )
	) {
		$overlay_elements['enabled'] = [];
	}

	$enabled_overlay_items = [];
	if ( $overlay_enabled && ! empty($overlay_elements['enabled']) ) {
		$enabled_overlay_items = $overlay_elements['enabled'];
	}

	$overlay_anim_enable = ( $settings['ec_overlay_animation_enable'] ?? 'yes' ) === 'yes';

	$overlay_anim_type = $settings['ec_overlay_animation_type'] ?? 'shine-sweep';

	$overlay_speed = ! empty($settings['ec_overlay_animation_speed'])
		? (int) $settings['ec_overlay_animation_speed']
		: 700;


    /*  OUTPUT  */

    echo '<div class="zozo-location-slider-wrapper layout-' . esc_attr($layout) . ' variation-' . esc_attr($variation) . '" data-widget-id="' . esc_attr($widget_id) . ' ' .esc_attr( $extra_class ) . '">';

	echo '<div class="zozo-location-swiper"
		data-widget-id="' . esc_attr($widget_id) . '"
		data-slides="' . esc_attr($slides_per_view) . '"
		data-slides-tab="' . esc_attr($slides_tab) . '"
		data-slides-mbl="' . esc_attr($slides_mbl) . '"
		data-space="' . esc_attr($space_between) . '"
		data-loop="' . esc_attr($loop) . '"
		data-autoplay="' . esc_attr($autoplay) . '"
		data-autoplay-speed="' . esc_attr($autoplay_speed) . '"
		data-mouse-drag="' . esc_attr($mouse_drag) . '"
		data-autoplay-direction="' . esc_attr($autoplay_direction) . '"
		data-centeredslides="' . esc_attr($centered_slides) . '"
		data-direction="' . esc_attr($swiper_direction) . '"
		data-effect="' . esc_attr($swiper_effect) . '"
		data-coverflow-rotate="' . esc_attr($coverflow_rotate) . '"
		data-coverflow-stretch="' . esc_attr($coverflow_stretch) . '"
		data-coverflow-depth="' . esc_attr($coverflow_depth) . '"
		data-coverflow-modifier="' . esc_attr($coverflow_modifier) . '"
		data-cube-shadow-offset="' . esc_attr($cube_shadow_offset) . '"
		data-cube-shadow-scale="' . esc_attr($cube_shadow_scale) . '"
		data-cards-offset="' . esc_attr($cards_offset) . '"
		data-cards-rotate="' . esc_attr($cards_rotate) . '"
		data-nav="' . esc_attr($settings['ec_enable_navigation'] ?? 'no') . '"
		data-pagination="' . esc_attr($settings['ec_enable_pagination'] ?? 'no') . '"
	>';

	echo '<div class="swiper" ' . esc_attr($vertical_style) . '>';
	echo '<div class="swiper-wrapper">';

	foreach ( $locations as $location ) {

		/* TERM META */
        $zozo_eb_thumbnail_id = get_term_meta($location->term_id, 'location_thumbnail', true);
        $zozo_eb_state        = get_term_meta($location->term_id, 'location_state', true);
        $zozo_eb_city         = get_term_meta($location->term_id, 'location_city', true);
        $zozo_eb_country      = get_term_meta($location->term_id, 'location_country', true);
        $zozo_eb_latitude     = get_term_meta($location->term_id, 'location_latitude', true);
        $zozo_eb_longitude    = get_term_meta($location->term_id, 'location_longitude', true);

		echo '<div class="swiper-slide zozo-location-item">';
		echo '<div class="event-builder-inner ' . esc_attr($overlay_hover) . '">';

		foreach ( $elements['enabled'] as $element => $label ) {
			switch ( $element ) {
					case 'top-meta':
						echo wp_kses( zozo_eb_render_meta( $settings['top_meta'] ?? '', 'top', 'location', $location, $settings ), Helper::get_allowed_tags() );
						break;

					case 'bottom-meta':
						echo wp_kses( zozo_eb_render_meta( $settings['bottom_meta'] ?? '', 'bottom', 'location', $location, $settings ), Helper::get_allowed_tags() );
						break;

					case 'loc_thumb':
						if ( $zozo_eb_thumbnail_id ) {

							echo '<div class="post-thumb '
								. esc_attr( $overlay_anim_enable ? 'eb-overlay-anim eb-' . $overlay_anim_type : '' ) . '" 
								style="--eb-overlay-speed:' . esc_attr( $overlay_speed ) . 'ms;">';

							echo '<div class="eb-overlay-animation-layer"></div>';

							echo '<a href="' . esc_url( zozo_eb_get_safe_term_url( $location ) ) . '">';

							if ( function_exists( 'zozo_eb_get_widget_image_html' ) ) {

								echo wp_kses(
									zozo_eb_get_widget_image_html(
										$zozo_eb_thumbnail_id,
										$settings,
										'thumbnail'
									),
									Helper::get_allowed_tags()
								);

							} else {

								echo wp_kses(
									\Elementor\Group_Control_Image_Size::get_attachment_image_html(
										$settings,
										'thumbnail',
										$zozo_eb_thumbnail_id
									),
									Helper::get_allowed_tags()
								);

							}

							echo '</a>';

							/*  OVERLAY  */
							if ( $overlay_enabled ) {
								echo '<div class="post-overlay-items">';
								foreach ( $enabled_overlay_items as $item => $label ) {
									switch ( $item ) {
										case 'icons':

											$eb_popup_img = $zozo_eb_thumbnail_id ? wp_get_attachment_image_url( $zozo_eb_thumbnail_id, 'full' ) : '';

											if ( $eb_popup_img ) {

												echo '<a href="' . esc_url( $eb_popup_img ) . '" 
														class="overlay-icon overlay-link post-magnific image-gallery-link">';

												echo '<span class="icon-plus">+</span>';

												echo '</a>';

											} else {

												echo '<a href="' . esc_url( zozo_eb_get_safe_term_url( $location ) ) . '" class="overlay-icon overlay-link">';
												echo '<span class="icon-plus">+</span>';
												echo '</a>';
											}

										break;
										case 'location':
											echo '<a class="location-name" href="' . esc_url(zozo_eb_get_safe_term_url( $location )) . '">';
											echo esc_html($location->name);
											echo '</a>';
											break;
																				case 'loc_state':
											if ( $zozo_eb_state ) {
												echo '<div class="post-location loc-state">';
												echo 'State: ' . esc_html($zozo_eb_state);
												echo '</div>';
											}
											break;

										case 'loc_city':
											if ( $zozo_eb_city ) {
												echo '<div class="post-location loc-city">';
												echo 'City: ' . esc_html($zozo_eb_city);
												echo '</div>';
											}
											break;

										case 'loc_country':
											if ( $zozo_eb_country ) {
												echo '<div class="post-location loc-country">';
												echo 'Country: ' . esc_html($zozo_eb_country);
												echo '</div>';
											}
											break;

										case 'loc_latitude':
											if ( $zozo_eb_latitude ) {
												echo '<div class="post-location loc-latitude">';
												echo 'Latitude: ' . esc_html($zozo_eb_latitude);
												echo '</div>';
											}
											break;

										case 'loc_longitude':
											if ( $zozo_eb_longitude ) {
												echo '<div class="post-location loc-longitude">';
												echo 'Longitude: ' . esc_html($zozo_eb_longitude);
												echo '</div>';
											}
											break;

										case 'description':

											if ( ! empty( $location->description ) ) {

												$desc_length = ! empty( $settings['location_description_length'] )
													? absint( $settings['location_description_length'] )
													: 20;

												$description = wp_trim_words(
													wp_strip_all_tags( $location->description ),
													$desc_length,
													'...'
												);

												echo '<div class="post-location loc-description">';
												echo esc_html( $description );
												echo '</div>';
											}

										break;	
						

										case 'more':

											$icon_position = ! empty( $settings['readmore_icon_position'] )
												? $settings['readmore_icon_position']
												: 'after';

											echo '<div class="ec-read-more">';

											echo '<a class="eb-readmore-btn icon-' . esc_attr( $icon_position ) . '" 
												href="' . esc_url( $readmore_link ?: get_permalink() ) . '" ' .
												esc_attr( $readmore_target ) .
												esc_attr( $readmore_nofollow ) . '>';

											// Before Icon
											if (
												! empty( $settings['readmore_icon']['value'] ) &&
												'before' === $icon_position
											) {

												echo '<span class="eb-btn-icon">';

												\Elementor\Icons_Manager::render_icon(
													$settings['readmore_icon'],
													[ 'aria-hidden' => 'true' ]
												);

												echo '</span>';
											}

											if ( ! empty( $readmore_text ) ) {

												echo '<span class="eb-btn-text">' .
													esc_html( $readmore_text ) .
												'</span>';

											}

											if (
												! empty( $settings['readmore_icon']['value'] ) &&
												'after' === $icon_position
											) {

												echo '<span class="eb-btn-icon">';

												\Elementor\Icons_Manager::render_icon(
													$settings['readmore_icon'],
													[ 'aria-hidden' => 'true' ]
												);

												echo '</span>';
											}

											echo '</a>';

											echo '</div>';

											break;		
									}
								}
								echo '</div>';
							}

							echo '</div>';
						}
						break;

					case 'location':
						echo '<h3 class="location-name">
								<a href="' . esc_url(zozo_eb_get_safe_term_url( $location )) . '">' .
									esc_html($location->name) .
								'</a>
							</h3>';
						break;

					case 'loc_state':
                        if ( $zozo_eb_state ) {
                            echo '<div class="post-location loc-state">';
                            echo 'State: ' . esc_html($zozo_eb_state);
                            echo '</div>';
                        }
                        break;

                    case 'loc_city':
                        if ( $zozo_eb_city ) {
                            echo '<div class="post-location loc-city">';
                            echo 'City: ' . esc_html($zozo_eb_city);
                            echo '</div>';
                        }
                        break;

                    case 'loc_country':
                        if ( $zozo_eb_country ) {
                            echo '<div class="post-location loc-country">';
                            echo 'Country: ' . esc_html($zozo_eb_country);
                            echo '</div>';
                        }
                        break;

                    case 'loc_latitude':
                        if ( $zozo_eb_latitude ) {
                            echo '<div class="post-location loc-latitude">';
                            echo 'Latitude: ' . esc_html($zozo_eb_latitude);
                            echo '</div>';
                        }
                        break;

                    case 'loc_longitude':
                        if ( $zozo_eb_longitude ) {
                            echo '<div class="post-location loc-longitude">';
                            echo 'Longitude: ' . esc_html($zozo_eb_longitude);
                            echo '</div>';
                        }
                        break;
					case 'description':

						if ( ! empty( $location->description ) ) {

							$desc_length = ! empty( $settings['location_description_length'] )
								? absint( $settings['location_description_length'] )
								: 20;

							$description = wp_trim_words(
								wp_strip_all_tags( $location->description ),
								$desc_length,
								'...'
							);

							echo '<div class="post-location loc-description">';
							echo esc_html( $description );
							echo '</div>';
						}

					break;		   

					case 'more':

						$icon_position = ! empty( $settings['readmore_icon_position'] )
							? $settings['readmore_icon_position']
							: 'after';

						echo '<div class="ec-read-more">';

						echo '<a class="eb-readmore-btn icon-' . esc_attr( $icon_position ) . '" 
							href="' . esc_url( $readmore_link ?: get_permalink() ) . '" ' .
							esc_attr( $readmore_target ) .
							esc_attr( $readmore_nofollow ) . '>';

						// Before Icon
						if (
							! empty( $settings['readmore_icon']['value'] ) &&
							'before' === $icon_position
						) {

							echo '<span class="eb-btn-icon">';
							\Elementor\Icons_Manager::render_icon(
								$settings['readmore_icon'],
								[ 'aria-hidden' => 'true' ]
							);
							echo '</span>';
						}

						// Button Text
						if ( ! empty( $readmore_text ) ) {

							echo '<span class="eb-btn-text">' .
								esc_html( $readmore_text ) .
							'</span>';

						}

						// After Icon
						if (
							! empty( $settings['readmore_icon']['value'] ) &&
							'after' === $icon_position
						) {

							echo '<span class="eb-btn-icon">';
							\Elementor\Icons_Manager::render_icon(
								$settings['readmore_icon'],
								[ 'aria-hidden' => 'true' ]
							);
							echo '</span>';
						}

						echo '</a>';

						echo '</div>';

					break;
				}
		}

		echo '</div></div>';
	}

	echo '</div>'; // swiper-wrapper

	if ( ($settings['ec_enable_navigation'] ?? 'no') === 'yes' ) {
		echo '<div class="swiper-button-prev zozo-prev-' . esc_attr($widget_id) . '"></div>';
		echo '<div class="swiper-button-next zozo-next-' . esc_attr($widget_id) . '"></div>';
	}

	if ( ($settings['ec_enable_pagination'] ?? 'no') === 'yes' ) {
		echo '<div class="swiper-pagination zozo-pagination-' . esc_attr($widget_id) . '"></div>';
	}

	echo '</div>'; // swiper
	echo '</div>'; // zozo-location-swiper

	echo '</div>';
}


}