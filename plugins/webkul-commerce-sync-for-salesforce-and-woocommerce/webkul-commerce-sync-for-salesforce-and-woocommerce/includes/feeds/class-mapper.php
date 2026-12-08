<?php
/**
 * Builds Salesforce payloads from a feed mapping.
 *
 * @package Webkul\SalesforceConnector
 */

namespace Webkul\SalesforceConnector\Feeds;

defined( 'ABSPATH' ) || exit;

/**
 * Mapping resolver.
 */
class Mapper {

	/** @var Field_Sources */
	private $sources;

	/**
	 * Constructor.
	 *
	 * @param Field_Sources $sources Sources.
	 */
	public function __construct( Field_Sources $sources ) {
		$this->sources = $sources;
	}

	/**
	 * Whether a Salesforce field may be written. Every field (standard and custom `__c`) is allowed;
	 * the filter lets a site exclude fields.
	 *
	 * @param array  $field  Describe field.
	 * @param string $object SObject.
	 * @return bool
	 */
	public static function field_allowed( array $field, $object ) {
		$allowed = true;

		/**
		 * Filter whether a Salesforce field can be written.
		 *
		 * @since 1.0.0
		 * @param bool   $allowed Allowed.
		 * @param array  $field   Describe field.
		 * @param string $object  SObject.
		 */
		return (bool) apply_filters( 'wksfc_sf_field_allowed', $allowed, $field, $object );
	}

	/**
	 * Resolve one mapping row to a raw value.
	 *
	 * @param array   $row     Mapping row.
	 * @param Context $context Context.
	 * @return mixed
	 */
	public function resolve_row( array $row, Context $context ) {
		$source = (string) ( $row['source'] ?? '' );
		switch ( $row['type'] ?? 'field' ) {
			case 'meta':
				return $this->sources->resolve_meta( $source, $context );
			case 'template':
				return $this->sources->render_template( $source, $context );
			case 'value':
				return $source;
			default:
				return $this->sources->resolve( $source, $context );
		}
	}

	/**
	 * Build the payload.
	 *
	 * @param Feed    $feed     Feed.
	 * @param Context $context  Context.
	 * @param array   $describe Describe result (fields keyed by API name).
	 * @param bool    $is_update Whether the record exists (non-updateable fields are dropped).
	 * @return array{fields:array,skipped:array}
	 */
	public function build( Feed $feed, Context $context, array $describe, $is_update = false ) {
		$fields  = array();
		$skipped = array();
		foreach ( $feed->mapping as $row ) {
			$name  = (string) ( $row['sf_field'] ?? '' );
			$field = $describe['fields'][ $name ] ?? null;
			if ( ! $field ) {
				$skipped[ $name ] = 'unknown_field';
				continue;
			}
			if ( ! self::field_allowed( $field, $feed->sf_object ) ) {
				$skipped[ $name ] = 'excluded_field';
				continue;
			}
			if ( 'Id' === $name ) {
				$value = trim( (string) $this->resolve_row( $row, $context ) );
				if ( '' !== $value ) {
					$fields['Id'] = $value;
				}
				continue;
			}
			if ( $is_update ? empty( $field['updateable'] ) : empty( $field['createable'] ) ) {
				$skipped[ $name ] = 'read_only';
				continue;
			}
			$value = Value_Formatter::format( $this->resolve_row( $row, $context ), $field );
			if ( null === $value ) {
				$skipped[ $name ] = 'empty';
				continue;
			}
			$fields[ $name ] = $value;
		}
		return array(
			'fields'  => $fields,
			'skipped' => $skipped,
		);
	}
}
