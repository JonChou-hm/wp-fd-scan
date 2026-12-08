<?php
/**
 * The "track your shipment" page itself: looking the parcel up, and drawing it.
 *
 * Everything in here runs when a buyer is actually on the page - the lookup by order number and
 * e-mail, the stages, the courier's history, the markup and the styles. It is kept apart from
 * TrackingPage, which is what every request reads: that one holds the settings, the page's id and the
 * link to it, and names this class in the shortcode without reading it. A shop's front page, its
 * articles and its products have no business parsing 40 KB of a page nobody is looking at.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\Tracking;

use BulCommerce\Orders\SaleOrder;
use BulCommerce\Orders\SaleOrders;
use BulCommerce\Shipping\CourierProfiles;
use BulCommerce\Shipping\Delivery;
use BulCommerce\Shipping\TrackingStatus;
use BulCommerce\Shipping\WaybillService;
use BulCommerce\Store;

final class TrackingView {

	/** The entry point the shortcode names without reading this file. */
	public static function shortcode( $atts = array() ): string {
		return ( new self() )->render( is_array( $atts ) ? $atts : array() );
	}

	private static function order(): ?SaleOrder {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- a read-only view, authorised by the order key.
		$id   = isset( $_GET['order'] ) ? absint( $_GET['order'] ) : 0;
		$key  = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';
		$shop = isset( $_GET['shop'] ) && Store::FLUENT === sanitize_key( wp_unslash( $_GET['shop'] ) ) ? Store::FLUENT : Store::WOO;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$order = $id ? SaleOrders::find( $id, $shop ) : null;
		if ( ! $order || ! self::viewable( $order ) ) {
			return null;
		}
		if ( '' !== $key && '' !== $order->key() && hash_equals( $order->key(), $key ) ) {
			return $order;
		}
		// No key: only the customer's own order, and only while signed in - which is the WooCommerce
		// account page's own way in. A FluentCart link always carries the key.
		$native = $order->native();
		$user   = get_current_user_id();
		return ( $native instanceof \WC_Order && $user > 0 && (int) $native->get_customer_id() === $user ) ? $order : null;
	}

	/** An order with a parcel to follow — not a binned one, nor the block checkout's abandoned draft. */
	private static function viewable( SaleOrder $order ): bool {
		return ! in_array( $order->status(), array( 'trash', 'checkout-draft', 'auto-draft', 'draft' ), true );
	}

	/**
	 * The order someone has just asked for by its number and the e-mail on it — the way a buyer who no
	 * longer has the link finds their parcel. Both have to match, as they do on WooCommerce's own form,
	 * and a handful of wrong answers from one place stops the asking for a while, so the pair cannot be
	 * guessed at. The answer never says which of the two was wrong.
	 *
	 * @return array{order:?SaleOrder,error:string,number:string,email:string}
	 */
	private static function looked_up(): array {
		// Answered once per request: a theme that renders the content twice (an excerpt, a meta tag)
		// must not count one wrong answer as two.
		static $answer = null;
		if ( null === $answer ) {
			$answer = self::look_up();
		}
		return $answer;
	}

	/** @return array{order:?SaleOrder,error:string,number:string,email:string} */
	private static function look_up(): array {
		$none = array( 'order' => null, 'error' => '', 'number' => '', 'email' => '' );
		if ( ! TrackingPage::lookup_allowed() || ! isset( $_POST['bulcom_track'] ) ) {
			return $none;
		}
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'bulcom-track' ) ) {
			return array_merge( $none, array( 'error' => __( 'The form has expired. Please try again.', 'bulcommerce' ) ) );
		}
		$number = sanitize_text_field( wp_unslash( $_POST['bulcom_order'] ?? '' ) );
		$email  = sanitize_email( wp_unslash( $_POST['bulcom_email'] ?? '' ) );
		$asked  = array( 'number' => $number, 'email' => $email );
		if ( '' === $number || '' === $email ) {
			return array_merge( $none, $asked, array( 'error' => __( 'Please fill in both the order number and the e-mail address.', 'bulcommerce' ) ) );
		}
		if ( self::too_many_tries( $number ) ) {
			return array_merge( $none, $asked, array( 'error' => __( 'Too many attempts. Please try again in a few minutes.', 'bulcommerce' ) ) );
		}
		$order = self::woo_order_of( $number, $email ) ?? self::fluent_order_of( $number, $email );
		if ( ! $order ) {
			self::count_try( $number );
			// One answer for both: which of the two was wrong is not something to tell a stranger.
			return array_merge( $none, $asked, array( 'error' => __( 'We could not find an order with that number and e-mail address.', 'bulcommerce' ) ) );
		}
		return array_merge( $asked, array( 'order' => $order, 'error' => '' ) );
	}

	/**
	 * The WooCommerce order of this number with this e-mail on it, or null.
	 *
	 * Shops that number their orders their own way (a sequential-numbers plugin) already answer
	 * WooCommerce's own order-tracking form through its filter; the same answer serves here.
	 */
	private static function woo_order_of( string $number, string $email ): ?SaleOrder {
		if ( ! function_exists( 'wc_get_order' ) ) {
			return null;
		}
		$wc_id = apply_filters( 'woocommerce_shortcode_order_tracking_order_id', $number );
		$id    = is_numeric( $wc_id ) ? (int) $wc_id : (int) preg_replace( '/\D/', '', $number );
		/**
		 * The order id behind the number the buyer typed. Shops that number their orders their own way
		 * can answer with the id; by default the digits in it are taken as the id.
		 *
		 * @param int    $id
		 * @param string $number
		 */
		$id    = (int) apply_filters( 'bulcommerce_tracking_order_id', $id, $number );
		$order = $id ? wc_get_order( $id ) : null;
		if ( ! $order instanceof \WC_Order ) {
			return null;
		}
		$found = '' !== $order->get_billing_email()
			&& hash_equals( strtolower( trim( $order->get_billing_email() ) ), strtolower( $email ) );
		$sale  = $found ? SaleOrders::of( $order ) : null;
		return $sale && self::viewable( $sale ) ? $sale : null;
	}

	/** The same question of FluentCart, on a shop that has it. */
	private static function fluent_order_of( string $number, string $email ): ?SaleOrder {
		if ( ! Store::has_fluent() || ! class_exists( '\BulCommerce\FluentCart\Tracking' ) ) {
			return null;
		}
		$order = \BulCommerce\FluentCart\Tracking::by_number_and_email( $number, $email );
		return $order && self::viewable( $order ) ? $order : null;
	}

	/**
	 * Short-lived counts of wrong answers: a few from one address (the address the shop's proxy reports,
	 * where it has one — behind a CDN every buyer would otherwise share one count), and more about one
	 * order number from anywhere, so a guesser with many addresses still runs out of tries.
	 *
	 * @return array<string,int> counter key => wrong answers allowed in a quarter of an hour
	 */
	private static function tries_keys( string $number ): array {
		return array(
			'bulcom_track_tries_' . md5( 'ip|' . \BulCommerce\Support\RateLimit::client_ip() ) => 6,
			'bulcom_track_tries_' . md5( 'no|' . mb_strtolower( trim( $number ) ) )         => 20,
		);
	}

	private static function too_many_tries( string $number ): bool {
		foreach ( self::tries_keys( $number ) as $key => $max ) {
			if ( (int) get_transient( $key ) >= $max ) {
				return true;
			}
		}
		return false;
	}

	private static function count_try( string $number ): void {
		foreach ( array_keys( self::tries_keys( $number ) ) as $key ) {
			set_transient( $key, (int) get_transient( $key ) + 1, 15 * MINUTE_IN_SECONDS );
		}
	}

	/* ----------------------------------------------------------------- the page */

	/** @param mixed $atts */
	public function render( $atts = array() ): string {
		if ( ! TrackingPage::enabled() ) {
			return '';
		}
		$asked = self::looked_up();
		$order = $asked['order'] ?? self::order();
		ob_start();
		self::styles();
		echo '<div class="bulcom-trk">';
		if ( ! $order instanceof SaleOrder ) {
			self::ask( (string) $asked['error'], (string) $asked['number'], (string) $asked['email'] );
			echo '</div>';
			return (string) ob_get_clean();
		}
		self::page( $order );
		echo '</div>';
		return (string) ob_get_clean();
	}

	/**
	 * Everything the shop knows about this parcel's journey, oldest first: the order itself, the waybill,
	 * then each thing the courier has said, and finally what is still expected.
	 *
	 * @return array<int,array{state:string,title:string,place:string,at:string,done:bool,now:bool}>
	 */
	public static function events( SaleOrder $order ): array {
		$waybill = Parcel::waybill( $order );
		$out     = array();
		$created = $order->created_at();
		$out[]   = array(
			'state' => 'placed',
			'title' => __( 'Order placed', 'bulcommerce' ),
			'place' => get_bloginfo( 'name' ),
			// In UTC, as the courier lines are: when() reads every stamp the same way and adds the site's offset once.
			'at'    => $created > 0 ? gmdate( 'Y-m-d H:i:s', $created ) : '',
			'done'  => true,
			'now'   => false,
		);
		if ( $waybill ) {
			$profile = CourierProfiles::all()[ $waybill->courier ] ?? null;
			$out[]   = array(
				'state' => 'waybill',
				'title' => __( 'Waybill issued', 'bulcommerce' ),
				/* translators: 1: courier name, 2: waybill number. */
				'place' => $profile ? sprintf( __( '%1$s - waybill no. %2$s', 'bulcommerce' ), $profile->display_name(), $waybill->number ) : $waybill->number,
				'at'    => $waybill->created_at,
				'done'  => true,
				'now'   => false,
			);
			foreach ( Parcel::log( $order ) as $entry ) {
				$state = (string) ( $entry['state'] ?? '' );
				if ( TrackingStatus::PREPARED === $state ) {
					continue; // the waybill line above already says this
				}
				$out[] = array(
					'state' => $state,
					'title' => (string) ( $entry['text'] ?? '' ) ?: WaybillService::state_label( $state ),
					'place' => (string) ( $entry['place'] ?? '' ),
					'at'    => (string) ( $entry['at'] ?? '' ),
					'done'  => true,
					'now'   => false,
				);
			}
		}
		// The last thing that happened is where the parcel is now.
		if ( array() !== $out ) {
			$out[ array_key_last( $out ) ]['now'] = true;
		}
		if ( ! Parcel::delivered( $order ) ) {
			$expected = (string) ( $waybill?->expected_delivery ?? '' );
			$out[]    = array(
				'state' => 'expected',
				'title' => __( 'Delivered', 'bulcommerce' ),
				'place' => Parcel::destination( $order ),
				/* translators: %s: expected delivery date. */
				'at'    => '' !== $expected ? sprintf( __( 'Expected %s', 'bulcommerce' ), wp_date( 'j M', (int) strtotime( $expected ) ) ) : '',
				'done'  => false,
				'now'   => false,
			);
		}
		return $out;
	}

	/** The three stages the schematic lights: at the shop, with the courier, at the destination. */
	public static function stage( SaleOrder $order ): int {
		$state = Parcel::state( $order );
		if ( TrackingStatus::DELIVERED === $state ) {
			return 2;
		}
		if ( in_array( $state, array( TrackingStatus::IN_TRANSIT, TrackingStatus::WAITING, TrackingStatus::RETURNING, TrackingStatus::RETURNED, TrackingStatus::PROBLEM ), true ) ) {
			return 1;
		}
		// A waybill alone (prepared, or nothing said yet) is a parcel still at the shop, as the headline says.
		return 0;
	}

	/** Whether the shop is still asking the courier about this parcel (the "Following" badge). */
	public static function following( SaleOrder $order ): bool {
		$waybill = Parcel::waybill( $order );
		if ( null === $waybill ) {
			return false;
		}
		// The WooCommerce side marks an order it is still asking the courier about. FluentCart is asked
		// by FluentCart itself, and it stops when the parcel is somewhere final.
		if ( Store::FLUENT === $order->shop() ) {
			$state = Parcel::state( $order );
			return '' === $state || ! in_array( $state, array( TrackingStatus::DELIVERED, TrackingStatus::RETURNED, TrackingStatus::CANCELLED ), true );
		}
		return ! $waybill->status?->is_final() && 'yes' === $order->get_meta( WaybillService::OPEN_META );
	}

	/** Where the parcel is going, in one line. */
	public static function destination_line( SaleOrder $order ): string {
		return Parcel::destination( $order );
	}

	/**
	 * Where "my orders" goes.
	 *
	 * The shop the order belongs to answers it, because the other shop's account page is a place this
	 * order is not in. Asked without an order - on the form itself - it is the shop's own account page
	 * where there is one.
	 */
	private static function account_url( ?SaleOrder $order = null ): string {
		if ( $order ) {
			return $order->account_url();
		}
		return function_exists( 'wc_get_page_permalink' ) ? (string) wc_get_page_permalink( 'myaccount' ) : '';
	}

	/** The skin, following the supplied tracking design. Printed once, with the page. */
	private static function styles(): void {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;
		?>
		<style>
		.bulcom-trk{--co:#0b4fd4;--green:#1ea672;--green-soft:#e7f6ef;--amber:#e08a00;--ink:#16182a;--ink-2:#3b4055;
			--muted:#6b7180;--muted-2:#9aa0ae;--line:#e9ebf1;--line-2:#eef0f4;--soft:#f4f5f8;--thumb:#f1f2f6;--link:#1766db;
			max-width:1180px;margin:0 auto;color:var(--ink);line-height:1.45;-webkit-font-smoothing:antialiased}
		.bulcom-trk *,.bulcom-trk *::before,.bulcom-trk *::after{box-sizing:border-box}
		.bulcom-trk svg{display:block}
		.bulcom-trk a{color:var(--link);text-decoration:none}
		.bulcom-trk a:hover{color:var(--co)}
		/* Nothing to follow yet: one card, asked for plainly, with somewhere to go if this is not it. */
		.bulcom-trk__ask{padding:40px 0 48px;display:grid;justify-items:center;gap:18px}
		.bulcom-trk__askcard{width:100%;max-width:470px;border:1px solid var(--line);border-radius:20px;padding:36px 32px 32px;background:#fff;text-align:center;box-shadow:0 1px 2px rgba(16,24,40,.04),0 12px 32px -18px rgba(16,24,40,.18)}
		.bulcom-trk__askcard .ic{width:62px;height:62px;margin:0 auto 18px;border-radius:50%;display:grid;place-items:center;background:#eef3ff;color:var(--co)}
		.bulcom-trk__askcard h1{font-size:22px;font-weight:800;letter-spacing:-.02em;margin:0 0 8px;color:var(--ink)}
		.bulcom-trk__askcard .lead{font-size:14px;color:var(--muted);margin:0}
		.bulcom-trk__find{display:grid;gap:14px;margin-top:24px;text-align:left}
		.bulcom-trk__find label{display:grid;gap:6px;font-size:12.5px;font-weight:700;color:var(--ink-2)}
		.bulcom-trk__find input{width:100%;height:46px;padding:0 14px;border:1px solid var(--line);border-radius:11px;background:#fff;font:inherit;font-size:15px;color:var(--ink)}
		.bulcom-trk__find input::placeholder{color:var(--muted-2)}
		.bulcom-trk__find input:focus{outline:0;border-color:var(--co);box-shadow:0 0 0 3px rgba(11,79,212,.12)}
		.bulcom-trk__find button{display:flex;align-items:center;justify-content:center;gap:8px;height:48px;margin-top:4px;padding:0 20px;border:0;border-radius:11px;background:var(--co);color:#fff;font:inherit;font-size:15px;font-weight:700}
		.bulcom-trk__find button:hover{filter:brightness(.93)}
		.bulcom-trk__find .hint{margin:2px 0 0;font-size:12px;line-height:1.5;color:var(--muted-2);text-align:center}
		.bulcom-trk__err{display:flex;align-items:center;gap:8px;margin:0;padding:12px 14px;border-radius:11px;background:#fdf4f4;border:1px solid #f6d9da;color:#b42318;font-size:13px;font-weight:600;text-align:left}
		.bulcom-trk__err svg{flex:none}
		.bulcom-trk__under{margin:0;font-size:13px;color:var(--muted);display:flex;gap:10px;flex-wrap:wrap;justify-content:center}
		.bulcom-trk__under a{font-weight:600}
		@media(max-width:560px){.bulcom-trk__askcard{padding:28px 20px 24px;border-radius:16px}}
		.bulcom-trk__crumb{font-size:13.5px;color:var(--muted);padding:4px 0;display:flex;gap:8px;flex-wrap:wrap}
		.bulcom-trk__crumb a{color:var(--muted)}
		.bulcom-trk__crumb b{color:var(--ink);font-weight:600}
		.bulcom-trk__head{display:flex;align-items:flex-end;justify-content:space-between;gap:20px;margin:10px 0 24px;flex-wrap:wrap}
		.bulcom-trk__head h1{font-size:28px;font-weight:800;letter-spacing:-.02em;margin:0 0 6px;color:var(--ink)}
		.bulcom-trk__head .meta{font-size:14px;color:var(--muted)}
		.bulcom-trk__head .meta b{color:var(--ink-2);font-weight:700}
		.bulcom-trk__copy{display:inline-flex;align-items:center;gap:6px;border:1px solid var(--line);background:#fff;border-radius:8px;padding:8px 12px;font:inherit;font-size:13px;font-weight:600;color:var(--ink-2);cursor:pointer}
		.bulcom-trk__copy:hover{border-color:#cdd4e2}
		/* status banner */
		.bulcom-trk__banner{display:flex;align-items:center;gap:16px;border-radius:16px;padding:18px 22px;margin-bottom:22px;background:var(--green-soft);border:1px solid #c9ead9}
		.bulcom-trk__banner .ic{width:46px;height:46px;border-radius:50%;background:var(--green);color:#fff;display:grid;place-items:center;flex:none}
		.bulcom-trk__banner .m{flex:1;min-width:0;display:grid}
		.bulcom-trk__banner .t{font-size:17px;font-weight:800;color:#0f5137}
		.bulcom-trk__banner .s{font-size:13.5px;color:#2c6d53}
		.bulcom-trk__banner.is-go{background:#eef3ff;border-color:#cfdcfb}
		.bulcom-trk__banner.is-go .ic{background:var(--co)}
		.bulcom-trk__banner.is-go .t{color:#123a86}
		.bulcom-trk__banner.is-go .s{color:#3b5a9a}
		.bulcom-trk__banner.is-warn{background:#fff6e9;border-color:#f3dcb6}
		.bulcom-trk__banner.is-warn .ic{background:var(--amber)}
		.bulcom-trk__banner.is-warn .t{color:#7a4a00}
		.bulcom-trk__banner.is-warn .s{color:#8a6420}
		.bulcom-trk__live{display:inline-flex;align-items:center;gap:7px;background:#fff;border-radius:999px;padding:7px 13px;font-size:12.5px;font-weight:800;color:var(--green);border:1px solid #c9ead9;flex:none}
		.bulcom-trk__banner.is-go .bulcom-trk__live{color:var(--co);border-color:#cfdcfb}
		.bulcom-trk__live .pulse{position:relative;width:9px;height:9px}
		.bulcom-trk__live .pulse i{position:absolute;inset:0;border-radius:50%;background:currentColor}
		.bulcom-trk__live .pulse i:first-child{animation:bulcom-trk-ping 1.6s cubic-bezier(0,0,.2,1) infinite;opacity:.55}
		@keyframes bulcom-trk-ping{75%,100%{transform:scale(2.4);opacity:0}}
		@media(prefers-reduced-motion:reduce){.bulcom-trk__live .pulse i:first-child{animation:none}}
		.bulcom-trk__cols{display:grid;grid-template-columns:minmax(0,1fr) 380px;gap:26px;align-items:start}
		/* the journey, as far as the couriers tell it: three stages, not a map */
		.bulcom-trk__route{position:relative;border:1px solid var(--line);border-radius:18px;padding:34px 28px 28px;display:grid;grid-template-columns:repeat(3,1fr);gap:16px;background:linear-gradient(0deg,rgba(11,79,212,.03),rgba(11,79,212,.03)),#fbfcfe}
		.bulcom-trk__line{position:absolute;left:16%;right:16%;top:56px;height:4px;background:var(--line);border-radius:4px}
		.bulcom-trk__line i{display:block;height:4px;border-radius:4px;background:var(--co);transition:width .4s}
		.bulcom-trk__route .st{text-align:center;position:relative;display:grid;justify-items:center;gap:4px}
		.bulcom-trk__route .dot{width:44px;height:44px;border-radius:50%;display:grid;place-items:center;background:#fff;border:2px solid var(--line);color:var(--muted-2);position:relative;z-index:1}
		.bulcom-trk__route .st.is-done .dot{background:var(--co);border-color:var(--co);color:#fff}
		.bulcom-trk__route .st.is-now .dot{border-color:var(--co);color:var(--co);box-shadow:0 0 0 5px rgba(11,79,212,.12)}
		.bulcom-trk__route .st .t{font-size:13.5px;font-weight:700;margin-top:6px}
		.bulcom-trk__route .st .s{font-size:12px;color:var(--muted)}
		.bulcom-trk__route .st.is-pending .t{color:var(--muted-2)}
		.bulcom-trk__eta{grid-column:1/-1;justify-self:center;margin-top:10px;display:flex;align-items:baseline;gap:8px;background:#fff;border:1px solid var(--line);border-radius:12px;padding:10px 14px}
		.bulcom-trk__eta .k{font-size:11.5px;color:var(--muted);font-weight:600}
		.bulcom-trk__eta .v{font-size:15px;font-weight:800}
		.bulcom-trk__card{border:1px solid var(--line);border-radius:16px;padding:20px;margin-top:22px}
		.bulcom-trk__courier{display:flex;align-items:center;gap:14px}
		.bulcom-trk__courier .av{width:48px;height:48px;border-radius:50%;background:var(--soft);display:grid;place-items:center;color:var(--ink-2);font-weight:800;font-size:15px;flex:none;text-transform:uppercase}
		.bulcom-trk__courier .m{flex:1;min-width:0;display:grid}
		.bulcom-trk__courier .n{font-size:15px;font-weight:700}
		.bulcom-trk__courier .r{font-size:12.5px;color:var(--muted)}
		.bulcom-trk__btn{border:1px solid var(--line);border-radius:999px;padding:9px 16px;font-size:13px;font-weight:700;color:var(--ink);background:#fff;white-space:nowrap}
		.bulcom-trk__btn:hover{border-color:#cdd4e2;color:var(--ink)}
		/* right column */
		.bulcom-trk__panel{border:1px solid var(--line);border-radius:16px;padding:22px}
		.bulcom-trk__panel+.bulcom-trk__panel{margin-top:22px}
		.bulcom-trk__panel h2{font-size:15px;font-weight:800;margin:0 0 18px;color:var(--ink)}
		.bulcom-trk__time{position:relative;padding-left:8px}
		.bulcom-trk__time .ev{position:relative;padding:0 0 22px 30px;display:grid}
		.bulcom-trk__time .ev:last-child{padding-bottom:0}
		.bulcom-trk__time .ev::before{content:"";position:absolute;left:7px;top:18px;bottom:-4px;width:2px;background:var(--line)}
		.bulcom-trk__time .ev:last-child::before{display:none}
		.bulcom-trk__time .mk{position:absolute;left:0;top:2px;width:16px;height:16px;border-radius:50%;background:#fff;border:2px solid var(--line)}
		.bulcom-trk__time .ev.is-done .mk{background:var(--green);border-color:var(--green)}
		.bulcom-trk__time .ev.is-now .mk{border-color:var(--co);background:var(--co);box-shadow:0 0 0 4px rgba(11,79,212,.15)}
		.bulcom-trk__time .t{font-size:14px;font-weight:700;color:var(--ink)}
		.bulcom-trk__time .ev.is-now .t{color:var(--co)}
		.bulcom-trk__time .ev.is-pending .t{color:var(--muted-2);font-weight:600}
		.bulcom-trk__time .loc{font-size:12.5px;color:var(--muted);margin-top:1px}
		.bulcom-trk__time .time{font-size:12px;color:var(--muted-2);margin-top:3px}
		.bulcom-trk__panel .row{display:flex;justify-content:space-between;gap:14px;font-size:13.5px;padding:7px 0;border-bottom:1px solid var(--line-2)}
		.bulcom-trk__panel .row:last-child{border-bottom:0}
		.bulcom-trk__panel .row .k{color:var(--muted)}
		.bulcom-trk__panel .row .v{font-weight:600;color:var(--ink-2);text-align:right}
		.bulcom-trk__panel .it{display:flex;align-items:center;gap:12px;padding:10px 0;border-top:1px solid var(--line-2)}
		.bulcom-trk__panel .it:first-of-type{border-top:0}
		.bulcom-trk__panel .th{width:44px;height:44px;border-radius:9px;background:var(--thumb);display:grid;place-items:center;color:var(--muted-2);flex:none;position:relative}
		.bulcom-trk__panel .th img{width:44px;height:44px;border-radius:9px;object-fit:cover;display:block}
		.bulcom-trk__panel .th .q{position:absolute;right:-5px;top:-5px;min-width:17px;height:17px;padding:0 4px;border-radius:999px;background:var(--ink);color:#fff;font-size:10px;font-weight:700;display:grid;place-items:center}
		.bulcom-trk__panel .nm{font-size:13px;font-weight:600;color:var(--ink-2)}
		@media(max-width:920px){
			.bulcom-trk__cols{grid-template-columns:minmax(0,1fr)}
			.bulcom-trk__route{padding:28px 18px 22px}
			.bulcom-trk__line{left:18%;right:18%}
			.bulcom-trk__head h1{font-size:22px}
		}
		@media(max-width:560px){
			/* The courier's name must not be squeezed into a column of single letters by the button. */
			.bulcom-trk__courier{flex-wrap:wrap}
			.bulcom-trk__courier .m{flex:1 1 150px}
			.bulcom-trk__courier .r{word-break:break-word}
			.bulcom-trk__btn{flex:1 0 100%;text-align:center}
			.bulcom-trk__route{grid-template-columns:1fr;gap:18px}
			.bulcom-trk__line{display:none}
			.bulcom-trk__route .st{grid-template-columns:44px minmax(0,1fr);justify-items:start;text-align:left;align-items:center;column-gap:12px}
			.bulcom-trk__route .st .t{grid-column:2;margin:0}
			.bulcom-trk__route .st .s{grid-column:2}
			.bulcom-trk__route .dot{grid-row:1/3}
			/* The courier's own words get the width; the "following" pill takes the line below. */
			.bulcom-trk__banner{flex-wrap:wrap;gap:12px}
			.bulcom-trk__banner .m{flex:1 1 calc(100% - 58px)}
			.bulcom-trk__live{margin-left:58px}
		}
		</style>
		<?php
	}

	/** Nothing to follow yet: say how to get here, and — when the shop allows it — ask for the order. */
	private static function ask( string $error, string $number, string $email ): void {
		$mail = sanitize_email( (string) get_option( 'woocommerce_email_from_address', get_option( 'admin_email' ) ) );
		?>
		<div class="bulcom-trk__ask">
			<div class="bulcom-trk__askcard">
				<span class="ic">
					<?php echo \BulCommerce\Admin\Icon::svg( 'box', 30 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?>
				</span>
				<h1><?php esc_html_e( 'Track your shipment', 'bulcommerce' ); ?></h1>
				<p class="lead">
					<?php
					echo esc_html(
						TrackingPage::lookup_allowed()
							? __( 'Enter the order number and the e-mail you ordered with, and we will show you where the parcel has got to.', 'bulcommerce' )
							: __( 'Open this page from the link in your order confirmation, or from your account, so we know which parcel to follow.', 'bulcommerce' )
					);
					?>
				</p>

				<?php if ( TrackingPage::lookup_allowed() ) : ?>
					<form class="bulcom-trk__find" method="post">
						<?php wp_nonce_field( 'bulcom-track' ); ?>
						<input type="hidden" name="bulcom_track" value="1">
						<?php if ( '' !== $error ) : ?>
							<p class="bulcom-trk__err" role="alert">
								<?php echo \BulCommerce\Admin\Icon::svg( 'info', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?>
								<?php echo esc_html( $error ); ?>
							</p>
						<?php endif; ?>
						<label>
							<span><?php esc_html_e( 'Order number', 'bulcommerce' ); ?></span>
							<input type="text" name="bulcom_order" value="<?php echo esc_attr( $number ); ?>" inputmode="numeric" autocomplete="off" required placeholder="<?php echo esc_attr__( 'e.g. 12345', 'bulcommerce' ); ?>">
						</label>
						<label>
							<span><?php esc_html_e( 'E-mail from the order', 'bulcommerce' ); ?></span>
							<input type="email" name="bulcom_email" value="<?php echo esc_attr( $email ); ?>" autocomplete="email" required placeholder="<?php echo esc_attr__( 'you@example.com', 'bulcommerce' ); ?>">
						</label>
						<button type="submit">
							<?php echo \BulCommerce\Admin\Icon::svg( 'search', 17 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?>
							<?php esc_html_e( 'Find my parcel', 'bulcommerce' ); ?>
						</button>
						<p class="hint"><?php esc_html_e( 'The number is in your order confirmation - the line that begins "Order #".', 'bulcommerce' ); ?></p>
					</form>
				<?php endif; ?>
			</div>

			<p class="bulcom-trk__under">
				<?php if ( '' !== self::account_url() ) : ?>
					<a href="<?php echo esc_url( self::account_url() ); ?>"><?php esc_html_e( 'See your orders', 'bulcommerce' ); ?></a>
				<?php endif; ?>
				<?php if ( '' !== $mail ) : ?>
					<span>&middot;</span>
					<a href="mailto:<?php echo esc_attr( $mail ); ?>"><?php esc_html_e( 'Write to us', 'bulcommerce' ); ?></a>
				<?php endif; ?>
			</p>
		</div>
		<?php
	}

	/* ----------------------------------------------------------------- markup */

	private static function page( SaleOrder $order ): void {
		$waybill = Parcel::waybill( $order );
		$profile = $waybill ? ( CourierProfiles::all()[ $waybill->courier ] ?? null ) : null;
		$head    = self::headline( $order );
		$stage   = self::stage( $order );
		$events  = self::events( $order );
		$track   = $waybill && $profile ? $profile->tracking_url( $waybill->number ) : '';
		$expected = (string) ( $waybill?->expected_delivery ?? '' );
		$stages  = array(
			array( __( 'At the shop', 'bulcommerce' ), get_bloginfo( 'name' ) ),
			array( __( 'With the courier', 'bulcommerce' ), $profile ? $profile->display_name() : __( 'Courier', 'bulcommerce' ) ),
			array( __( 'At its destination', 'bulcommerce' ), self::destination_line( $order ) ),
		);
		?>
		<div class="bulcom-trk__crumb">
			<?php if ( '' !== self::account_url( $order ) ) : ?>
				<a href="<?php echo esc_url( self::account_url( $order ) ); ?>"><?php esc_html_e( 'My orders', 'bulcommerce' ); ?></a>
				<span>/</span>
			<?php endif; ?><span>#<?php echo esc_html( $order->get_order_number() ); ?></span>
			<span>/</span><b><?php esc_html_e( 'Track shipment', 'bulcommerce' ); ?></b>
		</div>

		<div class="bulcom-trk__head">
			<div>
				<h1><?php esc_html_e( 'Track your shipment', 'bulcommerce' ); ?></h1>
				<div class="meta">
					<?php esc_html_e( 'Order', 'bulcommerce' ); ?> <b>#<?php echo esc_html( $order->get_order_number() ); ?></b>
					<?php if ( $profile ) : ?>
						&middot; <?php esc_html_e( 'Courier', 'bulcommerce' ); ?> <b><?php echo esc_html( $profile->display_name() ); ?></b>
					<?php endif; ?>
					<?php if ( $waybill ) : ?>
						&middot; <?php esc_html_e( 'Waybill', 'bulcommerce' ); ?> <b data-trk-number><?php echo esc_html( $waybill->number ); ?></b>
					<?php endif; ?>
				</div>
			</div>
			<?php if ( $waybill ) : ?>
				<button type="button" class="bulcom-trk__copy" data-trk-copy="<?php echo esc_attr( $waybill->number ); ?>" data-trk-done="<?php echo esc_attr__( 'Copied', 'bulcommerce' ); ?>">
					<?php echo \BulCommerce\Admin\Icon::svg( 'copy', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?>
					<?php esc_html_e( 'Copy the waybill number', 'bulcommerce' ); ?>
				</button>
			<?php endif; ?>
		</div>

		<div class="bulcom-trk__banner is-<?php echo esc_attr( $head['tone'] ); ?>">
			<span class="ic">
				<?php if ( 'ok' === $head['tone'] ) : ?>
					<?php echo \BulCommerce\Admin\Icon::svg( 'check', 24 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?>
				<?php elseif ( 'warn' === $head['tone'] ) : ?>
					<?php echo \BulCommerce\Admin\Icon::svg( 'info', 24 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?>
				<?php else : ?>
					<?php echo \BulCommerce\Admin\Icon::svg( 'truck', 24 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?>
				<?php endif; ?>
			</span>
			<span class="m">
				<span class="t"><?php echo esc_html( $head['title'] ); ?></span>
				<span class="s"><?php echo esc_html( $head['note'] ); ?></span>
			</span>
			<?php if ( self::following( $order ) ) : ?>
				<span class="bulcom-trk__live"><span class="pulse"><i></i><i></i></span><?php esc_html_e( 'Following', 'bulcommerce' ); ?></span>
			<?php elseif ( $waybill && '' !== (string) ( $waybill->status?->checked_at ?? '' ) ) : ?>
				<span class="bulcom-trk__live" style="color:var(--muted);border-color:var(--line)"><?php echo esc_html( sprintf( /* translators: %s: date and time. */ __( 'Last checked %s', 'bulcommerce' ), self::when( (string) $waybill->status->checked_at ) ) ); ?></span>
			<?php endif; ?>
		</div>

		<div class="bulcom-trk__cols">
			<section>
				<div class="bulcom-trk__route">
					<div class="bulcom-trk__line"><i style="width:<?php echo esc_attr( (string) ( 0 === $stage ? 4 : ( 1 === $stage ? 50 : 100 ) ) ); ?>%"></i></div>
					<?php foreach ( $stages as $i => $one ) : ?>
						<div class="st<?php echo $i < $stage ? ' is-done' : ( $i === $stage ? ' is-now' : '' ); ?>">
							<span class="dot">
								<?php if ( 0 === $i ) : ?>
									<?php echo \BulCommerce\Admin\Icon::svg( 'lock', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?>
								<?php elseif ( 1 === $i ) : ?>
									<?php echo \BulCommerce\Admin\Icon::svg( 'truck', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?>
								<?php else : ?>
									<?php echo \BulCommerce\Admin\Icon::svg( 'map-pin', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?>
								<?php endif; ?>
							</span>
							<span class="t"><?php echo esc_html( $one[0] ); ?></span>
							<span class="s"><?php echo esc_html( $one[1] ); ?></span>
						</div>
					<?php endforeach; ?>
					<?php if ( '' !== $expected && 2 !== $stage ) : ?>
						<div class="bulcom-trk__eta">
							<span class="k"><?php esc_html_e( 'Expected arrival', 'bulcommerce' ); ?></span>
							<span class="v"><?php echo esc_html( wp_date( 'j F', (int) strtotime( $expected ) ) ); ?></span>
						</div>
					<?php endif; ?>
				</div>

				<?php if ( $profile ) : ?>
					<div class="bulcom-trk__card bulcom-trk__courier">
						<span class="av"><?php echo esc_html( mb_substr( $profile->display_name(), 0, 2 ) ); ?></span>
						<span class="m">
							<span class="n"><?php echo esc_html( $profile->display_name() ); ?></span>
							<span class="r">
								<?php if ( $waybill ) : ?>
									<?php esc_html_e( 'Waybill', 'bulcommerce' ); ?> <?php echo esc_html( $waybill->number ); ?>
								<?php endif; ?>
							</span>
						</span>
						<?php if ( '' !== $track ) : ?>
							<a class="bulcom-trk__btn" href="<?php echo esc_url( $track ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'On the courier\'s site', 'bulcommerce' ); ?></a>
						<?php endif; ?>
					</div>
				<?php endif; ?>
			</section>

			<aside>
				<div class="bulcom-trk__panel">
					<h2><?php esc_html_e( 'Shipment progress', 'bulcommerce' ); ?></h2>
					<div class="bulcom-trk__time">
						<?php foreach ( $events as $ev ) : ?>
							<div class="ev<?php echo $ev['now'] ? ' is-now' : ( $ev['done'] ? ' is-done' : ' is-pending' ); ?>">
								<span class="mk"></span>
								<span class="t"><?php echo esc_html( $ev['title'] ); ?></span>
								<?php if ( '' !== $ev['place'] ) : ?>
									<span class="loc"><?php echo esc_html( $ev['place'] ); ?></span>
								<?php endif; ?>
								<?php if ( '' !== $ev['at'] ) : ?>
									<span class="time"><?php echo esc_html( self::when( $ev['at'] ) ); ?></span>
								<?php endif; ?>
							</div>
						<?php endforeach; ?>
					</div>
				</div>

				<div class="bulcom-trk__panel">
					<h2><?php esc_html_e( 'Delivery details', 'bulcommerce' ); ?></h2>
					<div class="row"><span class="k"><?php esc_html_e( 'Recipient', 'bulcommerce' ); ?></span><span class="v"><?php echo esc_html( Parcel::recipient( $order ) ); ?></span></div>
					<div class="row"><span class="k"><?php esc_html_e( 'Going to', 'bulcommerce' ); ?></span><span class="v"><?php echo esc_html( self::destination_line( $order ) ); ?></span></div>
					<div class="row"><span class="k"><?php esc_html_e( 'Method', 'bulcommerce' ); ?></span><span class="v"><?php echo esc_html( Parcel::method( $order ) ?: '-' ); ?></span></div>
					<?php if ( '' !== $expected ) : ?>
						<div class="row"><span class="k"><?php esc_html_e( 'Expected', 'bulcommerce' ); ?></span><span class="v"><?php echo esc_html( wp_date( 'j F Y', (int) strtotime( $expected ) ) ); ?></span></div>
					<?php endif; ?>
				</div>

				<?php $items = $order->items(); ?>
				<?php if ( $items ) : ?>
					<div class="bulcom-trk__panel">
						<h2><?php esc_html_e( 'In this shipment', 'bulcommerce' ); ?></h2>
						<?php foreach ( $items as $item ) : ?>
							<div class="it">
								<span class="th">
									<?php if ( '' !== $item['image'] ) : ?>
										<img src="<?php echo esc_url( $item['image'] ); ?>" alt="" loading="lazy" decoding="async">
									<?php else : ?>
										<?php echo \BulCommerce\Admin\Icon::svg( 'image', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?>
									<?php endif; ?>
									<span class="q"><?php echo esc_html( $item['quantity'] ); ?></span>
								</span>
								<span class="nm"><?php echo esc_html( $item['name'] ); ?></span>
							</div>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
			</aside>
		</div>
		<script>
		( function () {
			function said( b ) {
				var was = b.lastChild.textContent;
				b.lastChild.textContent = ' ' + b.getAttribute( 'data-trk-done' );
				window.setTimeout( function () { b.lastChild.textContent = was; }, 1600 );
			}
			/* Without the clipboard API (a shop on http, an older in-app browser): the old command, then select the number. */
			function legacy( b, text ) {
				var t = document.createElement( 'textarea' ), ok = false;
				t.value = text; t.setAttribute( 'readonly', '' ); t.style.position = 'fixed'; t.style.opacity = '0';
				document.body.appendChild( t ); t.select();
				try { ok = document.execCommand( 'copy' ); } catch ( err ) { ok = false; }
				document.body.removeChild( t );
				if ( ok ) { said( b ); return; }
				var n = document.querySelector( '[data-trk-number]' );
				if ( n && window.getSelection ) {
					var r = document.createRange(); r.selectNodeContents( n );
					var s = window.getSelection(); s.removeAllRanges(); s.addRange( r );
				}
			}
			document.addEventListener( 'click', function ( e ) {
				var b = e.target.closest ? e.target.closest( '[data-trk-copy]' ) : null;
				if ( ! b ) { return; }
				var text = b.getAttribute( 'data-trk-copy' );
				if ( navigator.clipboard && window.isSecureContext ) {
					navigator.clipboard.writeText( text ).then( function () { said( b ); } ).catch( function () { legacy( b, text ); } );
				} else {
					legacy( b, text );
				}
			} );
		}() );
		</script>
		<?php
	}

	/** A date the buyer reads, from whatever the courier gave us. */
	private static function when( string $value ): string {
		$stamp = strtotime( $value );
		return $stamp ? wp_date( 'j M, H:i', $stamp ) : $value;
	}

	/** The headline: what is happening to the parcel right now, as the buyer would say it. */
	public static function headline( SaleOrder $order ): array {
		$waybill = Parcel::waybill( $order );
		$status  = $waybill?->status;
		$state   = Parcel::state( $order );
		$map     = array(
			TrackingStatus::DELIVERED  => array( __( 'Delivered', 'bulcommerce' ), __( 'The parcel has reached its destination.', 'bulcommerce' ), 'ok' ),
			TrackingStatus::IN_TRANSIT => array( __( 'On its way', 'bulcommerce' ), __( 'The parcel is travelling with the courier.', 'bulcommerce' ), 'go' ),
			TrackingStatus::WAITING    => array( __( 'Waiting for you', 'bulcommerce' ), __( 'The parcel has arrived and is waiting to be collected.', 'bulcommerce' ), 'ok' ),
			TrackingStatus::RETURNING  => array( __( 'On its way back', 'bulcommerce' ), __( 'The parcel is being returned to the shop.', 'bulcommerce' ), 'warn' ),
			TrackingStatus::RETURNED   => array( __( 'Returned', 'bulcommerce' ), __( 'The parcel is back with the shop.', 'bulcommerce' ), 'warn' ),
			TrackingStatus::PROBLEM    => array( __( 'There is a problem', 'bulcommerce' ), __( 'The courier reports a problem with this parcel. Please get in touch with us.', 'bulcommerce' ), 'warn' ),
			TrackingStatus::PREPARED   => array( __( 'Ready for the courier', 'bulcommerce' ), __( 'The waybill is issued; the courier collects the parcel next.', 'bulcommerce' ), 'go' ),
		);
		$fallback = $waybill
			? array( __( 'With the courier', 'bulcommerce' ), __( 'We are waiting for the courier\'s next report.', 'bulcommerce' ), 'go' )
			: array( __( 'Being prepared', 'bulcommerce' ), __( 'The order is being got ready for the courier.', 'bulcommerce' ), 'go' );
		$chosen = $map[ $state ] ?? $fallback;
		return array(
			'title' => $chosen[0],
			'note'  => '' !== (string) $status?->courier_text && isset( $map[ $state ] ) ? (string) $status->courier_text : $chosen[1],
			'tone'  => $chosen[2],
		);
	}
}
