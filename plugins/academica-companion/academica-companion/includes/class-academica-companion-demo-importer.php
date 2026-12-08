<?php
/**
 * The content importer for the demos: the WordPress importer library in
 * lib/, with what a demo import needs on top.
 *
 * @package Academica_Companion
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Imports a demo's content file. An import can stop part way (so a request
 * never runs too long) and carry on in the next request.
 */
class Academica_Companion_Demo_Importer extends \AwesomeMotive\WPContentImporter2\WXRImporter {

	/**
	 * GUIDs seen in this import.
	 *
	 * @var array
	 */
	private $seen_guids = array();

	/**
	 * Set up.
	 *
	 * @param array $options Importer options.
	 */
	public function __construct( $options = array() ) {
		parent::__construct( $options );

		$user = wp_get_current_user();
		$this->mapping['user_slug'][ $user->user_login ] = $user->ID;

		add_filter( 'wxr_importer.pre_process.post', array( $this, 'fill_guid_from_link' ), 5 );
	}

	/**
	 * Menu items are exported with the same date-only GUID, and the importer
	 * skips a post whose GUID it has seen. Give those the item's link instead.
	 *
	 * @param array $data Post data.
	 * @return array
	 */
	public function fill_guid_from_link( $data ) {
		if ( ! is_array( $data ) ) {
			return $data;
		}
		$guid = isset( $data['guid'] ) ? (string) $data['guid'] : '';
		$link = isset( $data['link'] ) ? (string) $data['link'] : '';
		if ( ( '' === $guid || isset( $this->seen_guids[ $guid ] ) ) && '' !== $link ) {
			$data['guid'] = $link;
		}
		if ( ! empty( $data['guid'] ) ) {
			$this->seen_guids[ $data['guid'] ] = true;
		}
		return $data;
	}

	/**
	 * Also read the <link> of a post, for fill_guid_from_link().
	 *
	 * @param DOMNode $node Post node.
	 * @return array|WP_Error
	 */
	protected function parse_post_node( $node ) {
		$result = parent::parse_post_node( $node );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		foreach ( $node->childNodes as $child ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
			if ( XML_ELEMENT_NODE === $child->nodeType && 'link' === $child->tagName ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM properties.
				$result['data']['link'] = $child->textContent; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
				break;
			}
		}
		return $result;
	}

	/**
	 * What the next request needs to carry on.
	 *
	 * @return array
	 */
	public function get_state() {
		return array(
			'mapping'            => $this->mapping,
			'requires_remapping' => $this->requires_remapping,
			'exists'             => $this->exists,
			'user_slug_override' => $this->user_slug_override,
			'url_remap'          => $this->url_remap,
			'featured_images'    => $this->featured_images,
		);
	}

	/**
	 * Carry on from an earlier request.
	 *
	 * @param array $state From get_state().
	 */
	public function set_state( $state ) {
		foreach ( array( 'mapping', 'requires_remapping', 'exists', 'user_slug_override', 'url_remap', 'featured_images' ) as $key ) {
			if ( ! empty( $state[ $key ] ) && is_array( $state[ $key ] ) ) {
				$this->$key = $state[ $key ];
			}
		}
	}
}
