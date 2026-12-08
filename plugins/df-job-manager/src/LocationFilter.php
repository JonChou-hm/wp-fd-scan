<?php

namespace DF_JOB_MANAGER;

/**
 * LocationFilter
 */
class LocationFilter {

	protected $container;

	public $locations = array();

	public function __construct($container) {
		$this->container = $container;
	}

	public function add_location($type, $callback) {
		$this->locations[$type] = $callback;
	}

	public function get_location($type) {
		return $this->locations[$type];
	}

}