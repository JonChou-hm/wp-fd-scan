<?php

/*
* Widget Name: Dynamic Query Filter
* Short Description: DQF can filter the post by categories and authors, and main important feature you can use ACF relationship field name to filter the posts
*/

// Include the AJAX handler for post type control
require "ajax-handler.php";

// Prevent direct access to the file
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly


class WPDQF_My_Custom_Widget extends \Elementor\Widget_Base {

    // Get the widget name (unique identifier)
    public function get_name() {
        return 'Hello World'; // This should be a unique identifier
    }

    // Get the widget title (shown in Elementor editor)
    public function get_title() {
        return __('Dynamic Query Filter', 'dynamic-query-filter');
    }

    // Get the widget icon (shown in Elementor editor)
    public function get_icon() {
        return 'eicon-bullet-list'; // Uses Elementor's built-in icon class
    }

    // Get the categories (to organize the widget in Elementor)
    public function get_categories() {
        return ['basic']; // Widget will appear in the 'basic' category in Elementor
    }

    // Register the widget controls (content and style tabs)
    protected function _register_controls() {
        // Content control settings (found in content_tab.php)
        require 'includes/tabs/content_tab.php';

        // Style control settings (found in style_tab.php)
        require 'includes/tabs/style_tab.php';
    }

    // Fetch available custom post types to be used in the widget
    private function wpdqf_get_available_custom_post_types() {
        // Get all public post types
        $post_types = get_post_types(['public' => true], 'objects');
        $options_type = [];

        // Loop through the post types and add them to the options array
        foreach ($post_types as $post_type) {
            $options_type[$post_type->name] = $post_type->label;
        }

        return $options_type;
    }

    // Fetch available categories for filtering posts
    protected function wpdqf_get_category_options() {
        // Get all terms in the 'category' taxonomy
        $categories = get_terms([
            'taxonomy'   => 'category', // Change to your custom taxonomy if needed
            'hide_empty' => false, // Include categories without posts
        ]);

        $options = [
            'all' => __('All Categories', 'dynamic-query-filter') // Default option: all categories
        ];

        // Loop through the categories and add them to the options array
        foreach ($categories as $category) {
            $options[$category->term_id] = $category->name;
        }

        return $options;
    }

    // Fetch available authors for filtering posts
    protected function wpdqf_get_author_options() {
        // Get all users who are authors
        $authors = get_users([
            'who' => 'authors',
            'has_published_posts' => true, // Only show authors with published posts
        ]);

        $options = [
            'all' => __('All Authors', 'dynamic-query-filter') // Default option: all authors
        ];

        // Loop through the authors and add them to the options array
        if (!empty($authors)) {
            foreach ($authors as $author) {
                $options[$author->ID] = $author->display_name;
            }
        }

        return $options;
    }

    // Render the widget output in the frontend
    protected function render() {
        // Get widget data and generate a unique ID for each widget instance
        $widget = $this->get_data();
        $unique_id = $widget['id'];

        // Inline styles for the widget
        ?>
        <style>
            .single-post {
                width: 100%;
                display: flex;
                align-items: center; /* Vertically align the image and list */
                gap: 10px; /* Adds some space between the image and the post list */
            }
            .post-list {
                width: 100%;
            }
            .posts-list {
                width: 100%;
            }
            .single-post .image {
                display: flex;
                justify-content: center;
                align-items: center;
                width: 100px; /* Set width for the container */
                height: 60px; /* Set height for the container */
            }
            .list_icon i {
                display: flex;
                justify-content: center;
                margin-left: 10px;
            }
        </style>
        <?php

        // Retrieve settings from Elementor's editor
        $settings = $this->get_settings_for_display();
        $title_text = $settings['title'];
        $title_color = $settings['title_color'];
        $short_desc = $settings['short_desc'];
        $column = $settings['column'];
        $post_list_color = $settings['post_list_color'];
        $post_list_hover_color = $settings['post_list_hover_color'];
        $post_query = $settings['query_id'];
        $border_color = $settings['border_color'];
        $border_width = $settings['border_width'];
        $border_style = $settings['border_style'];
        $alignment = $settings['alignment'];

        // Include a separate file for more complex rendering logic
        require 'src/eqp.php';
    }

    // Elementor editor live preview template
    protected function _content_template() {
        ?>
        <div class="my-widget-content">
            <p class="my-widget-text">{{{ settings.title }}}</p> <!-- Display widget title -->
        </div>
        <?php
    }
}
?>
