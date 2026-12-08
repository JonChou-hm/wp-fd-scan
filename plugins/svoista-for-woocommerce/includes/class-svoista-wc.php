<?php
/**
 * Svoista for WooCommerce.
 *
 * Keeps the Svoista visit code in a first-party cookie, and when an order placed after such a visit
 * is paid (processing or completed), reports to Svoista its number, total, currency and that code,
 * from this server, not from the thank-you page. A cancelled or refunded order is taken back. The
 * plugin also says when it is switched on or off, and once a day that it is still here.
 *
 * Nothing about the shopper is read or sent.
 *
 * @package Svoista_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * The whole plugin: hooks, the reports to Svoista, and the settings page.
 */
final class Svoista_WC {

	const OPTION_KEY      = 'svoista_wc_key';
	const COOKIE          = 'svoista_click';
	const META_CLICK      = '_svoista_click';
	const META_CLICK_AT   = '_svoista_click_at';
	const META_REPORTED   = '_svoista_reported';
	const META_CANCELLED  = '_svoista_cancelled';
	const KEEP_DAYS       = 180;
	const CRON_HEARTBEAT  = 'svoista_wc_heartbeat';
	const ACTION_REPORT   = 'svoista_wc_report_order';
	const ACTION_CANCEL   = 'svoista_wc_cancel_order';
	const ACTION_GROUP    = 'svoista';
	const MAX_ATTEMPTS    = 5;
	const STATUS_TRANSIENT = 'svoista_wc_status';
	const PAGE_SLUG       = 'svoista-for-woocommerce';

	/**
	 * Hooks everything up.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'capture_click' ) );
		add_action( 'init', array( __CLASS__, 'ensure_heartbeat' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_script' ) );

		// The visit code goes onto the order when it is placed, from either checkout.
		add_action( 'woocommerce_checkout_order_processed', array( __CLASS__, 'tag_order_id' ), 10, 1 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'tag_order' ), 10, 1 );

		// Reported once paid; taken back if cancelled or refunded.
		add_action( 'woocommerce_order_status_processing', array( __CLASS__, 'order_paid' ), 10, 1 );
		add_action( 'woocommerce_order_status_completed', array( __CLASS__, 'order_paid' ), 10, 1 );
		add_action( 'woocommerce_order_status_cancelled', array( __CLASS__, 'order_cancelled' ), 10, 1 );
		add_action( 'woocommerce_order_status_refunded', array( __CLASS__, 'order_cancelled' ), 10, 1 );

		add_action( self::ACTION_REPORT, array( __CLASS__, 'send_order' ), 10, 2 );
		add_action( self::ACTION_CANCEL, array( __CLASS__, 'send_cancel' ), 10, 2 );
		add_action( self::CRON_HEARTBEAT, array( __CLASS__, 'heartbeat' ) );

		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'add_option_' . self::OPTION_KEY, array( __CLASS__, 'key_added' ), 10, 2 );
		add_action( 'update_option_' . self::OPTION_KEY, array( __CLASS__, 'key_changed' ), 10, 2 );
		add_filter( 'plugin_action_links_' . plugin_basename( SVOISTA_WC_FILE ), array( __CLASS__, 'action_links' ) );
	}

	// ---------------------------------------------------------------------------------------------
	// Lifecycle.

	/**
	 * Switched on: schedule the daily «still here» and tell Svoista, if the store key is already set.
	 */
	public static function activate() {
		delete_transient( self::STATUS_TRANSIENT );
		self::ensure_heartbeat();
		self::post( '/seen', array( 'k' => self::key() ) );
	}

	/**
	 * Switched off: stop the schedule and tell Svoista the store no longer reports.
	 */
	public static function deactivate() {
		delete_transient( self::STATUS_TRANSIENT );
		wp_clear_scheduled_hook( self::CRON_HEARTBEAT );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( '', array(), self::ACTION_GROUP );
		}
		self::post( '/removed', array( 'k' => self::key() ) );
	}

	/**
	 * The daily «still here» is scheduled while the plugin is on.
	 */
	public static function ensure_heartbeat() {
		if ( ! wp_next_scheduled( self::CRON_HEARTBEAT ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HEARTBEAT );
		}
	}

	/**
	 * Once a day: the store still reports.
	 */
	public static function heartbeat() {
		self::post( '/seen', array( 'k' => self::key() ) );
	}

	/**
	 * A key entered for the first time.
	 *
	 * @param string $option Option name.
	 * @param mixed  $value  New value.
	 */
	public static function key_added( $option, $value ) {
		self::key_changed( '', $value );
	}

	/**
	 * A new key: Svoista hears the store is on, and the cached status is dropped.
	 *
	 * @param mixed $old_value Previous key.
	 * @param mixed $value     New key.
	 */
	public static function key_changed( $old_value, $value ) {
		delete_transient( self::STATUS_TRANSIENT );
		if ( self::valid_key( (string) $value ) ) {
			self::post( '/seen', array( 'k' => (string) $value ) );
		}
	}

	// ---------------------------------------------------------------------------------------------
	// The visit and the order.

	/**
	 * A page opened from Svoista: keep its visit code in a cookie of this site.
	 */
	public static function capture_click() {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || headers_sent() ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- a public referral link, nothing is changed.
		$source = isset( $_GET['utm_source'] ) ? sanitize_text_field( wp_unslash( $_GET['utm_source'] ) ) : '';
		$click  = isset( $_GET['utm_content'] ) ? sanitize_text_field( wp_unslash( $_GET['utm_content'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( 'svoista' !== strtolower( $source ) || ! self::valid_click( $click ) ) {
			return;
		}
		if ( function_exists( 'wp_has_consent' ) && ! wp_has_consent( 'marketing' ) ) {
			return;
		}
		$value = $click . '|' . time();
		setcookie(
			self::COOKIE,
			$value,
			array(
				'expires'  => time() + self::KEEP_DAYS * DAY_IN_SECONDS,
				'path'     => COOKIEPATH ? COOKIEPATH : '/',
				'domain'   => COOKIE_DOMAIN,
				'secure'   => is_ssl(),
				'httponly' => false,
				'samesite' => 'Lax',
			)
		);
		$_COOKIE[ self::COOKIE ] = $value;
	}

	/**
	 * The same, in the browser, for pages served from a cache.
	 */
	public static function enqueue_script() {
		wp_enqueue_script(
			'svoista-wc-click',
			plugins_url( 'assets/svoista-click.js', SVOISTA_WC_FILE ),
			array(),
			SVOISTA_WC_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/**
	 * Classic checkout: the order by its id.
	 *
	 * @param int $order_id Order id.
	 */
	public static function tag_order_id( $order_id ) {
		self::tag_order( wc_get_order( $order_id ) );
	}

	/**
	 * Put the kept visit code onto the order being placed, if it is recent enough.
	 *
	 * @param WC_Order|false $order The order.
	 */
	public static function tag_order( $order ) {
		if ( ! $order instanceof WC_Order || $order->get_meta( self::META_CLICK ) ) {
			return;
		}
		$kept = self::kept_click();
		if ( ! $kept ) {
			return;
		}
		$order->update_meta_data( self::META_CLICK, $kept['click'] );
		$order->update_meta_data( self::META_CLICK_AT, $kept['at'] );
		$order->save();
	}

	/**
	 * Paid: report it, once, in the background.
	 *
	 * @param int $order_id Order id.
	 */
	public static function order_paid( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || ! $order->get_meta( self::META_CLICK ) || $order->get_meta( self::META_REPORTED ) || ! self::key() ) {
			return;
		}
		self::later( self::ACTION_REPORT, $order->get_id(), 1 );
	}

	/**
	 * Cancelled or refunded: take it back, if it was reported.
	 *
	 * @param int $order_id Order id.
	 */
	public static function order_cancelled( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || ! $order->get_meta( self::META_REPORTED ) || $order->get_meta( self::META_CANCELLED ) || ! self::key() ) {
			return;
		}
		self::later( self::ACTION_CANCEL, $order->get_id(), 1 );
	}

	/**
	 * Send the order to Svoista; on failure, try again later, a few times.
	 *
	 * @param int $order_id Order id.
	 * @param int $attempt  Which try this is.
	 */
	public static function send_order( $order_id, $attempt = 1 ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || $order->get_meta( self::META_REPORTED ) ) {
			return;
		}
		$click = (string) $order->get_meta( self::META_CLICK );
		if ( ! self::valid_click( $click ) ) {
			return;
		}
		$ok = self::post(
			'/order',
			array(
				'k'        => self::key(),
				'order'    => (string) $order->get_id(),
				'total'    => (string) $order->get_total(),
				'currency' => $order->get_currency(),
				'click'    => $click,
			)
		);
		if ( $ok ) {
			$order->update_meta_data( self::META_REPORTED, time() );
			$order->save();
		} elseif ( $attempt < self::MAX_ATTEMPTS ) {
			self::later( self::ACTION_REPORT, $order->get_id(), $attempt + 1, $attempt * 15 * MINUTE_IN_SECONDS );
		}
	}

	/**
	 * Tell Svoista an order it counted was cancelled or refunded.
	 *
	 * @param int $order_id Order id.
	 * @param int $attempt  Which try this is.
	 */
	public static function send_cancel( $order_id, $attempt = 1 ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || $order->get_meta( self::META_CANCELLED ) ) {
			return;
		}
		$ok = self::post(
			'/cancel',
			array(
				'k'     => self::key(),
				'order' => (string) $order->get_id(),
			)
		);
		if ( $ok ) {
			$order->update_meta_data( self::META_CANCELLED, time() );
			$order->save();
		} elseif ( $attempt < self::MAX_ATTEMPTS ) {
			self::later( self::ACTION_CANCEL, $order->get_id(), $attempt + 1, $attempt * 15 * MINUTE_IN_SECONDS );
		}
	}

	// ---------------------------------------------------------------------------------------------
	// Helpers.

	/**
	 * The store key Svoista issued, or an empty string.
	 *
	 * @return string
	 */
	public static function key() {
		$key = (string) get_option( self::OPTION_KEY, '' );
		return self::valid_key( $key ) ? $key : '';
	}

	/**
	 * A store key is a UUID.
	 *
	 * @param string $key Candidate.
	 * @return bool
	 */
	private static function valid_key( $key ) {
		return (bool) preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $key );
	}

	/**
	 * A visit code as Svoista writes it.
	 *
	 * @param string $click Candidate.
	 * @return bool
	 */
	private static function valid_click( $click ) {
		return '' !== $click && strlen( $click ) <= 100 && (bool) preg_match( '/^[A-Za-z0-9._-]+$/', $click );
	}

	/**
	 * The visit code kept in the cookie, if it is not older than KEEP_DAYS.
	 *
	 * @return array{click: string, at: int}|null
	 */
	private static function kept_click() {
		$raw = isset( $_COOKIE[ self::COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : '';
		$parts = explode( '|', $raw );
		if ( 2 !== count( $parts ) || ! self::valid_click( $parts[0] ) ) {
			return null;
		}
		$at = (int) $parts[1];
		if ( $at <= 0 || time() - $at > self::KEEP_DAYS * DAY_IN_SECONDS ) {
			return null;
		}
		return array(
			'click' => $parts[0],
			'at'    => $at,
		);
	}

	/**
	 * Run a report in the background (WooCommerce's Action Scheduler), or now if it is missing.
	 *
	 * @param string $hook     Action.
	 * @param int    $order_id Order id.
	 * @param int    $attempt  Which try.
	 * @param int    $delay    Seconds to wait first.
	 */
	private static function later( $hook, $order_id, $attempt, $delay = 0 ) {
		$args = array( (int) $order_id, (int) $attempt );
		if ( $delay > 0 && function_exists( 'as_schedule_single_action' ) ) {
			as_schedule_single_action( time() + $delay, $hook, $args, self::ACTION_GROUP );
		} elseif ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( $hook, $args, self::ACTION_GROUP );
		} elseif ( self::ACTION_REPORT === $hook ) {
			self::send_order( (int) $order_id, (int) $attempt );
		} else {
			self::send_cancel( (int) $order_id, (int) $attempt );
		}
	}

	/**
	 * Where reports go. A test site may point elsewhere with the SVOISTA_WC_ENDPOINT constant.
	 *
	 * @return string
	 */
	private static function endpoint() {
		$url = defined( 'SVOISTA_WC_ENDPOINT' ) ? (string) SVOISTA_WC_ENDPOINT : 'https://app-api.svoista.com/pixel';
		return untrailingslashit( (string) apply_filters( 'svoista_wc_endpoint', $url ) );
	}

	/**
	 * POST a small JSON body to Svoista. True when Svoista took it.
	 *
	 * @param string $path Path under the endpoint.
	 * @param array  $body Body; nothing is sent without a store key.
	 * @return bool
	 */
	private static function post( $path, $body ) {
		if ( empty( $body['k'] ) ) {
			return false;
		}
		$res = wp_remote_post(
			self::endpoint() . $path,
			array(
				'timeout' => 10,
				'headers' => array( 'Content-Type' => 'text/plain' ),
				'body'    => wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return false;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		return $code >= 200 && $code < 300;
	}

	/**
	 * Does Svoista know this store, and which brand does it count for. A known store is cached for ten minutes.
	 *
	 * @return array{known: bool, linked: bool, brandName: ?string}|null Null when Svoista did not answer.
	 */
	private static function status() {
		$key = self::key();
		if ( ! $key ) {
			return null;
		}
		$cached = get_transient( self::STATUS_TRANSIENT );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$res = wp_remote_get( add_query_arg( 'k', rawurlencode( $key ), self::endpoint() . '/status' ), array( 'timeout' => 10 ) );
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			return null;
		}
		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( ! is_array( $data ) || ! isset( $data['known'] ) ) {
			return null;
		}
		$status = array(
			'known'     => (bool) $data['known'],
			'linked'    => ! empty( $data['linked'] ),
			'brandName' => isset( $data['brandName'] ) && is_string( $data['brandName'] ) ? $data['brandName'] : null,
		);
		// A key Svoista does not know yet is asked again on the next visit, so a fix shows at once.
		if ( $status['known'] ) {
			set_transient( self::STATUS_TRANSIENT, $status, 10 * MINUTE_IN_SECONDS );
		}
		return $status;
	}

	// ---------------------------------------------------------------------------------------------
	// Settings page: WooCommerce → Svoista.

	/**
	 * The page under WooCommerce.
	 */
	public static function admin_menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Svoista', 'svoista-for-woocommerce' ),
			__( 'Svoista', 'svoista-for-woocommerce' ),
			'manage_woocommerce',
			self::PAGE_SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * The store key setting.
	 */
	public static function register_settings() {
		register_setting(
			'svoista_wc',
			self::OPTION_KEY,
			array(
				'type'              => 'string',
				'sanitize_callback' => array( __CLASS__, 'sanitize_key_option' ),
				'default'           => '',
			)
		);
	}

	/**
	 * Keep a well-formed key, or say what is wrong and keep the old one.
	 *
	 * @param mixed $value Submitted key.
	 * @return string
	 */
	public static function sanitize_key_option( $value ) {
		$key = strtolower( trim( sanitize_text_field( (string) $value ) ) );
		if ( '' === $key || self::valid_key( $key ) ) {
			return $key;
		}
		add_settings_error(
			self::OPTION_KEY,
			'svoista_wc_bad_key',
			__( 'This does not look like a Svoista store key. Copy it again from the message Svoista sent you.', 'svoista-for-woocommerce' )
		);
		return (string) get_option( self::OPTION_KEY, '' );
	}

	/**
	 * «Settings» beside the plugin in the plugin list.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		$url = admin_url( 'admin.php?page=' . self::PAGE_SLUG );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'svoista-for-woocommerce' ) . '</a>' );
		return $links;
	}

	/**
	 * The settings page: the key, whether Svoista knows the store, and its orders from Svoista.
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$key    = self::key();
		$status = self::status();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Svoista', 'svoista-for-woocommerce' ); ?></h1>
			<?php settings_errors( self::OPTION_KEY ); ?>

			<?php self::render_status( $key, $status ); ?>

			<form method="post" action="options.php">
				<?php settings_fields( 'svoista_wc' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="svoista_wc_key"><?php esc_html_e( 'Store key', 'svoista-for-woocommerce' ); ?></label></th>
						<td>
							<input type="text" class="regular-text code" id="svoista_wc_key" name="<?php echo esc_attr( self::OPTION_KEY ); ?>" value="<?php echo esc_attr( (string) get_option( self::OPTION_KEY, '' ) ); ?>" autocomplete="off" spellcheck="false" />
							<p class="description"><?php esc_html_e( 'Svoista sends you this key when your store is added. It only names your store to Svoista.', 'svoista-for-woocommerce' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>

			<?php
			if ( $key ) {
				self::render_orders();
			}
			?>

			<h2><?php esc_html_e( 'What the plugin sends', 'svoista-for-woocommerce' ); ?></h2>
			<p style="max-width: 720px;"><?php esc_html_e( 'When a shopper who came from Svoista places an order and it is paid, the plugin sends Svoista the order number, total, currency and Svoista’s referral code. If the order is later cancelled or refunded, it tells Svoista to take it back. It does not read or send anything about your customers. Orders without a Svoista visit are never sent. To stop, deactivate the plugin.', 'svoista-for-woocommerce' ); ?></p>
			<p><?php esc_html_e( 'Questions: support@svoista.com', 'svoista-for-woocommerce' ); ?></p>
		</div>
		<?php
	}

	/**
	 * One line that says where the store stands.
	 *
	 * @param string     $key    Store key.
	 * @param array|null $status Svoista's answer.
	 */
	private static function render_status( $key, $status ) {
		if ( ! $key ) {
			$class   = 'notice-info';
			$message = __( 'Enter the store key Svoista sent you to start counting orders from Svoista.', 'svoista-for-woocommerce' );
		} elseif ( null === $status ) {
			$class   = 'notice-warning';
			$message = __( 'Svoista could not be reached just now. Orders are still kept and will be reported.', 'svoista-for-woocommerce' );
		} elseif ( ! $status['known'] ) {
			$class   = 'notice-error';
			$message = __( 'Svoista does not recognise this store key. Check it, or write to support@svoista.com.', 'svoista-for-woocommerce' );
		} elseif ( ! $status['linked'] ) {
			$class   = 'notice-success';
			$message = __( 'Connected. We will link the store to your brand on Svoista shortly. Orders that arrive meanwhile are kept and counted once it is linked.', 'svoista-for-woocommerce' );
		} else {
			$class = 'notice-success';
			/* translators: %s: the brand's name on Svoista. */
			$message = sprintf( __( 'Connected. Brand on Svoista: %s', 'svoista-for-woocommerce' ), (string) $status['brandName'] );
		}
		echo '<div class="notice inline ' . esc_attr( $class ) . '"><p>' . esc_html( $message ) . '</p></div>';
	}

	/**
	 * The latest orders that came from a Svoista visit.
	 */
	private static function render_orders() {
		$orders = wc_get_orders(
			array(
				'limit'      => 20,
				'orderby'    => 'date',
				'order'      => 'DESC',
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- 20 orders, admin page only.
					array(
						'key'     => self::META_CLICK,
						'compare' => 'EXISTS',
					),
				),
			)
		);
		?>
		<h2><?php esc_html_e( 'Orders from Svoista', 'svoista-for-woocommerce' ); ?></h2>
		<?php if ( empty( $orders ) ) : ?>
			<p><?php esc_html_e( 'No orders from Svoista yet. They appear here once a shopper who came from Svoista places an order.', 'svoista-for-woocommerce' ); ?></p>
		<?php else : ?>
			<table class="widefat striped" style="max-width: 900px;">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Date', 'svoista-for-woocommerce' ); ?></th>
						<th><?php esc_html_e( 'Order', 'svoista-for-woocommerce' ); ?></th>
						<th><?php esc_html_e( 'Total', 'svoista-for-woocommerce' ); ?></th>
						<th><?php esc_html_e( 'Status', 'svoista-for-woocommerce' ); ?></th>
					</tr>
				</thead>
				<tbody>
				<?php foreach ( $orders as $order ) : ?>
					<?php
					if ( $order->get_meta( self::META_CANCELLED ) ) {
						$state = __( 'Taken back', 'svoista-for-woocommerce' );
					} elseif ( $order->get_meta( self::META_REPORTED ) ) {
						$state = __( 'Reported to Svoista', 'svoista-for-woocommerce' );
					} else {
						$state = __( 'Reported once paid', 'svoista-for-woocommerce' );
					}
					$created = $order->get_date_created();
					?>
					<tr>
						<td><?php echo esc_html( $created ? $created->date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) : '' ); ?></td>
						<td><a href="<?php echo esc_url( $order->get_edit_order_url() ); ?>">#<?php echo esc_html( $order->get_order_number() ); ?></a></td>
						<td><?php echo wp_kses_post( wc_price( $order->get_total(), array( 'currency' => $order->get_currency() ) ) ); ?></td>
						<td><?php echo esc_html( $state ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
		<?php
	}
}
