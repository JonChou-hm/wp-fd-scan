<?php
/**
 * My Bids Template
 *
 * @package AuctionVibe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$auctvibe_user_id = get_current_user_id();

global $wpdb;
$auctvibe_table = $wpdb->prefix . 'auctvibe_bids';

// Fetch distinct products the user has interacted physically with.
$auctvibe_user_bids_cache_key = 'auctvibe_user_bids_' . $auctvibe_user_id;
$auctvibe_user_bids           = wp_cache_get( $auctvibe_user_bids_cache_key );
if ( false === $auctvibe_user_bids ) {
	$auctvibe_user_bids = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->prepare(
			"SELECT product_id, MAX(bid_amount) as user_max_bid, MAX(date) as last_bid_date 
		 FROM {$wpdb->prefix}auctvibe_bids 
		 WHERE user_id = %d 
		 GROUP BY product_id 
		 ORDER BY last_bid_date DESC",
			$auctvibe_user_id
		)
	);
	wp_cache_set( $auctvibe_user_bids_cache_key, $auctvibe_user_bids, '', 30 );
}

if ( empty( $auctvibe_user_bids ) ) {
	echo '<div class="woocommerce-message woocommerce-message--info woocommerce-Message woocommerce-Message--info">' . esc_html__( 'You have not placed any bids on active auctions yet.', 'auctionvibe-for-woocommerce' ) . '</div>';
	return;
}
?>

<table class="woocommerce-orders-table woocommerce-MyAccount-orders shop_table shop_table_responsive my_account_bids account-orders-table" style="width: 100%;">
	<thead>
		<tr>
			<th class="woocommerce-orders-table__header"><span class="nobr"><?php esc_html_e( 'Auction Item', 'auctionvibe-for-woocommerce' ); ?></span></th>
			<th class="woocommerce-orders-table__header"><span class="nobr"><?php esc_html_e( 'Your Max Bid', 'auctionvibe-for-woocommerce' ); ?></span></th>
			<th class="woocommerce-orders-table__header"><span class="nobr"><?php esc_html_e( 'Current High Bid', 'auctionvibe-for-woocommerce' ); ?></span></th>
			<th class="woocommerce-orders-table__header"><span class="nobr"><?php esc_html_e( 'Status', 'auctionvibe-for-woocommerce' ); ?></span></th>
			<th class="woocommerce-orders-table__header"><span class="nobr"><?php esc_html_e( 'Actions', 'auctionvibe-for-woocommerce' ); ?></span></th>
		</tr>
	</thead>

	<tbody>
		<?php
		foreach ( $auctvibe_user_bids as $auctvibe_bid_info ) {
			$auctvibe_product = wc_get_product( $auctvibe_bid_info->product_id );

			if ( ! $auctvibe_product || 'auction' !== $auctvibe_product->get_type() ) {
				continue;
			}

			$auctvibe_high_bid_cache_key = 'auctvibe_max_bid_' . $auctvibe_product->get_id();
			$auctvibe_overall_high_bid   = wp_cache_get( $auctvibe_high_bid_cache_key );
			if ( false === $auctvibe_overall_high_bid ) {
				$auctvibe_overall_high_bid = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
					$wpdb->prepare( "SELECT MAX(bid_amount) FROM {$wpdb->prefix}auctvibe_bids WHERE product_id = %d", $auctvibe_product->get_id() )
				);
				wp_cache_set( $auctvibe_high_bid_cache_key, $auctvibe_overall_high_bid, '', 30 );
			}

			$auctvibe_is_closed    = $auctvibe_product->get_meta( '_auctvibe_auction_closed' );
			$auctvibe_status_text  = '';
			$auctvibe_status_class = '';
			$auctvibe_action_html  = '<a href="' . esc_url( $auctvibe_product->get_permalink() ) . '" class="woocommerce-button button view">' . esc_html__( 'View', 'auctionvibe-for-woocommerce' ) . '</a>';

			if ( 'yes' === $auctvibe_is_closed ) {
				$auctvibe_winner_id       = (int) $auctvibe_product->get_meta( '_auctvibe_auction_winner_user_id' );
				$auctvibe_winner_order_id = $auctvibe_product->get_meta( '_auctvibe_auction_winner_order_id' );

				if ( $auctvibe_winner_id === $auctvibe_user_id ) {
					$auctvibe_status_text  = __( 'Won', 'auctionvibe-for-woocommerce' );
					$auctvibe_status_class = 'auctvibe-status--won';

					if ( $auctvibe_winner_order_id ) {
						$auctvibe_order = wc_get_order( $auctvibe_winner_order_id );
						if ( $auctvibe_order && $auctvibe_order->needs_payment() ) {
							$auctvibe_action_html .= ' <a href="' . esc_url( $auctvibe_order->get_checkout_payment_url() ) . '" class="woocommerce-button button pay">' . esc_html__( 'Pay Now', 'auctionvibe-for-woocommerce' ) . '</a>';
						} else {
							$auctvibe_status_text = __( 'Paid / Completed', 'auctionvibe-for-woocommerce' );
						}
					}
				} else {
					$auctvibe_status_text  = __( 'Lost / Sold', 'auctionvibe-for-woocommerce' );
					$auctvibe_status_class = 'auctvibe-status--lost';
				}
			} else {
				$auctvibe_end_timestamp = (int) $auctvibe_product->get_meta( '_auctvibe_auction_end_timestamp' );
				if ( $auctvibe_end_timestamp > 0 && (int) time() >= $auctvibe_end_timestamp ) {
					$auctvibe_status_text  = __( 'Processing...', 'auctionvibe-for-woocommerce' );
					$auctvibe_status_class = 'auctvibe-status--processing';
				} elseif ( (float) $auctvibe_bid_info->user_max_bid >= (float) $auctvibe_overall_high_bid ) {
					$auctvibe_status_text  = __( 'Winning', 'auctionvibe-for-woocommerce' );
					$auctvibe_status_class = 'auctvibe-status--winning';
				} else {
					$auctvibe_status_text  = __( 'Outbid', 'auctionvibe-for-woocommerce' );
					$auctvibe_status_class = 'auctvibe-status--outbid';
				}
			}

			?>
			<tr class="woocommerce-orders-table__row">
				<td class="woocommerce-orders-table__cell" data-title="<?php esc_attr_e( 'Auction Item', 'auctionvibe-for-woocommerce' ); ?>">
					<a href="<?php echo esc_url( $auctvibe_product->get_permalink() ); ?>" style="font-weight:bold; text-decoration:none;">
			<?php echo esc_html( $auctvibe_product->get_title() ); ?>
					</a>
				</td>
				<td class="woocommerce-orders-table__cell" data-title="<?php esc_attr_e( 'Your Max Bid', 'auctionvibe-for-woocommerce' ); ?>">
			<?php echo wp_kses_post( wc_price( $auctvibe_bid_info->user_max_bid ) ); ?>
				</td>
				<td class="woocommerce-orders-table__cell" data-title="<?php esc_attr_e( 'Current High Bid', 'auctionvibe-for-woocommerce' ); ?>">
			<?php echo wp_kses_post( wc_price( $auctvibe_overall_high_bid ) ); ?>
				</td>
				<td class="woocommerce-orders-table__cell" data-title="<?php esc_attr_e( 'Status', 'auctionvibe-for-woocommerce' ); ?>">
					<span class="auctvibe-badge <?php echo esc_attr( $auctvibe_status_class ); ?>">
			<?php echo esc_html( $auctvibe_status_text ); ?>
					</span>
				</td>
				<td class="woocommerce-orders-table__cell" data-title="<?php esc_attr_e( 'Actions', 'auctionvibe-for-woocommerce' ); ?>">
			<?php echo wp_kses_post( $auctvibe_action_html ); ?>
				</td>
			</tr>
			<?php
		}
		?>
	</tbody>
</table>
