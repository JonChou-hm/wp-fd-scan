<?php

namespace DF_JOB_MANAGER;

/**
 *
 */
class JobApplication {

	protected $container;
	protected $query_params;

	public function __construct($container) {
		$this->container = $container;
		$this->reset_query_params();
	}

	public function reset_query_params() {
		$this->query_params = array();
	}

	public function add_query_param($key, $value) {
		$this->query_params[$key] = $value;
	}

	public function get_query_params() {
		return $this->query_params;
	}

}