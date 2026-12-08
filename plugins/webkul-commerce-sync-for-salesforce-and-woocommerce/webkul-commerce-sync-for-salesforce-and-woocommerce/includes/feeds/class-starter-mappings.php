<?php
/**
 * Sensible default mappings for common objects.
 *
 * @package Webkul\SalesforceConnector
 */

namespace Webkul\SalesforceConnector\Feeds;

defined( 'ABSPATH' ) || exit;

/**
 * Starter mappings and options per Salesforce object.
 */
class Starter_Mappings {

	/**
	 * Field helper.
	 *
	 * @param string $sf     SF field.
	 * @param string $source Source.
	 * @param string $type   Type.
	 * @return array
	 */
	private static function m( $sf, $source, $type = 'field' ) {
		return array(
			'sf_field' => $sf,
			'type'     => $type,
			'source'   => $source,
		);
	}

	/**
	 * Starter definition.
	 *
	 * @param string $object SObject.
	 * @return array{mapping:array,options:array}
	 */
	public static function get( $object ) {
		$billing_address = array(
			'Street'     => 'billing_street',
			'City'       => 'billing_city',
			'State'      => 'billing_state_label',
			'PostalCode' => 'billing_postcode',
			'Country'    => 'billing_country_label',
		);
		$m               = array();
		$options         = array();

		switch ( $object ) {
			case 'Lead':
				$m = array(
					self::m( 'FirstName', 'billing_first_name' ),
					self::m( 'LastName', 'billing_last_name' ),
					self::m( 'Email', 'billing_email' ),
					self::m( 'Phone', 'billing_phone' ),
					self::m( 'Company', 'billing_company_or_name' ),
					self::m( 'LeadSource', 'Web', 'value' ),
					self::m( 'Description', 'items_detail' ),
				);
				foreach ( $billing_address as $sf => $src ) {
					$m[] = self::m( $sf, $src );
				}
				$options = array( 'primary_key' => array( 'Email' ) );
				break;

			case 'Contact':
				$m = array(
					self::m( 'FirstName', 'billing_first_name' ),
					self::m( 'LastName', 'billing_last_name' ),
					self::m( 'Email', 'billing_email' ),
					self::m( 'Phone', 'billing_phone' ),
				);
				foreach ( $billing_address as $sf => $src ) {
					$m[] = self::m( 'Mailing' . $sf, $src );
				}
				$m[]     = self::m( 'OtherStreet', 'shipping_street' );
				$m[]     = self::m( 'OtherCity', 'shipping_city' );
				$m[]     = self::m( 'OtherState', 'shipping_state_label' );
				$m[]     = self::m( 'OtherPostalCode', 'shipping_postcode' );
				$m[]     = self::m( 'OtherCountry', 'shipping_country_label' );
				$options = array( 'primary_key' => array( 'Email' ) );
				break;

			case 'Account':
				$m = array(
					self::m( 'Name', 'billing_company_or_name' ),
					self::m( 'Phone', 'billing_phone' ),
				);
				foreach ( $billing_address as $sf => $src ) {
					$m[] = self::m( 'Billing' . $sf, $src );
				}
				$m[]     = self::m( 'ShippingStreet', 'shipping_street' );
				$m[]     = self::m( 'ShippingCity', 'shipping_city' );
				$m[]     = self::m( 'ShippingState', 'shipping_state_label' );
				$m[]     = self::m( 'ShippingPostalCode', 'shipping_postcode' );
				$m[]     = self::m( 'ShippingCountry', 'shipping_country_label' );
				$options = array(
					'primary_key' => array( 'Name' ),
					'no_update'   => true,
				);
				break;

			case 'Order':
				$m = array(
					self::m( 'EffectiveDate', 'order_date' ),
					self::m( 'Status', 'Draft', 'value' ),
					self::m( 'Description', 'Order #{order_number} – {billing_full_name}', 'template' ),
				);
				foreach ( $billing_address as $sf => $src ) {
					$m[] = self::m( 'Billing' . $sf, $src );
				}
				$m[]     = self::m( 'ShippingStreet', 'shipping_street' );
				$m[]     = self::m( 'ShippingCity', 'shipping_city' );
				$m[]     = self::m( 'ShippingState', 'shipping_state_label' );
				$m[]     = self::m( 'ShippingPostalCode', 'shipping_postcode' );
				$m[]     = self::m( 'ShippingCountry', 'shipping_country_label' );
				$options = array( 'line_items' => array( 'enabled' => true ) );
				break;

			case 'Opportunity':
				$m = array(
					self::m( 'Name', 'Order #{order_number} – {billing_full_name}', 'template' ),
					self::m( 'CloseDate', 'order_date' ),
					self::m( 'StageName', 'Closed Won', 'value' ),
					self::m( 'Amount', 'total' ),
					self::m( 'Description', 'items_detail' ),
				);
				break;

			case 'Case':
				$m = array(
					self::m( 'Subject', 'Order #{order_number}', 'template' ),
					self::m( 'Description', 'items_detail' ),
					self::m( 'SuppliedEmail', 'billing_email' ),
					self::m( 'SuppliedName', 'billing_full_name' ),
					self::m( 'SuppliedPhone', 'billing_phone' ),
					self::m( 'Origin', 'Web', 'value' ),
				);
				break;
		}

		/**
		 * Filter starter mappings.
		 *
		 * @since 1.0.0
		 * @param array  $starter {mapping, options}.
		 * @param string $object  SObject.
		 */
		return (array) apply_filters(
			'wksfc_starter_mapping',
			array(
				'mapping' => $m,
				'options' => $options,
			),
			$object
		);
	}
}
