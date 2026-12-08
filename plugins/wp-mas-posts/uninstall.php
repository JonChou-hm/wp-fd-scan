<?php
if (!defined('WP_UNINSTALL_PLUGIN')) {
    die;
}

delete_option('mas_post_general');
delete_option('mas_post_wrap');
delete_option('mas_posts_gap');
delete_option('mas_posts_column');
delete_option('mas_post_card');
delete_option('mas_post_image');
delete_option('mas_post_header');
delete_option('mas_post_avatar');
delete_option('mas_post_content');
delete_option('mas_post_cat');
delete_option('mas_post_title');
delete_option('mas_post_excerpt');
delete_option('mas_post_more');
delete_option('mas_post_footer');
delete_option('mas_posts_p_wrap');
delete_option('mas_posts_ppn');
delete_option('mas_posts_p_numbers');
delete_option('mas_posts_p_dots');
delete_option('mas_posts_p_current');