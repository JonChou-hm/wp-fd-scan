<?php

namespace DF_JOB_MANAGER;

/**
 *
 */
class Job {

	protected $container;

	public function __construct($container) {
		$this->container = $container;
	}

	public function getSalaryText($post, $meta) {
		$currency = '';

		if (isset($meta['currency'], $meta['currency'][0])) {
			$currency = $meta['currency'][0];
		}

		$duration = '';
		
		if (isset($meta['salary_duration_unit'], $meta['salary_duration_unit'][0])) {
			$duration = ' Per ' . $meta['salary_duration_unit'][0];
			$duration = $this->container['job']->ucwords($duration);
		}

		if (isset($meta['salary'], $meta['salary'][0])) {
			return $currency . ' ' . money_format('%i', $meta['salary'][0]) . $duration;
		}

		if (isset($meta['min_salary'], $meta['min_salary'][0], $meta['max_salary'], $meta['max_salary'][0])) {
			return "Between " . $currency . ' ' . money_format('%i', $meta['min_salary'][0]) . ' and ' . money_format('%i', $meta['max_salary'][0]) . $duration;
		}

		if (isset($meta['min_salary'], $meta['min_salary'][0])) {
			return "Starts from " . $currency . ' ' . money_format('%i', $meta['min_salary'][0]) . $duration;
		}

		return '';
	}

	public function getLocationText($post, $meta) {
		$type = $this->container['settings']->get_location_setting_type();
		apply_filters('df_jobs_get_job_location', $post, $meta, $type);
		$location = $this->container['location_filter']->get_location($type);

		$data = array();
		if (isset($location['address'])) {
			$data[] = $location['address'];
		}
		if (isset($location['locality'])) {
			$data[] = $location['locality'];
		}
		if (isset($location['region'])) {
			$data[] = $location['region'];
		}
		if (isset($location['code'])) {
			$data[] = $location['code'];
		}
		if (isset($location['country'])) {
			$data[] = $location['country'];
		}

		return implode(', ', $data);
	}

	public function getRepeaterFieldSingleValues($meta, $fieldName, $fieldKey) {
		$vals = array();
		if (isset($meta[$fieldName], $meta[$fieldName][0])) {
			$repeatedData = unserialize($meta[$fieldName][0]);

			foreach ($repeatedData as $field) {
				if (isset($field[$fieldKey]) && $field[$fieldKey]) {
					$vals[] = $field[$fieldKey];
				}
			}

		}

		return $vals;
	}

	public function get_job_location($post, $meta, $type) {
		$location = array();

		if (isset($meta['address'], $meta['address'][0])) {
			$location['address'] = $meta['address'][0];
		}

		if (isset($meta['locality'], $meta['locality'][0])) {
			$location['locality'] = $meta['locality'][0];
		}

		if (isset($meta['region'], $meta['region'][0])) {
			$location['region'] = $meta['region'][0];
		}

		if (isset($meta['postal_code'], $meta['postal_code'][0])) {
			$location['code'] = $meta['postal_code'][0];
		}

		if (isset($meta['country'], $meta['country'][0])) {
			$location['country'] = $meta['country'][0];
		}

		$container = \DF_JOB_MANAGER\Container::getInstance();
		$container['location_filter']->add_location('default', $location);
	}

	public function get_employment_types($show_empty = false){
		$types = [
			'FULL_TIME',
			'PART_TIME',
			'CONTRACTOR',
			'TEMPORARY',
			'INTERN',
			'VOLUNTEER',
			'PER_DIEM',
			'OTHER',
		];

		$types =  apply_filters( 'job_manager_employment_types', $types );

		if($show_empty){
			$types = array_merge(['' => 'Select One'], $types);
		}

		return array_combine($types, $types);
	}

	public function get_salary_duration_types($show_empty = false){
		$types = [
			'HOUR',
			'DAY',
			'WEEK',
			'TWO_WEEKS',
			'MONTH',
			'YEAR',
		];

		$types =  apply_filters( 'job_manager_salary_duration_types', $types );

		if($show_empty){
			$types = array_merge(['' => 'Select One'], $types);
		}

		return array_combine($types, $types);
	}

	public function ucwords($str){
		return ucwords(strtolower(str_replace('_', ' ', $str)));
	}

}
