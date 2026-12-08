<?php
/**
 * Admin action handler for WhatsApp Broadcast Campaigns.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\Admin;

use Revenuza\RevenueAutomation\Core\EntitlementManager;
use Revenuza\RevenueAutomation\Support\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * Class CampaignHandler
 */
final class CampaignHandler {

	/**
	 * Register admin post hooks.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'admin_post_revenuza_save_campaign', array( $this, 'handle_save_campaign' ) );
		add_action( 'admin_post_revenuza_pause_campaign', array( $this, 'handle_pause_campaign' ) );
		add_action( 'admin_post_revenuza_resume_campaign', array( $this, 'handle_resume_campaign' ) );
		add_action( 'admin_post_revenuza_cancel_campaign', array( $this, 'handle_cancel_campaign' ) );
		add_action( 'admin_post_revenuza_archive_campaign', array( $this, 'handle_archive_campaign' ) );
	}

	/**
	 * Handle campaign save / schedule request.
	 *
	 * @return void
	 */
	public function handle_save_campaign(): void {
		if ( ! current_user_can( Menu::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'revenuza-revenue-automation' ) );
		}

		check_admin_referer( 'revenuza_save_campaign', '_revenuza_campaign_nonce' );

		if ( ! EntitlementManager::can( 'campaigns' ) ) {
			Helpers::redirect_and_exit(
				add_query_arg(
					array(
						'page'       => 'revenuza-campaigns',
						'revenuza_notice' => 'pro_required',
					),
					admin_url( 'admin.php' )
				)
			);
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above.
		$campaign_id = isset( $_POST['campaign_id'] ) ? absint( $_POST['campaign_id'] ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above.
		$name = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above.
		$template_id = isset( $_POST['template_id'] ) ? absint( $_POST['template_id'] ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above.
		$scheduled_at = isset( $_POST['scheduled_at'] ) ? sanitize_text_field( wp_unslash( $_POST['scheduled_at'] ) ) : '';

		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized at boundary via self::sanitize_segment_filters().
		$raw_segment_filters = isset( $_POST['segment_filters'] ) && is_array( $_POST['segment_filters'] )
			? wp_unslash( $_POST['segment_filters'] )
			: array();
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$segment_filters = self::sanitize_segment_filters( $raw_segment_filters );

		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized at boundary via self::sanitize_coupon_config().
		$raw_coupon_config = isset( $_POST['coupon_config'] ) && is_array( $_POST['coupon_config'] )
			? wp_unslash( $_POST['coupon_config'] )
			: array();
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$coupon_config = self::sanitize_coupon_config( $raw_coupon_config );

		$data = array(
			'name'            => $name,
			'template_id'     => $template_id,
			'segment_filters' => $segment_filters,
			'coupon_config'   => $coupon_config,
			'scheduled_at'    => $scheduled_at,
		);

		$service = apply_filters( 'revenuza_campaign_service_instance', null );
		if ( $service && method_exists( $service, 'save_campaign' ) ) {
			$saved_id = $service->save_campaign( $campaign_id, $data );
			$notice   = $saved_id > 0 ? 'campaign_saved' : 'campaign_error';
		} else {
			$notice = 'service_unavailable';
		}

		Helpers::redirect_and_exit(
			add_query_arg(
				array(
					'page'       => 'revenuza-campaigns',
					'revenuza_notice' => $notice,
				),
				admin_url( 'admin.php' )
			)
		);
	}

	/**
	 * Handle campaign pause action.
	 *
	 * @return void
	 */
	public function handle_pause_campaign(): void {
		$this->handle_state_action( 'pause' );
	}

	/**
	 * Handle campaign resume action.
	 *
	 * @return void
	 */
	public function handle_resume_campaign(): void {
		$this->handle_state_action( 'resume' );
	}

	/**
	 * Handle campaign cancel action.
	 *
	 * @return void
	 */
	public function handle_cancel_campaign(): void {
		$this->handle_state_action( 'cancel' );
	}

	/**
	 * Handle campaign archive action.
	 *
	 * @return void
	 */
	public function handle_archive_campaign(): void {
		$this->handle_state_action( 'archive' );
	}

	/**
	 * Helper for campaign state transition actions.
	 *
	 * @param string $action Action name ('pause', 'resume', 'cancel', 'archive').
	 * @return void
	 */
	private function handle_state_action( string $action ): void {
		if ( ! current_user_can( Menu::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'revenuza-revenue-automation' ) );
		}

		check_admin_referer( 'revenuza_' . $action . '_campaign', '_revenuza_campaign_nonce' );

		if ( ! EntitlementManager::can( 'campaigns' ) ) {
			Helpers::redirect_and_exit(
				add_query_arg(
					array(
						'page'       => 'revenuza-campaigns',
						'revenuza_notice' => 'pro_required',
					),
					admin_url( 'admin.php' )
				)
			);
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked via check_admin_referer above.
		$campaign_id = isset( $_GET['campaign_id'] ) ? absint( $_GET['campaign_id'] ) : ( isset( $_POST['campaign_id'] ) ? absint( $_POST['campaign_id'] ) : 0 );

		$service = apply_filters( 'revenuza_campaign_service_instance', null );
		$success = false;

		if ( $service && $campaign_id > 0 ) {
			switch ( $action ) {
				case 'pause':
					$success = method_exists( $service, 'pause_campaign' ) ? $service->pause_campaign( $campaign_id ) : false;
					break;
				case 'resume':
					$success = method_exists( $service, 'resume_campaign' ) ? $service->resume_campaign( $campaign_id ) : false;
					break;
				case 'cancel':
					$success = method_exists( $service, 'cancel_campaign' ) ? $service->cancel_campaign( $campaign_id ) : false;
					break;
				case 'archive':
					$success = method_exists( $service, 'archive_campaign' ) ? $service->archive_campaign( $campaign_id ) : false;
					break;
			}
		}

		Helpers::redirect_and_exit(
			add_query_arg(
				array(
					'page'       => 'revenuza-campaigns',
					'revenuza_notice' => $success ? 'campaign_' . $action . 'd' : 'campaign_error',
				),
				admin_url( 'admin.php' )
			)
		);
	}

	/**
	 * Sanitize and validate audience segment filter parameters.
	 *
	 * Allows only documented filter keys: min_spend, min_orders, days_inactive, product_ids, product_categories.
	 * Discards unexpected keys, nested objects, and enforces reasonable array bounds.
	 *
	 * @param mixed $raw Raw input array.
	 * @return array<string, mixed> Sanitized filter configuration.
	 */
	public static function sanitize_segment_filters( $raw ): array {
		if ( ! is_array( $raw ) ) {
			return array();
		}

		$sanitized = array();

		// min_spend: non-negative float, capped at 10,000,000.
		if ( isset( $raw['min_spend'] ) && is_numeric( $raw['min_spend'] ) ) {
			$min_spend = floatval( $raw['min_spend'] );
			if ( $min_spend >= 0 && $min_spend <= 10000000 ) {
				$sanitized['min_spend'] = round( $min_spend, 2 );
			}
		}

		// min_orders: non-negative integer, capped at 1,000,000.
		if ( isset( $raw['min_orders'] ) && is_numeric( $raw['min_orders'] ) ) {
			$min_orders = absint( $raw['min_orders'] );
			if ( $min_orders <= 1000000 ) {
				$sanitized['min_orders'] = $min_orders;
			}
		}

		// days_inactive: non-negative integer, capped at 10,000.
		if ( isset( $raw['days_inactive'] ) && is_numeric( $raw['days_inactive'] ) ) {
			$days_inactive = absint( $raw['days_inactive'] );
			if ( $days_inactive <= 10000 ) {
				$sanitized['days_inactive'] = $days_inactive;
			}
		}

		// product_ids: list of positive integers, maximum 100 entries.
		if ( isset( $raw['product_ids'] ) && is_array( $raw['product_ids'] ) ) {
			$product_ids = array();
			$count       = 0;
			foreach ( $raw['product_ids'] as $pid ) {
				if ( is_numeric( $pid ) && (int) $pid > 0 ) {
					$product_ids[] = absint( $pid );
					++$count;
					if ( $count >= 100 ) {
						break;
					}
				}
			}
			if ( ! empty( $product_ids ) ) {
				$sanitized['product_ids'] = array_values( array_unique( $product_ids ) );
			}
		}

		// product_categories: list of sanitized category slugs, maximum 50 entries.
		if ( isset( $raw['product_categories'] ) && is_array( $raw['product_categories'] ) ) {
			$cats  = array();
			$count = 0;
			foreach ( $raw['product_categories'] as $cat ) {
				if ( is_string( $cat ) ) {
					$clean_cat = sanitize_key( substr( $cat, 0, 100 ) );
					if ( '' !== $clean_cat ) {
						$cats[] = $clean_cat;
						++$count;
						if ( $count >= 50 ) {
							break;
						}
					}
				}
			}
			if ( ! empty( $cats ) ) {
				$sanitized['product_categories'] = array_values( array_unique( $cats ) );
			}
		}

		return $sanitized;
	}

	/**
	 * Sanitize and validate coupon configuration parameters.
	 *
	 * Allows only supported discount types and parameters. Discards unexpected keys and nested structures.
	 *
	 * @param mixed $raw Raw input array.
	 * @return array<string, mixed> Sanitized coupon configuration.
	 */
	public static function sanitize_coupon_config( $raw ): array {
		if ( ! is_array( $raw ) ) {
			return array();
		}

		$allowed_types = array( 'percent', 'fixed_cart', 'fixed_product', 'none' );
		$sanitized     = array();

		// discount_type: strict whitelist.
		if ( isset( $raw['discount_type'] ) && is_string( $raw['discount_type'] ) ) {
			$type = sanitize_key( $raw['discount_type'] );
			if ( in_array( $type, $allowed_types, true ) ) {
				$sanitized['discount_type'] = $type;
			} else {
				$sanitized['discount_type'] = 'percent';
			}
		}

		// amount: positive numeric float, capped at 1,000,000.
		if ( isset( $raw['amount'] ) && is_numeric( $raw['amount'] ) ) {
			$amount = floatval( $raw['amount'] );
			if ( $amount >= 0 && $amount <= 1000000 ) {
				$sanitized['amount'] = round( $amount, 2 );
			}
		}

		// expiry_hours: positive integer, capped at 8760 (1 year).
		if ( isset( $raw['expiry_hours'] ) && is_numeric( $raw['expiry_hours'] ) ) {
			$hours = absint( $raw['expiry_hours'] );
			if ( $hours > 0 && $hours <= 8760 ) {
				$sanitized['expiry_hours'] = $hours;
			}
		}

		// prefix: optional coupon code prefix, sanitized key, capped at 20 chars.
		if ( isset( $raw['prefix'] ) && is_string( $raw['prefix'] ) ) {
			$prefix = sanitize_key( substr( $raw['prefix'], 0, 20 ) );
			if ( '' !== $prefix ) {
				$sanitized['prefix'] = $prefix;
			}
		}

		return $sanitized;
	}
}
