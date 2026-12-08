<?php
/**
 * Ajax handlers.
 *
 * @package    AuctionVibe
 * @subpackage AuctionVibe/includes
 */

namespace Auctvibe;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * AJAX handler class for AuctionVibe.
 *
 * Handles all AJAX requests for bidding, live updates, and admin actions.
 *
 * @package AuctionVibe
 */
class AUCTVIBE_Ajax {


	/**
	 * Get live bid data.
	 */
	public function get_live_bid() {
		check_ajax_referer( 'auctvibe_live_bid_nonce', 'security' );

		$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		if ( ! $product_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid product id.', 'auctionvibe-for-woocommerce' ) ), 400 );
		}

		$product = wc_get_product( $product_id );
		if ( ! $product || 'auction' !== $product->get_type() ) {
			wp_send_json_error( array( 'message' => __( 'Invalid product.', 'auctionvibe-for-woocommerce' ) ), 400 );
		}

		global $wpdb;

		$cache_key       = 'auctvibe_highest_bid_' . $product_id;
		$highest_bid_row = wp_cache_get( $cache_key );

		if ( false === $highest_bid_row ) {
			$highest_bid_row = $wpdb->get_row( $wpdb->prepare( "SELECT bid_amount, user_id FROM {$wpdb->prefix}auctvibe_bids WHERE product_id = %d ORDER BY bid_amount DESC LIMIT 1", $product_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			wp_cache_set( $cache_key, $highest_bid_row, '', 5 );
		}

		$current_high_bid = $highest_bid_row ? $highest_bid_row->bid_amount : null;

		$start_price   = (float) $product->get_meta( '_auctvibe_auction_start_price' );
		$bid_increment = (float) $product->get_meta( '_auctvibe_auction_bid_increment' );

		if ( null === $current_high_bid ) {
			$min_bid          = $start_price;
			$highest_bid_html = '<strong>' . esc_html__( 'Starting Bid:', 'auctionvibe-for-woocommerce' ) . '</strong> <span class="highest-bid-amount">' . wp_kses_post( wc_price( $start_price ) ) . '</span>';
		} else {
			$min_bid          = (float) $current_high_bid + $bid_increment;
			$highest_bid_html = '<strong>' . esc_html__( 'Current Bid:', 'auctionvibe-for-woocommerce' ) . '</strong> <span class="highest-bid-amount">' . wp_kses_post( wc_price( $current_high_bid ) ) . '</span>';
		}

		$end_timestamp = (int) $product->get_meta( '_auctvibe_auction_end_timestamp' );
		$is_closed     = $product->get_meta( '_auctvibe_auction_closed' );

		$seconds_remaining = false;
		$is_ended          = true;

		if ( 'yes' !== $is_closed && $end_timestamp > 0 ) {
			$current_wp_timestamp = (int) time();
			if ( $end_timestamp > $current_wp_timestamp ) {
				$seconds_remaining = $end_timestamp - $current_wp_timestamp;
				$is_ended          = false;
			}
		}

		$is_current_user_winner = false;
		$user_status_html       = '';
		if ( is_user_logged_in() ) {
			$current_user_id = get_current_user_id();
			if ( $highest_bid_row && $current_user_id === (int) $highest_bid_row->user_id ) {
				$is_current_user_winner = true;
				if ( ! $is_ended ) {
					$user_status_html = '<div class="auction-user-status auction-user-status--winning">' . esc_html__( 'You are currently the highest bidder!', 'auctionvibe-for-woocommerce' ) . '</div>';
				}
			} else {
				$user_bid_cache_key = 'auctvibe_user_bid_' . $product_id . '_' . $current_user_id;
				$user_bid           = wp_cache_get( $user_bid_cache_key );

				if ( false === $user_bid ) {
					$user_bid = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}auctvibe_bids WHERE product_id = %d AND user_id = %d LIMIT 1", $product_id, $current_user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
					wp_cache_set( $user_bid_cache_key, $user_bid, '', 10 );
				}

				if ( $user_bid && ! $is_ended ) {
					$user_status_html = '<div class="auction-user-status auction-user-status--outbid">' . esc_html__( 'You have been outbid!', 'auctionvibe-for-woocommerce' ) . '</div>';
				}
			}
		}

		$ended_status_html = '';
		if ( $is_ended ) {
			ob_start();
			?>
			<div class="auction-countdown" id="auctvibe-ended-status" style="margin-top: 1em; padding: 1em; background: #fee2e2; border-left: 4px solid #ef4444; color: #991b1b; display: flex; flex-direction: column; gap: 10px;">
				<strong><?php esc_html_e( 'Auction Ended.', 'auctionvibe-for-woocommerce' ); ?></strong>
			<?php
			if ( 'yes' === $is_closed ) {
				$winner_order_id = $product->get_meta( '_auctvibe_auction_winner_order_id' );
				$winner_user_id  = (int) $product->get_meta( '_auctvibe_auction_winner_user_id' );

				if ( is_user_logged_in() && get_current_user_id() === $winner_user_id ) {
					echo '<span style="color: #166534; font-weight: bold; font-size: 1.1em;">' . esc_html__( 'Congratulations! You won this auction!', 'auctionvibe-for-woocommerce' ) . '</span>';
					$public = new \Auctvibe\Public_Area\AUCTVIBE_Public_Product();
					echo wp_kses_post( $public->winner_action_html( $product, $winner_order_id ) );
				} elseif ( $highest_bid_row ) {
					/* translators: %s: formatted auction price */
					echo '<span>' . wp_kses_post( sprintf( esc_html__( 'This item was securely sold for %s.', 'auctionvibe-for-woocommerce' ), wc_price( $highest_bid_row->bid_amount ) ) ) . '</span>';
				} else {
					esc_html_e( 'No bids were placed on this item.', 'auctionvibe-for-woocommerce' );
				}
			} elseif ( $highest_bid_row ) {
				if ( is_user_logged_in() && get_current_user_id() === (int) $highest_bid_row->user_id ) {
					echo '<span style="color: #166534; font-weight: bold;">' . esc_html__( 'Congratulations! You are the highest bidder!', 'auctionvibe-for-woocommerce' ) . '</span>';
					echo '<p style="margin: 8px 0;">' . esc_html__( 'Your win is being finalized. Please refresh this page in a moment.', 'auctionvibe-for-woocommerce' ) . '</p>';
					echo '<a href="' . esc_url( get_permalink( $product->get_id() ) ) . '" class="button alt" style="text-align: center; font-size: 1.1em; padding: 12px; background: #15803d; color: #fff; width: 100%; display: block;">' . esc_html__( 'Refresh Page', 'auctionvibe-for-woocommerce' ) . '</a>';
				} else {
					echo esc_html__( 'This item has been sold to the highest bidder.', 'auctionvibe-for-woocommerce' );
				}
			} else {
				echo esc_html__( 'No bids were placed on this item.', 'auctionvibe-for-woocommerce' );
			}
			?>
			</div>
			<?php
			$ended_status_html = ob_get_clean();
		}

		wp_send_json_success(
			array(
				'highest_bid_html'       => $highest_bid_html,
				'min_bid'                => $min_bid,
				'seconds_remaining'      => $seconds_remaining,
				'is_ended'               => $is_ended,
				'is_closed'              => ( 'yes' === $is_closed ),
				'is_current_user_winner' => $is_current_user_winner,
				'user_status_html'       => $user_status_html,
				'ended_status_html'      => $ended_status_html,
			)
		);
	}

	/**
	 * Admin End Now
	 */
	public function admin_end_now() {
		check_ajax_referer( 'auctvibe_admin_action_nonce', 'security' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'auctionvibe-for-woocommerce' ) ), 403 );
		}

		$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		if ( ! $product_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid product.', 'auctionvibe-for-woocommerce' ) ), 400 );
		}

		$product = wc_get_product( $product_id );
		if ( ! $product || 'auction' !== $product->get_type() ) {
			wp_send_json_error( array( 'message' => __( 'Invalid auction product.', 'auctionvibe-for-woocommerce' ) ), 400 );
		}

		// Force close by setting end timestamp to now.
		$product->update_meta_data( '_auctvibe_auction_end_timestamp', (string) time() );
		$product->save();

		// Trigger auction completion processing immediately.
		$cron = new AUCTVIBE_Cron();
		$cron->process_auctvibe_auction_completion( $product );

		wp_send_json_success( array( 'message' => __( 'Auction closed successfully.', 'auctionvibe-for-woocommerce' ) ) );
	}

	/**
	 * Admin Relist
	 */
	public function admin_relist() {
		check_ajax_referer( 'auctvibe_admin_action_nonce', 'security' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'auctionvibe-for-woocommerce' ) ), 403 );
		}

		$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		$hours      = isset( $_POST['hours'] ) ? absint( $_POST['hours'] ) : 168; // 7 days default.
		$clear_bids = isset( $_POST['clear_bids'] ) ? sanitize_text_field( wp_unslash( $_POST['clear_bids'] ) ) : 'no';

		if ( ! $product_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid product.', 'auctionvibe-for-woocommerce' ) ), 400 );
		}

		$product = wc_get_product( $product_id );
		if ( ! $product || 'auction' !== $product->get_type() ) {
			wp_send_json_error( array( 'message' => __( 'Invalid auction product.', 'auctionvibe-for-woocommerce' ) ), 400 );
		}

		// Calculate new end time.
		$new_end_time = time() + ( $hours * HOUR_IN_SECONDS );
		$product->update_meta_data( '_auctvibe_auction_end_timestamp', (string) $new_end_time );
		$product->update_meta_data( '_auctvibe_auction_closed', 'no' );
		$product->update_meta_data( '_auctvibe_auction_processed', 'no' );

		// Clear winner identifiers for relisted auction.
		$product->delete_meta_data( '_auctvibe_auction_winner_order_id' );
		$product->delete_meta_data( '_auctvibe_auction_winner_user_id' );
		$product->delete_meta_data( '_auctvibe_auction_email_sent' );
		$product->save();

		global $wpdb;

		if ( 'yes' === $clear_bids ) {
			$wpdb->delete( "{$wpdb->prefix}auctvibe_bids", array( 'product_id' => $product_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery

			// Purge related caches.
			wp_cache_delete( 'auctvibe_highest_bid_' . $product_id );
			wp_cache_delete( 'auctvibe_max_bid_' . $product_id );
		}

		wp_send_json_success( array( 'message' => __( 'Auction relisted successfully.', 'auctionvibe-for-woocommerce' ) ) );
	}

	/**
	 * Admin Cancel Bid
	 */
	public function admin_cancel_bid() {
		check_ajax_referer( 'auctvibe_admin_cancel_bid_nonce', 'security' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'auctionvibe-for-woocommerce' ) ), 403 );
		}

		$bid_id     = isset( $_POST['bid_id'] ) ? absint( $_POST['bid_id'] ) : 0;
		$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;

		if ( ! $bid_id || ! $product_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid bid parameters.', 'auctionvibe-for-woocommerce' ) ), 400 );
		}

		global $wpdb;

		// Verify the bid belongs to this product (bypass cache for admin actions).
		$bid = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}auctvibe_bids WHERE id = %d AND product_id = %d", $bid_id, $product_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.DirectQuery
		if ( ! $bid ) {
			wp_send_json_error( array( 'message' => __( 'Bid not found.', 'auctionvibe-for-woocommerce' ) ), 404 );
		}

		// Delete the bid.
		$deleted = $wpdb->delete( "{$wpdb->prefix}auctvibe_bids", array( 'id' => $bid_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery

		if ( $deleted ) {
			// Purge related caches.
			wp_cache_delete( 'auctvibe_highest_bid_' . $product_id );
			wp_cache_delete( 'auctvibe_max_bid_' . $product_id );
			wp_send_json_success( array( 'message' => __( 'Bid permanently deleted.', 'auctionvibe-for-woocommerce' ) ) );
		} else {
			wp_send_json_error( array( 'message' => __( 'Failed to delete bid. Please try again.', 'auctionvibe-for-woocommerce' ) ), 500 );
		}
	}
}
