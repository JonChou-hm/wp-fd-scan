<?php
/**
 * The "Pro" tab: what Product Boxes Pro adds, with plain links to the checkout. Pro itself is a separate
 * download from Freemius; this plugin does not connect to Freemius.
 *
 * @package Showroom
 */

defined( 'ABSPATH' ) || exit;

class Devenzi_Showroom_Upgrade {

	const CHECKOUT = 'https://checkout.freemius.com/plugin/44833/plan/79010/';

	/** What Pro adds: [ icon, title, text ]. */
	private static function features() {
		return array(
			array( 'cards', __( 'Carousel', 'devenzi-product-boxes' ), __( 'Products to swipe through, with arrows, dots and autoplay that pauses for the reader.', 'devenzi-product-boxes' ) ),
			array( 'podium', __( 'Podium', 'devenzi-product-boxes' ), __( 'Your top three on a winners’ podium, the rest as a compact list below.', 'devenzi-product-boxes' ) ),
			array( 'shop', __( 'Shop with filters', 'devenzi-product-boxes' ), __( 'Your whole library or one category, with search, sorting and filters – readable for search engines.', 'devenzi-product-boxes' ) ),
			array( 'bulb', __( 'Product finder', 'devenzi-product-boxes' ), __( 'A few questions above a comparison lead each visitor to the product that fits, with honest reasons.', 'devenzi-product-boxes' ) ),
			array( 'rss', __( 'Prices from feeds and WooCommerce', 'devenzi-product-boxes' ), __( 'Shop feeds of AWIN, Google Shopping or any CSV, and your own WooCommerce shop, keep prices, stock and links up to date by themselves.', 'devenzi-product-boxes' ) ),
			array( 'chart', __( 'Earnings per page', 'devenzi-product-boxes' ), __( 'Read your Amazon earnings report or connect AWIN, and see which page earns money.', 'devenzi-product-boxes' ) ),
			array( 'pointer', __( 'Amazon store by country', 'devenzi-product-boxes' ), __( 'Visitors from other countries get their own Amazon store, with your partner tag there.', 'devenzi-product-boxes' ) ),
			array( 'link', __( 'Link opportunities', 'devenzi-product-boxes' ), __( 'Finds products your posts mention but do not link yet – linked in one click, with undo.', 'devenzi-product-boxes' ) ),
		);
	}

	/** Prints the tab. */
	public static function render() {
		/** Licence state of Pro: active, paid, trial or none (no Pro). */
		$state = (string) apply_filters( 'devenzi_showroom_pro', 'none' );
		$icon  = static function ( $name ) {
			return wp_kses( Devenzi_Showroom_Admin::icon( $name ), Devenzi_Showroom_Admin::svg_kses() );
		};
		echo '<div class="afs-pro">';
		if ( 'active' === $state ) {
			echo '<section class="afs-pro-hero is-on"><span class="afs-pro-tile">' . $icon( 'check' ) . '</span><div><h2>' . esc_html__( 'Pro is active – thank you!', 'devenzi-product-boxes' ) . '</h2><p>' . esc_html__( 'Everything below is switched on. Your licence and invoices are in your account.', 'devenzi-product-boxes' ) . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- icon passes wp_kses above.
			$account = (string) apply_filters( 'devenzi_showroom_pro_account_url', '' );
			if ( '' !== $account ) {
				echo '<a class="dz-btn" href="' . esc_url( $account ) . '">' . esc_html__( 'Your account', 'devenzi-product-boxes' ) . '</a>';
			}
			echo '</section>';
		} else {
			echo '<section class="afs-pro-hero"><span class="afs-pro-tile">' . $icon( 'zap' ) . '</span><div><h2>' . esc_html__( 'More formats, prices that keep themselves up to date, and what each page earns', 'devenzi-product-boxes' ) . '</h2><p>' . esc_html__( 'Product Boxes Pro adds what affiliate sites need once they grow. The free version stays complete and without limits.', 'devenzi-product-boxes' ) . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- icon passes wp_kses above.
			echo '<div class="afs-pro-cta">';
			echo '<a class="dz-btn dz-btn--primary" href="' . esc_url( self::CHECKOUT . '?trial=free' ) . '" target="_blank" rel="noopener">' . esc_html__( 'Try Pro free for 7 days', 'devenzi-product-boxes' ) . '</a>';
			echo '<a class="dz-btn" href="' . esc_url( self::CHECKOUT ) . '" target="_blank" rel="noopener">' . esc_html__( 'Get Pro', 'devenzi-product-boxes' ) . '</a>';
			echo '<span>' . esc_html__( 'From 49 € a year for one site · no payment details for the trial', 'devenzi-product-boxes' ) . '</span>';
			echo '</div></section>';
		}
		echo '<div class="afs-pro-grid">';
		foreach ( self::features() as $f ) {
			echo '<div class="afs-pro-card"><span class="afs-pro-tile">' . $icon( $f[0] ) . '</span><strong>' . esc_html( $f[1] ) . '</strong><span>' . esc_html( $f[2] ) . '</span></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- icon passes wp_kses above.
		}
		echo '</div>';
		echo '<p class="afs-pro-note">' . esc_html__( 'If Pro ends after a paid licence, your site keeps showing everything as built. After a trial, comparisons in Pro formats show as cards with the same products, and products from feeds keep their last price. Nothing is deleted – with Pro again, everything is back.', 'devenzi-product-boxes' ) . '</p>';
		echo '</div>';
	}
}
