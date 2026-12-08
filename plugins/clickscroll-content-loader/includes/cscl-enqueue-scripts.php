<?php
// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotValidated
// phpcs:disable WordPress.Security.ValidatedSanitizedInput.MissingUnslash
// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/* Callback function for enqueue css and scripts */
function cscl_plugin_enqueue_scripts()
{
    // Plugin script and css
    if (!is_admin()) {
        wp_enqueue_style(
            "cscl-style",
            plugin_dir_url(__FILE__) . "../assets/css/style.css",
            [],
            "1.0.0"
        );

        wp_enqueue_style(
            "cscl-bootstrap-css",
            plugin_dir_url(__FILE__) . "../assets/bootstrap/css/bootstrap.min.css",
            [],
            "1.0.0"
        );

    }
    wp_enqueue_script(
        "cscl-custom-script",
        plugin_dir_url(__FILE__) . "../assets/js/cscl-js.js",
        ["jquery"],
        "1.0.0",
        true
    );

    // Localize the 'ajaxurl' JavaScript variable
    wp_localize_script(
    "cscl-custom-script",
    "cscl_load_more_posts_ajax",
        [
            "ajaxurl" => admin_url("admin-ajax.php"),
            "nonce"   => wp_create_nonce("cscl_frontend_nonce"),
        ]
    );
    wp_enqueue_script(
        "cscl-bootstrap-js",
        plugin_dir_url(__FILE__) . "../assets/bootstrap/js/bootstrap.min.js",
        ["jquery"],
        "1.0.0",
        true
    );

    // Retrieve the total post count
    $args = [
        "post_type" => get_option("cscl_post_type"),
        "posts_per_page" => -1, // Retrieve all posts
        "post_status" => "publish",
    ];

    $total_posts_query = new WP_Query($args);
    $total_posts = $total_posts_query->found_posts;

    $excludepost = get_option("cscl_exclude_post");
    $excludepostarray = !empty($excludepost) ? explode(",", $excludepost) : [];

    $includepost = get_option("cscl_include_post");
    $includepostarray = !empty($includepost) ? explode(",", $includepost) : [];

    $cscl_terms = get_option("cscl_terms");
    // Extract values from cscl_terms array
    $terms_values = !empty($cscl_terms)
        ? array_values($cscl_terms)
        : [];

    $cscl_vars = [
        "postType" => get_option("cscl_post_type"),
        "postTaxonomy" => get_option("cscl_taxonomy"),
        "order" => get_option("cscl_order"),
        "orderby" => get_option("cscl_orderby"),
        "cscl_exclude_post" => get_option("cscl_exclude_post"),
        "loadposts" => get_option("cscl_show_after"),
        "featureimagewidth" => get_option("cscl_featured_image_width"),
        "columns" => get_option("cscl_columns"),
        "authorpost" => get_option("cscl_author_post"),
        "loadmorecontent" => get_option("cscl_show_content"),
        "loadpostby" => get_option("cscl_trigger"),
        "loadpostviewtype" => get_option("cscl_view_type"),
        "cscl_hide_title" => get_option("cscl_hide_title"),
        "cscl_title_length" => get_option("cscl_title_length"),
        "cscl_hide_content" => get_option("cscl_hide_content"),
        "cscl_content_length" => get_option("cscl_content_length"),
        "cscl_hide_image" => get_option("cscl_hide_image"),
        "cscl_hide_category" => get_option("cscl_hide_category"),
        "cscl_hide_author" => get_option("cscl_hide_author"),
        "cscl_hide_date" => get_option("cscl_hide_date"),
        "load_more_whole_box" => get_option(
            "cscl_applied_link_on_whole_box"
        ),
        "cscl_read_more_text" => get_option("cscl_read_more_text"),
        "cscl_not_found_text" => get_option("cscl_not_found_text"),
        "cscl_featured_image_width" => get_option(
            "cscl_featured_image_width"
        ),
        "cscl_featured_image_height" => get_option(
            "cscl_featured_image_height"
        ),
        "total_posts" => $total_posts, // Add total post count
        "excludepost" => get_option("cscl_exclude_post"),
        "includepost" => get_option("cscl_include_post"),
        "authorimage" => get_option("cscl_author_image"),
        "dateimage" => get_option("cscl_date_image"),
        "loaderimage" => get_option("cscl_loader_image"),
        "showsearch" => get_option("cscl_show_search"),
        "terms" => $terms_values,
        "nonce"   => wp_create_nonce("cscl_frontend_nonce"),
        "ajaxurl" => admin_url("admin-ajax.php"),
    ];
    // Localize the script with the defined variables
    wp_localize_script("cscl-custom-script", "cscl_load_more_posts_ajax", $cscl_vars);
}

add_action("wp_enqueue_scripts", "cscl_plugin_enqueue_scripts");
/* End callback function for enqueue css and scripts */

/* Callback function for enqueue backend scripts */
function cscl_enqueue_backend_scripts($hook)
{
    wp_enqueue_script(
        "cscl-backend-scripts",
        plugin_dir_url(__FILE__) . "../assets/js/cscl-backend-scripts.js",
        ['wp-color-picker', 'jquery'],
        "1.0.0",
        true
    );
    // Localize the 'ajaxurl' JavaScript variable
    wp_localize_script(
    "cscl-backend-scripts",
    "cscl_load_more_posts_ajax_backend",
        [
            "ajaxurlbackend" => admin_url("admin-ajax.php"),
            "nonce"          => wp_create_nonce("cscl_backend_nonce"),
        ]
    );

    wp_enqueue_style(
        "cscl-bootstrap-select-min-css",
        plugin_dir_url(__FILE__) .
            "../assets/bootstrap/css/bootstrap-select.min.css",
        "1.0.0",
        true
    );
    wp_enqueue_script(
        "cscl-bootstrap-bundle-min-js",
        plugin_dir_url(__FILE__) .
            "../assets/bootstrap/js/bootstrap.bundle.min.js",
        ["jquery"],
        "1.0.0",
        true
    );
    wp_enqueue_script(
        "cscl-bootstrap-select-min-js",
        plugin_dir_url(__FILE__) .
            "../assets/bootstrap/js/bootstrap-select.min.js",
        ["jquery"],
        "1.0.0",
        true
    );

    if ( $hook == 'toplevel_page_clickscroll-content-loader-posts' ) {

    wp_enqueue_style(
        "cscl-bootstrap-css",
        plugin_dir_url(__FILE__) . "../assets/bootstrap/css/bootstrap.min.css",
        "1.0.0",
        true
    );
    
    wp_enqueue_style(
    "cscl-lmp-admin-style",
        plugin_dir_url(__FILE__) . "../assets/css/admin-style.css",
    [],
    "1.0.0"
    );
}
}
add_action("admin_enqueue_scripts", "cscl_enqueue_backend_scripts");
/* End callback function for enqueue backend scripts */
