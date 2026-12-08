<?php
/**
 * Dual-engine cron architecture for background tasks.
 *
 * @package    AuctionVibe
 * @subpackage AuctionVibe/includes
 */

namespace Auctvibe;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
class AUCTVIBE_Cron {


	/**
	 * Setup WP-Cron fallback if server cron is not utilized.
	 */
	public function setup_wp_cron_fallback() {
		if ( ! wp_next_scheduled( 'auctvibe_hourly_cron' ) ) {
			wp_schedule_event( time(), 'hourly', 'auctvibe_hourly_cron' );
		}
	}

	/**
	 * Listener for server cron endpoint with secret key authentication.
	 * URL: site.com/?AUCTVIBE_cron=run&key=SECRET_KEY
	 */
	public function check_for_cron_request() {
		if ( isset( $_GET['auctvibe_cron'] ) && 'run' === sanitize_text_field( wp_unslash( $_GET['auctvibe_cron'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$cron_secret = get_option( 'auctvibe_cron_secret_key', '' );

			if ( empty( $cron_secret ) ) {
				$cron_secret = wp_generate_password( 32, false );
				update_option( 'auctvibe_cron_secret_key', $cron_secret );
			}

			$provided_key = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Secret-key auth used instead of nonces for server-side cron URLs.

			if ( empty( $provided_key ) || ! hash_equals( $cron_secret, $provided_key ) ) {
				wp_die( esc_html__( 'Unauthorized cron request.', 'auctionvibe-for-woocommerce' ), esc_html__( 'Authorization Required', 'auctionvibe-for-woocommerce' ), array( 'response' => 401 ) );
			}

			$this->process_background_tasks();

			status_header( 200 );
			echo 'AuctionVibe Cron Executed Successfully.';
			exit;
		}
	}

	/**
	 * Processing all background tasks.
	 */
	public function process_background_tasks() {
		$this->process_ended_auctions();
		// Future expansion: process payment captures, review reminders, etc.
	}

	/**
	 * Process ended auctions by querying only expired, still-open auctions.
	 *
	 * Uses a direct, indexed SQL query against postmeta to avoid loading every
	 * auction product into memory. Processes in batches to keep cron runs fast
	 * on large catalogs.
	 */
	private function process_ended_auctions() {
		global $wpdb;

		$current_wp_timestamp = (int) time();
		$batch_size           = (int) apply_filters( 'auctvibe_cron_batch_size', 50 );

		// Find auction products whose end timestamp has passed AND are not yet
		// marked closed. Targets the indexed product_id and meta_key columns.
     // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cron task; caching would prevent processing of newly expired auctions.
		$expired_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT pm_end.post_id
				FROM {$wpdb->postmeta} AS pm_end
				INNER JOIN {$wpdb->posts} AS p ON p.ID = pm_end.post_id
				LEFT JOIN {$wpdb->postmeta} AS pm_closed
					ON pm_closed.post_id = pm_end.post_id
					AND pm_closed.meta_key = %s
				WHERE pm_end.meta_key = %s
					AND CAST( pm_end.meta_value AS UNSIGNED ) > 0
					AND CAST( pm_end.meta_value AS UNSIGNED ) <= %d
					AND p.post_status = %s
					AND ( pm_closed.meta_value IS NULL OR pm_closed.meta_value != %s )
				LIMIT %d",
				'_auctvibe_auction_closed',
				'_auctvibe_auction_end_timestamp',
				$current_wp_timestamp,
				'publish',
				'yes',
				$batch_size
			)
		);

		if ( empty( $expired_ids ) ) {
			return;
		}

		foreach ( $expired_ids as $product_id ) {
			$product = wc_get_product( (int) $product_id );
			if ( ! $product || 'auction' !== $product->get_type() ) {
				continue;
			}
			$this->process_auctvibe_auction_completion( $product );
		}
	}

	/**
	 * Process completion for a single auction product.
	 * Closes the auction, determines the winner (highest bidder), optionally creates the winner order, and sends notification.
	 *
	 * @param \WC_Product $product The auction product to complete.
	 */
	public function process_auctvibe_auction_completion( $product ) {
		global $wpdb;

		$product_id = $product->get_id();

		// Serialize concurrent closers — WP-cron, the server-cron endpoint, and the
		// admin "End Now" action can all fire at once. A named lock guarantees an
		// auction is completed exactly once, preventing duplicate winner orders or emails.
		$lock_name = substr( 'auctvibe_close_' . $wpdb->prefix . $product_id, 0, 64 );
		$got_lock  = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $lock_name, 5 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- MySQL advisory lock; no caching applicable.

		try {
			// Fresh read (bypass object cache) so a second runner observes a claim made by the first.
			wp_cache_delete( $product_id, 'post_meta' );
			if ( 'yes' === get_post_meta( $product_id, '_auctvibe_auction_processed', true ) ) {
				return;
			}

			$highest_bid_row = $wpdb->get_row( $wpdb->prepare( "SELECT bid_amount, user_id FROM {$wpdb->prefix}auctvibe_bids WHERE product_id = %d ORDER BY bid_amount DESC LIMIT 1", $product_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fresh read required inside completion lock.

			// Claim immediately so any concurrent runner that missed the lock still backs off.
			$product->update_meta_data( '_auctvibe_auction_closed', 'yes' );
			$product->update_meta_data( '_auctvibe_auction_processed', 'yes' );
			if ( $highest_bid_row ) {
				$product->update_meta_data( '_auctvibe_auction_winner_user_id', (string) (int) $highest_bid_row->user_id );
			}
			$product->save();

			// No bids — auction simply closes with no winner.
			if ( ! $highest_bid_row ) {
				return;
			}

			$winner_id      = (int) $highest_bid_row->user_id;
			$winning_amount = (float) $highest_bid_row->bid_amount;
			$order_id       = 0;

			$enable_auto_order = get_option( 'auctvibe_enable_auto_order', 'no' );

			if ( 'yes' === $enable_auto_order ) {
				// Create native WooCommerce Order for the winner.
				$order = wc_create_order( array( 'customer_id' => $winner_id ) );

				if ( ! is_wp_error( $order ) ) {
					// Sync customer billing data to order.
					$customer = new \WC_Customer( $winner_id );
					$order->set_billing_first_name( $customer->get_billing_first_name() );
					$order->set_billing_last_name( $customer->get_billing_last_name() );
					$billing_email = $customer->get_billing_email();
					$order->set_billing_email( ! empty( $billing_email ) ? $billing_email : $customer->get_email() );
					$order->set_billing_phone( $customer->get_billing_phone() );

					// Add product with price override.
					$order->add_product(
						$product,
						1,
						array(
							'subtotal' => $winning_amount,
							'total'    => $winning_amount,
						)
					);

					$order->calculate_totals();
					$order->update_status( 'pending', __( 'Auction closed. Awaiting payment from the winner.', 'auctionvibe-for-woocommerce' ) );
					$order_id = $order->get_id();
					$product->update_meta_data( '_auctvibe_auction_winner_order_id', (string) $order_id );
					$product->save();
				}
			}

			// Trigger winner email exactly once — force WC email classes to init (not loaded by default in cron context).
			if ( 'yes' !== $product->get_meta( '_auctvibe_auction_email_sent' ) ) {
				$product->update_meta_data( '_auctvibe_auction_email_sent', 'yes' );
				$product->save();

				WC()->mailer()->get_emails();
				do_action( 'auctvibe_auction_won_notification', $order_id, $product_id, $winning_amount );
			}
		} finally {
			if ( $got_lock ) {
				$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock_name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Releasing MySQL advisory lock.
			}
		}
	}
}
