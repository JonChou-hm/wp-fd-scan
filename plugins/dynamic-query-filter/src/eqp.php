<?php
     if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly 
     
    // Get the ACF field value for post query
    $posts = get_field($post_query);  // getting the ACF field name
    $Cat_posts = $settings['category_filter']; // Category filter from Elementor settings
    $auth_posts = $settings['author_filter']; // Author filter from Elementor settings
    $select_post_type = $settings['select_post_type']; // Post type selected from Elementor settings
    $list_per_page = $settings['posts_per_page_list']; // Number of posts per page from settings
    $current_post_id = get_the_ID(); // Get the current post ID
    $post_image = get_the_post_thumbnail_url( $current_post_id, 'full' ); // Get featured image URL for the current post
    $icon_class = $settings['icon']; // Get the icon class, with a fallback if no icon is set

 // If ACF posts are available and they are an array
if ($posts && is_array($posts)) {
    // Set up query args to retrieve only the posts listed in the ACF field
    $args = array(
        'post_type' => $select_post_type,
        'posts_per_page' => $list_per_page,
        'post__in' => $posts, // Include only posts from the ACF field
        // Avoid using 'post__not_in' unless necessary
    );

    if (!empty($exclude)) {
        $args['post__not_in'] = $exclude; // Exclude the current post or others if necessary
    }
}

// If category filter is applied and is not "all"
else if (!empty($Cat_posts) && $Cat_posts !== "all") {
    $args = array(
        'post_type' => $select_post_type,
        'posts_per_page' => $list_per_page,
        'tax_query' => array(
            array(
                'taxonomy' => 'category', // Adjust taxonomy if using a custom one
                'field'    => 'term_id',
                'terms'    => $Cat_posts, // Categories selected in Elementor control
                'operator' => 'IN' // Ensure we include posts with the specified categories
            ),
        ),
    );

    if (!empty($current_post_id)) {
        $args['post__not_in'] = array($current_post_id); // Exclude the current post
    }
}

// If author filter is applied and is not "all"
else if (!empty($auth_posts) && $auth_posts !== "all") {
    $args = array(
        'post_type' => $select_post_type,
        'posts_per_page' => $list_per_page,
        'tax_query' => array(
            array(
                'taxonomy' => 'author', // Assuming 'author' is set as a custom taxonomy
                'field'    => 'term_id', // Filter by term_id
                'terms'    => $auth_posts, // Selected authors from Elementor control
                'operator' => 'IN' // Ensure we include posts with the selected authors
            ),
        ),
    );

    if (!empty($current_post_id)) {
        $args['post__not_in'] = array($current_post_id); // Exclude the current post
    }
}

// If no ACF posts or filters are applied, use the default query
else {
    $args = array(
        'public' => true,
        'post_type' => $select_post_type, // Allow querying any post type
        'posts_per_page' => $list_per_page, // Number of posts per page
    );
}


?>
<!-- Header section for post listing -->
<div class="title-container">
    <div class="title-class-name"> <?php echo esc_html($title_text); ?></div> <!-- Display title -->
    <div class="text-class-name"> <?php echo esc_html($short_desc); ?></div> <!-- Display short description -->
    <?php

    // Run the WP_Query with the built $args
    $query = new \WP_Query($args);
    if ($query->have_posts()) { ?>
</div>

<!-- Post listing section -->
<div class="post-list">
    <div class="post-container" style="display: grid; grid-template-columns: repeat(<?php echo esc_html($column); ?>, 1fr)"> <!-- Grid layout -->
    <?php
    // Loop through each post
    while ($query->have_posts()) {
        $query->the_post(); // Set up post data for each post
        ?>
        <div class="single-post">
            <div class="list_icon">
                <a href="<?php echo esc_url(get_permalink()); ?>"> <!-- Link to post -->
                <?php if ('yes' === $settings['show_icon']) : ?> <!-- Check if icon should be displayed -->
                    <i class="<?php echo esc_html($icon_class); ?>"></i> <!-- Display the icon -->
                <?php endif; ?>
                </a>
            </div>
            <div class="posts-list">
                <a class='list-class-name' href="<?php echo esc_url(get_permalink()); ?>"> <!-- Link to post title -->
                    <?php echo esc_html(get_the_title()); ?> <!-- Display post title -->
                </a>
            </div>
        </div>
    <?php
    } ?>
    </div> <!-- End of grid layout -->
</div>
<?php
    // Reset the post data to avoid conflicts
    wp_reset_postdata(); 
    }
    else {
        // If no posts found, display this message
        echo 'No posts found.';
    }
?>
