<?php
/**
 * Base dynamic tag.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Abstract dynamic tag.
 */
abstract class WPEXT_Dealpulse_Dynamic_Tag {

	/** @var string */
	/**
	 * @var mixed Summary.
	 */
	protected $tag_name = '';

	/** @var string */
	/**
	 * @var mixed Summary.
	 */
	protected $description = '';

	/** @var string */
	/**
	 * @var mixed Summary.
	 */
	protected $group_key = 'general';

	/** @var int */
	/**
	 * @var mixed Summary.
	 */
	protected $priority = 10;

	/** @var array<int, string> */
	/**
	 * @var mixed Summary.
	 */
	protected $contexts = array( 'deal' );

	/**
	 * Summary.
	 * @return string
	 */
	public function get_name() {
		return $this->tag_name;
	}

	/**
	 * Summary.
	 * @return string
	 */
	public function get_token() {
		return '{{' . $this->tag_name . '}}';
	}

	/**
	 * Summary.
	 * @return string
	 */
	public function get_description() {
		return $this->description;
	}

	/**
	 * Summary.
	 * @return string
	 */
	public function get_group_key() {
		return $this->group_key;
	}

	/**
	 * Summary.
	 * @return array<int, string>
	 */
	public function get_contexts() {
		return $this->contexts;
	}

	/**
	 * Summary.
	 * @param string $context Context key (deal, product, cart, …).
	 * @return bool
	 */
	public function supports_context( $context ) {
		if ( empty( $this->contexts ) ) {
			return true;
		}

		return in_array( $context, $this->contexts, true );
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $context Runtime data.
	 * @return string
	 */
	abstract public function get_value( $context );

	/**
	 * Summary.
	 * @return array<string, mixed>
	 */
	public function get_localize_data() {
		return array(
			'tag'         => $this->tag_name,
			'token'       => $this->get_token(),
			'label'       => $this->description,
			'description' => $this->description,
			'group'       => $this->group_key,
			'contexts'    => $this->contexts,
			'priority'    => $this->priority,
		);
	}
}

/**
 * Callback-based dynamic tag for quick registration.
 */
class WPEXT_Dealpulse_Dynamic_Tag_Callback extends WPEXT_Dealpulse_Dynamic_Tag {

	/** @var callable */
	/**
	 * @var mixed Summary.
	 */
	private $callback;

	/**
	 * Summary.
	 * @param string               $tag_name    Tag slug (without braces).
	 * @param string               $description Human label.
	 * @param string               $group_key   Group key.
	 * @param callable             $callback    Receives context array, returns string.
	 * @param array<string, mixed> $args        contexts, priority.
	 */
	public function __construct( $tag_name, $description, $group_key, $callback, $args = array() ) {
		$this->tag_name    = sanitize_key( $tag_name );
		$this->description = $description;
		$this->group_key   = sanitize_key( $group_key );
		$this->callback    = $callback;
		$this->contexts    = ! empty( $args['contexts'] ) && is_array( $args['contexts'] )
			? $args['contexts']
			: array( 'deal' );
		$this->priority    = isset( $args['priority'] ) ? absint( $args['priority'] ) : 10;
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $context Runtime data.
	 * @return string
	 */
	public function get_value( $context ) {
		if ( ! is_callable( $this->callback ) ) {
			return '';
		}

		$value = call_user_func( $this->callback, $context );

		return is_scalar( $value ) ? (string) $value : '';
	}
}
