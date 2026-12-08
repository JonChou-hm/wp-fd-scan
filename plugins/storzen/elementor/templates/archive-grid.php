<?php
/**
 * Archive Products Grid template (grid only, no built-in sidebar).
 *
 * @package storzen
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<section class="shop-section fix section-padding szp-shop-sidebar" data-szp-element="<?php echo esc_attr( $szp_element_id ); ?>">
	<div class="wco-container">
		<div class="wco-row wco-g-4">
			<div class="wco-col-12">
				<?php include storzen_get_template( 'shop-sidebar-main.php' ); ?>
			</div>
		</div>
	</div>
</section>
