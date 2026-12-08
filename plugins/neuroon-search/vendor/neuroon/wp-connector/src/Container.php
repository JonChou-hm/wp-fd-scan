<?php

namespace Neuroon\Connector;

defined( 'ABSPATH' ) || exit;

final class Container {
	private static $instance;

	private $services  = array();
	private $factories = array();

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->register_defaults();
		}
		return self::$instance;
	}

	public static function reset(): void {
		self::$instance = null;
	}

	public function set( string $id, $service ): void {
		$this->services[ $id ] = $service;
	}

	public function get( string $id ) {
		if ( ! array_key_exists( $id, $this->services ) ) {
			if ( ! isset( $this->factories[ $id ] ) ) {
				throw new \OutOfBoundsException( 'unknown connector service ' . esc_html( $id ) );
			}
			$this->services[ $id ] = ( $this->factories[ $id ] )( $this );
		}
		return $this->services[ $id ];
	}

	private function register_defaults(): void {
		$this->factories['clock']    = static function () {
			return new Support\SystemClock();
		};
		$this->factories['registry'] = static function () {
			return new Registry\Registry();
		};
		$this->factories['connection']           = static function ( Container $c ) {
			return new Connection\Connection( $c->get( 'registry' ) );
		};
		$this->factories['connection.migration'] = static function ( Container $c ) {
			return new Connection\ConnectionMigration( $c->get( 'connection' ), $c->get( 'clock' ) );
		};
		$this->factories['gateway']         = static function () {
			return new Transport\WpHttpGateway();
		};
		$this->factories['scheduler']       = static function () {
			return new Transport\ActionSchedulerScheduler();
		};
		$this->factories['request_factory'] = static function ( Container $c ) {
			return new Transport\RequestFactory( $c->get( 'connection' ), $c->get( 'registry' ) );
		};
		$this->factories['sender']          = static function ( Container $c ) {
			return new Transport\Sender( $c->get( 'connection' ), $c->get( 'request_factory' ), $c->get( 'gateway' ) );
		};
		$this->factories['capabilities'] = static function ( Container $c ) {
			return new Capabilities\Capabilities( $c->get( 'connection' ), $c->get( 'sender' ), $c->get( 'clock' ), $c->get( 'scheduler' ) );
		};
		$this->factories['merchant_relay']  = static function ( Container $c ) {
			return new Consent\MerchantRelay( $c->get( 'sender' ) );
		};
		$this->factories['merchant_switch'] = static function ( Container $c ) {
			return new Consent\MerchantSwitch( $c->get( 'connection' ), $c->get( 'merchant_relay' ), $c->get( 'scheduler' ), $c->get( 'clock' ) );
		};
		$this->factories['banner']          = static function () {
			return new Consent\Banner();
		};
		$this->factories['consent']         = static function ( Container $c ) {
			return new Consent\Consent( $c->get( 'merchant_switch' ), $c->get( 'banner' ) );
		};
		$this->factories['identity']        = static function ( Container $c ) {
			return new Identity\Identity( $c->get( 'merchant_switch' ), $c->get( 'banner' ) );
		};
		$this->factories['pending_facts'] = static function ( Container $c ) {
			global $wpdb;
			return new Store\PendingFactsStore( $wpdb, $c->get( 'clock' ) );
		};
		$this->factories['fact_registry'] = static function () {
			return new Tracker\FactRegistry();
		};
		$this->factories['schema_guard']  = static function () {
			return new Contracts\SchemaGuard( dirname( __DIR__ ) . '/contracts' );
		};
		$this->factories['channel']       = static function ( Container $c ) {
			return new Transport\ChannelState( $c->get( 'connection' ), $c->get( 'clock' ) );
		};
		$this->factories['client']        = static function ( Container $c ) {
			return new Transport\Client( $c->get( 'fact_registry' ), $c->get( 'scheduler' ), $c->get( 'clock' ) );
		};
		$this->factories['deliverer']     = static function ( Container $c ) {
			return new Transport\Deliverer( $c->get( 'fact_registry' ), $c->get( 'sender' ), $c->get( 'schema_guard' ), $c->get( 'merchant_switch' ), $c->get( 'capabilities' ), $c->get( 'channel' ), $c->get( 'client' ), $c->get( 'scheduler' ), $c->get( 'clock' ), $c->get( 'gates' ) );
		};
		$this->factories['sweeper']       = static function ( Container $c ) {
			return new Transport\Sweeper( $c->get( 'fact_registry' ), $c->get( 'pending_facts' ), $c->get( 'client' ), $c->get( 'scheduler' ), $c->get( 'clock' ), $c->get( 'connection' ), $c->get( 'channel' ) );
		};
		$this->factories['gates']   = static function () {
			return Tracker\Gates::standard();
		};
		$this->factories['tracker']       = static function ( Container $c ) {
			return new Tracker\Tracker( $c->get( 'fact_registry' ), $c->get( 'connection' ), $c->get( 'merchant_switch' ), $c->get( 'capabilities' ), $c->get( 'registry' ), $c->get( 'client' ), $c->get( 'gates' ) );
		};
		$this->factories['order_gateway']  = static function () {
			return new Orders\WcOrderGateway();
		};
		$this->factories['payment_state']  = static function ( Container $c ) {
			return new Orders\PaymentState( $c->get( 'order_gateway' ), $c->get( 'clock' ) );
		};
		$this->factories['order_snapshot'] = static function ( Container $c ) {
			return new Orders\OrderSnapshot( $c->get( 'identity' ), $c->get( 'consent' ), $c->get( 'clock' ) );
		};
		$this->factories['order_payloads'] = static function ( Container $c ) {
			return new Orders\OrderPayloads( $c->get( 'identity' ), $c->get( 'order_snapshot' ), $c->get( 'payment_state' ), new Orders\OrderLines() );
		};
		$this->factories['order_placed']   = static function ( Container $c ) {
			$states = new Orders\OrderStateStore( $c->get( 'order_gateway' ), $c->get( 'connection' ), $c->get( 'clock' ), '_nrn_fact_' );
			return new Orders\OrderPlacedFact( $c->get( 'order_gateway' ), $states, $c->get( 'order_payloads' ), $c->get( 'payment_state' ), $c->get( 'order_snapshot' ) );
		};
		$this->factories['order_paid']     = static function ( Container $c ) {
			$states = new Orders\OrderStateStore( $c->get( 'order_gateway' ), $c->get( 'connection' ), $c->get( 'clock' ), '_nrn_paid_' );
			return new Orders\OrderPaidFact( $c->get( 'order_gateway' ), $states, $c->get( 'order_payloads' ), $c->get( 'payment_state' ) );
		};
		$this->factories['refund_payloads'] = static function () {
			return new Orders\RefundPayloads();
		};
		$this->factories['order_refunded']  = static function ( Container $c ) {
			$refunds = new Orders\WcOrderGateway( 'shop_order_refund' );
			$states  = new Orders\OrderStateStore( $refunds, $c->get( 'connection' ), $c->get( 'clock' ), '_nrn_refund_' );
			return new Orders\OrderRefundedFact( $refunds, $states, $c->get( 'refund_payloads' ), $c->get( 'order_gateway' ) );
		};
		$this->factories['order_facts'] = static function ( Container $c ) {
			return new Backfill\OrderFacts( $c->get( 'order_placed' ), $c->get( 'order_paid' ), $c->get( 'order_refunded' ), $c->get( 'payment_state' ) );
		};
		$this->factories['order_pass'] = static function ( Container $c ) {
			return new Backfill\OrderPass( $c->get( 'order_gateway' ), $c->get( 'order_facts' ) );
		};
		$this->factories['history_state'] = static function ( Container $c ) {
			return new Backfill\HistoryState( $c->get( 'clock' ) );
		};
		$this->factories['order_history'] = static function ( Container $c ) {
			return new Backfill\OrderHistory( $c->get( 'connection' ), $c->get( 'tracker' ), $c->get( 'order_facts' ), $c->get( 'order_pass' ), $c->get( 'channel' ), $c->get( 'scheduler' ), $c->get( 'history_state' ) );
		};
		$this->factories['history_actions'] = static function ( Container $c ) {
			return new Admin\HistoryActions( $c->get( 'order_history' ) );
		};
		$this->factories['history_card']    = static function ( Container $c ) {
			return new Admin\HistoryCard( $c->get( 'order_history' ), $c->get( 'merchant_switch' ), $c->get( 'history_actions' ) );
		};
		$this->factories['identification'] = static function ( Container $c ) {
			return new Identity\IdentificationFact(
				$c->get( 'pending_facts' ),
				new State\PendingRowStateStore( $c->get( 'pending_facts' ), $c->get( 'connection' ), 'commerce.shopper.identified' ),
				$c->get( 'connection' ),
				$c->get( 'identity' ),
				$c->get( 'consent' ),
				$c->get( 'clock' )
			);
		};
		$this->factories['cart_fact'] = static function ( Container $c ) {
			return new Cart\CartFact(
				$c->get( 'pending_facts' ),
				new State\PendingRowStateStore( $c->get( 'pending_facts' ), $c->get( 'connection' ), 'commerce.cart.updated' ),
				$c->get( 'connection' ),
				$c->get( 'identity' ),
				$c->get( 'consent' ),
				$c->get( 'registry' ),
				$c->get( 'clock' )
			);
		};
		$this->factories['deliveries'] = static function ( Container $c ) {
			return new Admin\Deliveries( $c->get( 'fact_registry' ), $c->get( 'tracker' ), $c->get( 'channel' ), $c->get( 'capabilities' ) );
		};
		$this->factories['privacy'] = static function ( Container $c ) {
			return new Privacy\Privacy(
				$c->get( 'connection' ),
				new Privacy\Relay( $c->get( 'sender' ), $c->get( 'schema_guard' ), $c->get( 'identity' ), $c->get( 'clock' ) ),
				new Privacy\PendingPurge( $c->get( 'pending_facts' ), $c->get( 'connection' ) )
			);
		};
		$this->factories['reconciler'] = static function ( Container $c ) {
			return new Reconciliation\Reconciler( $c->get( 'order_gateway' ), $c->get( 'connection' ), $c->get( 'tracker' ), $c->get( 'sender' ), $c->get( 'schema_guard' ), $c->get( 'channel' ), $c->get( 'scheduler' ), $c->get( 'merchant_switch' ), $c->get( 'clock' ) );
		};
		$this->factories['cookie_jar']       = static function () {
			return new Identity\PhpCookieJar();
		};
		$this->factories['response_headers'] = static function () {
			return new Support\PhpResponseHeaders();
		};
		$this->factories['visitor_cookie']   = static function ( Container $c ) {
			return new Identity\VisitorCookie( $c->get( 'identity' ), $c->get( 'merchant_switch' ), $c->get( 'banner' ), $c->get( 'cookie_jar' ), $c->get( 'clock' ) );
		};
		$this->factories['visitor_endpoint'] = static function ( Container $c ) {
			return new Identity\VisitorEndpoint( $c->get( 'visitor_cookie' ), $c->get( 'response_headers' ) );
		};
		$this->factories['cookie_info']      = static function () {
			return new Identity\CookieInfo();
		};
		$this->factories['widget_bridge']    = static function ( Container $c ) {
			return new Identity\WidgetBridge( $c->get( 'identity' ) );
		};
		$this->factories['policy_text'] = static function () {
			return new Privacy\PolicyText();
		};
		$this->factories['lifecycle'] = static function ( Container $c ) {
			return new Lifecycle\Lifecycle( new Lifecycle\WpPluginCatalog(), $c->get( 'merchant_switch' ), $c->get( 'scheduler' ), new Lifecycle\WpCleaner() );
		};
		$this->factories['verifier'] = static function ( Container $c ) {
			return new Connection\Verifier( $c->get( 'gateway' ), $c->get( 'connection' ) );
		};
		$this->factories['admin'] = static function ( Container $c ) {
			$screen = new Admin\Screen( $c->get( 'connection' ), $c->get( 'merchant_switch' ), $c->get( 'capabilities' ), $c->get( 'registry' ), $c->get( 'channel' ) );
			return new Admin\Admin( $screen, new Admin\Actions( $c->get( 'merchant_switch' ), $c->get( 'capabilities' ), $c->get( 'connection' ), $c->get( 'verifier' ), $c->get( 'registry' ), $c->get( 'oauth_revoker' ) ) );
		};
		$this->factories['oauth_metadata'] = static function ( Container $c ) {
			return new Connect\Metadata( $c->get( 'gateway' ) );
		};
		$this->factories['oauth_pending']  = static function ( Container $c ) {
			return new Connect\PendingRequest( $c->get( 'clock' ) );
		};
		$this->factories['oauth_revoker']  = static function ( Container $c ) {
			return new Connect\Revoker( $c->get( 'oauth_metadata' ), $c->get( 'gateway' ), $c->get( 'connection' ) );
		};
		$this->factories['oauth_start']    = static function ( Container $c ) {
			return new Connect\Start( $c->get( 'oauth_metadata' ), $c->get( 'oauth_pending' ), new Connect\Browser( $c->get( 'cookie_jar' ), $c->get( 'response_headers' ) ), $c->get( 'gateway' ), $c->get( 'connection' ), $c->get( 'registry' ) );
		};
		$this->factories['oauth_callback'] = static function ( Container $c ) {
			return new Connect\Callback( $c->get( 'oauth_pending' ), $c->get( 'oauth_metadata' ), $c->get( 'verifier' ), $c->get( 'connection' ), new Connect\Browser( $c->get( 'cookie_jar' ), $c->get( 'response_headers' ) ), $c->get( 'gateway' ) );
		};
		$this->factories['oauth_verification'] = static function ( Container $c ) {
			return new Connect\Verification( $c->get( 'oauth_pending' ) );
		};
		$this->factories['oauth']              = static function ( Container $c ) {
			return new Connect\Module( $c->get( 'oauth_start' ), $c->get( 'oauth_callback' ), $c->get( 'oauth_verification' ) );
		};
		$this->factories['verification_tag'] = static function ( Container $c ) {
			return new Connection\VerificationTag( $c->get( 'connection' ), $c->get( 'registry' ) );
		};
		$this->factories['coexistence_notice'] = static function ( Container $c ) {
			return new Admin\CoexistenceNotice( $c->get( 'registry' ) );
		};
		$this->factories['capture_fact'] = static function ( Container $c ) {
			return new Capture\EnrollmentFact( $c->get( 'pending_facts' ), $c->get( 'connection' ), new State\PendingRowStateStore( $c->get( 'pending_facts' ), $c->get( 'connection' ), Capture\EnrollmentFact::TYPE ) );
		};
		$this->factories['capture_closer'] = static function () {
			return new Capture\PhpResponseCloser();
		};
		$this->factories['capture_after'] = static function ( Container $c ) {
			return new Capture\AfterResponse( $c->get( 'capture_closer' ), $c->get( 'scheduler' ), array( $c->get( 'deliverer' ), 'deliver' ) );
		};
		$this->factories['capture'] = static function ( Container $c ) {
			return new Capture\Capture( $c->get( 'tracker' ), $c->get( 'capture_fact' ), $c->get( 'pending_facts' ), $c->get( 'connection' ), $c->get( 'schema_guard' ), $c->get( 'capture_after' ), Capture\EnrollmentId::key_from_salt( wp_salt( 'auth' ) ), $c->get( 'clock' ) );
		};
	}
}
