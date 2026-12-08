<?php
/**
 * Web-to-Lead / Web-to-Case sender (accounts without API access).
 *
 * @package Webkul\SalesforceConnector
 */

namespace Webkul\SalesforceConnector\Api;

use Webkul\SalesforceConnector\Accounts\Account;

defined( 'ABSPATH' ) || exit;

/**
 * Posts form data to Salesforce's Web-to-Lead / Web-to-Case servlets.
 * Salesforce always answers 200, so success cannot be confirmed; the optional debug
 * e-mail makes Salesforce send the result to an address.
 */
class Web_To_Lead {

	/**
	 * Fields offered for mapping (standard Web-to-Lead / Web-to-Case names).
	 *
	 * @param string $object Lead|Case.
	 * @return array Describe-like structure.
	 */
	public static function describe( $object ) {
		$lead   = array(
			'first_name'  => __( 'First Name', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
			'last_name'   => __( 'Last Name', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
			'email'       => __( 'Email', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
			'company'     => __( 'Company', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
			'title'       => __( 'Title', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
			'phone'       => __( 'Phone', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
			'mobile'      => __( 'Mobile', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
			'street'      => __( 'Street', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
			'city'        => __( 'City', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
			'state'       => __( 'State/Province', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
			'zip'         => __( 'Zip', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
			'country'     => __( 'Country', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
			'URL'         => __( 'Website', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
			'description' => __( 'Description', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
			'lead_source' => __( 'Lead Source', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
		);
		$case   = array(
			'name'        => __( 'Contact Name', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
			'email'       => __( 'Email', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
			'phone'       => __( 'Phone', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
			'company'     => __( 'Company', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
			'subject'     => __( 'Subject', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
			'description' => __( 'Description', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
			'type'        => __( 'Type', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
			'priority'    => __( 'Priority', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
			'reason'      => __( 'Case Reason', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
		);
		$list   = 'Case' === $object ? $case : $lead;
		$fields = array();
		foreach ( $list as $name => $label ) {
			$fields[ $name ] = array(
				'name'       => $name,
				'label'      => $label,
				'type'       => 'string',
				'length'     => 255,
				'custom'     => false,
				'createable' => true,
				'updateable' => false,
				'required'   => in_array( $name, array( 'last_name', 'company' ), true ) && 'Lead' === $object,
				'external'   => false,
				'filterable' => false,
				'reference'  => array(),
				'picklist'   => array(),
			);
		}
		return array(
			'name'   => $object,
			'label'  => 'Case' === $object ? __( 'Case (Web-to-Case)', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) : __( 'Lead (Web-to-Lead)', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
			'fields' => $fields,
		);
	}

	/**
	 * Send.
	 *
	 * @param Account $account Account.
	 * @param string  $object  Lead|Case.
	 * @param array   $fields  Field => value. Custom fields may be passed with their 15-char field id.
	 * @return true|\WP_Error
	 */
	public static function send( Account $account, $object, array $fields ) {
		$org = (string) $account->setting( 'org_id', '' );
		if ( '' === $org ) {
			return new \WP_Error( 'wksfc_bad_org_id', __( 'Organization ID is missing.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) );
		}
		$is_case                            = 'Case' === $object;
		$url                                = $is_case
			? 'https://webto.salesforce.com/servlet/servlet.WebToCase?encoding=UTF-8'
			: 'https://webto.salesforce.com/servlet/servlet.WebToLead?encoding=UTF-8';
		$body                               = $fields;
		$body[ $is_case ? 'orgid' : 'oid' ] = $org;
		$debug_email                        = (string) $account->setting( 'w2l_debug_email', '' );
		if ( is_email( $debug_email ) ) {
			$body['debug']      = 1;
			$body['debugEmail'] = $debug_email;
		}
		$response = wp_remote_post(
			$url,
			array(
				'timeout' => 20,
				'body'    => $body,
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code >= 400 ) {
			/* translators: %d: HTTP status. */
			return new \WP_Error( 'wksfc_w2l_http', sprintf( __( 'Salesforce answered with HTTP %d.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), $code ) );
		}
		return true;
	}
}
