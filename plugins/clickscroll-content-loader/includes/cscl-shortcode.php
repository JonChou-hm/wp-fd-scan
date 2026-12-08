<?php
/* Shortcode for ClickScroll Content Loader */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

function cscl_shortcode($atts)
{
    global $post;
    $post_type = get_option("cscl_post_type");
    $cscl_taxonomy = get_option("cscl_taxonomy");
    $load_posts_by = get_option("cscl_trigger");
    $order = get_option("cscl_order");
    $orderby = get_option("cscl_orderby");
    $column = get_option("cscl_columns");
    $show_load_more = get_option("cscl_show_after");
    $hide_title = get_option("cscl_hide_title");
    $title_length = get_option("cscl_title_length");
    $hide_content = get_option("cscl_hide_content");
    $content_length = get_option("cscl_content_length");
    $hide_image = get_option("cscl_hide_image");
    $hide_category = get_option("cscl_hide_category");
    $hide_author = get_option("cscl_hide_author");
    $hide_date = get_option("cscl_hide_date");
    $cscl_show_content = get_option("cscl_show_content");
    $applied_link_on_whole_box = get_option(
        "cscl_applied_link_on_whole_box"
    );
    $read_more_text = get_option("cscl_read_more_text");
    $load_more_text = get_option("cscl_btn_text");
    $not_found_text = get_option("cscl_not_found_text");
    $featureimagewidth = get_option("cscl_featured_image_width");
    $featureimageheight = get_option("cscl_featured_image_height");
    $view_type = get_option("cscl_view_type");
    $loader_image = get_option("cscl_loader_image");
    $author_image = get_option("cscl_author_image");
    $date_image = get_option("cscl_date_image");
    $author_post = get_option("cscl_author_post");
    $show_search = get_option("cscl_show_search");

    $excludepost = get_option("cscl_exclude_post");
    $excludepostarray = !empty($excludepost) ? explode(",", $excludepost) : [];

    $includepost = get_option("cscl_include_post");
    $includepostarray = !empty($includepost) ? explode(",", $includepost) : [];

    if ($view_type == "list_view") {
        $view_type_class = "view_list_type";
    } elseif ($view_type == "grid_view") {
        $view_type_class = "row view_grid_type";
    } else {
        $view_type_class = "row view_grid_type";
    }

    if (!empty($featureimagewidth)) {
        $imagewidth = $featureimagewidth;
    } else {
        $imagewidth = "100%";
    }

    if (!empty($featureimageheight)) {
        $imageheight = $featureimageheight;
    } else {
        $imageheight = "auto";
    }

    $atts = shortcode_atts(
        [
            "post_type" => $post_type,
            "taxonomy" => $cscl_taxonomy,
            "load_posts_by" => $load_posts_by,
            "order" => $order,
            "orderby" => $orderby,
            "column" => $column,
            "show_load_more" => $show_load_more,
            "hide_title" => $hide_title,
            "hide_content" => $hide_content,
            "hide_image" => $hide_image,
            "hide_category" => $hide_category,
            "hide_author" => $hide_author,
            "hide_date" => $hide_date,
            "applied_link_on_whole_box" => $applied_link_on_whole_box,
            "title_length" => $title_length,
        ],
        $atts
    );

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

    $cscl_terms = get_option("cscl_terms");
    $tax_query = [];
    if (!empty($cscl_terms)) {
        $tax_query[] = [
            "taxonomy" => $cscl_taxonomy,
            "field" => "term_id",
            "terms" => $cscl_terms,
            "operator" => "IN",
        ];
    }
    $paged = get_query_var("paged") ? get_query_var("paged") : 1;

    $offset = ($paged - 1) * $atts["show_load_more"];

    $args = [
        "post_type" => $atts["post_type"],
        "posts_per_page" => $atts["show_load_more"],
        "order" => $atts["order"],
        "paged" => $paged,
        "offset" => $offset,
        "orderby" => $atts["orderby"],
        "post_status" => "publish",
        "ignore_sticky_posts" => true, // Ignore sticky posts
    ];

    if (!empty($author_post)) {
        $args["author"] = $author_post; // Filter by the selected user if specified
    }

    if (!empty($excludepostarray)) {
        // Use the 'posts_join' filter to conditionally exclude posts
        add_filter("posts_where", function ($where) use ($excludepostarray) {
            $ids = implode(",", array_map("intval", $excludepostarray));
            return $where . " AND ID NOT IN ($ids)";
        });

        // Remember to remove the filter after the query
        add_action("pre_get_posts", function () {
            remove_filter("posts_where", "posts_where");
        });
    }
    // Check if included posts are provided
    if (!empty($includepostarray)) {
        $args["post__in"] = $includepostarray;
    }

    if (!empty($tax_query)) {
        // Add filter to enforce DISTINCT in SQL
        add_filter("posts_distinct", function () {
            return "DISTINCT";
        });

        add_filter("posts_where", function ($where) use ($tax_query) {
            global $wpdb;

            // Define relation ('AND' or 'OR') for combining conditions
            $relation = isset($tax_query["relation"]) && in_array($tax_query["relation"], ["AND", "OR"])
                ? $tax_query["relation"]
                : "AND";
            $taxonomy_conditions = [];

            // Start a counter for dynamic aliases
            static $tr_count = 0; 

            foreach ($tax_query as $taxonomy) {
                if (is_array($taxonomy) && isset($taxonomy["taxonomy"], $taxonomy["terms"])) {
                    $terms = implode(",", array_map("intval", (array) $taxonomy["terms"]));
                    $operator = isset($taxonomy["operator"]) && $taxonomy["operator"] === "NOT IN"
                        ? "NOT IN"
                        : "IN";

                    // Generate a unique alias for each term query
                    $alias = 'tr' . ++$tr_count; 

                    // Create condition for each taxonomy in the query, using the dynamic alias
                    $taxonomy_conditions[] = "{$alias}.term_taxonomy_id {$operator} ({$terms})";
                }
            }

            if (!empty($taxonomy_conditions)) {
                $where .= " AND (" . implode(" {$relation} ", $taxonomy_conditions) . ")";
            }

            return $where;
        });

        // Add the necessary JOIN for term_relationships with dynamic aliases
        add_filter("posts_join", function ($join) {
            global $wpdb;
            static $tr_count = 0; // To create unique aliases dynamically
            $alias = 'tr' . ++$tr_count; // Increment and create a unique alias for each join
            return $join . " INNER JOIN {$wpdb->term_relationships} AS {$alias} ON {$wpdb->posts}.ID = {$alias}.object_id";
        });

        // Clean up the filters after the query is complete
        add_action("pre_get_posts", function () {
            remove_filter("posts_distinct", "__return_null");
            remove_filter("posts_where", "__return_null");
            remove_filter("posts_join", "__return_null");
        });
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

    $query = new WP_Query($args);
    $total_posts = $query->found_posts;

    if ($query->have_posts()) {
        $output = '<div class="cscl-load-more-posts ">';
        $output .=
            '<div class="container">';
        if ($show_search):
            $output .= '<div class="search-container">';
            $output .=
                '<input type="text" id="post-search" placeholder="' .
                esc_html(
                    "Search posts by title, content, or excerpt.",
                    "clickscroll-content-loader"
                ) .
                '">';
            $output .= "</div>";
        endif;
        if ($view_type == "both_view") {
            $output .= '<div class="view-toggle-icons">';
            $output .=
                '<span class="view-icon list-view-icon"><img src="' . esc_url(plugin_dir_url(__FILE__) . '../assets/images/listview-1.png') . '" alt="List View"></span>';
            $output .=
                '<span class="view-icon grid-view-icon"><img src="' . esc_url(plugin_dir_url(__FILE__) . '../assets/images/grid-view.svg') . '" alt="Grid View"></span>';
            $output .= "</div>";
        }   
        $output .=
            '<div class="' .
            esc_attr($view_type_class) .
            '" id="ajax-posts">';

        while ($query->have_posts()) {
            $query->the_post();
            $featured_img_url = get_the_post_thumbnail_url($query->ID, "full");
            $title = get_the_title($query->ID);
            $content = get_the_content($query->ID);
            $excerpt = get_the_excerpt($query->ID);
            $post_link = get_the_permalink($query->ID);
            $author = get_the_author_meta("display_name", $query->ID);
            $date = get_the_date($query->ID);

            $taxonomy = get_the_terms($query->ID, $cscl_taxonomy);

            if ($view_type == "list_view") {
                $output .= '<div class="lmp-content">';

                $output .= '<div class="lmpcontentclm">';

                $output .= '<div class="post_image">';

                if (!empty($applied_link_on_whole_box)) {
                    $output .=
                        '<a href="' .
                        esc_url(
                            $post_link,
                            "clickscroll-content-loader"
                        ) .
                        '">';
                }
                if (!$atts["hide_image"] && !empty($featured_img_url)) {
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
                if (!empty($applied_link_on_whole_box)) {
                    $output .= "</a>";
                }

                $output .= "</div>";
                $output .= '<div class="lmpttl">';

                if (!$atts["hide_category"] && !empty($taxonomy)) {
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

                if (!empty($applied_link_on_whole_box)) {
                    $output .=
                        '<a href="' .
                        esc_url(
                            $post_link,
                            "clickscroll-content-loader"
                        ) .
                        '">';
                }
                if (!$atts["hide_title"] && !empty($title)) {
                    if (!empty($title_length)) {
                        $output .=
                            "<h3>" .
                            esc_html(wp_trim_words($title, $title_length), "clickscroll-content-loader") .
                            "</h3>";
                    } else {
                        $output .= "<h3>" . esc_html($title, "clickscroll-content-loader") . "</h3>";
                    }
                }
                if (!empty($applied_link_on_whole_box)) {
                    $output .= "</a>";
                }

                if (!$atts["hide_author"] || !$atts["hide_date"]) {
                    $output .= '<div class="metafield">';
                    if (!$atts["hide_author"]) {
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
                    if (!empty($applied_link_on_whole_box)) {
                        $output .=
                            '<a href="' .
                            esc_url(
                                $post_link,
                                "clickscroll-content-loader"
                            ) .
                            '">';
                    }
                    if (!$atts["hide_date"]) {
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
                    if (!empty($applied_link_on_whole_box)) {
                        $output .= "</a>";
                    }
                    $output .= "</div>";
                }

                if (!empty($applied_link_on_whole_box)) {
                    $output .=
                        '<a href="' .
                        esc_url(
                            $post_link,
                            "clickscroll-content-loader"
                        ) .
                        '">';
                }
                if (!$atts["hide_content"]) {
                    if (
                        $cscl_show_content == "excerpt" &&
                        !empty($excerpt)
                    ) {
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
                    if (
                        $cscl_show_content == "content" &&
                        !empty($content)
                    ) {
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
                if (!empty($applied_link_on_whole_box)) {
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
            } elseif ($view_type == "grid_view") {
                $output .= '<div class="lmp-content ' . esc_attr($column_val) . '">';
                $output .= '<div class="lmpcontentclm">';
                $output .= '<div class="post_image">';

                if (!empty($applied_link_on_whole_box)) {
                    $output .=
                        '<a href="' .
                        esc_url(
                            $post_link,
                            "clickscroll-content-loader"
                        ) .
                        '">';
                }
                if (!$atts["hide_image"] && !empty($featured_img_url)) {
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
                if (!empty($applied_link_on_whole_box)) {
                    $output .= "</a>";
                }

                $output .= "</div>";
                $output .= '<div class="lmpttl">';

                if (!$atts["hide_category"] && !empty($taxonomy)) {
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

                if (!empty($applied_link_on_whole_box)) {
                    $output .=
                        '<a href="' .
                        esc_url(
                            $post_link,
                            "clickscroll-content-loader"
                        ) .
                        '">';
                }
                if (!$atts["hide_title"] && !empty($title)) {
                    if (!empty($title_length)) {
                        $output .=
                            "<h3>" .
                            esc_html(wp_trim_words($title, $title_length), "clickscroll-content-loader") .
                            "</h3>";
                    } else {
                        $output .= "<h3>" . esc_html($title, "clickscroll-content-loader") . "</h3>";
                    }
                }
                if (!empty($applied_link_on_whole_box)) {
                    $output .= "</a>";
                }

                if (!$atts["hide_author"] || !$atts["hide_date"]) {
                    $output .= '<div class="metafield">';
                    if (!$atts["hide_author"]) {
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
                    if (!empty($applied_link_on_whole_box)) {
                        $output .=
                            '<a href="' .
                            esc_url(
                                $post_link,
                                "clickscroll-content-loader"
                            ) .
                            '">';
                    }
                    if (!$atts["hide_date"]) {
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
                    if (!empty($applied_link_on_whole_box)) {
                        $output .= "</a>";
                    }
                    $output .= "</div>";
                }

                if (!empty($applied_link_on_whole_box)) {
                    $output .=
                        '<a href="' .
                        esc_url(
                            $post_link,
                            "clickscroll-content-loader"
                        ) .
                        '">';
                }
                if (!$atts["hide_content"]) {
                    if (
                        $cscl_show_content == "excerpt" &&
                        !empty($excerpt)
                    ) {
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
                    if (
                        $cscl_show_content == "content" &&
                        !empty($content)
                    ) {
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
                if (!empty($applied_link_on_whole_box)) {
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
            } elseif ($view_type == "both_view") {
                $output .= '<div class="lmp-content ' . esc_attr($column_val) . '">';
                $output .= '<div class="lmpcontentclm">';
                $output .= '<div class="post_image">';

                if (!empty($applied_link_on_whole_box)) {
                    $output .=
                        '<a href="' .
                        esc_url(
                            $post_link,
                            "clickscroll-content-loader"
                        ) .
                        '">';
                }
                if (!$atts["hide_image"] && !empty($featured_img_url)) {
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
                if (!empty($applied_link_on_whole_box)) {
                    $output .= "</a>";
                }

                $output .= "</div>";
                $output .= '<div class="lmpttl">';

                if (!$atts["hide_category"] && !empty($taxonomy)) {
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

                if (!empty($applied_link_on_whole_box)) {
                    $output .=
                        '<a href="' .
                        esc_url(
                            $post_link,
                            "clickscroll-content-loader"
                        ) .
                        '">';
                }
                if (!$atts["hide_title"] && !empty($title)) {
                    if (!empty($title_length)) {
                        $output .=
                            "<h3>" .
                            esc_html(wp_trim_words($title, $title_length), "clickscroll-content-loader") .
                            "</h3>";
                    } else {
                        $output .= "<h3>" . esc_html($title, "clickscroll-content-loader") . "</h3>";
                    }
                }
                if (!empty($applied_link_on_whole_box)) {
                    $output .= "</a>";
                }

                if (!$atts["hide_author"] || !$atts["hide_date"]) {
                    $output .= '<div class="metafield">';
                    if (!$atts["hide_author"]) {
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
                    if (!empty($applied_link_on_whole_box)) {
                        $output .=
                            '<a href="' .
                            esc_url(
                                $post_link,
                                "clickscroll-content-loader"
                            ) .
                            '">';
                    }
                    if (!$atts["hide_date"]) {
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
                    if (!empty($applied_link_on_whole_box)) {
                        $output .= "</a>";
                    }
                    $output .= "</div>";
                }

                if (!empty($applied_link_on_whole_box)) {
                    $output .=
                        '<a href="' .
                        esc_url(
                            $post_link,
                            "clickscroll-content-loader"
                        ) .
                        '">';
                }
                if (!$atts["hide_content"]) {
                    if (
                        $cscl_show_content == "excerpt" &&
                        !empty($excerpt)
                    ) {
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
                    if (
                        $cscl_show_content == "content" &&
                        !empty($content)
                    ) {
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
                if (!empty($applied_link_on_whole_box)) {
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
            }

        }

        $output .= "</div></div></div>";

        $output .= '<div id="loading-indicator" style="display: none;">';
        $output .=
            '<img src="' . esc_url(plugin_dir_url(__FILE__) . '../assets/images/loader.gif') . '" alt="Loading..." />';
        $output .= "</div>";

        // Add the "Load More" button
        if ($atts["load_posts_by"] == "click") {
            if ($total_posts > $show_load_more) {
                $output .= '<div class="text-center loadmorebtn">';

                if (!empty($load_more_text)) {
                    $output .=
                        '<button class="load-more-button btn btn-primary" data-show="' . esc_attr($atts["show_load_more"]) .
                        '">' .
                        esc_html(
                            $load_more_text,
                            "clickscroll-content-loader"
                        ) .
                        "</button>";
                } else {
                    $output .=
                        '<button class="load-more-button btn btn-primary" data-show="' . esc_attr($atts["show_load_more"]) .
                        '">' .
                        esc_html(
                            "Load More",
                            "clickscroll-content-loader"
                        ) .
                        "</button>";
                }
            }

            $output .= "</div>";
        }
        if ($atts["load_posts_by"] == "scroll") {
            $output .=
                '<div class="project_more_loading text-center" style="display: none;">';
            if (!empty($loader_image)) {
                $output .= '<img src="' . esc_url($loader_image) . '"   />';
            } else {
                $output .=
                    '<img src="' . esc_url(plugin_dir_url(__FILE__) . '../assets/images/projects-new-loader.svg') . '" />';
            }

            $output .= "</div>";
        }

        return $output;
    } else {

        if(!empty($not_found_text)){
        $output = '<div class="cscl-load-more-posts notfound"><div class="container"><div id="noproject" class="no_project">' .
            esc_html(
                $not_found_text,
                "clickscroll-content-loader"
            ) .
            "</div></div></div>";
        }else{
        $output = '<div class="cscl-load-more-posts notfound"><div class="container"><div id="noproject" class="no_project">' .
            esc_html(
                "No results found.",
                "clickscroll-content-loader"
            ) .
            "</div></div></div>";
        }

            return $output;
    }

    wp_reset_postdata();
}

add_shortcode("clickscroll-content-loader", "cscl_shortcode");
/* End shortcode for ClickScroll Content Loader */
