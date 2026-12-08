<?php
/**
 * No navigation menu notice popup.
 *
 * @var string $menus_url URL to Appearance → Menus.
 *
 * @package AddPageToMenu
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div id="saptm-no-menu-notice" class="saptm-no-menu-notice" style="display:none;" aria-hidden="true">
	<div class="saptm-no-menu-notice__dialog" role="dialog" aria-modal="true" aria-labelledby="saptm-no-menu-notice-title">
		<button type="button" class="saptm-no-menu-notice__close" aria-label="<?php esc_attr_e( 'Close', 'menulo-add-page-to-menu' ); ?>">&times;</button>
		<h2 id="saptm-no-menu-notice-title" class="saptm-no-menu-notice__title">
			<?php esc_html_e( 'No menu yet', 'menulo-add-page-to-menu' ); ?>
		</h2>
		<p class="saptm-no-menu-notice__text">
			<?php
			echo wp_kses(
				sprintf(
					/* translators: 1: opening anchor tag, 2: closing anchor tag */
					__( 'It seems that a menu is not set yet in Appearance → Menus. %1$sPlease create one%2$s.', 'menulo-add-page-to-menu' ),
					'<a href="' . esc_url( $menus_url ) . '">',
					'</a>'
				),
				array(
					'a' => array(
						'href' => array(),
					),
				)
			);
			?>
		</p>
		<p class="saptm-no-menu-notice__actions">
			<a class="button button-primary" href="<?php echo esc_url( $menus_url ); ?>">
				<?php esc_html_e( 'Go to Menus', 'menulo-add-page-to-menu' ); ?>
			</a>
			<button type="button" class="button saptm-no-menu-notice__dismiss">
				<?php esc_html_e( 'Close', 'menulo-add-page-to-menu' ); ?>
			</button>
		</p>
	</div>
</div>
