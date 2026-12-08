<?php
namespace DF_JOB_MANAGER;

/**
 * GravityForm Class
 */
class GravityForm {

	protected $container;

	public function __construct($container) {
		$this->container = $container;
	}

	public function setup_application_count_column() {
		add_filter('manage_edit-df-job_columns', function ($columns) {
			$columns['_ac'] = __('Applications', 'diviframework-ext-manager');
			return $columns;
		});

		add_action('manage_df-job_posts_custom_column', function ($column_name, $post_id) {
			if ('_ac' != $column_name) {
				return;
			}

			//Get number of slices from post meta
			$slices = get_post_meta($post_id, '_application_count', true);
			$count = intval($slices);

			$form_options = get_option('df_job_manager_form_options', array());
			$form_options = wp_parse_args($form_options, array('gf_id' => '', 'gf_field_id' => ''));

			$gf_id = $this->container['custom_posts']->has_custom_gravityform($post_id);
			if ($gf_id !== false) {
				$gf_field_id = get_post_meta($post_id, '_gf_form_job_id', true);
			} else {
				$gf_id = $form_options['gf_id'];
				$gf_field_id = $form_options['gf_field_id'];
			}

			$url = home_url(sprintf('/wp-admin/admin.php?page=gf_entries&view=entries&id=%s&orderby=0&order=ASC&s=%s&field_id=%s&operator=is', $gf_id, $post_id, $gf_field_id));

			echo sprintf("<a href='%s' target='_blank'>%s</a>", $url, $count);
		}, 10, 2);

		add_filter('manage_edit-df-job_sortable_columns', function ($columns) {
			$columns['_ac'] = 'df_application_acount';

			//To make a column 'un-sortable' remove it from the array
			//unset($columns['date']);

			return $columns;
		});

		add_action('pre_get_posts', function ($query) {
			if (!is_admin()) {
				return;
			}

			$orderby = $query->get('orderby');

			if ('df_application_acount' == $orderby) {
				$query->set('meta_key', '_application_count');
				$query->set('orderby', 'meta_value_num');
			}
		});

	}

	public function compute_job_application_count() {
		// reset
		$jobs = get_posts(array(
			'post_type' => 'df-job',
			'post_status' => 'publish',
			'posts_per_page' => -1,
		));

		$form_options = get_option('df_job_manager_form_options', array());
		$form_options = wp_parse_args($form_options, array('gf_id' => '', 'gf_field_id' => ''));

		$gf_exists = class_exists('\\GFAPI') ? true : false;
		$search_criteria = array();
		foreach ($jobs as $job) {
			// WP_CLI::line($job->ID);
			$count = 0;
			if ($gf_exists) {

				$gf_id = $this->container['custom_posts']->has_custom_gravityform($job->ID);
				if ($gf_id !== false) {
					$gf_field_id = get_post_meta($job->ID, '_gf_form_job_id', true);
				} else {
					$gf_id = $form_options['gf_id'];
					$gf_field_id = $form_options['gf_field_id'];
				}

				$search_criteria['field_filters'] = array();
				$search_criteria['field_filters'][] = array('key' => $gf_field_id, 'value' => $job->ID);
				$count = \GFAPI::count_entries($gf_id, $search_criteria);
			}
			update_post_meta($job->ID, '_application_count', $count);
		}

	}

	public function get_list() {
		$list = array();

		if (class_exists('\\GFAPI')) {
			$forms = \GFAPI::get_forms(true);

			foreach ($forms as $form) {
				$list[$form['id']] = $form['title'];
			}
		}

		return $list;

	}

}