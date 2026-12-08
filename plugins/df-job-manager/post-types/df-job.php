<?php

function df_job_init() {
	register_post_type('df-job', array(
		'labels' => array(
			'name' => __('Jobs', 'df-job-manager'),
			'singular_name' => __('Job', 'df-job-manager'),
			'all_items' => __('All Jobs', 'df-job-manager'),
			'new_item' => __('New Job', 'df-job-manager'),
			'add_new' => __('Add New', 'df-job-manager'),
			'add_new_item' => __('Add New Job', 'df-job-manager'),
			'edit_item' => __('Edit Job', 'df-job-manager'),
			'view_item' => __('View Job', 'df-job-manager'),
			'search_items' => __('Search Jobs', 'df-job-manager'),
			'not_found' => __('No Jobs found', 'df-job-manager'),
			'not_found_in_trash' => __('No Jobs found in trash', 'df-job-manager'),
			'parent_item_colon' => __('Parent Job', 'df-job-manager'),
			'menu_name' => __('Jobs', 'df-job-manager'),
		),
		'public' => true,
		'hierarchical' => false,
		'show_ui' => true,
		'show_in_nav_menus' => true,
		'supports' => array('title', 'editor'),
		'has_archive' => true,
		'rewrite' => array(
			'slug' => 'jobs',
		),
		'query_var' => true,
		'menu_icon' => 'dashicons-admin-post',
		'show_in_rest' => true,
		'rest_base' => 'df-job',
		'rest_controller_class' => 'WP_REST_Posts_Controller',
	));

	// Post Status
	register_post_status('queued', array(
		'label' => _x('Queued', 'post status label', 'plugin-domain'),
		'public' => false,
		'internal' => true,
		'exclude_from_search' => false,
		'label_count' => _n_noop('Queued <span class="count">(%s)</span>', 'Queued <span class="count">(%s)</span>', 'plugin-domain'),
		'post_type' => array('df-job'),
		'show_in_admin_all_list' => true,
		'show_in_admin_status_list' => true,
		'show_in_metabox_dropdown' => true,
		'show_in_inline_dropdown' => true,
		'dashicon' => 'dashicons-yes',
	));

	register_post_status('expired', array(
		'label' => _x('Expired', 'post status label', 'plugin-domain'),
		'public' => true,
		'label_count' => _n_noop('Expired <span class="count">(%s)</span>', 'Expired <span class="count">(%s)</span>', 'plugin-domain'),
		'post_type' => array('df-job'),
		'show_in_admin_all_list' => true,
		'show_in_admin_status_list' => true,
		'show_in_metabox_dropdown' => true,
		'show_in_inline_dropdown' => true,
		'dashicon' => 'dashicons-yes',
	));

}
add_action('init', 'df_job_init', 100);

function df_job_updated_messages($messages) {
	global $post;

	$permalink = get_permalink($post);

	$messages['df-job'] = array(
		0 => '', // Unused. Messages start at index 1.
		1 => sprintf(__('Job updated. <a target="_blank" href="%s">View Job</a>', 'df-job-manager'), esc_url($permalink)),
		2 => __('Custom field updated.', 'df-job-manager'),
		3 => __('Custom field deleted.', 'df-job-manager'),
		4 => __('Job updated.', 'df-job-manager'),
		/* translators: %s: date and time of the revision */
		5 => isset($_GET['revision']) ? sprintf(__('Job restored to revision from %s', 'df-job-manager'), wp_post_revision_title((int) $_GET['revision'], false)) : false,
		6 => sprintf(__('Job published. <a href="%s">View Job</a>', 'df-job-manager'), esc_url($permalink)),
		7 => __('Job saved.', 'df-job-manager'),
		8 => sprintf(__('Job submitted. <a target="_blank" href="%s">Preview Job</a>', 'df-job-manager'), esc_url(add_query_arg('preview', 'true', $permalink))),
		9 => sprintf(__('Job scheduled for: <strong>%1$s</strong>. <a target="_blank" href="%2$s">Preview Job</a>', 'df-job-manager'),
			// translators: Publish box date format, see http://php.net/date
			date_i18n(__('M j, Y @ G:i'), strtotime($post->post_date)), esc_url($permalink)),
		10 => sprintf(__('Job draft updated. <a target="_blank" href="%s">Preview Job</a>', 'df-job-manager'), esc_url(add_query_arg('preview', 'true', $permalink))),
	);

	return $messages;
}
add_filter('post_updated_messages', 'df_job_updated_messages');
