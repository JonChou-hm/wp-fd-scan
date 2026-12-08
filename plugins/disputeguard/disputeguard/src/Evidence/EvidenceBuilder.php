<?php
/**
 * Builds the EvidenceResponse for a runtime evidence request.
 *
 * @package DisputeGuard\WooCommerce
 */

namespace DisputeGuard\WooCommerce\Evidence;

use DisputeGuard\WooCommerce\Collect\LoginHistory;
use DisputeGuard\WooCommerce\Events\EventFactory;
use DisputeGuard\WooCommerce\Mapping\Money;
use DisputeGuard\WooCommerce\Mapping\OrderMapper;
use DisputeGuard\WooCommerce\Mapping\PaymentDetector;
use DisputeGuard\WooCommerce\Mapping\ShipmentTracking;
use DisputeGuard\WooCommerce\Mapping\StatusMapper;
use DisputeGuard\WooCommerce\Settings;
use DisputeGuard\WooCommerce\Support\Dates;
use DisputeGuard\WooCommerce\Support\OrderMeta;
use DisputeGuard\WooCommerce\Support\PolicyPages;
use DisputeGuard\WooCommerce\Support\Text;

defined( 'ABSPATH' ) || exit;

/**
 * Composes `order`, `events`, `fields` and `prior_transactions` (docs/connect-protocol.md §4, §7, §8).
 */
class EvidenceBuilder {

	const MAX_BYTES       = 900000; // Stay comfortably under ~1 MB.
	const MAX_EVENTS      = 500;
	const MAX_PRIOR       = 50;
	const PRIOR_DAYS      = 365;
	const POLICY_MAX      = 5000;
	const TERMS_MAX       = 3000;
	const FIELD_MAX       = 5000;
	const DESCRIPTION_MAX = 2000;

	/**
	 * Order mapper.
	 *
	 * @var OrderMapper
	 */
	private $mapper;

	/**
	 * Payment detector.
	 *
	 * @var PaymentDetector
	 */
	private $payments;

	/**
	 * Tracking reader.
	 *
	 * @var ShipmentTracking
	 */
	private $tracking;

	/**
	 * Login history.
	 *
	 * @var LoginHistory
	 */
	private $logins;

	/**
	 * Download history.
	 *
	 * @var DownloadHistory
	 */
	private $downloads;

	/**
	 * Policy pages.
	 *
	 * @var PolicyPages
	 */
	private $policies;

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param OrderMapper      $mapper    Mapper.
	 * @param PaymentDetector  $payments  Payment detector.
	 * @param ShipmentTracking $tracking  Tracking.
	 * @param LoginHistory     $logins    Login history.
	 * @param DownloadHistory  $downloads Downloads.
	 * @param PolicyPages      $policies  Policies.
	 * @param Settings         $settings  Settings.
	 */
	public function __construct( OrderMapper $mapper, PaymentDetector $payments, ShipmentTracking $tracking, LoginHistory $logins, DownloadHistory $downloads, PolicyPages $policies, Settings $settings ) {
		$this->mapper    = $mapper;
		$this->payments  = $payments;
		$this->tracking  = $tracking;
		$this->logins    = $logins;
		$this->downloads = $downloads;
		$this->policies  = $policies;
		$this->settings  = $settings;
	}

	/**
	 * Build the evidence response.
	 *
	 * @param \WC_Order|object     $order   Order.
	 * @param array<string, mixed> $request evidence.requested `data` (dispute, order, requested).
	 * @return array<string, mixed> EvidenceResponse.
	 */
	public function build( $order, array $request = array() ): array {
		$payload = $this->mapper->map( $order );
		$events  = $this->events( $order );
		$prior   = $this->prior_transactions( $order );

		$response = array(
			'order'              => $payload,
			'events'             => $events,
			'fields'             => $this->fields( $order, $payload, $events, $prior ),
			'prior_transactions' => $prior,
		);

		/**
		 * Filters the runtime evidence response.
		 *
		 * @param array     $response EvidenceResponse.
		 * @param \WC_Order $order    Order.
		 * @param array     $request  evidence.requested data.
		 */
		$response = (array) apply_filters( 'disputeguard_evidence_response', $response, $order, $request );

		return $this->enforce_size( $response );
	}

	/**
	 * Activity events for the order and its customer, oldest first.
	 *
	 * @param \WC_Order|object $order Order.
	 * @return array<int, array<string, mixed>>
	 */
	public function events( $order ): array {
		$terms_page = $this->policies->terms_page_id();
		$terms_url  = $this->policies->url( $terms_page );

		$events   = array();
		$events[] = EventFactory::checkout_completed( $order, $terms_url );
		$events[] = EventFactory::terms_acknowledged( $order, $terms_url, $this->policies->version( $terms_page ) );

		if ( $this->settings->enabled( Settings::TOGGLE_ORDER_NOTES ) ) {
			$events[] = EventFactory::checkout_note( $order );
			foreach ( $this->customer_notes( $order ) as $note ) {
				$events[] = EventFactory::customer_note( $order, (int) $note->id, (string) $note->content, $note->date_created );
			}
		}

		foreach ( (array) $order->get_refunds() as $refund ) {
			$events[] = EventFactory::refund( $order, $refund );
		}

		foreach ( $this->tracking->items( $order ) as $item ) {
			$events[] = EventFactory::shipped( $order, $item );
		}

		foreach ( $this->downloads->for_order( $order ) as $download ) {
			$events[] = EventFactory::download(
				(int) $order->get_id(),
				(string) $order->get_billing_email(),
				$download['download_id'],
				$download['timestamp'],
				$download['product_name'],
				$download['file_name'],
				array( 'ip' => $download['ip'] )
			);
		}

		$customer_id = (int) $order->get_customer_id();
		if ( $customer_id > 0 ) {
			$user  = get_userdata( $customer_id );
			$email = $user && ! empty( $user->user_email ) ? (string) $user->user_email : (string) $order->get_billing_email();

			if ( $user && ! empty( $user->user_registered ) ) {
				$events[] = EventFactory::account_created( $customer_id, $email, (string) $user->user_login, (string) $user->user_registered );
			}
			if ( $this->settings->enabled( Settings::TOGGLE_LOGIN_TRACKING ) ) {
				foreach ( $this->logins->get( $customer_id ) as $entry ) {
					$events[] = EventFactory::login( $customer_id, $email, $entry );
				}
			}
		}

		$events = array_values( array_filter( $events ) );
		usort(
			$events,
			static function ( $a, $b ) {
				return strcmp( (string) $a['occurred_at'], (string) $b['occurred_at'] );
			}
		);

		return array_slice( $events, -self::MAX_EVENTS );
	}

	/**
	 * Same shopper's paid, non-refunded orders in the 365 days before this order.
	 *
	 * Guests have no account, so orders are looked up by account, billing email and device id.
	 * The IP address is never a lookup key (shared Wi-Fi, VPNs and carrier NAT would pull in
	 * strangers' orders); it only ranks the matches. Orders that share this order's device id
	 * or IP come first: only those can qualify for Visa Compelling Evidence 3.0.
	 *
	 * @param \WC_Order|object $order Order.
	 * @return array<int, array<string, mixed>>
	 */
	public function prior_transactions( $order ): array {
		$customer_id = (int) $order->get_customer_id();
		$email       = (string) $order->get_billing_email();
		$ip          = (string) $order->get_customer_ip_address();
		$device_id   = (string) $order->get_meta( OrderMeta::DEVICE_ID, true );

		$lookups = array();
		if ( $customer_id > 0 ) {
			$lookups[] = array( 'customer_id' => $customer_id );
		}
		if ( '' !== $email ) {
			$lookups[] = array( 'billing_email' => $email );
		}
		if ( '' !== $device_id ) {
			$clause    = array(
				array(
					'key'   => OrderMeta::DEVICE_ID,
					'value' => $device_id,
				),
			);
			$lookups[] = OrderLocator::hpos_enabled()
				? array( 'meta_query' => $clause ) // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- exact match on one meta key, within a date range, once per dispute.
				: array( OrderLocator::CPT_META_QUERY_VAR => $clause );
		}
		if ( array() === $lookups ) {
			return array();
		}

		$placed = Dates::timestamp( $order->get_date_created() );
		$placed = null === $placed ? time() : $placed;

		$base = array(
			'type'         => 'shop_order',
			'status'       => array_map(
				static function ( $status ) {
					return 'wc-' . $status;
				},
				StatusMapper::paid_statuses()
			),
			'date_created' => ( $placed - self::PRIOR_DAYS * DAY_IN_SECONDS ) . '...' . ( $placed - 1 ),
			'exclude'      => array( (int) $order->get_id() ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- one ID, within one customer's orders and a date range.
			'orderby'      => 'date',
			'order'        => 'DESC',
			'limit'        => self::MAX_PRIOR * 2,
		);

		$candidates = array();
		foreach ( $lookups as $lookup ) {
			foreach ( (array) wc_get_orders( array_merge( $base, $lookup ) ) as $candidate ) {
				$id = is_object( $candidate ) ? (int) $candidate->get_id() : 0;
				if ( 0 === $id || $id === (int) $order->get_id() || isset( $candidates[ $id ] ) ) {
					continue;
				}
				if ( (float) $candidate->get_total_refunded() > 0 ) {
					continue;
				}
				$candidates[ $id ] = $candidate;
			}
		}

		$rank = static function ( $candidate ) use ( $ip, $device_id ): int {
			$shares = ( '' !== $device_id && (string) $candidate->get_meta( OrderMeta::DEVICE_ID, true ) === $device_id )
				|| ( '' !== $ip && (string) $candidate->get_customer_ip_address() === $ip );
			return $shares ? 0 : 1;
		};
		$candidates = array_values( $candidates );
		usort(
			$candidates,
			static function ( $a, $b ) use ( $rank ): int {
				return $rank( $a ) <=> $rank( $b )
					?: (int) Dates::timestamp( $b->get_date_created() ) <=> (int) Dates::timestamp( $a->get_date_created() );
			}
		);

		return array_map( array( $this, 'prior_transaction' ), array_slice( $candidates, 0, self::MAX_PRIOR ) );
	}

	/**
	 * PriorTransaction for one order.
	 *
	 * @param \WC_Order|object $order Order.
	 * @return array<string, mixed>
	 */
	public function prior_transaction( $order ): array {
		$currency = strtolower( (string) $order->get_currency() );
		$payment  = $this->payments->detect( $order );
		$charge   = null;
		foreach ( array( 'charge_id', 'transaction_id', 'payment_intent_id' ) as $key ) {
			if ( ! empty( $payment[ $key ] ) ) {
				$charge = (string) $payment[ $key ];
				break;
			}
		}
		$customer_id = (int) $order->get_customer_id();
		$shipping    = $this->mapper->address( $order, 'shipping' );

		return OrderMapper::without_nulls(
			array(
				'order_external_id'   => (string) $order->get_id(),
				'charge_id'           => $charge,
				'placed_at'           => Dates::iso( $order->get_date_created() ) ?? gmdate( 'Y-m-d\TH:i:s\Z' ),
				'amount'              => Money::to_minor( $order->get_total(), $currency ),
				'currency'            => $currency,
				'customer_email'      => OrderMapper::nullable( $order->get_billing_email() ),
				'customer_account_id' => $customer_id > 0 ? (string) $customer_id : null,
				'ip'                  => OrderMapper::nullable( $order->get_customer_ip_address() ),
				'device_id'           => OrderMapper::nullable( $order->get_meta( OrderMeta::DEVICE_ID, true ) ),
				'shipping_address'    => null !== $shipping ? $shipping : $this->mapper->address( $order, 'billing' ),
				'product_description' => OrderMapper::nullable( Text::truncate( $this->items_summary( $order, false ), 500 ) ),
			)
		);
	}

	/**
	 * Evidence text fields.
	 *
	 * @param \WC_Order|object                 $order   Order.
	 * @param array<string, mixed>             $payload Mapped OrderInput.
	 * @param array<int, array<string, mixed>> $events  Events.
	 * @param array<int, array<string, mixed>> $prior   Prior transactions.
	 * @return array<string, string>
	 */
	public function fields( $order, array $payload, array $events, array $prior = array() ): array {
		$fields = array(
			'product_description'  => Text::truncate( $this->items_summary( $order, true ), self::DESCRIPTION_MAX ),
			'customer_name'        => isset( $payload['customer']['name'] ) ? (string) $payload['customer']['name'] : '',
			'customer_email'       => isset( $payload['customer']['email'] ) ? (string) $payload['customer']['email'] : '',
			'customer_purchase_ip' => isset( $payload['customer']['ip'] ) ? (string) $payload['customer']['ip'] : '',
			'billing_address'      => isset( $payload['billing_address'] ) ? self::format_address( $payload['billing_address'] ) : '',
			'shipping_address'     => isset( $payload['shipping_address'] ) ? self::format_address( $payload['shipping_address'] ) : '',
		);

		$tracking = $this->tracking->items( $order );
		if ( ! empty( $tracking ) ) {
			$carriers = array_unique( array_filter( array_column( $tracking, 'carrier' ) ) );
			$numbers  = array_unique( array_column( $tracking, 'tracking_number' ) );
			$shipped  = $tracking[0]['shipped_at'];

			$fields['shipping_carrier']         = implode( ', ', $carriers );
			$fields['shipping_tracking_number'] = implode( ', ', $numbers );
			$fields['shipping_date']            = null !== $shipped ? substr( (string) $shipped, 0, 10 ) : '';
		}

		if ( $this->settings->enabled( Settings::TOGGLE_REFUND_POLICY ) ) {
			$fields['refund_policy_disclosure'] = (string) $this->policies->text( $this->policies->refund_page_id(), self::POLICY_MAX );
		}

		$fields['terms_disclosure']       = $this->terms_disclosure( $order, $payload );
		$fields['customer_communication'] = $this->communication_summary( $events );
		$fields['access_activity_log']    = $this->access_log( $events );
		$fields['uncategorized_text']     = $this->summary( $order, $payload, $prior );

		return array_filter(
			$fields,
			static function ( $value ) {
				return is_string( $value ) && '' !== trim( $value );
			}
		);
	}

	/**
	 * "2 × Name (SKU: X) — description" lines.
	 *
	 * @param \WC_Order|object $order        Order.
	 * @param bool             $descriptions Include product descriptions.
	 */
	public function items_summary( $order, bool $descriptions ): string {
		$lines = array();
		foreach ( $this->mapper->items( $order ) as $item ) {
			$line = sprintf( '%d × %s', (int) $item['quantity'], $item['name'] );
			if ( ! empty( $item['sku'] ) ) {
				$line .= sprintf( ' (SKU: %s)', $item['sku'] );
			}
			if ( ! empty( $item['type'] ) ) {
				$line .= sprintf( ' [%s]', $item['type'] );
			}
			if ( $descriptions && ! empty( $item['description'] ) ) {
				$line .= ' — ' . $item['description'];
			}
			$lines[] = $line;
		}
		return implode( "\n", $lines );
	}

	/**
	 * Terms acceptance statement plus terms text.
	 *
	 * @param \WC_Order|object     $order   Order.
	 * @param array<string, mixed> $payload OrderInput.
	 */
	private function terms_disclosure( $order, array $payload ): string {
		$page_id = $this->policies->terms_page_id();
		$url     = $this->policies->url( $page_id );
		if ( null === $url ) {
			return '';
		}

		$accepted_at = (string) $order->get_meta( OrderMeta::TERMS_ACCEPTED_AT, true );
		if ( '' !== $accepted_at ) {
			$statement = sprintf( 'The customer accepted the Terms and Conditions (%s) at checkout on %s', $url, self::human_date( $accepted_at ) );
			if ( ! empty( $payload['customer']['ip'] ) ) {
				$statement .= sprintf( ' from IP address %s', $payload['customer']['ip'] );
			}
			$statement .= '.';
		} else {
			$statement = sprintf( 'The store\'s Terms and Conditions are published at %s.', $url );
		}

		$text = $this->policies->text( $page_id, self::TERMS_MAX );
		return null !== $text ? $statement . "\n\n" . $text : $statement;
	}

	/**
	 * Chronological list of customer communications.
	 *
	 * @param array<int, array<string, mixed>> $events Events.
	 */
	private function communication_summary( array $events ): string {
		$lines = array();
		foreach ( $events as $event ) {
			if ( 'communication.message' !== $event['type'] || empty( $event['data']['body'] ) ) {
				continue;
			}
			$direction = isset( $event['data']['direction'] ) && 'inbound' === $event['data']['direction'] ? 'Customer to merchant' : 'Merchant to customer';
			$lines[]   = sprintf( '%s — %s (%s): %s', self::human_date( $event['occurred_at'] ), $direction, isset( $event['data']['channel'] ) ? $event['data']['channel'] : 'note', Text::one_line( (string) $event['data']['body'] ) );
		}
		return Text::truncate( implode( "\n", $lines ), self::FIELD_MAX );
	}

	/**
	 * Account/login/download activity as a readable log.
	 *
	 * @param array<int, array<string, mixed>> $events Events.
	 */
	private function access_log( array $events ): string {
		$lines = array();
		foreach ( $events as $event ) {
			$context = array();
			if ( ! empty( $event['ip'] ) ) {
				$context[] = 'IP ' . $event['ip'];
			}
			if ( ! empty( $event['device_id'] ) ) {
				$context[] = 'device ' . $event['device_id'];
			}
			if ( ! empty( $event['user_agent'] ) ) {
				$context[] = 'browser "' . Text::truncate( (string) $event['user_agent'], 120 ) . '"';
			}
			$suffix = empty( $context ) ? '' : ' (' . implode( ', ', $context ) . ')';

			switch ( $event['type'] ) {
				case 'customer.account_created':
					$lines[] = self::human_date( $event['occurred_at'] ) . ' — Customer account created' . $suffix;
					break;
				case 'customer.login':
					$lines[] = self::human_date( $event['occurred_at'] ) . ' — Customer logged in' . $suffix;
					break;
				case 'download.accessed':
					$what    = ! empty( $event['data']['file_name'] ) ? $event['data']['file_name'] : ( ! empty( $event['data']['product_name'] ) ? $event['data']['product_name'] : 'file' );
					$lines[] = self::human_date( $event['occurred_at'] ) . ' — Downloaded "' . $what . '"' . $suffix;
					break;
			}
		}
		return Text::truncate( implode( "\n", $lines ), self::FIELD_MAX );
	}

	/**
	 * Prior orders tied to this customer by account, billing email or device id. A shared IP
	 * alone (a household, an office, a mobile network) doesn't show it was the same person.
	 *
	 * @param \WC_Order|object                 $order Order.
	 * @param array<int, array<string, mixed>> $prior Prior transactions.
	 */
	private static function same_customer( $order, array $prior ): int {
		$customer_id = (int) $order->get_customer_id();
		$ids         = array(
			'customer_account_id' => $customer_id > 0 ? (string) $customer_id : '',
			'customer_email'      => strtolower( (string) $order->get_billing_email() ),
			'device_id'           => (string) $order->get_meta( OrderMeta::DEVICE_ID, true ),
		);

		$count = 0;
		foreach ( $prior as $transaction ) {
			foreach ( $ids as $key => $value ) {
				$theirs = isset( $transaction[ $key ] ) ? (string) $transaction[ $key ] : '';
				if ( '' !== $value && ( 'customer_email' === $key ? strtolower( $theirs ) : $theirs ) === $value ) {
					++$count;
					break;
				}
			}
		}
		return $count;
	}

	/**
	 * Short narrative summary.
	 *
	 * @param \WC_Order|object                 $order   Order.
	 * @param array<string, mixed>             $payload OrderInput.
	 * @param array<int, array<string, mixed>> $prior   Prior transactions.
	 */
	private function summary( $order, array $payload, array $prior ): string {
		$parts   = array();
		$parts[] = sprintf(
			'Order #%s was placed on %s and paid with %s.',
			$payload['order_number'],
			self::human_date( $payload['placed_at'] ),
			'' !== (string) $order->get_payment_method_title() ? $order->get_payment_method_title() : 'the store\'s payment gateway'
		);
		if ( ! empty( $payload['customer']['account_created_at'] ) ) {
			$parts[] = sprintf( 'The customer has had an account since %s.', self::human_date( $payload['customer']['account_created_at'] ) );
		}
		$same = self::same_customer( $order, $prior );
		if ( $same > 0 ) {
			$parts[] = sprintf( 'The same customer completed %d other paid, non-refunded order(s) in the %d days before this order.', $same, self::PRIOR_DAYS );
		}
		return implode( ' ', $parts );
	}

	/**
	 * Keep the JSON-encoded response under MAX_BYTES by trimming the least valuable data first.
	 *
	 * @param array<string, mixed> $response Response.
	 * @return array<string, mixed>
	 */
	public function enforce_size( array $response ): array {
		$max = (int) apply_filters( 'disputeguard_evidence_max_bytes', self::MAX_BYTES );

		for ( $round = 0; $round < 20 && strlen( (string) wp_json_encode( $response ) ) > $max; $round++ ) {
			if ( ! empty( $response['events'] ) && count( $response['events'] ) > 25 ) {
				// Keep the most recent half.
				$response['events'] = array_slice( $response['events'], -(int) ceil( count( $response['events'] ) / 2 ) );
			} elseif ( ! empty( $response['prior_transactions'] ) && count( $response['prior_transactions'] ) > 5 ) {
				$response['prior_transactions'] = array_slice( $response['prior_transactions'], 0, (int) ceil( count( $response['prior_transactions'] ) / 2 ) );
			} elseif ( ! empty( $response['order']['items'] ) && count( $response['order']['items'] ) > 25 ) {
				$response['order']['items'] = array_slice( $response['order']['items'], 0, (int) ceil( count( $response['order']['items'] ) / 2 ) );
			} elseif ( ! empty( $response['fields'] ) && 0 === $round % 2 ) {
				foreach ( $response['fields'] as $key => $value ) {
					$response['fields'][ $key ] = Text::truncate( (string) $value, 1000 );
				}
			} else {
				unset( $response['events'], $response['prior_transactions'] );
			}
		}

		return $response;
	}

	/**
	 * Customer-facing notes via wc_get_order_notes().
	 *
	 * @param \WC_Order|object $order Order.
	 * @return array<int, object>
	 */
	private function customer_notes( $order ): array {
		if ( ! function_exists( 'wc_get_order_notes' ) ) {
			return array();
		}
		$notes = wc_get_order_notes(
			array(
				'order_id' => (int) $order->get_id(),
				'type'     => 'customer',
			)
		);
		return is_array( $notes ) ? $notes : array();
	}

	/**
	 * Single-line address.
	 *
	 * @param array<string, string> $address Address block.
	 */
	public static function format_address( array $address ): string {
		$parts = array();
		foreach ( array( 'name', 'line1', 'line2', 'city', 'state', 'postal_code', 'country' ) as $key ) {
			if ( ! empty( $address[ $key ] ) ) {
				$parts[] = $address[ $key ];
			}
		}
		return implode( ', ', $parts );
	}

	/**
	 * "2026-09-30 12:00 UTC".
	 *
	 * @param mixed $date Date.
	 */
	private static function human_date( $date ): string {
		$timestamp = Dates::timestamp( $date );
		return null === $timestamp ? '' : gmdate( 'Y-m-d H:i', $timestamp ) . ' UTC';
	}
}
