<?php
/**
 * Cash-on-delivery risk check at checkout (classic and block checkout).
 *
 * Only cash-on-delivery orders are checked, only the buyer's phone number is
 * sent, and a check that cannot be made never blocks an order: it is written
 * on the order so the merchant sees it was not checked. What a risky result
 * does is the merchant's choice:
 *  - block: cash on delivery is refused at checkout (the buyer can pay otherwise);
 *  - warn:  the order goes through, with an admin alert and an order note;
 *  - flag:  the order goes through with the result on the order only.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Risk;

use BulCommerce\Shipping\Transport\HttpTransport;
use BulCommerce\Shipping\Transport\WpHttpTransport;
use BulCommerce\Support\Alerts;

final class RiskCheck {

	public const OPTION      = 'bulcom_risk';
	public const META        = '_bulcom_risk';
	public const REPORT_HOOK = 'bulcom_risk_report_shipment';

	private static ?HttpTransport $transport = null;

	private ?RiskResult $pending = null;

	/** Tests can replace the HTTP transport. */
	public static function use_transport( ?HttpTransport $transport ): void {
		self::$transport = $transport;
	}

	public static function settings(): array {
		$stored = get_option( self::OPTION, array() );
		return array_merge(
			array(
				'enabled'         => 'no',
				'api_key'         => '',
				'action'          => 'warn',
				'min_undelivered' => '2',
				'min_percent'     => '30',
				'report'          => 'yes',
			),
			is_array( $stored ) ? $stored : array()
		);
	}

	public static function sanitize( $input ): array {
		$input   = is_array( $input ) ? $input : array();
		$current = self::settings();
		$key     = trim( sanitize_text_field( (string) ( $input['api_key'] ?? '' ) ) );
		return array(
			'enabled'         => \BulCommerce\Settings::ticked( $input['enabled'] ?? '' ) ? 'yes' : 'no',
			'api_key'         => '' === $key ? (string) $current['api_key'] : $key, // empty keeps the stored key
			'action'          => in_array( $input['action'] ?? '', array( 'block', 'warn', 'flag' ), true ) ? (string) $input['action'] : 'warn',
			'min_undelivered' => (string) max( 1, min( 100, absint( $input['min_undelivered'] ?? 2 ) ) ),
			'min_percent'     => (string) max( 0, min( 100, absint( $input['min_percent'] ?? 30 ) ) ),
			'report'          => \BulCommerce\Settings::ticked( $input['report'] ?? '' ) ? 'yes' : 'no',
		);
	}

	public static function enabled(): bool {
		$settings = self::settings();
		return 'yes' === $settings['enabled'] && '' !== $settings['api_key'];
	}

	public function register(): void {
		// After every other checkout validation, so no call is made while the buyer still has fields to fix.
		add_action( 'woocommerce_after_checkout_validation', array( $this, 'classic_validation' ), 100, 2 );
		add_action( 'woocommerce_checkout_create_order', array( $this, 'attach' ), 20 );
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'classic_processed' ), 20, 3 );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( $this, 'blocks' ), 20, 2 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'announce' ), 20 );
		add_action( 'bulcommerce_waybill_created', array( $this, 'queue_report' ), 10, 2 );
		add_action( self::REPORT_HOOK, array( $this, 'report' ) );
		add_action( 'admin_init', array( $this, 'register_setting' ) );
		add_action( 'admin_post_bulcom_risk_recheck', array( $this, 'recheck' ) );
		add_action( 'add_meta_boxes', array( $this, 'add_box' ) );
		add_filter( 'option_page_capability_bulcom_risk_group', static fn() => 'manage_woocommerce' );
	}

	public function register_setting(): void {
		register_setting(
			'bulcom_risk_group',
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( self::class, 'sanitize' ),
			)
		);
	}

	public function check( string $phone ): RiskResult {
		$settings = self::settings();
		$mobile   = NepostopClient::mobile( $phone );
		$cache    = null !== $mobile ? 'bulcom_risk_' . md5( $mobile . '|' . $settings['min_undelivered'] . '|' . $settings['min_percent'] ) : '';
		if ( '' !== $cache ) {
			$cached = get_transient( $cache );
			if ( is_array( $cached ) ) {
				return RiskResult::from_array( $cached );
			}
		}
		// Each check asks НепоСтоп with the shop's key: a visitor gets a buyer's share of them and the site a busy
		// day's, so nobody can read out delivery records or use up the key. Beyond that: not checked.
		$session = function_exists( 'WC' ) && WC()->session ? (string) WC()->session->get_customer_id() : '';
		if ( ! \BulCommerce\Support\RateLimit::hit(
			array(
				'risk:session:' . $session                                  => 10,
				'risk:ip:' . \BulCommerce\Support\RateLimit::client_ip() => 20,
				'risk:all'                                                  => 500,
			)
		) ) {
			return new RiskResult( RiskResult::UNKNOWN, (string) $mobile, 0, 0, 0, 0, __( 'too many checks in a short time', 'bulcommerce' ), time() );
		}
		$client = new NepostopClient( self::$transport ?? new WpHttpTransport(), (string) $settings['api_key'] );
		$result = $client->check( $phone, new RiskPolicy( (int) $settings['min_undelivered'], (int) $settings['min_percent'] ) );
		if ( '' !== $cache && RiskResult::UNKNOWN !== $result->verdict ) {
			set_transient( $cache, $result->to_array(), HOUR_IN_SECONDS ); // a failed check is retried next time
		}
		if ( RiskResult::UNKNOWN === $result->verdict && function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->warning( 'Cash-on-delivery risk check not made: ' . $result->error, array( 'source' => 'bulcommerce-risk' ) );
		}
		return $result;
	}

	/**
	 * Whether this telephone is refused cash on delivery, for a checkout that has to ask outside the
	 * WooCommerce hooks above (FluentCart's gateway gate). The lookup is cached, so asking costs
	 * nothing once the number has been looked up in this request.
	 */
	public function refuses_cod( string $phone ): bool {
		return '' !== trim( $phone ) && self::blocks_cod( $this->check( $phone ) );
	}

	private static function blocks_cod( RiskResult $result ): bool {
		return RiskResult::RISKY === $result->verdict && 'block' === self::settings()['action'];
	}

	private static function refusal(): string {
		return __( 'Cash on delivery is not available for this order. Please choose another payment method.', 'bulcommerce' );
	}

	/**
	 * @param array     $data
	 * @param \WP_Error $errors
	 */
	public function classic_validation( $data, $errors ): void {
		$this->pending = null;
		if ( ! self::enabled() || 'cod' !== ( $data['payment_method'] ?? '' ) || ! $errors instanceof \WP_Error || $errors->has_errors() ) {
			return; // no call while the buyer still has other fields to fix
		}
		$this->pending = $this->check( (string) ( $data['billing_phone'] ?? '' ) );
		if ( self::blocks_cod( $this->pending ) ) {
			$errors->add( 'validation', self::refusal(), array( 'id' => 'payment_method' ) );
		}
	}

	/** @param \WC_Order $order */
	public function attach( $order ): void {
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		if ( $this->pending ) {
			$order->update_meta_data( self::META, $this->pending->to_array() );
		} else {
			// Not checked this time (e.g. paid by card after a failed cash-on-delivery attempt).
			$order->delete_meta_data( self::META );
			$order->delete_meta_data( '_bulcom_risk_noted' );
		}
	}

	/** @param \WC_Order|null $order */
	public function classic_processed( $order_id, $posted = array(), $order = null ): void {
		$order = $order instanceof \WC_Order ? $order : wc_get_order( $order_id );
		if ( $order instanceof \WC_Order ) {
			$this->announce( $order );
		}
		$this->pending = null;
	}

	/**
	 * @param \WC_Order        $order
	 * @param \WP_REST_Request $request
	 */
	public function blocks( $order, $request ): void {
		$method = $request instanceof \WP_REST_Request ? (string) ( $request['payment_method'] ?? '' ) : '';
		if ( ! $order instanceof \WC_Order || ( $request instanceof \WP_REST_Request && 'POST' !== $request->get_method() ) ) {
			return; // only "Place order", not the draft updates while the buyer fills in the form
		}
		if ( ! self::enabled() || 'cod' !== ( '' !== $method ? $method : $order->get_payment_method() ) ) {
			$order->delete_meta_data( self::META );
			$order->delete_meta_data( '_bulcom_risk_noted' );
			return;
		}
		$previous = $order->get_meta( self::META );
		if ( is_array( $previous ) && RiskResult::UNKNOWN !== ( $previous['verdict'] ?? '' ) && ( $previous['phone'] ?? '' ) === NepostopClient::mobile( (string) $order->get_billing_phone() ) && ( time() - (int) ( $previous['checked_at'] ?? 0 ) ) < HOUR_IN_SECONDS ) {
			$result = RiskResult::from_array( $previous ); // the Store API updates the draft order several times per checkout
		} else {
			$result = null;
		}
		$result ??= $this->check( (string) $order->get_billing_phone() );
		$order->update_meta_data( self::META, $result->to_array() );
		if ( self::blocks_cod( $result ) ) {
			throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( 'bulcom_cod_risk', esc_html( self::refusal() ), 400 );
		}
	}

	/** Order note always; an admin alert for a risky order when the merchant chose "warn". */
	public function announce( $order ): void {
		if ( ! $order instanceof \WC_Order || ! is_array( $order->get_meta( self::META ) ) || $order->get_meta( '_bulcom_risk_noted' ) ) {
			return;
		}
		$result = RiskResult::from_array( $order->get_meta( self::META ) );
		$order->add_order_note( '[BulCommerce] ' . __( 'Cash-on-delivery risk check (НепоСтоп):', 'bulcommerce' ) . ' ' . $result->summary() );
		$order->update_meta_data( '_bulcom_risk_noted', 'yes' );
		$order->save();
		if ( RiskResult::RISKY === $result->verdict && 'warn' === self::settings()['action'] ) {
			Alerts::raise( sprintf( /* translators: %s: summary */ __( 'Cash-on-delivery order from a phone with parcels not collected: %s Confirm with the customer before shipping.', 'bulcommerce' ), $result->summary() ), $order );
		}
	}

	/**
	 * Report the shipment in the background, so creating a waybill never waits for this service.
	 *
	 * The order is whichever shop's it is: a FluentCart parcel that was paid on delivery adds to the
	 * shared history exactly as a WooCommerce one does, or the shop that sells through both would be
	 * reporting half of what it ships and reading the other half from everyone else.
	 *
	 * @param mixed $order
	 */
	public function queue_report( $order, $waybill ): void {
		$order = \BulCommerce\Orders\SaleOrders::of( $order );
		if ( ! self::enabled() || 'yes' !== self::settings()['report'] || ! $order || 'cash_on_delivery' !== $order->payment_kind() ) {
			return;
		}
		$args = array(
			'order_id' => $order->get_id(),
			'shop'     => $order->shop(),
			'number'   => (string) $waybill->number,
		);
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::REPORT_HOOK, array( $args ), 'bulcommerce' );
			return;
		}
		$this->report( $args );
	}

	public function report( $args ): void {
		// Read again here, not only when the job was queued: a merchant who creates a waybill and then
		// switches the add-on (or just the reporting) off would still have had the buyer's phone number
		// leave the site, because the work was already on its way.
		if ( ! self::enabled() || 'yes' !== ( self::settings()['report'] ?? '' ) ) {
			return;
		}
		$shop  = \BulCommerce\Store::FLUENT === ( $args['shop'] ?? '' ) ? \BulCommerce\Store::FLUENT : \BulCommerce\Store::WOO;
		$order = \BulCommerce\Orders\SaleOrders::find( (int) ( $args['order_id'] ?? 0 ), $shop );
		if ( ! $order ) {
			return;
		}
		$phone  = (string) ( $order->buyer_address()['phone'] ?? '' );
		$client = new NepostopClient( self::$transport ?? new WpHttpTransport(), (string) self::settings()['api_key'] );
		$error  = $client->report_shipment( $phone, (string) ( $args['number'] ?? '' ) );
		if ( null !== $error ) {
			$order->add_order_note( '[BulCommerce] ' . sprintf( /* translators: %s: error */ __( 'The shipment was not reported to НепоСтоп: %s', 'bulcommerce' ), $error ) );
		}
	}

	public function add_box(): void {
		$screens = array( 'shop_order' );
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$screens[] = wc_get_page_screen_id( 'shop-order' );
		}
		foreach ( array_unique( $screens ) as $screen ) {
			add_meta_box( 'bulcom-risk', __( 'Cash-on-delivery risk', 'bulcommerce' ), array( $this, 'render_box' ), $screen, 'side', 'default' );
		}
	}

	/** @param \WP_Post|\WC_Order $object */
	public function render_box( $object ): void {
		$order = $object instanceof \WC_Order ? $object : wc_get_order( $object->ID );
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		$data = $order->get_meta( self::META );
		if ( is_array( $data ) ) {
			$result = RiskResult::from_array( $data );
			$color  = RiskResult::RISKY === $result->verdict ? '#b32d2e' : ( RiskResult::UNKNOWN === $result->verdict ? '#996800' : '#008a20' );
			echo '<p style="color:' . esc_attr( $color ) . '"><strong>' . esc_html( $result->summary() ) . '</strong></p>';
			if ( $result->checked_at ) {
				echo '<p class="description">' . esc_html( sprintf( /* translators: 1: phone, 2: date */ __( '%1$s, checked %2$s', 'bulcommerce' ), $result->phone, wp_date( 'd.m.Y H:i', $result->checked_at ) ) ) . '</p>';
			}
		} else {
			echo '<p>' . esc_html__( 'Not checked.', 'bulcommerce' ) . '</p>';
		}
		if ( self::enabled() ) {
			echo '<p><a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=bulcom_risk_recheck&order_id=' . $order->get_id() ), 'bulcom_risk_recheck_' . $order->get_id() ) ) . '">' . esc_html__( 'Check now', 'bulcommerce' ) . '</a></p>';
		}
	}

	public function recheck(): void {
		$order_id = absint( $_GET['order_id'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified next
		check_admin_referer( 'bulcom_risk_recheck_' . $order_id );
		if ( ! current_user_can( 'edit_shop_orders' ) && ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'bulcommerce' ), 403 );
		}
		$order = wc_get_order( $order_id );
		if ( $order instanceof \WC_Order ) {
			$mobile = NepostopClient::mobile( (string) $order->get_billing_phone() );
			if ( null !== $mobile ) {
				$settings = self::settings();
				delete_transient( 'bulcom_risk_' . md5( $mobile . '|' . $settings['min_undelivered'] . '|' . $settings['min_percent'] ) );
			}
			$result = $this->check( (string) $order->get_billing_phone() );
			$order->update_meta_data( self::META, $result->to_array() );
			$order->add_order_note( '[BulCommerce] ' . __( 'Cash-on-delivery risk check (НепоСтоп):', 'bulcommerce' ) . ' ' . $result->summary() );
			$order->save();
		}
		wp_safe_redirect( wp_get_referer() ?: admin_url() );
		exit;
	}

	/** Settings section, rendered on the BulCommerce settings screen. */
	public static function render_settings(): void {
		$s    = self::settings();
		$name = static fn( string $key ): string => self::OPTION . '[' . $key . ']';
		?>
		<h2 id="risk"><?php esc_html_e( 'Cash-on-delivery risk check', 'bulcommerce' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Checks the buyer\'s phone number with НепоСтоп (nepostop.com), a free Bulgarian service with the delivery history of Speedy and Econt parcels, before a cash-on-delivery order. Only the phone number is sent (and the waybill number, if reporting is on). Create a free account and an API key at nepostop.com, and mention the check in your privacy policy.', 'bulcommerce' ); ?></p>
		<form method="post" action="options.php">
			<?php settings_fields( 'bulcom_risk_group' ); ?>
			<table class="form-table" role="presentation">
				<tr><th><?php esc_html_e( 'Enable', 'bulcommerce' ); ?></th><td><label><input type="checkbox" name="<?php echo esc_attr( $name( 'enabled' ) ); ?>" value="yes" <?php checked( 'yes', $s['enabled'] ); ?>> <?php esc_html_e( 'Check cash-on-delivery orders', 'bulcommerce' ); ?></label></td></tr>
				<tr><th><label for="bulcom-risk-key"><?php esc_html_e( 'API key', 'bulcommerce' ); ?></label></th><td><input id="bulcom-risk-key" class="regular-text" type="password" autocomplete="new-password" name="<?php echo esc_attr( $name( 'api_key' ) ); ?>" value="" placeholder="<?php echo esc_attr( $s['api_key'] ? __( '(saved - leave empty to keep)', 'bulcommerce' ) : '' ); ?>"></td></tr>
				<tr><th><?php esc_html_e( 'A phone is risky with', 'bulcommerce' ); ?></th><td>
					<?php
					printf(
						/* translators: 1: count input, 2: percent input */
						esc_html__( 'at least %1$s parcels not collected and at least %2$s%% of its parcels not collected', 'bulcommerce' ),
						'<input type="number" min="1" max="100" class="small-text" name="' . esc_attr( $name( 'min_undelivered' ) ) . '" value="' . esc_attr( $s['min_undelivered'] ) . '">',
						'<input type="number" min="0" max="100" class="small-text" name="' . esc_attr( $name( 'min_percent' ) ) . '" value="' . esc_attr( $s['min_percent'] ) . '">'
					);
					?>
				</td></tr>
				<tr><th><?php esc_html_e( 'For a risky phone', 'bulcommerce' ); ?></th><td>
					<select name="<?php echo esc_attr( $name( 'action' ) ); ?>">
						<option value="flag" <?php selected( 'flag', $s['action'] ); ?>><?php esc_html_e( 'only show the result on the order', 'bulcommerce' ); ?></option>
						<option value="warn" <?php selected( 'warn', $s['action'] ); ?>><?php esc_html_e( 'accept the order and alert me', 'bulcommerce' ); ?></option>
						<option value="block" <?php selected( 'block', $s['action'] ); ?>><?php esc_html_e( 'refuse cash on delivery (the buyer can pay another way)', 'bulcommerce' ); ?></option>
					</select>
					<p class="description"><?php esc_html_e( 'If the check cannot be made (service unavailable, invalid key), the order is always accepted and the order shows it was not checked.', 'bulcommerce' ); ?></p>
				</td></tr>
				<tr><th><?php esc_html_e( 'Report shipments', 'bulcommerce' ); ?></th><td><label><input type="checkbox" name="<?php echo esc_attr( $name( 'report' ) ); ?>" value="yes" <?php checked( 'yes', $s['report'] ); ?>> <?php esc_html_e( 'Send the phone and waybill number of cash-on-delivery shipments to НепоСтоп, so their outcome adds to the shared history', 'bulcommerce' ); ?></label></td></tr>
			</table>
			<?php submit_button(); ?>
		</form>
		<?php
	}
}
