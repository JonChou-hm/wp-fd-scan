<?php

defined( 'ABSPATH' ) || exit;

/**
 * The four tables and everything that reads or writes them.
 *
 * Dates are UTC. Custom tables have no WordPress API, so the queries go straight through $wpdb, always prepared.
 * The tables are small and each admin screen reads them once, so results are not cached.
 */
class Meow_MWAFF_DB {

	const VERSION        = '1';
	const VERSION_OPTION = 'mwaff_db_version';

	public function __construct() {
		global $wpdb;
		foreach ( array( 'affiliates', 'referrals', 'visits', 'payouts' ) as $table ) {
			$wpdb->{ 'mwaff_' . $table } = $wpdb->prefix . 'mwaff_' . $table;
		}
	}

	public function maybe_upgrade() {
		if ( self::VERSION !== get_option( self::VERSION_OPTION ) ) {
			$this->install();
		}
	}

	public function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();

		dbDelta( "CREATE TABLE {$wpdb->mwaff_affiliates} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'active',
			rate decimal(18,4) DEFAULT NULL,
			rate_type varchar(20) NOT NULL DEFAULT 'percentage',
			payment_email varchar(190) NOT NULL DEFAULT '',
			website varchar(255) NOT NULL DEFAULT '',
			promotion text NOT NULL,
			notes text NOT NULL,
			notify tinyint(1) NOT NULL DEFAULT 0,
			visits bigint(20) unsigned NOT NULL DEFAULT 0,
			created datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY user_id (user_id)
		) $charset;" );

		dbDelta( "CREATE TABLE {$wpdb->mwaff_referrals} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			affiliate_id bigint(20) unsigned NOT NULL DEFAULT 0,
			visit_id bigint(20) unsigned NOT NULL DEFAULT 0,
			payout_id bigint(20) unsigned NOT NULL DEFAULT 0,
			shop varchar(20) NOT NULL DEFAULT '',
			order_id bigint(20) unsigned NOT NULL DEFAULT 0,
			description text NOT NULL,
			amount decimal(18,2) NOT NULL DEFAULT 0,
			currency varchar(3) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'pending',
			created datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY affiliate_status (affiliate_id,status),
			KEY shop_order (shop,order_id),
			KEY created (created)
		) $charset;" );

		dbDelta( "CREATE TABLE {$wpdb->mwaff_visits} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			affiliate_id bigint(20) unsigned NOT NULL DEFAULT 0,
			referral_id bigint(20) unsigned NOT NULL DEFAULT 0,
			url varchar(2000) NOT NULL DEFAULT '',
			referrer varchar(2000) NOT NULL DEFAULT '',
			created datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY affiliate_id (affiliate_id),
			KEY created (created)
		) $charset;" );

		dbDelta( "CREATE TABLE {$wpdb->mwaff_payouts} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			affiliate_id bigint(20) unsigned NOT NULL DEFAULT 0,
			amount decimal(18,2) NOT NULL DEFAULT 0,
			sales int(10) unsigned NOT NULL DEFAULT 0,
			method varchar(100) NOT NULL DEFAULT '',
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			created datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY affiliate_id (affiliate_id)
		) $charset;" );

		update_option( self::VERSION_OPTION, self::VERSION, false );
	}

	public function now() {
		return gmdate( 'Y-m-d H:i:s' );
	}

	// ── Affiliates ───────────────────────────────────────────────────────────

	/** One affiliate with their user's name, email and login, or null. */
	public function get_affiliate( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( "SELECT a.*, u.display_name, u.user_email, u.user_login FROM %i a LEFT JOIN %i u ON u.ID = a.user_id WHERE a.id = %d", $wpdb->mwaff_affiliates, $wpdb->users, $id ) );
	}

	public function get_affiliate_by_user( $user_id ) {
		global $wpdb;
		$id = $user_id ? (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE user_id = %d", $wpdb->mwaff_affiliates, $user_id ) ) : 0;
		return $id ? $this->get_affiliate( $id ) : null;
	}

	/** Every affiliate, keyed by ID. $status narrows the list. */
	public function get_affiliates( $status = '' ) {
		global $wpdb;
		$rows = $status
			? $wpdb->get_results( $wpdb->prepare( "SELECT a.*, u.display_name, u.user_email, u.user_login FROM %i a LEFT JOIN %i u ON u.ID = a.user_id WHERE a.status = %s", $wpdb->mwaff_affiliates, $wpdb->users, $status ) )
			: $wpdb->get_results( $wpdb->prepare( "SELECT a.*, u.display_name, u.user_email, u.user_login FROM %i a LEFT JOIN %i u ON u.ID = a.user_id", $wpdb->mwaff_affiliates, $wpdb->users ) );
		$out = array();
		foreach ( $rows as $row ) {
			$out[ (int) $row->id ] = $row;
		}
		return $out;
	}

	public function name_of( $affiliate ) {
		if ( ! $affiliate ) {
			return __( 'Unknown affiliate', 'meow-affiliates' );
		}
		if ( $affiliate->display_name ) {
			return $affiliate->display_name;
		}
		return $affiliate->user_login ? $affiliate->user_login : $affiliate->payment_email;
	}

	/** Where to pay them, and where to write to them. */
	public function email_of( $affiliate ) {
		return $affiliate->payment_email ? $affiliate->payment_email : (string) $affiliate->user_email;
	}

	/** @return int New affiliate ID, or 0. */
	public function insert_affiliate( $data ) {
		global $wpdb;
		$data = array_merge( array( 'status' => 'active', 'rate_type' => 'percentage', 'promotion' => '', 'notes' => '', 'created' => $this->now() ), $data );
		return $wpdb->insert( $wpdb->mwaff_affiliates, $data ) ? (int) $wpdb->insert_id : 0;
	}

	public function update_affiliate( $id, $data ) {
		global $wpdb;
		// A NULL rate means "the default one": $wpdb->update writes NULL for a null value.
		return false !== $wpdb->update( $wpdb->mwaff_affiliates, $data, array( 'id' => (int) $id ) );
	}

	// ── Visits ───────────────────────────────────────────────────────────────

	public function insert_visit( $affiliate_id, $url, $referrer ) {
		global $wpdb;
		$wpdb->insert( $wpdb->mwaff_visits, array(
			'affiliate_id' => (int) $affiliate_id,
			'url'          => substr( $url, 0, 2000 ),
			'referrer'     => substr( $referrer, 0, 2000 ),
			'created'      => $this->now(),
		) );
		$visit_id = (int) $wpdb->insert_id;
		if ( $visit_id ) {
			$wpdb->query( $wpdb->prepare( "UPDATE %i SET visits = visits + 1 WHERE id = %d", $wpdb->mwaff_affiliates, $affiliate_id ) );
		}
		return $visit_id;
	}

	/** The visit belongs to this affiliate and exists: a cookie is only a claim. */
	public function visit_matches( $visit_id, $affiliate_id ) {
		global $wpdb;
		return $visit_id && (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE id = %d AND affiliate_id = %d", $wpdb->mwaff_visits, $visit_id, $affiliate_id ) );
	}

	// ── Referrals ────────────────────────────────────────────────────────────

	public function get_referral( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id = %d", $wpdb->mwaff_referrals, $id ) );
	}

	public function get_referral_by_order( $shop, $order_id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE shop = %s AND order_id = %d ORDER BY id DESC LIMIT 1", $wpdb->mwaff_referrals, $shop, $order_id ) );
	}

	/** @return int New referral ID, or 0. */
	public function insert_referral( $data ) {
		global $wpdb;
		$data = array_merge( array( 'status' => 'pending', 'description' => '', 'created' => $this->now() ), $data );
		if ( ! $wpdb->insert( $wpdb->mwaff_referrals, $data ) ) {
			return 0;
		}
		$id = (int) $wpdb->insert_id;
		if ( ! empty( $data['visit_id'] ) ) {
			$wpdb->update( $wpdb->mwaff_visits, array( 'referral_id' => $id ), array( 'id' => (int) $data['visit_id'] ) );
		}
		return $id;
	}

	/**
	 * Moves a referral to another status. Paid referrals only move through a payout (or its removal).
	 *
	 * @return bool Whether the status changed.
	 */
	public function set_referral_status( $id, $status ) {
		global $wpdb;
		$referral = $this->get_referral( $id );
		if ( ! $referral || $referral->status === $status || 'paid' === $referral->status || ! in_array( $status, array( 'pending', 'unpaid', 'rejected' ), true ) ) {
			return false;
		}
		$wpdb->update( $wpdb->mwaff_referrals, array( 'status' => $status ), array( 'id' => (int) $id ) );
		do_action( 'mwaff_referral_status', (int) $id, $status, $referral->status );
		return true;
	}

	/** Unpaid referrals of one affiliate, oldest first. */
	public function get_unpaid( $affiliate_id ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE affiliate_id = %d AND status = 'unpaid' ORDER BY created ASC, id ASC", $wpdb->mwaff_referrals, $affiliate_id ) );
	}

	// ── Payouts ──────────────────────────────────────────────────────────────

	/**
	 * Records a payout for some of an affiliate's unpaid referrals and marks them paid.
	 *
	 * @param int[] $referral_ids The ones ticked. Anything not theirs or not unpaid is ignored.
	 * @return int How many referrals were paid.
	 */
	public function create_payout( $affiliate_id, $referral_ids, $method ) {
		global $wpdb;
		$wanted = array_map( 'intval', (array) $referral_ids );
		$rows   = array_filter( $this->get_unpaid( $affiliate_id ), function ( $r ) use ( $wanted ) {
			return in_array( (int) $r->id, $wanted, true );
		} );
		if ( ! $rows ) {
			return 0;
		}
		$wpdb->insert( $wpdb->mwaff_payouts, array(
			'affiliate_id' => (int) $affiliate_id,
			'amount'       => array_sum( wp_list_pluck( $rows, 'amount' ) ),
			'sales'        => count( $rows ),
			'method'       => $method,
			'created_by'   => get_current_user_id(),
			'created'      => $this->now(),
		) );
		$payout_id = (int) $wpdb->insert_id;
		if ( ! $payout_id ) {
			return 0;
		}
		foreach ( $rows as $row ) {
			$wpdb->update( $wpdb->mwaff_referrals, array( 'status' => 'paid', 'payout_id' => $payout_id ), array( 'id' => (int) $row->id ) );
		}
		return count( $rows );
	}

	/** Removes a payout: its referrals are unpaid again. */
	public function delete_payout( $payout_id ) {
		global $wpdb;
		$payout_id = (int) $payout_id;
		if ( ! $payout_id || ! $wpdb->delete( $wpdb->mwaff_payouts, array( 'id' => $payout_id ) ) ) {
			return false;
		}
		$wpdb->update( $wpdb->mwaff_referrals, array( 'status' => 'unpaid', 'payout_id' => 0 ), array( 'payout_id' => $payout_id ) );
		return true;
	}

	public function drop_tables() {
		global $wpdb;
		foreach ( array( $wpdb->mwaff_affiliates, $wpdb->mwaff_referrals, $wpdb->mwaff_visits, $wpdb->mwaff_payouts ) as $table ) {
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange -- our own tables, on uninstall.
		}
		delete_option( self::VERSION_OPTION );
	}
}
