<?php
/**
 * Order bump renderer for the classic (shortcode) WooCommerce checkout.
 *
 * The Checkout block is handled by SuiteWaveLabs\BoostBump\Blocks\CheckoutBlock.
 *
 * @package SuiteWaveLabs\BoostBump
 */

namespace SuiteWaveLabs\BoostBump\Frontend;

use SuiteWaveLabs\BoostBump\Analytics\Tracker;
use SuiteWaveLabs\BoostBump\Offers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class BumpRenderer
 */
class BumpRenderer {

	/**
	 * Whether a bump was already rendered in this request.
	 *
	 * @var bool
	 */
	private $rendered = false;

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'woocommerce_review_order_before_submit', array( $this, 'render_before_submit' ), 10 );
		add_action( 'woocommerce_checkout_after_order_review', array( $this, 'render_after_order_review' ), 10 );
		add_action( 'woocommerce_after_checkout_billing_form', array( $this, 'render_after_billing' ), 10 );
	}

	/**
	 * Render for position: before_submit.
	 */
	public function render_before_submit() {
		$this->render_bump_for_position( 'before_submit' );
	}

	/**
	 * Render for position: after_order_review.
	 */
	public function render_after_order_review() {
		$this->render_bump_for_position( 'after_order_review' );
	}

	/**
	 * Render for position: after_billing.
	 */
	public function render_after_billing() {
		$this->render_bump_for_position( 'after_billing' );
	}

	/**
	 * Find the offer for this position and render it.
	 *
	 * @param string $position Position identifier.
	 */
	public function render_bump_for_position( $position ) {
		if ( $this->rendered || ! is_checkout() || is_order_received_page() || ! WC()->cart || WC()->cart->is_empty() ) {
			return;
		}

		$offer_id = Offers::find_offer_for_cart( $position );
		if ( ! $offer_id ) {
			return;
		}

		$this->rendered = true;
		$this->render_bump_box( $offer_id );
	}

	/**
	 * Render the bump card.
	 *
	 * @param int $offer_id Offer ID.
	 */
	public function render_bump_box( $offer_id ) {
		$data = Offers::get_display_data( $offer_id );
		if ( ! $data ) {
			return;
		}

		Tracker::record_impression( $offer_id );

		$product     = wc_get_product( $data['product_id'] );
		$image_html  = $product ? $product->get_image( 'woocommerce_thumbnail', array( 'class' => 'boostbump-thumb' ) ) : '';
		$checkbox_id = 'boostbump_check_' . $data['offer_id'];
		$desc_id     = 'boostbump_desc_' . $data['offer_id'];
		?>
		<div class="boostbump-container" role="region" aria-label="<?php esc_attr_e( 'Special offer', 'boostbump-for-woocommerce' ); ?>" data-offer-id="<?php echo esc_attr( $data['offer_id'] ); ?>">
			<div class="boostbump-card <?php echo $data['is_checked'] ? 'is-selected' : ''; ?>">
				<div class="boostbump-tagline">
					<span class="boostbump-badge-callout"><?php echo esc_html( $data['callout'] ); ?></span>
					<?php if ( $data['has_saving'] ) : ?>
						<span class="boostbump-badge-savings"><?php echo esc_html( $data['savings_text'] ); ?></span>
					<?php endif; ?>
				</div>

				<div class="boostbump-body">
					<label for="<?php echo esc_attr( $checkbox_id ); ?>" class="boostbump-checkbox-label">
						<input type="checkbox" id="<?php echo esc_attr( $checkbox_id ); ?>" class="boostbump-checkbox" <?php echo '' !== $data['description'] ? 'aria-describedby="' . esc_attr( $desc_id ) . '"' : ''; ?> <?php checked( $data['is_checked'] ); ?> />
						<span class="boostbump-headline"><strong><?php echo esc_html( $data['headline'] ); ?></strong></span>
					</label>

					<div class="boostbump-product-row">
						<div class="boostbump-image-col">
							<?php echo wp_kses_post( $image_html ); ?>
						</div>
						<div class="boostbump-details-col">
							<div class="boostbump-title"><?php echo esc_html( $data['product_name'] ); ?></div>
							<div class="boostbump-pricing">
								<?php if ( $data['has_saving'] ) : ?>
									<del class="boostbump-price-del"><?php echo wp_kses_post( wc_price( $data['regular_price'] ) ); ?></del>
									<ins class="boostbump-price-ins"><?php echo wp_kses_post( wc_price( $data['final_price'] ) ); ?></ins>
								<?php else : ?>
									<span class="boostbump-price-ins"><?php echo wp_kses_post( wc_price( $data['final_price'] ) ); ?></span>
								<?php endif; ?>
							</div>
							<?php if ( '' !== $data['description'] ) : ?>
								<div class="boostbump-desc" id="<?php echo esc_attr( $desc_id ); ?>"><?php echo esc_html( $data['description'] ); ?></div>
							<?php endif; ?>
						</div>
					</div>
				</div>
				<div class="boostbump-spinner" style="display:none;" aria-hidden="true"></div>
				<div class="boostbump-notice" style="display:none;" role="alert"></div>
			</div>
		</div>
		<?php
	}
}
