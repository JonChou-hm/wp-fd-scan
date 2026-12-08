<?php
/**
 * Cached Salesforce metadata (object list + field describes).
 *
 * @package Webkul\SalesforceConnector
 */

namespace Webkul\SalesforceConnector\Api;

defined( 'ABSPATH' ) || exit;

/**
 * Stores trimmed describe results in transients (12 hours).
 */
class Describe_Cache {

	const TTL = 12 * HOUR_IN_SECONDS;

	/**
	 * Transient key.
	 *
	 * @param int    $account_id Account.
	 * @param string $what       Suffix.
	 * @return string
	 */
	private static function key( $account_id, $what ) {
		return 'wksfc_md_' . (int) $account_id . '_' . md5( $what );
	}

	/**
	 * Createable / updateable objects.
	 *
	 * @param Client $client  Client.
	 * @param bool   $refresh Refresh.
	 * @return array|\WP_Error List of {name,label,custom,createable,updateable}.
	 */
	public static function objects( Client $client, $refresh = false ) {
		$key = self::key( $client->account()->id, 'objects' );
		if ( ! $refresh ) {
			$cached = get_transient( $key );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}
		$result = $client->request( 'GET', 'sobjects' );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$list = array();
		foreach ( (array) ( $result['sobjects'] ?? array() ) as $o ) {
			if ( empty( $o['createable'] ) || empty( $o['layoutable'] ) ) {
				continue;
			}
			$list[] = array(
				'name'       => (string) $o['name'],
				'label'      => (string) $o['label'],
				'custom'     => ! empty( $o['custom'] ),
				'createable' => true,
				'updateable' => ! empty( $o['updateable'] ),
			);
		}
		usort( $list, static fn( $a, $b ) => strcasecmp( $a['label'], $b['label'] ) );
		set_transient( $key, $list, self::TTL );
		return $list;
	}

	/**
	 * Describe an object.
	 *
	 * @param Client $client  Client.
	 * @param string $object  SObject API name.
	 * @param bool   $refresh Refresh.
	 * @return array|\WP_Error {name,label,fields:{api => field}}.
	 */
	public static function describe( Client $client, $object, $refresh = false ) {
		$object = preg_replace( '/[^A-Za-z0-9_]/', '', (string) $object );
		if ( '' === $object ) {
			return new \WP_Error( 'wksfc_bad_object', __( 'Invalid Salesforce object.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) );
		}
		$key = self::key( $client->account()->id, 'describe:' . $object );
		if ( ! $refresh ) {
			$cached = get_transient( $key );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}
		$result = $client->request( 'GET', 'sobjects/' . $object . '/describe' );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$fields = array();
		foreach ( (array) ( $result['fields'] ?? array() ) as $f ) {
			$required = ! empty( $f['createable'] ) && empty( $f['nillable'] ) && empty( $f['defaultedOnCreate'] ) && 'boolean' !== $f['type'];
			$picklist = array();
			foreach ( (array) ( $f['picklistValues'] ?? array() ) as $p ) {
				if ( ! empty( $p['active'] ) ) {
					$picklist[] = array(
						'value' => (string) $p['value'],
						'label' => (string) $p['label'],
					);
				}
			}
			$fields[ $f['name'] ] = array(
				'name'       => (string) $f['name'],
				'label'      => (string) $f['label'],
				'type'       => (string) $f['type'],
				'length'     => (int) ( $f['length'] ?? 0 ),
				'custom'     => ! empty( $f['custom'] ),
				'createable' => ! empty( $f['createable'] ),
				'updateable' => ! empty( $f['updateable'] ),
				'required'   => $required || ( ! empty( $f['nameField'] ) && ! empty( $f['createable'] ) ),
				'external'   => ! empty( $f['externalId'] ),
				'filterable' => ! empty( $f['filterable'] ),
				'reference'  => (array) ( $f['referenceTo'] ?? array() ),
				'picklist'   => $picklist,
			);
		}
		$data = array(
			'name'   => (string) ( $result['name'] ?? $object ),
			'label'  => (string) ( $result['label'] ?? $object ),
			'fields' => $fields,
		);
		set_transient( $key, $data, self::TTL );
		return $data;
	}

	/**
	 * Clear cached metadata for an account.
	 *
	 * @param int $account_id Account id.
	 */
	public static function flush( $account_id ) {
		global $wpdb;
		$like = $wpdb->esc_like( '_transient_wksfc_md_' . (int) $account_id . '_' ) . '%';
		$keys = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( $keys as $option ) {
			delete_transient( substr( $option, strlen( '_transient_' ) ) );
		}
	}
}
