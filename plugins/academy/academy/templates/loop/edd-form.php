<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$academy_purchase_link = '';
if ( class_exists( 'EDD_Download' ) ) {
	$academy_download = new EDD_Download( $download_id );
	$academy_cart_icon     = '<span class="academy-icon academy-icon--cart" aria-hidden="true"></span>';
	$academy_purchase_link = edd_get_purchase_link( [
		'download_id' => $academy_download->ID,
		// The cart icon goes inside the button itself, as on the other engines' cards:
		// EDD prints this button when logged in, and with an empty text on the "layout
		// two" card it was a blank, invisible button.
		'text'        => $academy_cart_icon . ( 'layout_two' !== $card_style ? ' ' . esc_html__( 'Add To Cart', 'academy' ) : '' ),
		'price'       => 'no',
		'class'       => 'academy-btn academy-btn--preset-purple',
		'color'       => '',
		'style'       => ''
	] );
}
?>
<div class="academy-widget-enroll__add-to-cart">
	<?php if ( ! is_user_logged_in() ) : ?>
		<button type="button" class="academy-btn academy-btn--bg-purple academy-btn-popup-login">
		<span class="academy-icon academy-icon--cart" aria-hidden="true"></span>
		<?php echo 'layout_two' !== $card_style ? esc_html__( 'Add to cart', 'academy' ) : ''; ?>
	</button>
		<?php
	else :
		echo \Academy\Helper::kses_rendered( $academy_purchase_link ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped with wp_kses() in kses_rendered().
	endif; ?> 
</div>
