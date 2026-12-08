<?php
namespace Auctvibe\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AUCTVIBE_Admin_Dashboard {


	public function add_plugin_admin_menu() {
		// Register top level menu
		add_menu_page(
			__( 'AuctionVibe Dashboard', 'auctionvibe-for-woocommerce' ),
			__( 'AuctionVibe', 'auctionvibe-for-woocommerce' ),
			'manage_options',
			'auctionvibe-for-woocommerce',
			array( $this, 'display_dashboard_page' ),
			'dashicons-hammer',
			56
		);

		// Register default submenu to rename the root link to "Dashboard"
		add_submenu_page(
			'auctionvibe-for-woocommerce',
			__( 'Auction Dashboard', 'auctionvibe-for-woocommerce' ),
			__( 'Dashboard', 'auctionvibe-for-woocommerce' ),
			'manage_options',
			'auctionvibe-for-woocommerce',
			array( $this, 'display_dashboard_page' )
		);
	}

	public function display_dashboard_page() {
		global $wpdb;
		$table_name = $wpdb->prefix . 'auctvibe_bids';

		// Get total bids
		$total_bids = wp_cache_get( 'auctvibe_total_bids' );
		if ( false === $total_bids ) {
			$total_bids = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(id) FROM {$wpdb->prefix}auctvibe_bids WHERE %d = %d", 1, 1 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			wp_cache_set( 'auctvibe_total_bids', $total_bids, '', 300 ); // Cache for 5 mins
		}

		$total_active = wp_cache_get( 'auctvibe_total_active_auctions' );
		if ( false === $total_active ) {
			$active_auctions_query = new \WP_Query(
				array(
					'post_type'      => 'product',
					'post_status'    => 'publish',
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
					array(
					'taxonomy' => 'product_type',
					'field'    => 'slug',
					'terms'    => 'auction',
					),
					),
					'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
							'relation' => 'OR',
							array(
								'key'     => '_auctvibe_auction_closed',
								'compare' => 'NOT EXISTS',
					),
							array(
								'key'     => '_auctvibe_auction_closed',
								'value'   => 'yes',
								'compare' => '!=',
					),
					),
				)
			);
			$total_active          = $active_auctions_query->found_posts;
			wp_cache_set( 'auctvibe_total_active_auctions', $total_active, '', 300 );
		}

		// Get recent bids (last 10)
		$recent_bids = wp_cache_get( 'auctvibe_recent_bids' );
		if ( false === $recent_bids ) {
			$recent_bids = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}auctvibe_bids ORDER BY date DESC LIMIT %d", 10 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			wp_cache_set( 'auctvibe_recent_bids', $recent_bids, '', 60 ); // Cache for 1 min
		}

		$ending_soon = wp_cache_get( 'auctvibe_ending_soon_count' );
		if ( false === $ending_soon ) {
			$current_wp_timestamp = time();
			$next_24_hours        = $current_wp_timestamp + DAY_IN_SECONDS;
			$ending_soon_query    = new \WP_Query(
				array(
					'post_type'      => 'product',
					'post_status'    => 'publish',
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
					array(
					'taxonomy' => 'product_type',
					'field'    => 'slug',
					'terms'    => 'auction',
					),
					),
					'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
							'relation' => 'AND',
							array(
								'relation' => 'OR',
								array(
									'key'     => '_auctvibe_auction_closed',
									'compare' => 'NOT EXISTS',
								),
								array(
									'key'     => '_auctvibe_auction_closed',
									'value'   => 'yes',
									'compare' => '!=',
								),
					),
							array(
								'key'     => '_auctvibe_auction_end_timestamp',
								'value'   => array( $current_wp_timestamp, $next_24_hours ),
								'compare' => 'BETWEEN',
								'type'    => 'NUMERIC',
					),
					),
				)
			);
			$ending_soon          = $ending_soon_query->found_posts;
			wp_cache_set( 'auctvibe_ending_soon_count', $ending_soon, '', 300 );
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'AuctionVibe Dashboard', 'auctionvibe-for-woocommerce' ); ?></h1>
			<p><?php esc_html_e( 'Welcome to the centralized command center for your high-frequency automated storefront.', 'auctionvibe-for-woocommerce' ); ?></p>
			
			<div class="auctvibe-dashboard-cards">
				<!-- Active Auctions Card -->
				<div class="auctvibe-dashboard-card">
					<h3 class="auctvibe-card-title active-auctions"><?php esc_html_e( 'Active Auctions', 'auctionvibe-for-woocommerce' ); ?></h3>
					<p class="auctvibe-card-value active-auctions"><?php echo esc_html( $total_active ); ?></p>
				</div>
				<!-- Total Bids Card -->
				<div class="auctvibe-dashboard-card">
					<h3 class="auctvibe-card-title total-bids"><?php esc_html_e( 'Total Lifetime Bids', 'auctionvibe-for-woocommerce' ); ?></h3>
					<p class="auctvibe-card-value total-bids"><?php echo esc_html( $total_bids ); ?></p>
				</div>
				<!-- Ending Soon urgency flag -->
				<div class="auctvibe-dashboard-card">
					<h3 class="auctvibe-card-title ending-soon"><?php esc_html_e( 'Ending in 24 Hours', 'auctionvibe-for-woocommerce' ); ?></h3>
					<p class="auctvibe-card-value ending-soon"><?php echo esc_html( $ending_soon ); ?></p>
				</div>
			</div>

			<h2 class="auctvibe-dashboard-section-title"><?php esc_html_e( 'Recent Bidding Activity', 'auctionvibe-for-woocommerce' ); ?></h2>
			<table class="widefat striped auctvibe-recent-bids-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Date', 'auctionvibe-for-woocommerce' ); ?></th>
						<th><?php esc_html_e( 'Bidder', 'auctionvibe-for-woocommerce' ); ?></th>
						<th><?php esc_html_e( 'Auction Product', 'auctionvibe-for-woocommerce' ); ?></th>
						<th><?php esc_html_e( 'Amount', 'auctionvibe-for-woocommerce' ); ?></th>
					</tr>
				</thead>
				<tbody>
		<?php if ( ! empty( $recent_bids ) ) : ?>
			<?php
			foreach ( $recent_bids as $bid ) :
				$user          = get_userdata( $bid->user_id );
				$product_title = get_the_title( $bid->product_id );
				$product_url   = get_edit_post_link( $bid->product_id );
				?>
							<tr>
								<td><?php echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $bid->date ) ) ); ?></td>
								<td><?php echo esc_html( $user ? $user->display_name : __( 'Unknown', 'auctionvibe-for-woocommerce' ) ); ?></td>
								<td>
									<a href="<?php echo esc_url( $product_url ); ?>">
										<strong><?php echo esc_html( $product_title ); ?></strong>
									</a>
								</td>
								<td class="auctvibe-bid-amount">
				<?php echo wp_kses_post( wc_price( $bid->bid_amount ) ); ?>
								</td>
							</tr>
			<?php endforeach; ?>
					<?php else : ?>
						<tr>
							<td colspan="4"><?php esc_html_e( 'No bids have been placed yet.', 'auctionvibe-for-woocommerce' ); ?></td>
						</tr>
					<?php endif; ?>
				</tbody>
			</table>
		</div>

		<?php
		// Render sample data import section
		\Auctvibe\AUCTVIBE_Sample_Import::render_import_section();
		?>

		<?php
	}

	public function enqueue_styles( $hook ) {
		// Only load on AuctionVibe admin pages.
		if ( false === strpos( $hook, 'auctionvibe' ) ) {
			return;
		}

		wp_enqueue_style(
			'auctvibe-admin-styles',
			AUCTVIBE_PLUGIN_URL . 'admin/css/auctvibe-admin-styles.css',
			array(),
			AUCTVIBE_VERSION
		);

		// Enqueue sample import JS only on the dashboard page.
		if ( 'toplevel_page_auctionvibe-for-woocommerce' === $hook ) {
			wp_register_script(
				'auctvibe-modal',
				AUCTVIBE_PLUGIN_URL . 'admin/js/auctvibe-modal.js',
				array(),
				AUCTVIBE_VERSION,
				true
			);

			wp_enqueue_script(
				'auctvibe-sample-import-js',
				AUCTVIBE_PLUGIN_URL . 'admin/js/auctionvibe-sample-import.js',
				array( 'jquery', 'auctvibe-modal' ),
				AUCTVIBE_VERSION,
				true
			);
			wp_localize_script(
				'auctvibe-sample-import-js',
				'AuctvibeAdmin',
				array(
					'ajax_url'               => admin_url( 'admin-ajax.php' ),
					'confirm_import_samples' => __( 'This will create 5 sample auction products. Continue?', 'auctionvibe-for-woocommerce' ),
					'importing_text'         => __( 'Importing...', 'auctionvibe-for-woocommerce' ),
					'import_again_text'      => __( 'Import Again', 'auctionvibe-for-woocommerce' ),
					'error_text'             => __( 'An error occurred. Please try again.', 'auctionvibe-for-woocommerce' ),
					'error_title'            => __( 'Error', 'auctionvibe-for-woocommerce' ),
					'import_button_text'     => __( 'Import 5 Sample Auctions', 'auctionvibe-for-woocommerce' ),
					'import_samples_title'   => __( 'Import Sample Auctions', 'auctionvibe-for-woocommerce' ),
					'cancel_button_text'     => __( 'Cancel', 'auctionvibe-for-woocommerce' ),
				)
			);
		}
	}

	public function enqueue_scripts() {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_styles' ) );
	}
}
