<?php
/**
 * The withdrawal page itself: finding the order, and the buyer's statement.
 *
 * Art. 52a of the Consumer Protection Act asks for a function the buyer can use, and this is the
 * function - the form that looks an order up by its number and e-mail, the review of what is being
 * withdrawn from, the statement itself with the moment that counts, and the confirmation that goes
 * out afterwards. It runs when a buyer is on the page and at no other time.
 *
 * WithdrawalPage, beside it, is the part every request reads: whether the function is on, which page
 * carries it, when the period starts and ends, the line in the footer and the link in the e-mail. It
 * names this class in the shortcode without reading it, so a shop's front page does not parse the
 * form nobody is looking at.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Orders\Withdrawal;

use BulCommerce\Orders\SaleOrder;
use BulCommerce\Orders\SaleOrders;
use BulCommerce\Store;
use BulCommerce\Vat\Money;

final class WithdrawalForm {

	/** The entry point the shortcode names without reading this file. */
	public static function shortcode( $atts = array() ): string {
		return ( new self() )->render( is_array( $atts ) ? $atts : array() );
	}

	/** The page's own address, to send the buyer back to look another order up. */
	private static function self_url(): string {
		$page = WithdrawalPage::page_id();
		return $page ? (string) get_permalink( $page ) : '';
	}

	/** An order with nothing to ask about — binned, or the block checkout's abandoned draft. */
	private static function viewable( SaleOrder $order ): bool {
		return ! in_array( $order->status(), array( 'trash', 'checkout-draft', 'auto-draft', 'draft' ), true );
	}

	private static function linked_order(): ?SaleOrder {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- a link the buyer follows, authorised by the order's own key.
		$id   = isset( $_GET['bulcom_order_id'] ) ? absint( $_GET['bulcom_order_id'] ) : 0;
		$key  = isset( $_GET['bulcom_order_key'] ) ? sanitize_text_field( wp_unslash( $_GET['bulcom_order_key'] ) ) : '';
		$shop = isset( $_GET['bulcom_shop'] ) && Store::FLUENT === sanitize_key( wp_unslash( $_GET['bulcom_shop'] ) ) ? Store::FLUENT : Store::WOO;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( ! $id || '' === $key ) {
			return null;
		}
		$order = SaleOrders::find( $id, $shop );
		if ( ! $order || ! self::viewable( $order ) || '' === $order->key() || ! hash_equals( $order->key(), $key ) ) {
			return null;
		}
		return $order;
	}

	/** @return array{order:?SaleOrder,error:string,number:string,email:string} */
	private static function looked_up(): array {
		// Answered once per request: a theme that renders the content twice must not count one wrong
		// answer as two.
		static $answer = null;
		return $answer ??= self::look_up();
	}

	/** @return array{order:?SaleOrder,error:string,number:string,email:string} */
	private static function look_up(): array {
		$none = array( 'order' => null, 'error' => '', 'number' => '', 'email' => '' );
		if ( ! isset( $_POST['bulcom_withdrawal_find'] ) ) {
			return $none;
		}
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'bulcom-withdrawal-find' ) ) {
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
	 * The same filter BulCommerce's own tracking page (and WooCommerce's) answers through, for shops
	 * that number their orders their own way.
	 */
	private static function woo_order_of( string $number, string $email ): ?SaleOrder {
		if ( ! function_exists( 'wc_get_order' ) ) {
			return null;
		}
		$wc_id = apply_filters( 'woocommerce_shortcode_order_tracking_order_id', $number );
		$id    = is_numeric( $wc_id ) ? (int) $wc_id : (int) preg_replace( '/\D/', '', $number );
		/**
		 * The order id behind the number the buyer typed.
		 *
		 * @param int    $id
		 * @param string $number
		 */
		$id    = (int) apply_filters( 'bulcommerce_withdrawal_order_id', $id, $number );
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

	/** @return array<string,int> counter key => wrong answers allowed in a quarter of an hour */
	private static function tries_keys( string $number ): array {
		return array(
			'bulcom_wd_tries_' . md5( 'ip|' . \BulCommerce\Support\RateLimit::client_ip() ) => 6,
			'bulcom_wd_tries_' . md5( 'no|' . mb_strtolower( trim( $number ) ) )          => 20,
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

	/* ---------------------------------------------------------- confirm (step 2) */

	/** @return array{order:?SaleOrder,error:string,done:bool} */
	private static function confirmed(): array {
		$none = array( 'order' => null, 'error' => '', 'done' => false );
		if ( ! isset( $_POST['bulcom_withdrawal_confirm'] ) ) {
			return $none;
		}
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'bulcom-withdrawal-confirm' ) ) {
			return array_merge( $none, array( 'error' => __( 'The form has expired. Please look your order up again.', 'bulcommerce' ) ) );
		}
		$id    = isset( $_POST['bulcom_order_id'] ) ? absint( $_POST['bulcom_order_id'] ) : 0;
		$key   = isset( $_POST['bulcom_order_key'] ) ? sanitize_text_field( wp_unslash( $_POST['bulcom_order_key'] ) ) : '';
		$shop  = isset( $_POST['bulcom_shop'] ) && Store::FLUENT === sanitize_key( wp_unslash( $_POST['bulcom_shop'] ) ) ? Store::FLUENT : Store::WOO;
		$order = $id ? SaleOrders::find( $id, $shop ) : null;
		// The order key is the order's own long, unguessable secret — the same proof BulCommerce's
		// tracking page and the order-received page trust, so nothing asks for the e-mail a second time.
		if ( ! $order || ! self::viewable( $order ) || '' === $key || '' === $order->key() || ! hash_equals( $order->key(), $key ) ) {
			return array_merge( $none, array( 'error' => __( 'We could not find that order. Please look it up again.', 'bulcommerce' ) ) );
		}
		if ( ! WithdrawalPage::eligible( $order ) ) {
			return array(
				'order' => $order,
				'error' => __( 'This order can no longer be withdrawn from - the period may have ended, or a request was already sent.', 'bulcommerce' ),
				'done'  => false,
			);
		}
		$reason = isset( $_POST['bulcom_reason'] ) ? sanitize_textarea_field( wp_unslash( $_POST['bulcom_reason'] ) ) : '';
		$name   = isset( $_POST['bulcom_name'] ) ? sanitize_text_field( wp_unslash( $_POST['bulcom_name'] ) ) : '';
		// Judged before it is sanitised, on purpose: sanitize_email() answers an empty string for
		// anything that is not an address, so a mistyped one would have looked the same as a field
		// left alone - and the buyer would have been told nothing while the confirmation went quietly
		// to the order's address instead. It is their proof of the day and hour, so it goes where
		// they said (art. 52a (3) 3).
		$typed  = isset( $_POST['bulcom_notify'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['bulcom_notify'] ) ) ) : '';
		$notify = '' !== $typed ? sanitize_email( $typed ) : '';
		if ( '' !== $typed && ! is_email( $notify ) ) {
			return array(
				'order' => $order,
				'error' => __( 'That does not look like an e-mail address. The confirmation of your withdrawal is sent to it, so please check it.', 'bulcommerce' ),
				'done'  => false,
			);
		}
		self::record( $order, $reason, $name, $notify );
		return array( 'order' => $order, 'error' => '', 'done' => true );
	}

	/** Writes the request on the order and tells the buyer and the shop about it. */
	private static function record( SaleOrder $order, string $reason, string $name = '', string $notify = '' ): void {
		$now = current_time( 'mysql', true );
		$order->update_meta_data( WithdrawalPage::META, $now );
		if ( '' !== $reason ) {
			$order->update_meta_data( WithdrawalPage::META_REASON, $reason );
		}
		// Art. 52a (6): the right is exercised in time if the statement was sent before the period
		// ended, so the moment above is the one that counts - not when the shop gets round to reading
		// it. The name and the address the buyer gave are kept beside it as the statement's content.
		if ( '' !== $name ) {
			$order->update_meta_data( WithdrawalPage::META_NAME, $name );
		}
		if ( '' !== $notify ) {
			$order->update_meta_data( WithdrawalPage::META_NOTIFY, $notify );
		}
		$order->save();
		$order->add_order_note(
			'' !== $reason
				? sprintf(
					/* translators: 1: date and time, 2: the reason the buyer gave */
					__( '[BulCommerce] The buyer asked to withdraw from this order (%1$s). Reason given: %2$s', 'bulcommerce' ),
					self::when_mysql( $now ),
					$reason
				)
				: sprintf(
					/* translators: %s: date and time */
					__( '[BulCommerce] The buyer asked to withdraw from this order (%s).', 'bulcommerce' ),
					self::when_mysql( $now )
				)
		);
		self::notify( $order, $reason, $now );
	}

	/** The buyer's confirmation and the shop's notice — each its own plain e-mail, same as the rest of the plugin's own mail. */
	private static function notify( SaleOrder $order, string $reason, string $at = '' ): void {
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		$shop    = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		// Art. 52a (5): the confirmation goes to the address the buyer named for it, falling back to
		// the one the order was placed with. It is sent at once, which is well inside "by the end of
		// the working day", because it is the buyer's proof of the date and hour they withdrew.
		$to = (string) $order->get_meta( WithdrawalPage::META_NOTIFY );
		$to = is_email( $to ) ? $to : (string) ( $order->buyer_address()['email'] ?? '' );
		if ( is_email( $to ) ) {
			wp_mail(
				$to,
				/* translators: %s: shop name */
				sprintf( __( 'We received your withdrawal request - %s', 'bulcommerce' ), $shop ),
				self::customer_email_body( $order, $reason, $at ),
				$headers
			);
		}
		$admin = (string) get_option( 'admin_email', '' );
		if ( is_email( $admin ) ) {
			wp_mail(
				$admin,
				/* translators: %s: order number */
				sprintf( __( 'Withdrawal request for order #%s', 'bulcommerce' ), $order->get_order_number() ),
				self::admin_email_body( $order, $reason ),
				$headers
			);
		}
	}

	private static function customer_email_body( SaleOrder $order, string $reason = '', string $at = '' ): string {
		$html  = '<p>' . sprintf(
			/* translators: %s: order number */
			esc_html__( 'We have received your request to withdraw from order #%s.', 'bulcommerce' ),
			esc_html( $order->get_order_number() )
		) . '</p>';
		// Art. 52a (5) asks this confirmation to carry the content of the statement and the date and
		// hour it was sent: it is what the buyer shows if the shop later says it arrived too late.
		$html .= '<p><strong>' . esc_html__( 'What you sent us', 'bulcommerce' ) . '</strong></p><ul>';
		$name  = (string) $order->get_meta( WithdrawalPage::META_NAME );
		if ( '' !== $name ) {
			/* translators: %s: the buyer's name as they gave it */
			$html .= '<li>' . sprintf( esc_html__( 'Name: %s', 'bulcommerce' ), esc_html( $name ) ) . '</li>';
		}
		/* translators: %s: order number */
		$html .= '<li>' . sprintf( esc_html__( 'Order: #%s', 'bulcommerce' ), esc_html( $order->get_order_number() ) ) . '</li>';
		if ( '' !== $at ) {
			/* translators: %s: the date and hour the withdrawal was sent */
			$html .= '<li>' . sprintf( esc_html__( 'Sent on: %s', 'bulcommerce' ), esc_html( self::when_mysql( $at ) ) ) . '</li>';
		}
		if ( '' !== $reason ) {
			/* translators: %s: the reason the buyer gave, if any */
			$html .= '<li>' . sprintf( esc_html__( 'Reason given: %s', 'bulcommerce' ), esc_html( $reason ) ) . '</li>';
		}
		$html .= '</ul>';
		$html .= '<p>' . esc_html__( 'Keep this message: it is the proof of the day and hour you withdrew, and the withdrawal counts as made then.', 'bulcommerce' ) . '</p>';
		$html .= '<p>' . esc_html__( 'We will get in touch with you about returning the goods and the refund.', 'bulcommerce' ) . '</p>';
		return $html;
	}

	private static function admin_email_body( SaleOrder $order, string $reason ): string {
		$html = '<p>' . sprintf(
			/* translators: 1: order number, 2: buyer name */
			esc_html__( 'A buyer asked to withdraw from order #%1$s (%2$s).', 'bulcommerce' ),
			esc_html( $order->get_order_number() ),
			esc_html( (string) ( $order->buyer_address()['name'] ?? '' ) )
		) . '</p>';
		if ( '' !== $reason ) {
			$html .= '<p>' . sprintf(
				/* translators: %s: the reason the buyer gave */
				esc_html__( 'Reason given: %s', 'bulcommerce' ),
				esc_html( $reason )
			) . '</p>';
		}
		$html .= '<p><a href="' . esc_url( $order->edit_url() ) . '">' . esc_html__( 'Open the order', 'bulcommerce' ) . '</a></p>';
		return $html;
	}

	/* ----------------------------------------------------------------- the page */

	/** @param mixed $atts */
	public function render( $atts = array() ): string {
		if ( ! WithdrawalPage::enabled() ) {
			return '';
		}
		ob_start();
		self::styles();
		echo '<div class="bulcom-wd">';
		$confirm = self::confirmed();
		if ( $confirm['done'] ?? false ) {
			self::done( $confirm['order'] );
		} elseif ( $confirm['order'] instanceof SaleOrder ) {
			// The confirm step was submitted but refused (the window closed, a second request): show
			// the same order again, with the reason why.
			self::review( $confirm['order'], (string) $confirm['error'] );
		} else {
			$asked = self::looked_up();
			$order = $asked['order'] ?? self::linked_order();
			if ( $order instanceof SaleOrder ) {
				self::review( $order, '' );
			} else {
				self::ask( (string) ( '' !== (string) $confirm['error'] ? $confirm['error'] : $asked['error'] ), (string) $asked['number'], (string) $asked['email'] );
			}
		}
		echo '</div>';
		return (string) ob_get_clean();
	}

	/** A date the buyer reads, from a MySQL GMT timestamp. */
	private static function when_mysql( string $mysql ): string {
		$stamp = strtotime( $mysql . ' UTC' );
		return $stamp ? wp_date( 'j F Y, H:i', $stamp ) : $mysql;
	}

	private static function when( int $moment ): string {
		return $moment > 0 ? (string) wp_date( 'j F Y', $moment ) : '';
	}

	/** The skin, printed once with the page. */
	private static function styles(): void {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;
		?>
		<style>
		.bulcom-wd{--co:#0b4fd4;--co-soft:#eaf0fe;--ink:#16182a;--ink-2:#3b4055;--muted:#6b7180;--muted-2:#9aa0ae;--line:#e9ebf1;
			--soft:#f4f5f8;--green:#1ea672;--green-soft:#e7f6ef;--amber:#e08a00;--amber-soft:#fff6e9;--red:#b42318;--red-soft:#fdf4f4;
			max-width:620px;margin:0 auto;color:var(--ink);line-height:1.5;-webkit-font-smoothing:antialiased}
		.bulcom-wd:has(.bulcom-wd__hero){max-width:900px}
		.bulcom-wd *,.bulcom-wd *::before,.bulcom-wd *::after{box-sizing:border-box}
		.bulcom-wd__card{border:1px solid var(--line);border-radius:20px;padding:36px 32px;background:#fff;box-shadow:0 1px 2px rgba(16,24,40,.04),0 16px 32px -16px rgba(16,24,40,.12)}
		.bulcom-wd__icon{width:48px;height:48px;border-radius:13px;background:var(--co-soft);color:var(--co);display:grid;place-items:center;flex:0 0 auto}
		.bulcom-wd__card h1{font-size:22px;font-weight:800;letter-spacing:-.02em;margin:0 0 8px;color:var(--ink)}
		.bulcom-wd__lead{font-size:14px;color:var(--muted);margin:0 0 20px}
		.bulcom-wd__hero{display:grid;grid-template-columns:1fr 1fr;border:1px solid var(--line);border-radius:22px;overflow:hidden;background:#fff;box-shadow:0 1px 2px rgba(16,24,40,.04),0 20px 40px -20px rgba(16,24,40,.16)}
		.bulcom-wd__info{padding:40px 36px;background:linear-gradient(165deg,var(--co-soft) 0%,#fff 70%)}
		.bulcom-wd__info .bulcom-wd__icon{background:#fff;margin:0 0 20px;box-shadow:0 0 0 1px var(--line)}
		.bulcom-wd__info h1{font-size:23px;margin:0 0 10px}
		.bulcom-wd__info .bulcom-wd__lead{margin:0 0 28px}
		.bulcom-wd__steps{list-style:none;margin:0;padding:0;display:grid;gap:16px}
		.bulcom-wd__steps li{display:flex;align-items:flex-start;gap:12px;font-size:13px;color:var(--ink-2);line-height:1.45}
		.bulcom-wd__steps .n{flex:0 0 auto;width:22px;height:22px;border-radius:50%;background:#fff;color:var(--co);font-size:12px;font-weight:800;display:grid;place-items:center;box-shadow:0 0 0 1px var(--line)}
		.bulcom-wd__form-panel{padding:40px 36px;display:flex;flex-direction:column;justify-content:center;border-left:1px solid var(--line)}
		.bulcom-wd__eyebrow{font-size:12px;font-weight:700;letter-spacing:.03em;color:var(--muted);text-transform:uppercase;margin:0 0 18px}
		@media(max-width:780px){.bulcom-wd__hero{grid-template-columns:1fr}.bulcom-wd__form-panel{border-left:0;border-top:1px solid var(--line)}}
		.bulcom-wd__find{display:grid;gap:14px}
		.bulcom-wd__find label{display:grid;gap:6px;font-size:12.5px;font-weight:700;color:var(--ink-2)}
		.bulcom-wd__find input,.bulcom-wd__find textarea{width:100%;padding:0 14px;border:1.5px solid var(--line);border-radius:11px;background:var(--soft);font:inherit;font-size:15px;color:var(--ink);transition:border-color .15s,background-color .15s,box-shadow .15s}
		.bulcom-wd__find input{height:48px}
		.bulcom-wd__find textarea{padding:12px 14px;min-height:92px;resize:vertical}
		.bulcom-wd__find input::placeholder{color:var(--muted-2)}
		.bulcom-wd__find input:focus,.bulcom-wd__find textarea:focus{outline:0;background:#fff;border-color:var(--co);box-shadow:0 0 0 3px rgba(11,79,212,.12)}
		.bulcom-wd__btn{display:flex;align-items:center;justify-content:center;gap:8px;height:50px;width:100%;padding:0 20px;border:0;border-radius:11px;background:var(--co);color:#fff;font:inherit;font-size:15px;font-weight:700;cursor:pointer;transition:filter .15s,transform .1s;box-shadow:0 1px 2px rgba(11,79,212,.15)}
		.bulcom-wd__btn:hover{filter:brightness(.93)}
		.bulcom-wd__btn:active{transform:translateY(1px)}
		.bulcom-wd__btn--danger{background:var(--red);box-shadow:0 1px 2px rgba(180,35,24,.15)}
		.bulcom-wd__err{display:flex;align-items:center;gap:8px;margin:0;padding:12px 14px;border-radius:11px;background:var(--red-soft);border:1px solid #f6d9da;color:var(--red);font-size:13px;font-weight:600;text-align:left}
		.bulcom-wd__summary{border:1px solid var(--line);border-radius:14px;padding:4px 18px;margin:4px 0 18px}
		.bulcom-wd__summary .row{display:flex;justify-content:space-between;gap:14px;font-size:13.5px;padding:10px 0;border-bottom:1px solid var(--line)}
		.bulcom-wd__summary .row:last-child{border-bottom:0}
		.bulcom-wd__summary .k{color:var(--muted)}
		.bulcom-wd__summary .v{font-weight:600;color:var(--ink-2);text-align:right}
		.bulcom-wd__notice{padding:14px 16px;border-radius:12px;font-size:13.5px;margin:0 0 18px}
		.bulcom-wd__notice.is-ok{background:var(--green-soft);color:#0f5137}
		.bulcom-wd__notice.is-warn{background:var(--amber-soft);color:#7a4a00}
		.bulcom-wd__check{display:flex;align-items:flex-start;gap:10px;font-size:13.5px;color:var(--ink-2)}
		.bulcom-wd__check input{margin-top:3px}
		.bulcom-wd__done{text-align:center;padding:12px 0}
		.bulcom-wd__done .ic{width:56px;height:56px;margin:0 auto 16px;border-radius:50%;background:var(--green-soft);color:var(--green);display:grid;place-items:center}
		.bulcom-wd__back{display:inline-block;margin-top:16px;font-size:13px;color:var(--muted);text-decoration:none}
		.bulcom-wd__back:hover{color:var(--co)}
		@media(max-width:560px){.bulcom-wd__card{padding:28px 22px;border-radius:16px}}
		</style>
		<?php
	}

	/** Nothing identified yet: ask for the order number and the e-mail it was placed with. */
	private static function ask( string $error, string $number, string $email ): void {
		?>
		<div class="bulcom-wd__hero">
			<div class="bulcom-wd__info">
				<span class="bulcom-wd__icon">
		<?php echo \BulCommerce\Admin\Icon::svg( 'box', 22 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?>
				</span>
				<h1><?php esc_html_e( 'Withdraw from your order', 'bulcommerce' ); ?></h1>
				<p class="bulcom-wd__lead"><?php esc_html_e( 'You have the right to withdraw within 14 days of delivery, with no reason needed.', 'bulcommerce' ); ?></p>
				<ol class="bulcom-wd__steps">
					<li><span class="n">1</span><span><?php esc_html_e( 'Enter the order number and the e-mail you ordered with.', 'bulcommerce' ); ?></span></li>
					<li><span class="n">2</span><span><?php esc_html_e( 'We check whether the order is still within the 14-day period.', 'bulcommerce' ); ?></span></li>
					<li><span class="n">3</span><span><?php esc_html_e( 'Confirm, and we take it from there - the return and the refund.', 'bulcommerce' ); ?></span></li>
				</ol>
			</div>
			<div class="bulcom-wd__form-panel">
				<p class="bulcom-wd__eyebrow"><?php esc_html_e( 'Order lookup', 'bulcommerce' ); ?></p>
				<form class="bulcom-wd__find" method="post">
					<?php wp_nonce_field( 'bulcom-withdrawal-find' ); ?>
					<input type="hidden" name="bulcom_withdrawal_find" value="1">
					<?php if ( '' !== $error ) : ?>
						<p class="bulcom-wd__err" role="alert"><?php echo esc_html( $error ); ?></p>
					<?php endif; ?>
					<label>
						<span><?php esc_html_e( 'Order number', 'bulcommerce' ); ?></span>
						<input type="text" name="bulcom_order" value="<?php echo esc_attr( $number ); ?>" inputmode="numeric" autocomplete="off" required placeholder="<?php echo esc_attr__( 'e.g. 12345', 'bulcommerce' ); ?>">
					</label>
					<label>
						<span><?php esc_html_e( 'E-mail from the order', 'bulcommerce' ); ?></span>
						<input type="email" name="bulcom_email" value="<?php echo esc_attr( $email ); ?>" autocomplete="email" required placeholder="<?php echo esc_attr__( 'you@example.com', 'bulcommerce' ); ?>">
					</label>
					<button type="submit" class="bulcom-wd__btn"><?php esc_html_e( 'Find my order', 'bulcommerce' ); ?></button>
				</form>
			</div>
		</div>
		<?php
	}

	/** The order was found: show it, and either the confirm step or why it cannot be withdrawn from. */
	private static function review( SaleOrder $order, string $error ): void {
		$eligible = WithdrawalPage::eligible( $order );
		$deadline = WithdrawalPage::deadline( $order );
		$again    = WithdrawalPage::already_requested( $order );
		?>
		<div class="bulcom-wd__card">
			<h1><?php esc_html_e( 'Withdraw from your order', 'bulcommerce' ); ?></h1>
			<p class="bulcom-wd__lead">
				<?php
				printf(
					/* translators: %s: order number */
					esc_html__( 'Order #%s', 'bulcommerce' ),
					esc_html( $order->get_order_number() )
				);
				?>
			</p>

			<?php if ( '' !== $error ) : ?>
				<p class="bulcom-wd__err" role="alert"><?php echo esc_html( $error ); ?></p>
			<?php endif; ?>

			<div class="bulcom-wd__summary">
				<div class="row"><span class="k"><?php esc_html_e( 'Placed on', 'bulcommerce' ); ?></span><span class="v"><?php echo esc_html( self::when( $order->created_at() ) ); ?></span></div>
				<?php foreach ( $order->items() as $item ) : ?>
					<div class="row"><span class="k"><?php echo esc_html( $item['name'] ); ?></span><span class="v">&times; <?php echo esc_html( $item['quantity'] ); ?></span></div>
				<?php endforeach; ?>
				<div class="row"><span class="k"><?php esc_html_e( 'Total', 'bulcommerce' ); ?></span><span class="v"><?php echo esc_html( Store::money( Money::to_minor( $order->get_total() ), $order->get_currency() ) ); ?></span></div>
			</div>

			<?php if ( $again ) : ?>
				<p class="bulcom-wd__notice is-ok"><?php esc_html_e( 'A withdrawal request for this order has already been sent. We will get in touch with you about it.', 'bulcommerce' ); ?></p>
			<?php elseif ( ! $deadline ) : ?>
				<p class="bulcom-wd__notice is-warn"><?php esc_html_e( 'This order cannot be withdrawn from yet - it has not been marked as delivered.', 'bulcommerce' ); ?></p>
			<?php elseif ( ! $eligible ) : ?>
				<p class="bulcom-wd__notice is-warn">
					<?php
					printf(
						/* translators: %s: the last date withdrawal was possible */
						esc_html__( 'The withdrawal period for this order ended on %s.', 'bulcommerce' ),
						esc_html( (string) wp_date( 'j F Y', $deadline ) )
					);
					?>
				</p>
			<?php else : ?>
				<p class="bulcom-wd__notice is-ok">
					<?php
					printf(
						/* translators: %s: the last date withdrawal is possible */
						esc_html__( 'You can withdraw from this order until %s.', 'bulcommerce' ),
						esc_html( (string) wp_date( 'j F Y', $deadline ) )
					);
					?>
				</p>
				<form class="bulcom-wd__find" method="post">
					<?php wp_nonce_field( 'bulcom-withdrawal-confirm' ); ?>
					<input type="hidden" name="bulcom_withdrawal_confirm" value="1">
					<input type="hidden" name="bulcom_order_id" value="<?php echo esc_attr( (string) $order->get_id() ); ?>">
					<input type="hidden" name="bulcom_order_key" value="<?php echo esc_attr( $order->key() ); ?>">
					<?php if ( \BulCommerce\Store::FLUENT === $order->shop() ) : ?>
						<input type="hidden" name="bulcom_shop" value="<?php echo esc_attr( \BulCommerce\Store::FLUENT ); ?>">
					<?php endif; ?>
					<?php
					// Art. 52a (3): the statement lets the buyer easily give or confirm their name, what
					// identifies the contract (the order above) and where the confirmation is to be sent.
					$buyer = $order->buyer_address();
					$who   = trim( (string) ( $buyer['first_name'] ?? '' ) . ' ' . (string) ( $buyer['last_name'] ?? '' ) );
					?>
					<label>
						<span><?php esc_html_e( 'Your name', 'bulcommerce' ); ?></span>
						<input type="text" name="bulcom_name" maxlength="120" required value="<?php echo esc_attr( $who ); ?>">
					</label>
					<label>
						<span><?php esc_html_e( 'Where we send the confirmation', 'bulcommerce' ); ?></span>
						<input type="email" name="bulcom_notify" maxlength="190" required value="<?php echo esc_attr( (string) ( $buyer['email'] ?? '' ) ); ?>">
					</label>
					<label>
						<span><?php esc_html_e( 'Reason (optional)', 'bulcommerce' ); ?></span>
						<textarea name="bulcom_reason" maxlength="500"></textarea>
					</label>
					<?php // Art. 52a (4): the sending button carries those words and nothing else. ?>
					<button type="submit" class="bulcom-wd__btn bulcom-wd__btn--danger"><?php echo esc_html( WithdrawalPage::confirm_label() ); ?></button>
				</form>
			<?php endif; ?>

			<?php if ( '' !== self::self_url() ) : ?>
				<a class="bulcom-wd__back" href="<?php echo esc_url( self::self_url() ); ?>">&larr; <?php esc_html_e( 'Look up a different order', 'bulcommerce' ); ?></a>
			<?php endif; ?>
		</div>
		<?php
	}

	/** The request was sent. */
	private static function done( SaleOrder $order ): void {
		?>
		<div class="bulcom-wd__card bulcom-wd__done">
			<span class="ic">
		<?php echo \BulCommerce\Admin\Icon::svg( 'check', 26 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?>
			</span>
			<h1><?php esc_html_e( 'Your withdrawal has been received', 'bulcommerce' ); ?></h1>
			<p class="bulcom-wd__lead">
				<?php
				printf(
					/* translators: %s: order number */
					esc_html__( 'We have received your request to withdraw from order #%s. We will get in touch with you about returning the goods and the refund.', 'bulcommerce' ),
					esc_html( $order->get_order_number() )
				);
				?>
			</p>
			<?php
			$at   = (string) $order->get_meta( WithdrawalPage::META );
			$sent = (string) $order->get_meta( WithdrawalPage::META_NOTIFY );
			$sent = is_email( $sent ) ? $sent : (string) ( $order->buyer_address()['email'] ?? '' );
			?>
			<?php if ( '' !== $at ) : ?>
				<p class="bulcom-wd__notice is-ok">
					<?php
					if ( is_email( $sent ) ) {
						printf(
							/* translators: 1: date and hour, 2: the e-mail address the confirmation went to */
							esc_html__( 'Sent on %1$s. A confirmation with the date and hour is on its way to %2$s - keep it, the withdrawal counts as made then.', 'bulcommerce' ),
							esc_html( self::when_mysql( $at ) ),
							esc_html( $sent )
						);
					} else {
						printf(
							/* translators: %s: date and hour */
							esc_html__( 'Sent on %s. The withdrawal counts as made then.', 'bulcommerce' ),
							esc_html( self::when_mysql( $at ) )
						);
					}
					?>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}
}
