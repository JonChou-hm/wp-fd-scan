<?php
/**
 * Publish result value object.
 *
 * @package IaraNativeAISocialMediaAutoPoster
 */

namespace IaraNativeAISocialMediaAutoPoster\Publish;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Result {
	/** @var string */ public $remote_id;

	/**
	 * @param string $remote_id Remote post identifier.
	 */
	public function __construct( $remote_id ) {
		$this->remote_id = (string) $remote_id;
	}
}
