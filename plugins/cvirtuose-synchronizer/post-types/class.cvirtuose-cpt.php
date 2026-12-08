<?php

if (!class_exists('CVirtuose_Post_Type')) {
    class CVirtuose_Post_Type
    {
        function __construct()
        {
            add_action('init', [$this, 'create_post_type']);
            add_action('add_meta_boxes', [$this, 'create_meta_boxes']);
        }

        /**
         * Function used to create a new content post type for Wordpress.
         * @return void
         */
        public function create_post_type()
        {
            $labels = [
                'name' => _x('Job Offers', 'Post type singular name', 'textdomain'),
                'singular_name' => _x('Job Offer', 'Post type singular name', 'textdomain'),
            ];

            $args = [
                'labels' => $labels,
                'public' => true,
                'publicly_queryable' => true,
                'show_ui' => true,
                'show_in_menu' => true,
                'query_var' => true,
                'rewrite' => array('slug' => 'job-offers'),
                'has_archive' => false,
                'hierarchical' => false,
                'supports' => ['title', 'editor',],
                'menu_position' => 5,
                'show_in_admin_bar' => true,
                'can_export' => true,
                'exclude_from_search' => false,
                'show_in_rest' => true,
                'menu_icon' => 'dashicons-list-view',
                //'register_meta_box_cb' => [$this, 'create_meta_boxes']
            ];

            register_post_type('job_offer', $args);
        }

        public function create_meta_boxes()
        {
            add_meta_box(
                'cvirtuose_meta_box',
                "Link Options",
                [$this, 'add_inner_meta_boxes'],
                'job_offer',
                'normal',
                'high'
            );
        }

        public function add_inner_meta_boxes($post)
        {

        }
    }
}