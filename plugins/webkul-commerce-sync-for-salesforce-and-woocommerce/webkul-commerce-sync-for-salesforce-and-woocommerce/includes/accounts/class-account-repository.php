<?php
/**
 * Account persistence.
 *
 * @package Webkul\SalesforceConnector
 */

namespace Webkul\SalesforceConnector\Accounts;

use Webkul\SalesforceConnector\Core\Crypto;
use Webkul\SalesforceConnector\Installer;

defined( 'ABSPATH' ) || exit;

/**
 * CRUD for the wksfc_accounts table. Credentials are encrypted at rest.
 */
class Account_Repository {

	/**
	 * Crypto.
	 *
	 * @var Crypto
	 */
	private $crypto;

	/**
	 * Per-request cache.
	 *
	 * @var array<int,Account>
	 */
	private $cache = array();

	/**
	 * Constructor.
	 *
	 * @param Crypto $crypto Crypto.
	 */
	public function __construct( Crypto $crypto ) {
		$this->crypto = $crypto;
	}

	/**
	 * Table name.
	 *
	 * @return string
	 */
	private function table() {
		return Installer::tables()['accounts'];
	}

	/**
	 * Hydrate a row.
	 *
	 * @param object $row Row.
	 * @return Account
	 */
	private function hydrate( $row ) {
		$a               = new Account();
		$a->id           = (int) $row->id;
		$a->name         = (string) $row->name;
		$a->environment  = (string) $row->environment;
		$a->auth_type    = (string) $row->auth_type;
		$a->login_domain = (string) $row->login_domain;
		$a->status       = (string) $row->status;
		$a->credentials  = $this->crypto->decrypt_array( $row->credentials );
		$a->settings     = json_decode( (string) $row->settings, true ) ?: array();
		$a->cache        = json_decode( (string) $row->cache, true ) ?: array();
		$a->last_error   = (string) $row->last_error;
		$a->connected_at = $row->connected_at;
		$a->created_at   = (string) $row->created_at;
		$a->updated_at   = (string) $row->updated_at;
		return $a;
	}

	/**
	 * Get an account.
	 *
	 * @param int $id Id.
	 * @return Account|null
	 */
	public function get( $id ) {
		global $wpdb;
		$id = (int) $id;
		if ( $id <= 0 ) {
			return null;
		}
		if ( ! isset( $this->cache[ $id ] ) ) {
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->table()} WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			if ( ! $row ) {
				return null;
			}
			$this->cache[ $id ] = $this->hydrate( $row );
		}
		return $this->cache[ $id ];
	}

	/**
	 * All accounts.
	 *
	 * @param array $args { @type string $status Optional status filter. }
	 * @return Account[]
	 */
	public function all( array $args = array() ) {
		global $wpdb;
		if ( ! empty( $args['status'] ) ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$this->table()} WHERE status = %s ORDER BY id ASC", $args['status'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		} else {
			$rows = $wpdb->get_results( "SELECT * FROM {$this->table()} ORDER BY id ASC" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		}
		$out = array();
		foreach ( (array) $rows as $row ) {
			$account                     = $this->hydrate( $row );
			$this->cache[ $account->id ] = $account;
			$out[]                       = $account;
		}
		return $out;
	}

	/**
	 * Count accounts by status.
	 *
	 * @return array<string,int>
	 */
	public function count_by_status() {
		global $wpdb;
		$rows = $wpdb->get_results( "SELECT status, COUNT(*) AS c FROM {$this->table()} GROUP BY status" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$out[ $row->status ] = (int) $row->c;
		}
		return $out;
	}

	/**
	 * Create.
	 *
	 * @param array $data Fields: name, environment, auth_type, login_domain, credentials, settings.
	 * @return Account|\WP_Error
	 */
	public function create( array $data ) {
		global $wpdb;
		$now = current_time( 'mysql', true );
		$row = array(
			'name'         => '',
			'environment'  => 'production',
			'auth_type'    => Account::AUTH_OAUTH,
			'login_domain' => '',
			'status'       => Account::STATUS_DRAFT,
			'credentials'  => $this->crypto->encrypt_array( (array) ( $data['credentials'] ?? array() ) ),
			'settings'     => wp_json_encode( (array) ( $data['settings'] ?? array() ) ),
			'cache'        => wp_json_encode( array() ),
			'created_at'   => $now,
			'updated_at'   => $now,
		);
		foreach ( array( 'name', 'environment', 'auth_type', 'login_domain', 'status' ) as $key ) {
			if ( isset( $data[ $key ] ) ) {
				$row[ $key ] = (string) $data[ $key ];
			}
		}
		if ( false === $wpdb->insert( $this->table(), $row ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return new \WP_Error( 'wksfc_db_error', __( 'Could not save the account.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) );
		}
		$account = $this->get( (int) $wpdb->insert_id );
		if ( $account && '' === $account->name ) {
			/* translators: %d: account id. */
			$this->update( $account->id, array( 'name' => sprintf( __( 'Salesforce account #%d', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), $account->id ) ) );
			$account = $this->get( $account->id );
		}

		/**
		 * Fires after an account was created.
		 *
		 * @since 1.0.0
		 * @param Account $account Account.
		 */
		do_action( 'wksfc_account_created', $account );
		return $account;
	}

	/**
	 * Update columns. `credentials`, `settings` and `cache` are merged into existing values.
	 *
	 * @param int   $id   Id.
	 * @param array $data Data.
	 * @return bool
	 */
	public function update( $id, array $data ) {
		global $wpdb;
		$account = $this->get( $id );
		if ( ! $account ) {
			return false;
		}
		$row = array( 'updated_at' => current_time( 'mysql', true ) );
		foreach ( array( 'name', 'environment', 'auth_type', 'login_domain', 'status', 'last_error', 'connected_at' ) as $key ) {
			if ( array_key_exists( $key, $data ) ) {
				$row[ $key ] = null === $data[ $key ] ? null : (string) $data[ $key ];
			}
		}
		if ( isset( $data['credentials'] ) ) {
			$creds              = array_filter( array_merge( $account->credentials, (array) $data['credentials'] ), static fn( $v ) => null !== $v );
			$row['credentials'] = $this->crypto->encrypt_array( $creds );
		}
		if ( isset( $data['settings'] ) ) {
			$row['settings'] = wp_json_encode( array_merge( $account->settings, (array) $data['settings'] ) );
		}
		if ( isset( $data['cache'] ) ) {
			$row['cache'] = wp_json_encode( array_merge( $account->cache, (array) $data['cache'] ) );
		}
		$ok = false !== $wpdb->update( $this->table(), $row, array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		unset( $this->cache[ (int) $id ] );
		wksfc()->forget_client( $id );
		return $ok;
	}

	/**
	 * Replace credentials entirely (used on disconnect).
	 *
	 * @param int   $id    Id.
	 * @param array $creds Credentials.
	 */
	public function replace_credentials( $id, array $creds ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update(
			$this->table(),
			array(
				'credentials' => $this->crypto->encrypt_array( $creds ),
				'updated_at'  => current_time( 'mysql', true ),
			),
			array( 'id' => (int) $id )
		);
		unset( $this->cache[ (int) $id ] );
		wksfc()->forget_client( $id );
	}

	/**
	 * Delete an account (feeds are deactivated, links removed).
	 *
	 * @param int $id Id.
	 * @return bool
	 */
	public function delete( $id ) {
		global $wpdb;
		$id = (int) $id;

		/**
		 * Fires before an account is deleted.
		 *
		 * @since 1.0.0
		 * @param int $id Account id.
		 */
		do_action( 'wksfc_before_account_delete', $id );

		$tables = Installer::tables();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update(
			$tables['feeds'],
			array(
				'status'     => 'inactive',
				'account_id' => 0,
			),
			array( 'account_id' => $id )
		);
		$wpdb->delete( $tables['object_map'], array( 'account_id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$ok = (bool) $wpdb->delete( $this->table(), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		unset( $this->cache[ $id ] );
		wksfc()->forget_client( $id );
		return $ok;
	}
}
