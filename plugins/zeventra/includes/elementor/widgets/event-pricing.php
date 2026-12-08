<?php

namespace Zeventra\Elementor\Widgets;

if ( ! defined( 'ABSPATH' ) ) exit;

use Elementor\Widget_Base;
use Elementor\Controls_Manager;
use Elementor\Repeater;
use Elementor\Utils;
use Elementor\Group_Control_Typography;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Box_Shadow;
use Elementor\Group_Control_Image_Size;
use Elementor\Control_Media;
use Elementor\Group_Control_Background;
use \Elementor\Group_Control_Css_Filter;
use Elementor\Core\Kits\Documents\Tabs\Global_Colors;
use Elementor\Group_Control_Text_Shadow;
use Elementor\Icons_Manager;
use Zeventra\Helper;

class Event_Pricing extends Widget_Base {

    public function get_name() {
        return 'zozo_event_pricing';
    }

    public function get_title() {
        return __('Zeventra Pricing Table', 'zeventra');
    }

    public function get_icon() {
        return 'eicon-price-table zozo-ec-ele-icon';
    }

    public function get_categories() {
        return ['zozo-elements'];
    }

	protected function register_controls() {

		//Pricing Table Section
		$this->start_controls_section(
			"pt_section",
			[
				"label"	=> esc_html__( "Pricing Table", 'zeventra' ),
				"tab"	=> Controls_Manager::TAB_CONTENT,
				"description"	=> esc_html__( "General pricing table options.", 'zeventra' ),
			]
		);		
		$this->add_control(
			"pricing_items",
			[
				"label"				=> "Pricing Table Items",
				"description"		=> esc_html__( "This is settings for pricing table custom layout. here you can set your own layout. Drag and drop needed pricing items to Enabled part.", 'zeventra' ),
				"type"				=> "dragdrop",
				"ddvalues" 			=> [ 
					'Enabled' => array( 
						'title'		=> esc_html__( 'Title', 'zeventra' ),
						'price'		=> esc_html__( 'Price Info', 'zeventra' ),
						'features'	=> esc_html__( 'Features List', 'zeventra' ),
						'btn'		=> esc_html__( 'Button', 'zeventra' )			
					),
					'disabled' => array(
						'image'		=> esc_html__( 'Image', 'zeventra' ),
						'video'		=> esc_html__( 'Video', 'zeventra' ),
						'icon'		=> esc_html__( 'Icon', 'zeventra' ),
						'content'	=> esc_html__( 'Content', 'zeventra' )
					)
				]
			]
		);
		$this->add_control(
			"price_before",
			[
				"type"			=> Controls_Manager::TEXT,
				"label" 		=> esc_html__( "Price Before Text", 'zeventra' ),
				"description"	=> esc_html__( "This is before text field for price.", 'zeventra' ),
				"default"		=> esc_html__( "Free member", 'zeventra' )
			]
		);
		$this->add_control(
			"price",
			[
				"type"			=> Controls_Manager::TEXT,
				"label" 		=> esc_html__( "Price", 'zeventra' ),
				"description"	=> esc_html__( "This is field for price.", 'zeventra' ),
				"default"		=> "$100"
			]
		);
		$this->add_control(
			"price_after",
			[
				"type"			=> Controls_Manager::TEXT,
				"label" 		=> esc_html__( "Price After Text", 'zeventra' ),
				"description"	=> esc_html__( "This is after text field for price.", 'zeventra' ),
				"default"		=> esc_html__( "per year", 'zeventra' )
			]
		);
		
		$repeater = new Repeater();
		$repeater->add_control(
			"title",
			[
				"type"			=> Controls_Manager::TEXT,
				"label" 		=> esc_html__( "Pricing Feature", 'zeventra' ),
				"description"	=> esc_html__( "Pricing Features Name", 'zeventra' ),
				"default" 		=> esc_html__( "Feature", 'zeventra' )
			]
		);
		$repeater->add_control(
			"feature_icon",
			[
				"type"			=> Controls_Manager::ICONS,
				"label"			=> esc_html__( "Feature Icon", 'zeventra' ),
				"description"	=> esc_html__( "Add Features Icon", 'zeventra' ),
				"fa4compatibility" => "icon",
			]
		);
		$repeater->add_control(
			"feature_icon_align",
			[
				"label" => esc_html__( "Icon Position", 'zeventra' ),
				"type" => Controls_Manager::SELECT,
				"default" => "left",
				"options" => [
					"left" => esc_html__( "Before", 'zeventra' ),
					"right" => esc_html__( "After", 'zeventra' ),
				],
                "condition" => [
                    "feature_icon[value]!" => "",
                ],
			]
		);
		$repeater->add_control(
			"feature_active",
			[
				"type"			=> Controls_Manager::SWITCHER,
				"label" 		=> esc_html__( "Enable/Disable Feature", 'zeventra' ),
				"description"	=> esc_html__( "Enable the features that are available.", 'zeventra' ),
				"default" 		=> "yes",
				"separator"		=> "before"
			],
		);
		$this->add_control(
			"pricing_titles",
			[
				"label"			=> esc_html__( "Price Features List", 'zeventra' ),
				"description"	=> esc_html__( "This is options for price features list.", 'zeventra' ),
				"type"			=> Controls_Manager::REPEATER,
				"fields"		=> $repeater->get_controls(),
				"default"		=> [
					[
						"title" 		=> esc_html__( "Feature", 'zeventra' ),
						"feature_active" => "yes",
					]
				],
				"title_field"	=> "{{{ title }}}",
			]
		);
		$this->end_controls_section();
		
		//Layouts Section
		$this->start_controls_section(
			"layouts_section",
			[
				"label"			=> esc_html__( "Layouts", 'zeventra' ),
				"tab"			=> Controls_Manager::TAB_CONTENT,
				"description"	=> esc_html__( "Layouts options available here.", 'zeventra' ),
			]
		);
		$this->add_control(
			"pricing_layout",
			[
				"label"			=> esc_html__( "Pricing Table Layout", 'zeventra' ),
				"description"	=> esc_html__( "Here you can choose the pricing table layout.", 'zeventra' ),
				"type"			=> Controls_Manager::SELECT,
				"default"		=> "classic",
				"options"		=> [
					"default"	=> esc_html__( "Default", 'zeventra' ),
					"classic"	=> esc_html__( "Classic", 'zeventra' ),
					"modern"	=> esc_html__( "Modern", 'zeventra' )
				]
			]
		);
		$this->add_responsive_control(
			'alignment',
			[
				'label' => esc_html__( 'Alignment', 'zeventra' ),
				'type' => Controls_Manager::CHOOSE,
				'options' => [
					'left'    => [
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
					'justify' => [
						'title' => esc_html__( 'Justified', 'zeventra' ),
						'icon' => 'eicon-text-align-justify',
					],
				],
				'default' => 'center',
				'selectors' => [
					'{{WRAPPER}} .pricing-table-wrapper .pricing-inner-wrapper' => 'text-align: {{VALUE}};',
				],
			]
		);
		$this->end_controls_section();
		
		//Title Section
		$this->start_controls_section(
			"title_section",
			[
				"label"			=> esc_html__( "Title", 'zeventra' ),
				"tab"			=> Controls_Manager::TAB_CONTENT,
				"description"	=> esc_html__( "Title options available here.", 'zeventra' )
			]
		);
		$this->add_control(
			"title",
			[
				"type"			=> Controls_Manager::TEXT,
				"label" 		=> esc_html__( "Pricing Title", 'zeventra' ),
				"description"	=> esc_html__( "Input pricing table title here.", 'zeventra' ),
				"default" 		=>  esc_html__( "Pricing Title", 'zeventra' )
			]
		);		
		$this->add_control(
			"title_head",
			[
				"label"			=> esc_html__( "Title Heading Tag", 'zeventra' ),
				"type"			=> Controls_Manager::SELECT,
				"default"		=> "h5",
				"options"		=> [
					"h1"		=> esc_html__( "h1", 'zeventra' ),
					"h2"		=> esc_html__( "h2", 'zeventra' ),
					"h3"		=> esc_html__( "h3", 'zeventra' ),
					"h4"		=> esc_html__( "h4", 'zeventra' ),
					"h5"		=> esc_html__( "h5", 'zeventra' ),
					"h6"		=> esc_html__( "h6", 'zeventra' ),
					"p"			=> esc_html__( "p", 'zeventra' ),
					"span"		=> esc_html__( "span", 'zeventra' ),
					"div"		=> esc_html__( "div", 'zeventra' ),
					"i"			=> esc_html__( "i", 'zeventra' )
				]
			]
		);
		
		$this->add_control(
			"title_text_trans",
			[
				"label"			=> esc_html__( "Title Transform", 'zeventra' ),
				"type"			=> Controls_Manager::SELECT,
				"description"	=> esc_html__( "Set title text-transform property.", 'zeventra' ),
				"default"		=> "none",
				"options"		=> [
					"none"			=> esc_html__( "Default", 'zeventra' ),
					"capitalize"	=> esc_html__( "Capitalized", 'zeventra' ),
					"uppercase"		=> esc_html__( "Upper Case", 'zeventra' ),
					"lowercase"		=> esc_html__( "Lower Case", 'zeventra' )
				],
				'selectors' => [
					'{{WRAPPER}} .pricing-table-wrapper .pricing-title' => 'text-transform: {{VALUE}};'
				],
			]
		);
		$this->end_controls_section();		
		
		//Icon Section
		$this->start_controls_section(
			"icon_section",
			[
				"label"			=> esc_html__( "Icons", 'zeventra' ),
				"tab"			=> Controls_Manager::TAB_CONTENT,
				"description"	=> esc_html__( "Icons options available here.", 'zeventra' ),
			]
		);
		$this->add_control(
			'selected_icon',
			[
				'label' => esc_html__( 'Icon', 'zeventra' ),
				'type' => Controls_Manager::ICONS,
				'fa4compatibility' => 'icon',
				'default' => [
					'value' => 'ti-heart',
					'library' => 'themify',
				],
			]
		);
		$this->add_control(
			'icon_view',
			[
				'label' => esc_html__( 'View', 'zeventra' ),
				'type' => Controls_Manager::SELECT,
				'options' => [
					'default' => esc_html__( 'Default', 'zeventra' ),
					'stacked' => esc_html__( 'Stacked', 'zeventra' ),
					'framed' => esc_html__( 'Framed', 'zeventra' ),
				],
				'default' => 'default',
				'prefix_class' => 'eb-view-',
			]
		);
		$this->add_control(
			'icon_shape',
			[
				'label' => esc_html__( 'Shape', 'zeventra' ),
				'type' => Controls_Manager::SELECT,
				'options' => [
					'circle' => esc_html__( 'Circle', 'zeventra' ),
					'square' => esc_html__( 'Square', 'zeventra' ),
				],
				'default' => 'circle',
				'condition' => [
					'icon_view!' => 'default',
				],
				'prefix_class' => 'eb-shape-',
			]
		);
		$this->end_controls_section();
		
		// Image Section
		$this->start_controls_section(
			"image_section",
			[
				"label"			=> esc_html__( "Image", 'zeventra' ),
				"tab"			=> Controls_Manager::TAB_CONTENT,
				"description"	=> esc_html__( "Pricing image options available here.", 'zeventra' ),
			]
		);
		$this->add_control(
			"image",
			[
				"type" => Controls_Manager::MEDIA,
				"label" => esc_html__( "Image", 'zeventra' ),
				"description"	=> esc_html__( "Choose pricing image.", 'zeventra' ),
				"dynamic" => [
					"active" => true,
				],
				'default' => [
					'url' => Utils::get_placeholder_image_src(),
				],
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

		// Button
		$this->start_controls_section(
			"button_section",
			[
				"label"			=> esc_html__( "Button", 'zeventra' ),
				"tab"			=> Controls_Manager::TAB_CONTENT,
				"description"	=> esc_html__( "Button options available here.", 'zeventra' ),
			]
		);
		$this->add_control(
			'button_type',
			[
				'label' => esc_html__( 'Type', 'zeventra' ),
				'type' => Controls_Manager::SELECT,
				'options' => [
					'none' => esc_html__( 'Default', 'zeventra' ),
					'info' => esc_html__( 'Info', 'zeventra' ),
					'success' => esc_html__( 'Success', 'zeventra' ),
					'warning' => esc_html__( 'Warning', 'zeventra' ),
					'danger' => esc_html__( 'Danger', 'zeventra' ),
				],
				'default' => 'none',
			]
		);	
		$this->add_control(
			'button_text',
			[
				'label' => esc_html__( 'Text', 'zeventra' ),
				'type' => Controls_Manager::TEXT,
				'dynamic' => [
					'active' => true,
				],
				'default' => esc_html__( 'Click here', 'zeventra' ),
				'placeholder' => esc_html__( 'Click here', 'zeventra' ),
			]
		);
		$this->add_control(
			'button_link',
			[
				'label' => esc_html__( 'Link', 'zeventra' ),
				'type' => Controls_Manager::URL,
				'dynamic' => [
					'active' => true,
				],
				'placeholder' => esc_html__( 'https://your-link.com', 'zeventra' ),
				'default' => [
					'url' => '#',
				],
			]
		);
		$this->add_responsive_control(
			'button_align',
			[
				'label' => esc_html__( 'Alignment', 'zeventra' ),
				'type' => Controls_Manager::CHOOSE,
				'options' => [
					'left'    => [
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
					'justify' => [
						'title' => esc_html__( 'Justified', 'zeventra' ),
						'icon' => 'eicon-text-align-justify',
					],
				],
				'prefix_class' => 'eb-btn%s-align-',
				'default' => '',
			]
		);
		$this->add_control(
			'button_size',
			[
				'label' => esc_html__( 'Size', 'zeventra' ),
				'type' => Controls_Manager::SELECT,
				'default' => 'sm',
				'options' => [
			'xs' => __( 'Extra Small', 'zeventra' ),
			'sm' => __( 'Small', 'zeventra' ),
			'md' => __( 'Medium', 'zeventra' ),
			'lg' => __( 'Large', 'zeventra' ),
			'xl' => __( 'Extra Large', 'zeventra' ),
		],//self::get_button_sizes(),
				'style_transfer' => true,
			]
		);
		$this->add_control(
			'button_icon',
			[
				'label' => esc_html__( 'Icon', 'zeventra' ),
				'type' => Controls_Manager::ICONS,
				'fa4compatibility' => 'icon',
			]
		);
		$this->add_control(
			'button_icon_align',
			[
				'label' => esc_html__( 'Icon Position', 'zeventra' ),
				'type' => Controls_Manager::SELECT,
				'default' => 'left',
				'options' => [
					'left' => esc_html__( 'Before', 'zeventra' ),
					'right' => esc_html__( 'After', 'zeventra' ),
				],
				'condition' => [
					'button_icon[value]!' => '',
				],
			]
		);
		$this->add_control(
			'button_icon_indent',
			[
				'label' => esc_html__( 'Icon Spacing', 'zeventra' ),
				'type' => Controls_Manager::SLIDER,
				'range' => [
					'px' => [
						'max' => 50,
					],
				],
				'selectors' => [
					'{{WRAPPER}} .eb-button .eb-align-icon-right' => 'margin-left: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}} .eb-button .eb-align-icon-left' => 'margin-right: {{SIZE}}{{UNIT}};',
				],
			]
		);
		$this->add_control(
			'button_view',
			[
				'label' => esc_html__( 'View', 'zeventra' ),
				'type' => Controls_Manager::HIDDEN,
				'default' => 'traditional',
			]
		);
		$this->add_control(
			'button_css_id',
			[
				'label' => esc_html__( 'Button ID', 'zeventra' ),
				'type' => Controls_Manager::TEXT,
				'dynamic' => [
					'active' => true,
				],
				'default' => '',
				'title' => esc_html__( 'Add your custom id WITHOUT the Pound key. e.g: my-id', 'zeventra' ),
				'description' => esc_html__( 'Please make sure the ID is unique and not used elsewhere on the page this form is displayed. This field allows <code>A-z 0-9</code> & underscore chars without spaces.', 'zeventra' ),
				'separator' => 'before',

			]
		);
		$this->end_controls_section();	
		
		// Video Section
		$this->start_controls_section(
			"video_section",
			[
				"label"			=> esc_html__( "Video", 'zeventra' ),
				"tab"			=> Controls_Manager::TAB_CONTENT,
				"description"	=> esc_html__( "Pricing video options available here.", 'zeventra' ),
			]
		);
		$this->add_control(
			"pricing_video",
			[
				"type"			=> Controls_Manager::TEXT,
				"label" 		=> esc_html__( "Pricing Video", 'zeventra' ),
				"description"	=> esc_html__( "Choose pricing video. This url maybe youtube or vimeo video. Example https://www.youtube.com/embed/qAHRvrrfGC4", 'zeventra' ),
				"default"		=> ""
			]
		);
		$this->end_controls_section();
		
		// Content Section
		$this->start_controls_section(
			"content_section",
			[
				"label"			=> esc_html__( "Content", 'zeventra' ),
				"tab"			=> Controls_Manager::TAB_CONTENT,
				"description"	=> esc_html__( "Pricing content options available here.", 'zeventra' ),
			]
		);
		$this->add_control(
			"pricing_content",
			[
				"type"			=> Controls_Manager::TEXTAREA,
				"label"			=> esc_html__( "Pricing Content", 'zeventra' ),
				"description"	=> esc_html__( "This is option for pricing content.", 'zeventra' ),
				"default" 		=> ""
			]
		);
		$this->end_controls_section();
		
		//Ribbon Section
		$this->start_controls_section(
			"ribbon_section",
			[
				"label"			=> esc_html__( "Ribbon", 'zeventra' ),
				"tab"			=> Controls_Manager::TAB_CONTENT,
				"description"	=> esc_html__( "Ribbon options available here.", 'zeventra' ),
			]
		);
		$this->add_control(
			"ribbon_opt",
			[
				"label" 		=> esc_html__( "Ribbon Option", 'zeventra' ),
				"description"	=> esc_html__( "This is option for pricing table ribbon. If you enable this option, then it's showing ribbon settings i.e color, text, etc.", 'zeventra' ),
				"type" 			=> Controls_Manager::SWITCHER,
				"default" 		=> "no"
			]
		);
		$this->add_control(
			"ribbon_text",
			[
				"type"			=> Controls_Manager::TEXT,
				"label" 		=> esc_html__( "Ribbon Text", 'zeventra' ),
				"description"	=> esc_html__( "This is option for ribbon text field for price.", 'zeventra' ),
				"default"		=> "",
				"condition" 	=> [
					"ribbon_opt" 	=> "yes"
				]
			]
		);
		$this->add_control(
			"ribbon_position",
			[
				"type"			=> Controls_Manager::SELECT,
				"label"			=> esc_html__( "Choose Ribbon Position", 'zeventra' ),
				"description"	=> esc_html__( "Choose ribbon position for change pricing table ribbon layout.", 'zeventra' ),
				"default"		=> "top-left",
				"options"		=> [
					"top-left"		=> esc_html__( "Top Left", 'zeventra' ),
					"top-right"		=> esc_html__( "Top Right", 'zeventra' ),
					"bottom-left"	=> esc_html__( "Bottom Left", 'zeventra' ),
					"bottom-right"	=> esc_html__( "Bottom Right", 'zeventra' )
				],
				"condition" 	=> [
					"ribbon_opt" 	=> "yes"
				]
			]
		);
		$this->end_controls_section();
		
		// Style General Section
		$this->start_controls_section(
			'section_style_general',
			[
				'label' => __( 'General', 'zeventra' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			]
		);
		$this->add_responsive_control(
			'pricing_padding',
			[
				'label' => esc_html__( 'Padding', 'zeventra' ),
				'type' => Controls_Manager::DIMENSIONS,
				'selectors' => [
					'{{WRAPPER}} .pricing-table-wrapper .pricing-inner-wrapper' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				]
			]
		);
		$this->add_responsive_control(
			'pricing_margin',
			[
				'label' => esc_html__( 'Margin', 'zeventra' ),
				'type' => Controls_Manager::DIMENSIONS,
				'selectors' => [
					'{{WRAPPER}} .pricing-table-wrapper .pricing-inner-wrapper' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				]
			]
		);
		$this->start_controls_tabs( 'general_styles' );
			$this->start_controls_tab(
				'general_normal',
				[
					'label' => esc_html__( 'Normal', 'zeventra' ),
				]
			);
			$this->add_control(
				'font_color',
				[
					'label' => esc_html__( 'Font Color', 'zeventra' ),
					'type' => Controls_Manager::COLOR,
					'default' => '',
					'selectors' => [
						'{{WRAPPER}} .pricing-table-wrapper .pricing-inner-wrapper' => 'color: {{VALUE}};'
					]
				]
			);
			$this->add_control(
				'bg_color',
				[
					'label' => esc_html__( 'Background Color', 'zeventra' ),
					'type' => Controls_Manager::COLOR,
					'default' => '',
					'selectors' => [
						'{{WRAPPER}} .pricing-table-wrapper .pricing-inner-wrapper' => 'background-color: {{VALUE}};'
					]
				]
			);
			$this->add_group_control(
				Group_Control_Border::get_type(),
					[
						'name' => 'pricing_box_border',
						'label' => esc_html__( 'Border', 'zeventra' ),
						'selector' => '{{WRAPPER}} .pricing-table-wrapper .pricing-inner-wrapper'
					]
			);
			$this->add_responsive_control(
				'pricing_box_border_radius',
				[
					'label' => esc_html__( 'Border Radius', 'zeventra' ),
					'type' => Controls_Manager::DIMENSIONS,
					'size_units' => [ 'px' ],
					'selectors' => [
						'{{WRAPPER}} .pricing-table-wrapper .pricing-inner-wrapper' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
					],
					'condition' => [
						'pricing_box_border_border!' => '',
					],
				]
			);
			$this->add_control(
				"shadow_opt",
				[
					"label" 		=> esc_html__( "Box Shadow Enable", 'zeventra' ),
					"description"	=> esc_html__( "This is option for show box shadow on pricing box hover.", 'zeventra' ),
					"type" 			=> Controls_Manager::SWITCHER,
					"default" 		=> "no"
				]
			);
			$this->add_control(
				"pricing_box_shadow",
				[
					"label" 		=> esc_html__( "Box Shadow", 'zeventra' ),
					"description"	=> esc_html__( "This is option for show box shadow on pricing box hover.", 'zeventra' ),
					"type" 			=> Controls_Manager::BOX_SHADOW,
					'condition' => [
						'shadow_opt' => 'yes',
					],
					'selectors' => [
						'{{WRAPPER}} .pricing-table-wrapper .pricing-inner-wrapper' => 'box-shadow: {{HORIZONTAL}}px {{VERTICAL}}px {{BLUR}}px {{SPREAD}}px {{COLOR}} {{pricing_box_shadow_pos.VALUE}};',
					]
				]
			);
			$this->add_control(
				"pricing_box_shadow_pos",
				[
					'label' =>  esc_html__( "Box Shadow Position", 'zeventra' ),
					'type' => Controls_Manager::SELECT,
					'options' => [
						' ' => esc_html__( "Outline", 'zeventra' ),
						'inset' => esc_html__( "Inset", 'zeventra' ),
					],
					'condition' => [
						'shadow_opt' => 'yes',
					],
					'default' => ' ',
					'render_type' => 'ui',
				]
			);
			$this->end_controls_tab();
			$this->start_controls_tab(
				'general_hover',
				[
					'label' => esc_html__( 'Hover', 'zeventra' ),
				]
			);
			$this->add_control(
				'font_hcolor',
				[
					'label' => esc_html__( 'Font Color', 'zeventra' ),
					'type' => Controls_Manager::COLOR,
					'default' => '',
					'selectors' => [
						'{{WRAPPER}} .pricing-table-wrapper:hover .pricing-inner-wrapper' => 'color: {{VALUE}};'
					]
				]
			);
			$this->add_control(
				'bg_hcolor',
				[
					'label' => esc_html__( 'Background Color', 'zeventra' ),
					'type' => Controls_Manager::COLOR,
					'default' => '',
					'selectors' => [
						'{{WRAPPER}} .pricing-table-wrapper:hover .pricing-inner-wrapper' => 'background-color: {{VALUE}};'
					]
				]
			);
			$this->add_control(
				"shadow_hopt",
				[
					"label" 		=> esc_html__( "Box Shadow Enable", 'zeventra' ),
					"description"	=> esc_html__( "This is option for show box shadow on pricing box hover.", 'zeventra' ),
					"type" 			=> Controls_Manager::SWITCHER,
					"default" 		=> "no"
				]
			);
			$this->add_control(
				"pricing_hbox_shadow",
				[
					"label" 		=> esc_html__( "Hover Box Shadow", 'zeventra' ),
					"description"	=> esc_html__( "This is option for show box shadow on pricing box hover.", 'zeventra' ),
					"type" 			=> Controls_Manager::BOX_SHADOW,
					'condition' => [
						'shadow_hopt' => 'yes',
					],
					'selectors' => [
						'{{WRAPPER}} .pricing-table-wrapper:hover .pricing-inner-wrapper' => 'box-shadow: {{HORIZONTAL}}px {{VERTICAL}}px {{BLUR}}px {{SPREAD}}px {{COLOR}} {{pricing_hbox_shadow_pos.VALUE}};',
					]
				]
			);
			$this->add_control(
				"pricing_hbox_shadow_pos",
				[
					'label' =>  esc_html__( "Box Shadow Position", 'zeventra' ),
					'type' => Controls_Manager::SELECT,
					'options' => [
						' ' => esc_html__( "Outline", 'zeventra' ),
						'inset' => esc_html__( "Inset", 'zeventra' ),
					],
					'condition' => [
						'shadow_hopt' => 'yes',
					],
					'default' => ' ',
					'render_type' => 'ui',
				]
			);
			$this->end_controls_tab();	
		$this->end_controls_tabs();	
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			[
				'name' 			=> 'pricing_general_typography',
				'selector' 		=> '{{WRAPPER}} .pricing-table-wrapper'
			]
		);		
		$this->end_controls_section();		
		
		// Style Pricing Section		
		$this->start_controls_section(
			'section_style_pricing',
			[
				'label' => __( 'Pricing Header', 'zeventra' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			]
		);
		$this->start_controls_tabs( 'pricing_header_styles' );
		$this->start_controls_tab(
			'pricing_header_normal',
			[
				'label' => esc_html__( 'Normal', 'zeventra' ),
			]
		);
		$this->add_control(
			'pricing_header_color',
			[
				'label' => esc_html__( 'Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'default' => '',
				'selectors' => [
					'{{WRAPPER}} .pricing-table-wrapper .pricing-table-info' => 'color: {{VALUE}};'
				]
			]
		);
		$this->add_control(
			'pricing_header_bg_color',
			[
				'label' => esc_html__( 'Background Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'default' => '',
				'selectors' => [
					'{{WRAPPER}} .pricing-table-wrapper .pricing-table-info' => 'background-color: {{VALUE}};'
				]
			]
		);
		$this->end_controls_tab();

		$this->start_controls_tab(
			'pricing_header_hover',
			[
				'label' => esc_html__( 'Hover', 'zeventra' ),
			]
		);
		$this->add_control(
			'pricing_header_hcolor',
			[
				'label' => esc_html__( 'Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'default' => '',
				'selectors' => [
					'{{WRAPPER}} .pricing-table-wrapper:hover .pricing-table-info' => 'color: {{VALUE}};'
				]
			]
		);
		$this->add_control(
			'pricing_header_bg_hcolor',
			[
				'label' => esc_html__( 'Hover Background Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'default' => '',
				'selectors' => [
					'{{WRAPPER}} .pricing-table-wrapper:hover .pricing-table-info' => 'background-color: {{VALUE}};'
				],
			]
		);
		$this->end_controls_tab();
		$this->end_controls_tabs();	
		$this->add_responsive_control(
			'pricing_header_padding',
			[
				'label' => esc_html__( 'Padding', 'zeventra' ),
				'type' => Controls_Manager::DIMENSIONS,
				'selectors' => [
					'{{WRAPPER}} .pricing-table-wrapper .pricing-table-info' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				]
			]
		);
		$this->add_responsive_control(
			'pricing_header_margin',
			[
				'label' => esc_html__( 'Margin', 'zeventra' ),
				'type' => Controls_Manager::DIMENSIONS,
				'selectors' => [
					'{{WRAPPER}} .pricing-table-wrapper .pricing-table-info' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				]
			]
		);
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			[
				'label' => esc_html__( 'Header Typo', 'zeventra' ),
				'name' 			=> 'pricing_header_typography',
				'selector' 		=> '{{WRAPPER}} .pricing-table-wrapper .pricing-table-info'
			]
		);
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			[
				'label' => esc_html__( 'Price Typo', 'zeventra' ),
				'name' 			=> 'price_typography',
				'selector' 		=> '{{WRAPPER}} .pricing-table-wrapper .pricing-table-info .price-text > span'
			]
		);
		$this->add_responsive_control(
			'heading_spacing',
			[
				'label' => esc_html__( 'Spacing', 'zeventra' ),
				'type' => Controls_Manager::SLIDER,
				'default' => [
					'size' => 10,
				],
				'range' => [
					'px' => [
						'min' => 0,
						'max' => 100,
					],
				],
				'selectors' => [
					'{{WRAPPER}} .pricing-table-wrapper .pricing-table-info' => 'margin-bottom: {{SIZE}}{{UNIT}};',
					'(mobile){{WRAPPER}} .pricing-table-wrapper .pricing-table-info' => 'margin-bottom: {{SIZE}}{{UNIT}};',
				],
			]
		);
		$this->end_controls_section();
		
		// Style Features Section		
		$this->start_controls_section(
			'section_style_features',
			[
				'label' => __( 'Pricing Features', 'zeventra' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			]
		);
		$this->start_controls_tabs( 'pricing_features_styles' );
		$this->start_controls_tab(
			'pricing_feature_normal',
			[
				'label' => esc_html__( 'Normal', 'zeventra' ),
			]
		);
		$this->add_control(
			'features_list_color',
			[
				'label' => esc_html__( 'Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'default' => '',
				'selectors' => [
					'{{WRAPPER}} .pricing-table-wrapper .pricing-features-list' => 'color: {{VALUE}};'
				]
			]
		);
		$this->add_control(
			'features_list_bg',
			[
				'label' => esc_html__( 'Background Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'default' => '',
				'selectors' => [
					'{{WRAPPER}} .pricing-table-wrapper .pricing-features-list' => 'background-color: {{VALUE}};'
				]
			]
		);
		$this->end_controls_tab();

		$this->start_controls_tab(
			'pricing_feature_hover',
			[
				'label' => esc_html__( 'Hover', 'zeventra' ),
			]
		);
		$this->add_control(
			'features_list_hcolor',
			[
				'label' => esc_html__( 'Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'default' => '',
				'selectors' => [
					'{{WRAPPER}} .pricing-table-wrapper:hover .pricing-features-list' => 'color: {{VALUE}};'
				]
			]
		);
		$this->add_control(
			'features_list_hbg',
			[
				'label' => esc_html__( 'Hover Background Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'default' => '',
				'selectors' => [
					'{{WRAPPER}} .pricing-table-wrapper:hover .pricing-features-list' => 'background-color: {{VALUE}};'
				],
			]
		);
		$this->end_controls_tab();
		$this->end_controls_tabs();	
		$this->add_responsive_control(
			'features_list_padding',
			[
				'label' => esc_html__( 'Padding', 'zeventra' ),
				'type' => Controls_Manager::DIMENSIONS,
				'selectors' => [
					'{{WRAPPER}} .pricing-table-wrapper .pricing-features-list' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				]
			]
		);
		$this->add_responsive_control(
			'features_list_margin',
			[
				'label' => esc_html__( 'Margin', 'zeventra' ),
				'type' => Controls_Manager::DIMENSIONS,
				'selectors' => [
					'{{WRAPPER}} .pricing-table-wrapper .pricing-features-list' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				]
			]
		);
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			[
				'name' 			=> 'features_list_typography',
				'selector' 		=> '{{WRAPPER}} .pricing-table-wrapper .pricing-features-list'
			]
		);
		$this->add_responsive_control(
			'list_spacing',
			[
				'label' => esc_html__( 'Spacing', 'zeventra' ),
				'type' => Controls_Manager::SLIDER,
				'default' => [
					'size' => 10,
				],
				'range' => [
					'px' => [
						'min' => 0,
						'max' => 100,
					],
				],
				'selectors' => [
					'{{WRAPPER}} .pricing-table-wrapper .pricing-features-list' => 'margin-bottom: {{SIZE}}{{UNIT}};',
					'(mobile){{WRAPPER}} .pricing-table-wrapper .pricing-features-list' => 'margin-bottom: {{SIZE}}{{UNIT}};',
				],
			]
		);
		$this->add_responsive_control(
			'single_list_padding',
			[
				'label' => esc_html__( 'Single Feature Padding', 'zeventra' ),
				'type' => Controls_Manager::DIMENSIONS,
				'selectors' => [
					'{{WRAPPER}} .pricing-table-wrapper .pricing-features-list li' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				]
			]
		);
		$this->add_responsive_control(
			'feature_icon_spacing',
			[
				'label' => esc_html__( 'Icon Spacing', 'zeventra' ),
				'type' => Controls_Manager::SLIDER,
				'size_units' => [ 'px', '%', 'rem', 'em' ],
				'selectors' => [
					'{{WRAPPER}} .pricing-features-list li.feature-icon-left .feature-icon'  => 'margin-right: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}} .pricing-features-list li.feature-icon-right .feature-icon' => 'margin-left: {{SIZE}}{{UNIT}};',
				],
			]
		);
		$this->add_control(
			'feature_icon_color',
			[
				'label' => esc_html__( 'Icon Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .pricing-features-list .feature-icon i'   => 'color: {{VALUE}};',
					'{{WRAPPER}} .pricing-features-list .feature-icon svg' => 'fill: {{VALUE}};',
				],
			]
		);
		$this->end_controls_section();
		
		// Style Title Section
		$this->start_controls_section(
			'section_style_title',
			[
				'label' => __( 'Title', 'zeventra' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			]
		);
		$this->start_controls_tabs( 'title_colors' );
		$this->start_controls_tab(
			'title_colors_normal',
			[
				'label' => esc_html__( 'Normal', 'zeventra' ),
			]
		);
		$this->add_control(
			"title_color",
			[
				"type"			=> Controls_Manager::COLOR,
				"label"			=> esc_html__( "Title Color", 'zeventra' ),
				"description"	=> esc_html__( "Here you can put the font color.", 'zeventra' ),
				"default" 		=> "",
				'selectors' => [
					'{{WRAPPER}} .pricing-table-wrapper .pricing-title, {{WRAPPER}} .pricing-table-wrapper .pricing-title > a' => 'color: {{VALUE}};'
				],
			]
		);	
		$this->end_controls_tab();

		$this->start_controls_tab(
			'title_colors_hover',
			[
				'label' => esc_html__( 'Hover', 'zeventra' ),
			]
		);
		$this->add_control(
			"title_hcolor",
			[
				"type"			=> Controls_Manager::COLOR,
				"label"			=> esc_html__( "Title Hover Color", 'zeventra' ),
				"description"	=> esc_html__( "Here you can put the font color.", 'zeventra' ),
				"default" 		=> "",
				'selectors' => [
					'{{WRAPPER}} .pricing-table-wrapper:hover .pricing-title, {{WRAPPER}} .pricing-table-wrapper:hover .pricing-title > a' => 'color: {{VALUE}};'
				],
			]
		);
		$this->end_controls_tab();
		$this->end_controls_tabs();	
		$this->add_responsive_control(
			'title_margin',
			[
				'label' => esc_html__( 'Title Margin', 'zeventra' ),
				'type' => Controls_Manager::DIMENSIONS,
				'selectors' => [
					'{{WRAPPER}} .pricing-title' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				]
			]
		);
		$this->add_responsive_control(
			'title_spacing',
			[
				'label' => esc_html__( 'Title Spacing', 'zeventra' ),
				'type' => Controls_Manager::SLIDER,
				'default' => [
					'size' => 5,
				],
				'range' => [
					'px' => [
						'min' => 0,
						'max' => 100,
					],
				],
				'selectors' => [
					'{{WRAPPER}} .pricing-title' => 'margin-bottom: {{SIZE}}{{UNIT}};',
				]
			]
		);
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			[
				'name' 			=> 'pricing_title_typography',
				'selector' 		=> '{{WRAPPER}} .pricing-table-wrapper .pricing-title'
			]
		);	
		$this->end_controls_section();
		
		// Style Icon Section
		$this->start_controls_section(
			'section_style_icon',
			[
				'label' => esc_html__( 'Icon', 'zeventra' ),
				'tab' => Controls_Manager::TAB_STYLE,
			]
		);

		$this->start_controls_tabs( 'icon_colors' );

		$this->start_controls_tab(
			'icon_colors_normal',
			[
				'label' => esc_html__( 'Normal', 'zeventra' ),
			]
		);

		$this->add_control(
			'icon_primary_color',
			[
				'label' => esc_html__( 'Primary Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'global' => [
					'default' => Global_Colors::COLOR_PRIMARY,
				],
				'selectors' => [
					'{{WRAPPER}} .pricing-icon' => 'color: {{VALUE}};',
					'{{WRAPPER}} .pricing-icon svg' => 'fill: {{VALUE}};'
				]
			]
		);

		$this->add_control(
			'icon_secondary_color',
			[
				'label' => esc_html__( 'Secondary Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'global' => [
					'default' => Global_Colors::COLOR_SECONDARY,
				],
				'condition' => [
					'icon_view!' => 'default',
				],
				'selectors' => [
					'{{WRAPPER}}.eb-view-framed .pricing-icon' => 'background-color: {{VALUE}};',
					'{{WRAPPER}}.eb-view-stacked .pricing-icon' => 'background-color: {{VALUE}};'
				],
			]
		);
		$this->add_control(
			'icon_border_color',
			[
				'label' => esc_html__( 'Border Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'global' => [
					'default' => Global_Colors::COLOR_PRIMARY,
				],
				'condition' => [
					'icon_view' => 'framed',
				],
				'selectors' => [
					'{{WRAPPER}}.eb-view-framed .pricing-icon' => 'border-color: {{VALUE}};'
				],
			]
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'icon_colors_hover',
			[
				'label' => esc_html__( 'Hover', 'zeventra' ),
			]
		);

		$this->add_control(
			'icon_primary_hcolor',
			[
				'label' => esc_html__( 'Primary Hover Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'global' => [
					'default' => Global_Colors::COLOR_SECONDARY,
				],
				'selectors' => [
					'{{WRAPPER}}:hover .pricing-icon' => 'color: {{VALUE}};',
					'{{WRAPPER}}:hover .pricing-icon svg' => 'fill: {{VALUE}};'
				],
			]
		);

		$this->add_control(
			'icon_secondary_hcolor',
			[
				'label' => esc_html__( 'Secondary Hover Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'global' => [
					'default' => Global_Colors::COLOR_PRIMARY,
				],
				'condition' => [
					'icon_view!' => 'default',
				],
				'selectors' => [
					'{{WRAPPER}}.eb-view-framed:hover .pricing-icon' => 'background-color: {{VALUE}};',
					'{{WRAPPER}}.eb-view-stacked:hover .pricing-icon' => 'background-color: {{VALUE}};'
				],
			]
		);		
		$this->add_control(
			'icon_border_hcolor',
			[
				'label' => esc_html__( 'Border Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'global' => [
					'default' => Global_Colors::COLOR_SECONDARY,
				],
				'condition' => [
					'icon_view' => 'framed',
				],
				'selectors' => [
					'{{WRAPPER}}.eb-view-framed:hover .pricing-icon' => 'border-color: {{VALUE}};'
				],
			]
		);
		$this->end_controls_tab();

		$this->end_controls_tabs();
		
		$this->add_responsive_control(
			'icon_size',
			[
				'label' => esc_html__( 'Size', 'zeventra' ),
				'type' => Controls_Manager::SLIDER,
				'range' => [
					'px' => [
						'min' => 6,
						'max' => 100,
					],
				],
				'selectors' => [
					'{{WRAPPER}} .pricing-icon' => 'font-size: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}} .pricing-icon svg' => 'width: {{SIZE}}{{UNIT}};'
				],
				'separator' => 'before',
			]
		);

		$this->add_responsive_control(
			'icon_padding',
			[
				'label' => esc_html__( 'Padding', 'zeventra' ),
				'type' => Controls_Manager::SLIDER,
				'selectors' => [
					'{{WRAPPER}}.eb-view-stacked .pricing-icon' => 'padding: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}}.eb-view-framed .pricing-icon' => 'padding: {{SIZE}}{{UNIT}};'
				],
				'defailt' => [
					'unit' => 'px',
					'size' => 30,
				],
				'range' => [
					'px' => [
						'min' => 0,
						'max' => 50,
					],
				],
				'condition' => [
					'icon_view!' => 'default',
				],
			]
		);

		$this->add_responsive_control(
			'icon_rotate',
			[
				'label' => esc_html__( 'Rotate', 'zeventra' ),
				'type' => Controls_Manager::SLIDER,
				'size_units' => [ 'deg' ],
				'default' => [
					'size' => 0,
					'unit' => 'deg',
				],
				'tablet_default' => [
					'unit' => 'deg',
				],
				'mobile_default' => [
					'unit' => 'deg',
				],
				'selectors' => [
					'{{WRAPPER}} .pricing-icon i, {{WRAPPER}} .pricing-icon svg' => 'transform: rotate({{SIZE}}{{UNIT}});',
				],
			]
		);
		$this->add_responsive_control(
			'icon_spacing',
			[
				'label' => esc_html__( 'Spacing', 'zeventra' ),
				'type' => Controls_Manager::SLIDER,
				'default' => [
					'size' => 5,
				],
				'range' => [
					'px' => [
						'min' => 0,
						'max' => 100,
					],
				],
				'selectors' => [
					'{{WRAPPER}} .pricing-icon' => 'margin-bottom: {{SIZE}}{{UNIT}};',
					'(mobile){{WRAPPER}} .pricing-icon' => 'margin-bottom: {{SIZE}}{{UNIT}};',
				],
			]
		);

		$this->add_responsive_control(
			'icon_border_width',
			[
				'label' => esc_html__( 'Border Width', 'zeventra' ),
				'type' => Controls_Manager::DIMENSIONS,
				'selectors' => [
					'{{WRAPPER}} .pricing-icon' => 'border-width: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
				'condition' => [
					'icon_view' => 'framed',
				],
			]
		);

		$this->add_responsive_control(
			'icon_border_radius',
			[
				'label' => esc_html__( 'Border Radius', 'zeventra' ),
				'type' => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', '%' ],
				'selectors' => [
					'{{WRAPPER}} .pricing-icon' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
				'condition' => [
					'icon_view!' => 'default',
				],
			]
		);
		$this->add_control(
			'icon_animation',
			[
				'label' => esc_html__( 'Icon Animation', 'zeventra' ),
				'type' => Controls_Manager::ANIMATION,
				'selectors' => [
					'{{WRAPPER}} .pricing-table-wrapper:hover .pricing-icon.eb-elementor-animation' => 'animation-name: {{VALUE}};'
				]
			]
		);
		$this->end_controls_section();
		
		// Style Image Section		
		$this->start_controls_section(
			'section_style_pricing_image',
			[
				'label' => __( 'Image', 'zeventra' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			]
		);
		
		$this->start_controls_tabs( 'pricing_image_styles' );
		$this->start_controls_tab(
			'pricing_img_normal',
			[
				'label' => esc_html__( 'Normal', 'zeventra' ),
			]
		);
		$this->add_control(
			'pricing_img_bg_color',
			[
				'label' => esc_html__( 'Background Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'default' => '',
				'selectors' => [
					'{{WRAPPER}} .pricing-table-wrapper .pricing-image > img' => 'background-color: {{VALUE}};'
				]
			]
		);
		$this->end_controls_tab();

		$this->start_controls_tab(
			'pricing_img_hover',
			[
				'label' => esc_html__( 'Hover', 'zeventra' ),
			]
		);
		$this->add_control(
			'pricing_img_bg_hcolor',
			[
				'label' => esc_html__( 'Hover Background Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'default' => '',
				'selectors' => [
					'{{WRAPPER}} .pricing-table-wrapper:hover .pricing-image > img' => 'background-color: {{VALUE}};'
				],
			]
		);
		$this->add_control(
			'hover_animation',
			[
				'label' => __( 'Hover Animation', 'zeventra' ),
				'type' => Controls_Manager::HOVER_ANIMATION,
			]
		);	
		$this->end_controls_tab();
		$this->end_controls_tabs();			
			
		$this->add_control(
			"img_style",
			[
				"label"			=> esc_html__( "Image Style", 'zeventra' ),
				"type"			=> Controls_Manager::SELECT,
				"description"	=> esc_html__( "Choose image style.", 'zeventra' ),
				"default"		=> "squared",
				"options"		=> [
					"squared"			=> esc_html__( "Squared", 'zeventra' ),
					"rounded"			=> esc_html__( "Rounded", 'zeventra' ),
					"rounded-circle"	=> esc_html__( "Circled", 'zeventra' )
				]
			]
		);
		$this->add_control(
			"resize_opt",
			[
				"label" 		=> esc_html__( "Resize Option", 'zeventra' ),
				"description"	=> esc_html__( "Enable resize option.", 'zeventra' ),
				"type" 			=> Controls_Manager::SWITCHER,
				"default" 		=> "no"
			]
		);
		$this->add_responsive_control(
			'image_size',
			[
				'label' => esc_html__( 'Image Size', 'zeventra' ),
				'type' => Controls_Manager::SLIDER,
				'size_units' => [ '%' ],
				'range' => [
					'%' => [
						'min' => 0,
						'max' => 100,
					],
				],
				'default' => [
					'unit' => '%',
					'size' => 50,
				],
				'condition' => [
					'resize_opt' => 'yes',	
				],
				'selectors' => [
					'{{WRAPPER}} .pricing-image > img' => 'width: {{SIZE}}%; max-width: {{SIZE}}%;',
					'{{WRAPPER}} .pricing-image' => 'width: {{SIZE}}%; max-width: {{SIZE}}%;'
				],
			]
		);
		$this->add_responsive_control(
			'image_spacing',
			[
				'label' => esc_html__( 'Image Spacing', 'zeventra' ),
				'type' => Controls_Manager::SLIDER,
				'default' => [
					'size' => 5,
				],
				'range' => [
					'px' => [
						'min' => 0,
						'max' => 100,
					],
				],
				'selectors' => [
					'{{WRAPPER}} .pricing-image' => 'margin-bottom: {{SIZE}}{{UNIT}} !important;'
				],
			]
		);		
		$this->add_responsive_control(
			'pricing_img_padding',
			[
				'label' => esc_html__( 'Padding', 'zeventra' ),
				'type' => Controls_Manager::DIMENSIONS,
				'selectors' => [
					'{{WRAPPER}} .pricing-image > img' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				]
			]
		);
		$this->add_group_control(
			Group_Control_Border::get_type(),
				[
					'name' => 'pricing_img_border',
					'label' => esc_html__( 'Border', 'zeventra' ),
					'selector' => '{{WRAPPER}} .pricing-image > img'
				]
		);
		$this->end_controls_section();
		
		// Style Button Section
		$this->start_controls_section(
			'button_section_style',
			[
				'label' => esc_html__( 'Button', 'zeventra' ),
				'tab' => Controls_Manager::TAB_STYLE,
			]
		);
		$this->add_group_control(
			Group_Control_Text_Shadow::get_type(),
			[
				'name' => 'text_shadow',
				'selector' => '{{WRAPPER}} .eb-button',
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
			'button_text_color',
			[
				'label' => esc_html__( 'Text Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'default' => '',
				'selectors' => [
					'{{WRAPPER}} .eb-button' => 'fill: {{VALUE}}; color: {{VALUE}};',
				],
			]
		);
		$this->add_control(
			'button_background_color',
			[
				'label' => esc_html__( 'Background Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'default' => '#333333',
				'selectors' => [
					'{{WRAPPER}} .eb-button' => 'background-color: {{VALUE}};',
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
			'button_hover_color',
			[
				'label' => esc_html__( 'Text Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .eb-button:hover, {{WRAPPER}} .eb-button:focus' => 'color: {{VALUE}};',
					'{{WRAPPER}} .eb-button:hover svg, {{WRAPPER}} .eb-button:focus svg' => 'fill: {{VALUE}};',
				],
			]
		);
		$this->add_control(
			'button_background_hover_color',
			[
				'label' => esc_html__( 'Background Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .eb-button:hover, {{WRAPPER}} .eb-button:focus' => 'background-color: {{VALUE}};',
				],
			]
		);
		$this->add_control(
			'button_hover_border_color',
			[
				'label' => esc_html__( 'Border Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'condition' => [
					'border_border!' => '',
				],
				'selectors' => [
					'{{WRAPPER}} .eb-button:hover, {{WRAPPER}} .eb-button:focus' => 'border-color: {{VALUE}};',
				],
			]
		);
		$this->add_control(
			'button_hover_animation',
			[
				'label' => esc_html__( 'Hover Animation', 'zeventra' ),
				'type' => Controls_Manager::HOVER_ANIMATION,
			]
		);
		$this->end_controls_tab();

		$this->end_controls_tabs();

		$this->add_group_control(
			Group_Control_Border::get_type(),
			[
				'name' => 'border',
				'selector' => '{{WRAPPER}} .eb-button',
				'separator' => 'before',
			]
		);
		$this->add_control(
			'button_border_radius',
			[
				'label' => esc_html__( 'Border Radius', 'zeventra' ),
				'type' => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', '%' ],
				'selectors' => [
					'{{WRAPPER}} .eb-button' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
			]
		);
		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			[
				'name' => 'button_box_shadow',
				'selector' => '{{WRAPPER}} .eb-button',
			]
		);
		$this->add_responsive_control(
			'button_text_padding',
			[
				'label' => esc_html__( 'Padding', 'zeventra' ),
				'type' => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', 'em', '%' ],
				'selectors' => [
					'{{WRAPPER}} .eb-button' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
				'separator' => 'before',
			]
		);
		$this->add_responsive_control(
			'button_spacing',
			[
				'label' => esc_html__( 'Spacing', 'zeventra' ),
				'type' => Controls_Manager::SLIDER,
				'default' => [
					'size' => 10,
				],
				'range' => [
					'px' => [
						'min' => 0,
						'max' => 100,
					],
				],
				'selectors' => [
					'{{WRAPPER}} .pricing-table-wrapper .eb-button' => 'margin-bottom: {{SIZE}}{{UNIT}};',
					'(mobile){{WRAPPER}} .pricing-table-wrapper .eb-button' => 'margin-bottom: {{SIZE}}{{UNIT}};',
				],
			]
		);
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			[
				'name' 			=> 'button_typography',
				'selector' 		=> '{{WRAPPER}} .pricing-table-wrapper .eb-button'
			]
		);
		$this->end_controls_section();	
		
		// Style Image Section		
		$this->start_controls_section(
			'section_style_video',
			[
				'label' => __( 'Pricing Video', 'zeventra' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			]
		);
		$this->start_controls_tabs( 'pricing_video_styles' );
		$this->start_controls_tab(
			'pricing_video_normal',
			[
				'label' => esc_html__( 'Normal', 'zeventra' ),
			]
		);
		$this->add_control(
			'video_list_bg',
			[
				'label' => esc_html__( 'Background Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'default' => '',
				'selectors' => [
					'{{WRAPPER}} .pricing-table-wrapper .pricing-video' => 'background-color: {{VALUE}};'
				]
			]
		);
		$this->end_controls_tab();

		$this->start_controls_tab(
			'pricing_video_hover',
			[
				'label' => esc_html__( 'Hover', 'zeventra' ),
			]
		);
		$this->add_control(
			'video_list_hbg',
			[
				'label' => esc_html__( 'Hover Background Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'default' => '',
				'selectors' => [
					'{{WRAPPER}} .pricing-table-wrapper:hover .pricing-video' => 'background-color: {{VALUE}};'
				],
			]
		);
		$this->end_controls_tab();
		$this->end_controls_tabs();	
		$this->add_responsive_control(
			'video_list_padding',
			[
				'label' => esc_html__( 'Padding', 'zeventra' ),
				'type' => Controls_Manager::DIMENSIONS,
				'selectors' => [
					'{{WRAPPER}} .pricing-table-wrapper .pricing-video' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				]
			]
		);
		$this->add_responsive_control(
			'video_list_margin',
			[
				'label' => esc_html__( 'Margin', 'zeventra' ),
				'type' => Controls_Manager::DIMENSIONS,
				'selectors' => [
					'{{WRAPPER}} .pricing-table-wrapper .pricing-video' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				]
			]
		);
		$this->add_responsive_control(
			'video_spacing',
			[
				'label' => esc_html__( 'Spacing', 'zeventra' ),
				'type' => Controls_Manager::SLIDER,
				'default' => [
					'size' => 10,
				],
				'range' => [
					'px' => [
						'min' => 0,
						'max' => 100,
					],
				],
				'selectors' => [
					'{{WRAPPER}} .pricing-table-wrapper .pricing-video' => 'margin-bottom: {{SIZE}}{{UNIT}};',
					'(mobile){{WRAPPER}} .pricing-table-wrapper .pricing-video' => 'margin-bottom: {{SIZE}}{{UNIT}};',
				],
			]
		);
		$this->end_controls_section();
		
		// Style Content Section
		$this->start_controls_section(
			'section_style_content',
			[
				'label' => __( 'Content', 'zeventra' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			]
		);
		$this->add_responsive_control(
			'content_padding',
			[
				'label' => esc_html__( 'Padding', 'zeventra' ),
				'type' => Controls_Manager::DIMENSIONS,
				'selectors' => [
					'{{WRAPPER}} .pricing-table-wrapper .pricing-content' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				]
			]
		);
		$this->add_responsive_control(
			'content_margin',
			[
				'label' => esc_html__( 'Margin', 'zeventra' ),
				'type' => Controls_Manager::DIMENSIONS,
				'selectors' => [
					'{{WRAPPER}} .pricing-table-wrapper .pricing-content' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				]
			]
		);
		$this->start_controls_tabs( 'pricing_content_styles' );
		$this->start_controls_tab(
			'pricing_content_normal',
			[
				'label' => esc_html__( 'Normal', 'zeventra' ),
			]
		);
		$this->add_control(
			'content_color',
			[
				'label' => esc_html__( 'Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'default' => '',
				'selectors' => [
					'{{WRAPPER}} .pricing-table-wrapper .pricing-content' => 'color: {{VALUE}};'
				]
			]
		);
		$this->add_control(
			'content_bg',
			[
				'label' => esc_html__( 'Background Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'default' => '',
				'selectors' => [
					'{{WRAPPER}} .pricing-table-wrapper .pricing-content' => 'background-color: {{VALUE}};'
				]
			]
		);
		$this->end_controls_tab();

		$this->start_controls_tab(
			'pricing_content_hover',
			[
				'label' => esc_html__( 'Hover', 'zeventra' ),
			]
		);
		$this->add_control(
			'content_hcolor',
			[
				'label' => esc_html__( 'Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'default' => '',
				'selectors' => [
					'{{WRAPPER}} .pricing-table-wrapper:hover .pricing-content' => 'color: {{VALUE}};'
				]
			]
		);
		$this->add_control(
			'content_hbg',
			[
				'label' => esc_html__( 'Hover Background Color', 'zeventra' ),
				'type' => Controls_Manager::COLOR,
				'default' => '',
				'selectors' => [
					'{{WRAPPER}} .pricing-table-wrapper:hover .pricing-content' => 'background-color: {{VALUE}};'
				],
			]
		);
		$this->end_controls_tab();
		$this->end_controls_tabs();	
		$this->add_responsive_control(
			'desc_spacing',
			[
				'label' => esc_html__( 'Description Spacing', 'zeventra' ),
				'type' => Controls_Manager::SLIDER,
				'default' => [
					'size' => 5,
				],
				'range' => [
					'px' => [
						'min' => 0,
						'max' => 100,
					],
				],
				'selectors' => [
					'{{WRAPPER}} .pricing-table-wrapper .pricing-content' => 'margin-bottom: {{SIZE}}{{UNIT}};',
					'(mobile){{WRAPPER}} .pricing-table-wrapper .pricing-content' => 'margin-bottom: {{SIZE}}{{UNIT}};',
				],
			]
		);
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			[
				'name' 			=> 'content_typography',
				'selector' 		=> '{{WRAPPER}} .pricing-table-wrapper .pricing-content'
			]
		);	
		$this->end_controls_section();

		// Ribbon style option (modified here to line 2146)
		$this->start_controls_section(
			'ribbon_style_section',
			[
				'label' => esc_html__( 'Ribbon', 'zeventra' ),
				'tab'   => Controls_Manager::TAB_STYLE,
				'condition' => [
					'ribbon_opt' => 'yes',
				],
			]
		);
		$this->add_control(
			'ribbon_bg_color',
			[
				'label' => esc_html__( 'Background Color', 'zeventra' ),
				'type'  => Controls_Manager::COLOR,
				'default' => '#ff4a4a',
				'selectors' => [
					'{{WRAPPER}} .corner-ribbon' => 'background-color: {{VALUE}};',
				],
			]
		);
		$this->add_control(
			'ribbon_text_color',
			[
				'label' => esc_html__( 'Text Color', 'zeventra' ),
				'type'  => Controls_Manager::COLOR,
				'default' => '#ffffff',
				'selectors' => [
					'{{WRAPPER}} .corner-ribbon' => 'color: {{VALUE}};',
				],
			]
		);
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			[
				'name'     => 'ribbon_typography',
				'selector' => '{{WRAPPER}} .corner-ribbon',
			]
		);
		$this->add_responsive_control(
			'ribbon_padding',
			[
				'label' => esc_html__( 'Padding', 'zeventra' ),
				'type'  => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', 'em' ],
				'selectors' => [
					'{{WRAPPER}} .corner-ribbon' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
			]
		);
		$this->add_responsive_control(
			'ribbon_margin',
			[
				'label' => esc_html__( 'Margin', 'zeventra' ),
				'type' => Controls_Manager::DIMENSIONS,
				'selectors' => [
					'{{WRAPPER}} .corner-ribbon' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				]
			]
		);
		$this->add_group_control(
            // modified here
            Group_Control_Border::get_type(),
                [
                    'name'     => 'ribbon_border',
                    'label'    => esc_html__( 'Border', 'zeventra' ),
                    'selector' => '{{WRAPPER}} .corner-ribbon',
                ]
            );
		$this->add_control(
			'ribbon_border_radius',
			[
				'label' => esc_html__( 'Border Radius', 'zeventra' ),
				'type'  => Controls_Manager::SLIDER,
				'range' => [
					'px' => [
						'min' => 0,
						'max' => 50,
					],
				],
				'selectors' => [
					'{{WRAPPER}} .corner-ribbon' => 'border-radius: {{SIZE}}px;',
				],
			]
		);
		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			[
				'name'     => 'ribbon_box_shadow',
				'selector' => '{{WRAPPER}} .corner-ribbon',
			]
		);
		$this->add_control(
			'ribbon_width',
			[
				'label' => esc_html__( 'Ribbon Width', 'zeventra' ),
				'type'  => Controls_Manager::SLIDER,
				'range' => [
					'px' => [
						'min' => 50,
						'max' => 300,
					],
				],
				'selectors' => [
					'{{WRAPPER}} .corner-ribbon' => 'width: {{SIZE}}px;',
				],
			]
		);
		$this->add_control(
			'ribbon_rotate',
			[
				'label' => esc_html__( 'Rotation (deg)', 'zeventra' ),
				'type'  => \Elementor\Controls_Manager::NUMBER,

				'min'   => -360,
				'max'   => 360,
				'step'  => 1,
				'selectors' => [
					'{{WRAPPER}} .corner-ribbon' => 'transform: rotate({{VALUE}}deg);',
				],
			]
		);
		$this->end_controls_section();
	
	}
	
	/**
	 * Render Pricing Table widget output on the frontend.
	 *
	 * Written in PHP and used to generate the final HTML.
	 *
	 * @since 1.0.0
	 * @access protected
	 */
	 
	public function render_content() {
		/**
		 * Before widget render content.
		 *
		 * Fires before Elementor widget is being rendered.
		 *
		 * @since 1.0.0
		 *
		 * @param Widget_Base $this The current widget.
		 */
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Elementor core hook, must use original name.
        do_action( 'elementor/widget/before_render_content', $this );
	
		ob_start();
	
		$skin = $this->get_current_skin();
		if ( $skin ) {
			$skin->set_parent( $this );
			$skin->render();
		} else {
			$this->render();
		}
	
		$widget_content = ob_get_clean();
		
		$settings = $this->get_settings_for_display();
		extract( $settings );

		$class = isset( $extra_class ) && $extra_class != '' ? ' ' . $extra_class : '';	
		$class .= isset( $pricing_layout ) ? ' pricing-style-' . $pricing_layout : '';
		?>
		
		<div class="elementor-widget-container pricing-table-wrapper<?php echo esc_attr( $class ); ?>" >
		
			<?php
			/**
			 * Render widget content.
			 *
			 * Filters the widget content before it's rendered.
			 *
			 * @since 1.0.0
			 *
			 * @param string      $widget_content The content of the widget.
			 * @param Widget_Base $this           The widget.
			 */
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Elementor core filter, must use original hook name.
            $widget_content = apply_filters( 'elementor/widget/render_content', $widget_content, $this );
	
			echo wp_kses( $widget_content, Helper::get_allowed_tags() );
	
			?>
			
		</div>
		<?php
	}
	
	/**
	 * Render Pricing Table widget output on the frontend.
	 *
	 * Written in PHP and used to generate the final HTML.
	 *
	 * @since 1.0.0
	 * @access protected
	 */
	protected function render() {

		$settings = $this->get_settings_for_display();
		extract( $settings );
		
		//Define Variables
		$default_items = array( 
			'title'		=> esc_html__( 'Title', 'zeventra' ),
			'price'		=> esc_html__( 'Price Info', 'zeventra' ),
			'features'	=> esc_html__( 'Features List', 'zeventra' ),
			'btn'		=> esc_html__( 'Button', 'zeventra' )			
		);
		$elemetns = array( 'Enabled' => $default_items );
		
		
	    if ( isset( $pricing_items ) && !empty( $pricing_items ) ) {
	        if ( is_array( $pricing_items ) ) {
	            $elemetns = $pricing_items;   
	        } else {
	            $elemetns = json_decode( $pricing_items, true );
	        }
	    }
	
		if( isset( $elemetns['Enabled'] ) ) :
			if( isset( $ribbon_opt ) && $ribbon_opt == 'yes' ) :
				$ribbon_class = isset( $ribbon_position ) ? ' ' . $ribbon_position : '';
				$ribbon_text = isset( $ribbon_text ) && $ribbon_text != '' ? $ribbon_text : '';
				echo '<div class="corner-ribbon'. esc_attr( $ribbon_class ) .'">'. esc_html( $ribbon_text ) .'</div>';
			endif;
			
			echo '<div class="pricing-inner-wrapper">';
			
				foreach( $elemetns['Enabled'] as $element => $value ){
					switch( $element ){
						
						case "title":
							if( isset( $title ) && $title != '' ) : 
								$title_head = isset( $title_head ) && $title_head != '' ? $title_head : 'h3';
								echo '<div class="pricing-table-head">';
									echo '<'. esc_attr( $title_head ) .' class="pricing-title">' . esc_html( $title ) . '</'. esc_attr( $title_head ) .'>';
								echo '</div><!-- .pricing-table-head -->';
							endif;						
						break;
						
						case "icon":
							if( isset( $elemetns['Enabled']['icon'] ) ){
								echo '<div class="pricing-icon-wrap">';
									$this->add_render_attribute( 'icon-wrapper', 'class', 'pricing-icon' );
									if ( ! empty( $settings['icon_animation'] ) ) {
										$this->add_render_attribute( 'icon-wrapper', 'class', 'eb-elementor-animation' );
									}
									if ( empty( $settings['icon'] ) && ! Icons_Manager::is_migration_allowed() ) {
										// add old default
										$settings['icon'] = 'ti-heart';
									}
									if ( ! empty( $settings['icon'] ) ) {
										$this->add_render_attribute( 'icon', 'class', $settings['icon'] );
										$this->add_render_attribute( 'icon', 'aria-hidden', 'true' );
									}		
									$migrated = isset( $settings['__fa4_migrated']['selected_icon'] );
									$is_new = empty( $settings['icon'] ) && Icons_Manager::is_migration_allowed();
									if( $settings['selected_icon'] ){
										echo '<div '.  wp_kses_post( $this->get_render_attribute_string( 'icon-wrapper' )) .'>';
											if ( $is_new || $migrated ) :
												Icons_Manager::render_icon( $settings['selected_icon'], [ 'aria-hidden' => 'true' ] );
											else : ?>
												<i <?php echo  wp_kses_post( $this->get_render_attribute_string( 'icon' )); ?>></i>
											<?php endif; 
										echo '</div>';
									}
									unset( $elemetns['Enabled']['icon'] );
								echo '</div>';
							}
						break;
						
						case "price":
							echo '<div class="pricing-table-info">';
								if( isset( $price_before ) && $price_before != '' ):
									echo '<div class="price-before">';
										echo '<span>' . esc_html( $price_before ) . '</span>';
									echo '</div><!-- .price-before -->';
								endif;
								
								if( isset( $price ) && $price != '' ):
									echo '<div class="price-text">';
										echo '<span>' . esc_html( $price ) . '</span>';
									echo '</div><!-- .price-text -->';
								endif;
								
								if( isset( $price_after ) && $price_after != '' ):
									echo '<div class="price-after">';
										echo '<span>' . esc_html( $price_after ) . '</span>';
									echo '</div><!-- .price-after -->';
								endif;
							echo '</div><!-- .pricing-table-info -->';
						break;
						
						case "features":
							$prc_fetrs =  isset( $pricing_titles ) ? $pricing_titles : ''; // $prc_fetrs is pricing features
							if( $prc_fetrs ):
								echo '<div class="pricing-table-body">';
									echo '<ul class="pricing-features-list list-group">';
									if ( is_array( $prc_fetrs ) ) {
										foreach( $prc_fetrs as $feature ) {
											$status = isset( $feature['feature_active'] ) && $feature['feature_active'] != 'yes' ? ' feature-inactive' : '';
											$p_title = isset( $feature['title'] ) ? $feature['title'] : '';
											$migrated = isset( $feature['__fa4_migrated']['feature_icon'] );
											$is_new = empty( $settings['icon'] ) && Icons_Manager::is_migration_allowed();
											echo '<li class="list-group-item' . esc_attr( $status ) . ' feature-icon-' . esc_attr( $feature['feature_icon_align'] ) . '">';

											if ( ! empty( $feature['feature_icon']['value'] ) && $feature['feature_icon_align'] === 'left' ) {
												echo '<span class="feature-icon">';
												Icons_Manager::render_icon( $feature['feature_icon'], [ 'aria-hidden' => 'true' ] );
												echo '</span>';
											}

											echo '<span class="feature-title">' . esc_html( $p_title ) . '</span>';

											if ( ! empty( $feature['feature_icon']['value'] ) && $feature['feature_icon_align'] === 'right' ) {
												echo '<span class="feature-icon">';
												Icons_Manager::render_icon( $feature['feature_icon'], [ 'aria-hidden' => 'true' ] );
												echo '</span>';
											}

											echo '</li>';
										}
									}
									echo '</ul>';
								echo '</div><!-- .pricing-table-body -->';
							endif;
						break;
						
                        case "image":

                            if ( ! empty( $settings['image']['id'] ) ) {

                                $img_class = 'img-fluid';

                                if ( ! empty( $settings['img_style'] ) ) {
                                    $img_class .= ' ' . esc_attr( $settings['img_style'] );
                                }

                                if ( ! empty( $settings['hover_animation'] ) ) {
                                    $img_class .= ' elementor-animation-' . esc_attr( $settings['hover_animation'] );
                                }

                                echo '<figure class="pricing-image">';
                                
                                echo wp_kses_post(
                                    \Elementor\Group_Control_Image_Size::get_attachment_image_html(
                                        $settings,
                                        'thumbnail',
                                        'image'
                                    )
                                );

                                echo '</figure>';
                            }

                        break;
						
						case "video":
							if( isset( $pricing_video ) && !empty( $pricing_video ) ) :
									echo '<div class="pricing-video">';
										echo do_shortcode( '[videoframe url="'. esc_url( $pricing_video ).'" width="100%" height="100%" params="byline=0&portrait=0&badge=0" /]' );
									echo '</div><!-- .pricing-video -->';
							endif;
						break;
						
						case "btn":
							$this->add_render_attribute( 'button-wrapper', 'class', 'pricing-table-foot' );
							$this->add_render_attribute( 'button-wrapper', 'class', 'eb-button-wrapper' );
							if ( ! empty( $settings['button_link']['url'] ) ) {
								$this->add_link_attributes( 'button', $settings['button_link'] );
								$this->add_render_attribute( 'button', 'class', 'eb-button-link' );
							}
							if ( $settings['button_type'] != 'none' ) {
								$this->add_render_attribute( 'button', 'class', 'eb-button-' . $settings['button_type'] );
							}
							$this->add_render_attribute( 'button', 'class', 'elementor-button eb-button' );
							if ( ! empty( $settings['button_css_id'] ) ) {
								$this->add_render_attribute( 'button', 'id', $settings['button_css_id'] );
							}
							if ( ! empty( $settings['button_size'] ) ) {
								$this->add_render_attribute( 'button', 'class', 'elementor-size-' . $settings['button_size'] );
							}
							if ( $settings['button_hover_animation'] ) {
								$this->add_render_attribute( 'button', 'class', 'elementor-animation-' . $settings['button_hover_animation'] );
							}
							?>
                            <div <?php echo wp_kses_post( $this->get_render_attribute_string( 'button-wrapper' ) ); ?>>
                                <a <?php echo wp_kses_post( $this->get_render_attribute_string( 'button' ) ); ?>>
                                    <?php $this->button_render_text(); ?>
                                </a>
                            </div>
						<?php
						break;
						
						case "content":
							if( isset( $pricing_content ) && $pricing_content != '' ):
								echo '<div class="pricing-content">';
									echo esc_textarea( $pricing_content ); 
								echo '</div><!-- .pricing-content -->';
							endif;
						break;

					}
				} // foreach end
				
			echo '</div><!-- .pricing-inner-wrapper -->';			
			
		endif;
	}
	
	/**
	 * Render button text.
	 *
	 * Render button widget text.
	 *
	 * @since 1.5.0
	 * @access protected
	 */
	protected function button_render_text() {
		$settings = $this->get_settings_for_display();

		$migrated = isset( $settings['__fa4_migrated']['selected_icon'] );
		$is_new = empty( $settings['icon'] ) && Icons_Manager::is_migration_allowed();

		if ( ! $is_new && empty( $settings['button_icon_align'] ) ) {
			// @todo: remove when deprecated
			// added as bc in 2.6
			//old default
			$settings['button_icon_align'] = $this->get_settings( 'button_icon_align' );
		}

		$this->add_render_attribute( [
			'content-wrapper' => [
				'class' => 'eb-button-content-wrapper',
			],
			'icon-align' => [
				'class' => [
					'eb-button-icon',
					'eb-align-icon-' . $settings['button_icon_align'],
				],
			],
			'text' => [
				'class' => 'eb-button-text',
			],
		] );

		$this->add_inline_editing_attributes( 'text', 'none' );
		?>
        <span <?php echo wp_kses_post( $this->get_render_attribute_string( 'content-wrapper' ) ); ?>>

            <?php if ( ! empty( $settings['button_icon'] ) && ! empty( $settings['button_icon']['value'] ) ) : ?>
                
                <span <?php echo wp_kses_post( $this->get_render_attribute_string( 'icon-align' ) ); ?>>
                    
                    <?php
                    if ( $is_new || $migrated ) {
                        \Elementor\Icons_Manager::render_icon( $settings['button_icon'], [ 'aria-hidden' => 'true' ] );
                    } else {
                        if ( ! empty( $settings['button_icon'] ) ) {
                            echo '<i class="' . esc_attr( $settings['button_icon'] ) . '" aria-hidden="true"></i>';
                        }
                    }
                    ?>
                    
                </span>

            <?php endif; ?>

            <span <?php echo wp_kses_post( $this->get_render_attribute_string( 'text' ) ); ?>>
                <?php echo esc_html( $settings['button_text'] ?? '' ); ?>
            </span>

        </span>
		<?php
	}
		
}