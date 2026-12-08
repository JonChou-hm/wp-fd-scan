<?php
/**
 * Sample Data Importer — creates 5 demo auction products with one click.
 *
 * @package    AuctionVibe
 * @subpackage AuctionVibe/includes
 */

namespace Auctvibe;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AUCTVIBE_Sample_Import {


	/**
	 * Sample auction products data.
	 *
	 * @return array
	 */
	private function get_sample_products() {
		$now = time();

		return array(
			array(
				'title'         => 'Vintage Chronograph Watch — 1960s Swiss Made',
				'description'   => 'A beautifully preserved 1960s Swiss-made chronograph watch with original leather strap. Features a manual-winding movement, tachymeter bezel, and subtle cream patina on the dial. Comes with original box and papers. A rare collector\'s piece in excellent working condition.',
				'short_desc'    => 'Rare 1960s Swiss chronograph in excellent condition with original box.',
				'start_price'   => 250.00,
				'bid_increment' => 25.00,
				'end_offset'    => 5 * DAY_IN_SECONDS,
				'category'      => 'Watches & Jewelry',
				'image_keyword' => 'vintage luxury watch chronograph',
			),
			array(
				'title'         => 'Original Abstract Oil Painting — Gallery Artist',
				'description'   => 'A striking original abstract oil painting on stretched canvas measuring 36" x 48". Created by emerging gallery artist with bold color compositions featuring deep blues, golds, and crimson. Signed on the back with certificate of authenticity. Ready to hang — gallery-wrapped edges.',
				'short_desc'    => 'Original 36"x48" abstract oil painting with certificate of authenticity.',
				'start_price'   => 100.00,
				'bid_increment' => 10.00,
				'end_offset'    => 3 * DAY_IN_SECONDS,
				'category'      => 'Art & Collectibles',
				'image_keyword' => 'abstract oil painting colorful',
			),
			array(
				'title'         => 'Signed Electric Guitar — Limited Run Model',
				'description'   => 'A limited-run electric guitar with hand-signed pickguard by the original luthier. Features a solid mahogany body, maple neck, dual humbucker pickups, and premium tuning machines. Includes hard-shell case, strap, and limited edition certificate. Only 200 produced worldwide.',
				'short_desc'    => 'Limited edition electric guitar, #47 of 200, with signed pickguard.',
				'start_price'   => 500.00,
				'bid_increment' => 50.00,
				'end_offset'    => 7 * DAY_IN_SECONDS,
				'category'      => 'Musical Instruments',
				'image_keyword' => 'electric guitar premium',
			),
			array(
				'title'         => 'Antique Ceramic Vase — Hand-Painted Floral',
				'description'   => 'An exquisite antique hand-painted ceramic vase dating to the early 1900s. Features delicate floral motifs with gold leaf accents on a cream glaze. Stands approximately 14 inches tall. Minor age-appropriate wear consistent with genuine antiques. A beautiful display piece for any collection.',
				'short_desc'    => 'Early 1900s hand-painted ceramic vase with gold leaf accents, 14" tall.',
				'start_price'   => 75.00,
				'bid_increment' => 10.00,
				'end_offset'    => 2 * DAY_IN_SECONDS,
				'category'      => 'Antiques',
				'image_keyword' => 'antique ceramic vase floral',
			),
			array(
				'title'         => 'Retro Gaming Console Bundle — Complete Collection',
				'description'   => 'A complete retro gaming console bundle including the original console in working condition, two original controllers, power supply, AV cables, and a curated collection of 12 classic game cartridges. All items tested and fully functional. Perfect for collectors and gaming enthusiasts.',
				'short_desc'    => 'Working retro console with 2 controllers and 12 classic games.',
				'start_price'   => 150.00,
				'bid_increment' => 15.00,
				'end_offset'    => 4 * DAY_IN_SECONDS,
				'category'      => 'Electronics & Gaming',
				'image_keyword' => 'retro gaming console vintage',
			),
		);
	}

	/**
	 * Handle the AJAX import request.
	 */
	public function ajax_import_samples() {
		check_ajax_referer( 'auctvibe_admin_action_nonce', 'security' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'auctionvibe-for-woocommerce' ) ), 403 );
		}

		if ( ! class_exists( 'WooCommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'WooCommerce is required.', 'auctionvibe-for-woocommerce' ) ), 500 );
		}

		$samples = $this->get_sample_products();
		$created = 0;
		$now     = time();

		foreach ( $samples as $sample ) {
			$product_id = $this->create_auctvibe_auction_product( $sample, $now );
			if ( $product_id ) {
				++$created;
			}
		}

		if ( $created > 0 ) {
			update_option( 'auctvibe_samples_imported', 'yes' );

			wp_send_json_success(
				array(
					/* translators: %d: number of products created */
					'message' => sprintf( __( '%d sample auction products created successfully!', 'auctionvibe-for-woocommerce' ), $created ),
					'count'   => $created,
				)
			);
		} else {
			wp_send_json_error( array( 'message' => __( 'Failed to create sample products.', 'auctionvibe-for-woocommerce' ) ), 500 );
		}
	}

	/**
	 * Create a single auction product from sample data.
	 *
	 * @param  array $data Sample product data.
	 * @param  int   $now  Current Unix timestamp.
	 * @return int|false     Product ID on success, false on failure.
	 */
	private function create_auctvibe_auction_product( $data, $now ) {
		$product_id = wp_insert_post(
			array(
				'post_title'   => $data['title'],
				'post_content' => $data['description'],
				'post_excerpt' => $data['short_desc'],
				'post_status'  => 'publish',
				'post_type'    => 'product',
			)
		);

		if ( is_wp_error( $product_id ) || ! $product_id ) {
			return false;
		}

		// Set product type taxonomy
		wp_set_object_terms( $product_id, 'auction', 'product_type' );

		// Set auction meta data
		$end_timestamp = $now + $data['end_offset'];
		update_post_meta( $product_id, '_auctvibe_auction_start_price', $data['start_price'] );
		update_post_meta( $product_id, '_auctvibe_auction_bid_increment', $data['bid_increment'] );
		update_post_meta( $product_id, '_auctvibe_auction_end_timestamp', $end_timestamp );
		update_post_meta( $product_id, '_auctvibe_auction_end_datetime', wp_date( 'Y-m-d\TH:i', $end_timestamp ) );
		update_post_meta( $product_id, '_auctvibe_auction_closed', 'no' );

		// Set WooCommerce-required meta
		update_post_meta( $product_id, '_visibility', 'visible' );
		update_post_meta( $product_id, '_stock_status', 'instock' );
		update_post_meta( $product_id, '_manage_stock', 'no' );
		update_post_meta( $product_id, '_price', $data['start_price'] );
		update_post_meta( $product_id, '_regular_price', '' );

		// Try to set a placeholder image from WooCommerce
		$this->set_product_image( $product_id );

		// Create/assign product category if desired
		if ( ! empty( $data['category'] ) ) {
			$term = term_exists( $data['category'], 'product_cat' );
			if ( ! $term ) {
				$term = wp_insert_term( $data['category'], 'product_cat' );
			}
			if ( ! is_wp_error( $term ) ) {
				$term_id = is_array( $term ) ? $term['term_id'] : $term;
				wp_set_object_terms( $product_id, (int) $term_id, 'product_cat' );
			}
		}

		return $product_id;
	}

	/**
	 * Set a product image. Uses WooCommerce placeholder if no images are available.
	 *
	 * @param int $product_id Product ID.
	 */
	private function set_product_image( $product_id ) {
		$placeholder_id = get_option( 'woocommerce_placeholder_image', 0 );
		if ( $placeholder_id ) {
			set_post_thumbnail( $product_id, $placeholder_id );
		}
	}

	/**
	 * Check if sample products were already imported.
	 *
	 * @return bool
	 */
	public static function has_samples_imported() {
		return 'yes' === get_option( 'auctvibe_samples_imported', 'no' );
	}

	/**
	 * Render the import button HTML for the dashboard.
	 */
	public static function render_import_section() {
		$already_imported = self::has_samples_imported();
		$nonce            = wp_create_nonce( 'auctvibe_admin_action_nonce' );
		?>
		<div id="auctvibe-sample-import" style="margin-top: 30px; padding: 24px; background: #fff; border: 1px solid #ccd0d4; border-radius: 6px; box-shadow: 0 1px 1px rgba(0,0,0,.04);">
			<h3 style="margin-top: 0; font-size: 1.1rem; color: #1e40af;">
				<span class="dashicons dashicons-download" style="margin-right: 6px;"></span>
		<?php esc_html_e( 'Sample Auction Data', 'auctionvibe-for-woocommerce' ); ?>
			</h3>
			<p style="color: #555; margin-bottom: 16px;">
		<?php esc_html_e( 'Import 5 ready-to-use sample auction products to quickly test and explore the plugin features. Each product includes realistic titles, descriptions, pricing, and auction timers.', 'auctionvibe-for-woocommerce' ); ?>
			</p>

		<?php if ( $already_imported ) : ?>
				<p style="color: #059669; font-weight: 600;">
					<span class="dashicons dashicons-yes-alt" style="color: #059669;"></span>
			<?php esc_html_e( 'Sample products have been imported.', 'auctionvibe-for-woocommerce' ); ?>
				</p>
				<button type="button" id="auctvibe-import-samples-btn" class="button button-secondary" data-nonce="<?php echo esc_attr( $nonce ); ?>" style="margin-top: 4px;">
			<?php esc_html_e( 'Import Again', 'auctionvibe-for-woocommerce' ); ?>
				</button>
			<?php else : ?>
				<button type="button" id="auctvibe-import-samples-btn" class="button button-primary" data-nonce="<?php echo esc_attr( $nonce ); ?>" style="background: #1e40af; border-color: #1e3a8a; font-size: 14px; padding: 6px 20px;">
					<span class="dashicons dashicons-download" style="margin-right: 4px; line-height: 1.4;"></span>
				<?php esc_html_e( 'Import 5 Sample Auctions', 'auctionvibe-for-woocommerce' ); ?>
				</button>
			<?php endif; ?>

			<div id="auctvibe-import-msg" style="margin-top: 12px; display: none;"></div>
		</div>
		<?php
	}
}
