<?php

namespace SearchDesk;

defined( 'ABSPATH' ) || exit;

class Result {

	public $ids = array();

	public $scores = array();

	public $terms = array(
		'product_cat' => array(),
		'product_tag' => array(),
	);

	public $missed = array();

	public $total = 0;

	public $time_ms = 0.0;

	public $limited = false;

	public $engine = '';

	public $explain = array();

	public static function of( array $ids, $engine ) {
		$r         = new self();
		$r->ids    = array_values( array_unique( array_map( 'intval', $ids ) ) );
		$r->total  = count( $r->ids );
		$r->engine = (string) $engine;
		return $r;
	}

	public function to_array() {
		return array(
			'ids'     => $this->ids,
			'terms'   => $this->terms,
			'missed'  => $this->missed,
			'limited' => $this->limited,
			'engine'  => $this->engine,
			'time'    => $this->time_ms,
		);
	}

	public static function from_array( $data ) {
		if ( ! is_array( $data ) || ! isset( $data['ids'], $data['engine'] ) || ! is_array( $data['ids'] ) ) {
			return null;
		}
		$r = self::of( $data['ids'], (string) $data['engine'] );
		if ( isset( $data['terms'] ) && is_array( $data['terms'] ) ) {
			$r->terms = array(
				'product_cat' => isset( $data['terms']['product_cat'] ) ? array_map( 'intval', (array) $data['terms']['product_cat'] ) : array(),
				'product_tag' => isset( $data['terms']['product_tag'] ) ? array_map( 'intval', (array) $data['terms']['product_tag'] ) : array(),
			);
		}
		$r->missed  = isset( $data['missed'] ) ? array_map( 'strval', (array) $data['missed'] ) : array();
		$r->limited = ! empty( $data['limited'] );
		$r->time_ms = isset( $data['time'] ) ? (float) $data['time'] : 0.0;
		return $r;
	}
}
