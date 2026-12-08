<?php 
 if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly 
 
// Style tab title style
$this->start_controls_section(
    'title_style',
    [
        'label' => __('Title Color', 'dynamic-query-filter'),
        'tab'   => \Elementor\Controls_Manager::TAB_STYLE, // Change this to TAB_STYLE
    ]
);


 // Add typography controls
 $this->add_group_control(
    \Elementor\Group_Control_Typography::get_type(),
    [
        'name'     => 'typography',
        'label'    => __('Typography', 'dynamic-query-filter'),
        'selector' => '{{WRAPPER}} .title-class-name',
    ]
);
// Add style controls, e.g., color control for the text
$this->add_control(
    'title_color',
    [
        'label'     => __('Title Color', 'dynamic-query-filter'),
        'type'      => \Elementor\Controls_Manager::COLOR,
        'selectors' => [
            '{{WRAPPER}} .title-class-name' => 'color: {{VALUE}};', // Add CSS selector to apply color
        ],
    ]
);
//aligment
$this->add_responsive_control(
    'alignment',
    [
        'label' => __( 'Alignment', 'dynamic-query-filter' ),
        'type' => \Elementor\Controls_Manager::CHOOSE,
        'options' => [
            'left' => [
                'title' => __( 'Left', 'dynamic-query-filter' ),
                'icon' => 'eicon-text-align-left',
            ],
            'center' => [
                'title' => __( 'Center', 'dynamic-query-filter' ),
                'icon' => 'eicon-text-align-center',
            ],
            'right' => [
                'title' => __( 'Right', 'dynamic-query-filter' ),
                'icon' => 'eicon-text-align-right',
            ],
        ],
        'selectors' => [
            '{{WRAPPER}} .title-container' => 'text-align: {{VALUE}};',
        ],
        'default' => 'left',
        'toggle' => true,
    ]
);

//gap between title and tab
$this->add_responsive_control(
    'title_post_gap',
    [
        'label'      => __( 'Gap Between Title and Posts', 'dynamic-query-filter' ),
        'type'       => \Elementor\Controls_Manager::SLIDER,
        'size_units' => [ 'px', '%' ],
        'range'      => [
            'px' => [
                'min' => 0,
                'max' => 100,
            ],
            '%' => [
                'min' => 0,
                'max' => 10,
            ],
        ],
        'default'    => [
            'unit' => 'px',
            'size' => 20,
        ],
        'selectors'  => [
            '{{WRAPPER}} .title-container' => 'margin-bottom: {{SIZE}}{{UNIT}};',
        ],
    ]
);
$this->end_controls_section();

//short description
$this->start_controls_section(
    'desc_style',
    [
        'label' => __('Description Color', 'dynamic-query-filter'),
        'tab'   => \Elementor\Controls_Manager::TAB_STYLE, // Change this to TAB_STYLE
    ]
);


 // Add typography controls
 $this->add_group_control(
    \Elementor\Group_Control_Typography::get_type(),
    [
        'name'     => 'text-typography',
        'label'    => __('Typography', 'dynamic-query-filter'),
        'selector' => '{{WRAPPER}} .text-class-name',
    ]
);
// Add style controls, e.g., color control for the text
$this->add_control(
    'desc_color',
    [
        'label'     => __('Text Color', 'dynamic-query-filter'),
        'type'      => \Elementor\Controls_Manager::COLOR,
        'selectors' => [
            '{{WRAPPER}} .text-class-name' => 'color: {{VALUE}};', // Add CSS selector to apply color
        ],
    ]
);

$this->end_controls_section();
// ---------------------------------------------------------------------------------

//short description
$this->start_controls_section(
    'icon_style',
    [
        'label' => __('Icon style', 'dynamic-query-filter'),
        'tab'   => \Elementor\Controls_Manager::TAB_STYLE, // Change this to TAB_STYLE
    ]
);

//icon size controller
$this->add_control(
    'icon_size',
    [
        'label' => __('Icon Size', 'dynamic-query-filter'),
        'type' => \Elementor\Controls_Manager::SLIDER,
        'default' => [
            'size' => 14,
        ],
        'range' => [
            'px' => [
                'min' => 10,
                'max' => 100,
                'step' => 1,
            ],
        ],
        'selectors' => [
            '{{WRAPPER}} .list_icon i' => 'font-size: {{SIZE}}px;',
        ],
    ]
);

// Add style controls, e.g., color control for the list icon color
$this->add_control(
    'list_icon_color',
    [
        'label'     => __('List Icon Color', 'dynamic-query-filter'),
        'type'      => \Elementor\Controls_Manager::COLOR,
        'selectors' => [
            '{{WRAPPER}} .list_icon a' => 'color: {{VALUE}};', // Add CSS selector to apply color
        ],
    ]
);
 // Add style controls, e.g., color control for the text
 $this->add_control(
    'list_icon_hover_color',
    [
        'label'     => __('List Icon Hover Color', 'dynamic-query-filter'),
        'type'      => \Elementor\Controls_Manager::COLOR,
        'selectors' => [
            '{{WRAPPER}} .list_icon a:hover' => 'color: {{VALUE}};', // Add CSS selector to apply color
        ],
    ]
);

$this->end_controls_section();
// -----------------------------------------------------------------------------------
// Style tab
$this->start_controls_section(
    'list_style',
    [
        'label' => __('Post List Style', 'dynamic-query-filter'),
        'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
    ]
);

// ---------------------------------- Tabs for Normal and Hover ---------------------------------
$this->start_controls_tabs( 'tabs_color_style' );

// Normal Tab
$this->start_controls_tab(
    'tab_normal',
    [
        'label' => __( 'Normal', 'dynamic-query-filter' ),
    ]
);

// Add background color control for Normal state
$this->add_control(
    'post_list_bg_color',
    [
        'label'     => __('Post List Background Color', 'dynamic-query-filter'),
        'type'      => \Elementor\Controls_Manager::COLOR,
        'selectors' => [
            '{{WRAPPER}} .single-post' => 'background-color: {{VALUE}};',
        ],
    ]
);

// Add text color control for Normal state
$this->add_control(
    'post_list_color',
    [
        'label'     => __('Post List Text Color', 'dynamic-query-filter'),
        'type'      => \Elementor\Controls_Manager::COLOR,
        'selectors' => [
            '{{WRAPPER}} .list-class-name' => 'color: {{VALUE}};',
        ],
    ]
);

$this->end_controls_tab(); // End Normal Tab

// Hover Tab
$this->start_controls_tab(
    'tab_hover',
    [
        'label' => __( 'Hover', 'dynamic-query-filter' ),
    ]
);

// Add background hover color control
$this->add_control(
    'post_list_bg_hover',
    [
        'label'     => __('Post List Hover Background Color', 'dynamic-query-filter'),
        'type'      => \Elementor\Controls_Manager::COLOR,
        'selectors' => [
            '{{WRAPPER}} .single-post:hover' => 'background-color: {{VALUE}};',
        ],
    ]
);

// Add text hover color control
$this->add_control(
    'post_list_hover_color',
    [
        'label'     => __('Post List Hover Text Color', 'dynamic-query-filter'),
        'type'      => \Elementor\Controls_Manager::COLOR,
        'selectors' => [
            '{{WRAPPER}} .list-class-name:hover' => 'color: {{VALUE}};',
        ],
    ]
);

$this->end_controls_tab(); // End Hover Tab

$this->end_controls_tabs(); // End Tabs
// ---------------------------------- End Tabs ---------------------------------

// Add typography controls for the list
$this->add_group_control(
    \Elementor\Group_Control_Typography::get_type(),
    [
        'name'     => 'list_typography',
        'label'    => __('Typography', 'dynamic-query-filter'),
        'selector' => '{{WRAPPER}} .list-class-name',
    ]
);


//aligment
$this->add_responsive_control(
    'list_alignment',
    [
        'label' => __( 'Alignment', 'dynamic-query-filter' ),
        'type' => \Elementor\Controls_Manager::CHOOSE,
        'options' => [
            'left' => [
                'title' => __( 'Left', 'dynamic-query-filter' ),
                'icon' => 'eicon-text-align-left',
            ],
            'center' => [
                'title' => __( 'Center', 'dynamic-query-filter' ),
                'icon' => 'eicon-text-align-center',
            ],
            'right' => [
                'title' => __( 'Right', 'dynamic-query-filter' ),
                'icon' => 'eicon-text-align-right',
            ],
        ],
        'selectors' => [
            '{{WRAPPER}} .posts-list' => 'text-align: {{VALUE}};',
        ],
        'default' => 'left',
        'toggle' => true,
    ]
);
// Row Gap Control
$this->add_responsive_control(
    'row_gap',
    [
        'label' => __( 'Row Gap', 'dynamic-query-filter' ),
        'type' => \Elementor\Controls_Manager::SLIDER,
        'size_units' => [ 'px', 'em', '%' ],
        'range' => [
            'px' => [
                'min' => 0,
                'max' => 100,
                'step' => 1,
            ],
            'em' => [
                'min' => 0,
                'max' => 10,
                'step' => 0.1,
            ],
            '%' => [
                'min' => 0,
                'max' => 10,
            ],
        ],
        'default' => [
            'unit' => 'px',
            'size' => 5,
        ],
        'selectors' => [
            '{{WRAPPER}} .post-container' => 'row-gap: {{SIZE}}{{UNIT}};',
        ],
    ]
);
// Row Gap Control
$this->add_responsive_control(
    'column_gap',
    [
        'label' => __( 'Column Gap', 'dynamic-query-filter' ),
        'type' => \Elementor\Controls_Manager::SLIDER,
        'size_units' => [ 'px', 'em', '%' ],
        'range' => [
            'px' => [
                'min' => 0,
                'max' => 100,
                'step' => 1,
            ],
            'em' => [
                'min' => 0,
                'max' => 10,
                'step' => 0.1,
            ],
            '%' => [
                'min' => 0,
                'max' => 10,
            ],
        ],
        'default' => [
            'unit' => 'px',
            'size' => 5,
        ],
        'selectors' => [
            '{{WRAPPER}} .post-container' => 'column-gap: {{SIZE}}{{UNIT}};',
        ],
    ]
);



$this->end_controls_section();
// ----------------------------------------------------------------------------------
$this->start_controls_section(
    'advance_layout_list',
    [
        'label' => __('Advance Post List Layout', 'dynamic-query-filter'),
        'tab'   => \Elementor\Controls_Manager::TAB_STYLE, // Change this to TAB_STYLE
    ]
);

$this->add_control(
    'margin',
    [
        'label' => __( 'Margin', 'dynamic-query-filter' ),
        'type' => \Elementor\Controls_Manager::DIMENSIONS,
        'size_units' => ['px', '%'],
        'selectors' => [
            '{{WRAPPER}} .single-post' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
        ],
    ]
);

$this->add_control(
    'padding',
    [
        'label' => __( 'Padding', 'dynamic-query-filter' ),
        'type' => \Elementor\Controls_Manager::DIMENSIONS,
        'size_units' => ['px', '%'],
        'selectors' => [
            '{{WRAPPER}} .single-post' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
        ],
    ]
);
// Border Style (add this to ensure border is visible)
$this->add_control(
    'border_style',
    [
        'label' => __( 'Border Style', 'dynamic-query-filter' ),
        'type' => \Elementor\Controls_Manager::SELECT,
        'options' => [
            'none'    => __( 'None', 'dynamic-query-filter' ),
            'solid'   => __( 'Solid', 'dynamic-query-filter' ),
            'dashed'  => __( 'Dashed', 'dynamic-query-filter' ),
            'dotted'  => __( 'Dotted', 'dynamic-query-filter' ),
            'double'  => __( 'Double', 'dynamic-query-filter' ),
        ],
        'default' => 'none',
        'selectors' => [
            '{{WRAPPER}} .single-post' => 'border-style: {{VALUE}};',
        ],
    ]
);


$this->add_control(
    'border_width',
    [
        'label' => __( 'Border Width', 'dynamic-query-filter' ),
        'type' => \Elementor\Controls_Manager::DIMENSIONS,
        'size_units' => ['px'],
        'selectors' => [
            '{{WRAPPER}} .single-post' => 'border-width: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
        ],
    ]
);

$this->add_control(
    'border_radius',
    [
        'label' => __( 'Border Radius', 'dynamic-query-filter' ),
        'type' => \Elementor\Controls_Manager::DIMENSIONS,
        'size_units' => ['px'],
        'selectors' => [
            '{{WRAPPER}} .single-post' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
        ],
    ]
);



// Add style controls, e.g., color control for the text
$this->add_control(
    'border_color',
    [
        'label'     => __('Border Color', 'dynamic-query-filter'),
        'type'      => \Elementor\Controls_Manager::COLOR,
        'selectors' => [
            '{{WRAPPER}} .single-post' => 'color: {{VALUE}};', // Add CSS selector to apply color
        ],
    ]
);


$this->end_controls_section();

// --------------------------------------------------------------------------