<?php

namespace Zeventra\Elementor\Widgets;

if ( ! defined( 'ABSPATH' ) ) exit;

use Elementor\Widget_Base;
use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Box_Shadow;
use Elementor\Group_Control_Image_Size;

use Zeventra_Event_Builder\Helper\Event_Query_Helper;
use Zeventra\Helper;

class Taxnomy_Grid extends Widget_Base {

    public function get_name() {
        return 'zozo_taxnomy_grid_list';
    }

    public function get_title() {
        return __( 'Taxonomy Grid&List', 'zeventra' );
    }

    public function get_icon() {
        return 'eicon-folder zozo-ec-ele-icon';
    }

    public function get_categories() {
        return [ 'zozo-elements' ];
    }

    public function get_script_depends() {
        return [ 'zozo-event-filter', 'zozo-event-loadmore','infinite-scroll','zozo-swiper-el','magnific-popup' ];
    }

    public function get_style_depends() {
        return [ 'zozo-event-filter','zozo-font-awesome-el','zozo-swiper-el-styles', 'magnific-popup' ];
    }

protected function register_controls() {
    
    $helper = new Event_Query_Helper();

    $categories  = $helper->get_categories( 'zozo_event_category', 'term_id' );
	$tags        = $helper->get_event_tags();
	$labels      = $helper->get_event_labels();
    $order_by    = $helper->get_orderby_options();

    /*
      CONTENT TAB
    */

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
		"ec_layout_option_change_section",
		[
			"label"	=> esc_html__( "Display Layout Options", 'zeventra' ),
			"tab"	=> Controls_Manager::TAB_CONTENT,
			"description"	=> esc_html__( "Event calendar  options.", 'zeventra' ),
		]
	);
	$this->add_control(
		'ec_layout_change',
		[
			'label' 		=> esc_html__( 'Display Style', 'zeventra' ),
			'type' 			=> Controls_Manager::SELECT,
			'label_block'	=> true,
			'options' => [
                'grid' => 'Grid View',
                'list' => 'List View',
            ],
			'default' 		=> 'grid',
		]
	);
    $this->add_control(
        'ec_taxonomy_type',
        [
            'label'   => esc_html__( 'Select Taxonomy', 'zeventra' ),
            'type'    => \Elementor\Controls_Manager::SELECT,
            'default' => 'zozo_event_category',
            'options' => [
                'zozo_event_category' => esc_html__( 'Event Category', 'zeventra' ),
                'zozo_event_tag'      => esc_html__( 'Event Tag', 'zeventra' ),
                'zozo_event_label'    => esc_html__( 'Event Label', 'zeventra' ),
            ],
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
		"ec_items_per_page",
		[
			"type"			=> Controls_Manager::TEXT,
			"label"			=> esc_html__( "Items Per Page", 'zeventra' ),
			"description"	=> esc_html__( "Here you can define post limits per page. Example 10", 'zeventra' ),
			"default" 		=> "10",
			"placeholder"	=> "10"
		]
	);
    $this->add_control(
		"ec_description_length",
		[
			"type"			=> Controls_Manager::TEXT,
			"label"			=> esc_html__( "Description Length", 'zeventra' ),
			"description"	=> esc_html__( "Here you can define event description length. Example 10", 'zeventra' ),
			"default" 		=> "15"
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
            'condition' => [
                    'ec_taxonomy_type' => 'zozo_event_category',
                ],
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
            'condition' => [
                    'ec_taxonomy_type' => 'zozo_event_category',
                ],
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
            'condition' => [
                    'ec_taxonomy_type' => 'zozo_event_tag',
                ],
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
            'condition' => [
                    'ec_taxonomy_type' => 'zozo_event_tag',
                ],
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
            'condition' => [
                    'ec_taxonomy_type' => 'zozo_event_label',
                ],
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
            'condition' => [
                    'ec_taxonomy_type' => 'zozo_event_label',
                ],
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
		"ec_event_cols",
		[
			"type"			=> Controls_Manager::SELECT,
			"label"			=> esc_html__( "Post Columns", 'zeventra' ),
			"description"	=> esc_html__( "This is option for ec event columns.", 'zeventra' ),
			"default"		=> "6",
			"options"		=> [
				"3"			=> esc_html__( "4 Columns", 'zeventra' ),
				"4"			=> esc_html__( "3 Columns", 'zeventra' ),
				"6"			=> esc_html__( "2 Columns", 'zeventra' ),
				"12"		=> esc_html__( "1 Column", 'zeventra' )
			]
		]
	);
	$this->add_control(
		"ec_category_items",
		[
			"label"       => esc_html__( "Categorie Items", 'zeventra' ),
			"description" => esc_html__(
				"This is settings for Event calendar event custom layout. Drag and drop needed items to Enabled part.",
				'zeventra'
			),
			'condition' => [
                    'ec_taxonomy_type' => 'zozo_event_category',
                ],
			"type"     => "dragdrop",
			"ddvalues" => [
				"Enabled" => [
					"category_thum"      => esc_html__( "Category Image", 'zeventra' ),
					"category_name"      => esc_html__( "Category Name", 'zeventra' ),
				],
				"disabled" => [
					"more"       => esc_html__( "Readmore", 'zeventra' ),
					"top-meta"    => esc_html__( "Top Meta", 'zeventra' ),
					"bottom-meta" => esc_html__( "Bottom Meta", 'zeventra' ),
					"category_description"    => esc_html__( "Category Description", 'zeventra' ),
				],
			],
		]
	);
    $this->add_control(
		"ec_label_items",
		[
			"label"       => esc_html__( "Label Items", 'zeventra' ),
			"description" => esc_html__(
				"This is settings for Event calendar event custom layout. Drag and drop needed items to Enabled part.",
				'zeventra'
			),
			'condition' => [
                    'ec_taxonomy_type' => 'zozo_event_label',
                ],
			"type"     => "dragdrop",
			"ddvalues" => [
				"Enabled" => [
					"label_thum"      => esc_html__( "label Image", 'zeventra' ),
					"label_name"      => esc_html__( "label Name", 'zeventra' ),
				],
				"disabled" => [
					"more"       => esc_html__( "Readmore", 'zeventra' ),
					"top-meta"    => esc_html__( "Top Meta", 'zeventra' ),
					"bottom-meta" => esc_html__( "Bottom Meta", 'zeventra' ),
					"label_description"    => esc_html__( "label Description", 'zeventra' ),
				],
			],
		]
	);
    $this->add_control(
		"ec_tag_items",
		[
			"label"       => esc_html__( "Tag Items", 'zeventra' ),
			"description" => esc_html__(
				"This is settings for Event calendar event custom layout. Drag and drop needed items to Enabled part.",
				'zeventra'
			),
			'condition' => [
                    'ec_taxonomy_type' => 'zozo_event_tag',
                ],
			"type"     => "dragdrop",
			"ddvalues" => [
				"Enabled" => [
					"tag_thum"      => esc_html__( "Tag Image", 'zeventra' ),
					"tag_name"      => esc_html__( "Tag Name", 'zeventra' ),
				],
				"disabled" => [
					"more"       => esc_html__( "Readmore", 'zeventra' ),
					"top-meta"    => esc_html__( "Top Meta", 'zeventra' ),
					"bottom-meta" => esc_html__( "Bottom Meta", 'zeventra' ),
					"tag_description"    => esc_html__( "Tag Description", 'zeventra' ),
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
			"ddvalues"    => zozo_eb_get_dragdrop_meta_options( zozo_eb_get_meta_default_fields( 'taxonomy' ) ),
		]
	);
	$this->add_control(
		"bottom_meta",
		[
			"label"       => esc_html__( "Post Bottom Meta", 'zeventra' ),
			"description" => esc_html__( "Drag items into Left or Right to show them inside the Bottom Meta area.", 'zeventra' ),
			"type"        => "dragdrop",
			"ddvalues"    => zozo_eb_get_dragdrop_meta_options( zozo_eb_get_meta_default_fields( 'taxonomy' ) ),
		]
	);

	$this->add_control(
		"ec_tag_overlay_items_opt",
		[
			"label" 		=> esc_html__( "Tag Overlay Items Options", 'zeventra' ),
			"type" 			=> Controls_Manager::SWITCHER,
			"default" 		=> "no",
			'condition' => [
                    'ec_taxonomy_type' => 'zozo_event_tag',
                ],
			
		]
	);
	$this->add_control(
		"ec_tag_overlay_items",
		[
			"label"			=> "Tag Overlay Items",
			"description"	=> esc_html__( "This is settings for Event calendar event overlay items.", 'zeventra' ),
			"type"			=> "dragdrop",
			"ddvalues"		=> [
				esc_html__( "Enabled", 'zeventra' ) => [],
				esc_html__( "disabled", 'zeventra' ) => [
					'tag_name'	=> esc_html__( 'Tag Name', 'zeventra' ),
					'icons'	=> esc_html__( 'Zoom icon', 'zeventra' ),
					'tag_description'    => esc_html__( "Tag Description", 'zeventra' ),
				]
			],
			"condition" 	=> [
				"ec_tag_overlay_items_opt" 		=> "yes"
			]
		]
	);
    $this->add_control(
		"ec_category_overlay_items_opt",
		[
			"label" 		=> esc_html__( "Category Overlay Items Options", 'zeventra' ),
			"type" 			=> Controls_Manager::SWITCHER,
			"default" 		=> "no",
			'condition' => [
                    'ec_taxonomy_type' => 'zozo_event_category',
                ],
		]
	);
	$this->add_control(
		"ec_category_overlay_items",
		[
			"label"			=> "Category Overlay Items",
			"description"	=> esc_html__( "This is settings for Event calendar event overlay items.", 'zeventra' ),
			"type"			=> "dragdrop",
			"ddvalues"		=> [
				esc_html__( "Enabled", 'zeventra' ) => [],
				esc_html__( "disabled", 'zeventra' ) => [
					'category_name'	=> esc_html__( 'Category Name', 'zeventra' ),
					'icons'	=> esc_html__( 'Zoom icon', 'zeventra' ),
					'category_description'    => esc_html__( "Category Description", 'zeventra' ),
				]
			],
			"condition" 	=> [
				"ec_category_overlay_items_opt"     => "yes"
			]
		]
	);
    $this->add_control(
		"ec_label_overlay_items_opt",
		[
			"label" 		=> esc_html__( "Label Overlay Items Options", 'zeventra' ),
			"type" 			=> Controls_Manager::SWITCHER,
			"default" 		=> "no",
			'condition' => [
                    'ec_taxonomy_type' => 'zozo_event_label',
                ],
		]
	);
	$this->add_control(
		"ec_label_overlay_items",
		[
			"label"			=> "Tag Overlay Items",
			"description"	=> esc_html__( "This is settings for Event calendar event overlay items.", 'zeventra' ),
			"type"			=> "dragdrop",
			"ddvalues"		=> [
				esc_html__( "Enabled", 'zeventra' ) => [],
				esc_html__( "disabled", 'zeventra' ) => [
					'label_name'	=> esc_html__( 'Label Name', 'zeventra' ),
					'icons'	=> esc_html__( 'Zoom icon', 'zeventra' ),
					'label_description'   => esc_html__( "Label Description", 'zeventra' ),
				]
			],
			"condition" 	=> [
				"ec_label_overlay_items_opt" 		=> "yes"
			]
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

    /*
     STYLE TAB
    */
    /* Organizer Grid  */

	$this->start_controls_section(
		'section_style_post',
		[
			'label' => esc_html__( 'Taxonomy Grid & List', 'zeventra' ),
			'tab'   => Controls_Manager::TAB_STYLE,
		]
	);	
	$this->add_responsive_control(
		'ec_taxonomy_grid_gap',
		[
			'label' => esc_html__( 'Taxnomy', 'zeventra' ),
			'type'   => \Elementor\Controls_Manager::SLIDER,
			'size_units' => [ 'px', '%', 'rem', 'em' ],
			'range' => [
				'px' => [
					'min' => 0,
					'max' => 200,
				],
				'%' => [
					'min' => 0,
					'max' => 100,
				],
				'rem' => [
					'min' => 0,
					'max' => 25,
				],
				'em' => [
					'min' => 0,
					'max' => 25,
				],
			],
			'selectors' => [
				'{{WRAPPER}} .zozo-taxonomy-grid > .zozo-taxonomy-item' => 'padding: calc({{SIZE}}{{UNIT}} / 2);',
				'{{WRAPPER}} .zozo-taxonomy-list > .zozo-taxonomy-item' => 'padding: calc({{SIZE}}{{UNIT}} / 2);',
				'{{WRAPPER}} .zozo-taxonomy-wrapper .zozo-taxonomy-grid' => 'margin: calc(-{{SIZE}}{{UNIT}} / 2);',
				'{{WRAPPER}} .zozo-taxonomy-wrapper .zozo-taxonomy-list' => 'margin: calc(-{{SIZE}}{{UNIT}} / 2);',
			],
		]
	);
	$this->start_controls_tabs( 'tabs_post_style' );
	$this->start_controls_tab(
		'tab_post_normal',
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
				'{{WRAPPER}} .zozo-taxonomy-grid .zozo-taxonomy-inner, {{WRAPPER}} .zozo-taxonomy-list .zozo-taxonomy-inner' => 'background-color: {{VALUE}};',
			],
		]
	);
	$this->add_group_control(
		Group_Control_Box_Shadow::get_type(),
		[
			'name' => 'post_shadow',
			'selector' => '{{WRAPPER}} .zozo-taxonomy-grid .zozo-taxonomy-inner, {{WRAPPER}} .zozo-taxonomy-list .zozo-taxonomy-inner',
		]
	);
	$this->end_controls_tab();
	$this->start_controls_tab(
		'tab_post_hover',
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
				'{{WRAPPER}} .zozo-taxonomy-grid .zozo-taxonomy-inner:hover, {{WRAPPER}} .zozo-taxonomy-list .zozo-taxonomy-inner:hover' => 'background-color: {{VALUE}};',
			],
		]
	);
	$this->add_group_control(
		Group_Control_Box_Shadow::get_type(),
		[
			'name' => 'post_hshadow',
			'selector' => '{{WRAPPER}} .zozo-taxonomy-grid .zozo-taxonomy-inner:hover, {{WRAPPER}} .zozo-taxonomy-list .zozo-taxonomy-inner:hover',
		]
	);
	$this->end_controls_tab();
	$this->end_controls_tabs();
	$this->add_group_control(
		Group_Control_Border::get_type(),
		[
			'name'      => 'post_border',
			'label'     => esc_html__( 'Border', 'zeventra' ),
			'selector'  => '{{WRAPPER}} .zozo-taxonomy-grid .zozo-taxonomy-inner, {{WRAPPER}} .zozo-taxonomy-list .zozo-taxonomy-inner',
			'separator' => 'before',
		]
	);
	$this->add_control(
		'ec_post_border_radius',
		[
			'label' => esc_html__( 'Border Radius', 'zeventra' ),
			'type' => Controls_Manager::DIMENSIONS,
			'size_units' => [ 'px', '%', 'em', 'rem' ],
			'selectors' => [
				'{{WRAPPER}} .zozo-taxonomy-grid .zozo-taxonomy-inner, {{WRAPPER}} .zozo-taxonomy-list .zozo-taxonomy-inner' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
			],
		]
	);
	$this->add_responsive_control(
		'ec_post_padding',
		[
			'label' => esc_html__( 'Padding', 'zeventra' ),
			'type' => Controls_Manager::DIMENSIONS,
			'size_units' => [ 'px', '%', 'em', 'rem' ],
			'selectors' => [
				'{{WRAPPER}} .zozo-taxonomy-grid .zozo-taxonomy-inner, {{WRAPPER}} .zozo-taxonomy-list .zozo-taxonomy-inner' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
			],
			'separator' => 'before',
		]
	);
	$this->add_responsive_control(
		'ec_post_margin',
		[
			'label' => esc_html__( 'Margin', 'zeventra' ),
			'type' => Controls_Manager::DIMENSIONS,
			'size_units' => [ 'px', '%', 'em', 'rem' ],
			'selectors' => [
				'{{WRAPPER}} .zozo-taxonomy-grid .zozo-taxonomy-item, {{WRAPPER}} .zozo-taxonomy-list .zozo-taxonomy-item' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
			],
		]
	);
	$this->add_group_control(
		Group_Control_Typography::get_type(),
		[
			'name' 			=> 'grid_typography',
			'selector' 		=> '{{WRAPPER}} .zozo-taxonomy-grid .zozo-taxonomy-inner, {{WRAPPER}} .zozo-taxonomy-list .zozo-taxonomy-inner',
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
			'selector' 		=> '{{WRAPPER}} .taxonomy-name'
		]
	);
	$this->add_control(
		'ec_title_align',
		[
			'label' => esc_html__( 'Taxonomy Name Alignment', 'zeventra' ),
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
			'default' => 'start',
			'toggle' => true,
			'selectors' => [
				'{{WRAPPER}} .taxonomy-name' => 'text-align: {{VALUE}};',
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
				'{{WRAPPER}} .taxonomy-name a' => 'color: {{VALUE}};',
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
				'{{WRAPPER}} .taxonomy-name' => 'transform: scale({{SIZE}});'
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
				'{{WRAPPER}} .taxonomy-name a:hover' => 'color: {{VALUE}};',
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
				'{{WRAPPER}} .zozo-taxonomy-inner:hover .taxonomy-name' => 'transform: scale({{SIZE}});'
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
			'size_units' => [ 'px', '%', 'em', 'rem' ],
			'selectors' => [
				'{{WRAPPER}} .taxonomy-name' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
			],
			'separator' => 'before',
		]
	);
	$this->add_responsive_control(
		'ec_title_padding',
		[
			'label' => esc_html__( 'Padding', 'zeventra' ),
			'type' => Controls_Manager::DIMENSIONS,
			'size_units' => [ 'px', '%', 'em', 'rem' ],
			'selectors' => [
				'{{WRAPPER}} .taxonomy-name' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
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
				'{{WRAPPER}} .taxonomy-name' => 'margin-bottom: {{SIZE}}{{UNIT}};',
				'(mobile){{WRAPPER}} .taxonomy-name' => 'margin-bottom: {{SIZE}}{{UNIT}};',
			],
		]
	);		
	$this->end_controls_section();
    // Description style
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
			'name' 			=> 'content_typography',
			'selector' 		=> '{{WRAPPER}} .taxnomy-description, {{WRAPPER}} .taxnomy-description p'
		]
	);
	$this->add_responsive_control(
		'taxnomy_description_align',
		[
			'label' => esc_html__( 'Alignment', 'zeventra' ),
			'type'  => Controls_Manager::CHOOSE,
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
				'justify' => [
					'title' => esc_html__( 'Justified', 'zeventra' ),
					'icon'  => 'eicon-text-align-justify',
				],
			],
			'selectors' => [
				'{{WRAPPER}} .taxnomy-description' => 'text-align: {{VALUE}};',
			],
		]
	);	
	$this->start_controls_tabs( 'tabs_description_style' );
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
			'type' => Controls_Manager::COLOR,
			'default' => '',
			'selectors' => [
				'{{WRAPPER}} .taxnomy-description, {{WRAPPER}} .taxnomy-description p' => 'color: {{VALUE}};',
			],
		]
	);
	$this->end_controls_tab();
	$this->start_controls_tab(
		'tab_description_hover',
		[
			'label' => esc_html__( 'Hover', 'zeventra' ),
		]
	);
	$this->add_control(
		'ec_description_hcolor',
		[
			'label' => esc_html__( 'Color', 'zeventra' ),
			'type' => Controls_Manager::COLOR,
			'default' => '',
			'selectors' => [
				'{{WRAPPER}} .zozo-taxonomy-inner:hover .taxnomy-description, {{WRAPPER}} .zozo-taxonomy-inner:hover .taxnomy-description p, {{WRAPPER}} .taxnomy-description:hover, {{WRAPPER}} .taxnomy-description:hover p' => 'color: {{VALUE}};',
			],
		]
	);
	$this->end_controls_tab();
	$this->end_controls_tabs();
	$this->add_responsive_control(
		'ec_description_margin',
		[
			'label' => esc_html__( 'Margin', 'zeventra' ),
			'type' => Controls_Manager::DIMENSIONS,
			'size_units' => [ 'px', '%', 'em', 'rem' ],
			'selectors' => [
				'{{WRAPPER}} .taxnomy-description' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
			],
			'separator' => 'before',
		]
	);
	$this->add_responsive_control(
		'ec_description_padding',
		[
			'label' => esc_html__( 'Padding', 'zeventra' ),
			'type' => Controls_Manager::DIMENSIONS,
			'size_units' => [ 'px', '%', 'em', 'rem' ],
			'selectors' => [
				'{{WRAPPER}} .taxnomy-description' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
			],
			'separator' => 'before',
		]
	);
	$this->add_responsive_control(
		'ec_description_spacing',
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
				'{{WRAPPER}} .taxnomy-description' => 'margin-bottom: {{SIZE}}{{UNIT}};',
				'(mobile){{WRAPPER}} .taxnomy-description' => 'margin-bottom: {{SIZE}}{{UNIT}};',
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
			'size_units' => [ 'px', '%', 'em', 'rem' ],
			'selectors' => [
				'{{WRAPPER}} .post-thumb' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
			]
		]
	);
	$this->add_responsive_control(
		'ec_img_margin',
		[
			'label' => esc_html__( 'Margin', 'zeventra' ),
			'type' => Controls_Manager::DIMENSIONS,
			'size_units' => [ 'px', '%', 'em', 'rem' ],
			'selectors' => [
				'{{WRAPPER}} .zozo-taxonomy-inner .post-thumb' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
			],
			'separator' => 'before',
		]
	);
	$this->add_control(
		'ec_img_border_radius',
		[
			'label' => esc_html__( 'Border Radius', 'zeventra' ),
			'type' => Controls_Manager::DIMENSIONS,
			'size_units' => [ 'px', '%', 'em', 'rem' ],
			'selectors' => [
				'{{WRAPPER}} .post-thumb, {{WRAPPER}} .post-thumb > a > img' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				'{{WRAPPER}} .post-thumb img, {{WRAPPER}} .post-thumb > a > img' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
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
	\Zeventra\Elementor\Controls\Widget_Styles::register_button_icon_size( $this, 'button_icon_size', array( '.ec-read-more' ) );
	$this->add_group_control(
		Group_Control_Typography::get_type(),
		[
			'name' 			=> 'button_typography',
			'selector' 		=> '{{WRAPPER}} .ec-read-more a, {{WRAPPER}} .ec-read-more .eb-readmore-btn, {{WRAPPER}} .ec-read-more .eb-btn-text'
		]
	);
	$this->add_responsive_control(
		'ec_button_text_padding',
		[
			'label' => esc_html__( 'Padding', 'zeventra' ),
			'type' => Controls_Manager::DIMENSIONS,
			'size_units' => [ 'px', '%', 'em', 'rem' ],
			'default' => [
				'top'	 => '10',
				'left'	 => '20',
				'bottom' => '10',
				'right'  => '20',
				'unit'	 => 'px'
			],
			'selectors' => [
				'{{WRAPPER}} .ec-read-more a, {{WRAPPER}} .ec-read-more .eb-readmore-btn' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}; display: inline-block;',
			],
			'separator' => 'before',
		]
	);
	$this->add_responsive_control(
		'ec_button_margin',
		[
			'label' => esc_html__( 'Margin', 'zeventra' ),
			'type' => Controls_Manager::DIMENSIONS,
			'size_units' => [ 'px', '%', 'em', 'rem' ],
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
				'{{WRAPPER}} .ec-read-more a, {{WRAPPER}} .ec-read-more .eb-readmore-btn, {{WRAPPER}} .ec-read-more .eb-btn-text' => 'fill: {{VALUE}}; color: {{VALUE}};',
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
				'{{WRAPPER}} .ec-read-more a, {{WRAPPER}} .ec-read-more .eb-readmore-btn' => 'background-color: {{VALUE}};',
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
				'{{WRAPPER}} .ec-read-more a:hover, {{WRAPPER}} .ec-read-more a:focus, {{WRAPPER}} .ec-read-more .eb-readmore-btn:hover, {{WRAPPER}} .ec-read-more .eb-readmore-btn:focus, {{WRAPPER}} .ec-read-more a:hover .eb-btn-text, {{WRAPPER}} .ec-read-more a:focus .eb-btn-text' => 'color: {{VALUE}};',
			],
		]
	);
	$this->add_control(
		'ec_button_background_hover_color',
		[
			'label' => esc_html__( 'Background Color', 'zeventra' ),
			'type' => Controls_Manager::COLOR,
			'selectors' => [
				'{{WRAPPER}} .ec-read-more a:hover, {{WRAPPER}} .ec-read-more a:focus, {{WRAPPER}} .ec-read-more .eb-readmore-btn:hover, {{WRAPPER}} .ec-read-more .eb-readmore-btn:focus' => 'background-color: {{VALUE}};',
			],
		]
	);
	$this->end_controls_tab();
	$this->end_controls_tabs();
	$this->add_group_control(
		Group_Control_Border::get_type(),
		[
			'name' => 'border',
			'selector' => '{{WRAPPER}} .ec-read-more a, {{WRAPPER}} .ec-read-more .eb-readmore-btn',
			'separator' => 'before',
		]
	);
	$this->add_control(
		'ec_button_border_radius',
		[
			'label' => esc_html__( 'Border Radius', 'zeventra' ),
			'type' => Controls_Manager::DIMENSIONS,
			'size_units' => [ 'px', '%', 'em', 'rem' ],
			'selectors' => [
				'{{WRAPPER}} .ec-read-more a, {{WRAPPER}} .ec-read-more .eb-readmore-btn' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
			],
		]
	);
	$this->add_group_control(
		Group_Control_Box_Shadow::get_type(),
		[
			'name' => 'button_box_shadow',
			'selector' => '{{WRAPPER}} .ec-read-more a, {{WRAPPER}} .ec-read-more .eb-readmore-btn',
		]
	);
	$this->end_controls_section();
	// Pagination Wrapper Style
	$this->start_controls_section(
		'pagination_wrapper_style',
		[
			'label' => esc_html__( 'Pagination Wrapper', 'zeventra' ),
			'tab'   => Controls_Manager::TAB_STYLE,
		]
	);
	$this->add_responsive_control(
		'ec_pagination_wrapper_alignment',
		[
			'label'     => esc_html__( 'Alignment', 'zeventra' ),
			'type'      => Controls_Manager::CHOOSE,
			'options'   => [
				'flex-start' => [
					'title' => esc_html__( 'Left', 'zeventra' ),
					'icon'  => 'eicon-h-align-left',
				],
				'center' => [
					'title' => esc_html__( 'Center', 'zeventra' ),
					'icon'  => 'eicon-h-align-center',
				],
				'flex-end' => [
					'title' => esc_html__( 'Right', 'zeventra' ),
					'icon'  => 'eicon-h-align-right',
				],
			],
			'selectors' => [
				'{{WRAPPER}} .zozo-event-pagination-wrapper' => 'justify-content: {{VALUE}};',
			],
			'default' => 'center',
		]
	);
	$this->add_responsive_control(
		'ec_pagination_wrapper_margin',
		[
			'label'      => esc_html__( 'Margin', 'zeventra' ),
			'type'       => Controls_Manager::DIMENSIONS,
			'size_units' => [ 'px', '%', 'em', 'rem' ],
			'selectors'  => [
				'{{WRAPPER}} .zozo-event-pagination-wrapper' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
			],
		]
	);
	$this->add_responsive_control(
		'ec_pagination_wrapper_padding',
		[
			'label'      => esc_html__( 'Padding', 'zeventra' ),
			'type'       => Controls_Manager::DIMENSIONS,
			'size_units' => [ 'px', '%', 'em', 'rem' ],
			'selectors'  => [
				'{{WRAPPER}} .zozo-event-pagination-wrapper' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
			],
		]
	);
	$this->end_controls_section();
	// Pagination Style
	$this->start_controls_section(
		'pagination_button_style',
		[
			'label' => esc_html__( 'Pagination Buttons', 'zeventra' ),
			'tab'   => Controls_Manager::TAB_STYLE,
		]
	);
	$this->add_group_control(
		Group_Control_Typography::get_type(),
		[
			'name'     => 'pagination_button_typography',
			'selector' => '{{WRAPPER}} .zozo-event-pagination',
		]
	);
	$this->add_responsive_control(
		'ec_pagination_wrapper_gap',
		[
			'label'      => esc_html__( 'Gap Between Buttons', 'zeventra' ),
			'type'       => Controls_Manager::SLIDER,
			'range'      => [
				'px' => [ 'min' => 0, 'max' => 50 ],
			],
			'selectors'  => [
				'{{WRAPPER}} .zozo-event-pagination' => 'gap: {{SIZE}}{{UNIT}};',
			],
		]
	);
	$this->add_responsive_control(
		'ec_pagination_button_padding',
		[
			'label'      => esc_html__( 'Padding', 'zeventra' ),
			'type'       => Controls_Manager::DIMENSIONS,
			'size_units' => [ 'px', '%', 'em', 'rem' ],
			'selectors'  => [
				'{{WRAPPER}} .zozo-event-pagination a, {{WRAPPER}} .zozo-event-pagination li.active span' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
			],
		]
	);
	$this->add_responsive_control(
		'ec_pagination_button_margin',
		[
			'label'      => esc_html__( 'Margin', 'zeventra' ),
			'type'       => Controls_Manager::DIMENSIONS,
			'size_units' => [ 'px', '%', 'em', 'rem' ],
			'selectors'  => [
				'{{WRAPPER}} .zozo-event-pagination a, {{WRAPPER}} .zozo-event-pagination li.active span' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
			],
		]
	);
	$this->add_control(
		'ec_pagination_button_border_radius',
		[
			'label'      => esc_html__( 'Border Radius', 'zeventra' ),
			'type'       => Controls_Manager::SLIDER,
			'selectors'  => [
				'{{WRAPPER}} .zozo-event-pagination a' => 'border-radius: {{SIZE}}{{UNIT}};',
				'{{WRAPPER}} .zozo-event-pagination li.active' => 'border-radius: {{SIZE}}{{UNIT}};',
				'{{WRAPPER}} .zozo-event-pagination .active' => 'border-radius: {{SIZE}}{{UNIT}};',
			],
		]
	);
	$this->start_controls_tabs( 'pagination_button_tabs' );
	$this->start_controls_tab(
		'ec_pagination_button_normal',
		[
			'label' => esc_html__( 'Normal', 'zeventra' ),
		]
	);
	$this->add_control(
		'ec_pagination_button_color',
		[
			'label'     => esc_html__( 'Text Color', 'zeventra' ),
			'type'      => Controls_Manager::COLOR,
			'selectors' => [
				'{{WRAPPER}} .zozo-event-pagination a' => 'color: {{VALUE}};',
			],
		]
	);
	$this->add_control(
		'ec_pagination_button_bg',
		[
			'label'     => esc_html__( 'Background Color', 'zeventra' ),
			'type'      => Controls_Manager::COLOR,
			'selectors' => [
				'{{WRAPPER}} .zozo-event-pagination a' => 'background-color: {{VALUE}};',
			],
		]
	);
	$this->add_group_control(
		Group_Control_Border::get_type(),
		[
			'name'     => 'pagination_button_border',
			'selector' => '{{WRAPPER}} .zozo-event-pagination a',
		]
	);
	$this->end_controls_tab();
	$this->start_controls_tab(
		'pagination_button_hover',
		[
			'label' => esc_html__( 'Hover', 'zeventra' ),
		]
	);
	$this->add_control(
		'ec_pagination_button_hover_color',
		[
			'label'     => esc_html__( 'Text Color', 'zeventra' ),
			'type'      => Controls_Manager::COLOR,
			'selectors' => [
				'{{WRAPPER}} .zozo-event-pagination a:hover' => 'color: {{VALUE}};',
			],
		]
	);
	$this->add_control(
		'ec_pagination_button_hover_bg',
		[
			'label'     => esc_html__( 'Background Color', 'zeventra' ),
			'type'      => Controls_Manager::COLOR,
			'selectors' => [
				'{{WRAPPER}} .zozo-event-pagination a:hover' => 'background-color: {{VALUE}};',
			],
		]
	);
	$this->add_group_control(
		Group_Control_Border::get_type(),
		[
			'name'     => 'pagination_button_hover_border',
			'selector' => '{{WRAPPER}} .zozo-event-pagination a:hover',
		]
	);
	$this->end_controls_tab();
	$this->start_controls_tab(
		'ec_pagination_button_active',
		[
			'label' => esc_html__( 'Active', 'zeventra' ),
		]
	);
	$this->add_control(
		'ec_pagination_button_active_color',
		[
			'label'     => esc_html__( 'Text Color', 'zeventra' ),
			'type'      => Controls_Manager::COLOR,
			'selectors' => [
				'{{WRAPPER}} .zozo-event-pagination li.active span' => 'color: {{VALUE}};',
			],
		]
	);
	$this->add_control(
		'ec_pagination_button_active_bg',
		[
			'label'     => esc_html__( 'Background Color', 'zeventra' ),
			'type'      => Controls_Manager::COLOR,
			'selectors' => [
				'{{WRAPPER}} .zozo-event-pagination li.active' => 'background-color: {{VALUE}};',
			],
		]
	);
	$this->add_group_control(
		Group_Control_Border::get_type(),
		[
			'name'     => 'pagination_button_active_border',
			'selector' => '{{WRAPPER}} .zozo-event-pagination li.active span',
		]
	);
	$this->end_controls_tab();
	$this->end_controls_tabs();
	$this->end_controls_section();
    // Load More Button Section
	$this->start_controls_section(
		'load_more_button_section_style',
		[
			'label' => esc_html__( 'Load More Button', 'zeventra' ),
			'tab' => Controls_Manager::TAB_STYLE,
		]
	);
	$this->add_responsive_control(
		'ec_load_more_text_padding',
		[
			'label' => esc_html__( 'Padding', 'zeventra' ),
			'type' => Controls_Manager::DIMENSIONS,
			'size_units' => [ 'px', '%', 'em', 'rem' ],
			'default' => [
				'top'	 => '10',
				'left'	 => '20',
				'bottom' => '10',
				'right'  => '20',
				'unit'	 => 'px'
			],
			'selectors' => [
				'{{WRAPPER}} .zozo-load-type-button .zozo-event-loadmore-btn' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
			],
			'separator' => 'before',
		]
	);
	$this->add_responsive_control(
		'ec_load_more_margin',
		[
			'label' => esc_html__( 'Margin', 'zeventra' ),
			'type' => Controls_Manager::DIMENSIONS,
			'size_units' => [ 'px', '%', 'em', 'rem' ],
			'selectors' => [
				'{{WRAPPER}} .zozo-load-type-button .zozo-event-loadmore-btn' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
			],
		]
	);
	$this->start_controls_tabs( 'tabs_load_more_button_style' );		
	$this->start_controls_tab(
		'tab_load_more_button_normal',
		[
			'label' => esc_html__( 'Normal', 'zeventra' ),
		]
	);
	$this->add_control(
		'ec_load_more_text_color',
		[
			'label' => esc_html__( 'Text Color', 'zeventra' ),
			'type' => Controls_Manager::COLOR,
			'default' => '#ffffff',
			'selectors' => [
				'{{WRAPPER}} .zozo-load-type-button .zozo-event-loadmore-btn' => 'fill: {{VALUE}}; color: {{VALUE}};',
			],
		]
	);
	$this->add_control(
		'ec_load_more_background_color',
		[
			'label' => esc_html__( 'Background Color', 'zeventra' ),
			'type' => Controls_Manager::COLOR,
			'default' => '#333333',
			'selectors' => [
				'{{WRAPPER}} .zozo-load-type-button .zozo-event-loadmore-btn' => 'background-color: {{VALUE}};',
			],
		]
	);
	$this->end_controls_tab();
	$this->start_controls_tab(
		'tab_load_more_button_hover',
		[
			'label' => esc_html__( 'Hover', 'zeventra' ),
		]
	);
	$this->add_control(
		'ec_load_more_hover_color',
		[
			'label' => esc_html__( 'Text Color', 'zeventra' ),
			'type' => Controls_Manager::COLOR,
			'selectors' => [
				'{{WRAPPER}} .zozo-load-type-button .zozo-event-loadmore-btn:hover, {{WRAPPER}} .zozo-event-load-wrap .zozo-event-loadmore-btn:focus' => 'color: {{VALUE}};',
			],
		]
	);
	$this->add_control(
		'ec_load_more_background_hover_color',
		[
			'label' => esc_html__( 'Background Color', 'zeventra' ),
			'type' => Controls_Manager::COLOR,
			'selectors' => [
				'{{WRAPPER}} .zozo-load-type-button .zozo-event-loadmore-btn:hover, {{WRAPPER}} .zozo-event-load-wrap .zozo-event-loadmore-btn:focus' => 'background-color: {{VALUE}};',
			],
		]
	);
	$this->end_controls_tab();
	$this->end_controls_tabs();
	$this->add_group_control(
		Group_Control_Border::get_type(),
		[
			'name' => 'load_more_border',
			'selector' => '{{WRAPPER}} .zozo-load-type-button .zozo-event-loadmore-btn',
			'separator' => 'before',
		]
	);
	$this->add_control(
		'load_more_border_radius',
		[
			'label' => esc_html__( 'Border Radius', 'zeventra' ),
			'type' => Controls_Manager::DIMENSIONS,
			'size_units' => [ 'px', '%', 'em', 'rem' ],
			'selectors' => [
				'{{WRAPPER}} .zozo-load-type-button .zozo-event-loadmore-btn' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
			],
		]
	);
	$this->add_group_control(
		Group_Control_Box_Shadow::get_type(),
		[
			'name' => 'load_more_box_shadow',
			'selector' => '{{WRAPPER}} .zozo-load-type-button .zozo-event-loadmore-btn',
		]
	);
	$this->add_group_control(
		Group_Control_Typography::get_type(),
		[
			'name' 			=> 'load_more_typography',
			'selector' 		=> '{{WRAPPER}} .zozo-load-type-button .zozo-event-loadmore-btn'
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
		'ec_show_overlay_on_hover',
		[
			'label'			=> esc_html__( 'Display Overlay on Hover?', 'zeventra'),
			"description"	=> esc_html__( "Enable or Disable overlay how it need to be display on hover or default.", 'zeventra' ),
			"type" 			=> Controls_Manager::SWITCHER,
			"default" 		=> "yes",
		]
	);
	$this->add_responsive_control(
		'ec_overlay_padding',
		[
			'label' => esc_html__( 'Padding', 'zeventra' ),
			'type' => Controls_Manager::DIMENSIONS,
			'size_units' => [ 'px', '%', 'em', 'rem' ],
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
				'{{WRAPPER}} .zozo-taxonomy-inner .post-overlay-items' =>'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
			],
		]
	);
	$this->add_responsive_control(
		'ec_overlay_position',
		[
			'label' => esc_html__( 'Overlay Position', 'zeventra' ),
			'type' => Controls_Manager::DIMENSIONS,
			'size_units' => [ 'px', '%', 'em', 'rem' ],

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
	$this->add_control(
		'ec_overlay_bg_color',
		[
			'label' => esc_html__( 'Background', 'zeventra' ),
			'type' => Controls_Manager::COLOR,
			'default' => '#00000091',
			'selectors' => [
				'{{WRAPPER}} .zozo-taxonomy-inner .post-overlay-items' => 'background-color: {{VALUE}};',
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
					'min'  => 0,
					'max'  => 20,
					'step' => 0.1,
				],
			],
			'selectors' => [
				'{{WRAPPER}} .zozo-taxonomy-inner .post-overlay-items' => 'backdrop-filter: blur({{SIZE}}px);',
			],
		]
	);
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
	$this->add_control(
		'ec_overlay_icon_clr',
		[
			'label' => esc_html__( 'Color', 'zeventra' ),
			'type'  => Controls_Manager::COLOR,
			'selectors' => [
				'{{WRAPPER}} .zozo-taxonomy-inner .post-overlay-items .overlay-icon,
				{{WRAPPER}} .zozo-taxonomy-inner .post-overlay-items .overlay-icon span,
				{{WRAPPER}} .zozo-taxonomy-inner .post-overlay-items .overlay-location,
				{{WRAPPER}} .zozo-taxonomy-inner .post-overlay-items a,
				{{WRAPPER}} .zozo-taxonomy-inner .post-overlay-items .overlay-date'
				=> 'color: {{VALUE}} !important;',
			],
		]
	);

	$this->add_control(
		'ec_overlay_bg_clr',
		[
			'label' => esc_html__( 'Background Color', 'zeventra' ),
			'type'  => Controls_Manager::COLOR,
			'selectors' => [
				'{{WRAPPER}} .zozo-taxonomy-inner .post-overlay-items .overlay-icon'
				=> 'background-color: {{VALUE}} !important;',
			],
		]
	);

	$this->add_control(
		'ec_overlay_icon_hr_clr',
		[
			'label' => esc_html__( 'Hover Color', 'zeventra' ),
			'type'  => Controls_Manager::COLOR,
			'selectors' => [
				'{{WRAPPER}} .zozo-taxonomy-inner .post-overlay-items .overlay-icon:hover,
				{{WRAPPER}} .zozo-taxonomy-inner .post-overlay-items .overlay-icon:hover span,
				{{WRAPPER}} .zozo-taxonomy-inner .post-overlay-items .overlay-location:hover,
				{{WRAPPER}} .zozo-taxonomy-inner .post-overlay-items a:hover'
				=> 'color: {{VALUE}} !important;',
			],
		]
	);

	$this->add_control(
		'ec_overlay_icon_hr_bgclr',
		[
			'label' => esc_html__( 'Hover Background Color', 'zeventra' ),
			'type'  => Controls_Manager::COLOR,
			'selectors' => [
				'{{WRAPPER}} .zozo-taxonomy-inner .post-overlay-items .overlay-icon:hover'
				=> 'background-color: {{VALUE}} !important;',
			],
		]
	);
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
			'size_units' => [ 'px', '%', 'em', 'rem' ],
			'selectors' => [
				'{{WRAPPER}} .zozo-taxonomy-inner .post-overlay-items .overlay-icon' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
			],
		]
	);
	$this->end_controls_section();

  }

protected function render() {

    $settings   = $this->get_settings_for_display();
    $widget_id  = $this->get_id();
    $taxonomy   = $settings['ec_taxonomy_type'] ?? 'zozo_event_category';

   // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Pagination parameter (read-only GET), no data mutation
	$paged = isset( $_GET['zozo_org_page'] )
		? absint( $_GET['zozo_org_page'] )
		: 1;
	// phpcs:enable WordPress.Security.NonceVerification.Recommended


    if ( get_query_var('paged') ) {
        $paged = get_query_var('paged');
    } elseif ( get_query_var('page') ) {
        $paged = get_query_var('page');
    }

    $terms_per_page = ! empty($settings['ec_items_per_page']) ? absint($settings['ec_items_per_page']) : 6;
    $offset         = ($paged - 1) * $terms_per_page;

    /* QUERY TERMS */
    $terms_args = [
        'taxonomy'   => $taxonomy,
        'hide_empty' => false,
        'number'     => $terms_per_page,
        'offset'     => $offset,
        'orderby'    => 'name',
        'order'      => strtoupper($settings['ec_order'] ?? 'DESC'),
    ];

    if ( ! empty($settings['ec_include_terms']) ) {
        $terms_args['include'] = array_map('intval', (array) $settings['ec_include_terms']);
    }

    if ( ! empty($settings['ec_exclude_terms']) ) {
		// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- User-selected exclusions; small controlled dataset
        $terms_args['exclude'] = array_map('intval', (array) $settings['ec_exclude_terms']);
    }

    $terms_query = new \WP_Term_Query($terms_args);
    $terms       = $terms_query->get_terms();

    if ( empty($terms) || is_wp_error($terms) ) {
        echo '<p>No terms found.</p>';
        return;
    }

    /* LAYOUT */
    $col_width      = ! empty($settings['ec_event_cols']) ? absint($settings['ec_event_cols']) : 6;
    $col_class      = sprintf('col-lg-%1$d col-md-6 col-sm-12', $col_width);
    $layout         = $settings['ec_layout'] ?? 'default';
    $allowed_layouts = ['default','classic','modern','classic-pro'];
    if ( ! in_array($layout, $allowed_layouts, true) ) { $layout = 'default'; }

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

    $readmore_text  = ! empty($settings['readmore_text']) ? $settings['readmore_text'] : '';
    $readmore_link  = $settings['readmore_link']['url'] ?? '';
    $readmore_target   = ! empty($settings['readmore_link']['is_external']) ? ' target="_blank"' : '';
    $readmore_nofollow = ! empty($settings['readmore_link']['nofollow']) ? ' rel="nofollow"' : '';
    $view_type      = $settings['ec_layout_change'] ?? 'grid';
    $load_more_type = $settings['ec_load_more_type'] ?? 'none';

	$extra_class = ! empty( $settings['extra_class'] )
    ? sanitize_html_class( $settings['extra_class'] )
    : '';

	$overlay_anim_enable = ( $settings['ec_overlay_animation_enable'] ?? 'yes' ) === 'yes';

	$overlay_anim_type = $settings['ec_overlay_animation_type'] ?? 'shine-sweep';

	$overlay_speed = ! empty($settings['ec_overlay_animation_speed'])
		? (int) $settings['ec_overlay_animation_speed']
		: 700;


    /* OVERLAY ENABLE CHECK */
    $is_overlay = true;
    switch ($taxonomy) {
        case 'zozo_event_category':
            $is_overlay = ($settings['ec_show_overlay_on_hover'] ?? 'yes') === 'yes';
            break;
        case 'zozo_event_tag':
            $is_overlay = ($settings['ec_show_overlay_on_hover'] ?? 'yes') === 'yes';
            break;
        case 'zozo_event_label':
            $is_overlay = ($settings['ec_show_overlay_on_hover'] ?? 'yes') === 'yes';
            break;
    }

    /* NORMALIZE MAIN DRAG & DROP ITEMS */
    $map = [
		'zozo_event_category' => 'ec_category_items',
		'zozo_event_tag'      => 'ec_tag_items',
		'zozo_event_label'    => 'ec_label_items',
	];

	$content_items_key = isset($map[$taxonomy]) ? $map[$taxonomy] : '';


    $enabled_items = [];
    if ( ! empty($settings[$content_items_key]) ) {
        $decoded = is_string($settings[$content_items_key])
            ? json_decode($settings[$content_items_key], true)
            : $settings[$content_items_key];
        if ( is_array($decoded) && ! empty($decoded['Enabled']) ) {
            $enabled_items = array_change_key_case($decoded['Enabled'], CASE_LOWER);
        }
    }

    /* fallback main items */
    if ( empty($enabled_items) ) {
        $enabled_items = [
            'category_thum'        => 'Category Image',
            'category_name'        => 'Category Name',
        ];
    }

    /* NORMALIZE OVERLAY ITEMS */
    $overlay_map = [
		'zozo_event_category' => 'ec_category_overlay_items',
		'zozo_event_tag'      => 'ec_tag_overlay_items',
		'zozo_event_label'    => 'ec_label_overlay_items',
	];

	$overlay_items_key = isset($overlay_map[$taxonomy]) ? $overlay_map[$taxonomy] : '';


    $enabled_overlay_items = [];
    if ( $is_overlay && ! empty($settings[$overlay_items_key]) ) {
        $decoded_overlay = is_string($settings[$overlay_items_key])
            ? json_decode($settings[$overlay_items_key], true)
            : $settings[$overlay_items_key];

        if ( is_array($decoded_overlay) && ! empty($decoded_overlay['enabled']) ) {
            $enabled_overlay_items = array_change_key_case($decoded_overlay['enabled'], CASE_LOWER);
        }
    }

    /* fallback overlay items */
    if ( $is_overlay && empty($enabled_overlay_items) ) {
		$overlay_defaults = [
			'zozo_event_category' => ['icons' => 'Icon'],
			'zozo_event_tag'      => ['icons' => 'Icon'],
			'zozo_event_label'    => ['icons' => 'Icon'],
		];

		$enabled_overlay_items = isset($overlay_defaults[$taxonomy]) ? $overlay_defaults[$taxonomy] : [];
	}


    /* META MAP */
    $meta_map = [
        'zozo_event_category' => ['image'=>'term_image_id','icon'=>'term_icon'],
        'zozo_event_tag'      => ['image'=>'term_image_id','icon'=>'term_icon'],
        'zozo_event_label'    => ['image'=>'term_image_id','icon'=>'term_icon'],
    ];

    echo '<div class="zozo-taxonomy-wrapper zozo-view-' . esc_attr($view_type) . ' layout-' . esc_attr($layout) . ' variation-' . esc_attr($variation) . '" data-widget-id="' . esc_attr($widget_id) . ' ' .esc_attr( $extra_class ) . '">';

    /* OPEN GRID OR LIST */
    if ( $view_type === 'list' ) {
        echo '<div class="zozo-taxonomy-list" data-infinite-scroll-container>';
    } else {
        echo '<div class="row zozo-taxonomy-grid" data-infinite-scroll-container>';
    }

    foreach ($terms as $term) {

        /* TERM META */
        $image_id = get_term_meta($term->term_id, $meta_map[$taxonomy]['image'], true);
        $term_icon = get_term_meta($term->term_id, $meta_map[$taxonomy]['icon'], true);

        if ( $view_type === 'list' ) {

            echo '<div class="zozo-taxonomy-item zozo-taxonomy-list-item">';
            echo '<div class="zozo-taxonomy-inner taxonomy-list-layout ' . esc_attr($overlay_hover) . '">';
            
			echo '<div class="event-media">';
            /* THUMBNAIL */
            foreach ($enabled_items as $element => $label) {
                switch ($element) {
                    case 'category_thum':
                    case 'tag_thum':
                    case 'label_thum':
                        if ( $image_id ) {

							echo '<div class="post-thumb '
								. esc_attr( $overlay_anim_enable ? 'eb-overlay-anim eb-' . $overlay_anim_type : '' ) . '" 
								style="--eb-overlay-speed:' . esc_attr( $overlay_speed ) . 'ms;">';

							echo '<div class="eb-overlay-animation-layer"></div>';

							echo '<a href="' . esc_url( get_term_link( $term ) ) . '">';

							if ( function_exists( 'zozo_eb_get_widget_image_html' ) ) {

								echo wp_kses(
									zozo_eb_get_widget_image_html(
										$image_id,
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
										$image_id
									),
									Helper::get_allowed_tags()
								);

							}

							echo '</a>';

                            if ($is_overlay) {
								echo '<div class="post-overlay-items overlay-bg-only"></div>';
                                echo '<div class="post-overlay-items">';
                                foreach ($enabled_overlay_items as $item => $label) {
                                    switch ($item) {
                                        case 'icons':
                                            $eb_popup_img = $image_id ? wp_get_attachment_image_url( $image_id, 'full' ) : '';

                                            if ( $eb_popup_img ) {
                                                echo '<a href="' . esc_url( $eb_popup_img ) . '" class="overlay-icon overlay-link post-magnific image-gallery-link">';
                                                echo '<span class="icon-plus">+</span>';
                                                echo '</a>';
                                            } else {
                                                echo '<a href="' . esc_url( get_term_link( $term ) ) . '" class="overlay-icon overlay-link">';
                                                echo '<span class="icon-plus">+</span>';
                                                echo '</a>';
                                            }
                                            break;
                                        case 'category_name':
                                        case 'tag_name':
                                        case 'label_name':
                                            echo '<a href="' . esc_url(get_term_link($term)) . '">' . esc_html($term->name) . '</a>';
                                            break;
										case 'category_description':
										case 'tag_description':
										case 'label_description':

											if ( ! empty( $term->description ) ) {

												$desc_length = ! empty( $settings['ec_description_length'] )
													? absint( $settings['ec_description_length'] )
													: 15;

												$trimmed_desc = wp_trim_words(
													wp_strip_all_tags( $term->description ),
													$desc_length
												);

												echo '<div class="taxnomy-description">';
												echo wp_kses_post( wpautop( $trimmed_desc ) );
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
                                echo '</div>';
                            }

                            echo '</div>'; // post-thumb
                        }
                        break;
				}
			}
			echo '</div>';		

            /* CONTENT */
            echo '<div class="taxonomy-content">';
            foreach ($enabled_items as $element => $label) {
                switch ($element) {
                    case 'top-meta':
                        echo wp_kses( zozo_eb_render_meta( $settings['top_meta'] ?? '', 'top', 'taxonomy', $term, $settings ), Helper::get_allowed_tags() );
                        break;

                    case 'bottom-meta':
                        echo wp_kses( zozo_eb_render_meta( $settings['bottom_meta'] ?? '', 'bottom', 'taxonomy', $term, $settings ), Helper::get_allowed_tags() );
                        break;

                    case 'category_name':
                    case 'tag_name':
                    case 'label_name':
                        echo '<h3 class="taxonomy-name"><a href="' . esc_url(get_term_link($term)) . '">' . esc_html($term->name) . '</a></h3>';
                        break;
                    case 'category_description':
					case 'tag_description':
					case 'label_description':

						if ( ! empty( $term->description ) ) {

							$desc_length = ! empty( $settings['ec_description_length'] )
								? absint( $settings['ec_description_length'] )
								: 15;

							$trimmed_desc = wp_trim_words(
								wp_strip_all_tags( $term->description ),
								$desc_length
							);

							echo '<div class="taxnomy-description">';
							echo wp_kses_post( wpautop( $trimmed_desc ) );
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
            echo '</div>'; // taxonomy-content

            echo '</div>'; // inner
            echo '</div>'; // item

        } else {

            /* GRID VIEW */
            echo '<div class="zozo-taxonomy-item ' . esc_attr($col_class) . '">';
            echo '<div class="zozo-taxonomy-inner ' . esc_attr($overlay_hover) . '">';

            foreach ($enabled_items as $element => $label) {
                switch ($element) {
                    case 'top-meta':
                        echo wp_kses( zozo_eb_render_meta( $settings['top_meta'] ?? '', 'top', 'taxonomy', $term, $settings ), Helper::get_allowed_tags() );
                        break;

                    case 'bottom-meta':
                        echo wp_kses( zozo_eb_render_meta( $settings['bottom_meta'] ?? '', 'bottom', 'taxonomy', $term, $settings ), Helper::get_allowed_tags() );
                        break;

                    case 'category_thum':
                    case 'tag_thum':
                    case 'label_thum':
                        if ( $image_id ) {

							echo '<div class="post-thumb '
								. esc_attr( $overlay_anim_enable ? 'eb-overlay-anim eb-' . $overlay_anim_type : '' ) . '" 
								style="--eb-overlay-speed:' . esc_attr( $overlay_speed ) . 'ms;">';

							echo '<div class="eb-overlay-animation-layer"></div>';

							echo '<a href="' . esc_url( get_term_link( $term ) ) . '">';

							if ( function_exists( 'zozo_eb_get_widget_image_html' ) ) {

								echo wp_kses(
									zozo_eb_get_widget_image_html(
										$image_id,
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
										$image_id
									),
									Helper::get_allowed_tags()
								);

							}

							echo '</a>';

                            if ($is_overlay) {
								echo '<div class="post-overlay-items overlay-bg-only"></div>';
                                echo '<div class="post-overlay-items">';
                                foreach ($enabled_overlay_items as $item => $label) {
                                    switch ($item) {
                                        case 'icons':
											$eb_popup_img = $image_id ? wp_get_attachment_image_url( $image_id, 'full' ) : '';

											if ( $eb_popup_img ) {

												echo '<a href="' . esc_url( $eb_popup_img ) . '" 
														class="overlay-icon overlay-link post-magnific image-gallery-link">';

												echo '<span class="icon-plus">+</span>';

												echo '</a>';

											} else {

												echo '<a href="' . esc_url( get_term_link( $term ) ) . '" class="overlay-icon overlay-link">';
												echo '<span class="icon-plus">+</span>';
												echo '</a>';
											}

										break;
                                        case 'category_name':
                                        case 'tag_name':
                                        case 'label_name':
                                            echo '<a href="' . esc_url(get_term_link($term)) . '">' . esc_html($term->name) . '</a>';
                                            break;

										case 'category_description':
										case 'tag_description':
										case 'label_description':

											if ( ! empty( $term->description ) ) {

												$desc_length = ! empty( $settings['ec_description_length'] )
													? absint( $settings['ec_description_length'] )
													: 15;

												$trimmed_desc = wp_trim_words(
													wp_strip_all_tags( $term->description ),
													$desc_length
												);

												echo '<div class="taxnomy-description">';
												echo wp_kses_post( wpautop( $trimmed_desc ) );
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
                                echo '</div>';
                            }

                            echo '</div>'; // post-thumb
                        }
                        break;

                    case 'category_name':
                    case 'tag_name':
                    case 'label_name':
                        echo '<h3 class="taxonomy-name"><a href="' . esc_url(get_term_link($term)) . '">' . esc_html($term->name) . '</a></h3>';
                        break;

                    case 'category_description':
					case 'tag_description':
					case 'label_description':

						if ( ! empty( $term->description ) ) {

							$desc_length = ! empty( $settings['ec_description_length'] )
								? absint( $settings['ec_description_length'] )
								: 15;

							$trimmed_desc = wp_trim_words(
								wp_strip_all_tags( $term->description ),
								$desc_length
							);

							echo '<div class="taxnomy-description">';
							echo wp_kses_post( wpautop( $trimmed_desc ) );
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

            echo '</div>'; // inner
            echo '</div>'; // item

        }
    }

    /* CLOSE GRID OR LIST */
    echo '</div>';


    /* LOAD MORE / PAGINATION */
    $terms_args_count = $terms_args;
    unset($terms_args_count['number'], $terms_args_count['offset']);
    $terms_args_count['fields'] = 'count';
    $total_terms = wp_count_terms($terms_args_count);
    $max_num_pages = (int) ceil($total_terms / $terms_per_page);

    if ($load_more_type !== 'none' && $max_num_pages > 1) :

        if ($load_more_type === 'button' || $load_more_type === 'scroll') : ?>
            <div class="d-flex justify-content-center zozo-event-load-wrap zozo-load-type-<?php echo esc_attr( $load_more_type ); ?>">
				<button
					class="zozo-event-loadmore-btn <?php echo ($load_more_type === 'scroll') ? 'load-btn-scroll' : ''; ?>"
					type="button"
					data-page="1"
					data-max-pages="<?php echo esc_attr($max_num_pages); ?>"
				>
				<span class="zozo-btn-spinner" aria-hidden="true"></span>

					<?php if ( $load_more_type === 'scroll' ) : ?>
						<span class="loader-dots"><span></span><span></span><span></span></span>
					<?php else : ?>
						<span class="zozo-btn-text">
						<?php esc_html_e( 'Load More', 'zeventra' ); ?>
					    </span>
					<?php endif; ?>
				</button>
			</div>
            <div class="page-load-status" style="display:none;">
                <div class="zozo-loader-load infinite-scroll-request">
                    <span class="zozo-loader-item"></span>
                    <span class="zozo-loader-item"></span>
                    <span class="zozo-loader-item"></span>
                    <span class="zozo-loader-item"></span>
                </div>
                <p class="infinite-scroll-last"><?php esc_html_e('End of content', 'zeventra'); ?></p>
                <p class="infinite-scroll-error"><?php esc_html_e('No more terms to load', 'zeventra'); ?></p>
            </div>
        <?php
        endif;

        require_once ZEVENTRA_PLUGIN_DIR . 'inc/helper/all-tax-pagination.php';
        echo '<div class="zozo-event-pagination-holder" style="display:' . ($load_more_type === 'pagination' ? 'block' : 'none') . ';">';
        \Zeventra_All_Tax_Pagination::render($paged, $max_num_pages, $this->get_id());
        echo '</div>';

    endif; 
	echo '</div>';
    echo '</div>'; // main wrapper
}


}