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

class Event_Slider extends Widget_Base {


    public function get_name() {
        return 'zozo_event_slider';
    }

    public function get_title() {
        return __( 'Event Slider', 'zeventra' );
    }

    public function get_icon() {
        return 'eicon-slides zozo-ec-ele-icon';
    }

    public function get_categories() {
        return [ 'zozo-elements' ];
    }

    public function get_script_depends() {
        return [ 'zozo-swiper-el', 'zozo-event-filter', 'magnific-popup' ];
    }

    public function get_style_depends() {
        return [ 'zozo-event-filter','zozo-swiper-el-styles', 'magnific-popup' ];
    }

    protected function register_controls() {

        $helper = new Event_Query_Helper();

        $authors     = $helper->get_authors();
        $organizers  = $helper->get_organizers();
        $locations   = $helper->get_locations();
        $categories  = $helper->get_categories( 'zozo_event_category', 'term_id' );
        $tags        = $helper->get_event_tags();
        $labels      = $helper->get_event_labels();
        $post_titles = $helper->get_posts( 'zozo_event' );
        $order_by    = $helper->get_orderby_options();

        /*
        CONTENT TAB
        */

        /*  Query  */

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

        
        $this->start_controls_section(
            "query_section",
            [
                "label"	=> esc_html__( "Query", 'zeventra' ),
                "tab"	=> Controls_Manager::TAB_CONTENT,
                "description"	=> esc_html__( "Event calendar query options.", 'zeventra' ),
            ]
        );
        $this->add_control(
            "ec_post_per_page",
            [
                "type"			=> Controls_Manager::TEXT,
                "label"			=> esc_html__( "Event Per Page", 'zeventra' ),
                "description"	=> esc_html__( "Here you can define post limits per page. Example 10", 'zeventra' ),
                "default" 		=> "10",
                "placeholder"	=> "10"
            ]
        );
        $this->add_control(
            "ec_excerpt_length",
            [
                "type"			=> Controls_Manager::TEXT,
                "label"			=> esc_html__( "Excerpt Length", 'zeventra' ),
                "description"	=> esc_html__( "Here you can define event excerpt length. Example 10", 'zeventra' ),
                "default" 		=> "15"
            ]
        );
        $this->add_control(
            'ec_start_date',
            [
                'label'       => __( 'Start Date', 'zeventra' ),
                "description"	=> esc_html__( "Events between selected start date.", 'zeventra' ),
                'type'        => \Elementor\Controls_Manager::DATE_TIME,
                'label_block' => true,
                'placeholder' => __( 'Select  date', 'zeventra' ),
                'picker_options' => [
                    'enableTime' => false,
                    'dateFormat' => 'Y-m-d',
                    'allowInput' => true, 
                ],
            ]
        );
        $this->add_control(
            'ec_end_date',
            [
                'label'       => __( 'End Date', 'zeventra' ),
                "description"	=> esc_html__( "Events between selected end date.", 'zeventra' ),
                'type'        => \Elementor\Controls_Manager::DATE_TIME,
                'label_block' => true,
                'placeholder' => __( 'Select  date', 'zeventra' ),
                'picker_options' => [
                    'enableTime' => false,
                    'dateFormat' => 'Y-m-d',
                    'allowInput' => true, 
                ],
            ]
        );

        $this->add_control(
            'ec_include_organizer',
            [
                'label' 		=> esc_html__( 'Organizer', 'zeventra' ),
                "description"	=> esc_html__( "This is filter Organizers events.", 'zeventra' ),
                'type' 			=> Controls_Manager::SELECT2,
                'multiple'	 	=> true,
                'label_block'	=> true,
                'options' 		=> $organizers ,
                'default' 		=> '',
            ]
        );
        $this->add_control(
            'ec_exclude_organizer',
            [
                'label' 		=> esc_html__( 'Exclude Organizer', 'zeventra' ),
                "description"	=> esc_html__( "Here you can mention unwanted Organizers.", 'zeventra' ),
                'type' 			=> Controls_Manager::SELECT2,
                'multiple'	 	=> true,
                'label_block'	=> true,
                'options' 		=> $organizers ,
                'default' 		=> '',
            ]
        );
        $this->add_control(
            'ec_include_location',
            [
                'label' 		=> esc_html__( 'Location', 'zeventra' ),
                "description"	=> esc_html__( "This is filter Locations events.", 'zeventra' ),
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
                'label' 		=> esc_html__( 'Exclude Location', 'zeventra' ),
                "description"	=> esc_html__( "Here you can mention unwanted Location.", 'zeventra' ),
                'type' 			=> Controls_Manager::SELECT2,
                'multiple'	 	=> true,
                'label_block'	=> true,
                'options' 		=> $locations ,
                'default' 		=> '',
            ]
        );
        $this->add_control(
            'ec_include_cats',
            [
                'label' 		=> esc_html__( 'Categories', 'zeventra' ),
                "description"	=> esc_html__( "This is filter categories. Enter and select which categories you want. If you don't want top filter, then leave this empty.", 'zeventra' ),
                'type' 			=> Controls_Manager::SELECT2,
                'multiple'	 	=> true,
                'label_block'	=> true,
                'options' 		=> $categories,
                'default' 		=> '',
            ]
        );
        $this->add_control(
            'ec_exclude_cats',
            [
                'label' 		=> esc_html__( 'Exclude Categories', 'zeventra' ),
                "description"	=> esc_html__( "Here you can mention unwanted categories", 'zeventra' ),
                'type' 			=> Controls_Manager::SELECT2,
                'multiple'	 	=> true,
                'label_block'	=> true,
                'options' 		=> $categories,
                'default' 		=> '',
            ]
        );
        $this->add_control(
            'ec_include_tags',
            [
                'label' 		=> esc_html__( 'Tags', 'zeventra' ),
                "description"	=> esc_html__( "This is filter Tags. Enter and select which tags you want. If you don't want top filter, then leave this empty.", 'zeventra' ),
                'type' 			=> Controls_Manager::SELECT2,
                'multiple'	 	=> true,
                'label_block'	=> true,
                'options' 		=> $tags,
                'default' 		=> '',
            ]
        );
        $this->add_control(
            'ec_exclude_tags',
            [
                'label' 		=> esc_html__( 'Exclude Tags', 'zeventra' ),
                "description"	=> esc_html__( "Here you can mention unwanted tags", 'zeventra' ),
                'type' 			=> Controls_Manager::SELECT2,
                'multiple'	 	=> true,
                'label_block'	=> true,
                'options' 		=> $tags,
                'default' 		=> '',
            ]
        );
        $this->add_control(
            'ec_include_labels',
            [
                'label' 		=> esc_html__( 'Labels', 'zeventra' ),
                "description"	=> esc_html__( "This is filter labels. Enter and select which labels you want. If you don't want top filter, then leave this empty.", 'zeventra' ),
                'type' 			=> Controls_Manager::SELECT2,
                'multiple'	 	=> true,
                'label_block'	=> true,
                'options' 		=> $labels,
                'default' 		=> '',
            ]
        );
        $this->add_control(
            'ec_exclude_labels',
            [
                'label' 		=> esc_html__( 'Exclude Labels', 'zeventra' ),
                "description"	=> esc_html__( "Here you can mention unwanted labels", 'zeventra' ),
                'type' 			=> Controls_Manager::SELECT2,
                'multiple'	 	=> true,
                'label_block'	=> true,
                'options' 		=> $labels,
                'default' 		=> '',
            ]
        );
        $this->add_control(
            'ec_include_events',
            [
                'label' 		=> esc_html__( 'Include Events', 'zeventra' ),
                'type' 			=> Controls_Manager::SELECT2,
                'multiple'	 	=> true,
                'label_block'	=> true,
                'options' 		=> $post_titles,
                'default' 		=> '',
            ]
        );
        $this->add_control(
            'ec_exclude_events',
            [
                'label' 		=> esc_html__( 'Exclude Events', 'zeventra' ),
                'type' 			=> Controls_Manager::SELECT2,
                'multiple'	 	=> true,
                'label_block'	=> true,
                'options' 		=> $post_titles,
                'default' 		=> '',
            ]
        );
        $this->add_control(
            'ec_orderby',
            [
                'label' 		=> esc_html__( 'Order By', 'zeventra' ),
                'type' 			=> Controls_Manager::SELECT,
                'label_block'	=> true,
                'options' 		=> $order_by,
                'default' 		=> 'ID',
            ]
        );
        $this->add_control(
            "ec_show_past_events",
            [
                "label" 		=> esc_html__( "Show past events", 'zeventra' ),
                "type" 			=> Controls_Manager::SWITCHER,
                "default" 		=> "no"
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
                        "thumb"      => esc_html__( "Feature Image", 'zeventra' ),
                        "date_badge" => esc_html__( "Event Start Date Badge", 'zeventra' ),
                        "title"      => esc_html__( "Title", 'zeventra' ),
                        "excerpt"    => esc_html__( "Excerpt", 'zeventra' ),
                    ],
				"disabled" => [
					"top-meta"    => esc_html__( "Top Meta", 'zeventra' ),
					"bottom-meta" => esc_html__( "Bottom Meta", 'zeventra' ),
					"event_start_date" => __( "Event Start Date", 'zeventra' ),
					"event_end_date"   => __( "Event End Date", 'zeventra' ),
					"event_time"  => esc_html__( "Event Time", 'zeventra' ),
					"event_price" => esc_html__( "Event Price", 'zeventra' ),
					"available_tickets" => esc_html__( "Available Tickets", 'zeventra' ),
					"more"     => esc_html__( "Read More", 'zeventra' ),
					"book_now"  => esc_html__( "Book Now", 'zeventra' ),
					"category" => esc_html__( "Category", 'zeventra' ),
					"organizer"   => esc_html__( "Organizer", 'zeventra' ),
					"location"   => esc_html__( "Location", 'zeventra' ),
					"tag"   => esc_html__( "Tag", 'zeventra' ),
					"label"   => esc_html__( "Label", 'zeventra' ),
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
                "ddvalues"    => zozo_eb_get_dragdrop_meta_options( zozo_eb_get_meta_default_fields( 'event' ) ),
            ]
        );
	$this->add_control(
		"bottom_meta",
		[
			"label"       => esc_html__( "Post Bottom Meta", 'zeventra' ),
			"description" => esc_html__( "Drag items into Left or Right to show them inside the Bottom Meta area.", 'zeventra' ),
			"type"        => "dragdrop",
			"ddvalues"    => zozo_eb_get_dragdrop_meta_options( zozo_eb_get_meta_default_fields( 'event' ) ),
		]
	);
	$this->add_control(
		"show_location_icon",
		[
			"label"        => esc_html__( "Show Location Icon", 'zeventra' ),
			"type"         => Controls_Manager::SWITCHER,
			"label_on"     => esc_html__( "Yes", 'zeventra' ),
			"label_off"    => esc_html__( "No", 'zeventra' ),
			"return_value" => "yes",
			"default"      => "yes",
		]
	);
		\Zeventra\Elementor\Controls\Widget_Styles::register_meta_icon_content( $this );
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
						"top-meta"    => esc_html__( "Top Meta", 'zeventra' ),
						"bottom-meta" => esc_html__( "Bottom Meta", 'zeventra' ),
						"event_start_date" => __( "Event Start Date", 'zeventra' ),
						"event_end_date"   => __( "Event End Date", 'zeventra' ),
						"event_time"  => esc_html__( "Event Time", 'zeventra' ),
						"event_price" => esc_html__( "Event Price", 'zeventra' ),
						"available_tickets" => esc_html__( "Available Tickets", 'zeventra' ),
                        'category'	=> esc_html__( 'Category', 'zeventra' ),
						'tag'       => esc_html__( 'Tag', 'zeventra' ),
					    'label'     => esc_html__( 'Label', 'zeventra' ),
                        'organizer'	=> esc_html__( 'Organizer', 'zeventra' ),
                        "location"   => esc_html__( "Location", 'zeventra' ),
                        'more'	=> esc_html__( 'Read More', 'zeventra' ),
						'book_now'  => esc_html__( 'Book Now', 'zeventra' ),
                        'icons'	=> esc_html__( 'Zoom icon', 'zeventra' ),
                        'title'	=> esc_html__( 'Title', 'zeventra' ),
                    ]
                ],
                "condition" 	=> [
                    "ec_post_overlay_items_opt" 		=> "yes"
                ]
            ]
        );
        $this->add_control(
            "ec_post_heading",
            [
                "label"			=> esc_html__( "Post Heading Tag", 'zeventra' ),
                "type"			=> Controls_Manager::SELECT,
                "default"		=> "h3",
                "options"		=> [
                    "h1"		=> esc_html__( "h1", 'zeventra' ),
                    "h2"		=> esc_html__( "h2", 'zeventra' ),
                    "h3"		=> esc_html__( "h3", 'zeventra' ),
                    "h4"		=> esc_html__( "h4", 'zeventra' ),
                    "h5"		=> esc_html__( "h5", 'zeventra' ),
                    "h6"		=> esc_html__( "h6", 'zeventra' ),
                ],
                'separator'     => 'before',
            ]
        );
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

		/* Book Now */
		$this->start_controls_section(
			'section_book_now',
			[
				'label' => esc_html__( 'Book Now', 'zeventra' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			]
		);

		$this->add_control(
			'book_now_text',
			[
				'label'   => esc_html__( 'Button Text', 'zeventra' ),
				'type'    => Controls_Manager::TEXT,
				'default' => esc_html__( 'Book Now', 'zeventra' ),
			]
		);

		$this->add_control(
			'book_now_icon',
			[
				'label' => esc_html__( 'Icon', 'zeventra' ),
				'type'  => \Elementor\Controls_Manager::ICONS,
			]
		);

		$this->add_control(
			'book_now_icon_position',
			[
				'label'   => esc_html__( 'Icon Position', 'zeventra' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'after',
				'options' => [
					'before' => esc_html__( 'Before Text', 'zeventra' ),
					'after'  => esc_html__( 'After Text', 'zeventra' ),
				],
				'condition' => [
					'book_now_icon[value]!' => '',
				],
			]
		);

		$this->add_responsive_control(
			'book_now_icon_spacing',
			[
				'label'      => esc_html__( 'Icon Spacing', 'zeventra' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => [ 'px', 'em', 'rem' ],
				'range'      => [
					'px' => [
						'min' => 0,
						'max' => 50,
					],
					'em' => [
						'min' => 0,
						'max' => 5,
					],
					'rem' => [
						'min' => 0,
						'max' => 5,
					],
				],
				'default' => [
					'unit' => 'px',
					'size' => 8,
				],
				'selectors' => [
					'{{WRAPPER}} .ec-book-now .icon-before .eb-btn-icon' => 'margin-right: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}} .ec-book-now .icon-after .eb-btn-icon'  => 'margin-left: {{SIZE}}{{UNIT}};',
				],
				'condition' => [
					'book_now_icon[value]!' => '',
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

		// Tab style 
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
			'ec_post_color',
			[
				'label' => esc_html__( 'Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'default' => '',
				'selectors' => [
					'{{WRAPPER}} .event-builder-inner,
					{{WRAPPER}} .event-builder-inner a,
					{{WRAPPER}} .event-builder-inner p,
					{{WRAPPER}} .event-builder-inner span,
					{{WRAPPER}} .event-builder-inner label,
					{{WRAPPER}} .event-builder-inner strong,
					{{WRAPPER}} .event-builder-inner small,
					{{WRAPPER}} .event-builder-inner .post-meta,
					{{WRAPPER}} .event-builder-inner .post-meta *,
					{{WRAPPER}} .event-builder-inner .event-meta,
					{{WRAPPER}} .event-builder-inner .event-meta *,
					{{WRAPPER}} .event-builder-inner .post-start-date,
					{{WRAPPER}} .event-builder-inner .post-start-date *,
					{{WRAPPER}} .event-builder-inner .post-end-date,
					{{WRAPPER}} .event-builder-inner .post-end-date *,
					{{WRAPPER}} .event-builder-inner .event-date,
					{{WRAPPER}} .event-builder-inner .event-date *,
					{{WRAPPER}} .event-builder-inner .event-location,
					{{WRAPPER}} .event-builder-inner .event-location *,
					{{WRAPPER}} .event-builder-inner .event-organizer,
					{{WRAPPER}} .event-builder-inner .event-organizer *,
					{{WRAPPER}} .event-builder-inner .event-category,
					{{WRAPPER}} .event-builder-inner .event-category *,
					{{WRAPPER}} .event-builder-inner .event-price,
					{{WRAPPER}} .event-builder-inner .event-price *,
					{{WRAPPER}} .event-builder-inner .event-tickets,
					{{WRAPPER}} .event-builder-inner .event-tickets *' => 'color: {{VALUE}} !important;',
				],
			]
		);
		$this->add_control(
			'ec_post_bg_color',
			[
				'label' => esc_html__( 'Background', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'default' => '',
				'selectors' => [
					'{{WRAPPER}} .event-builder-inner' => 'background-color: {{VALUE}};',
				],
			]
		);
		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			[
				'name' => 'post_shadow',
				'selector' => '{{WRAPPER}} .event-builder-inner',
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
			'ec_post_hcolor',
			[
				'label' => esc_html__( 'Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'default' => '',
				'selectors' => [
					'{{WRAPPER}} .event-builder-inner:hover,
					{{WRAPPER}} .event-builder-inner:hover a,
					{{WRAPPER}} .event-builder-inner:hover .post-start-date,
					{{WRAPPER}} .event-builder-inner:hover .post-start-date *,
					{{WRAPPER}} .event-builder-inner:hover .post-end-date,
					{{WRAPPER}} .event-builder-inner:hover .post-end-date *,
					{{WRAPPER}} .event-builder-inner:hover .post-event-time,
					{{WRAPPER}} .event-builder-inner:hover .post-event-time *,
					{{WRAPPER}} .event-builder-inner:hover .post-price,
					{{WRAPPER}} .event-builder-inner:hover .post-price *,
					{{WRAPPER}} .event-builder-inner:hover .post-tickets,
					{{WRAPPER}} .event-builder-inner:hover .post-tickets *,
					{{WRAPPER}} .event-builder-inner:hover .post-category,
					{{WRAPPER}} .event-builder-inner:hover .post-category *,
					{{WRAPPER}} .event-builder-inner:hover .post-organizer,
					{{WRAPPER}} .event-builder-inner:hover .post-organizer *,
					{{WRAPPER}} .event-builder-inner:hover .post-location,
					{{WRAPPER}} .event-builder-inner:hover .post-location *,
					{{WRAPPER}} .event-builder-inner:hover .post-event-type,
					{{WRAPPER}} .event-builder-inner:hover .post-event-type *'
						=> 'color: {{VALUE}};',
				],
			]
		);
		$this->add_control(
			'ec_post_bg_hcolor',
			[
				'label' => esc_html__( 'Background', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'default' => '',
				'selectors' => [
					'{{WRAPPER}} .event-builder-inner:hover' => 'background-color: {{VALUE}};',
				],
			]
		);
		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			[
				'name' => 'post_hshadow',
				'selector' => '{{WRAPPER}} .event-builder-inner:hover',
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
					'{{WRAPPER}} .event-builder-inner' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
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
					'{{WRAPPER}} .event-builder-inner' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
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
					'{{WRAPPER}} .event-builder-inner' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
					'{{WRAPPER}} .post-thumb' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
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
				'selector' 		=> '{{WRAPPER}} .post-title'
			]
		);
		$this->add_control(
			'ec_title_align',
			[
				'label' => esc_html__( 'Title Alignment', 'zeventra' ),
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
				'default' => 'start',
				'toggle' => true,
				'selectors' => [
					'{{WRAPPER}} .post-title' => 'justify-content: {{VALUE}};',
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
					'{{WRAPPER}} .post-title a' => 'color: {{VALUE}};',
					'{{WRAPPER}} .post-title' => 'color: {{VALUE}};',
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
					'{{WRAPPER}} .post-title' => 'transform: scale({{SIZE}});'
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
					'{{WRAPPER}} .post-title a:hover' => 'color: {{VALUE}};',
					'{{WRAPPER}} .post-title:hover' => 'color: {{VALUE}};',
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
					'{{WRAPPER}} .event-builder-inner:hover .post-title' => 'transform: scale({{SIZE}});'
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
					'{{WRAPPER}} .post-title' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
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
					'{{WRAPPER}} .post-title' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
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
					'{{WRAPPER}} .post-title' => 'margin-bottom: {{SIZE}}{{UNIT}};',
					'(mobile){{WRAPPER}} .post-title' => 'margin-bottom: {{SIZE}}{{UNIT}};',
				],
			]
		);		
		$this->end_controls_section();

		$this->start_controls_section(
			'section_style_meta',
			[
				'label' => esc_html__( 'Meta', 'zeventra' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			]
		);
		$this->add_control(
			'top_meta_style',
			[
				'label'     => esc_html__( 'Top Meta', 'zeventra' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			]
		);
		$this->add_responsive_control(
			'topmeta_margin',
			[
				'label'      => esc_html__( 'Margin', 'zeventra' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} .zozo-ec-meta-class.top-meta' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			]
		);
		$this->add_responsive_control(
			'topmeta_padding',
			[
				'label'      => esc_html__( 'Padding', 'zeventra' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} .zozo-ec-meta-class.top-meta' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			]
		);
		$this->add_responsive_control(
			'topmeta_spacing',
			[
				'label'      => esc_html__( 'Spacing', 'zeventra' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'rem', 'em', '%' ),
				'range'      => array(
					'px'  => array(
						'min' => 0,
						'max' => 100,
					),
					'rem' => array(
						'min' => 0,
						'max' => 20,
					),
					'em'  => array(
						'min' => 0,
						'max' => 20,
					),
					'%'   => array(
						'min' => 0,
						'max' => 100,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} .zozo-ec-meta-class.top-meta' => 'margin-bottom: {{SIZE}}{{UNIT}};',
					'(mobile){{WRAPPER}} .zozo-ec-meta-class.top-meta' => 'margin-bottom: {{SIZE}}{{UNIT}};',
				),
			]
		);
	    $this->add_group_control(
			Group_Control_Background::get_type(),
			[
				'name'     => 'topmeta_background',
				'label'    => esc_html__( 'Background', 'zeventra' ),
				'types'    => [ 'classic', 'gradient' ],
				'selector' => '{{WRAPPER}} .zozo-ec-meta-class.top-meta',
			]
		);
		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'      => 'topmeta_border',
				'label'     => esc_html__( 'Border', 'zeventra' ),
				'selector'  => '{{WRAPPER}} .zozo-ec-meta-class.top-meta',
				'separator' => 'before',
			)
		);
		$this->add_control(
			'topmeta_border_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'zeventra' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} .zozo-ec-meta-class.top-meta' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
				'separator'  => 'after',
			)
		);

		$this->add_control(
			'bottom_meta_style',
			[
				'label'     => esc_html__( 'Bottom Meta', 'zeventra' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			]
		);
		$this->add_responsive_control(
			'bottommeta_margin',
			[
				'label'      => esc_html__( 'Margin', 'zeventra' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} .zozo-ec-meta-class.bottom-meta' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			]
		);
		$this->add_responsive_control(
			'bottommeta_padding',
			[
				'label'      => esc_html__( 'Padding', 'zeventra' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} .zozo-ec-meta-class.bottom-meta' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			]
		);
		$this->add_responsive_control(
			'bottommeta_spacing',
			[
				'label'      => esc_html__( 'Spacing', 'zeventra' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'rem', 'em', '%' ),
				'range'      => array(
					'px'  => array(
						'min' => 0,
						'max' => 100,
					),
					'rem' => array(
						'min' => 0,
						'max' => 20,
					),
					'em'  => array(
						'min' => 0,
						'max' => 20,
					),
					'%'   => array(
						'min' => 0,
						'max' => 100,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} .zozo-ec-meta-class.bottom-meta' => 'margin-bottom: {{SIZE}}{{UNIT}};',
					'(mobile){{WRAPPER}} .zozo-ec-meta-class.bottom-meta' => 'margin-bottom: {{SIZE}}{{UNIT}};',
				),
			]
		);
		$this->add_group_control(
			Group_Control_Background::get_type(),
			[
				'name'     => 'bottommeta_background',
				'label'    => esc_html__( 'Background', 'zeventra' ),
				'types'    => [ 'classic', 'gradient' ],
				'selector' => '{{WRAPPER}} .zozo-ec-meta-class.bottom-meta',
			]
		);
		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'      => 'bottommeta_border',
				'label'     => esc_html__( 'Border', 'zeventra' ),
				'selector'  => '{{WRAPPER}} .zozo-ec-meta-class.bottom-meta',
				'separator' => 'before',
			)
		);
		$this->add_control(
			'bottommeta_border_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'zeventra' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} .zozo-ec-meta-class.bottom-meta' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
				'separator'  => 'after',
			)
		);

		$this->end_controls_section();
		
		// Start Date Style
		$this->start_controls_section(
			'section_style_start_date',
			[
				'label' => esc_html__( 'Start Date', 'zeventra' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			]
		);

		$this->add_control(
			'ec_start_date_text_transform',
			[
				'label'   => esc_html__( 'Text Transform', 'zeventra' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'none',
				'options' => [
					'none'       => esc_html__( 'Default', 'zeventra' ),
					'capitalize' => esc_html__( 'Capitalize', 'zeventra' ),
					'uppercase'  => esc_html__( 'Uppercase', 'zeventra' ),
					'lowercase'  => esc_html__( 'Lowercase', 'zeventra' ),
				],
				'selectors' => [
					'{{WRAPPER}} .post-start-date' => 'text-transform: {{VALUE}};',
				],
			]
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			[
				'name' => 'start_date_typography',
				'selector' => '{{WRAPPER}} .post-start-date',
			]
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			[
				'name' => 'start_date_label_typography',
				'label' => esc_html__( 'Label Typography', 'zeventra' ),
				'selector' => '{{WRAPPER}} .post-start-date .meta-label',
			]
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			[
				'name' => 'start_date_value_typography',
				'label' => esc_html__( 'Value Typography', 'zeventra' ),
				'selector' => '{{WRAPPER}} .post-start-date .meta-value',
			]
		);

		$this->add_control(
			'ec_start_date_align',
			[
				'label' => esc_html__( 'Alignment', 'zeventra' ),
				'type' => Controls_Manager::CHOOSE,
				'options' => [
					'flex-start' => [
						'title' => esc_html__( 'Left', 'zeventra' ),
						'icon'  => 'eicon-text-align-left',
					],
					'center' => [
						'title' => esc_html__( 'Center', 'zeventra' ),
						'icon'  => 'eicon-text-align-center',
					],
					'flex-end' => [
						'title' => esc_html__( 'Right', 'zeventra' ),
						'icon'  => 'eicon-text-align-right',
					],
				],
				'default' => 'flex-start',
				'selectors' => [
					'{{WRAPPER}} .post-start-date' => 'justify-content: {{VALUE}};',
				],
				'separator' => 'after',
			]
		);

		$this->start_controls_tabs( 'tabs_start_date_style' );

		$this->start_controls_tab(
			'tab_start_date_normal',
			[
				'label' => esc_html__( 'Normal', 'zeventra' ),
			]
		);

		$this->add_control(
			'ec_start_date_color',
			[
				'label' => esc_html__( 'Text Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .post-start-date' => 'color: {{VALUE}};',
				],
			]
		);

		$this->add_control(
			'ec_start_date_label_color',
			[
				'label' => esc_html__( 'Label Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .post-start-date .meta-label' => 'color: {{VALUE}};',
				],
			]
		);

		$this->add_control(
			'ec_start_date_value_color',
			[
				'label' => esc_html__( 'Value Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .post-start-date .meta-value' => 'color: {{VALUE}};',
				],
			]
		);

		$this->add_control(
			'ec_start_date_bg',
			[
				'label' => esc_html__( 'Background', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .post-start-date' => 'background-color: {{VALUE}};',
				],
			]
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'tab_start_date_hover',
			[
				'label' => esc_html__( 'Hover', 'zeventra' ),
			]
		);

		$this->add_control(
			'ec_start_date_hover_color',
			[
				'label' => esc_html__( 'Text Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .post-start-date:hover' => 'color: {{VALUE}};',
					'{{WRAPPER}} .post-start-date:hover .meta-label' => 'color: {{VALUE}};',
					'{{WRAPPER}} .post-start-date:hover .meta-value' => 'color: {{VALUE}};',
				],
			]
		);

		$this->add_control(
			'ec_start_date_hover_bg',
			[
				'label' => esc_html__( 'Background', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .post-start-date:hover' => 'background-color: {{VALUE}};',
				],
			]
		);

		$this->end_controls_tab();

		$this->end_controls_tabs();

		$this->add_group_control(
			Group_Control_Border::get_type(),
			[
				'name' => 'start_date_border',
				'selector' => '{{WRAPPER}} .post-start-date',
			]
		);

		$this->add_responsive_control(
			'start_date_border_radius',
			[
				'label' => esc_html__( 'Border Radius', 'zeventra' ),
				'type' => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', '%' ],
				'selectors' => [
					'{{WRAPPER}} .post-start-date' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
			]
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			[
				'name' => 'start_date_shadow',
				'selector' => '{{WRAPPER}} .post-start-date',
			]
		);

		$this->add_responsive_control(
			'start_date_padding',
			[
				'label' => esc_html__( 'Padding', 'zeventra' ),
				'type' => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', '%', 'em' ],
				'selectors' => [
					'{{WRAPPER}} .post-start-date' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
			]
		);

		$this->add_responsive_control(
			'start_date_margin',
			[
				'label' => esc_html__( 'Margin', 'zeventra' ),
				'type' => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', '%', 'em' ],
				'selectors' => [
					'{{WRAPPER}} .post-start-date' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
			]
		);

		$this->add_responsive_control(
			'start_date_gap',
			[
				'label' => esc_html__( 'Gap', 'zeventra' ),
				'type' => Controls_Manager::SLIDER,
				'range' => [
					'px' => [
						'min' => 0,
						'max' => 50,
					],
				],
				'selectors' => [
					'{{WRAPPER}} .post-start-date' => 'gap: {{SIZE}}{{UNIT}};',
				],
			]
		);

		$this->end_controls_section();

		// End Date Style
		$this->start_controls_section(
			'section_style_end_date',
			[
				'label' => esc_html__( 'End Date', 'zeventra' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			]
		);

		$this->add_control(
			'ec_end_date_text_transform',
			[
				'label'   => esc_html__( 'Text Transform', 'zeventra' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'none',
				'options' => [
					'none'       => esc_html__( 'Default', 'zeventra' ),
					'capitalize' => esc_html__( 'Capitalize', 'zeventra' ),
					'uppercase'  => esc_html__( 'Uppercase', 'zeventra' ),
					'lowercase'  => esc_html__( 'Lowercase', 'zeventra' ),
				],
				'selectors' => [
					'{{WRAPPER}} .post-end-date' => 'text-transform: {{VALUE}};',
				],
			]
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			[
				'name' => 'end_date_label_typography',
				'label' => esc_html__( 'Label Typography', 'zeventra' ),
				'selector' => '{{WRAPPER}} .post-end-date .meta-label',
			]
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			[
				'name' => 'end_date_value_typography',
				'label' => esc_html__( 'Value Typography', 'zeventra' ),
				'selector' => '{{WRAPPER}} .post-end-date .meta-value',
			]
		);

		$this->add_control(
			'ec_end_date_align',
			[
				'label' => esc_html__( 'Alignment', 'zeventra' ),
				'type' => Controls_Manager::CHOOSE,
				'options' => [
					'flex-start' => [
						'title' => esc_html__( 'Left', 'zeventra' ),
						'icon'  => 'eicon-text-align-left',
					],
					'center' => [
						'title' => esc_html__( 'Center', 'zeventra' ),
						'icon'  => 'eicon-text-align-center',
					],
					'flex-end' => [
						'title' => esc_html__( 'Right', 'zeventra' ),
						'icon'  => 'eicon-text-align-right',
					],
				],
				'default' => 'flex-start',
				'toggle' => true,
				'selectors' => [
					'{{WRAPPER}} .post-end-date' => 'justify-content: {{VALUE}};',
				],
				'separator' => 'after',
			]
		);

		$this->start_controls_tabs( 'tabs_end_date_style' );

		$this->start_controls_tab(
			'tab_end_date_normal',
			[
				'label' => esc_html__( 'Normal', 'zeventra' ),
			]
		);
		
		$this->add_control(
			'ec_end_date_label_color',
			[
				'label' => esc_html__( 'Label Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .post-end-date .meta-label' => 'color: {{VALUE}};',
				],
			]
		);

		$this->add_control(
			'ec_end_date_value_color',
			[
				'label' => esc_html__( 'Value Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .post-end-date .meta-value' => 'color: {{VALUE}};',
				],
			]
		);

		$this->add_control(
			'ec_end_date_bg',
			[
				'label' => esc_html__( 'Background', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .post-end-date' => 'background-color: {{VALUE}};',
				],
			]
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'tab_end_date_hover',
			[
				'label' => esc_html__( 'Hover', 'zeventra' ),
			]
		);

		$this->add_control(
			'ec_end_date_hover_color',
			[
				'label' => esc_html__( 'Text Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .post-end-date:hover' => 'color: {{VALUE}};',
					'{{WRAPPER}} .post-end-date:hover .meta-label' => 'color: {{VALUE}};',
					'{{WRAPPER}} .post-end-date:hover .meta-value' => 'color: {{VALUE}};',
				],
			]
		);

		$this->add_control(
			'ec_end_date_hover_bg',
			[
				'label' => esc_html__( 'Background', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .post-end-date:hover' => 'background-color: {{VALUE}};',
				],
			]
		);

		$this->end_controls_tab();

		$this->end_controls_tabs();

		$this->add_group_control(
			Group_Control_Border::get_type(),
			[
				'name' => 'end_date_border',
				'selector' => '{{WRAPPER}} .post-end-date',
			]
		);

		$this->add_responsive_control(
			'end_date_border_radius',
			[
				'label' => esc_html__( 'Border Radius', 'zeventra' ),
				'type' => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', '%' ],
				'selectors' => [
					'{{WRAPPER}} .post-end-date' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
			]
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			[
				'name' => 'end_date_shadow',
				'selector' => '{{WRAPPER}} .post-end-date',
			]
		);

		$this->add_responsive_control(
			'end_date_padding',
			[
				'label' => esc_html__( 'Padding', 'zeventra' ),
				'type' => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', 'em', '%' ],
				'selectors' => [
					'{{WRAPPER}} .post-end-date' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
			]
		);

		$this->add_responsive_control(
			'end_date_margin',
			[
				'label' => esc_html__( 'Margin', 'zeventra' ),
				'type' => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', 'em', '%' ],
				'selectors' => [
					'{{WRAPPER}} .post-end-date' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
			]
		);

		$this->add_responsive_control(
			'end_date_gap',
			[
				'label' => esc_html__( 'Gap', 'zeventra' ),
				'type' => Controls_Manager::SLIDER,
				'size_units' => [ 'px' ],
				'range' => [
					'px' => [
						'min' => 0,
						'max' => 50,
					],
				],
				'selectors' => [
					'{{WRAPPER}} .post-end-date' => 'gap: {{SIZE}}{{UNIT}};',
				],
			]
		);

		$this->end_controls_section();
		
		$this->start_controls_section(
			'section_style_content',
			[
				'label' => esc_html__( 'Content', 'zeventra' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			]
		);
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			[
				'name' 			=> 'content_typography',
				'selector' 		=> '{{WRAPPER}} .post-excerpt'
			]
		);
		$this->add_control(
			'ec_content_align',
			[
				'label' => esc_html__( 'Content Alignment', 'zeventra' ),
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
				'default' => 'left',
				'toggle' => true,
				'selectors' => [
					'{{WRAPPER}} .post-excerpt' => 'text-align: {{VALUE}};',
				],
				'separator' => 'after',
			]
		);	
		$this->start_controls_tabs( 'tabs_content_style' );
		$this->start_controls_tab(
			'tab_content_normal',
			[
				'label' => esc_html__( 'Normal', 'zeventra' ),
			]
		);
		$this->add_control(
			'ec_content_color',
			[
				'label' => esc_html__( 'Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'default' => '',
				'selectors' => [
					'{{WRAPPER}} .post-excerpt' => 'color: {{VALUE}};',
				],
			]
		);
		$this->end_controls_tab();
		$this->start_controls_tab(
			'tab_content_hover',
			[
				'label' => esc_html__( 'Hover', 'zeventra' ),
			]
		);
		$this->add_control(
			'ec_content_hcolor',
			[
				'label' => esc_html__( 'Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'default' => '',
				'selectors' => [
					'{{WRAPPER}} .post-excerpt:hover' => 'color: {{VALUE}};',
				],
			]
		);
		$this->end_controls_tab();
		$this->end_controls_tabs();
		$this->add_responsive_control(
			'ec_content_margin',
			[
				'label' => esc_html__( 'Margin', 'zeventra' ),
				'type' => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', 'rem', 'em', '%' ],
				'selectors' => [
					'{{WRAPPER}} .post-excerpt' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
				'separator' => 'before',
			]
		);
		$this->add_responsive_control(
			'ec_content_padding',
			[
				'label' => esc_html__( 'Padding', 'zeventra' ),
				'type' => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', 'rem', 'em', '%' ],
				'selectors' => [
					'{{WRAPPER}} .post-excerpt' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
				'separator' => 'before',
			]
		);
		$this->add_responsive_control(
			'ec_content_spacing',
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
					'{{WRAPPER}} .post-excerpt' => 'margin-bottom: {{SIZE}}{{UNIT}};',
					'(mobile){{WRAPPER}} .post-excerpt' => 'margin-bottom: {{SIZE}}{{UNIT}};',
				],
			]
		);	
		$this->end_controls_section();
		
        // Style Author Section 
		$this->start_controls_section(
			'section_style_author',
			[
				'label' => esc_html__( 'Organizer', 'zeventra' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			]
		);
		$this->add_control(
			"ec_author_text_trans",
			[
				"label"			=> esc_html__( "Author Transform", 'zeventra' ),
				"type"			=> Controls_Manager::SELECT,
				"description"	=> esc_html__( "Set author text-transform property.", 'zeventra' ),
				"default"		=> "none",
				"options"		=> [
					"none"			=> esc_html__( "Default", 'zeventra' ),
					"capitalize"	=> esc_html__( "Capitalized", 'zeventra' ),
					"uppercase"		=> esc_html__( "Upper Case", 'zeventra' ),
					"lowercase"		=> esc_html__( "Lower Case", 'zeventra' )
				],
				'selectors' => [
					'{{WRAPPER}} .post-organizer .organizer-name' => 'text-transform: {{VALUE}};'
				],
			]
		);
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			[
				'name' 			=> 'author_typography',
				'selector' 		=> '{{WRAPPER}} .post-organizer a'
			]
		);	
		$this->add_control(
			'ec_organizer_align',
			[
				'label' => esc_html__( 'Organizer Alignment', 'zeventra' ),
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
				'default' => 'start',
				'toggle' => true,
				'selectors' => [
					'{{WRAPPER}} .post-organizer ' => 'justify-content: {{VALUE}};',
				],
				'separator' => 'after',
			]
		);
		$this->start_controls_tabs( 'tabs_author_style' );
		$this->start_controls_tab(
			'tab_author_normal',
			[
				'label' => esc_html__( 'Normal', 'zeventra' ),
			]
		);
		$this->add_control(
			'ec_author_color',
			[
				'label' => esc_html__( 'Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'default' => '',
				'selectors' => [
					'{{WRAPPER}} .post-organizer .organizer-name' => 'color: {{VALUE}};',
					'{{WRAPPER}} .organizer-name' => 'color: {{VALUE}};',
				],
			]
		);
		$this->end_controls_tab();
		$this->start_controls_tab(
			'tab_author_hover',
			[
				'label' => esc_html__( 'Hover', 'zeventra' ),
			]
		);		
		$this->add_control(
			'ec_author_hcolor',
			[
				'label' => esc_html__( 'Hover Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'default' => '',
				'selectors' => [
					'{{WRAPPER}} .post-organizer .organizer-name:hover' => 'color: {{VALUE}};',
					'{{WRAPPER}} .organizer-name:hover' => 'color: {{VALUE}};',
				],
			]
		);
		$this->end_controls_tab();
		$this->end_controls_tabs();
		$this->add_responsive_control(
			'ec_author_margin',
			[
				'label' => esc_html__( 'margin', 'zeventra' ),
				'type' => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', 'em', '%' ],
				'selectors' => [
					'{{WRAPPER}} .post-organizer' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
				'separator' => 'before',
			]
		);
		$this->add_responsive_control(
			'ec_author_padding',
			[
				'label' => esc_html__( 'Padding', 'zeventra' ),
				'type' => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', 'em', '%' ],
				'selectors' => [
					'{{WRAPPER}} .post-organizer' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
				'separator' => 'before',
			]
		);
		$this->add_responsive_control(
			'ec_author_spacing',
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
					'{{WRAPPER}} .post-organizer' => 'margin-bottom: {{SIZE}}{{UNIT}};',
					'(mobile){{WRAPPER}} .post-organizer' => 'margin-bottom: {{SIZE}}{{UNIT}};',
				],
			]
		);
		$this->end_controls_section();

		// Style location Section 
		$this->start_controls_section(
			'section_style_location',
			[
				'label' => esc_html__( 'Location', 'zeventra' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			]
		);
		$this->add_control(
			"ec_location_text_trans",
			[
				"label"			=> esc_html__( "location Transform", 'zeventra' ),
				"type"			=> Controls_Manager::SELECT,
				"description"	=> esc_html__( "Set location text-transform property.", 'zeventra' ),
				"default"		=> "none",
				"options"		=> [
					"none"			=> esc_html__( "Default", 'zeventra' ),
					"capitalize"	=> esc_html__( "Capitalized", 'zeventra' ),
					"uppercase"		=> esc_html__( "Upper Case", 'zeventra' ),
					"lowercase"		=> esc_html__( "Lower Case", 'zeventra' )
				],
				'selectors' => [
					'{{WRAPPER}} .post-location .location-name' => 'text-transform: {{VALUE}};'
				],
			]
		);
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			[
				'name' 			=> 'location_typography',
				'selector' 		=> '{{WRAPPER}} .post-location a'
			]
		);
		$this->add_control(
			'ec_location_align',
			[
				'label' => esc_html__( 'Location Alignment', 'zeventra' ),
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
				'default' => 'start',
				'toggle' => true,
				'selectors' => [
					'{{WRAPPER}} .post-location' => 'justify-content: {{VALUE}};',
				],
				'separator' => 'after',
			]
		);
		$this->start_controls_tabs( 'tabs_location_style' );
		$this->start_controls_tab(
			'tab_location_normal',
			[
				'label' => esc_html__( 'Normal', 'zeventra' ),
			]
		);
		$this->add_control(
			'ec_location_color',
			[
				'label' => esc_html__( 'Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'default' => '',
				'selectors' => [
					'{{WRAPPER}} .post-location .location-name' => 'color: {{VALUE}};',
					'{{WRAPPER}} .location-name' => 'color: {{VALUE}};',
				],
			]
		);
		$this->end_controls_tab();
		$this->start_controls_tab(
			'tab_location_hover',
			[
				'label' => esc_html__( 'Hover', 'zeventra' ),
			]
		);		
		$this->add_control(
			'ec_location_hcolor',
			[
				'label' => esc_html__( 'Hover Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'default' => '',
				'selectors' => [
					'{{WRAPPER}} .post-location .location-name:hover' => 'color: {{VALUE}};',
					'{{WRAPPER}} .location-name:hover' => 'color: {{VALUE}};',
				],
			]
		);
		$this->end_controls_tab();
		$this->end_controls_tabs();
		$this->add_responsive_control(
			'ec_location_margin',
			[
				'label' => esc_html__( 'margin', 'zeventra' ),
				'type' => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', 'em', '%' ],
				'selectors' => [
					'{{WRAPPER}} .post-location' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
				'separator' => 'before',
			]
		);
		$this->add_responsive_control(
			'ec_location_padding',
			[
				'label' => esc_html__( 'Padding', 'zeventra' ),
				'type' => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', 'em', '%' ],
				'selectors' => [
					'{{WRAPPER}} .post-location' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
				'separator' => 'before',
			]
		);
		$this->add_responsive_control(
			'ec_location_spacing',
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
					'{{WRAPPER}} .post-location' => 'margin-bottom: {{SIZE}}{{UNIT}};',
					'(mobile){{WRAPPER}} .post-location' => 'margin-bottom: {{SIZE}}{{UNIT}};',
				],
			]
		);
		$this->add_control(
			'location_icon_color',
			[
				'label' => esc_html__( 'Location Icon Color', 'zeventra' ),
				'type'  => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .post-location .location-pin-icon' => 'color: {{VALUE}}; fill: {{VALUE}};',
					'{{WRAPPER}} .post-location svg.location-pin-icon' => 'color: {{VALUE}}; fill: {{VALUE}};',
					'{{WRAPPER}} .post-location .location-pin-icon svg' => 'color: {{VALUE}}; fill: {{VALUE}};',
					'{{WRAPPER}} .post-location .location-pin-icon path' => 'fill: {{VALUE}};',
				],
				'condition' => [
					'show_location_icon' => 'yes',
				],
			]
		);
		$this->add_responsive_control(
			'location_icon_size',
			[
				'label' => esc_html__( 'Location Icon Size', 'zeventra' ),
				'type'  => Controls_Manager::SLIDER,
				'size_units' => [ 'px' ],
				'range' => [
					'px' => [
						'min' => 8,
						'max' => 100,
					],
				],
				'selectors' => [
					'{{WRAPPER}} .post-location .location-pin-icon' => 'font-size: {{SIZE}}{{UNIT}}; width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}}; line-height: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}} .post-location svg.location-pin-icon' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}} .post-location .location-pin-icon svg' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
				],
				'condition' => [
					'show_location_icon' => 'yes',
				],
			]
		);

		$this->add_responsive_control(
			'location_icon_spacing',
			[
				'label' => esc_html__( 'Location Icon Spacing', 'zeventra' ),
				'type'  => Controls_Manager::SLIDER,
				'size_units' => [ 'px' ],
				'range' => [
					'px' => [
						'min' => 0,
						'max' => 50,
					],
				],
				'selectors' => [
					'{{WRAPPER}} .post-location .location-pin-icon' => 'margin-right: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}} .post-location svg.location-pin-icon' => 'margin-right: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}} .post-location .location-pin-icon svg' => 'margin-right: {{SIZE}}{{UNIT}};',
				],
				'condition' => [
					'show_location_icon' => 'yes',
				],
			]
		);
		$this->end_controls_section();

        // Style Category Section 
		$this->start_controls_section(
			'section_style_category',
			[
				'label' => esc_html__( 'Category', 'zeventra' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			]
		);
		$this->add_control(
			"ec_category_text_trans",
			[
				"label"			=> esc_html__( "Category Transform", 'zeventra' ),
				"type"			=> Controls_Manager::SELECT,
				"description"	=> esc_html__( "Set category text-transform property.", 'zeventra' ),
				"default"		=> "none",
				"options"		=> [
					"none"			=> esc_html__( "Default", 'zeventra' ),
					"capitalize"	=> esc_html__( "Capitalized", 'zeventra' ),
					"uppercase"		=> esc_html__( "Upper Case", 'zeventra' ),
					"lowercase"		=> esc_html__( "Lower Case", 'zeventra' )
				],
				'selectors' => [
					'{{WRAPPER}} .eb-post-category a' => 'text-transform: {{VALUE}};'
				],
			]
		);
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			[
				'name' => 'category_typography',
				'selector' => '{{WRAPPER}} .eb-post-category, {{WRAPPER}} .eb-post-category a, {{WRAPPER}} .eb-post-category .meta-label',
			]
		);
		$this->add_control(
			'ec_category_align',
			[
				'label' => esc_html__( 'Category Alignment', 'zeventra' ),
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
				'default' => 'start',
				'toggle' => true,
				'selectors' => [
					'{{WRAPPER}} .eb-post-category' => 'justify-content: {{VALUE}};',
				],
				'separator' => 'after',
			]
		);
		$this->start_controls_tabs( 'tabs_category_style' );
		$this->start_controls_tab(
			'tab_category_normal',
			[
				'label' => esc_html__( 'Normal', 'zeventra' ),
			]
		);
		$this->add_control(
			'ec_category_color',
			[
				'label' => esc_html__( 'Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'default' => '',
				'selectors' => [
					'{{WRAPPER}} .eb-post-category a' => 'color: {{VALUE}};',
					'{{WRAPPER}} .eb-post-category' => 'color: {{VALUE}};',
				],
			]
		);
		$this->end_controls_tab();
		$this->start_controls_tab(
			'tab_category_hover',
			[
				'label' => esc_html__( 'Hover', 'zeventra' ),
			]
		);
		$this->add_control(
			'ec_category_hcolor',
			[
				'label' => esc_html__( 'Hover Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'default' => '',
				'selectors' => [
					'{{WRAPPER}} .eb-post-category a:hover' => 'color: {{VALUE}};',
					'{{WRAPPER}} .eb-post-category:hover' => 'color: {{VALUE}};',
				],
			]
		);
		$this->end_controls_tab();
		$this->end_controls_tabs();
		$this->add_responsive_control(
			'ec_category_margin',
			[
				'label' => esc_html__( 'margin', 'zeventra' ),
				'type' => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', 'em', '%' ],
				'selectors' => [
					'{{WRAPPER}} .eb-post-category' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
				'separator' => 'before',
			]
		);
		$this->add_responsive_control(
			'ec_category_padding',
			[
				'label' => esc_html__( 'Padding', 'zeventra' ),
				'type' => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', 'em', '%' ],
				'selectors' => [
					'{{WRAPPER}} .eb-post-category' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
				'separator' => 'before',
			]
		);
		$this->add_responsive_control(
			'ec_category_spacing',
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
					'{{WRAPPER}} .eb-post-category' => 'margin-bottom: {{SIZE}}{{UNIT}};',
					'(mobile){{WRAPPER}} .eb-post-category' => 'margin-bottom: {{SIZE}}{{UNIT}};',
				],
			]
		);
		$this->end_controls_section();

        // Style Tags Section
		$this->start_controls_section(
			'section_style_tag',
			[
				'label' => esc_html__( 'Tags', 'zeventra' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			]
		);
		$this->add_control(
			"ec_tag_text_trans",
			[
				"label"			=> esc_html__( "Tags Transform", 'zeventra' ),
				"type"			=> Controls_Manager::SELECT,
				"description"	=> esc_html__( "Set tag text-transform property.", 'zeventra' ),
				"default"		=> "none",
				"options"		=> [
					"none"			=> esc_html__( "Default", 'zeventra' ),
					"capitalize"	=> esc_html__( "Capitalized", 'zeventra' ),
					"uppercase"		=> esc_html__( "Upper Case", 'zeventra' ),
					"lowercase"		=> esc_html__( "Lower Case", 'zeventra' )
				],
				'selectors' => [
					'{{WRAPPER}} .eb-post-tag' => 'text-transform: {{VALUE}};'
				],
			]
		);
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			[
				'name' 			=> 'tag_typography',
				'selector' 		=> '{{WRAPPER}} .eb-post-tag'
			]
		);
		$this->add_control(
			'ec_tag_align',
			[
				'label' => esc_html__( 'Tag Alignment', 'zeventra' ),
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
				'default' => 'start',
				'toggle' => true,
				'selectors' => [
					'{{WRAPPER}} .eb-post-tag' => 'justify-content: {{VALUE}};',
				],
				'separator' => 'after',
			]
		);
		$this->start_controls_tabs( 'tabs_tag_style' );
		$this->start_controls_tab(
			'tab_tag_normal',
			[
				'label' => esc_html__( 'Normal', 'zeventra' ),
			]
		);
		$this->add_control(
			'ec_tag_color',
			[
				'label' => esc_html__( 'Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'default' => '',
				'selectors' => [
					'{{WRAPPER}} .eb-post-tag a' => 'color: {{VALUE}};',
				],
			]
		);
		$this->end_controls_tab();
		$this->start_controls_tab(
			'tab_tag_hover',
			[
				'label' => esc_html__( 'Hover', 'zeventra' ),
			]
		);		
		$this->add_control(
			'ec_tag_hcolor',
			[
				'label' => esc_html__( 'Hover Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'default' => '',
				'selectors' => [
					'{{WRAPPER}} .eb-post-tag a:hover' => 'color: {{VALUE}};',
				],
			]
		);
		$this->end_controls_tab();
		$this->end_controls_tabs();
		$this->add_responsive_control(
			'ec_tag_margin',
			[
				'label' => esc_html__( 'margin', 'zeventra' ),
				'type' => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', 'em', '%' ],
				'selectors' => [
					'{{WRAPPER}} .eb-post-tag' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
				'separator' => 'before',
			]
		);
		$this->add_responsive_control(
			'ec_tag_padding',
			[
				'label' => esc_html__( 'Padding', 'zeventra' ),
				'type' => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', 'em', '%' ],
				'selectors' => [
					'{{WRAPPER}} .eb-post-tag' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
				'separator' => 'before',
			]
		);
		$this->add_responsive_control(
			'ec_tag_spacing',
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
					'{{WRAPPER}} .eb-post-tag' => 'margin-bottom: {{SIZE}}{{UNIT}};',
					'(mobile){{WRAPPER}} .eb-post-tag' => 'margin-bottom: {{SIZE}}{{UNIT}};',
				],
			]
		);		
		$this->end_controls_section();


	    // Style label Section 
		$this->start_controls_section(
			'section_style_label',
			[
				'label' => esc_html__( 'Label', 'zeventra' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			]
		);
		$this->add_control(
			"ec_label_text_trans",
			[
				"label"			=> esc_html__( "label Transform", 'zeventra' ),
				"type"			=> Controls_Manager::SELECT,
				"description"	=> esc_html__( "Set label text-transform property.", 'zeventra' ),
				"default"		=> "none",
				"options"		=> [
					"none"			=> esc_html__( "Default", 'zeventra' ),
					"capitalize"	=> esc_html__( "Capitalized", 'zeventra' ),
					"uppercase"		=> esc_html__( "Upper Case", 'zeventra' ),
					"lowercase"		=> esc_html__( "Lower Case", 'zeventra' )
				],
				'selectors' => [
					'{{WRAPPER}} .post-label .label-name' => 'text-transform: {{VALUE}};'
				],
			]
		);
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			[
				'name' 			=> 'label_typography',
				'selector' 		=> '{{WRAPPER}} .label-name'
			]
		);
		$this->add_control(
			'ec_label_align',
			[
				'label' => esc_html__( 'Label Alignment', 'zeventra' ),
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
				'default' => 'start',
				'toggle' => true,
				'selectors' => [
					'{{WRAPPER}} .post-label ' => 'justify-content: {{VALUE}};',
				],
				'separator' => 'after',
			]
		);
		$this->start_controls_tabs( 'tabs_label_style' );
		$this->start_controls_tab(
			'tab_label_normal',
			[
				'label' => esc_html__( 'Normal', 'zeventra' ),
			]
		);
		$this->add_control(
			'ec_label_color',
			[
				'label' => esc_html__( 'Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'default' => '',
				'selectors' => [
					'{{WRAPPER}} .post-label .label-name' => 'color: {{VALUE}};',
				],
			]
		);
		$this->add_control(
			'ec_label_bg_color',
			[
				'label' => esc_html__( 'Background Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'default' => '',
				'selectors' => [
					'{{WRAPPER}} .post-label .label-name' => 'background-color: {{VALUE}} !important;',
				],
			]
		);
		$this->end_controls_tab();
		$this->start_controls_tab(
			'tab_label_hover',
			[
				'label' => esc_html__( 'Hover', 'zeventra' ),
			]
		);		
		$this->add_control(
			'ec_label_hcolor',
			[
				'label' => esc_html__( 'Hover Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'default' => '',
				'selectors' => [
					'{{WRAPPER}} .post-label .label-name:hover' => 'color: {{VALUE}};',
				],
			]
		);
		$this->add_control(
			'ec_label_bg_hcolor',
			[
				'label' => esc_html__( 'Background Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'default' => '',
				'selectors' => [
					'{{WRAPPER}} .post-label .label-name:hover' => 'background-color: {{VALUE}} !important;',
				],
			]
		);
		$this->end_controls_tab();
		$this->end_controls_tabs();
		$this->add_responsive_control(
			'ec_label_margin',
			[
				'label' => esc_html__( 'margin', 'zeventra' ),
				'type' => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', 'em', '%' ],
				'selectors' => [
					'{{WRAPPER}} .post-label' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
				'separator' => 'before',
			]
		);
		$this->add_responsive_control(
			'ec_label_padding',
			[
				'label' => esc_html__( 'Padding', 'zeventra' ),
				'type' => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', 'em', '%' ],
				'selectors' => [
					'{{WRAPPER}} .label-name' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
				'separator' => 'before',
			]
		);
		$this->add_responsive_control(
			'ec_label_spacing',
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
					'{{WRAPPER}} .post-label' => 'margin-bottom: {{SIZE}}{{UNIT}};',
					'(mobile){{WRAPPER}} .post-label' => 'margin-bottom: {{SIZE}}{{UNIT}};',
				],
			]
		);		
		$this->end_controls_section();

		// Style Event Time Section
		$this->start_controls_section(
			'section_style_event_time',
			[
				'label' => esc_html__( 'Event Time', 'zeventra' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			]
		);
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			[
				'name'     => 'event_time_typography',
				'selector' => '{{WRAPPER}} .eb-event-time',
			]
		);
		$this->add_responsive_control(
			'ec_event_time_align',
			[
				'label' => esc_html__( 'Alignment', 'zeventra' ),
				'type' => Controls_Manager::CHOOSE,
				'options' => [
					'flex-start' => [
						'title' => esc_html__( 'Left', 'zeventra' ),
						'icon' => 'eicon-text-align-left',
					],
					'center' => [
						'title' => esc_html__( 'Center', 'zeventra' ),
						'icon' => 'eicon-text-align-center',
					],
					'flex-end' => [
						'title' => esc_html__( 'Right', 'zeventra' ),
						'icon' => 'eicon-text-align-right',
					],
				],
				'toggle' => true,
				'selectors' => [
					'{{WRAPPER}} .eb-event-time' => 'display:flex; justify-content: {{VALUE}};',
				],
			]
		);
		$this->start_controls_tabs( 'tabs_event_time_style' );
		$this->start_controls_tab(
			'tab_event_time_normal',
			[
				'label' => esc_html__( 'Normal', 'zeventra' ),
			]
		);
		$this->add_control(
			'ec_event_time_color',
			[
				'label' => esc_html__( 'Text Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .eb-event-time' => 'color: {{VALUE}};',
				],
			]
		);
		$this->end_controls_tab();
		$this->start_controls_tab(
			'tab_event_time_hover',
			[
				'label' => esc_html__( 'Hover', 'zeventra' ),
			]
		);
		$this->add_control(
			'ec_event_time_hcolor',
			[
				'label' => esc_html__( 'Text Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .eb-event-time:hover' => 'color: {{VALUE}};',
				],
			]
		);
		$this->end_controls_tab();
		$this->end_controls_tabs();
		$this->add_control(
			'ec_event_time_bg',
			[
				'label' => esc_html__( 'Background Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .eb-event-time' => 'background-color: {{VALUE}};',
				],
				'separator' => 'before',
			]
		);
		$this->add_group_control(
			Group_Control_Border::get_type(),
			[
				'name' => 'event_time_border',
				'selector' => '{{WRAPPER}} .eb-event-time',
			]
		);
		$this->add_responsive_control(
			'ec_event_time_radius',
			[
				'label' => esc_html__( 'Border Radius', 'zeventra' ),
				'type' => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', '%' ],
				'selectors' => [
					'{{WRAPPER}} .eb-event-time' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
			]
		);
		$this->add_responsive_control(
			'ec_event_time_padding',
			[
				'label' => esc_html__( 'Padding', 'zeventra' ),
				'type' => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', 'em', '%' ],
				'selectors' => [
					'{{WRAPPER}} .eb-event-time' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
				'separator' => 'before',
			]
		);
		$this->add_responsive_control(
			'ec_event_time_margin',
			[
				'label' => esc_html__( 'Margin', 'zeventra' ),
				'type' => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', 'em', '%' ],
				'selectors' => [
					'{{WRAPPER}} .eb-event-time' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
			]
		);
		$this->add_responsive_control(
			'ec_event_time_spacing',
			[
				'label' => esc_html__( 'Spacing', 'zeventra' ),
				'type' => Controls_Manager::SLIDER,
				'size_units' => [ 'px', 'rem', 'em', '%' ],
				'range' => [
					'px' => [ 'min' => 0, 'max' => 100 ],
				],
				'selectors' => [
					'{{WRAPPER}} .eb-event-time' => 'margin-bottom: {{SIZE}}{{UNIT}};',
				],
			]
		);
		$this->end_controls_section();

		// Style Event Price Section
		$this->start_controls_section(
			'section_style_event_price',
			[
				'label' => esc_html__( 'Event Price', 'zeventra' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			]
		);
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			[
				'name'     => 'event_price_typography',
				'selector' => '{{WRAPPER}} .eb-event-price',
			]
		);
		$this->add_responsive_control(
			'ec_event_price_align',
			[
				'label' => esc_html__( 'Alignment', 'zeventra' ),
				'type' => Controls_Manager::CHOOSE,
				'options' => [
					'flex-start' => [
						'title' => esc_html__( 'Left', 'zeventra' ),
						'icon' => 'eicon-text-align-left',
					],
					'center' => [
						'title' => esc_html__( 'Center', 'zeventra' ),
						'icon' => 'eicon-text-align-center',
					],
					'flex-end' => [
						'title' => esc_html__( 'Right', 'zeventra' ),
						'icon' => 'eicon-text-align-right',
					],
				],
				'toggle' => true,
				'selectors' => [
					'{{WRAPPER}} .eb-event-price' => 'display:flex; justify-content: {{VALUE}};',
				],
			]
		);
	    $this->start_controls_tabs( 'tabs_event_price_style' );
		$this->start_controls_tab(
			'tab_event_price_normal',
			[
				'label' => esc_html__( 'Normal', 'zeventra' ),
			]
		);
		$this->add_control(
			'ec_event_price_color',
			[
				'label' => esc_html__( 'Text Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .eb-event-price' => 'color: {{VALUE}};',
				],
			]
		);
		$this->add_control(
			'ec_event_price_bg',
			[
				'label' => esc_html__( 'Background Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .eb-event-price' => 'background-color: {{VALUE}};',
				],
				'separator' => 'after',
			]
		);
		$this->end_controls_tab();
		$this->start_controls_tab(
			'tab_event_price_hover',
			[
				'label' => esc_html__( 'Hover', 'zeventra' ),
			]
		);
		$this->add_control(
			'ec_event_price_hcolor',
			[
				'label' => esc_html__( 'Text Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .eb-event-price:hover' => 'color: {{VALUE}};',
				],
			]
		);
		$this->add_control(
			'ec_event_price_bg_hover',
			[
				'label' => esc_html__( 'Background Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .eb-event-price:hover' => 'background-color: {{VALUE}};',
				],
				'separator' => 'after',
			]
		);
		$this->end_controls_tab();
		$this->end_controls_tabs();
		$this->add_group_control(
			Group_Control_Border::get_type(),
			[
				'name' => 'event_price_border',
				'selector' => '{{WRAPPER}} .eb-event-price',
			]
		);
		$this->add_responsive_control(
			'ec_event_price_radius',
			[
				'label' => esc_html__( 'Border Radius', 'zeventra' ),
				'type' => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', '%' ],
				'selectors' => [
					'{{WRAPPER}} .eb-event-price' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
			]
		);
		$this->add_responsive_control(
			'ec_event_price_padding',
			[
				'label' => esc_html__( 'Padding', 'zeventra' ),
				'type' => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', 'em', '%' ],
				'selectors' => [
					'{{WRAPPER}} .eb-event-price' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
				'separator' => 'before',
			]
		);
		$this->add_responsive_control(
			'ec_event_price_margin',
			[
				'label' => esc_html__( 'Margin', 'zeventra' ),
				'type' => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', 'em', '%' ],
				'selectors' => [
					'{{WRAPPER}} .eb-event-price' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
			]
		);
		$this->add_responsive_control(
			'ec_event_price_spacing',
			[
				'label' => esc_html__( 'Spacing', 'zeventra' ),
				'type' => Controls_Manager::SLIDER,
				'size_units' => [ 'px', 'rem', 'em', '%' ],
				'range' => [
					'px' => [ 'min' => 0, 'max' => 100 ],
				],
				'selectors' => [
					'{{WRAPPER}} .eb-event-price' => 'margin-bottom: {{SIZE}}{{UNIT}};',
				],
			]
		);
		$this->end_controls_section();

		// Style Available Tickets Section
		$this->start_controls_section(
			'section_style_available_tickets',
			[
				'label' => esc_html__( 'Available Tickets', 'zeventra' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			]
		);
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			[
				'name'     => 'available_tickets_typography',
				'selector' => '{{WRAPPER}} .eb-available-tickets',
			]
		);
		$this->add_responsive_control(
			'ec_available_tickets_align',
			[
				'label' => esc_html__( 'Alignment', 'zeventra' ),
				'type' => Controls_Manager::CHOOSE,
				'options' => [
					'flex-start' => [
						'title' => esc_html__( 'Left', 'zeventra' ),
						'icon' => 'eicon-text-align-left',
					],
					'center' => [
						'title' => esc_html__( 'Center', 'zeventra' ),
						'icon' => 'eicon-text-align-center',
					],
					'flex-end' => [
						'title' => esc_html__( 'Right', 'zeventra' ),
						'icon' => 'eicon-text-align-right',
					],
				],
				'toggle' => true,
				'selectors' => [
					'{{WRAPPER}} .eb-available-tickets' => 'display:flex; justify-content: {{VALUE}};',
				],
			]
		);
		$this->start_controls_tabs( 'tabs_available_tickets_style' );
		$this->start_controls_tab(
			'tab_available_tickets_normal',
			[
				'label' => esc_html__( 'Normal', 'zeventra' ),
			]
		);
		$this->add_control(
			'ec_available_tickets_color',
			[
				'label' => esc_html__( 'Text Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .eb-available-tickets' => 'color: {{VALUE}};',
				],
			]
		);
		$this->end_controls_tab();
		$this->start_controls_tab(
			'tab_available_tickets_hover',
			[
				'label' => esc_html__( 'Hover', 'zeventra' ),
			]
		);
		$this->add_control(
			'ec_available_tickets_hcolor',
			[
				'label' => esc_html__( 'Text Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .eb-available-tickets:hover' => 'color: {{VALUE}};',
				],
			]
		);
		$this->end_controls_tab();
		$this->end_controls_tabs();
		$this->add_control(
			'ec_available_tickets_bg',
			[
				'label' => esc_html__( 'Background Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .eb-available-tickets' => 'background-color: {{VALUE}};',
				],
				'separator' => 'before',
			]
		);
		$this->add_group_control(
			Group_Control_Border::get_type(),
			[
				'name' => 'available_tickets_border',
				'selector' => '{{WRAPPER}} .eb-available-tickets',
			]
		);
		$this->add_responsive_control(
			'ec_available_tickets_radius',
			[
				'label' => esc_html__( 'Border Radius', 'zeventra' ),
				'type' => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', '%' ],
				'selectors' => [
					'{{WRAPPER}} .eb-available-tickets' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
			]
		);
		$this->add_responsive_control(
			'ec_available_tickets_padding',
			[
				'label' => esc_html__( 'Padding', 'zeventra' ),
				'type' => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', 'em', '%' ],
				'selectors' => [
					'{{WRAPPER}} .eb-available-tickets' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
				'separator' => 'before',
			]
		);
		$this->add_responsive_control(
			'ec_available_tickets_margin',
			[
				'label' => esc_html__( 'Margin', 'zeventra' ),
				'type' => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', 'em', '%' ],
				'selectors' => [
					'{{WRAPPER}} .eb-available-tickets' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
			]
		);
		$this->add_responsive_control(
			'ec_available_tickets_spacing',
			[
				'label' => esc_html__( 'Spacing', 'zeventra' ),
				'type' => Controls_Manager::SLIDER,
				'size_units' => [ 'px', 'rem', 'em', '%' ],
				'range' => [
					'px' => [ 'min' => 0, 'max' => 100 ],
				],
				'selectors' => [
					'{{WRAPPER}} .eb-available-tickets' => 'margin-bottom: {{SIZE}}{{UNIT}};',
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
       // Style Button Section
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
		$this->end_controls_section();

		// Style Book Now Button Section
		$this->start_controls_section(
			'book_now_button_section_style',
			[
				'label' => esc_html__( 'Book Now Button', 'zeventra' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			]
		);

		$this->add_responsive_control(
			'ec_book_now_button_alignment',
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
					'{{WRAPPER}} .ec-book-now' => 'text-align: {{VALUE}};',
				],
				'separator' => 'before',
			]
		);

		$this->add_responsive_control(
			'book_now_button_text_padding',
			[
				'label'      => esc_html__( 'Padding', 'zeventra' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', 'em', '%' ],
				'default'    => [
					'top'    => '10',
					'left'   => '20',
					'bottom' => '10',
					'right'  => '20',
					'unit'   => 'px',
				],
				'selectors'  => [
					'{{WRAPPER}} .zozo-book-now-btn' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
				'separator'  => 'before',
			]
		);

		$this->add_responsive_control(
			'book_now_button_margin',
			[
				'label'      => esc_html__( 'Margin', 'zeventra' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', 'em', '%' ],
				'selectors'  => [
					'{{WRAPPER}} .zozo-book-now-btn' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
				'separator'  => 'before',
			]
		);

		$this->start_controls_tabs( 'tabs_book_now_button_style' );

		$this->start_controls_tab(
			'tab_book_now_button_normal',
			[
				'label' => esc_html__( 'Normal', 'zeventra' ),
			]
		);

		$this->add_control(
			'book_now_button_text_color',
			[
				'label'     => esc_html__( 'Text Color', 'zeventra' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => [
					'{{WRAPPER}} .zozo-book-now-btn' => 'fill: {{VALUE}}; color: {{VALUE}};',
				],
			]
		);

		$this->add_control(
			'book_now_button_background_color',
			[
				'label'     => esc_html__( 'Background Color', 'zeventra' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#333333',
				'selectors' => [
					'{{WRAPPER}} .zozo-book-now-btn' => 'background-color: {{VALUE}};',
				],
			]
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'tab_book_now_button_hover',
			[
				'label' => esc_html__( 'Hover', 'zeventra' ),
			]
		);

		$this->add_control(
			'book_now_button_hover_color',
			[
				'label'     => esc_html__( 'Text Color', 'zeventra' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .zozo-book-now-btn:hover, {{WRAPPER}} .zozo-book-now-btn:focus' => 'color: {{VALUE}};',
				],
			]
		);

		$this->add_control(
			'book_now_button_background_hover_color',
			[
				'label'     => esc_html__( 'Background Color', 'zeventra' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .zozo-book-now-btn:hover, {{WRAPPER}} .zozo-book-now-btn:focus' => 'background-color: {{VALUE}};',
				],
			]
		);

		$this->end_controls_tab();

		$this->end_controls_tabs();

		$this->add_group_control(
			Group_Control_Border::get_type(),
			[
				'name'      => 'book_now_button_border',
				'selector'  => '{{WRAPPER}} .zozo-book-now-btn',
				'separator' => 'before',
			]
		);

		$this->add_control(
			'book_now_button_border_radius',
			[
				'label'      => esc_html__( 'Border Radius', 'zeventra' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', '%' ],
				'selectors'  => [
					'{{WRAPPER}} .zozo-book-now-btn' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
			]
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			[
				'name'     => 'book_now_button_box_shadow',
				'selector' => '{{WRAPPER}} .zozo-book-now-btn',
			]
		);

		\Zeventra\Elementor\Controls\Widget_Styles::register_button_icon_size( $this, 'book_now_icon_size', array( '.ec-book-now', '.zozo-book-now-btn' ) );
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			[
				'name'     => 'book_now_button_typography',
				'selector' => '{{WRAPPER}} .zozo-book-now-btn',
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
			'ec_overlay_margin',
			[
				'label' => esc_html__( 'Margin', 'zeventra' ),
				'type' => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', 'em', '%' ],
				'selectors' => [
					'{{WRAPPER}} .post-overlay-items' =>
						'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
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
					'{{WRAPPER}} .event-builder-inner .post-overlay-items' => 'background-color: {{VALUE}};',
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
				'selectors' => [
					'{{WRAPPER}} .event-builder-inner .post-overlay-items,
					{{WRAPPER}} .event-builder-inner .post-overlay-items a,
					{{WRAPPER}} .event-builder-inner .post-overlay-items span,
					{{WRAPPER}} .event-builder-inner .post-overlay-items .icon-plus'
						=> 'color: {{VALUE}};',
				],
			]
		);

		$this->add_control(
			'ec_overlay_bg_clr',
			[
				'label' => esc_html__( 'Background Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .event-builder-inner .post-overlay-items'
						=> 'background-color: {{VALUE}};',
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
				'label' => esc_html__( 'Hover Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .event-builder-inner:hover .post-overlay-items,
					{{WRAPPER}} .event-builder-inner:hover .post-overlay-items a,
					{{WRAPPER}} .event-builder-inner:hover .post-overlay-items span,
					{{WRAPPER}} .event-builder-inner:hover .post-overlay-items .icon-plus'
						=> 'color: {{VALUE}};',
				],
			]
		);

		$this->add_control(
			'ec_overlay_icon_hr_bgclr',
			[
				'label' => esc_html__( 'Hover Background Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .event-builder-inner:hover .post-overlay-items'
						=> 'background-color: {{VALUE}};',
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

		// Date badge
		$this->start_controls_section(
			'section_date_badge_style',
			[
				'label' => esc_html__('Date Badge', 'zeventra'),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			]
		);

		// Background gradient or color
		$this->add_control(
			'date_badge_bg',
			[
				'label' => esc_html__('Background', 'zeventra'),
				'type' => \Elementor\Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .el-zozo-grid-event-date-badge' => 'background: {{VALUE}};',
				],
			]
		);

		// Text color
		$this->add_control(
			'date_badge_color',
			[
				'label' => esc_html__('Text Color', 'zeventra'),
				'type' => \Elementor\Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .el-zozo-grid-event-date-badge' => 'color: {{VALUE}};',
				],
			]
		);

		// Border radius
		$this->add_responsive_control(
			'date_badge_border_radius',
			[
				'label'      => esc_html__( 'Border Radius', 'zeventra' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', '%', 'em' ],
				'selectors'  => [
					'{{WRAPPER}} .el-zozo-grid-event-date-badge' =>
						'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
			]
		);

		$this->add_responsive_control(
			'date_badge_width',
			[
				'label'      => esc_html__( 'Width', 'zeventra' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => [ 'px', '%', 'em' ],
				'range'      => [
					'px' => [
						'min' => 20,
						'max' => 500,
					],
					'%' => [
						'min' => 0,
						'max' => 100,
					],
					'em' => [
						'min' => 1,
						'max' => 30,
					],
				],
				'selectors'  => [
					'{{WRAPPER}} .el-zozo-grid-event-date-badge' =>
						'width: {{SIZE}}{{UNIT}};',
				],
			]
		);

		$this->add_responsive_control(
			'date_badge_padding',
			[
				'label'      => esc_html__( 'Padding', 'zeventra' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', 'em', '%' ],
				'selectors' => [
					'{{WRAPPER}} .el-zozo-grid-event-date-badge' =>
						'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
			]
		);

		// Date Badge Top Position
		$this->add_responsive_control(
			'date_badge_top',
			[
				'label'      => esc_html__( 'Top', 'zeventra' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => [ 'px', '%', 'em' ],
				'range'      => [
					'px' => [
						'min' => -500,
						'max' => 500,
					],
					'%' => [
						'min' => -50,
						'max' => 100,
					],
				],
				'selectors' => [
					'{{WRAPPER}} .el-zozo-grid-event-date-badge' =>
						'top: {{SIZE}}{{UNIT}};',
				],
			]
		);

		// Date Badge Left Position
		$this->add_responsive_control(
			'date_badge_left',
			[
				'label'      => esc_html__( 'Left', 'zeventra' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => [ 'px', '%', 'em' ],
				'range'      => [
					'px' => [
						'min' => -500,
						'max' => 500,
					],
					'%' => [
						'min' => -50,
						'max' => 100,
					],
				],
				'selectors' => [
					'{{WRAPPER}} .el-zozo-grid-event-date-badge' =>
						'left: {{SIZE}}{{UNIT}};',
				],
			]
		);

		// Day Typography
		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			[
				'name'     => 'date_badge_day_typography',
				'label'    => esc_html__( 'Day Typography', 'zeventra' ),
				'selector' => '{{WRAPPER}} .el-zozo-grid-event-date-badge .el-day',
			]
		);

		// Month Typography
		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			[
				'name'     => 'date_badge_month_typography',
				'label'    => esc_html__( 'Month Typography', 'zeventra' ),
				'selector' => '{{WRAPPER}} .el-zozo-grid-event-date-badge .el-month',
			]
		);

		// Year Typography
		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			[
				'name'     => 'date_badge_year_typography',
				'label'    => esc_html__( 'Year Typography', 'zeventra' ),
				'selector' => '{{WRAPPER}} .el-zozo-grid-event-date-badge .el-year',
			]
		);

		// Shadow
		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			[
				'name' => 'date_badge_shadow',
				'label' => esc_html__('Box Shadow', 'zeventra'),
				'selector' => '{{WRAPPER}} .el-zozo-grid-event-date-badge',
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

		$this->start_controls_tabs( 'tabs_slider_nav_color' );


		$this->start_controls_tab(
			'tab_slider_nav_normal',
			[
				'label' => esc_html__( 'Normal', 'zeventra' ),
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

		$this->end_controls_tab();

		$this->start_controls_tab(
			'tab_slider_nav_hover',
			[
				'label' => esc_html__( 'Hover', 'zeventra' ),
			]
		);

		$this->add_control(
			'ec_slider_nav_hover_clr',
			[
				'label' => esc_html__( 'Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'default' => '',
				'selectors' => [
					'{{WRAPPER}} .swiper-button-next:hover' => 'color: {{VALUE}};',
					'{{WRAPPER}} .swiper-button-prev:hover' => 'color: {{VALUE}};',
				],
			]
		);

		$this->add_control(
			'ec_slider_nav_hover_bgclr',
			[
				'label' => esc_html__( 'Background Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'default' => '',
				'selectors' => [
					'{{WRAPPER}} .swiper-button-next:hover' => 'background-color: {{VALUE}};',
					'{{WRAPPER}} .swiper-button-prev:hover' => 'background-color: {{VALUE}};',
				],
			]
		);

		$this->end_controls_tab();

		$this->end_controls_tabs();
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
				'label' => esc_html__( 'Size', 'zeventra' ),
				'type' => Controls_Manager::SLIDER,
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
					],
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
					"{{WRAPPER}} .swiper-button-prev" => "top: {{SIZE}}{{UNIT}}",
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
					"{{WRAPPER}} .swiper-button-prev" => "left: {{SIZE}}{{UNIT}}",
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
					"{{WRAPPER}} .swiper-button-next" => "top: {{SIZE}}{{UNIT}}",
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
					"{{WRAPPER}} .swiper-button-next" => "right: {{SIZE}}{{UNIT}}",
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
					'{{WRAPPER}} .zozo-event-swiper-wrapper .swiper-pagination-bullet' => 'background-color: {{VALUE}};',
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
					'{{WRAPPER}} .zozo-event-swiper-wrapper .swiper-pagination-bullet-active' => 'background-color: {{VALUE}};',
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
					'{{WRAPPER}} .zozo-event-swiper-wrapper .swiper-pagination-bullet' => 'width: {{SIZE}}{{UNIT}};',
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
					'{{WRAPPER}} .zozo-event-swiper-wrapper .swiper-pagination-bullet' => 'height: {{SIZE}}{{UNIT}};',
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
					'{{WRAPPER}} .zozo-event-swiper-wrapper .swiper-pagination-bullet' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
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
					'{{WRAPPER}} .zozo-event-swiper-wrapper .swiper-pagination-bullet' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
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
					'{{WRAPPER}} .zozo-event-swiper-wrapper .swiper-pagination-bullet' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
			]
		);
		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			[
				'name' => 'slide_page_shadow',
				'selector' => '{{WRAPPER}} .zozo-event-swiper-wrapper .swiper-pagination-bullet',
			]
		);
		$this->end_controls_section();

		\Zeventra\Elementor\Controls\Widget_Styles::register_meta_icon_style( $this );    

    }

    protected function render() {
        $settings = $this->get_settings_for_display();
        $paged = max( 1, get_query_var('paged', get_query_var('page', 1)) );

        $posts_per_page = !empty($settings['ec_post_per_page']) ? absint($settings['ec_post_per_page']) : 6;

        $args = [
            'post_type'      => 'zozo_event',
            'posts_per_page' => $posts_per_page,
            'paged'          => $paged,
            'orderby'        => 'meta_value',
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Ordering events by a fixed date meta key is required for event chronology
            'meta_key'       => '_zozo_start_date',
            'order'          => 'ASC',
        ];


        $orderby = !empty($settings['ec_orderby']) ? $settings['ec_orderby'] : 'ID';
        $order   = !empty($settings['ec_order']) ? strtoupper($settings['ec_order']) : 'DESC';

        switch ($orderby) {
            case 'ID':
            case 'title':
                $args['orderby'] = $orderby;
                $args['order'] = $order;
                break;
            case 'date':
            case 'upcomming':
                if ( ! empty( $settings['ec_show_past_events'] ) && $settings['ec_show_past_events'] === 'yes' ) {
                    $args = zozo_eb_apply_occurrence_query_args( $args, 'all' );
                } else {
                    $args = zozo_eb_apply_occurrence_query_args( $args, 'upcoming' );
                }
                break;

            case 'latest':
                if ( ! empty( $settings['ec_show_past_events'] ) && $settings['ec_show_past_events'] === 'yes' ) {
                    $args = zozo_eb_apply_occurrence_query_args( $args, 'all' );
                } else {
                    $args = zozo_eb_apply_occurrence_query_args( $args, 'upcoming' );
                }
                $args['order'] = 'DESC';
                break;
            case 'organizer':
            case 'location':
                $args['orderby'] = 'title';
                $args['order'] = 'ASC';
                break;
        }

		if ( empty( $settings['ec_show_past_events'] ) || 'yes' !== $settings['ec_show_past_events'] ) {
			$args = zozo_eb_apply_occurrence_query_args( $args, 'upcoming' );
		}


        $tax_query = ['relation' => 'AND'];

        $taxonomy_filters = [
            'organizer' => 'zozo_organizer',
            'location'  => 'zozo_location',
            'cats'      => 'zozo_event_category',
            'tags'      => 'zozo_event_tag',
            'labels'    => 'zozo_event_label'
        ];

        foreach ($taxonomy_filters as $key => $taxonomy) {
            $inc_key = "ec_include_" . $key;
            $exc_key = "ec_exclude_" . $key;

            if (!empty($settings[$inc_key])) {
                $tax_query[] = [
                    'taxonomy' => $taxonomy,
                    'field'    => 'term_id',
                    'terms'    => array_map('intval', (array) $settings[$inc_key]),
                    'operator' => 'IN',
                ];
            }

            if (!empty($settings[$exc_key])) {
                $tax_query[] = [
                    'taxonomy' => $taxonomy,
                    'field'    => 'term_id',
                    'terms'    => array_map('intval', (array) $settings[$exc_key]),
                    'operator' => 'NOT IN',
                ];
            }
        }

        if (!empty($settings['ec_include_events'])) {
            $args['post__in'] = array_map('intval', (array) $settings['ec_include_events']);
            $args['orderby'] = 'post__in';
        }

        if (!empty($settings['ec_exclude_events'])) {
			// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- User-selected exclusions; small controlled dataset
            $args['post__not_in'] = array_map('intval', (array) $settings['ec_exclude_events']);
        }

        $zozo_eb_start_date = !empty($settings['ec_start_date']) ? gmdate('Y-m-d', strtotime($settings['ec_start_date'])) : '';
        $end_date   = !empty($settings['ec_end_date']) ? gmdate('Y-m-d', strtotime($settings['ec_end_date'])) : '';

		if ( $zozo_eb_start_date || $end_date ) {
			$args = zozo_eb_apply_occurrence_date_window_query_args(
				$args,
				$zozo_eb_start_date,
				$end_date
			);
		}

        if (count($tax_query) > 1) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Taxonomy filtering is required for user-selected event filters
            $args['tax_query'] = $tax_query;
        }

        $query = new \WP_Query($args);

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
        $readmore_text  = $settings['readmore_text'] ?? '';
        $readmore_link  = $settings['readmore_link']['url'] ?? '';
        $readmore_target = !empty($settings['readmore_link']['is_external']) ? ' target="_blank"' : '';
        $readmore_nofollow = !empty($settings['readmore_link']['nofollow']) ? ' rel="nofollow"' : '';
        $layout = in_array($settings['ec_layout'] ?? '', ['default','classic','modern','classic-pro'], true) ? $settings['ec_layout'] : 'default';

        // Slider options
        $swiper_direction = (
			($settings['ec_scroll_direction_enable'] ?? 'no') === 'yes' &&
			($settings['ec_scroll_direction'] ?? 'horizontal') === 'vertical'
		) ? 'vertical' : 'horizontal';
		$vertical_style = ($swiper_direction === 'vertical')
		? 'style="height: 559px;"'
		: '';
        $swiper_effect       = $settings['ec_swiper_effect'] ?? 'slide';
        $space_between       = $settings['ec_space_between'] ?? 30;
        $slides_per_view     = $settings['ec_slide_preview'] ?? 3;
        $slide_items_tab     = $settings['ec_slide_preview_tab'] ?? 2;
        $slide_items_mbl     = $settings['ec_slide_preview_mbl'] ?? 1;
        $centered_slides     = ($settings['ec_centered_slides'] ?? 'no') === 'yes' ? 'true' : 'false';
        $loop                = ($settings['ec_enable_loop'] ?? 'no') === 'yes' ? 'true' : 'false';
        $autoplay            = ($settings['ec_autoplay'] ?? 'no') === 'yes' ? 'true' : 'false';
		$autoplay_direction = $settings['ec_autoplay_direction'] ?? 'forward';
        $autoplay_speed      = absint($settings['ec_autoplay_speed'] ?? 3000);
		$mouse_drag = ($settings['ec_mouse_drag'] ?? 'yes') === 'yes' ? 'true' : 'false';
        $scroll_direction    = $settings['ec_scroll_direction'] ?? 'horizontal';

        // Coverflow effect
        $coverflow_rotate    = absint($settings['ec_coverflow_rotate'] ?? 50);
        $coverflow_stretch   = absint($settings['ec_coverflow_stretch'] ?? 0);
        $coverflow_depth     = absint($settings['ec_coverflow_depth'] ?? 100);
        $coverflow_modifier  = floatval($settings['ec_coverflow_modifier'] ?? 1);

        // Cube effect
        $cube_shadow_offset  = absint($settings['ec_cube_shadow_offset'] ?? 20);
        $cube_shadow_scale   = floatval($settings['ec_cube_shadow_scale'] ?? 0.94);

        // Cards effect
        $cards_offset        = absint($settings['ec_cards_offset'] ?? 20);
        $cards_rotate        = absint($settings['ec_cards_rotate'] ?? 5);

		$extra_class = ! empty( $settings['extra_class'] )
		? sanitize_html_class( $settings['extra_class'] )
		: '';

        // DRAG & DROP ELEMENTS-
        $default_items = [
            'thumb'   => esc_html__('Feature Image', 'zeventra'),
            'title'   => esc_html__('Title', 'zeventra'),
            'excerpt' => esc_html__('Excerpt', 'zeventra'),
			'date_badge' => esc_html__( "Event Start Date Badge", 'zeventra' ),
        ];

        $elements = [];
        if (!empty($settings['ec_post_items'])) {
            $elements = is_string($settings['ec_post_items']) ? json_decode($settings['ec_post_items'], true) : $settings['ec_post_items'];
        }
        $elements = array_change_key_case($elements ?? [], CASE_LOWER);
        if (empty($elements['enabled']) || !is_array($elements['enabled'])) {
            $elements['enabled'] = $default_items;
        }

        // OVERLAY ELEMENTS
        $overlay_default_items = ['icons' => esc_html__('Zoom/Link Icon','zeventra')];
        $overlay_elements = [];
        if (!empty($settings['ec_post_overlay_items'])) {
            $overlay_elements = is_string($settings['ec_post_overlay_items']) ? json_decode($settings['ec_post_overlay_items'], true) : $settings['ec_post_overlay_items'];
        }
        $overlay_elements = array_change_key_case($overlay_elements ?? [], CASE_LOWER);
        if ( empty($overlay_elements['enabled']) || ! is_array($overlay_elements['enabled']) ) {
			$overlay_elements['enabled'] = $overlay_default_items;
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


        //Out put
        echo '<div class="zozo-event-slide-wrapper layout-' . esc_attr($layout) . ' variation-' . esc_attr($variation) . ' ' .esc_attr( $extra_class ) . '">';

        echo '<div class="zozo-event-swiper-wrapper "
            data-slides="' . esc_attr($slides_per_view) . '"
			data-mouse-drag="' . esc_attr($mouse_drag) . '"
            data-slides-tab="' . esc_attr($slide_items_tab) . '"
            data-slides-mbl="' . esc_attr($slide_items_mbl) . '"
            data-space="' . esc_attr($space_between) . '"
            data-loop="' . esc_attr($loop) . '"
            data-autoplay="' . esc_attr($autoplay) . '"
			data-autoplay-direction="' . esc_attr($autoplay_direction) . '"
            data-autoplay-speed="' . esc_attr($autoplay_speed) . '"
            data-nav="' . esc_attr($settings['ec_enable_navigation'] ?? 'no') . '"
            data-pagination="' . esc_attr($settings['ec_enable_pagination'] ?? 'no') . '"
            data-centeredslides="' . esc_attr($centered_slides) . '"
            data-direction="' . esc_attr($swiper_direction) . '"
            data-scroll-enable="' . esc_attr($settings['ec_scroll_direction_enable'] ?? 'no') . '"
            data-effect="' . esc_attr($swiper_effect) . '"
            data-coverflow-rotate="' . esc_attr($coverflow_rotate) . '"
            data-coverflow-stretch="' . esc_attr($coverflow_stretch) . '"
            data-coverflow-depth="' . esc_attr($coverflow_depth) . '"
            data-coverflow-modifier="' . esc_attr($coverflow_modifier) . '"
            data-cube-shadow-offset="' . esc_attr($cube_shadow_offset) . '"
            data-cube-shadow-scale="' . esc_attr($cube_shadow_scale) . '"
            data-cards-offset="' . esc_attr($cards_offset) . '"
            data-cards-rotate="' . esc_attr($cards_rotate) . '"
            data-scroll-direction="' . esc_attr($scroll_direction) . '"
            data-elementor-id="' . esc_attr($this->get_id()) . '"
        >';


        echo '<div class="swiper" ' .esc_attr($vertical_style) . '><div class="swiper-wrapper " data-infinite-scroll-container>';

        if ($query->have_posts()):
            while($query->have_posts()): $query->the_post();
                echo '<div class="zozo-event-item swiper-slide">';
                echo '<div class="event-builder-inner layout-item-' . esc_attr($layout) . ' ' . esc_attr($overlay_hover . ' elementor-element-' . $this->get_id()) . '" style="position:relative;">';

                foreach ($elements['enabled'] as $element => $label) {
                    switch ($element) {
                        case 'top-meta':
                            echo wp_kses( zozo_eb_render_meta( $settings['top_meta'] ?? '', 'top', 'event', get_the_ID(), $settings ), Helper::get_allowed_tags() );
                            break;

                        case 'bottom-meta':
                            echo wp_kses( zozo_eb_render_meta( $settings['bottom_meta'] ?? '', 'bottom', 'event', get_the_ID(), $settings ), Helper::get_allowed_tags() );
                            break;

                        case 'event_time':
                            echo wp_kses( zozo_eb_get_event_time_html( get_the_ID(), $settings ), Helper::get_allowed_tags() );
                            break;

                        case 'event_price':
                            echo wp_kses( zozo_eb_get_event_price_html( get_the_ID(), $settings ), Helper::get_allowed_tags() );
                            break;

                        case 'available_tickets':
                            echo wp_kses( zozo_eb_get_available_tickets_html( get_the_ID(), $settings ), Helper::get_allowed_tags() );
                            break;

                        case 'thumb':
                           if ( has_post_thumbnail() ) {

							$thumb_id = get_post_thumbnail_id();

							echo '<div class="post-thumb '
								. esc_attr( $overlay_anim_enable ? 'eb-overlay-anim eb-' . $overlay_anim_type : '' ) . '" 
								style="--eb-overlay-speed:' . esc_attr( $overlay_speed ) . 'ms;">';

							echo '<div class="eb-overlay-animation-layer"></div>';

							echo '<a href="' . esc_url( get_permalink() ) . '">';

							if ( function_exists( 'zozo_eb_get_widget_image_html' ) ) {

								echo wp_kses(
									zozo_eb_get_widget_image_html(
										$thumb_id,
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
										$thumb_id
									),
									Helper::get_allowed_tags()
								);

							}

							echo '</a>';

                               if ( $overlay_enabled ) {
								echo '<div class="overlay-bg-only"></div>';

								echo '<div class="post-overlay-items">';
                                    foreach ( $enabled_overlay_items as $item => $label ) {
                                        switch ($item) {
                                            case 'icons':

												if ( has_post_thumbnail() ) {

													$featured_img_url = get_the_post_thumbnail_url( get_the_ID(), 'full' );

													echo '<a href="' . esc_url( $featured_img_url ) . '" 
															class="overlay-icon overlay-link post-magnific image-gallery-link">';

													echo '<span class="icon-plus">+</span>';

													echo '</a>';

												} else {

													echo '<a href="' . esc_url( get_permalink() ) . '" class="overlay-icon overlay-link">';
													echo '<span class="icon-plus">+</span>';
													echo '</a>';
												}

											break;

											case 'top-meta':
												echo wp_kses( zozo_eb_render_meta( $settings['top_meta'] ?? '', 'top', 'event', get_the_ID(), $settings ), Helper::get_allowed_tags() );
												break;

											case 'bottom-meta':
												echo wp_kses( zozo_eb_render_meta( $settings['bottom_meta'] ?? '', 'bottom', 'event', get_the_ID(), $settings ), Helper::get_allowed_tags() );
												break;

											case 'event_time':
												echo wp_kses( zozo_eb_get_event_time_html( get_the_ID(), $settings ), Helper::get_allowed_tags() );
												break;

											case 'event_price':
												echo wp_kses( zozo_eb_get_event_price_html( get_the_ID(), $settings ), Helper::get_allowed_tags() );
												break;

											case 'available_tickets':
												echo wp_kses( zozo_eb_get_available_tickets_html( get_the_ID(), $settings ), Helper::get_allowed_tags() );
												break;
                                            case 'title':
                                                echo '<span class="post-title">' . esc_html( zozo_eb_get_plain_post_title( get_the_ID() ) ) . '</span>';
                                                break;

									case 'event_start_date':

										$data = zozo_eb_get_occurrence_data( get_the_ID() );
										$display = ! empty( $data['current'] ) ? $data['current'] : $data['next'];

										if ( ! empty( $display['start'] ) ) {
											?>
											<div class="post-start-date">
												<span class="meta-label"><?php esc_html_e( 'Start Date: ', 'zeventra' ); ?></span>
												<span class="meta-value">
													<?php echo esc_html( date_i18n( get_option( 'date_format' ), $display['start'] ) ); ?>
												</span>
											</div>
											<?php
										}

										break;

									case 'event_end_date':

										$data = zozo_eb_get_occurrence_data( get_the_ID() );
										$display = ! empty( $data['current'] ) ? $data['current'] : $data['next'];

										if ( ! empty( $display['end'] ) ) {
											?>
											<div class="post-end-date">
												<span class="meta-label"><?php esc_html_e( 'End Date: ', 'zeventra' ); ?></span>
												<span class="meta-value">
													<?php echo esc_html( date_i18n( get_option( 'date_format' ), $display['end'] ) ); ?>
												</span>
											</div>
											<?php
										}

										break;

                                           	case 'organizer':

												$event_organizers = get_the_terms( get_the_ID(), 'zozo_organizer' );

												if ( $event_organizers && ! is_wp_error( $event_organizers ) ) {

													echo '<div class="post-organizer">';

													foreach ( $event_organizers as $organizer ) {

														echo '<a href="' . esc_url( get_permalink() ) . '" class="organizer-link">';

														echo wp_kses( zozo_eb_get_organizer_thumb_html( $organizer ), Helper::get_allowed_tags() );

														echo '<span class="organizer-name">' .
															esc_html( $organizer->name ) .
														'</span>';

														echo '</a>';
													}

													echo '</div>';
												}

												break;

											case 'location':

												$event_location = get_the_terms( get_the_ID(), 'zozo_location' );

												if ( $event_location && ! is_wp_error( $event_location ) ) {
													echo '<div class="post-location">';
													echo '<a href="' . esc_url( get_permalink() ) . '" class="location-link">';

													echo wp_kses( zozo_eb_get_location_icon_html( $settings ), Helper::get_allowed_tags() );

													foreach ( $event_location as $location ) {
														echo '<span class="location-name">' .
															esc_html( $location->name ) .
														'</span>';
													}

													echo '</a>';
													echo '</div>';
												}

												break;

											case 'category':
												$terms = get_the_terms(get_the_ID(), 'zozo_event_category');

												if ($terms && !is_wp_error($terms)) {

													echo '<a class="eb-post-category" href="' . esc_url(get_term_link($terms[0])) . '">';
													echo esc_html($terms[0]->name);
													echo '</a>';
												}
												break;

											case 'tag':

												$tags = get_the_terms( get_the_ID(), 'zozo_event_tag' );

												if ( $tags && ! is_wp_error( $tags ) ) {

													echo '<div class="eb-post-tag">';

													foreach ( $tags as $tag ) {
														echo '<a href="' . esc_url( get_term_link( $tag ) ) . '">';
														echo esc_html( $tag->name );
														echo '</a> ';
													}

													echo '</div>';
												}

												break;
											
											case 'label':

												$event_labels = get_the_terms( get_the_ID(), 'zozo_event_label' );

												if ( $event_labels && ! is_wp_error( $event_labels ) ) {

													echo '<div class="post-label">';

													foreach ( $event_labels as $label ) {

														$color = get_term_meta( $label->term_id, 'term_color', true );
														$color = $color ? $color : '';

														echo '<span class="label-name" style="background-color:' . esc_attr( $color ) . ';">';
														echo esc_html( $label->name );
														echo '</span>';
													}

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

	                                                case 'book_now':

														if (
															class_exists( 'Zeventra_EB_Booking_Functions' ) &&
															\Zeventra_EB_Booking_Functions::is_booking_enabled( get_the_ID() )
														) {

															$event_id = get_the_ID();

															$book_now_text = ! empty( $settings['book_now_text'] )
																? $settings['book_now_text']
																: esc_html__( 'Book Now', 'zeventra' );

															$book_now_icon_position = ! empty( $settings['book_now_icon_position'] )
																? $settings['book_now_icon_position']
																: 'after';

																														$book_now = \Zeventra_EB_Booking_Functions::get_book_now_element(
																$event_id,
																array(
																	'class' => 'zozo-book-now-btn eb-book-now-btn icon-' . $book_now_icon_position,
																)
															);

															if ( empty( $book_now['should_render'] ) ) {
																break;
															}

															echo '<div class="ec-book-now">';

															echo wp_kses( $book_now['open'], Helper::get_allowed_tags() );

															// Before Icon.
															if (
																! empty( $settings['book_now_icon']['value'] ) &&
																'before' === $book_now_icon_position
															) {

																echo '<span class="eb-btn-icon">';

																\Elementor\Icons_Manager::render_icon(
																	$settings['book_now_icon'],
																	array(
																		'aria-hidden' => 'true',
																	)
																);

																echo '</span>';
															}

															// Button Text.
															echo '<span class="eb-btn-text">' .
																esc_html( $book_now_text ) .
															'</span>';

															// After Icon.
															if (
																! empty( $settings['book_now_icon']['value'] ) &&
																'after' === $book_now_icon_position
															) {

																echo '<span class="eb-btn-icon">';

																\Elementor\Icons_Manager::render_icon(
																	$settings['book_now_icon'],
																	array(
																		'aria-hidden' => 'true',
																	)
																);

																echo '</span>';
															}

															echo wp_kses( $book_now['close'], Helper::get_allowed_tags() );

															echo '</div>';
														}

													break;
                                        }
                                    }
                                    echo '</div>';
                                }

                                echo '</div>'; // thumb wrapper
                            }
                            break;

                        case 'title':
                            if ( zozo_eb_is_element_in_meta( $settings, 'title' ) ) {
                                break;
                            }
                            echo '<h3 class="post-title"><a href="' . esc_url(get_permalink()) . '">' . esc_html( zozo_eb_get_plain_post_title( get_the_ID() ) ) . '</a></h3>';
                            break;

                        case 'excerpt':
                            echo '<div class="post-excerpt">' . esc_html( zozo_eb_get_event_content_text( get_the_ID(), $settings['ec_excerpt_length'] ?? 15 ) ) . '</div>';
                            break;

					case 'event_start_date':

						$data = zozo_eb_get_occurrence_data( get_the_ID() );
						$display = ! empty( $data['current'] ) ? $data['current'] : $data['next'];

						if ( ! empty( $display['start'] ) ) {
							?>
							<div class="post-start-date">
								<span class="meta-label"><?php esc_html_e( 'Start Date: ', 'zeventra' ); ?></span>
								<span class="meta-value">
									<?php echo esc_html( date_i18n( get_option( 'date_format' ), $display['start'] ) ); ?>
								</span>
							</div>
							<?php
						}

						break;

					case 'event_end_date':

						$data = zozo_eb_get_occurrence_data( get_the_ID() );
						$display = ! empty( $data['current'] ) ? $data['current'] : $data['next'];

						if ( ! empty( $display['end'] ) ) {
							?>
							<div class="post-end-date">
								<span class="meta-label"><?php esc_html_e( 'End Date: ', 'zeventra' ); ?></span>
								<span class="meta-value">
									<?php echo esc_html( date_i18n( get_option( 'date_format' ), $display['end'] ) ); ?>
								</span>
							</div>
							<?php
						}

						break;
						case 'organizer':

							$event_organizers = get_the_terms( get_the_ID(), 'zozo_organizer' );

							if ( $event_organizers && ! is_wp_error( $event_organizers ) ) {

								echo '<div class="post-organizer">';

								foreach ( $event_organizers as $organizer ) {

									echo '<a href="' . esc_url( get_permalink() ) . '" class="organizer-link">';

									echo wp_kses( zozo_eb_get_organizer_thumb_html( $organizer ), Helper::get_allowed_tags() );

									echo '<span class="organizer-name">' .
										esc_html( $organizer->name ) .
									'</span>';

									echo '</a>';
								}

								echo '</div>';
							}

							break;

						case 'location':

							$event_location = get_the_terms( get_the_ID(), 'zozo_location' );

							if ( $event_location && ! is_wp_error( $event_location ) ) {
								echo '<div class="post-location">';
								echo '<a href="' . esc_url( get_permalink() ) . '" class="location-link">';

								echo wp_kses( zozo_eb_get_location_icon_html( $settings ), Helper::get_allowed_tags() );

								foreach ( $event_location as $location ) {
									echo '<span class="location-name">' .
										esc_html( $location->name ) .
									'</span>';
								}

								echo '</a>';
								echo '</div>';
							}

							break;

                        case 'date_badge':
                            echo wp_kses( zozo_eb_get_event_date_badge_html( get_the_ID() ), Helper::get_allowed_tags() );
                            if ( zozo_eb_is_event_ended( get_the_ID() ) ) {
                                zozo_eb_the_event_ended_notice( get_the_ID(), 'widget' );
                            }
                            break;

                        case 'category':
                            $terms = get_the_terms(get_the_ID(),'zozo_event_category');
                            if($terms && !is_wp_error($terms)){
                                echo '<div class="eb-post-category">';
                                echo '<a href="' . esc_url(get_term_link($terms[0])) . '">' . esc_html($terms[0]->name) . '</a></div>';
                            }
                            break;

                        case 'tag':
                            $tags = get_the_terms(get_the_ID(),'zozo_event_tag');
                            if($tags && !is_wp_error($tags)){
                                echo '<div class="eb-post-tag">';
                                foreach($tags as $tag) echo '<a href="' . esc_url(get_term_link($tag)) . '">' . esc_html($tag->name) . '</a> ';
                                echo '</div>';
                            }
                            break;

                        case 'label':
                            $labels = get_the_terms(get_the_ID(),'zozo_event_label');
                            if($labels && !is_wp_error($labels)){
                                echo '<div class="post-label">';
                                foreach($labels as $lbl){
                                    $color = get_term_meta($lbl->term_id,'term_color',true) ?: '';
                                    echo '<span class="label-name" style="background-color:'.esc_attr($color).'">'.esc_html($lbl->name).'</span>';
                                }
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

                        case 'book_now':

							if (
								class_exists( 'Zeventra_EB_Booking_Functions' ) &&
								\Zeventra_EB_Booking_Functions::is_booking_enabled( get_the_ID() )
							) {

								$event_id = get_the_ID();

								$book_now_text = ! empty( $settings['book_now_text'] )
									? $settings['book_now_text']
									: esc_html__( 'Book Now', 'zeventra' );

								$book_now_icon_position = ! empty( $settings['book_now_icon_position'] )
									? $settings['book_now_icon_position']
									: 'after';

																$book_now = \Zeventra_EB_Booking_Functions::get_book_now_element(
									$event_id,
									array(
										'class' => 'zozo-book-now-btn eb-book-now-btn icon-' . $book_now_icon_position,
									)
								);

								if ( empty( $book_now['should_render'] ) ) {
									break;
								}

								echo '<div class="ec-book-now">';

								echo wp_kses( $book_now['open'], Helper::get_allowed_tags() );

								// Before Icon.
								if (
									! empty( $settings['book_now_icon']['value'] ) &&
									'before' === $book_now_icon_position
								) {

									echo '<span class="eb-btn-icon">';

									\Elementor\Icons_Manager::render_icon(
										$settings['book_now_icon'],
										array(
											'aria-hidden' => 'true',
										)
									);

									echo '</span>';
								}

								// Button Text.
								echo '<span class="eb-btn-text">' .
									esc_html( $book_now_text ) .
								'</span>';

								// After Icon.
								if (
									! empty( $settings['book_now_icon']['value'] ) &&
									'after' === $book_now_icon_position
								) {

									echo '<span class="eb-btn-icon">';

									\Elementor\Icons_Manager::render_icon(
										$settings['book_now_icon'],
										array(
											'aria-hidden' => 'true',
										)
									);

									echo '</span>';
								}

								echo wp_kses( $book_now['close'], Helper::get_allowed_tags() );
								echo '</div>';
							}

						break;						

                    }
                }

                echo '</div></div>'; // item wrapper
            endwhile;
        else:
            echo '<p>' . esc_html__('No events found.', 'zeventra') . '</p>';
        endif;

        echo '</div>'; // swiper-wrapper

        if($settings['ec_enable_navigation'] === 'yes') echo '<div class="swiper-button-prev"></div><div class="swiper-button-next"></div>';
        echo '</div>'; // .swiper
		if($settings['ec_enable_pagination'] === 'yes') echo '<div class="swiper-pagination"></div>';
        echo '</div>'; // .zozo-event-swiper-wrapper

        echo '</div>'; // wrapper
		// Restore global $post after custom query
		wp_reset_postdata();
}
   

}      
