<?php

namespace DF_JOB_MANAGER;

/**
 *
 */
class StaticSetting {

	protected $container;

	public function __construct($container) {
		$this->container = $container;
	}

	public function locations_fields($type, $cmb2_box) {
		if ($type != 'static') {
			return;
		}

		/**
		 * Options fields ids only need
		 * to be unique within this box.
		 * Prefix is not needed.
		 */
		$cmb2_box->add_field(array(
			'name' => 'Address',
			'desc' => 'Job Location address',
			'id' => 'address',
			'type' => 'text',
			'default' => '',
		));

		$cmb2_box->add_field(array(
			'name' => 'Locality',
			'desc' => 'Job Location locality',
			'id' => 'locality',
			'type' => 'text',
			'default' => '',
		));

		$cmb2_box->add_field(array(
			'name' => 'Region',
			'desc' => 'Job Location region',
			'id' => 'region',
			'type' => 'text',
			'default' => '',
		));

		$cmb2_box->add_field(array(
			'name' => 'Postal Code',
			'desc' => 'Job Location postal code',
			'id' => 'code',
			'type' => 'text',
			'default' => '',
		));

		$cmb2_box->add_field(array(
			'name' => 'Country',
			'desc' => 'Job Location country.',
			'id' => 'country',
			'type' => 'select',
			'default' => 'AU',
			'options' => Countries::get(),
			// 'column' => true,
		));

	}

	public function organization_fields($type, $cmb2_box) {
		if ($type != 'static') {
			return;
		}

		/**
		 * Options fields ids only need
		 * to be unique within this box.
		 * Prefix is not needed.
		 */
		$cmb2_box->add_field(array(
			'name' => 'Name',
			'desc' => 'Organization Name',
			'id' => 'name',
			'type' => 'text',
			'default' => '',
		));

		$cmb2_box->add_field(array(
			'name' => 'URL',
			'desc' => 'Organization URL',
			'id' => 'url',
			'type' => 'text_url',
			'default' => '',
		));

		$cmb2_box->add_field(array(
			'name' => 'Logo',
			'desc' => 'Organization Logo',
			'id' => 'logo',
			'type' => 'text_url',
			'default' => '',
		));

	}

	public function organization_data_source($sources) {
		$sources['static'] = 'Static';

		return $sources;
	}

	public function form_data_source($sources) {
		$sources['gf'] = 'Gravity Forms';

		return $sources;
	}

	public function location_data_source($sources) {
		$sources['default'] = 'Job Post Meta';
		$sources['static'] = 'Static';

		return $sources;
	}

	public function get_job_location($post, $meta, $type) {
		$container = \DF_JOB_MANAGER\Container::getInstance();
		$container['location_filter']->add_location('static', get_option('df_job_manager_job_location_options', array()));
	}

	public function get_job_organization($post, $meta, $type, $organization) {
		if ($type != 'static') {
			return $organization;
		}

		return get_option('df_job_manager_options', array());
	}

}
