<?php
/**
 * Merchant-visible problems: an order note on the affected order plus a
 * persistent admin notice until dismissed. Used wherever something could
 * otherwise fail quietly.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Support;

use BulCommerce\Orders\SaleOrder;
use BulCommerce\Orders\SaleOrders;
use BulCommerce\Store;

final class Alerts {

	private const OPTION = 'bulcom_alerts';
	private const LIMIT  = 50;
	/** How many orders a grouped alert names before it counts the rest, and how many it remembers at all. */
	private const NAMED  = 15;
	private const KEPT   = 200;

	/** Where an alert the merchant has put away is remembered, and for how long (seven days). */
	private const HIDDEN     = 'bulcom_alerts_hidden';
	private const HIDDEN_FOR = 604800;

	/**
	 * Something the merchant should know about, said once however many times it happens.
	 *
	 * The entry is named after what it says and which order it is about, so the same problem occurring
	 * again refreshes the one line instead of adding another. It used to take a new line each time: a
	 * courier that refuses the same waybill on every attempt filled the list with identical sentences,
	 * only five of which are shown, so dismissing them revealed five more of the same and the merchant
	 * could not get rid of any of it. Being named also means "Dismiss" can be remembered - see visible().
	 *
	 * @param \WC_Order|SaleOrder|null $order
	 */
	public static function raise( string $message, $order = null ): void {
		$order    = SaleOrders::of( $order );
		$order_id = $order ? $order->get_id() : 0;
		if ( $order ) {
			$order->add_order_note( '[BulCommerce] ' . $message );
		}
		// The note above and the log below happen whatever the card shows, so putting an alert away
		// hides the notice and loses nothing: the order and the log still carry every occurrence.
		if ( function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->warning( $message, array( 'source' => 'bulcommerce', 'order_id' => $order_id ) );
		}
		$id      = 'm_' . md5( $message . '|' . $order_id );
		$alerts  = self::all();
		$current = $alerts[ $id ] ?? null;
		$seen    = null !== $current ? max( 1, (int) ( $current['count'] ?? 1 ) ) : 0;
		$first   = null !== $current ? (int) ( $current['first'] ?? $current['time'] ?? time() ) : time();
		// Copies left by the older behaviour - one line per occurrence - are folded into this one.
		foreach ( $alerts as $other => $alert ) {
			if ( $other !== $id && (string) ( $alert['message'] ?? '' ) === $message && (int) ( $alert['order_id'] ?? 0 ) === $order_id ) {
				$first = min( $first, (int) ( $alert['time'] ?? $first ) );
				++$seen;
				unset( $alerts[ $other ] );
			}
		}
		unset( $alerts[ $id ] ); // re-added below, so a refreshed alert sorts as the newest again
		$alerts[ $id ] = array(
			'message'  => $message,
			'order_id' => $order_id,
			'shop'     => $order ? $order->shop() : '',
			'time'     => time(),
			'first'    => $first,
			'count'    => $seen + 1,
		);
		update_option( self::OPTION, array_slice( $alerts, -self::LIMIT, null, true ), false );
	}

	/**
	 * The alerts the merchant has not put away, which is what the card and the dashboard count.
	 *
	 * "Dismiss" used to mean only "take this line off the list", so a condition still true came straight
	 * back - on the next occurrence for a plain alert, on the next check for a standing one - and there
	 * was no way to acknowledge anything. Now the same alert stays away for a week; after that it is
	 * worth saying again, because a problem nobody fixed in a week is a problem nobody knew about.
	 *
	 * It is held here, at the one place that shows them, and not by refusing to raise the alert at all.
	 * Raising it writes the note on the order and the line in the WooCommerce log, and those must happen
	 * whatever the merchant has put away: hiding a notice is not the same as not recording the thing.
	 * The first try did hold it at the raising, and so lost both - which is what this is, corrected.
	 *
	 * @return array<string,array{message:string,order_id:int,shop?:string,time:int,first?:int,count?:int,orders?:list<int>}>
	 */
	public static function visible(): array {
		$hidden = get_option( self::HIDDEN, array() );
		$hidden = is_array( $hidden ) ? $hidden : array();
		if ( ! $hidden ) {
			return self::all();
		}
		$still = time() - self::HIDDEN_FOR;
		return array_filter(
			self::all(),
			static fn( $id ) => ! isset( $hidden[ $id ] ) || (int) $hidden[ $id ] <= $still,
			ARRAY_FILTER_USE_KEY
		);
	}

	/**
	 * Remember the alerts just put away, and forget the ones put away long enough ago.
	 *
	 * @param array<int,string> $ids
	 */
	private static function remember_hidden( array $ids ): void {
		$hidden = get_option( self::HIDDEN, array() );
		$hidden = is_array( $hidden ) ? $hidden : array();
		$now    = time();
		foreach ( $hidden as $id => $when ) {
			if ( (int) $when <= $now - self::HIDDEN_FOR ) {
				unset( $hidden[ $id ] );
			}
		}
		foreach ( $ids as $id ) {
			if ( '' !== $id ) {
				$hidden[ $id ] = $now;
			}
		}
		update_option( self::HIDDEN, array_slice( $hidden, -self::KEPT, null, true ), false );
	}

	/**
	 * Raise an alert at most once per $ttl seconds for the same $key, so a
	 * recurring problem (e.g. on every checkout page load) is visible without
	 * flooding the alert list.
	 */
	/** @param \WC_Order|SaleOrder|null $order */
	public static function raise_once( string $key, string $message, int $ttl = HOUR_IN_SECONDS, $order = null ): void {
		$guard = 'bulcom_alert_once_' . md5( $key );
		if ( get_transient( $guard ) ) {
			return;
		}
		set_transient( $guard, 1, $ttl );
		self::raise_keyed( $key, $message, $order );
	}

	/**
	 * One entry per key, refreshed while the condition lasts, instead of a new line every time it is
	 * noticed. A shop with no product weights was told so once a day for as long as that stayed true,
	 * and the list grew without end; now the same alert keeps its place and says how long it has stood.
	 * Copies of the same text left by the older behaviour are folded into it.
	 */
	/** @param \WC_Order|SaleOrder|null $order */
	private static function raise_keyed( string $key, string $message, $order = null ): void {
		$order = SaleOrders::of( $order );
		if ( $order ) {
			$order->add_order_note( '[BulCommerce] ' . $message );
		}
		$id      = 'k_' . md5( $key );
		$alerts  = self::all();
		$current = $alerts[ $id ] ?? null;
		$seen    = null !== $current ? max( 1, (int) ( $current['count'] ?? 1 ) ) : 0;
		$first   = null !== $current ? (int) ( $current['first'] ?? $current['time'] ?? time() ) : time();
		foreach ( $alerts as $other => $alert ) {
			if ( $other !== $id && (string) ( $alert['message'] ?? '' ) === $message ) {
				$first = min( $first, (int) ( $alert['time'] ?? $first ) );
				++$seen;
				unset( $alerts[ $other ] );
			}
		}
		unset( $alerts[ $id ] ); // re-added below, so a refreshed alert sorts as the newest again
		$alerts[ $id ] = array(
			'message'  => $message,
			'order_id' => $order ? $order->get_id() : 0,
			'shop'     => $order ? $order->shop() : '',
			'time'     => time(),
			'first'    => $first,
			'count'    => $seen + 1,
		);
		update_option( self::OPTION, array_slice( $alerts, -self::LIMIT, null, true ), false );

		if ( function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->warning( $message, array( 'source' => 'bulcommerce', 'order_id' => $order ? $order->get_id() : 0 ) );
		}
	}

	/**
	 * One entry for a whole family of per-order findings, naming the orders instead of taking a line each.
	 *
	 * The list holds fifty alerts and the newest win, so a finding raised per order can push everything
	 * else out: a shop that switches documents on and then completes sixty old orders would bury the
	 * annulment and double-payment alerts under sixty copies of the same sentence. Each order still gets
	 * its own note, which is where the detail belongs; the alert says the one thing once and names the
	 * orders it is about.
	 */
	/** @param \WC_Order|SaleOrder $order */
	public static function raise_about_order( string $family, string $explanation, $order ): void {
		$order   = SaleOrders::of( $order );
		if ( ! $order instanceof SaleOrder ) {
			self::raise_keyed( $family, $explanation );
			return;
		}
		$id      = 'g_' . md5( $family );
		$alerts  = self::all();
		$current = $alerts[ $id ] ?? null;
		$ids     = array_values( array_unique( array_map( 'intval', (array) ( $current['orders'] ?? array() ) ) ) );
		if ( in_array( $order->get_id(), $ids, true ) ) {
			return; // already named in the alert: saying it again would inflate the count and re-note the order
		}
		// After the check, so an order issued a second document does not collect the same note twice.
		$order->add_order_note( '[BulCommerce] ' . $explanation );
		$ids   = array_slice( array_merge( $ids, array( $order->get_id() ) ), -self::KEPT );
		$total = max( count( $ids ), (int) ( $current['count'] ?? 0 ) + 1 );
		$first = null !== $current ? (int) ( $current['first'] ?? $current['time'] ?? time() ) : time();

		$named   = array_slice( $ids, -self::NAMED );
		$numbers = array();
		foreach ( $named as $named_id ) {
			$named_order = SaleOrders::find( (int) $named_id, $order->shop() );
			$numbers[]   = '#' . ( $named_order ? $named_order->get_order_number() : $named_id );
		}
		$rest    = $total - count( $numbers );
		$listing = implode( ', ', $numbers ) . ( $rest > 0 ? ' ' . sprintf( /* translators: %d: how many further orders */ _n( 'and %d more', 'and %d more', $rest, 'bulcommerce' ), $rest ) : '' );
		$message = $explanation . ' ' . sprintf(
			/* translators: %s: the order numbers this applies to */
			_n( 'This is about order %s.', 'This is about orders %s.', $total, 'bulcommerce' ),
			$listing
		);

		unset( $alerts[ $id ] ); // re-added below, so a refreshed alert sorts as the newest again
		$alerts[ $id ] = array(
			'message'  => $message,
			// A single order still links to itself; once there are several there is no one order to open.
			'order_id' => 1 === $total ? $order->get_id() : 0,
			'shop'     => $order->shop(),
			'time'     => time(),
			'first'    => $first,
			'count'    => $total,
			'orders'   => $ids,
		);
		update_option( self::OPTION, array_slice( $alerts, -self::LIMIT, null, true ), false );

		if ( function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->warning( $explanation, array( 'source' => 'bulcommerce', 'order_id' => $order->get_id() ) );
		}
	}

	/**
	 * Count a recurring failure and raise an alert once it has happened
	 * $threshold times within $window seconds.
	 */
	public static function count_failure( string $key, string $message, int $threshold = 3, int $window = HOUR_IN_SECONDS ): void {
		$counter = 'bulcom_fail_count_' . md5( $key );
		$count   = (int) get_transient( $counter ) + 1;
		set_transient( $counter, $count, $window );
		if ( $count >= $threshold ) {
			self::raise_once( $key, $message, $window );
		}
	}

	/** @return array<string,array{message:string,order_id:int,shop?:string,time:int,first?:int,count?:int,orders?:list<int>}> */
	public static function all(): array {
		$alerts = get_option( self::OPTION, array() );
		return is_array( $alerts ) ? $alerts : array();
	}

	public static function dismiss( string $id ): void {
		$alerts = self::all();
		if ( ! isset( $alerts[ $id ] ) ) {
			return;
		}
		$entry = $alerts[ $id ];
		unset( $alerts[ $id ] );
		update_option( self::OPTION, $alerts, false );
		self::remember_hidden( self::names_of( $id, $entry ) );
	}

	/**
	 * The names under which an alert is remembered as put away.
	 *
	 * Its own, and - for the one-line-per-occurrence entries the older behaviour left behind - the name
	 * the same alert would be given now, so that dismissing one of those holds the first time too
	 * instead of letting it come back once more under its new name.
	 *
	 * @param array<string,mixed> $entry
	 * @return array<int,string>
	 */
	private static function names_of( string $id, array $entry ): array {
		$names = array( $id );
		if ( ! str_starts_with( $id, 'm_' ) && ! str_starts_with( $id, 'k_' ) && ! str_starts_with( $id, 'g_' ) ) {
			$names[] = 'm_' . md5( (string) ( $entry['message'] ?? '' ) . '|' . (int) ( $entry['order_id'] ?? 0 ) );
		}
		return $names;
	}

	public static function register(): void {
		add_action( 'admin_notices', array( self::class, 'render' ) );
		add_action( 'admin_post_bulcom_dismiss_alert', array( self::class, 'handle_dismiss' ) );
		add_action( 'admin_post_bulcom_dismiss_alerts', array( self::class, 'handle_dismiss_all' ) );
	}

	/** One card in the plugin's style with the unresolved alerts, on every admin screen. */
	public static function render(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$alerts = array_reverse( self::visible(), true );
		if ( ! $alerts ) {
			return;
		}
		$shown = array_slice( $alerts, 0, 5, true );
		$rest  = count( $alerts ) - count( $shown );
		self::styles();
		?>
		<div class="notice bulcom-notice">
			<div class="bulcom-notice__head">
				<span class="bulcom-notice__mark" aria-hidden="true"><?php echo \BulCommerce\Admin\Icon::svg( 'alert', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span>
				<div>
					<strong class="bulcom-notice__title">BulCommerce</strong>
					<span class="bulcom-notice__count">
						<?php
						/* translators: %d: number of alerts */
						echo esc_html( sprintf( _n( '%d thing needs your attention', '%d things need your attention', count( $alerts ), 'bulcommerce' ), count( $alerts ) ) );
						?>
					</span>
				</div>
				<a class="bulcom-notice__all" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=bulcom_dismiss_alerts' ), 'bulcom_dismiss_alerts' ) ); ?>"><?php esc_html_e( 'Dismiss all', 'bulcommerce' ); ?></a>
			</div>
			<ul class="bulcom-notice__list">
				<?php foreach ( $shown as $id => $alert ) : ?>
					<?php
					$dismiss = wp_nonce_url( admin_url( 'admin-post.php?action=bulcom_dismiss_alert&alert=' . rawurlencode( (string) $id ) ), 'bulcom_dismiss_alert' );
					$order   = ! empty( $alert['order_id'] ) ? SaleOrders::find( (int) $alert['order_id'], (string) ( $alert['shop'] ?? Store::WOO ) ) : null;
					$when    = ! empty( $alert['time'] ) ? wp_date( 'd.m.Y H:i', (int) $alert['time'] ) : '';
					// A lasting condition says how long it has stood, so it does not read as a fresh event.
					$since   = (int) ( $alert['count'] ?? 1 ) > 1 && ! empty( $alert['first'] ) ? wp_date( 'd.m.Y', (int) $alert['first'] ) : '';
					?>
					<li class="bulcom-notice__item">
						<p class="bulcom-notice__text"><?php echo esc_html( (string) $alert['message'] ); ?></p>
						<p class="bulcom-notice__meta">
							<?php if ( $when ) : ?>
								<span><?php echo esc_html( $when ); ?></span>
							<?php endif; ?>
							<?php if ( '' !== $since ) : ?>
								<span><?php echo esc_html( sprintf( /* translators: %s: date the condition was first seen */ __( 'standing since %s', 'bulcommerce' ), $since ) ); ?></span>
							<?php endif; ?>
							<?php if ( $order instanceof SaleOrder ) : ?>
								<a href="<?php echo esc_url( $order->edit_url() ); ?>"><?php echo esc_html( sprintf( /* translators: %s: order number */ __( 'Order #%s', 'bulcommerce' ), $order->get_order_number() ) ); ?> →</a>
							<?php endif; ?>
							<a class="bulcom-notice__dismiss" href="<?php echo esc_url( $dismiss ); ?>"><?php esc_html_e( 'Dismiss', 'bulcommerce' ); ?></a>
						</p>
					</li>
				<?php endforeach; ?>
			</ul>
			<?php if ( $rest > 0 ) : ?>
				<p class="bulcom-notice__more">
					<?php
					/* translators: %d: number of alerts */
					echo esc_html( sprintf( _n( '%d more alert is waiting.', '%d more alerts are waiting.', $rest, 'bulcommerce' ), $rest ) );
					?>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	/** The notice is shown on every admin screen, where the plugin's stylesheet is not loaded. */
	private static function styles(): void {
		static $printed = false;
		if ( $printed ) {
			return;
		}
		$printed = true;
		$css     = '.bulcom-notice{border:1px solid #e5eaf2;border-left:1px solid #e5eaf2;border-radius:12px;background:#fff;padding:13px 16px;margin:16px 0;box-shadow:0 1px 2px rgba(15,23,42,.05);font-size:13px;line-height:1.5}'
			. '.bulcom-notice__head{display:flex;align-items:center;gap:10px;flex-wrap:wrap}'
			. '.bulcom-notice__mark{width:24px;height:24px;flex:0 0 24px;border-radius:999px;background:#fef3c7;color:#92400e;display:grid;place-items:center;font-weight:700}'
			. '.bulcom-notice__title{display:block;font-size:14px;color:#0f172a}'
			. '.bulcom-notice__count{color:#64748b}'
			. '.bulcom-notice__all{margin-left:auto;font-weight:600;text-decoration:none}'
			. '.bulcom-notice__list{margin:10px 0 0;padding:0;list-style:none;display:grid;gap:8px}'
			. '.bulcom-notice__item{margin:0;padding:10px 12px;border:1px solid #eef2f7;border-radius:10px;background:#fbfcfe}'
			. '.bulcom-notice__text{margin:0;color:#0f172a}'
			. '.bulcom-notice__meta{margin:5px 0 0;display:flex;flex-wrap:wrap;gap:12px;align-items:center;color:#64748b;font-size:12px}'
			. '.bulcom-notice__meta a{text-decoration:none;font-weight:600}'
			. '.bulcom-notice__dismiss{margin-left:auto;color:#64748b}'
			. '.bulcom-notice__more{margin:9px 0 0;color:#64748b}';
		echo '<style id="bulcom-notice-inline">' . $css . '</style>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed stylesheet written above.
	}

	public static function handle_dismiss_all(): void {
		check_admin_referer( 'bulcom_dismiss_alerts' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'bulcommerce' ), 403 );
		}
		$names = array();
		foreach ( self::visible() as $id => $entry ) {
			$names = array_merge( $names, self::names_of( (string) $id, (array) $entry ) );
		}
		self::remember_hidden( $names );
		update_option( self::OPTION, array(), false );
		wp_safe_redirect( wp_get_referer() ?: admin_url() );
		exit;
	}

	public static function handle_dismiss(): void {
		check_admin_referer( 'bulcom_dismiss_alert' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'bulcommerce' ), 403 );
		}
		self::dismiss( sanitize_text_field( wp_unslash( $_GET['alert'] ?? '' ) ) );
		wp_safe_redirect( wp_get_referer() ?: admin_url() );
		exit;
	}
}
