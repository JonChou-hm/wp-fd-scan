<?php

namespace SearchDesk;

defined( 'ABSPATH' ) || exit;

interface Language_Provider {

	public function id();

	public function all();

	public function current();

	public function default_language();

	public function of_product( $id );

	public function products( $lang, $after_id, $limit );

	public function switch_to( $lang );

	public function restore();
}
