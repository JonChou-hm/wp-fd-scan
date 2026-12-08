<?php
/**
 * Immutable condition value object.
 *
 * @package Sanestly\ConditionManager
 */

namespace Sanestly\ConditionManager\Condition;

defined( 'ABSPATH' ) || exit;

/**
 * Single product condition definition.
 */
final class Condition {

	/** @var string */
	private $key;

	/** @var string */
	private $label;

	/** @var string */
	private $schema_url;

	/**
	 * @param string $key        Internal key.
	 * @param string $label      Translated label.
	 * @param string $schema_url Schema.org OfferItemCondition URL.
	 */
	public function __construct( $key, $label, $schema_url ) {
		$this->key        = (string) $key;
		$this->label      = (string) $label;
		$this->schema_url = (string) $schema_url;
	}

	/**
	 * @return string
	 */
	public function key() {
		return $this->key;
	}

	/**
	 * @return string
	 */
	public function label() {
		return $this->label;
	}

	/**
	 * @return string
	 */
	public function schema_url() {
		return $this->schema_url;
	}
}
