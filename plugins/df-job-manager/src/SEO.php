<?php

namespace DF_JOB_MANAGER;

/**
 * SEO
 */
class SEO {

	protected $container;

	public function __construct($container) {
		$this->container = $container;
	}

	public function injectStructuredData() {
		if (is_single()) {
			global $post;
			if ($post->post_type == 'df-job') {
				echo $this->getStructuredData($post);
			}
		}
	}

	public function getStructuredData($post) {
		$meta = get_post_meta($post->ID);
		// return $meta;
		$data = array(
			'@context' => 'http://schema.org/',
			'@type' => 'JobPosting',
			'title' => $post->post_title,
			'description' => $post->post_content,
		);

		if (isset($meta['ref_num'], $meta['ref_num'][0])) {
			$data['identifier'] = $meta['ref_num'][0];
		} else {
			$data['identifier'] = $post->ID;
		}

		if (isset($meta['date_posted'], $meta['date_posted'][0])) {
			$data['datePosted'] = $meta['date_posted'][0] . 'T00:00:00';
		}

		if (isset($meta['valid_through'], $meta['valid_through'][0])) {
			$data['validThrough'] = $meta['valid_through'][0] . 'T23:59:59';
		}

		if (isset($meta['employment_type'], $meta['employment_type'][0])) {
			$data['employmentType'] = $meta['employment_type'][0];
		}

		if (isset($meta['industry'], $meta['industry'][0])) {
			$data['industry'] = $meta['industry'][0];
		}

		if ($value = $this->getRepeaterFieldValue($meta, 'job-benefits', 'benefit')) {
			$data['jobBenefits'] = $value;
		}

		if ($value = $this->getRepeaterFieldValue($meta, 'qualifications', 'qualification')) {
			$data['qualifications'] = $value;
		}

		if ($value = $this->getRepeaterFieldValue($meta, 'education_requirements', 'education_requirement')) {
			$data['educationRequirements'] = $value;
		}

		if ($value = $this->getRepeaterFieldValue($meta, 'experience_requirements', 'experience_requirement')) {
			$data['experienceRequirements'] = $value;
		}

		if ($value = $this->getRepeaterFieldValue($meta, 'skills', 'skill')) {
			$data['skills'] = $value;
		}

		// salary
		if (isset($meta['salary'], $meta['salary'][0]) ||
			isset($meta['min_salary'], $meta['min_salary'][0]) ||
			isset($meta['max_salary'], $meta['max_salary'][0])) {

			$data['baseSalary'] = array(
				'@type' => 'MonetaryAmount',
				'currency' => isset($meta['currency'], $meta['currency'][0]) ? $meta['currency'][0] : '',
				'value' => array(
					'@type' => 'QuantitativeValue',
					'unitText' => isset($meta['salary_duration_unit'], $meta['salary_duration_unit'][0]) ? $meta['salary_duration_unit'][0] : '',
				),
			);

			if (isset($meta['salary'], $meta['salary'][0])) {
				$data['baseSalary']['value']['value'] = $meta['salary'][0];
			}
			if (isset($meta['min_salary'], $meta['min_salary'][0])) {
				$data['baseSalary']['value']['minValue'] = $meta['min_salary'][0];
			}
			if (isset($meta['max_salary'], $meta['max_salary'][0])) {
				$data['baseSalary']['value']['maxValue'] = $meta['max_salary'][0];
			}

		}

		$type = $this->container['settings']->get_location_setting_type();

		apply_filters('df_jobs_get_job_location', $post, $meta, $type);
		$location = $this->container['location_filter']->get_location($type);

		$data['jobLocation'] = array(
			'@type' => 'Place',
			'address' => array(
				'@type' => 'PostalAddress',
				'streetAddress' => isset($location['address']) ? $location['address'] : '',
				'addressLocality' => isset($location['locality']) ? $location['locality'] : '',
				'addressRegion' => isset($location['region']) ? $location['region'] : '',
				'postalCode' => isset($location['code']) ? $location['code'] : '',
				'addressCountry' => isset($location['country']) ? $location['country'] : '',
			),
		);

		$org_type = $this->container['settings']->get_org_setting_type();
		$org = apply_filters('df_jobs_get_job_organization', $post, $meta, $org_type, array());

		$data['hiringOrganization'] = array(
			'@type' => 'Organization',
			'name' => isset($org['name']) ? $org['name'] : '',
			'sameAs' => isset($org['url']) ? $org['url'] : '',
			'logo' => isset($org['logo']) ? $org['logo'] : '',
		);

		$script = '<script type="application/ld+json">';
		$script .= json_encode($data);
		$script .= '</script>';

		return $script;
	}

	private function getRepeaterFieldValue($meta, $fieldName, $fieldKey) {
		if (isset($meta[$fieldName], $meta[$fieldName][0])) {
			$repeatedData = unserialize($meta[$fieldName][0]);

			$vals = array();
			foreach ($repeatedData as $field) {
				if (isset($field[$fieldKey]) && $field[$fieldKey]) {
					$vals[] = $field[$fieldKey];
				}
			}

			return implode(', ', $vals);
		}

		return false;
	}

}