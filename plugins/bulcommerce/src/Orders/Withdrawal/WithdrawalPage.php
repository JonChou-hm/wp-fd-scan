<?php
/**
 * "Withdraw from the contract": a page the buyer opens to tell the shop they no longer want an order
 * already delivered to them — the right of withdrawal every distance sale carries under consumer
 * protection law (ЗЗП, чл. 50). No account is needed: the buyer identifies the order the way
 * BulCommerce's own tracking page does, by its number and the e-mail it was placed with, so a guest
 * buyer can use it too.
 *
 * Finding the order is one step; asking to withdraw is a second, separate one, so the action is never
 * taken by a page loading or a link being clicked by mistake — only by a buyer who has seen the order,
 * read what withdrawing means, and pressed a button that says so. Once sent, the request is a note and
 * a timestamp on the order itself — nothing else to open to see it — and an e-mail to the buyer and to
 * the shop.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Orders\Withdrawal;

use BulCommerce\Orders\SaleOrder;
use BulCommerce\Orders\SaleOrders;
use BulCommerce\Store;
use BulCommerce\Vat\Money;

final class WithdrawalPage {

	public const SHORTCODE = 'bulcommerce_withdrawal';
	public const OPTION    = 'bulcom_withdrawal';

	/** Order meta: when a withdrawal was requested (GMT, MySQL format) — empty means never. */
	public const META = '_bulcom_withdrawal_requested';

	/** Order meta: the reason the buyer gave, if any. */
	public const META_REASON = '_bulcom_withdrawal_reason';

	/** Order meta: Unix time the order first reached a qualifying "delivered" status, from which the window counts. */
	public const META_DELIVERED = '_bulcom_withdrawal_delivered_at';

	/** Art. 52a (3): the name the buyer gave with the statement, and where the confirmation went. */
	public const META_NAME   = '_bulcom_withdrawal_name';
	public const META_NOTIFY = '_bulcom_withdrawal_notify';

	public static function register(): void {
		// The form itself is WithdrawalForm, named rather than built: the shortcode reads that file when
		// a buyer is on the page, and not on every other page of the shop.
		add_shortcode( self::SHORTCODE, array( WithdrawalForm::class, 'shortcode' ) );
		// The page is remembered for an hour; a page saved, trashed or deleted may be it, so look again.
		add_action( 'save_post_page', array( self::class, 'forget_page' ) );
		add_action( 'trashed_post', array( self::class, 'forget_page' ) );
		add_action( 'deleted_post', array( self::class, 'forget_page' ) );
		// A one-click link on the buyer's own "view order" page — WooCommerce has already checked they
		// own this order by the time this hook fires, so nothing here asks them to prove it again.
		add_action( 'woocommerce_order_details_after_order_table', array( self::class, 'account_link' ) );
		// The same link, in the e-mail that tells the buyer their order was delivered.
		add_action( 'woocommerce_email_after_order_table', array( self::class, 'email' ), 15, 4 );
		// Record when the order first reaches a "delivered" status, so the window counts from then whatever
		// status the shop uses - not only from "completed" (which WooCommerce timestamps on its own).
		add_action( 'woocommerce_order_status_changed', array( self::class, 'mark_delivered' ), 10, 4 );
		// Art. 52a (2): the function must be visible and easily reachable, throughout the period the
		// buyer may withdraw in. A page nobody links to is neither, so unless the shop says it links
		// to it itself, a line goes in the footer of every page.
		add_action( 'wp_footer', array( self::class, 'footer_notice' ), 20 );
	}

	/**
	 * The permanent, visible way in that art. 52a (2) asks for, in the words it asks for.
	 *
	 * Printed on the storefront only, and only when there is a page to point at: a link to nowhere
	 * is worse than no link. The shop can switch it off when its own menu carries one.
	 */
	public static function footer_notice(): void {
		if ( is_admin() || ! self::enabled() || ! self::footer_link() ) {
			return;
		}
		$page = self::page_id();
		if ( $page <= 0 || ( function_exists( 'is_page' ) && is_page( $page ) ) ) {
			return; // already on it
		}
		printf(
			'<div class="bulcom-wd-footer"><a href="%1$s">%2$s</a></div>'
			. '<style>.bulcom-wd-footer{text-align:center;padding:14px 16px;font-size:13px}'
			. '.bulcom-wd-footer a{color:inherit;opacity:.75;text-decoration:underline}'
			. '.bulcom-wd-footer a:hover{opacity:1}</style>',
			esc_url( (string) get_permalink( $page ) ),
			esc_html( self::function_label() )
		);
	}

	/**
	 * @param int    $order_id
	 * @param string $old_status
	 * @param string $new_status
	 * @param mixed  $order
	 */
	public static function mark_delivered( $order_id, $old_status, $new_status, $order ): void {
		if ( ! self::enabled() || ! $order instanceof \WC_Order ) {
			return;
		}
		// The window opens the first time a qualifying status is reached; re-entering it later never restarts it.
		if ( ! in_array( (string) $new_status, self::statuses(), true ) || (int) $order->get_meta( self::META_DELIVERED, true ) > 0 ) {
			return;
		}
		$order->update_meta_data( self::META_DELIVERED, (string) time() );
		$order->save();
	}

	public static function forget_page(): void {
		delete_transient( 'bulcom_withdrawal_page' );
	}

	/* ------------------------------------------------------------- settings */

	/** @return array<string,mixed> */
	private static function settings(): array {
		$stored = get_option( self::OPTION );
		return is_array( $stored ) ? $stored : array();
	}

	public static function enabled(): bool {
		return 'yes' === ( self::settings()['enabled'] ?? '' );
	}

	public static function set_enabled( bool $on ): void {
		update_option( self::OPTION, array_merge( self::settings(), array( 'enabled' => $on ? 'yes' : 'no' ) ) );
	}

	/**
	 * Whether a link to the withdrawal function is printed in the footer of every page.
	 *
	 * Art. 52a (2) wants the function "visible and easily accessible" and available throughout the
	 * withdrawal period, which a page nobody links to is not. A shop that puts the link in its own
	 * menu switches this off; one that does neither has a duty it is not meeting, and the law screen
	 * says so.
	 */
	public static function footer_link(): bool {
		return 'no' !== ( self::settings()['footer_link'] ?? 'yes' );
	}

	public static function set_footer_link( bool $on ): void {
		update_option( self::OPTION, array_merge( self::settings(), array( 'footer_link' => $on ? 'yes' : 'no' ) ) );
	}

	/**
	 * The words art. 52a (2) asks the function to be labelled with. Bulgarian law names them
	 * literally, so they are not a translatable string the shop can soften into something else.
	 */
	public static function function_label(): string {
		return 'Откажете се от договора тук';
	}

	/** The words art. 52a (4) asks the sending button to carry, and nothing besides. */
	public static function confirm_label(): string {
		return 'Потвърждавам отказа';
	}

	/** How many days after the order reaches a qualifying status the buyer may still withdraw. */
	public static function days(): int {
		$days = (int) ( self::settings()['days'] ?? 14 );
		return $days > 0 ? min( 90, $days ) : 14;
	}

	/** The order statuses counted as "delivered" for the window above to start counting from. */
	public static function statuses(): array {
		$stored = self::settings()['statuses'] ?? null;
		$list   = is_array( $stored ) && $stored ? array_values( array_filter( array_map( 'sanitize_key', $stored ) ) ) : array( 'completed' );
		// Checked against the shop's own statuses only where they can be listed. A shop without
		// WooCommerce cannot list the ones a WooCommerce shop had, and dropping the merchant's own
		// answer there would quietly move the moment every buyer's two weeks start from.
		if ( function_exists( 'wc_get_order_statuses' ) ) {
			$list = array_values( array_intersect( $list, self::status_keys() ) );
		}
		return $list ?: array( 'completed' );
	}

	/**
	 * Every order status the shop knows, without WooCommerce's "wc-" prefix.
	 *
	 * On a shop without WooCommerce the words are its own; the few a window could start from are named
	 * here, and an order of either shop is asked about them by the same words (has_status() answers a
	 * WooCommerce word from a FluentCart order).
	 */
	public static function status_keys(): array {
		if ( ! function_exists( 'wc_get_order_statuses' ) ) {
			// FluentCart's own words for the states an order passes through, and whatever this shop has
			// already been told to count - so a setting made before is still shown as a choice.
			return array_values( array_unique( array_merge( array( 'completed', 'processing', 'on-hold' ), self::statuses() ) ) );
		}
		return array_map( static fn( $key ) => preg_replace( '/^wc-/', '', (string) $key ), array_keys( wc_get_order_statuses() ) );
	}

	/** The period and which statuses count as delivered — the on/off switch is its own, on the add-ons card. */
	public static function save( int $days, array $statuses ): void {
		update_option(
			self::OPTION,
			array_merge(
				self::settings(),
				array(
					'days'     => (string) max( 1, min( 90, $days ) ),
					'statuses' => array_values( array_intersect( $statuses, self::status_keys() ) ),
				)
			)
		);
	}

	/** The page holding the shortcode, remembered for an hour. */
	public static function page_id(): int {
		$cached = get_transient( 'bulcom_withdrawal_page' );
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
		set_transient( 'bulcom_withdrawal_page', $found, HOUR_IN_SECONDS );
		return $found;
	}


	/* ---------------------------------------------------------- eligibility */

	public static function already_requested( SaleOrder $order ): bool {
		return '' !== (string) $order->get_meta( self::META );
	}


	/**
	 * The last moment the buyer may still withdraw, as a unix moment, or 0 while the order has not
	 * started its window.
	 */
	public static function deadline( SaleOrder $order ): int {
		if ( ! $order->has_status( self::statuses() ) ) {
			return 0;
		}
		$started = \BulCommerce\Shipping\Tracking\Parcel::delivered_at( $order );
		return $started > 0 ? $started + self::days() * DAY_IN_SECONDS : 0;
	}

	public static function eligible( SaleOrder $order ): bool {
		if ( self::already_requested( $order ) ) {
			return false;
		}
		$deadline = self::deadline( $order );
		return $deadline > 0 && time() <= $deadline;
	}

	/** A one-click link straight to this order's withdrawal screen — the order's own secret key is the
	 * proof, the same one the confirm step (below) already trusts, so nothing asks for the e-mail again.
	 * Empty once there is nothing to withdraw from, or the page has been removed. */
	public static function link_url( SaleOrder $order ): string {
		if ( ! self::enabled() ) {
			return '';
		}
		$page_id = self::page_id();
		if ( ! $page_id || ! self::eligible( $order ) ) {
			return '';
		}
		return add_query_arg(
			array_filter(
				array(
					'bulcom_order_id'  => $order->get_id(),
					'bulcom_order_key' => $order->key(),
					// An order id is a shop's own counting; a WooCommerce link says nothing, as it always
					// has, so links already in buyers' e-mails go on working.
					'bulcom_shop'      => Store::FLUENT === $order->shop() ? Store::FLUENT : '',
				)
			),
			get_permalink( $page_id )
		);
	}

	/** The link above, on the buyer's own account order view — no need to type the order number and
	 * e-mail again, since the account page already proved who they are. */
	public static function account_link( $order ): void {
		$sale = SaleOrders::of( $order );
		$url  = $sale ? self::link_url( $sale ) : '';
		if ( '' === $url ) {
			return;
		}
		?>
		<p class="bulcom-wd-account-link">
			<a class="button" href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'Withdraw from this order', 'bulcommerce' ); ?></a>
		</p>
		<?php
	}

	/** The link above, in the e-mail telling the buyer their order was delivered — the moment the
	 * withdrawal window opens is also the moment to say it can be used.
	 *
	 * @param mixed $order
	 * @param mixed $sent_to_admin
	 * @param mixed $plain_text
	 * @param mixed $email
	 */
	public static function email( $order, $sent_to_admin = false, $plain_text = false, $email = null ): void {
		if ( ! $order instanceof \WC_Order || $sent_to_admin ) {
			return;
		}
		if ( ! $email instanceof \WC_Email || 'customer_completed_order' !== $email->id ) {
			return;
		}
		$sale = SaleOrders::of( $order );
		$url  = $sale ? self::link_url( $sale ) : '';
		if ( '' === $url ) {
			return;
		}
		if ( $plain_text ) {
			echo "\n" . esc_html__( 'Changed your mind? You can withdraw from this order:', 'bulcommerce' ) . "\n" . esc_url_raw( $url ) . "\n";
			return;
		}
		echo '<p style="margin:0 0 24px">' . esc_html__( 'Changed your mind? You can withdraw from this order:', 'bulcommerce' ) . ' <a href="' . esc_url( $url ) . '">' . esc_html__( 'Withdraw from this order', 'bulcommerce' ) . '</a></p>';
	}

	/* ------------------------------------------------------------ lookup (step 1) */

	/** The order a direct account link (above) points at — the same secret key the confirm step (below)
	 * already trusts, so nothing asks the buyer for the e-mail a second time. */
}
