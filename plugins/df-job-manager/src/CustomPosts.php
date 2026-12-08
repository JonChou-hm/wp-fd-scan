<?php

namespace DF_JOB_MANAGER;

/**
 * Class defines custom post types.
 */
class CustomPosts {

	protected $container;

	private $label, $args;

	public function __construct($container) {
		$this->container = $container;
	}

	// register your custom post and taxonomy here.
	public function register() {
		$postsDir = $this->container['plugin_dir'] . '/post-types';
		$taxonomiesDir = $this->container['plugin_dir'] . '/taxonomies';

		include_once $postsDir . '/df-job.php';
		include_once $taxonomiesDir . '/df-job-taxonomy.php';
	}

	// df job post callback to rewrite slug with post id prefixed.
	public function df_job_save_post_callback($post_id) {

		// verify post is not a revision
		if (!wp_is_post_revision($post_id)) {
			global $post;

			if (is_null($post) || ($post->post_type != 'df-job')) {
				return;
			}

			$post_name_prefix = sprintf('%s-', $post_id);
			if (strpos($post->post_name, $post_name_prefix) === 0) {
				//prefix already present.
				return;
			}

			// unhook this function to prevent infinite looping
			remove_action('save_post', array($this, 'df_job_save_post_callback'));

			$post_name = $post_name_prefix . sanitize_title($post->post_title);

			// update the post slug
			wp_update_post(array(
				'ID' => $post_id,
				'post_name' => $post_name,
			));

			flush_rewrite_rules();

			// re-hook this function
			add_action('save_post', array($this, 'df_job_save_post_callback'));
		}
	}

	public function job_gf_id($gf_id, $post_id) {
		$has_custom_gf = $this->has_custom_gravityform($post_id);

		if ($has_custom_gf === false) {
			return $gf_id;
		}

		return $has_custom_gf;
	}

	public function has_custom_gravityform($post_id) {
		$has_custom_gf = get_post_meta($post_id, '_enable_custom_gf', true);

		if ($has_custom_gf == 'yes') {
			return get_post_meta($post_id, '_application_gf', true);
		}

		return false;
	}
}
