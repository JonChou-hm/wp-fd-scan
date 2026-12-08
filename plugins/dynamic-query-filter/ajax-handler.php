<?php
// Register AJAX actions for authenticated and non-authenticated users
add_action('wp_ajax_get_posts_by_type', 'wpdqf_handle_get_posts_by_type'); // Authenticated users
add_action('wp_ajax_nopriv_get_posts_by_type', 'wpdqf_handle_get_posts_by_type'); // Non-authenticated users

// Function to handle the AJAX request
if (!function_exists('wpdqf_handle_get_posts_by_type')) {
    function wpdqf_handle_get_posts_by_type() {
        // Check if the post type is provided in the AJAX request
        if (!isset($_POST['post_type'])) {
            // Return an error if no post type is provided
            wp_send_json_error('No post type provided');
        }

        // Sanitize the input to prevent malicious code execution
        $post_type = sanitize_text_field( wp_unslash( $_POST['post_type'] ) );


        // Call the function to get the available posts of the provided post type
        $posts = wpdqf_get_available_posts($post_type);

        // Send the posts as a JSON response
        wp_send_json($posts);
    }
}

// Function to get posts for the SELECT2 control
if (!function_exists('wpdqf_get_available_posts')) {
    function wpdqf_get_available_posts($post_type) {
        // Define query arguments to fetch posts of the specified post type
        $args = [
            'post_type'      => $post_type, // Use the provided post type
            'posts_per_page' => -1,         // Fetch all posts of this type
            'post_status'    => 'publish',  // Only include published posts
        ];

        // Retrieve the posts using get_posts function
        $posts = get_posts($args);

        // Initialize an empty array to hold the options
        $options = [];

        // Loop through each post and add its ID and title to the options array
        foreach ($posts as $post) {
            $options[$post->ID] = $post->post_title;
        }

        // Return the options array with post IDs and titles
        return $options;
    }
}

// Function to get categories for the SELECT2 control based on post type and taxonomy
if (!function_exists('wpdqf_get_categories_options')) {
    function wpdqf_get_categories_options($post_type, $taxonomy = 'category') {
        // Define query arguments to fetch categories based on the specified taxonomy
        $args = [
            'taxonomy'   => $taxonomy,     // Use the provided taxonomy (default is 'category')
            'post_type'  => $post_type,    // Use the provided post type
            'posts_per_page' => -1,        // Fetch all posts of this type
            'post_status'    => 'publish', // Only include published posts
        ];

        // Retrieve the terms (categories) using get_terms function
        $categories = get_terms($args);

        // Initialize an empty array to hold the category options
        $options = [];

        // Loop through each category and add its ID and name to the options array
        foreach ($categories as $category) {
            $options[$category->ID] = $category->name;
        }

        // Return the options array with category IDs and names
        return $options;
    }
}

?>
