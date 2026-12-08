<?php

/**
 * Plugin Name: D3 CPTs
 * Plugin URI: https://www.derved.com/wp-plugins/d3-suite/d3-cpt-about
 * Description: Create Custom Post Type About, Support and Copyright
 * Version: 0.1
 * Author: DERVED®
 * Author URI: https://www.derved.com/
 **/

// Make sure we don't expose any info if called directly
if ( !function_exists( 'add_action' ) ) {
    echo 'Hi there!  I\'m just a plugin, not much I can do when called directly.';
    exit;
}

$d3_cpts_plugin_dir_path = WP_PLUGIN_DIR . '/d3-cpts';

function d3_cpts_register_about_post_type() {

    $labels = array(
        'name' => __( 'D3 About', 'd3' ),
        'singular_name' => __( 'About', 'd3' ),
        'add_new' => __( 'New About Section', 'd3' ),
        'add_new_item' => __( 'Add New About Section', 'd3' ),
        'edit_item' => __( 'Edit About Section', 'd3' ),
        'new_item' => __( 'New About Section', 'd3' ),
        'view_item' => __( 'View About Section', 'd3' ),
        'search_items' => __( 'Search About Sections', 'd3' ),
        'not_found' =>  __( 'No About Section Found', 'd3' ),
        'not_found_in_trash' => __( 'No About Section found in Trash', 'd3' ),
    );

    $args = array(
        'labels' => $labels,
        'has_archive' => true,
        'public' => true,
        'hierarchical' => false,
        'supports' => array(
            'title',
            'editor',
            'excerpt',
            'custom-fields',
            'thumbnail',
            'page-attributes'
        ),
        'taxonomies' => 'category',
        'rewrite'   => array( 'slug' => 'about' ),
        'show_ui' => true,
        'show_in_menu' => 'd3-cpts',
        'show_in_rest' => true
    );

    register_post_type( 'd3_cpt_about', $args );
}

function d3_cpts_register_support_post_type() {

    $labels = array(
        'name' => __( 'D3 Support', 'd3' ),
        'singular_name' => __( 'Support', 'd3' ),
        'add_new' => __( 'New Support Section', 'd3' ),
        'add_new_item' => __( 'Add New Support Section', 'd3' ),
        'edit_item' => __( 'Edit Support Section', 'd3' ),
        'new_item' => __( 'New Support Section', 'd3' ),
        'view_item' => __( 'View Support Section', 'd3' ),
        'search_items' => __( 'Search Support Sections', 'd3' ),
        'not_found' =>  __( 'No Support Section Found', 'd3' ),
        'not_found_in_trash' => __( 'No Support Section found in Trash', 'd3' ),
    );

    $args = array(
        'labels' => $labels,
        'has_archive' => true,
        'public' => true,
        'hierarchical' => false,
        'supports' => array(
            'title',
            'editor',
            'excerpt',
            'custom-fields',
            'thumbnail',
            'page-attributes'
        ),
        'taxonomies' => 'category',
        'rewrite'   => array( 'slug' => 'support' ),
        'show_ui' => true,
        'show_in_menu' => 'd3-cpts',
        'show_in_rest' => true
    );

    register_post_type( 'd3_cpt_support', $args );
}

function d3_cpts_register_footer_copyright_post_type() {

    $labels = array(
        'name' => __( 'D3 Footer Copyright', 'd3' ),
        'singular_name' => __( 'Footer Copyright', 'd3' ),
        'add_new' => __( 'New Footer Copyright Section', 'd3' ),
        'add_new_item' => __( 'Add New Footer Copyright Section', 'd3' ),
        'edit_item' => __( 'Edit Footer Copyright Section', 'd3' ),
        'new_item' => __( 'New Footer Copyright Section', 'd3' ),
        'view_item' => __( 'View Footer Copyright Section', 'd3' ),
        'search_items' => __( 'Search Footer Copyright Sections', 'd3' ),
        'not_found' =>  __( 'No Footer Copyright Section Found', 'd3' ),
        'not_found_in_trash' => __( 'No Footer Copyright Section found in Trash', 'd3' ),
    );

    $args = array(
        'labels' => $labels,
        'has_archive' => true,
        'public' => true,
        'hierarchical' => false,
        'supports' => array(
            'title',
            'editor',
            'excerpt',
            'custom-fields',
            'thumbnail',
            'page-attributes'
        ),
        'taxonomies' => 'category',
        'rewrite'   => array( 'slug' => 'footer-copyright' ),
        'show_ui' => true,
        'show_in_menu' => 'd3-cpts',
        'show_in_rest' => true
    );

    register_post_type( 'd3_cpt_footer_copy', $args );
}

add_action( 'init', 'd3_cpts_register_about_post_type' );
add_action( 'init', 'd3_cpts_register_support_post_type' );
add_action( 'init', 'd3_cpts_register_footer_copyright_post_type' );


/**
 * Submenu Content CPTs Admin
 */

function print_d3_cpts_admin()  {
    include("templates/d3-submenu-page-content.php");
}


/**
 * Submenu Page CPTs Admin
 */

function d3_cpts_admin_submenu()  {
    add_submenu_page(
        'd3-suite',
        'D3 CPTs Admin', // page title
        'D3 CPTs', // menu title
        'manage_options', // capability
        'd3-cpts-admin', // menu slug
        'print_d3_cpts_admin'  // callback function
    );
}


/**
 * Menu Content
 */

function d3_cpts_print_d3_suite()  {
    include("templates/d3-suite-page-content.php");
}


/**
 * Crea Menu Entry D3 Suite
 */

function d3_cpts_admin_menu()
{
    global $menu;
    $menuExist = false;
    foreach ($menu as $item) {
        if (strtolower($item[0]) == strtolower('D3 Suite')) {
            $menuExist = true;
        }
    }
    if (!$menuExist) {
        add_menu_page(
            'D3 Suite', // page title
            'D3 Suite', // menu title
            'manage_options', // capability
            'd3-suite', // menu slug
            'd3_cpts_print_d3_suite',  // callback function
            'dashicons-admin-customizer'
        );
    }
    d3_cpts_admin_submenu();
}

add_action( 'admin_menu', 'd3_cpts_admin_menu' );



/**
 * Crea Menu Entry D3 CPTs
 */

function d3_cpts_d3_cpts_menu()
{
    global $menu;
    $menuExist = false;
    foreach ($menu as $item) {
        if (strtolower($item[0]) == strtolower('D3 CPTs')) {
            $menuExist = true;
        }
    }
    if (!$menuExist) {
        add_menu_page(
            'D3 CPTs', // page title
            'D3 CPTs', // menu title
            'manage_options', // capability
            'd3-cpts', // menu slug
            'd3_cpts_print_d3_cpts',  // callback function
            'dashicons-admin-post', // icon
            5 // position
        );
    }
}

add_action( 'admin_menu', 'd3_cpts_d3_cpts_menu' );


/**
 * Add shortcode for current year
 */
function current_year() {
    $year = date('Y');
    return $year;
}

add_shortcode('year', 'current_year');