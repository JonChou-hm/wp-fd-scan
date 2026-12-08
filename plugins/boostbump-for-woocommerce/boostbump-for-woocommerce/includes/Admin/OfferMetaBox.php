<?php
/**
 * Offer editor meta boxes.
 *
 * @package SuiteWaveLabs\BoostBump
 */

namespace SuiteWaveLabs\BoostBump\Admin;

use SuiteWaveLabs\BoostBump\Offers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class OfferMetaBox
 */
class OfferMetaBox {

	/**
	 * Maximum number of products returned by one search.
	 */
	const SEARCH_LIMIT = 30;

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'add_meta_boxes', array( $this, 'register_meta_boxes' ) );
		add_action( 'save_post_' . OfferPostType::POST_TYPE, array( $this, 'save_meta_box_data' ) );
		add_action( 'wp_ajax_boostbump_search_products', array( $this, 'ajax_search_products' ) );
	}

	/**
	 * Register meta boxes.
	 */
	public function register_meta_boxes() {
		add_meta_box(
			'boostbump_offer_details',
			__( 'Offer Configuration', 'boostbump-for-woocommerce' ),
			array( $this, 'render_details_meta_box' ),
			OfferPostType::POST_TYPE,
			'normal',
			'high'
		);

		add_meta_box(
			'boostbump_offer_preview',
			__( 'Checkout Preview', 'boostbump-for-woocommerce' ),
			array( $this, 'render_preview_meta_box' ),
			OfferPostType::POST_TYPE,
			'normal',
			'default'
		);

		add_meta_box(
			'boostbump_offer_sidebar',
			__( 'Offer Settings', 'boostbump-for-woocommerce' ),
			array( $this, 'render_sidebar_meta_box' ),
			OfferPostType::POST_TYPE,
			'side',
			'default'
		);
	}

	/**
	 * Data the editor needs about a product (name, price, image).
	 *
	 * @param \WC_Product $product Product.
	 * @return array
	 */
	public static function get_product_preview_data( $product ) {
		$image_id = $product->get_image_id();
		if ( ! $image_id && $product->is_type( 'variation' ) ) {
			$parent   = wc_get_product( $product->get_parent_id() );
			$image_id = $parent ? $parent->get_image_id() : 0;
		}

		$price = (float) $product->get_price();

		return array(
			'id'        => $product->get_id(),
			'name'      => wp_strip_all_tags( $product->get_formatted_name() ),
			'title'     => $product->get_name(),
			'price'     => $price,
			'price_fmt' => Offers::format_price_text( $price ),
			'image'     => $image_id ? wp_get_attachment_image_url( $image_id, 'thumbnail' ) : wc_placeholder_img_src( 'thumbnail' ),
			'available' => Offers::is_valid_product( $product ),
		);
	}

	/**
	 * AJAX: search simple products and variations for the product picker.
	 */
	public function ajax_search_products() {
		check_ajax_referer( 'boostbump_admin_nonce', 'security' );

		if ( ! current_user_can( 'edit_products' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'boostbump-for-woocommerce' ) ), 403 );
		}

		$term = isset( $_GET['term'] ) ? sanitize_text_field( wp_unslash( $_GET['term'] ) ) : '';

		if ( '' === $term ) {
			$ids = wc_get_products(
				array(
					'status'  => 'publish',
					'type'    => Offers::ALLOWED_PRODUCT_TYPES,
					'limit'   => self::SEARCH_LIMIT,
					'orderby' => 'date',
					'order'   => 'DESC',
					'return'  => 'ids',
				)
			);
		} else {
			$data_store = \WC_Data_Store::load( 'product' );
			$ids        = $data_store->search_products( $term, '', true, false, self::SEARCH_LIMIT * 3 );
		}

		$results = array();
		foreach ( array_unique( array_map( 'absint', (array) $ids ) ) as $id ) {
			$product = $id ? wc_get_product( $id ) : null;
			if ( ! $product || ! in_array( $product->get_type(), Offers::ALLOWED_PRODUCT_TYPES, true ) ) {
				continue;
			}

			$parent_id = $product->is_type( 'variation' ) ? $product->get_parent_id() : $product->get_id();
			if ( 'publish' !== get_post_status( $parent_id ) ) {
				continue;
			}

			$data      = self::get_product_preview_data( $product );
			$results[] = array_merge(
				$data,
				array( 'text' => $data['name'] . ' (' . $data['price_fmt'] . ')' )
			);

			if ( count( $results ) >= self::SEARCH_LIMIT ) {
				break;
			}
		}

		wp_send_json_success( array( 'results' => $results ) );
	}

	/**
	 * Main offer settings.
	 *
	 * @param \WP_Post $post Current post.
	 */
	public function render_details_meta_box( $post ) {
		wp_nonce_field( 'boostbump_save_offer_meta', 'boostbump_meta_nonce' );

		$product_id     = absint( get_post_meta( $post->ID, '_boostbump_product_id', true ) );
		$saved_type     = get_post_meta( $post->ID, '_boostbump_discount_type', true );
		$discount_type  = ! empty( $saved_type ) ? $saved_type : 'percent';
		$discount_value = get_post_meta( $post->ID, '_boostbump_discount_value', true );
		if ( '' === $discount_value ) {
			$discount_value = '20';
		}
		$saved_callout  = get_post_meta( $post->ID, '_boostbump_callout', true );
		$callout        = ! empty( $saved_callout ) ? $saved_callout : __( 'Special Offer', 'boostbump-for-woocommerce' );
		$saved_headline = get_post_meta( $post->ID, '_boostbump_headline', true );
		$headline       = ! empty( $saved_headline ) ? $saved_headline : __( 'Yes, add this to my order!', 'boostbump-for-woocommerce' );
		$saved_desc     = get_post_meta( $post->ID, '_boostbump_description', true );
		$description    = ! empty( $saved_desc ) ? $saved_desc : __( 'Add this exclusive companion product to your cart today with special savings.', 'boostbump-for-woocommerce' );
		$saved_position = get_post_meta( $post->ID, '_boostbump_position', true );
		$position       = ! empty( $saved_position ) ? $saved_position : 'before_submit';

		$saved_product = $product_id ? wc_get_product( $product_id ) : null;
		$products_map  = array();
		if ( $saved_product ) {
			$products_map[ $saved_product->get_id() ] = self::get_product_preview_data( $saved_product );
		}

		wp_add_inline_script( 'boostbump-admin', 'window.boostbump_products = ' . wp_json_encode( $products_map ) . ';', 'before' );

		$currency_symbol = html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' );
		?>

		<table class="form-table boostbump-form-table" role="presentation">
			<tbody>
				<tr>
					<th scope="row">
						<label for="boostbump_product_id"><?php esc_html_e( 'Target Product', 'boostbump-for-woocommerce' ); ?> <span class="required">*</span></label>
					</th>
					<td>
						<select name="boostbump_product_id" id="boostbump_product_id" class="boostbump-select2 widefat" style="max-width: 480px;" data-placeholder="<?php esc_attr_e( 'Search for a product…', 'boostbump-for-woocommerce' ); ?>">
							<option value=""></option>
							<?php foreach ( $products_map as $p_id => $p_data ) : ?>
								<option value="<?php echo esc_attr( $p_id ); ?>" selected="selected"><?php echo esc_html( $p_data['name'] . ' (' . $p_data['price_fmt'] . ')' ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php esc_html_e( 'Type to search your catalogue. Simple products and individual variations can be offered.', 'boostbump-for-woocommerce' ); ?></p>
						<p class="boostbump-product-warning" id="boostbump_product_warning" <?php echo ( $saved_product && ! Offers::is_valid_product( $saved_product ) ) ? '' : 'style="display:none;"'; ?>>
							<?php esc_html_e( 'This product is out of stock, unpublished or has no price, so the offer will not be shown to customers.', 'boostbump-for-woocommerce' ); ?>
						</p>
					</td>
				</tr>

				<tr>
					<th scope="row">
						<label for="boostbump_discount_type"><?php esc_html_e( 'Discount', 'boostbump-for-woocommerce' ); ?></label>
					</th>
					<td>
						<div class="boostbump-inline-fields">
							<select name="boostbump_discount_type" id="boostbump_discount_type" class="postform">
								<option value="percent" <?php selected( $discount_type, 'percent' ); ?>><?php esc_html_e( 'Percentage discount (%)', 'boostbump-for-woocommerce' ); ?></option>
								<option value="fixed" <?php selected( $discount_type, 'fixed' ); ?>>
									<?php
									/* translators: %s: store currency symbol, e.g. $ */
									echo esc_html( sprintf( __( 'Fixed discount (%s)', 'boostbump-for-woocommerce' ), $currency_symbol ) );
									?>
								</option>
								<option value="none" <?php selected( $discount_type, 'none' ); ?>><?php esc_html_e( 'No discount (Original price)', 'boostbump-for-woocommerce' ); ?></option>
							</select>

							<span id="boostbump_discount_val_wrap">
								<input type="number" step="0.01" min="0" name="boostbump_discount_value" id="boostbump_discount_value" value="<?php echo esc_attr( $discount_value ); ?>" class="small-text" style="width: 90px;" aria-label="<?php esc_attr_e( 'Discount amount', 'boostbump-for-woocommerce' ); ?>" />
								<span id="boostbump_discount_unit">%</span>
							</span>
						</div>
						<p class="description" id="boostbump_calc_notice"><?php esc_html_e( 'Set an exclusive discount to encourage 1-click addition.', 'boostbump-for-woocommerce' ); ?></p>
					</td>
				</tr>

				<tr>
					<th scope="row">
						<label for="boostbump_callout"><?php esc_html_e( 'Tagline Badge', 'boostbump-for-woocommerce' ); ?></label>
					</th>
					<td>
						<input type="text" name="boostbump_callout" id="boostbump_callout" value="<?php echo esc_attr( $callout ); ?>" class="regular-text" maxlength="60" placeholder="<?php esc_attr_e( 'e.g. Special Offer', 'boostbump-for-woocommerce' ); ?>" />
						<p class="description"><?php esc_html_e( 'Short highlight text shown in a badge above the offer headline.', 'boostbump-for-woocommerce' ); ?></p>
					</td>
				</tr>

				<tr>
					<th scope="row">
						<label for="boostbump_headline"><?php esc_html_e( 'Checkbox Headline', 'boostbump-for-woocommerce' ); ?> <span class="required">*</span></label>
					</th>
					<td>
						<input type="text" name="boostbump_headline" id="boostbump_headline" value="<?php echo esc_attr( $headline ); ?>" class="large-text" maxlength="150" placeholder="<?php esc_attr_e( 'e.g. Yes, add this to my order!', 'boostbump-for-woocommerce' ); ?>" required />
						<p class="description"><?php esc_html_e( 'The call-to-action headline placed next to the checkout checkbox.', 'boostbump-for-woocommerce' ); ?></p>
					</td>
				</tr>

				<tr>
					<th scope="row">
						<label for="boostbump_description"><?php esc_html_e( 'Offer Description', 'boostbump-for-woocommerce' ); ?></label>
					</th>
					<td>
						<textarea name="boostbump_description" id="boostbump_description" rows="3" class="large-text" maxlength="500" placeholder="<?php esc_attr_e( 'Brief description explaining the value of this add-on...', 'boostbump-for-woocommerce' ); ?>"><?php echo esc_textarea( $description ); ?></textarea>
						<p class="description"><?php esc_html_e( '1-2 concise sentences highlighting why the customer needs this item.', 'boostbump-for-woocommerce' ); ?></p>
					</td>
				</tr>

				<tr>
					<th scope="row">
						<label for="boostbump_position"><?php esc_html_e( 'Checkout Position', 'boostbump-for-woocommerce' ); ?></label>
					</th>
					<td>
						<select name="boostbump_position" id="boostbump_position" class="postform">
							<option value="before_submit" <?php selected( $position, 'before_submit' ); ?>><?php esc_html_e( 'Above "Place Order" button (Recommended)', 'boostbump-for-woocommerce' ); ?></option>
							<option value="after_order_review" <?php selected( $position, 'after_order_review' ); ?>><?php esc_html_e( 'Below Order Summary table', 'boostbump-for-woocommerce' ); ?></option>
							<option value="after_billing" <?php selected( $position, 'after_billing' ); ?>><?php esc_html_e( 'Below Billing Details', 'boostbump-for-woocommerce' ); ?></option>
						</select>
						<p class="description"><?php esc_html_e( 'Where the offer appears on the classic checkout. On the Checkout block it is always shown in the order summary.', 'boostbump-for-woocommerce' ); ?></p>
					</td>
				</tr>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Live preview of the offer card.
	 *
	 * @param \WP_Post $post Current post.
	 */
	public function render_preview_meta_box( $post ) {
		$product_id     = absint( get_post_meta( $post->ID, '_boostbump_product_id', true ) );
		$saved_type     = get_post_meta( $post->ID, '_boostbump_discount_type', true );
		$discount_type  = ! empty( $saved_type ) ? $saved_type : 'percent';
		$discount_value = (float) get_post_meta( $post->ID, '_boostbump_discount_value', true );
		$saved_callout  = get_post_meta( $post->ID, '_boostbump_callout', true );
		$callout        = ! empty( $saved_callout ) ? $saved_callout : __( 'Special Offer', 'boostbump-for-woocommerce' );
		$saved_headline = get_post_meta( $post->ID, '_boostbump_headline', true );
		$headline       = ! empty( $saved_headline ) ? $saved_headline : __( 'Yes, add this to my order!', 'boostbump-for-woocommerce' );
		$saved_desc     = get_post_meta( $post->ID, '_boostbump_description', true );
		$description    = ! empty( $saved_desc ) ? $saved_desc : __( 'Add this exclusive companion product to your cart today with special savings.', 'boostbump-for-woocommerce' );

		$product = $product_id ? wc_get_product( $product_id ) : null;
		$data    = $product ? self::get_product_preview_data( $product ) : null;
		$name    = $data ? $data['title'] : __( 'Sample Product Name', 'boostbump-for-woocommerce' );
		$price   = $data ? $data['price'] : 18.00;
		$image   = $data ? $data['image'] : wc_placeholder_img_src( 'thumbnail' );

		if ( $product ) {
			$final_price = Offers::calculate_price( $product, $discount_type, $discount_value );
		} elseif ( 'percent' === $discount_type && $discount_value > 0 ) {
			$final_price = max( 0, round( $price - ( $price * ( min( 100, $discount_value ) / 100 ) ), 2 ) );
		} elseif ( 'fixed' === $discount_type && $discount_value > 0 ) {
			$final_price = max( 0, round( $price - $discount_value, 2 ) );
		} else {
			$final_price = $price;
		}
		?>
		<div class="boostbump-preview-wrap">
			<p class="description" style="margin-bottom: 12px;">
				<?php esc_html_e( 'Real-time preview of how this offer appears to customers on your checkout page:', 'boostbump-for-woocommerce' ); ?>
			</p>

			<div class="boostbump-container" style="max-width: 620px; margin: 0;">
				<div class="boostbump-card" id="boostbump_admin_preview_card">
					<div class="boostbump-tagline">
						<span class="boostbump-badge-callout" id="preview_callout"><?php echo esc_html( $callout ); ?></span>
						<span class="boostbump-badge-savings" id="preview_savings"></span>
					</div>

					<div class="boostbump-body">
						<label class="boostbump-checkbox-label">
							<input type="checkbox" id="boostbump_preview_check" class="boostbump-checkbox" />
							<span class="boostbump-headline">
								<strong id="preview_headline"><?php echo esc_html( $headline ); ?></strong>
							</span>
						</label>

						<div class="boostbump-product-row">
							<div class="boostbump-image-col">
								<img id="preview_image" src="<?php echo esc_url( $image ); ?>" class="boostbump-thumb" alt="" />
							</div>
							<div class="boostbump-details-col">
								<div class="boostbump-title" id="preview_product_name"><?php echo esc_html( $name ); ?></div>
								<div class="boostbump-pricing">
									<del class="boostbump-price-del" id="preview_orig_price"><?php echo esc_html( Offers::format_price_text( $price ) ); ?></del>
									<ins class="boostbump-price-ins" id="preview_final_price"><?php echo esc_html( Offers::format_price_text( $final_price ) ); ?></ins>
								</div>
								<div class="boostbump-desc" id="preview_description"><?php echo esc_html( $description ); ?></div>
							</div>
						</div>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Sidebar: status and minimum cart total.
	 *
	 * @param \WP_Post $post Current post.
	 */
	public function render_sidebar_meta_box( $post ) {
		$saved_status = get_post_meta( $post->ID, '_boostbump_status', true );
		$status       = ! empty( $saved_status ) ? $saved_status : 'active';
		$min_total    = get_post_meta( $post->ID, '_boostbump_min_cart_total', true );
		?>
		<div class="boostbump-side-panel">
			<p>
				<label for="boostbump_status"><strong><?php esc_html_e( 'Status', 'boostbump-for-woocommerce' ); ?></strong></label><br />
				<select name="boostbump_status" id="boostbump_status" class="widefat">
					<option value="active" <?php selected( $status, 'active' ); ?>><?php esc_html_e( 'Active', 'boostbump-for-woocommerce' ); ?></option>
					<option value="paused" <?php selected( $status, 'paused' ); ?>><?php esc_html_e( 'Paused', 'boostbump-for-woocommerce' ); ?></option>
				</select>
			</p>

			<p>
				<label for="boostbump_min_cart_total"><strong><?php esc_html_e( 'Minimum Cart Subtotal', 'boostbump-for-woocommerce' ); ?> (<?php echo esc_html( html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ) ); ?>)</strong></label><br />
				<input type="number" step="0.01" min="0" name="boostbump_min_cart_total" id="boostbump_min_cart_total" value="<?php echo esc_attr( $min_total ); ?>" class="widefat" placeholder="<?php esc_attr_e( '0 = No minimum', 'boostbump-for-woocommerce' ); ?>" />
				<span class="description"><?php esc_html_e( 'Only show the offer when the subtotal of the other items in the cart (excluding tax) reaches this amount.', 'boostbump-for-woocommerce' ); ?></span>
			</p>
		</div>
		<?php
	}

	/**
	 * Save offer settings.
	 *
	 * @param int $post_id Post ID.
	 */
	public function save_meta_box_data( $post_id ) {
		if ( ! isset( $_POST['boostbump_meta_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['boostbump_meta_nonce'] ) ), 'boostbump_save_offer_meta' ) ) {
			return;
		}

		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// Product: only simple products and variations can be offered.
		if ( isset( $_POST['boostbump_product_id'] ) ) {
			$product_id = absint( wp_unslash( $_POST['boostbump_product_id'] ) );
			$product    = $product_id ? wc_get_product( $product_id ) : null;
			if ( ! $product || ! in_array( $product->get_type(), Offers::ALLOWED_PRODUCT_TYPES, true ) ) {
				$product_id = 0;
			}
			update_post_meta( $post_id, '_boostbump_product_id', $product_id );
		}

		$discount_type = isset( $_POST['boostbump_discount_type'] ) ? sanitize_key( wp_unslash( $_POST['boostbump_discount_type'] ) ) : 'percent';
		if ( ! in_array( $discount_type, array( 'percent', 'fixed', 'none' ), true ) ) {
			$discount_type = 'percent';
		}
		update_post_meta( $post_id, '_boostbump_discount_type', $discount_type );

		$discount_value = isset( $_POST['boostbump_discount_value'] ) ? max( 0, (float) wc_format_decimal( sanitize_text_field( wp_unslash( $_POST['boostbump_discount_value'] ) ) ) ) : 0;
		if ( 'percent' === $discount_type ) {
			$discount_value = min( 100, $discount_value );
		}
		update_post_meta( $post_id, '_boostbump_discount_value', $discount_value );

		if ( isset( $_POST['boostbump_callout'] ) ) {
			update_post_meta( $post_id, '_boostbump_callout', sanitize_text_field( wp_unslash( $_POST['boostbump_callout'] ) ) );
		}

		if ( isset( $_POST['boostbump_headline'] ) ) {
			update_post_meta( $post_id, '_boostbump_headline', sanitize_text_field( wp_unslash( $_POST['boostbump_headline'] ) ) );
		}

		if ( isset( $_POST['boostbump_description'] ) ) {
			update_post_meta( $post_id, '_boostbump_description', sanitize_textarea_field( wp_unslash( $_POST['boostbump_description'] ) ) );
		}

		$position = isset( $_POST['boostbump_position'] ) ? sanitize_key( wp_unslash( $_POST['boostbump_position'] ) ) : 'before_submit';
		if ( ! in_array( $position, array( 'before_submit', 'after_order_review', 'after_billing' ), true ) ) {
			$position = 'before_submit';
		}
		update_post_meta( $post_id, '_boostbump_position', $position );

		$status = isset( $_POST['boostbump_status'] ) ? sanitize_key( wp_unslash( $_POST['boostbump_status'] ) ) : 'active';
		if ( ! in_array( $status, array( 'active', 'paused' ), true ) ) {
			$status = 'active';
		}
		update_post_meta( $post_id, '_boostbump_status', $status );

		$min_total = isset( $_POST['boostbump_min_cart_total'] ) ? max( 0, (float) wc_format_decimal( sanitize_text_field( wp_unslash( $_POST['boostbump_min_cart_total'] ) ) ) ) : 0;
		update_post_meta( $post_id, '_boostbump_min_cart_total', $min_total );

		Offers::flush_cache();
	}
}
