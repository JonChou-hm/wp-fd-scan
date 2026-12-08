<?php
// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotValidated
// phpcs:disable WordPress.Security.ValidatedSanitizedInput.MissingUnslash
// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/* PHP function to load more posts via AJAX */
function cscl_callback()
{
    check_ajax_referer('cscl_frontend_nonce', 'nonce');

    global $post;
    $page = intval($_POST["csclpage"]);
    $loadposts = intval($_POST["loadposts"]);
    $column = intval($_POST["columns"]);
    $post_type = sanitize_text_field($_POST["post_type"]);
    $order = sanitize_text_field($_POST["order"]);
    $orderby = sanitize_text_field($_POST["orderby"]);
    $hide_title = isset($_POST["hide_title"])
        ? intval($_POST["hide_title"])
        : 0;
    $title_length = sanitize_text_field($_POST["title_length"]);
    $hide_content = isset($_POST["hide_content"])
        ? intval($_POST["hide_content"])
        : 0;
    $content_length = sanitize_text_field($_POST["content_length"]);
    $hide_image = isset($_POST["hide_image"])
        ? intval($_POST["hide_image"])
        : 0;
    $hide_author = isset($_POST["hide_author"])
        ? intval($_POST["hide_author"])
        : 0;
    $hide_date = isset($_POST["hide_date"]) ? intval($_POST["hide_date"]) : 0;
    $hide_category = isset($_POST["hide_category"])
        ? intval($_POST["hide_category"])
        : 0;
    $loadmorecontent = sanitize_text_field($_POST["loadmorecontent"]);
    $read_more_text = sanitize_text_field($_POST["read_more_text"]);
    $not_found_text = sanitize_text_field($_POST["not_found_text"]);
    $apply_link_on_box = intval($_POST["apply_link_on_box"]);
    $featureimagewidth = sanitize_text_field($_POST["featured_image_width"]);
    $featureimageheight = sanitize_text_field($_POST["featured_image_height"]);
    $view_type = sanitize_text_field($_POST["view_type"]);
    $cscl_taxonomy = sanitize_text_field($_POST["taxonomy"]);
    $author_post = isset($_POST["authorpost"])
        ? intval($_POST["authorpost"])
        : "";
    $search_text = isset($_POST["search_text"])
        ? sanitize_text_field($_POST["search_text"])
        : "";
    $terms = isset($_POST["terms"]) ? array_map("intval", $_POST["terms"]) : [];

    $date_image = esc_url_raw($_POST["date_image"]); // Retrieve the scroll image URL
    $author_image = esc_url_raw($_POST["author_image"]); // Retrieve the scroll image URL

    $excludepost = isset($_POST["excludepost"])
        ? sanitize_text_field($_POST["excludepost"])
        : "";
    $excludepostarray = !empty($excludepost) ? explode(",", $excludepost) : [];

    $includepost = isset($_POST["includepost"])
        ? sanitize_text_field($_POST["includepost"])
        : "";
    $includepostarray = !empty($includepost) ? explode(",", $includepost) : [];

    if (!empty($featureimagewidth)) {
        $imagewidth = $featureimagewidth;
    } else {
        $imagewidth = "100%";
    }

    if (!empty($featureimageheight)) {
        $imageheight = $featureimageheight;
    } else {
        $imagewidth = "auto";
    }

    if (!empty($column) && $column == "1") {
        $column_val = "col-md-12";
    } elseif (!empty($column) && $column == "2") {
        $column_val = "col-md-6";
    } elseif (!empty($column) && $column == "3") {
        $column_val = "col-md-4";
    } elseif (!empty($column) && $column == "4") {
        $column_val = "col-md-3";
    } else {
        $column_val = "col-md-12";
    }
    $offset = ($page - 1) * $loadposts;
    $args = [
        "post_type" => $post_type,
        "posts_per_page" => $loadposts,
        "order" => $order,
        "orderby" => $orderby,
        "offset" => $offset,
        "paged" => $page,
        "post_status" => "publish",
        "ignore_sticky_posts" => true,
    ];

    $args2 = [
        "post_type" => $post_type,
        "post_status" => "publish",
        "posts_per_page" => $loadposts,
        "order" => $order,
        "orderby" => $orderby,
        "offset" => $offset,
        "paged" => $page + 1,
        "ignore_sticky_posts" => true,
    ];

    if (!empty($terms)) {
    // Add filter to enforce DISTINCT in SQL
    add_filter("posts_distinct", function () {
        return "DISTINCT";
    });

    // Add custom filter for 'posts_where'
    add_filter("posts_where", function ($where) use ($terms, $cscl_taxonomy) {
        global $wpdb;

        $terms_str = implode(",", array_map("intval", (array) $terms));
        $taxonomy_conditions = "tr.term_taxonomy_id IN ({$terms_str})";

        // Add the taxonomy conditions to the `WHERE` clause
        $where .= " AND ({$taxonomy_conditions})";
        return $where;
    });

    // Add custom filter for 'posts_join'
    add_filter("posts_join", function ($join) {
        global $wpdb;
        return $join . " INNER JOIN {$wpdb->term_relationships} AS tr ON {$wpdb->posts}.ID = tr.object_id";
    });

    // Clean up the filters after the query is complete
    add_action("pre_get_posts", function () {
        remove_filter("posts_distinct", "__return_null");
        remove_filter("posts_where", "__return_null");
        remove_filter("posts_join", "__return_null");
    });
}

    if (!empty($author_post)) {
        $args["author"] = $author_post; // Filter by the selected user if specified
        $args2["author"] = $author_post;
    }

    // Check if excluded posts are provided
    if (!empty($excludepostarray)) {

        add_filter("posts_where", function ($where) use ($excludepostarray) {
            $ids = implode(",", array_map("intval", $excludepostarray));
            return $where . " AND ID NOT IN ($ids)";
        });

        // Remember to remove the filter after the query
        add_action("pre_get_posts", function () {
            remove_filter("posts_where", current_filter());
        });
    }
    // Check if included posts are provided
    if (!empty($includepostarray)) {
        $args["post__in"] = $includepostarray;
        $args2["post__in"] = $includepostarray;
    }

    if (!empty($search_text)) {
        $args["s"] = $search_text;
        $args2["s"] = $search_text;
    }
    // Remove duplicate IDs from post__not_in if they are in post__in
    if (!empty($args["post__in"]) && !empty($args["post__not_in"])) {
        add_filter("posts_where", function ($where) use (
            $includepostarray,
            $excludepostarray
        ) {
            // Filter to remove duplicates in post__not_in based on post__in
            $not_in_ids = implode(",", array_map("intval", $excludepostarray));
            $in_ids = implode(",", array_map("intval", $includepostarray));

            // Modify the WHERE clause to exclude IDs in both arrays
            return $where .
                " AND ID NOT IN ($not_in_ids) AND ID NOT IN ($in_ids)";
        });

        // Remove the filter after the query to avoid affecting subsequent queries
        add_action("pre_get_posts", function () {
            remove_filter("posts_where", "posts_where");
        });
    }
    if (!empty($args2["post__in"]) && !empty($args2["post__not_in"])) {
        add_filter("posts_where", function ($where) use (
            $includepostarray,
            $excludepostarray
        ) {
            // Filter to remove duplicates in post__not_in based on post__in
            $not_in_ids = implode(",", array_map("intval", $excludepostarray));
            $in_ids = implode(",", array_map("intval", $includepostarray));

            // Modify the WHERE clause to exclude IDs in both arrays
            return $where .
                " AND ID NOT IN ($not_in_ids) AND ID NOT IN ($in_ids)";
        });

        // Remove the filter after the query to avoid affecting subsequent queries
        add_action("pre_get_posts", function () {
            remove_filter("posts_where", "posts_where");
        });
    }

    $count = new WP_Query($args2);
    $count = $count->found_posts;

    if ($count == 0 || $count < $loadposts) {
        $inline_css = '';
        if(!empty($search_text)){
            $inline_css = ".no_project{display:block !important;} .load-more-button, .project_more_loading{display:none !important;}";
        }else{
            $inline_css = ".load-more-button, .no_project, .project_more_loading{display:none !important;}";
        }
        // For AJAX responses, output inline style properly
        printf('<style id="cscl-ajax-dynamic-inline-css">%s</style>', esc_html($inline_css));
    }

    $remaining = $count - $page * $loadposts;

    $query = new WP_Query($args);

    if ($query->have_posts()) {
        while ($query->have_posts()) {
            $query->the_post();
            $featured_img_url = get_the_post_thumbnail_url(
                get_the_ID(),
                "full"
            );
            $title = get_the_title();
            $content = get_the_content();
            $excerpt = get_the_excerpt();
            $post_link = get_the_permalink($query->ID);
            $author = get_the_author();
            $date = get_the_date();
            $taxonomy = get_the_terms($query->ID, $cscl_taxonomy);

            $output = "";
            if ($view_type == "list_view") {
                $output .=
                    '<div class="lmp-content" data-load="' .  esc_attr($remaining) . '">';
                $output .= '<div class="lmpcontentclm">';
                if ( empty($hide_image) ) {
                $output .= '<div class="post_image">';

                if (!empty($apply_link_on_box)) {
                    $output .=
                        '<a href="' .
                        esc_url(
                            $post_link,
                            "clickscroll-content-loader"
                        ) .
                        '">';
                }
                if (!$hide_image) {
                    if (!empty($featured_img_url)) {
                        $output .=
                            '<img class="postimg" src="' .
                            esc_url($featured_img_url) .
                            '" style="width:' .
                             esc_attr($imagewidth) .
                            "; height: " .
                             esc_attr($imageheight) .
                            '">';
                    } else {
                        $output .=
                            '<img class="postimg" src="' . esc_url(plugin_dir_url(__FILE__) . '../assets/images/No_Image_Available.jpg') . '" style="width:' .
                             esc_attr($imagewidth) .
                            "; height: " .
                             esc_attr($imageheight) .
                            '">';
                    }
                }
                if (!empty($apply_link_on_box)) {
                    $output .= "</a>";
                }
                $output .= "</div>";
            }
                $output .= '<div class="lmpttl">';

                if (!$hide_category) {
                    if (!empty($taxonomy)) {
                        $output .= '<div class="posttaxonomy">';
                        foreach ($taxonomy as $tax) {
                            $output .=
                                '<a href="' .
                                esc_url(
                                    get_term_link($tax),
                                    "clickscroll-content-loader"
                                ) .
                                '"><span>' .
                                esc_html($tax->name, "clickscroll-content-loader") .
                                "</span></a>";
                        }
                        $output .= "</div>";
                    }
                }

                if (!empty($apply_link_on_box)) {
                    $output .=
                        '<a href="' .
                        esc_url(
                            $post_link,
                            "clickscroll-content-loader"
                        ) .
                        '">';
                }
                if (!$hide_title) {
                    if (!empty($title)) {
                        if (!empty($title_length)) {
                            $output .=
                                "<h3>" .
                                esc_html(wp_trim_words($title, $title_length), "clickscroll-content-loader") .
                                "</h3>";
                        } else {
                            $output .= "<h3>" . esc_html($title, "clickscroll-content-loader") . "</h3>";
                        }
                    }
                }
                if (!empty($apply_link_on_box)) {
                    $output .= "</a>";
                }
                if (!$hide_author || !$hide_date) {
                    $output .= '<div class="metafield">';
                    if (!$hide_author) {
                        $author_id = get_the_author_meta("ID");
                        $author_url = get_author_posts_url($author_id);
                        if (!empty($author_image)) {
                            $output .=
                                '<a href="' .
                                esc_url(
                                    $author_url,
                                    "clickscroll-content-loader"
                                ) .
                                '"><span class="hideauthor"><img src="' .
                                esc_url(
                                    $author_image,
                                    "clickscroll-content-loader"
                                ) .
                                '">' .
                                esc_html($author, "clickscroll-content-loader") .
                                "</span></a>";
                        } else {
                            $output .=
                                '<a href="' .
                                esc_url(
                                    $author_url,
                                    "clickscroll-content-loader"
                                ) .
                                '"><span class="hideauthor"><img src="' . esc_url(plugin_dir_url(__FILE__) . '../assets/images/person.svg') . '">' .
                                esc_html($author, "clickscroll-content-loader") .
                                "</span></a>";
                        }
                    }
                    if (!empty($apply_link_on_box)) {
                        $output .=
                            '<a href="' .
                            esc_url(
                                $post_link,
                                "clickscroll-content-loader"
                            ) .
                            '">';
                    }
                    if (!$hide_date) {
                        if (!empty($date_image)) {
                            $output .=
                                '<span class="hidedate"><img src="' .
                                esc_url(
                                    $date_image,
                                    "clickscroll-content-loader"
                                ) .
                                '">' .
                                esc_html($date) .
                                "</span>";
                        } else {
                            $output .=
                                '<span class="hidedate"><img src="' . esc_url(plugin_dir_url(__FILE__) . '../assets/images/calendar3.svg') . '">' .
                                esc_html($date) .
                                "</span>";
                        }
                    }
                    if (!empty($apply_link_on_box)) {
                        $output .= "</a>";
                    }
                    $output .= "</div>";
                }
                if (!empty($apply_link_on_box)) {
                    $output .=
                        '<a href="' .
                        esc_url(
                            $post_link,
                            "clickscroll-content-loader"
                        ) .
                        '">';
                }
                if (!$hide_content) {
                    if ($loadmorecontent == "excerpt" && !empty($excerpt)) {
                        if (!empty($content_length)) {
                            $output .=
                                "<p>" .
                                esc_html(wp_trim_words($excerpt, $content_length), "clickscroll-content-loader" ) .
                                "</p>";
                        } else {
                            $output .= "<p>" . esc_html($excerpt, "clickscroll-content-loader") . "</p>";
                        }
                    }
                    if ($loadmorecontent == "content" && !empty($content)) {
                        if (!empty($content_length)) {
                            $output .=
                                "<p>" .
                                esc_html(
                                    wp_trim_words($content, $content_length), "clickscroll-content-loader"
                                ) .
                                "</p>";
                        } else {
                            $output .= "<p>" . esc_html($content, "clickscroll-content-loader") . "</p>";
                        }
                    }
                }
                if (!empty($apply_link_on_box)) {
                    $output .= "</a>";
                }
                if (!empty($read_more_text)) {
                    $output .= '<div class="readmorelink">';
                    $output .=
                        '<a class="read-more-link" href="' .
                        esc_url(
                            $post_link,
                            "clickscroll-content-loader"
                        ) .
                        '">' .
                        esc_html(
                            $read_more_text,
                            "clickscroll-content-loader"
                        ) .
                        "</a>";
                    $output .= "</div>";
                }

                $output .= "</div>";
                $output .= "</div>";
                $output .= "</div>";
                echo wp_kses_post($output);
            } elseif ($view_type == "grid_view") {
                $output =
                    '<div class="lmp-content ' .
                    $column_val .
                    '" data-load="' .
                    $remaining .
                    '">';
                $output .= '<div class="lmpcontentclm" >';

                if ( empty($hide_image) ) {
                $output .= '<div class="post_image">';

                if (!empty($apply_link_on_box)) {
                    $output .=
                        '<a href="' .
                        esc_url(
                            $post_link,
                            "clickscroll-content-loader"
                        ) .
                        '">';
                }
                if (!$hide_image) {
                    if (!empty($featured_img_url)) {
                        $output .=
                            '<img class="postimg" src="' .
                            esc_url($featured_img_url) .
                            '" style="width:' .
                             esc_attr($imagewidth) .
                            "; height: " .
                             esc_attr($imageheight) .
                            '">';
                    } else {
                        $output .=
                            '<img class="postimg" src="' . esc_url(plugin_dir_url(__FILE__) . '../assets/images/No_Image_Available.jpg') . '" style="width:' .
                             esc_attr($imagewidth) .
                            "; height: " .
                             esc_attr($imageheight) .
                            '">';
                    }
                }
                if (!empty($apply_link_on_box)) {
                    $output .= "</a>";
                }
                $output .= "</div>";
            }
                $output .= '<div class="lmpttl">';

                if (!$hide_category) {
                    if (!empty($taxonomy)) {
                        $output .= '<div class="posttaxonomy">';
                        foreach ($taxonomy as $tax) {
                            $output .=
                                '<a href="' .
                                esc_url(
                                    get_term_link($tax),
                                    "clickscroll-content-loader"
                                ) .
                                '"><span>' .
                                esc_html($tax->name, "clickscroll-content-loader") .
                                "</span></a>";
                        }
                        $output .= "</div>";
                    }
                }
                if (!empty($apply_link_on_box)) {
                    $output .=
                        '<a href="' .
                        esc_url(
                            $post_link,
                            "clickscroll-content-loader"
                        ) .
                        '">';
                }
                if (!$hide_title) {
                    if (!empty($title)) {
                        if (!empty($title_length)) {
                            $output .=
                                "<h3>" .
                                esc_html(wp_trim_words($title, $title_length), "clickscroll-content-loader") .
                                "</h3>";
                        } else {
                            $output .= "<h3>" . esc_html($title, "clickscroll-content-loader") . "</h3>";
                        }
                    }
                }
                if (!empty($apply_link_on_box)) {
                    $output .= "</a>";
                }
                if (!$hide_author || !$hide_date) {
                    $output .= '<div class="metafield">';
                    if (!$hide_author) {
                        $author_id = get_the_author_meta("ID");
                        $author_url = get_author_posts_url($author_id);
                        if (!empty($author_image)) {
                            $output .=
                                '<a href="' .
                                esc_url(
                                    $author_url,
                                    "clickscroll-content-loader"
                                ) .
                                '"><span class="hideauthor"><img src="' .
                                esc_url(
                                    $author_image,
                                    "clickscroll-content-loader"
                                ) .
                                '">' .
                                esc_html($author, "clickscroll-content-loader") .
                                "</span></a>";
                        } else {
                            $output .=
                                '<a href="' .
                                esc_url(
                                    $author_url,
                                    "clickscroll-content-loader"
                                ) .
                                '"><span class="hideauthor"><img src="' . esc_url(plugin_dir_url(__FILE__) . '../assets/images/person.svg') . '">' .
                                esc_html($author, "clickscroll-content-loader") .
                                "</span></a>";
                        }
                    }
                    if (!empty($apply_link_on_box)) {
                        $output .=
                            '<a href="' .
                            esc_url(
                                $post_link,
                                "clickscroll-content-loader"
                            ) .
                            '">';
                    }
                    if (!$hide_date) {
                        if (!empty($date_image)) {
                            $output .=
                                '<span class="hidedate"><img src="' .
                                esc_url(
                                    $date_image,
                                    "clickscroll-content-loader"
                                ) .
                                '">' .
                                esc_html($date) .
                                "</span>";
                        } else {
                            $output .=
                                '<span class="hidedate"><img src="' . esc_url(plugin_dir_url(__FILE__) . '../assets/images/calendar3.svg') . '">' .
                                esc_html($date) .
                                "</span>";
                        }
                    }
                    if (!empty($apply_link_on_box)) {
                        $output .= "</a>";
                    }
                    $output .= "</div>";
                }
                if (!empty($apply_link_on_box)) {
                    $output .=
                        '<a href="' .
                        esc_url(
                            $post_link,
                            "clickscroll-content-loader"
                        ) .
                        '">';
                }
                if (!$hide_content) {
                    if ($loadmorecontent == "excerpt" && !empty($excerpt)) {
                        if (!empty($content_length)) {
                            $output .=
                                "<p>" .
                                esc_html(
                                    wp_trim_words($excerpt, $content_length), "clickscroll-content-loader"
                                ) .
                                "</p>";
                        } else {
                            $output .= "<p>" . esc_html($excerpt, "clickscroll-content-loader") . "</p>";
                        }
                    }
                    if ($loadmorecontent == "content" && !empty($content)) {
                        if (!empty($content_length)) {
                            $output .=
                                "<p>" .
                                esc_html(
                                    wp_trim_words($content, $content_length), "clickscroll-content-loader"
                                ) .
                                "</p>";
                        } else {
                            $output .= "<p>" . esc_html($content, "clickscroll-content-loader") . "</p>";
                        }
                    }
                }
                if (!empty($apply_link_on_box)) {
                    $output .= "</a>";
                }
                if (!empty($read_more_text)) {
                    $output .= '<div class="readmorelink">';
                    $output .=
                        '<a class="read-more-link" href="' .
                        esc_url(
                            $post_link,
                            "clickscroll-content-loader"
                        ) .
                        '">' .
                        esc_html($read_more_text, "clickscroll-content-loader") .
                        "</a>";
                    $output .= "</div>";
                }
                $output .= "</div>";
                $output .= "</div>";
                $output .= "</div>";
                echo wp_kses_post($output);
            } elseif ($view_type == "both_view") {
                $output =
                    '<div class="lmp-content ' .
                    $column_val .
                    '" data-load="' .
                    $remaining .
                    '">';
                $output .= '<div class="lmpcontentclm" >';

                if ( empty($hide_image) ) {
                $output .= '<div class="post_image">';

                if (!empty($apply_link_on_box)) {
                    $output .=
                        '<a href="' .
                        esc_url(
                            $post_link,
                            "clickscroll-content-loader"
                        ) .
                        '">';
                }
                if (!$hide_image) {
                    if (!empty($featured_img_url)) {
                        $output .=
                            '<img class="postimg" src="' .
                            esc_url($featured_img_url) .
                            '" style="width:' .
                             esc_attr($imagewidth) .
                            "; height: " .
                             esc_attr($imageheight) .
                            '">';
                    } else {
                        $output .=
                            '<img class="postimg" src="' . esc_url(plugin_dir_url(__FILE__) . '../assets/images/No_Image_Available.jpg') . '" style="width:' .
                             esc_attr($imagewidth) .
                            "; height: " .
                             esc_attr($imageheight) .
                            '">';
                    }
                }
                if (!empty($apply_link_on_box)) {
                    $output .= "</a>";
                }
                $output .= "</div>";
            }
                $output .= '<div class="lmpttl">';

                if (!$hide_category) {
                    if (!empty($taxonomy)) {
                        $output .= '<div class="posttaxonomy">';
                        foreach ($taxonomy as $tax) {
                            $output .=
                                '<a href="' .
                                esc_url(
                                    get_term_link($tax),
                                    "clickscroll-content-loader"
                                ) .
                                '"><span>' .
                                esc_html($tax->name, "clickscroll-content-loader") .
                                "</span></a>";
                        }
                        $output .= "</div>";
                    }
                }
                if (!empty($apply_link_on_box)) {
                    $output .=
                        '<a href="' .
                        esc_url(
                            $post_link,
                            "clickscroll-content-loader"
                        ) .
                        '">';
                }
                if (!$hide_title) {
                    if (!empty($title)) {
                        if (!empty($title_length)) {
                            $output .=
                                "<h3>" .
                                esc_html(wp_trim_words($title, $title_length), "clickscroll-content-loader") .
                                "</h3>";
                        } else {
                            $output .= "<h3>" . esc_html($title, "clickscroll-content-loader") . "</h3>";
                        }
                    }
                }
                if (!empty($apply_link_on_box)) {
                    $output .= "</a>";
                }
                if (!$hide_author || !$hide_date) {
                    $output .= '<div class="metafield">';
                    if (!$hide_author) {
                        $author_id = get_the_author_meta("ID");
                        $author_url = get_author_posts_url($author_id);
                        if (!empty($author_image)) {
                            $output .=
                                '<a href="' .
                                esc_url(
                                    $author_url,
                                    "clickscroll-content-loader"
                                ) .
                                '"><span class="hideauthor"><img src="' .
                                esc_url(
                                    $author_image,
                                    "clickscroll-content-loader"
                                ) .
                                '">' .
                                esc_html($author, "clickscroll-content-loader") .
                                "</span></a>";
                        } else {
                            $output .=
                                '<a href="' .
                                esc_url(
                                    $author_url,
                                    "clickscroll-content-loader"
                                ) .
                                '"><span class="hideauthor"><img src="' . esc_url(plugin_dir_url(__FILE__) . '../assets/images/person.svg') . '">' .
                                esc_html($author) .
                                "</span></a>";
                        }
                    }
                    if (!empty($apply_link_on_box)) {
                        $output .=
                            '<a href="' .
                            esc_url(
                                $post_link,
                                "clickscroll-content-loader"
                            ) .
                            '">';
                    }
                    if (!$hide_date) {
                        if (!empty($date_image)) {
                            $output .=
                                '<span class="hidedate"><img src="' .
                                esc_url(
                                    $date_image,
                                    "clickscroll-content-loader"
                                ) .
                                '">' .
                                esc_html($date) .
                                "</span>";
                        } else {
                            $output .=
                                '<span class="hidedate"><img src="' . esc_url(plugin_dir_url(__FILE__) . '../assets/images/calendar3.svg') . '">' .
                                esc_html($date) .
                                "</span>";
                        }
                    }
                    if (!empty($apply_link_on_box)) {
                        $output .= "</a>";
                    }
                    $output .= "</div>";
                }
                if (!empty($apply_link_on_box)) {
                    $output .=
                        '<a href="' .
                        esc_url(
                            $post_link,
                            "clickscroll-content-loader"
                        ) .
                        '">';
                }
                if (!$hide_content) {
                    if ($loadmorecontent == "excerpt" && !empty($excerpt)) {
                        if (!empty($content_length)) {
                            $output .=
                                "<p>" .
                                esc_html(
                                    wp_trim_words($excerpt, $content_length), "clickscroll-content-loader"
                                ) .
                                "</p>";
                        } else {
                            $output .= "<p>" . esc_html($excerpt, "clickscroll-content-loader") . "</p>";
                        }
                    }
                    if ($loadmorecontent == "content" && !empty($content)) {
                        if (!empty($content_length)) {
                            $output .=
                                "<p>" .
                                esc_html(
                                    wp_trim_words($content, $content_length), "clickscroll-content-loader"
                                ) .
                                "</p>";
                        } else {
                            $output .= "<p>" . esc_html($content, "clickscroll-content-loader") . "</p>";
                        }
                    }
                }
                if (!empty($apply_link_on_box)) {
                    $output .= "</a>";
                }
                if (!empty($read_more_text)) {
                    $output .= '<div class="readmorelink">';
                    $output .=
                        '<a class="read-more-link" href="' .
                        esc_url(
                            $post_link,
                            "clickscroll-content-loader"
                        ) .
                        '">' .
                        esc_html($read_more_text, "clickscroll-content-loader") .
                        "</a>";
                    $output .= "</div>";
                }
                $output .= "</div>";
                $output .= "</div>";
                $output .= "</div>";
                echo wp_kses_post($output);
            }
        }
    } else {
        if(!empty($not_found_text)){
        echo '<div id="noproject" class="no_project">' .
            esc_html(
                $not_found_text,
                "clickscroll-content-loader"
            ) .
            "</div>";
        }else{
       echo '<div id="noproject" class="no_project">' .
            esc_html(
                $not_found_text,
                "clickscroll-content-loader"
            ) .
            "</div>";
        }
    }

    wp_reset_postdata();

    die(); // Terminate AJAX response
}

add_action("wp_ajax_cscl_load_more_posts", "cscl_callback");
add_action("wp_ajax_nopriv_cscl_load_more_posts", "cscl_callback");

/* End PHP function to load more posts via AJAX */

/* AJAX handler to fetch taxonomy options based on selected post type */

add_action("wp_ajax_cscl_get_taxonomies", "cscl_get_taxonomies_callback");
function cscl_get_taxonomies_callback()
{
    check_ajax_referer('cscl_backend_nonce', 'nonce');
    if ( ! current_user_can('manage_options') ) {
        wp_send_json_error('Unauthorized');
    }
    $post_type = sanitize_key( wp_unslash( $_POST['post_type'] ) );
    $taxonomies = get_object_taxonomies($post_type, "objects");

    $options_html =
        '<option value="">' .
        esc_html("Select Taxonomy", "clickscroll-content-loader") .
        "</option>";
    foreach ($taxonomies as $taxonomy) {
        $options_html .=
            '<option value="' .
            esc_attr($taxonomy->name, "clickscroll-content-loader") .
            '">' .
            esc_html($taxonomy->label, "clickscroll-content-loader") .
            "</option>";
    }

    wp_send_json($options_html);
}
/* End AJAX handler to fetch taxonomy options based on selected post type */

add_action("wp_ajax_cscl_get_terms", "cscl_get_terms_callback");
function cscl_get_terms_callback()
{
    check_ajax_referer('cscl_backend_nonce', 'nonce');
    if ( ! current_user_can('manage_options') ) {
        wp_send_json_error('Unauthorized');
    }
    $taxonomy = sanitize_key( wp_unslash( $_POST['taxonomy'] ) );
    $terms = get_terms(["taxonomy" => $taxonomy, "hide_empty" => false]);

    // $options_html = '';
    foreach ($terms as $term) {
        $options_html .=
            '<option value="' .
            esc_attr($term->term_id, "clickscroll-content-loader") .
            '">' .
            esc_html($term->name, "clickscroll-content-loader") .
            "</option>";
    }

    wp_send_json($options_html);
}
