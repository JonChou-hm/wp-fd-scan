<?php
/**
 * Feature catalogue of this plugin. Every feature listed here is fully available; add-ons register
 * their own features on `wksfc_register_features`.
 *
 * @package Webkul\SalesforceConnector
 */

namespace Webkul\SalesforceConnector\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the default features.
 */
class Feature_Catalog {

	/**
	 * Register.
	 *
	 * @param Feature_Registry $r Registry.
	 */
	public static function register( Feature_Registry $r ) {
		$defs = array(
			'accounts'           => array( 'settings', __( 'Multiple Salesforce accounts', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), __( 'Connect production and sandbox orgs with OAuth, client credentials or Web-to-Lead.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) ),
			'feeds'              => array( 'feeds', __( 'Feeds', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), __( 'Send WooCommerce orders to any Salesforce object with field mapping.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) ),
			'feed_filters'       => array( 'feeds', __( 'Conditional filters', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), __( 'Only send records that match your conditions.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) ),
			'primary_key'        => array( 'feeds', __( 'Duplicate check (upsert)', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), __( 'Update existing records found by one or more key fields.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) ),
			'entry_note'         => array( 'feeds', __( 'Entry notes', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), __( 'Attach a note to records created by a feed.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) ),
			'link_records'       => array( 'feeds', __( 'Link records between feeds', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), __( 'Use the Account or Contract created by another feed.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) ),
			'order_line_items'   => array( 'feeds', __( 'Order products', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), __( 'Send order line items as Salesforce Order Products with price book entries.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) ),
			'order_notes'        => array( 'settings', __( 'Order notes sync', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), __( 'Copy WooCommerce order notes to Salesforce.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) ),
			'product_variations' => array( 'products', __( 'Variations', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), __( 'Sync each variation as its own Salesforce Product.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) ),
			'product_sync'       => array( 'products', __( 'Product sync', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), __( 'Keep Salesforce Products and standard prices in sync with WooCommerce.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) ),
			'logs'               => array( 'logs', __( 'Sync logs', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), __( 'Inspect, resend and export every sync attempt.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) ),
			'dashboard'          => array( 'dashboard', __( 'Dashboard', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), __( 'Connection health and sync activity.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) ),
			'web_to_lead'        => array( 'settings', __( 'Web-to-Lead / Web-to-Case', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), __( 'Send leads and cases without API access.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) ),
		);

		foreach ( $defs as $id => $def ) {
			$r->register(
				$id,
				array(
					'tab'         => $def[0],
					'label'       => $def[1],
					'description' => $def[2],
				)
			);
		}
	}
}
