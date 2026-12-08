<?php
/**
 * EDD Courses Post Types
 */

if ( ! defined( 'ABSPATH' ) ) { return; }

class EDDC_Post_Types {

    /**
     * Constructor
     */
    public function __construct() {
        add_action( 'init', array( $this, 'register' ), 0 );
        add_action( 'admin_menu', array( $this, 'menus' ) );
    }

    /**
     * Register Post Types
     * @return void
     */
    public function register() {
        $this->course_cpt();
        $this->lessons_cpt();
        $this->module_tax();
    }

    /**
     * Registering custom menus.
     *
     * @return void
     */
    public function menus() {
        $menus = array(
            array(
                'parent_slug' => 'edit.php?post_type=courses',
                'page_title'  => '',
                'menu_title'  => __( 'All Modules', 'edd-courses' ),
                'capability'  => 'manage_options',
                'menu_slug'   => 'edit-tags.php?taxonomy=module&post_type=courses',
                'function'    => null,// Doesn't need a callback function.
            ),
        );

        foreach ( $menus as $submenu ) {

            add_submenu_page(
                $submenu['parent_slug'],
                $submenu['page_title'],
                $submenu['menu_title'],
                $submenu['capability'],
                $submenu['menu_slug'],
                $submenu['function']
            );

        }
    }

    // Register Custom Post Type
    private function course_cpt() {

        $labels = array(
            'name'                  => _x( 'Courses', 'Post Type General Name', 'edd-courses' ),
            'singular_name'         => _x( 'Course', 'Post Type Singular Name', 'edd-courses' ),
            'menu_name'             => __( 'Courses', 'edd-courses' ),
            'name_admin_bar'        => __( 'Course', 'edd-courses' ),
            'archives'              => __( 'Course Archives', 'edd-courses' ),
            'attributes'            => __( 'Course Attributes', 'edd-courses' ),
            'parent_item_colon'     => __( 'Parent Course:', 'edd-courses' ),
            'all_items'             => __( 'All Courses', 'edd-courses' ),
            'add_new_item'          => __( 'Add New Course', 'edd-courses' ),
            'add_new'               => __( 'Add New', 'edd-courses' ),
            'new_item'              => __( 'New Course', 'edd-courses' ),
            'edit_item'             => __( 'Edit Course', 'edd-courses' ),
            'update_item'           => __( 'Update Course', 'edd-courses' ),
            'view_item'             => __( 'View Course', 'edd-courses' ),
            'view_items'            => __( 'View Courses', 'edd-courses' ),
            'search_items'          => __( 'Search Course', 'edd-courses' ),
            'not_found'             => __( 'Not found', 'edd-courses' ),
            'not_found_in_trash'    => __( 'Not found in Trash', 'edd-courses' ),
            'featured_image'        => __( 'Featured Image', 'edd-courses' ),
            'set_featured_image'    => __( 'Set featured image', 'edd-courses' ),
            'remove_featured_image' => __( 'Remove featured image', 'edd-courses' ),
            'use_featured_image'    => __( 'Use as featured image', 'edd-courses' ),
            'insert_into_item'      => __( 'Insert into Course', 'edd-courses' ),
            'uploaded_to_this_item' => __( 'Uploaded to this course', 'edd-courses' ),
            'items_list'            => __( 'Courses list', 'edd-courses' ),
            'items_list_navigation' => __( 'Courses list navigation', 'edd-courses' ),
            'filter_items_list'     => __( 'Filter courses list', 'edd-courses' ),
        );
        $args = array(
            'label'                 => __( 'Course', 'edd-courses' ),
            'description'           => __( 'Courses for Easy Digital Downloads', 'edd-courses' ),
            'labels'                => $labels,
            'supports'              => array( 'title', 'editor', 'thumbnail' ),
            'taxonomies'            => array( 'eddc_category' ),
            'hierarchical'          => false,
            'public'                => true,
            'show_ui'               => true,
            'show_in_menu'          => true,
            'menu_position'         => 30,
            'menu_icon'             => 'dashicons-welcome-learn-more',
            'show_in_admin_bar'     => true,
            'show_in_nav_menus'     => true,
            'can_export'            => true,
            'has_archive'           => true,
            'exclude_from_search'   => false,
            'publicly_queryable'    => true,
            'capability_type'       => 'page',
        );
        register_post_type( 'courses', $args );

    }

    private function lessons_cpt() {

        $labels = array(
            'name'                  => _x( 'Lessons', 'Post Type General Name', 'edd-courses' ),
            'singular_name'         => _x( 'Lesson', 'Post Type Singular Name', 'edd-courses' ),
            'menu_name'             => __( 'Lessons', 'edd-courses' ),
            'name_admin_bar'        => __( 'Lesson', 'edd-courses' ),
            'archives'              => __( 'Lesson Archives', 'edd-courses' ),
            'attributes'            => __( 'Lesson Attributes', 'edd-courses' ),
            'parent_item_colon'     => __( 'Parent Lesson:', 'edd-courses' ),
            'all_items'             => __( 'All Lessons', 'edd-courses' ),
            'add_new_item'          => __( 'Add New Lesson', 'edd-courses' ),
            'add_new'               => __( 'Add New', 'edd-courses' ),
            'new_item'              => __( 'New Lesson', 'edd-courses' ),
            'edit_item'             => __( 'Edit Lesson', 'edd-courses' ),
            'update_item'           => __( 'Update Lesson', 'edd-courses' ),
            'view_item'             => __( 'View Lesson', 'edd-courses' ),
            'view_items'            => __( 'View Lesson', 'edd-courses' ),
            'search_items'          => __( 'Search Lesson', 'edd-courses' ),
            'not_found'             => __( 'No lessons found', 'edd-courses' ),
            'not_found_in_trash'    => __( 'Not found in Trash', 'edd-courses' ),
            'featured_image'        => __( 'Featured Image', 'edd-courses' ),
            'set_featured_image'    => __( 'Set featured image', 'edd-courses' ),
            'remove_featured_image' => __( 'Remove featured image', 'edd-courses' ),
            'use_featured_image'    => __( 'Use as featured image', 'edd-courses' ),
            'insert_into_item'      => __( 'Insert into Lesson', 'edd-courses' ),
            'uploaded_to_this_item' => __( 'Uploaded to this Lesson', 'edd-courses' ),
            'items_list'            => __( 'Lesson list', 'edd-courses' ),
            'items_list_navigation' => __( 'Lesson list navigation', 'edd-courses' ),
            'filter_items_list'     => __( 'Filter Lesson list', 'edd-courses' ),
        );
        $args = array(
            'label'                 => __( 'Lesson', 'edd-courses' ),
            'description'           => __( 'Lesson', 'edd-courses' ),
            'labels'                => $labels,
            'supports'              => array( 'title', 'editor', 'thumbnail' ),
            'taxonomies'            => array( 'eddc_category' ),
            'hierarchical'          => false,
            'public'                => true,
            'show_ui'               => true,
            'show_in_menu'          => 'edit.php?post_type=courses',
            'menu_position'         => 30,
            'menu_icon'             => 'dashicons-welcome-learn-more',
            'show_in_admin_bar'     => true,
            'show_in_nav_menus'     => true,
            'can_export'            => true,
            'has_archive'           => true,
            'exclude_from_search'   => true,
            'publicly_queryable'    => true,
            'capability_type'       => 'page',
        );
        register_post_type( 'lesson', $args );

    }

    // Register Custom Taxonomy
    function module_tax() {

        $labels = array(
            'name'                       => _x( 'Modules', 'Taxonomy General Name', 'edd-courses' ),
            'singular_name'              => _x( 'Module', 'Taxonomy Singular Name', 'edd-courses' ),
            'menu_name'                  => __( 'Module', 'edd-courses' ),
            'all_items'                  => __( 'All Items', 'edd-courses' ),
            'parent_item'                => __( 'Parent Item', 'edd-courses' ),
            'parent_item_colon'          => __( 'Parent Item:', 'edd-courses' ),
            'new_item_name'              => __( 'New Item Name', 'edd-courses' ),
            'add_new_item'               => __( 'Add New Item', 'edd-courses' ),
            'edit_item'                  => __( 'Edit Item', 'edd-courses' ),
            'update_item'                => __( 'Update Item', 'edd-courses' ),
            'view_item'                  => __( 'View Item', 'edd-courses' ),
            'separate_items_with_commas' => __( 'Separate items with commas', 'edd-courses' ),
            'add_or_remove_items'        => __( 'Add or remove items', 'edd-courses' ),
            'choose_from_most_used'      => __( 'Choose from the most used', 'edd-courses' ),
            'popular_items'              => __( 'Popular Items', 'edd-courses' ),
            'search_items'               => __( 'Search Items', 'edd-courses' ),
            'not_found'                  => __( 'Not Found', 'edd-courses' ),
            'no_terms'                   => __( 'No items', 'edd-courses' ),
            'items_list'                 => __( 'Items list', 'edd-courses' ),
            'items_list_navigation'      => __( 'Items list navigation', 'edd-courses' ),
        );
        $args = array(
            'labels'                     => $labels,
            'hierarchical'               => true,
            'public'                     => false,
            'show_ui'                    => true,
            'show_admin_column'          => true,
            'show_in_nav_menus'          => true,
            'show_tagcloud'              => true,
        );
        register_taxonomy( 'module', array( 'lesson' ), $args );

    }
 
}

new EDDC_Post_Types();