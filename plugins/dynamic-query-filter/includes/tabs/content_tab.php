<?php
 if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly 

 
$this->start_controls_section(
    'content_section',
    [
        'label' => __('Content', 'dynamic-query-filter'),
        'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
    ]
);

// Text control
$this->add_control(
    'title',
    [
        'label'       => __( 'Title', 'dynamic-query-filter' ),
        'type'        => \Elementor\Controls_Manager::TEXT,
        'default'     => __( 'Recent Post', 'dynamic-query-filter' ),
        'placeholder' => __( 'Enter your title', 'dynamic-query-filter' ),
        'dynamic'     => [ 'active' => true ],
    ]
);
// Text control
$this->add_control(
    'short_desc',
    [
        'label'       => __( 'Description', 'dynamic-query-filter' ),
        'type'        => \Elementor\Controls_Manager::TEXTAREA,
        'default'     => __( 'write about the list', 'dynamic-query-filter' ),
        'placeholder' => __( 'Enter your short Description', 'dynamic-query-filter' ),
        'dynamic'     => [ 'active' => true ],
    ]
);
$this->end_controls_section();

$this->start_controls_section(
    'post_icon',
    [
        'label' => __('Post Icon', 'dynamic-query-filter'),
        'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
    ]
);

// Add control to enable or disable post image
$this->add_control(
    'show_icon',
    [
        'label'        => __( 'Show Post Icon', 'dynamic-query-filter' ),
        'type'         => \Elementor\Controls_Manager::SWITCHER,
        'label_on'     => __( 'Show', 'dynamic-query-filter' ),
        'label_off'    => __( 'Hide', 'dynamic-query-filter' ),
        'return_value' => 'yes',
        'default'      => 'yes',
    ]
);
// Icon control (with icon upload option)
$this->add_control(
    'icon',
    [
        'label' => __('Icon', 'dynamic-query-filter'),
        'type' => \Elementor\Controls_Manager::ICON,
        'default' => 'fa fa-star', // Default icon
        'label_block' => true,
    ]
);


$this->end_controls_section();
// ----------------------------------------------------------------------------------

//post list settings

$this->start_controls_section(
    'post_list_settings',
    [
        'label' => __('Post List', 'dynamic-query-filter'),
        'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
    ]
);


// Column Control
$this->add_responsive_control(
    'column',
    [
        'label' => __( 'Columns', 'dynamic-query-filter' ),
        'type' => \Elementor\Controls_Manager::NUMBER,
        'min' => 1,
        'max' => 6,
        'default' => 3,
        'desktop_default' => 3,  // Use specific default values for different devices
        'tablet_default' => 2,
        'mobile_default' => 1,
    ]
);

$this->add_control(
    'posts_per_page_list',
    [
        'label'       => __('Posts Per Page', 'dynamic-query-filter'),
        'type'        => \Elementor\Controls_Manager::NUMBER,  // Change to NUMBER type
        'default'     => 5,  // Set a default numeric value (optional)
        'min'         => 1,  // Set minimum value
        'max'         => 100, // Set maximum value (optional)
        'step'        => 1,   // Set increment step (optional)
        'placeholder' => __('Enter number of posts', 'dynamic-query-filter'),
        'dynamic'     => [ 'active' => true ],
    ]
);



$this->end_controls_section();
//post query
$this->start_controls_section(
    'post_query',
    [
        'label' => __('Post Query', 'dynamic-query-filter'),
        'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
    ]
);
// Adding a query control to select a post

$this->add_control(
    'select_post_type',
    [
        'label'       => __('Select Post Type', 'dynamic-query-filter'),
        'type'        => \Elementor\Controls_Manager::SELECT2,
        'options'     => $this->wpdqf_get_available_custom_post_types(), // Dynamically populate post options
        'multiple'    => false, // Set to false to allow single post selection
        'label_block' => true,
    ]
);


    

$this->add_control(
    'category_filter',
    [
        'label' => __( 'Filter by Category', 'dynamic-query-filter' ),
        'type'  => \Elementor\Controls_Manager::SELECT,
        'options' => $this->wpdqf_get_category_options(),
        'default' => 'all', // Default to 'all' categoriesw
        'dynamic'     => [ 'active' => true ],
    ]
);


$this->add_control(
    'author_filter',
    [
        'label' => __( 'Filter by Author', 'dynamic-query-filter' ),
        'type'  => \Elementor\Controls_Manager::SELECT,
        'options' => $this->wpdqf_get_author_options(),
        'default' => 'all', // Default to 'all' categories
        'dynamic'     => [ 'active' => true ],
    ]
);

// custom post type control
$this->add_control(
    'query_id',
    [
        'label'       => __('Query ID', 'dynamic-query-filter'),
        'type'        => \Elementor\Controls_Manager::TEXT,
        'default'     => __('related_post', 'dynamic-query-filter'),
        'placeholder' => __('Enter query id', 'dynamic-query-filter'),
        'dynamic'     => [ 'active' => true ],
        'description' => __( 'Copy & Paste your Field Groups NAME in here( from Custom fields )', 'dynamic-query-filter' ),
    ]
); 
    

     $this->end_controls_section();
// ------------------------------------------------------------------------------------------------



