<?php
/**
 * Lightweight audit event dispatcher.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Audit_Service
 */
class NXTAF_Audit_Service {


	/**
	 * Trigger a submitted event.
	 *
	 * @param  array $application Application data.
	 * @param  array $context     Event context.
	 * @return void
	 */
	public function application_submitted( $application, $context = array() ) {
		$this->dispatch( 'application_submitted', $application, $context );
	}

	/**
	 * Trigger an approved event.
	 *
	 * @param  array $application Application data.
	 * @param  array $context     Event context.
	 * @return void
	 */
	public function application_approved( $application, $context = array() ) {
		$this->dispatch( 'application_approved', $application, $context );
	}

	/**
	 * Trigger a rejected event.
	 *
	 * @param  array $application Application data.
	 * @param  array $context     Event context.
	 * @return void
	 */
	public function application_rejected( $application, $context = array() ) {
		$this->dispatch( 'application_rejected', $application, $context );
	}

	/**
	 * Trigger a blocked event.
	 *
	 * @param  array $application Application data.
	 * @param  array $context     Event context.
	 * @return void
	 */
	public function application_blocked( $application, $context = array() ) {
		$this->dispatch( 'application_blocked', $application, $context );
	}

	/**
	 * Trigger a pending-info event.
	 *
	 * @param  array $application Application data.
	 * @param  array $context     Event context.
	 * @return void
	 */
	public function application_info_requested( $application, $context = array() ) {
		$this->dispatch( 'application_info_requested', $application, $context );
	}

	/**
	 * Trigger a note-updated event.
	 *
	 * @param  array $application Application data.
	 * @param  array $context     Event context.
	 * @return void
	 */
	public function application_note_updated( $application, $context = array() ) {
		$this->dispatch( 'application_note_updated', $application, $context );
	}

	/**
	 * Trigger an affiliate trashed event.
	 *
	 * @param  array $affiliate Affiliate data.
	 * @param  array $context   Event context.
	 * @return void
	 */
	public function affiliate_trashed( $affiliate, $context = array() ) {
		$this->dispatch( 'affiliate_trashed', $affiliate, $context );
	}

	/**
	 * Trigger an affiliate restored event.
	 *
	 * @param  array $affiliate Affiliate data.
	 * @param  array $context   Event context.
	 * @return void
	 */
	public function affiliate_restored( $affiliate, $context = array() ) {
		$this->dispatch( 'affiliate_restored', $affiliate, $context );
	}

	/**
	 * Trigger an affiliate permanently deleted event.
	 *
	 * @param  array $affiliate Affiliate data.
	 * @param  array $context   Event context.
	 * @return void
	 */
	public function affiliate_deleted_permanently( $affiliate, $context = array() ) {
		$this->dispatch( 'affiliate_deleted_permanently', $affiliate, $context );
	}

	/**
	 * Trigger an affiliate restore conflict event.
	 *
	 * @param  array $affiliate Affiliate data.
	 * @param  array $context   Event context.
	 * @return void
	 */
	public function affiliate_restore_conflict_detected( $affiliate, $context = array() ) {
		$this->dispatch( 'affiliate_restore_conflict_detected', $affiliate, $context );
	}

	/**
	 * Trigger an application identity conflict block event.
	 *
	 * @param  array $payload Submission payload.
	 * @param  array $context Event context.
	 * @return void
	 */
	public function affiliate_application_blocked_identity_conflict( $payload, $context = array() ) {
		$this->dispatch( 'affiliate_application_blocked_identity_conflict', $payload, $context );
	}

	/**
	 * Trigger an affiliate updated event.
	 *
	 * @param  array $affiliate Affiliate data.
	 * @param  array $context   Event context.
	 * @return void
	 */
	public function affiliate_updated( $affiliate, $context = array() ) {
		$this->dispatch( 'affiliate_updated', $affiliate, $context );
	}

	/**
	 * Trigger an affiliate referral code updated event.
	 *
	 * @param  array $affiliate Affiliate data.
	 * @param  array $context   Event context.
	 * @return void
	 */
	public function affiliate_referral_code_updated( $affiliate, $context = array() ) {
		$this->dispatch( 'affiliate_referral_code_updated', $affiliate, $context );
	}

	/**
	 * Trigger an affiliate status changed event.
	 *
	 * @param  array $affiliate Affiliate data.
	 * @param  array $context   Event context.
	 * @return void
	 */
	public function affiliate_status_changed( $affiliate, $context = array() ) {
		$this->dispatch( 'affiliate_status_changed', $affiliate, $context );
	}

	/**
	 * Trigger an affiliate portal status changed event.
	 *
	 * @param  array $affiliate Affiliate data.
	 * @param  array $context   Event context.
	 * @return void
	 */
	public function affiliate_portal_status_changed( $affiliate, $context = array() ) {
		$this->dispatch( 'affiliate_portal_status_changed', $affiliate, $context );
	}

	/**
	 * Trigger a coupon mapping created event.
	 *
	 * @param  array $mapping Coupon mapping data.
	 * @param  array $context Event context.
	 * @return void
	 */
	public function coupon_mapping_created( $mapping, $context = array() ) {
		$this->dispatch( 'coupon_mapping_created', $mapping, $context );
	}

	/**
	 * Trigger a coupon mapping updated event.
	 *
	 * @param  array $mapping Coupon mapping data.
	 * @param  array $context Event context.
	 * @return void
	 */
	public function coupon_mapping_updated( $mapping, $context = array() ) {
		$this->dispatch( 'coupon_mapping_updated', $mapping, $context );
	}

	/**
	 * Trigger a coupon mapping unassigned event.
	 *
	 * @param  array $mapping Coupon mapping data.
	 * @param  array $context Event context.
	 * @return void
	 */
	public function coupon_mapping_unassigned( $mapping, $context = array() ) {
		$this->dispatch( 'coupon_mapping_unassigned', $mapping, $context );
	}

	/**
	 * Trigger a coupon mappings synced event.
	 *
	 * @param  array $summary Sync summary.
	 * @param  array $context Event context.
	 * @return void
	 */
	public function coupon_mappings_synced( $summary, $context = array() ) {
		$this->dispatch( 'coupon_mappings_synced', $summary, $context );
	}

	/**
	 * Trigger a tracking-recorded event.
	 *
	 * @param  array $tracking Tracking data.
	 * @param  array $context  Event context.
	 * @return void
	 */
	public function tracking_recorded( $tracking, $context = array() ) {
		$this->dispatch( 'tracking_recorded', $tracking, $context );
	}

	/**
	 * Trigger a tracking-rejected event.
	 *
	 * @param  array $tracking Tracking data.
	 * @param  array $context  Event context.
	 * @return void
	 */
	public function tracking_rejected( $tracking, $context = array() ) {
		$this->dispatch( 'tracking_rejected', $tracking, $context );
	}

	/**
	 * Trigger a tracking-invalidated event.
	 *
	 * @param  array $tracking Tracking data.
	 * @param  array $context  Event context.
	 * @return void
	 */
	public function tracking_invalidated( $tracking, $context = array() ) {
		$this->dispatch( 'tracking_invalidated', $tracking, $context );
	}

	/**
	 * Trigger a commission-generated event.
	 *
	 * @param  array $commission Commission data.
	 * @param  array $context    Event context.
	 * @return void
	 */
	public function commission_generated( $commission, $context = array() ) {
		$this->dispatch( 'commission_generated', $commission, $context );
	}

	/**
	 * Trigger a commission-approved event.
	 *
	 * @param  array $commission Commission data.
	 * @param  array $context    Event context.
	 * @return void
	 */
	public function commission_approved( $commission, $context = array() ) {
		$this->dispatch( 'commission_approved', $commission, $context );
	}

	/**
	 * Trigger a commission-rejected event.
	 *
	 * @param  array $commission Commission data.
	 * @param  array $context    Event context.
	 * @return void
	 */
	public function commission_rejected( $commission, $context = array() ) {
		$this->dispatch( 'commission_rejected', $commission, $context );
	}

	/**
	 * Trigger a commission-paid event.
	 *
	 * @param  array $commission Commission data.
	 * @param  array $context    Event context.
	 * @return void
	 */
	public function commission_paid( $commission, $context = array() ) {
		$this->dispatch( 'commission_paid', $commission, $context );
	}

	/**
	 * Trigger a commission-invalidated event.
	 *
	 * @param  array $commission Commission data.
	 * @param  array $context    Event context.
	 * @return void
	 */
	public function commission_invalidated( $commission, $context = array() ) {
		$this->dispatch( 'commission_invalidated', $commission, $context );
	}

	/**
	 * Trigger a commission refund-adjusted event.
	 *
	 * @param  array $commission Commission data.
	 * @param  array $context    Event context.
	 * @return void
	 */
	public function commission_refund_adjusted( $commission, $context = array() ) {
		$this->dispatch( 'commission_refund_adjusted', $commission, $context );
	}

	/**
	 * Dispatch audit hooks.
	 *
	 * @param  string $event   Event key.
	 * @param  array  $subject Event subject data.
	 * @param  array  $context Event context.
	 * @return void
	 */
	protected function dispatch( $event, $subject, $context = array() ) {
		do_action( 'nxtaf_audit_event', $event, $subject, $context );
		do_action( 'nxtaf_' . $event, $subject, $context );
	}
}
