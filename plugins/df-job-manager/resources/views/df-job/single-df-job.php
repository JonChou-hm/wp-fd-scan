<?php
if (!defined('ABSPATH')) {
	exit;
}
// Exit if accessed directly

get_header();
echo apply_filters('df_job_post_header', '');
echo do_shortcode('[df-job][/df-job]');
get_footer();
