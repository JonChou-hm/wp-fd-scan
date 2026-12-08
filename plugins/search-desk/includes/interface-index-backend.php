<?php

namespace SearchDesk;

defined( 'ABSPATH' ) || exit;

interface Index_Backend {

	public function id();

	public function is_ready( $lang );

	public function search( Query $query, $limit );

	public function status( $lang );

	public function handle_changes( array $ids, $reason );

	public function rebuild( $lang );
}
