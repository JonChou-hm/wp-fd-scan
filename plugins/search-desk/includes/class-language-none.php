<?php

namespace SearchDesk;

defined( 'ABSPATH' ) || exit;

class Language_None implements Language_Provider {

	public function id() {
		return 'none';
	}

	public function all() {
		return array( 'default' );
	}

	public function current() {
		return 'default';
	}

	public function default_language() {
		return 'default';
	}

	public function of_product( $id ) {
		return array( 'default' );
	}

	public function products( $lang, $after_id, $limit ) {
		return Languages::published_ids( $after_id, $limit );
	}

	public function switch_to( $lang ) {
	}

	public function restore() {
	}
}
