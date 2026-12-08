<?php
/**
 * HTML of the drawer contents.
 *
 * @package Super5_Side_Cart
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders the drawer body: lines, free-shipping bar, suggestions, totals and badges.
 * Everything is escaped where it is printed.
 */
final class Super5_Side_Cart_Renderer {

	/**
	 * Where the optional credit link points.
	 */
	const CREDIT_URL = 'https://super5.bg/';

	/**
	 * Inline icons, drawn by this plugin (no sprite: the contents arrive by AJAX).
	 *
	 * @return array<string, string>
	 */
	private static function icons(): array {
		return array(
			'close'  => '<path d="m6 6 12 12M18 6 6 18" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" fill="none"/>',
			'bag'    => '<path d="M5 8h14l-1.2 11.2a1 1 0 0 1-1 .8H7.2a1 1 0 0 1-1-.8L5 8Z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round" fill="none"/><path d="M9 10V7a3 3 0 0 1 6 0v3" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" fill="none"/>',
			'truck'  => '<path d="M2 6h12v10H2zM14 9h4.5L22 13v3h-8z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round" fill="none"/><circle cx="6.5" cy="17.5" r="1.9" fill="none" stroke="currentColor" stroke-width="1.6"/><circle cx="17.5" cy="17.5" r="1.9" fill="none" stroke="currentColor" stroke-width="1.6"/>',
			'delete' => '<path d="M5 7h14M10 7V5h4v2M7 7l1 12h8l1-12" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" fill="none"/>',
			'remove' => '<path d="M5 12h14" stroke="currentColor" stroke-width="2" stroke-linecap="round" fill="none"/>',
			'add'    => '<path d="M12 5v14M5 12h14" stroke="currentColor" stroke-width="2" stroke-linecap="round" fill="none"/>',
			'card'   => '<rect x="2.5" y="5" width="19" height="14" rx="2" fill="none" stroke="currentColor" stroke-width="1.6"/><path d="M2.5 9.5h19M6 15h4" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" fill="none"/>',
			'cod'    => '<rect x="2" y="6" width="20" height="12" rx="2" fill="none" stroke="currentColor" stroke-width="1.6"/><circle cx="12" cy="12" r="2.8" fill="none" stroke="currentColor" stroke-width="1.6"/><path d="M5.5 9.5v5M18.5 9.5v5" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/>',
		);
	}

	/**
	 * Tags and attributes the icons use, for wp_kses().
	 *
	 * @return array<string, array<string, bool>>
	 */
	private static function svg_html(): array {
		$shape = array(
			'd'               => true,
			'x'               => true,
			'y'               => true,
			'cx'              => true,
			'cy'              => true,
			'r'               => true,
			'rx'              => true,
			'width'           => true,
			'height'          => true,
			'fill'            => true,
			'stroke'          => true,
			'stroke-width'    => true,
			'stroke-linecap'  => true,
			'stroke-linejoin' => true,
		);

		return array(
			'svg'    => array(
				'viewbox'     => true,
				'aria-hidden' => true,
				'focusable'   => true,
			),
			'path'   => $shape,
			'circle' => $shape,
			'rect'   => $shape,
		);
	}

	/**
	 * Prints one icon.
	 *
	 * @param string $name Icon name.
	 */
	public static function icon( string $name ): void {
		echo wp_kses( self::icon_html( $name ), self::svg_html() );
	}

	/**
	 * One icon's markup.
	 *
	 * @param string $name Icon name.
	 * @return string
	 */
	public static function icon_html( string $name ): string {
		$icons = self::icons();

		return isset( $icons[ $name ] ) ? '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">' . $icons[ $name ] . '</svg>' : '';
	}

	/**
	 * The drawer contents, wrapped in div.s5sc__body (swapped as a fragment).
	 *
	 * @param string $error Message to show above the lines.
	 * @return string
	 */
	public static function body( string $error = '' ): string {
		$cart = Super5_Side_Cart_Cart::cart();
		if ( ! $cart ) {
			return '';
		}
		$lines = Super5_Side_Cart_Cart::lines();
		$count = (int) $cart->get_cart_contents_count();
		$label = $count ? Super5_Side_Cart_Settings::count_label( $count ) : '';

		ob_start();
		?>
		<div class="s5sc__body" data-s5sc-items="<?php echo esc_attr( (string) $count ); ?>" data-s5sc-count-label="<?php echo esc_attr( $label ); ?>">
			<?php
			if ( $lines ) {
				self::filled( $cart, $lines, $error );
			} else {
				self::empty_state();
			}
			?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * The empty cart.
	 */
	private static function empty_state(): void {
		$shop = wc_get_page_permalink( 'shop' );
		$text = Super5_Side_Cart_Settings::text( 'empty_text' );
		?>
		<div class="s5sc__empty">
			<span class="s5sc__empty-icon"><?php self::icon( 'bag' ); ?></span>
			<h3><?php echo esc_html( Super5_Side_Cart_Settings::text( 'empty_title' ) ); ?></h3>
			<?php if ( '' !== $text ) : ?>
				<p><?php echo esc_html( $text ); ?></p>
			<?php endif; ?>
			<a class="s5sc__btn s5sc__btn--primary" href="<?php echo esc_url( $shop ); ?>"><?php echo esc_html( Super5_Side_Cart_Settings::text( 'to_shop' ) ); ?></a>
		</div>
		<?php
	}

	/**
	 * A cart with items: scrolling area and the footer with the total.
	 *
	 * @param WC_Cart                          $cart  The cart.
	 * @param array<int, array<string, mixed>> $lines Lines from Super5_Side_Cart_Cart::lines().
	 * @param string                           $error Message above the lines.
	 * @phpstan-param array<int, array{key: string, title: string, meta: string[], qty: int, max: int, single: bool, url: string, image: int, subtotal: string}> $lines
	 */
	private static function filled( WC_Cart $cart, array $lines, string $error ): void {
		$settings = Super5_Side_Cart_Settings::get();
		?>
		<div class="s5sc__scroll">
			<?php
			if ( $settings['free_shipping'] ) {
				self::shipping();
			}
			?>
			<?php if ( '' !== $error ) : ?>
				<p class="s5sc__error" role="alert"><?php echo esc_html( $error ); ?></p>
			<?php endif; ?>
			<ul class="s5sc__items">
				<?php
				foreach ( $lines as $line ) {
					self::line( $line );
				}
				?>
			</ul>
			<?php self::suggestions(); ?>
		</div>
		<?php self::foot( $cart, $settings ); ?>
		<?php
	}

	/**
	 * The free-shipping box and bar.
	 */
	private static function shipping(): void {
		$progress = Super5_Side_Cart_Cart::free_shipping_progress();
		if ( ! $progress ) {
			return;
		}
		$done = $progress['left'] <= 0;
		?>
		<div class="s5sc__ship<?php echo $done ? ' is-done' : ''; ?>">
			<p>
				<?php self::icon( 'truck' ); ?>
				<span>
					<?php if ( $done ) : ?>
						<strong><?php echo esc_html( Super5_Side_Cart_Settings::text( 'ship_done' ) ); ?></strong>
					<?php else : ?>
						<?php echo wp_kses( Super5_Side_Cart_Settings::format( 'ship_left', esc_html( wp_strip_all_tags( wc_price( $progress['left'] ) ) ) ), Super5_Side_Cart_Settings::inline_html() ); ?>
					<?php endif; ?>
				</span>
			</p>
			<div class="s5sc__bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr( (string) $progress['pct'] ); ?>" aria-label="<?php echo esc_attr( Super5_Side_Cart_Settings::text( 'ship_label' ) ); ?>"><span style="width:<?php echo esc_attr( (string) $progress['pct'] ); ?>%"></span></div>
		</div>
		<?php
	}

	/**
	 * One cart line with its quantity stepper.
	 *
	 * @param array{key: string, title: string, meta: string[], qty: int, max: int, single: bool, url: string, image: int, subtotal: string} $line Line.
	 */
	private static function line( array $line ): void {
		$remove = Super5_Side_Cart_Settings::format( 'remove', $line['title'] );
		?>
		<li class="s5sc-line" data-key="<?php echo esc_attr( $line['key'] ); ?>">
			<?php if ( '' !== $line['url'] ) : ?>
				<a class="s5sc-line__img" href="<?php echo esc_url( $line['url'] ); ?>" tabindex="-1" aria-hidden="true"><?php self::image( $line['image'], '80px' ); ?></a>
			<?php else : ?>
				<span class="s5sc-line__img" aria-hidden="true"><?php self::image( $line['image'], '80px' ); ?></span>
			<?php endif; ?>
			<div class="s5sc-line__info">
				<h3 class="s5sc-line__title">
					<?php if ( '' !== $line['url'] ) : ?>
						<a href="<?php echo esc_url( $line['url'] ); ?>"><?php echo esc_html( $line['title'] ); ?></a>
					<?php else : ?>
						<?php echo esc_html( $line['title'] ); ?>
					<?php endif; ?>
				</h3>
				<?php if ( $line['meta'] ) : ?>
					<p class="s5sc-line__meta"><?php echo esc_html( implode( ' · ', $line['meta'] ) ); ?></p>
				<?php endif; ?>
				<div class="s5sc-line__row">
					<?php if ( $line['single'] ) : ?>
						<button type="button" class="s5sc-line__remove" data-s5sc-set="0" aria-label="<?php echo esc_attr( $remove ); ?>"><?php self::icon( 'delete' ); ?></button>
						<span class="s5sc-line__one"><?php echo esc_html( Super5_Side_Cart_Settings::text( 'one_pc' ) ); ?></span>
					<?php else : ?>
						<div class="s5sc-qty">
							<?php if ( $line['qty'] > 1 ) : ?>
								<button type="button" class="s5sc-qty__btn" data-s5sc-set="<?php echo esc_attr( (string) ( $line['qty'] - 1 ) ); ?>" aria-label="<?php echo esc_attr( Super5_Side_Cart_Settings::text( 'less' ) ); ?>"><?php self::icon( 'remove' ); ?></button>
							<?php else : ?>
								<button type="button" class="s5sc-qty__btn is-remove" data-s5sc-set="0" aria-label="<?php echo esc_attr( $remove ); ?>"><?php self::icon( 'delete' ); ?></button>
							<?php endif; ?>
							<input class="s5sc-qty__input" type="number" value="<?php echo esc_attr( (string) $line['qty'] ); ?>" min="0"<?php echo $line['max'] > 0 ? ' max="' . esc_attr( (string) $line['max'] ) . '"' : ''; ?> step="1" inputmode="numeric" data-s5sc-qty aria-label="<?php echo esc_attr( Super5_Side_Cart_Settings::format( 'qty', $line['title'] ) ); ?>">
							<button type="button" class="s5sc-qty__btn" data-s5sc-set="<?php echo esc_attr( (string) ( $line['qty'] + 1 ) ); ?>"<?php echo $line['max'] > 0 && $line['qty'] >= $line['max'] ? ' disabled' : ''; ?> aria-label="<?php echo esc_attr( Super5_Side_Cart_Settings::text( 'more' ) ); ?>"><?php self::icon( 'add' ); ?></button>
						</div>
					<?php endif; ?>
					<div class="s5sc-line__total"><?php echo wp_kses_post( $line['subtotal'] ); ?></div>
				</div>
			</div>
		</li>
		<?php
	}

	/**
	 * A product image, or nothing.
	 *
	 * @param int    $id    Attachment ID.
	 * @param string $sizes Value of the sizes attribute.
	 */
	private static function image( int $id, string $sizes ): void {
		if ( ! $id ) {
			return;
		}
		echo wp_get_attachment_image(
			$id,
			'woocommerce_thumbnail',
			false,
			array(
				'alt'     => '',
				'loading' => 'lazy',
				'sizes'   => $sizes,
			)
		);
	}

	/**
	 * The suggestions rail.
	 */
	private static function suggestions(): void {
		$products = Super5_Side_Cart_Cart::suggestions();
		if ( ! $products ) {
			return;
		}
		?>
		<section class="s5sc__suggest" aria-labelledby="super5-side-cart-suggest">
			<h3 class="s5sc__subtitle" id="super5-side-cart-suggest"><?php echo esc_html( Super5_Side_Cart_Settings::text( 'suggest' ) ); ?></h3>
			<ul class="s5sc__rail">
				<?php foreach ( $products as $product ) : ?>
					<li class="s5sc-sug">
						<a class="s5sc-sug__img" href="<?php echo esc_url( $product->get_permalink() ); ?>" tabindex="-1" aria-hidden="true"><?php self::image( (int) $product->get_image_id(), '148px' ); ?></a>
						<a class="s5sc-sug__title" href="<?php echo esc_url( $product->get_permalink() ); ?>"><?php echo esc_html( $product->get_name() ); ?></a>
						<span class="s5sc-sug__price"><?php echo wp_kses_post( $product->get_price_html() ); ?></span>
						<?php if ( $product->is_type( 'simple' ) ) : ?>
							<a class="s5sc__btn s5sc__btn--ghost" href="<?php echo esc_url( $product->add_to_cart_url() ); ?>" rel="nofollow" data-s5sc-add="<?php echo esc_attr( (string) $product->get_id() ); ?>"><?php self::icon( 'add' ); ?><?php echo esc_html( Super5_Side_Cart_Settings::text( 'add' ) ); ?></a>
						<?php else : ?>
							<a class="s5sc__btn s5sc__btn--ghost" href="<?php echo esc_url( $product->get_permalink() ); ?>"><?php echo esc_html( Super5_Side_Cart_Settings::text( 'choose' ) ); ?></a>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
		<?php
	}

	/**
	 * Footer: discount, total, checkout button, note, payment badges and the optional credit.
	 *
	 * @param WC_Cart              $cart     The cart.
	 * @param array<string, mixed> $settings Settings.
	 */
	private static function foot( WC_Cart $cart, array $settings ): void {
		$discount = (float) $cart->get_discount_total();
		$payments = ! empty( $settings['payments'] ) ? Super5_Side_Cart_Cart::payments() : array();
		$note     = Super5_Side_Cart_Settings::text( 'note' );
		?>
		<div class="s5sc__foot">
			<?php if ( $discount > 0 ) : ?>
				<div class="s5sc__row is-discount">
					<span><?php echo esc_html( Super5_Side_Cart_Settings::text( 'discount' ) ); ?></span>
					<span>−<?php echo wp_kses_post( wc_price( $discount ) ); ?></span>
				</div>
			<?php endif; ?>
			<div class="s5sc__total">
				<span><?php echo esc_html( Super5_Side_Cart_Settings::text( 'total' ) ); ?></span>
				<strong><?php echo wp_kses_post( $cart->get_cart_total() ); ?></strong>
			</div>
			<a class="s5sc__btn s5sc__btn--primary s5sc__btn--block s5sc__checkout" href="<?php echo esc_url( wc_get_checkout_url() ); ?>"><?php echo esc_html( Super5_Side_Cart_Settings::text( 'checkout' ) ); ?></a>
			<?php if ( '' !== $note ) : ?>
				<p class="s5sc__note"><?php echo esc_html( $note ); ?></p>
			<?php endif; ?>
			<?php if ( $payments ) : ?>
				<ul class="s5sc__pay" aria-label="<?php echo esc_attr( Super5_Side_Cart_Settings::text( 'pay_label' ) ); ?>">
					<?php foreach ( $payments as $key ) : ?>
						<li class="s5sc-pay--<?php echo esc_attr( $key ); ?>"><?php self::icon( $key ); ?><span><?php echo esc_html( Super5_Side_Cart_Settings::text( $key ) ); ?></span></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<?php if ( ! empty( $settings['show_credit'] ) ) : ?>
				<p class="s5sc__credit"><a href="<?php echo esc_url( self::CREDIT_URL ); ?>" rel="nofollow"><?php esc_html_e( 'Side cart by Super5', 'super5-side-cart' ); ?></a></p>
			<?php endif; ?>
		</div>
		<?php
	}
}
