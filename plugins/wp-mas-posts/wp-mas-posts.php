<?php
/**
 * Plugin Name: WP Mas Posts
 * Version: 1.0
 * Plugin URI:
 * Description: Easily create, design and change your posts or blogs.
 * Author: WP Mas
 * Author URI:
 * Text Domain: wp-mas-posts
 * Domain Path: /languages/
 */

if (!defined('ABSPATH')) {
    die;
}

define('WPMP_PLUGIN_PATH', plugin_dir_path(__FILE__));
define('WPMP_INCLUDES_PATH', plugin_dir_path(__FILE__) . '/includes/');
define('WPMP_ADMIN_PATH', plugin_dir_path(__FILE__) . '/admin/');
define('WPMP_ADMIN_URL', plugin_dir_url(__FILE__) . '/admin/');
define('WPMP_PUBLIC_PATH', plugin_dir_path(__FILE__) . '/public/');
define('WPMP_PUBLIC_URL', plugin_dir_url(__FILE__) . '/public/');

include WPMP_INCLUDES_PATH . 'admin/menu-page.php';
include WPMP_INCLUDES_PATH . 'options.php';

/**
 * Load plugin textdomain.
 */
function wpmp_load_text_domain() {
    load_plugin_textdomain('wp-mas-posts', false, dirname(plugin_basename(__FILE__) ) . '/languages');
}
add_action('plugins_loaded', 'wpmp_load_text_domain');

/**
 * Enqueue admin script and styles
 */
function wpmp_admin_enqueue_scripts($hook) {
    global $general_page_hook, $options_page_hook, $information_page_hook;

    $allowed = array($general_page_hook, $options_page_hook, $information_page_hook);

    if (in_array($hook, $allowed)) {
        wp_enqueue_style('wpmp-admin-style', WPMP_ADMIN_URL . 'css/style.css');
    }
}
add_action('admin_enqueue_scripts', 'wpmp_admin_enqueue_scripts');

/**
 * Enqueue posts script and styles
 */
function wpmp_enqueue_scripts() {
    wp_enqueue_style('wpmp-bootstrap-grid', WPMP_PUBLIC_URL . 'css/bootstrap-grid.min.css');
}
add_action('wp_enqueue_scripts', 'wpmp_enqueue_scripts');

/**
 * Add posts styles in head tag
 */
function wpmp_add_posts_styles() {
    include WPMP_PUBLIC_PATH . 'style.php';
}
add_filter('wp_head', 'wpmp_add_posts_styles');

/**
 * Avoid negative numbers
 *
 * @param int $number
 *
 * @return int Non-negative integer
 */
function wpmp_number($number) {
    $val = '';

    if ($number > -1) {
        $val = intval($number);
    }

    return $val;
}

/**
 * Add posts shortcode
 */
function wpmp_posts_shortcode() {
    ob_start();

    if (is_home() or is_page()) {
        include(WPMP_PUBLIC_PATH . 'posts.php');
    } else {
        include(WPMP_PUBLIC_PATH . 'general-posts.php');
    }

    return ob_get_clean();
}
add_shortcode('wp_mas_posts', 'wpmp_posts_shortcode');

/**
 * Post excerpt words limit
 */
function wpmp_excerpt_words_limit($length) {
    $post_excerpt = wpmp_excerpt_options();

    return $post_excerpt['words_limit'];
}
add_filter('excerpt_length', 'wpmp_excerpt_words_limit', 999);

/**
 * Posts pagination
 */
function wpmp_posts_pagination($current_page, $total_pages, $prev_next = false) {
    $ppn = wpmp_pagination_options('ppn');
    $ends_count = 1;
    $middle_count = 1;
    $dots = false;

    if ($prev_next and $current_page and 1 < $current_page) {
        echo '<a class="prev" href="'.esc_attr(add_query_arg('wpmp_pn', $current_page - 1)).'">'.$ppn['prev_text'].'</a>';
    }

    for ($i = 1; $i <= $total_pages; $i++) {
        if ($i == $current_page) {
            echo '<span class="current page-numbers">' . $i . '</span>';

            $dots = true;
        } else {
            if ($i <= $ends_count or ($current_page and $i >= $current_page - $middle_count and $i <= $current_page + $middle_count) or $i > $total_pages - $ends_count) {
                echo ' <a class="page-numbers" href="'.esc_attr(add_query_arg(array('wpmp_pn' => $i))).'">' . $i . '</a> ';

                $dots = true;
            } elseif ($dots) {
                echo '<span class="dots page-numbers">…</span>';

                $dots = false;
            }
        }
    }

    if ($prev_next and $current_page and ($current_page < $total_pages or -1 == $total_pages)) {
        echo '<a class="next" href="'.esc_attr(add_query_arg('wpmp_pn', $current_page + 1)).'">'.$ppn['next_text'].'</a>';
    }
}