<?php

namespace DF_JOB_MANAGER;

/**
 *
 */
class Template {

	protected $container;
	protected $baseDir;

	public function __construct($container) {
		$this->container = $container;
		$this->baseDir = $container['plugin_dir'] . '/resources/views/df-job/';
	}

	public function template_include($template) {
		// By default search in df-jobs directory of child theme.
		$template_path = apply_filters('kbe_template_path', 'df-jobs/');

		$find = array();
		$file = '';

		if (is_single() && get_post_type() == 'df-job') {
			$file = 'single-df-job.php';
			$find[] = $file;
			$find[] = $template_path . $file;
		}
		// elseif (is_tax('kbe_taxonomy') || is_tax('kbe_tags')) {
		// 	$term = get_queried_object();

		// 	if (is_tax('kbe_taxonomy') || is_tax('kbe_tags')) {
		// 		$file = 'taxonomy-' . $term->taxonomy . '.php';
		// 	} else {
		// 		$file = 'archive.php';
		// 	}

		// 	$find[] = 'taxonomy-' . $term->taxonomy . '-' . $term->slug . '.php';
		// 	$find[] = $template_path . 'taxonomy-' . $term->taxonomy . '-' . $term->slug . '.php';
		// 	$find[] = 'taxonomy-' . $term->taxonomy . '.php';
		// 	$find[] = $template_path . 'taxonomy-' . $term->taxonomy . '.php';
		// 	$find[] = $file;
		// 	$find[] = $template_path . $file;
		// }
		elseif (is_post_type_archive('df-job')) {
			$file = 'df-job.php';
			$find[] = $file;
			$find[] = $template_path . $file;
		}

		if ($file) {
			$template = locate_template(array_unique($find));
			if (!$template) {
				$template = $this->baseDir . $file;
			}
		}

		return $template;
	}

}