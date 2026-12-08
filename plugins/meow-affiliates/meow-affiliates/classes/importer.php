<?php

defined( 'ABSPATH' ) || exit;

/**
 * Brings affiliates, referrals, visits, payouts and settings over from AffiliateWP's tables, so a shop can
 * switch without losing its history. IDs are kept: the links affiliates already shared keep working.
 */
class Meow_MWAFF_Importer {

	private $core;

	public function __construct( $core ) {
		$this->core = $core;
	}

	/** Table prefix (after the WordPress one) => the option holding that plugin's settings. */
	private function known_sources() {
		return array(
			'affiliate_wp_' => 'affwp_settings',
			'meow_aff_'     => 'maff_settings',
		);
	}

	/**
	 * The sources found in this database.
	 *
	 * @return array Source prefix => counts ('affiliates', 'referrals', 'visits', 'payouts').
	 */
	public function sources() {
		global $wpdb;
		$found = array();
		foreach ( $this->known_sources() as $source => $option ) {
			$table = $wpdb->prefix . $source . 'affiliates';
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) {
				continue;
			}
			$found[ $source ] = array();
			foreach ( array( 'affiliates', 'referrals', 'visits', 'payouts' ) as $name ) {
				$found[ $source ][ $name ] = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $this->table( $source, $name ) ) );
			}
		}
		return $found;
	}

	/** A table of the plugin we import from, passed to queries through the %i placeholder. */
	private function table( $source, $name ) {
		global $wpdb;
		return $wpdb->prefix . $source . $name;
	}

	/** Importing keeps the original IDs, so it only runs into empty tables. */
	public function can_import() {
		global $wpdb;
		return 0 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $wpdb->mwaff_affiliates ) ) && 0 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $wpdb->mwaff_referrals ) );
	}

	/**
	 * @return array|WP_Error Counts of what was imported.
	 */
	public function run( $source ) {
		global $wpdb;
		$sources = $this->known_sources();
		if ( ! isset( $sources[ $source ] ) || ! isset( $this->sources()[ $source ] ) ) {
			return new WP_Error( 'mwaff_no_source', __( 'Nothing to import from.', 'meow-affiliates' ) );
		}
		if ( ! $this->can_import() ) {
			return new WP_Error( 'mwaff_not_empty', __( 'Meow Affiliates already has affiliates or referrals. Import only works into an empty plugin.', 'meow-affiliates' ) );
		}
		$affiliates = $this->table( $source, 'affiliates' );
		$meta       = $this->table( $source, 'affiliatemeta' );
		$referrals  = $this->table( $source, 'referrals' );
		$visits     = $this->table( $source, 'visits' );
		$payouts    = $this->table( $source, 'payouts' );

		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO %i (id, user_id, status, rate, rate_type, payment_email, website, promotion, notes, notify, visits, created)
				SELECT a.affiliate_id, a.user_id, IF(a.status = 'inactive', 'paused', a.status), IF(a.rate = '' OR a.rate IS NULL, NULL, a.rate), IF(a.rate_type = 'flat', 'flat', 'percentage'), IFNULL(a.payment_email, ''),
					IFNULL(u.user_url, ''), IFNULL(p.meta_value, ''), IFNULL(n.meta_value, ''), IF(r.meta_value IS NULL OR r.meta_value IN ('', '0'), 0, 1), a.visits, a.date_registered
				FROM %i a
				LEFT JOIN %i u ON u.ID = a.user_id
				LEFT JOIN %i p ON p.affiliate_id = a.affiliate_id AND p.meta_key = 'promotion_method'
				LEFT JOIN %i n ON n.affiliate_id = a.affiliate_id AND n.meta_key = 'notes'
				LEFT JOIN %i r ON r.affiliate_id = a.affiliate_id AND r.meta_key = 'referral_notifications'
				GROUP BY a.affiliate_id",
				$wpdb->mwaff_affiliates,
				$affiliates,
				$wpdb->users,
				$meta,
				$meta,
				$meta
			)
		);

		// Drafts and failed referrals were orders that never went through: they stay behind.
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO %i (id, affiliate_id, visit_id, payout_id, shop, order_id, description, amount, currency, status, created)
				SELECT referral_id, affiliate_id, visit_id, payout_id, context, CAST(reference AS UNSIGNED), IFNULL(description, ''), amount, UPPER(LEFT(IFNULL(currency, ''), 3)), status, date
				FROM %i WHERE status IN ('pending', 'unpaid', 'paid', 'rejected')",
				$wpdb->mwaff_referrals,
				$referrals
			)
		);

		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO %i (id, affiliate_id, referral_id, url, referrer, created)
				SELECT v.visit_id, v.affiliate_id, IF(r.id IS NULL, 0, v.referral_id), LEFT(IFNULL(v.url, ''), 2000), LEFT(IFNULL(v.referrer, ''), 2000), v.date
				FROM %i v LEFT JOIN %i r ON r.id = v.referral_id",
				$wpdb->mwaff_visits,
				$visits,
				$wpdb->mwaff_referrals
			)
		);

		// A payout lists its referrals as "12,15,18".
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO %i (id, affiliate_id, amount, sales, method, created_by, created)
				SELECT payout_id, affiliate_id, amount, IF(referrals = '' OR referrals IS NULL, 0, LENGTH(referrals) - LENGTH(REPLACE(referrals, ',', '')) + 1), IFNULL(payout_method, ''), owner, date
				FROM %i WHERE status = 'paid'",
				$wpdb->mwaff_payouts,
				$payouts
			)
		);
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT payout_id, referrals FROM %i WHERE status = 'paid' AND referrals <> ''", $payouts ) ) as $payout ) {
			foreach ( array_filter( array_map( 'absint', explode( ',', $payout->referrals ) ) ) as $referral_id ) {
				$wpdb->update( $wpdb->mwaff_referrals, array( 'payout_id' => (int) $payout->payout_id ), array( 'id' => $referral_id ) );
			}
		}

		$this->import_settings( (array) get_option( $sources[ $source ], array() ) );

		return array(
			'affiliates' => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $wpdb->mwaff_affiliates ) ),
			'referrals'  => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $wpdb->mwaff_referrals ) ),
			'visits'     => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $wpdb->mwaff_visits ) ),
			'payouts'    => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $wpdb->mwaff_payouts ) ),
		);
	}

	private function import_settings( $old ) {
		if ( ! $old ) {
			return;
		}
		$get = function ( $key, $default = '' ) use ( $old ) {
			return isset( $old[ $key ] ) ? $old[ $key ] : $default;
		};
		$new = array(
			'variable'         => sanitize_key( $get( 'referral_var', 'ref' ) ),
			'rate'             => (float) $get( 'referral_rate', 20 ),
			'rate_type'        => 'flat' === $get( 'referral_rate_type' ) ? 'flat' : 'percentage',
			'cookie_days'      => max( 1, (int) $get( 'cookie_exp', 30 ) ),
			'last_wins'        => (bool) $get( 'referral_credit_last' ),
			'exclude_tax'      => (bool) $get( 'exclude_tax' ),
			'exclude_shipping' => (bool) $get( 'exclude_shipping' ),
			'exclude_renewals' => (bool) $get( 'edd_disable_on_renewals' ),
			'exclude_upgrades' => (bool) $get( 'edd_disable_on_upgrades' ),
			'reject_on_refund' => (bool) $get( 'revoke_on_refund' ),
			'skip_free_orders' => (bool) $get( 'ignore_zero_referrals' ),
			'area_page'        => absint( $get( 'affiliates_page', 0 ) ),
			'applications'     => (bool) $get( 'allow_affiliate_registration' ),
			'approve'          => (bool) $get( 'require_approval' ),
			'terms_page'       => absint( $get( 'terms_of_use', 0 ) ),
			'currency'         => strtoupper( sanitize_key( $get( 'currency' ) ) ),
			'from_name'        => sanitize_text_field( $get( 'from_name' ) ),
			'from_email'       => sanitize_email( $get( 'from_email' ) ),
			'manager_email'    => sanitize_email( $get( 'affiliate_manager_email' ) ),
			'email_logo'       => esc_url_raw( $get( 'email_logo' ) ),
			'email_plain'      => 'none' === $get( 'email_template' ),
		);

		// Our email => their switch, subject and text.
		$map = array(
			'affiliate_commission' => array( 'affiliate_new_referral_email', 'referral_subject', 'referral_email' ),
			'affiliate_accepted'   => array( 'affiliate_application_accepted_email', 'accepted_subject', 'accepted_email' ),
			'affiliate_received'   => array( 'affiliate_application_pending_email', 'pending_subject', 'pending_email' ),
			'affiliate_rejected'   => array( 'affiliate_application_rejected_email', 'rejection_subject', 'rejection_email' ),
			'admin_commission'     => array( 'admin_new_referral_email', 'new_admin_referral_subject', 'new_admin_referral_email' ),
			'admin_application'    => array( 'admin_affiliate_registration_email', 'registration_subject', 'registration_email' ),
		);
		$tags     = array( '{login_url}' => '{area_url}', '{user_name}' => '{username}', '{user_email}' => '{email}', '{promo_method}' => '{promotion}', '{referral_rate}' => '{rate}' );
		$switches = (array) $get( 'email_notifications', array() );
		foreach ( $map as $ours => $theirs ) {
			$new['emails'][ $ours ] = array(
				'on'      => isset( $switches[ $theirs[0] ] ),
				'subject' => sanitize_text_field( strtr( (string) $get( $theirs[1] ), $tags ) ),
				'body'    => wp_kses_post( strtr( (string) $get( $theirs[2] ), $tags ) ),
			);
		}
		$this->core->update_options( $new );
	}
}
