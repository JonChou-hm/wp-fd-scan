<?php
/**
 * "Track your shipment": a page the buyer opens from the order to see where the parcel has got to —
 * the stage it is at, everything the courier has said so far, where it is going and what is in it.
 *
 * The couriers used here report a parcel's state, not its position: there is no vehicle on a map and no
 * driver to call, so the page draws the journey it does know — the shop, the courier, the office or the
 * address — and lights the stage the parcel is at. The history is what the plugin has watched happen,
 * which is why it grows from the moment a shop switches this on.
 *
 * Reached with the order's own key, the way the order-received page is, so a buyer who ordered as a
 * guest can follow their parcel from the link in their e-mail.
 *
 * This file is the part every request reads: whether the function is on, which page carries it, and
 * the link to send a buyer to. The page itself - the lookup, the stages, the markup - is TrackingView,
 * which the shortcode names and which is therefore read only when somebody is on the page.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\Tracking;

use BulCommerce\Orders\SaleOrder;
use BulCommerce\Orders\SaleOrders;
use BulCommerce\Store;

final class TrackingPage {

	public const SHORTCODE = 'bulcommerce_tracking';
	public const OPTION    = 'bulcom_tracking';

	public static function register(): void {
		// The page itself is TrackingView, named rather than built: the shortcode reads that file when
		// somebody is on the page, and not on every other page of the shop.
		add_shortcode( self::SHORTCODE, array( TrackingView::class, 'shortcode' ) );
		// The page shows a buyer's name and address once a tracking link is followed, so it must never be
		// kept by a shared cache. Sent early, on template_redirect, because the shortcode itself renders
		// inside the_content after the headers have gone out. nocache_headers() also sets Cache-Control:
		// no-store, which a reverse proxy or page cache that ignores the query string would otherwise miss.
		add_action( 'template_redirect', array( self::class, 'no_cache_on_page' ) );
		// The page is remembered for an hour; a page saved, trashed or deleted may be it, so look again.
		add_action( 'save_post_page', array( self::class, 'forget_page' ) );
		add_action( 'trashed_post', array( self::class, 'forget_page' ) );
		add_action( 'deleted_post', array( self::class, 'forget_page' ) );
	}

	/** Keep any page holding the tracking shortcode out of shared caches - it can show personal data. */
	public static function no_cache_on_page(): void {
		if ( ! is_singular() ) {
			return;
		}
		$post = get_post();
		if ( $post instanceof \WP_Post && has_shortcode( (string) $post->post_content, self::SHORTCODE ) ) {
			nocache_headers();
		}
	}

	public static function forget_page(): void {
		delete_transient( 'bulcom_tracking_page' );
	}

	public static function enabled(): bool {
		return 'yes' === ( is_array( get_option( self::OPTION ) ) ? ( get_option( self::OPTION )['enabled'] ?? '' ) : '' );
	}

	public static function set_enabled( bool $on ): void {
		$stored = is_array( get_option( self::OPTION ) ) ? get_option( self::OPTION ) : array();
		update_option( self::OPTION, array_merge( $stored, array( 'enabled' => $on ? 'yes' : 'no' ) ) );
	}

	/** Whether a buyer without the link may look an order up by its number and the e-mail on it. */
	public static function lookup_allowed(): bool {
		$stored = is_array( get_option( self::OPTION ) ) ? get_option( self::OPTION ) : array();
		return 'no' !== ( $stored['lookup'] ?? 'yes' );
	}

	public static function set_lookup( bool $on ): void {
		$stored = is_array( get_option( self::OPTION ) ) ? get_option( self::OPTION ) : array();
		update_option( self::OPTION, array_merge( $stored, array( 'lookup' => $on ? 'yes' : 'no' ) ) );
	}

	/** The page holding the shortcode, remembered for an hour. */
	public static function page_id(): int {
		$cached = get_transient( 'bulcom_tracking_page' );
		if ( false !== $cached ) {
			return (int) $cached;
		}
		$found = 0;
		foreach ( get_posts( array( 'post_type' => 'page', 'post_status' => 'publish', 'numberposts' => 50, 'fields' => 'ids', 's' => '[' . self::SHORTCODE ) ) as $id ) {
			if ( has_shortcode( (string) get_post_field( 'post_content', (int) $id ), self::SHORTCODE ) ) {
				$found = (int) $id;
				break;
			}
		}
		set_transient( 'bulcom_tracking_page', $found, HOUR_IN_SECONDS );
		return $found;
	}

	/**
	 * Where to send this order's buyer to follow the parcel, or nowhere when there is no such page.
	 *
	 * The link carries which shop the order is in, because an order id is a shop's own counting and the
	 * same number exists in both. A WooCommerce link says nothing, as it always has: links already
	 * sent out in e-mails go on working.
	 *
	 * @param \WC_Order|SaleOrder $order
	 */
	public static function url( $order ): string {
		$sale = SaleOrders::of( $order );
		$page = self::enabled() ? self::page_id() : 0;
		if ( ! $sale || ! $page ) {
			return '';
		}
		return add_query_arg(
			array_filter(
				array(
					'order' => $sale->get_id(),
					'key'   => $sale->key(),
					'shop'  => Store::FLUENT === $sale->shop() ? Store::FLUENT : '',
				)
			),
			(string) get_permalink( $page )
		);
	}

	/** The order being asked about, if the asker may see it. */
}
