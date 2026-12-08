<?php
/**
 * Booking Coupon Helper
 *
 * @package Zeventra_Event_Builder
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Zeventra_EB_Booking_Coupon' ) ) {

	class Zeventra_EB_Booking_Coupon {

		/**
		 * Validate Coupon.
		 *
		 * @param string $code Coupon code.
		 * @param int    $event_id Event ID.
		 * @param float  $total Total amount.
		 *
		 * @return array
		 */
		public static function validate_coupon(
			$code,
			$event_id,
			$total
		) {

			$code = strtoupper(
				sanitize_text_field(
					$code
				)
			);

			if ( empty( $code ) ) {

				return array(
					'success' => false,
					'message' => esc_html__(
						'Invalid coupon code.',
						'zeventra'
					),
				);
			}

			$coupons = get_posts(
				array(
					'post_type'      => 'zozo_coupon',
					'post_status'    => 'publish',
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'meta_query'     => array(
						array(
							'key'   => '_coupon_code',
							'value' => $code,
						),
					),
				)
			);

			if ( empty( $coupons ) ) {

				return array(
					'success' => false,
					'message' => esc_html__(
						'Coupon not found.',
						'zeventra'
					),
				);
			}

			$coupon_id = absint(
				$coupons[0]
			);

			$status = get_post_meta(
				$coupon_id,
				'_coupon_status',
				true
			);

			if ( 'active' !== $status ) {

				return array(
					'success' => false,
					'message' => esc_html__(
						'Coupon is inactive.',
						'zeventra'
					),
				);
			}

			/*
			|--------------------------------------------------------------------------
			| Expiry Check
			|--------------------------------------------------------------------------
			*/

			$expiry = get_post_meta(
				$coupon_id,
				'_coupon_expiry_date',
				true
			);

			if (
				! empty( $expiry ) &&
				strtotime( $expiry ) < current_time( 'timestamp' )
			) {

				return array(
					'success' => false,
					'message' => esc_html__(
						'Coupon has expired.',
						'zeventra'
					),
				);
			}

			/*
			|--------------------------------------------------------------------------
			| Usage Limit
			|--------------------------------------------------------------------------
			*/

			$usage_limit = absint(
				get_post_meta(
					$coupon_id,
					'_coupon_usage_limit',
					true
				)
			);

			$used_count = absint(
				get_post_meta(
					$coupon_id,
					'_coupon_used_count',
					true
				)
			);

			if (
				$usage_limit > 0 &&
				$used_count >= $usage_limit
			) {

				return array(
					'success' => false,
					'message' => esc_html__(
						'Coupon usage limit reached.',
						'zeventra'
					),
				);
			}

			/*
			|--------------------------------------------------------------------------
			| Event Validation
			|--------------------------------------------------------------------------
			*/

			$event_ids = get_post_meta(
				$coupon_id,
				'_coupon_event_ids',
				true
			);

			if ( ! empty( $event_ids ) ) {

				$allowed_events = array_map(
					'absint',
					explode(
						',',
						$event_ids
					)
				);

				if (
					! in_array(
						absint( $event_id ),
						$allowed_events,
						true
					)
				) {

					return array(
						'success' => false,
						'message' => esc_html__(
							'Coupon not valid for this event.',
							'zeventra'
						),
					);
				}
			}

			/*
			|--------------------------------------------------------------------------
			| Minimum Amount
			|--------------------------------------------------------------------------
			*/

			$min_amount = (float) get_post_meta(
				$coupon_id,
				'_coupon_min_amount',
				true
			);

			if (
				$min_amount > 0 &&
				$total < $min_amount
			) {

				return array(
					'success' => false,
					'message' => esc_html__( 'Minimum order amount is', 'zeventra' ) . ' ' . number_format_i18n( $min_amount, 2 ) . '.',
				);
			}


			$type = get_post_meta(
				$coupon_id,
				'_coupon_type',
				true
			);

			if ( 'fixed' === $type ) {

				$coupon_currency = get_post_meta(
					$coupon_id,
					'_coupon_currency',
					true
				);

				$event_currency = get_post_meta(
					$event_id,
					'_zozo_currency',
					true
				);

				if (
					! empty( $coupon_currency ) &&
					$coupon_currency !== $event_currency
				) {

					return array(
						'success' => false,
						'message' => esc_html__( 'This coupon is valid only for', 'zeventra' ) . ' ' . esc_html( $coupon_currency ) . ' ' . esc_html__( 'events.', 'zeventra' ),
					);

				}

			}

			$discount = self::calculate_discount(
				$coupon_id,
				$total
			);

			return array(
				'success'     => true,
				'coupon_id'   => $coupon_id,
				'discount'    => $discount,
				'new_total'   => max(
					0,
					$total - $discount
				),
				'coupon_code' => $code,
			);
		}

		/**
		 * Calculate Discount.
		 *
		 * @param int   $coupon_id Coupon ID.
		 * @param float $total Total.
		 *
		 * @return float
		 */
		public static function calculate_discount(
			$coupon_id,
			$total
		) {

			$type = get_post_meta(
				$coupon_id,
				'_coupon_type',
				true
			);

			$amount = (float) get_post_meta(
				$coupon_id,
				'_coupon_amount',
				true
			);

			$discount = 0;

			if ( 'percentage' === $type ) {

				$discount =
					$total *
					(
						$amount / 100
					);

			} else {

				$discount = $amount;
			}

			$max_discount = (float) get_post_meta(
				$coupon_id,
				'_coupon_max_discount',
				true
			);

			if (
				$max_discount > 0 &&
				$discount > $max_discount
			) {

				$discount = $max_discount;
			}

			if ( $discount > $total ) {
				$discount = $total;
			}

			return round(
				$discount,
				2
			);
		}

		/**
		 * Mark Coupon Used.
		 *
		 * @param int $coupon_id Coupon ID.
		 *
		 * @return void
		 */
		public static function mark_used(
			$coupon_id
		) {

			$used_count = absint(
				get_post_meta(
					$coupon_id,
					'_coupon_used_count',
					true
				)
			);

			update_post_meta(
				$coupon_id,
				'_coupon_used_count',
				$used_count + 1
			);
		}

		/**
		 * Get Coupon By Code.
		 *
		 * @param string $code Coupon code.
		 *
		 * @return int
		 */
		public static function get_coupon_id(
			$code
		) {

			$coupons = get_posts(
				array(
					'post_type'      => 'zozo_coupon',
					'post_status'    => 'publish',
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'meta_query'     => array(
						array(
							'key'   => '_coupon_code',
							'value' => strtoupper(
								$code
							),
						),
					),
				)
			);

			if ( empty( $coupons ) ) {
				return 0;
			}

			return absint(
				$coupons[0]
			);
		}
	}
}
