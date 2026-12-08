<?php
/**
 * Template: Single Menu Item
 *
 * This template can be overridden by placing a file at:
 * {your-theme}/devstack-mobile-menu/frontend/menu-item.php
 *
 * Variables available:
 *   @var array<string, mixed>       $item      Menu item data.
 *   @var bool                       $is_active Whether this is the active/current page item.
 *   @var DSMobileMenu\Core\Renderer $renderer  Renderer helper instance.
 *
 * @package DSMobileMenu
 * @since   1.0.0
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template-scoped variables, not globals.

if ( empty( $item ) || ! is_array( $item ) ) {
	return;
}

// --- URL & target ---
$item_url    = esc_url( $item['url'] ?? '#' );
$item_target = in_array( $item['target'] ?? '_self', array( '_self', '_blank' ), true ) ? $item['target'] : '_self';
$item_rel    = '_blank' === $item_target ? 'noopener noreferrer' : '';
if ( ! empty( $item['rel'] ) ) {
	$item_rel = esc_attr( sanitize_text_field( $item['rel'] ) );
}

// --- CSS classes ---
$link_classes = array( 'dsmm-nav__link' );
if ( $is_active ) {
	$link_classes[] = 'dsmm-is-active';
}
if ( ! empty( $item['css_class'] ) ) {
	$link_classes[] = sanitize_html_class( $item['css_class'] );
}
if ( ! empty( $item['animation'] ) && 'none' !== $item['animation'] ) {
	$link_classes[] = 'dsmm-anim--' . sanitize_html_class( $item['animation'] );
}

// --- Badge ---
$badge_text     = esc_html( $item['badge'] ?? '' );
$is_cart_badge  = 'cart_count' === ( $item['badge_dynamic'] ?? '' )
	|| in_array( $item['url_type'] ?? '', array( 'wc-cart', 'cart_count' ), true );

if ( $is_cart_badge && class_exists( 'WooCommerce' ) && function_exists( 'WC' ) && WC()->cart ) {
	$cart_count    = (int) WC()->cart->get_cart_contents_count();
	$badge_hidden  = $cart_count === 0 ? ' dsmm-badge--hidden' : '';
	$badge_display = $cart_count > 0 ? esc_html( (string) min( $cart_count, 99 ) . ( $cart_count > 99 ? '+' : '' ) ) : '';
	$badge_aria    = esc_attr( sprintf(
		/* translators: %d: number of items in the cart. */
		_n( '%d item in cart', '%d items in cart', $cart_count, 'devstack-mobile-menu' ),
		$cart_count
	) );
}

// --- Inline style overrides (per-item) ---
$inline_styles = array();
if ( ! empty( $item['icon_size'] ) ) {
	$inline_styles[] = '--dsmm-item-icon-size:' . absint( $item['icon_size'] ) . 'px';
}
if ( ! empty( $item['font_size'] ) ) {
	$inline_styles[] = '--dsmm-item-font-size:' . absint( $item['font_size'] ) . 'px';
}
if ( ! empty( $item['padding'] ) ) {
	$inline_styles[] = 'padding:' . esc_attr( sanitize_text_field( $item['padding'] ) );
}
if ( ! empty( $item['border_radius'] ) ) {
	$inline_styles[] = 'border-radius:' . esc_attr( sanitize_text_field( $item['border_radius'] ) );
}
$style_attr = ! empty( $inline_styles ) ? ' style="' . implode( ';', $inline_styles ) . '"' : '';

// --- Icon ---
$icon_html = $renderer->get_icon_html( $item );

// --- Accessibility label ---
$label_text = esc_html( $item['label'] ?? '' );
$aria_label = ! empty( $item['tooltip'] ) ? esc_attr( sanitize_text_field( $item['tooltip'] ) ) : $label_text;
?>
<li class="dsmm-nav__item" role="listitem">
	<?php
	/**
	 * Fires inside the menu item `<li>`, before the `<a>` tag.
	 *
	 * @since 1.0.0
	 * @param array $item The menu item data.
	 */
	do_action( 'dsmm_before_menu_item_link', $item );
	?>
	<a
		href="<?php echo $item_url; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- esc_url() applied at declaration. ?>"
		class="<?php echo esc_attr( implode( ' ', $link_classes ) ); ?>"
		target="<?php echo esc_attr( $item_target ); ?>"
		<?php if ( $item_rel ) : ?>rel="<?php echo esc_attr( $item_rel ); ?>"<?php endif; ?>
		aria-label="<?php echo $aria_label; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- esc_attr/esc_html applied at declaration. ?>"
		<?php if ( $is_active ) : ?>aria-current="page"<?php endif; ?>
		<?php if ( ! empty( $item['tooltip'] ) ) : ?>data-tooltip="<?php echo esc_attr( sanitize_text_field( $item['tooltip'] ) ); ?>"<?php endif; ?>
		<?php echo $style_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>
	>
		<span class="dsmm-nav__icon-wrap" aria-hidden="true">
			<?php
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in get_icon_html().
			echo $icon_html;

			if ( $is_cart_badge && class_exists( 'WooCommerce' ) ) :
				?>
				<span
					class="dsmm-cart-count dsmm-badge<?php echo isset( $badge_hidden ) ? esc_attr( $badge_hidden ) : ' dsmm-badge--hidden'; ?>"
					data-count="<?php echo isset( $cart_count ) ? esc_attr( (string) $cart_count ) : '0'; ?>"
					aria-label="<?php echo isset( $badge_aria ) ? $badge_aria : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- esc_attr() applied at declaration. ?>"
				><?php echo isset( $badge_display ) ? $badge_display : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- esc_html() applied at declaration. ?></span>
			<?php elseif ( $badge_text ) : ?>
				<span class="dsmm-badge" aria-hidden="true"><?php echo $badge_text; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- esc_html() applied at declaration. ?></span>
			<?php endif; ?>
		</span>

		<?php if ( empty( $item['hide_label'] ) ) : ?>
			<span class="dsmm-nav__label"><?php echo $label_text; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- esc_html() applied at declaration. ?></span>
		<?php else : ?>
			<span class="dsmm-nav__label dsmm-sr-only"><?php echo $label_text; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- esc_html() applied at declaration. ?></span>
		<?php endif; ?>
	</a>
	<?php
	/**
	 * Fires inside the menu item `<li>`, after the `<a>` tag.
	 *
	 * @since 1.0.0
	 * @param array $item The menu item data.
	 */
	do_action( 'dsmm_after_menu_item_link', $item );
	?>
</li>

