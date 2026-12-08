<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility
/** @var int $product_id */

if ( ! defined( 'ABSPATH' ) ) {
	exit(); // Exit if accessed directly

}
use Academy\Helper;
use EDD\Models\Download;
$academy_monetization_engine = Helper::monetization_engine();
if ( 'woocommerce' === $academy_monetization_engine && Helper::is_active_woocommerce() ) {
	$academy_product = wc_get_product( $product_id ); ?>
	<div class="academy-widget-enroll__add-to-cart">
		<?php if ( $academy_product ) :
			if ( $force_login_before_enroll && ! is_user_logged_in() ) : ?>
				<button type="button" class="academy-btn academy-btn--bg-purple academy-btn-popup-login">
					<span class="academy-icon academy--shopping-cart" aria-hidden="true"></span> <?php echo esc_html( $academy_product->single_add_to_cart_text() ); ?>
				</button>
				<?php
		elseif ( Academy\Helper::is_product_in_cart( $product_id ) ) : ?>
					<a class="academy-btn academy-btn--preset-purple" href="<?php echo esc_url( wc_get_cart_url() ); ?>">
						<?php esc_html_e( 'View Cart', 'academy' ); ?>
					</a>
			<?php
		elseif ( $academy_product->is_purchasable() ) : ?>
					<form class="cart" method="post" enctype='multipart/form-data'>
						<?php do_action( 'academy/course_single/purchase', $product_id, get_the_ID() ); ?>
						<button type="submit" name="add-to-cart" value="<?php echo esc_attr( $academy_product->get_id() ); ?>"
								class="academy-btn academy-btn--preset-purple academy-btn--add-to-cart">
							<span class="academy-icon academy--shopping-cart" aria-hidden="true"></span> <?php echo esc_html( $academy_product->single_add_to_cart_text() ); ?>
						</button>
					</form>
				<?php
		endif;
	else :
		?>
				<p class="academy-alert academy-alert--warning">
					<?php esc_html_e( 'Please make sure that your product exists and valid for this course', 'academy' ); ?>
				</p>
			<?php
	endif; ?>
	</div>
	<?php
} elseif ( 'edd' === $academy_monetization_engine ) {
	$academy_download = new EDD_Download( $download_id );
	$academy_purchase_link = edd_get_purchase_link( [
		'download_id' => $academy_download->ID,
		'text' => esc_html__( 'Add To Cart', 'academy' ),
		'price' => 'no',
		'class' => 'academy-btn academy-btn--preset-purple academy-btn--add-to-cart',
		'color' => '',
		'style' => ''
	] );
	?>
	<div class="academy-widget-enroll__add-to-cart">
	<?php if ( ! is_user_logged_in() ) : ?>
			<button type="button" class="academy-btn academy-btn--bg-purple academy-btn-popup-login">
					<span class="academy-icon academy--shopping-cart" aria-hidden="true"></span>
				<?php echo esc_html__( 'Add To Cart', 'academy' ); ?>
			</button>
		<?php
	else :
		echo \Academy\Helper::kses_rendered( $academy_purchase_link ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped with wp_kses() in kses_rendered().
	endif; ?>
	</div>
	<?php
}//end if
