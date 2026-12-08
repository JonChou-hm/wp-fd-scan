<?php

namespace Neuroon\Connector\Connection;

defined( 'ABSPATH' ) || exit;

final class Credentials {
	private $shop_id;
	private $api_key;
	private $api_url;

	public function __construct( string $shop_id, string $api_key, string $api_url ) {
		$this->shop_id = $shop_id;
		$this->api_key = $api_key;
		$this->api_url = $api_url;
	}

	public function shop_id(): string {
		return $this->shop_id;
	}

	public function api_key(): string {
		return $this->api_key;
	}

	public function api_url(): string {
		return $this->api_url;
	}
}
