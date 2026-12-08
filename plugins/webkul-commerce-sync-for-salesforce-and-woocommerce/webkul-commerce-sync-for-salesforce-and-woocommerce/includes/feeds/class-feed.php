<?php
/**
 * Feed value object.
 *
 * @package Webkul\SalesforceConnector
 */

namespace Webkul\SalesforceConnector\Feeds;

defined( 'ABSPATH' ) || exit;

/**
 * A feed sends one kind of WooCommerce entity to one Salesforce object.
 *
 * mapping : list of { sf_field, type: field|meta|template|value, source }
 * events  : list of event ids (see Feed_Events)
 * filters : { enabled: bool, groups: [ [ {source, operator, value}, ... ], ... ] }  (OR of AND)
 * options : {
 *     primary_key: string[], primary_key_2: string[], no_update: bool, no_create: bool,
 *     per_line_item: bool, sync_notes: bool,
 *     note: { enabled, template, object: Note|ContentNote, skip_if_exists },
 *     link_account_feed: int, link_contract_feed: int,
 *     line_items: { enabled: bool },
 * }
 */
class Feed {

	/** @var int */
	public $id = 0;
	/** @var int */
	public $account_id = 0;
	/** @var string */
	public $name = '';
	/** @var string */
	public $sf_object = '';
	/** @var string active|inactive */
	public $status = 'inactive';
	/** @var string order|customer|product */
	public $entity = 'order';
	/** @var string[] */
	public $events = array();
	/** @var array[] */
	public $mapping = array();
	/** @var array */
	public $filters = array(
		'enabled' => false,
		'groups'  => array(),
	);
	/** @var array */
	public $options = array();
	/** @var int */
	public $priority = 10;
	/** @var string */
	public $created_at = '';
	/** @var string */
	public $updated_at = '';

	/**
	 * Default options.
	 *
	 * @return array
	 */
	public static function default_options() {
		return array(
			'primary_key'        => array(),
			'primary_key_2'      => array(),
			'no_update'          => false,
			'no_create'          => false,
			'per_line_item'      => false,
			'sync_notes'         => false,
			'note'               => array(
				'enabled'        => false,
				'template'       => '',
				'object'         => 'Note',
				'skip_if_exists' => true,
			),
			'link_account_feed'  => 0,
			'link_contract_feed' => 0,
			'line_items'         => array( 'enabled' => false ),
		);
	}

	/**
	 * Option getter with dot notation.
	 *
	 * @param string $path    e.g. note.enabled.
	 * @param mixed  $default Default.
	 * @return mixed
	 */
	public function option( $path, $default = null ) {
		$value = $this->options;
		foreach ( explode( '.', $path ) as $part ) {
			if ( ! is_array( $value ) || ! array_key_exists( $part, $value ) ) {
				return $default;
			}
			$value = $value[ $part ];
		}
		return $value;
	}

	/**
	 * Whether active.
	 *
	 * @return bool
	 */
	public function is_active() {
		return 'active' === $this->status;
	}

	/**
	 * WooCommerce record type stored in the object map for this feed.
	 *
	 * @return string
	 */
	public function wc_type() {
		if ( 'order' === $this->entity && $this->option( 'per_line_item' ) ) {
			return 'order_item';
		}
		return $this->entity;
	}

	/**
	 * To array (REST).
	 *
	 * @return array
	 */
	public function to_array() {
		return array(
			'id'         => $this->id,
			'account_id' => $this->account_id,
			'name'       => $this->name,
			'sf_object'  => $this->sf_object,
			'status'     => $this->status,
			'entity'     => $this->entity,
			'events'     => array_values( $this->events ),
			'mapping'    => array_values( $this->mapping ),
			'filters'    => $this->filters,
			'options'    => $this->options,
			'priority'   => $this->priority,
			'created_at' => $this->created_at,
			'updated_at' => $this->updated_at,
		);
	}
}
