<?php
/**
 * Privacy policy text and personal data exporter/eraser.
 *
 * @package DisputeGuard\WooCommerce
 */

namespace DisputeGuard\WooCommerce\Privacy;

use DisputeGuard\WooCommerce\Collect\LoginHistory;
use DisputeGuard\WooCommerce\Config;
use DisputeGuard\WooCommerce\Support\OrderMeta;

defined( 'ABSPATH' ) || exit;

/**
 * GDPR/CCPA tooling integration.
 */
class Privacy {

	const EXPORTER_ID = 'disputeguard-login-history';
	const ERASER_ID   = 'disputeguard-login-history';

	/**
	 * Login history.
	 *
	 * @var LoginHistory
	 */
	private $logins;

	/**
	 * Constructor.
	 *
	 * @param LoginHistory $logins Login history.
	 */
	public function __construct( LoginHistory $logins ) {
		$this->logins = $logins;
	}

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'admin_init', array( $this, 'add_policy_content' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'register_eraser' ) );
		add_action( 'woocommerce_privacy_remove_order_personal_data', array( $this, 'erase_order_meta' ) );
		add_filter( 'woocommerce_privacy_export_order_personal_data_props', array( $this, 'order_export_props' ), 10, 2 );
		add_filter( 'woocommerce_privacy_export_order_personal_data_prop', array( $this, 'order_export_prop' ), 10, 3 );
	}

	/**
	 * Suggested privacy policy text.
	 */
	public function add_policy_content(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$content  = '<h2>' . esc_html__( 'Payment dispute (chargeback) protection', 'disputeguard' ) . '</h2>';
		$content .= '<p class="privacy-policy-tutorial">' . esc_html__( 'Suggested text. DisputeGuard for WooCommerce shares order and activity data with DisputeGuard so it can respond to payment disputes on your behalf.', 'disputeguard' ) . '</p>';
		$content .= '<p><strong class="privacy-policy-tutorial">' . esc_html__( 'Suggested text:', 'disputeguard' ) . '</strong> ';
		$content .= esc_html__( 'To prevent fraud and to respond to payment disputes (chargebacks), we share information about your orders with our dispute management provider, DisputeGuard. This includes your name, email address, phone number, billing and shipping addresses, the items you purchased, payment identifiers (not full card numbers), the IP address, browser and language used at checkout, whether you accepted our terms, shipment tracking details, downloads of digital products, customer-facing order notes, refunds and subscription changes.', 'disputeguard' ) . '</p>';
		$content .= '<p>' . esc_html__( 'We set a first-party cookie named dg_device_id on the cart, checkout and account pages. It contains a random identifier (no personal data) that lets us recognise the device used for a purchase, and expires after two years.', 'disputeguard' ) . '</p>';
		$content .= '<p>' . esc_html__( 'When you log in to your account we record the date, IP address, browser and device identifier of your 25 most recent logins, and share them with DisputeGuard as evidence that purchases were made by the account holder.', 'disputeguard' ) . '</p>';
		$content .= '<p>' . esc_html__( 'This information is used only to prevent fraud and to contest disputes, and is provided to the card networks and payment processors involved in a dispute.', 'disputeguard' ) . '</p>';

		wp_add_privacy_policy_content( __( 'DisputeGuard for WooCommerce', 'disputeguard' ), wp_kses_post( $content ) );
	}

	/**
	 * Register the login history exporter.
	 *
	 * @param array<string, mixed> $exporters Exporters.
	 * @return array<string, mixed>
	 */
	public function register_exporter( $exporters ) {
		$exporters[ self::EXPORTER_ID ] = array(
			'exporter_friendly_name' => __( 'DisputeGuard login history', 'disputeguard' ),
			'callback'               => array( $this, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Register the login history eraser.
	 *
	 * @param array<string, mixed> $erasers Erasers.
	 * @return array<string, mixed>
	 */
	public function register_eraser( $erasers ) {
		$erasers[ self::ERASER_ID ] = array(
			'eraser_friendly_name' => __( 'DisputeGuard login history', 'disputeguard' ),
			'callback'             => array( $this, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Exporter callback.
	 *
	 * @param string $email_address Email.
	 * @param int    $page          Page.
	 * @return array{data: array, done: bool}
	 */
	public function export( $email_address, $page = 1 ) {
		$user = get_user_by( 'email', (string) $email_address );
		if ( ! $user ) {
			return array(
				'data' => array(),
				'done' => true,
			);
		}

		$items = array();
		foreach ( $this->logins->get( (int) $user->ID ) as $index => $entry ) {
			$items[] = array(
				'group_id'    => 'disputeguard-login-history',
				'group_label' => __( 'Login history (DisputeGuard)', 'disputeguard' ),
				'item_id'     => 'disputeguard-login-' . $index,
				'data'        => array(
					array(
						'name'  => __( 'Date', 'disputeguard' ),
						'value' => isset( $entry['t'] ) ? gmdate( 'Y-m-d H:i:s', (int) $entry['t'] ) . ' UTC' : '',
					),
					array(
						'name'  => __( 'IP address', 'disputeguard' ),
						'value' => isset( $entry['ip'] ) ? (string) $entry['ip'] : '',
					),
					array(
						'name'  => __( 'Browser', 'disputeguard' ),
						'value' => isset( $entry['ua'] ) ? (string) $entry['ua'] : '',
					),
					array(
						'name'  => __( 'Device identifier', 'disputeguard' ),
						'value' => isset( $entry['device_id'] ) ? (string) $entry['device_id'] : '',
					),
				),
			);
		}

		return array(
			'data' => $items,
			'done' => true,
		);
	}

	/**
	 * Eraser callback.
	 *
	 * @param string $email_address Email.
	 * @param int    $page          Page.
	 * @return array{items_removed: bool, items_retained: bool, messages: array, done: bool}
	 */
	public function erase( $email_address, $page = 1 ) {
		$user    = get_user_by( 'email', (string) $email_address );
		$removed = false;
		if ( $user && ! empty( $this->logins->get( (int) $user->ID ) ) ) {
			$removed = $this->logins->erase( (int) $user->ID );
		}

		return array(
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	/**
	 * Remove device data from an order when WooCommerce erases its personal data.
	 *
	 * @param \WC_Order $order Order.
	 */
	public function erase_order_meta( $order ): void {
		if ( ! is_object( $order ) || ! method_exists( $order, 'delete_meta_data' ) ) {
			return;
		}
		foreach ( OrderMeta::personal_data_keys() as $key ) {
			$order->delete_meta_data( $key );
		}
		$order->save_meta_data();
	}

	/**
	 * Add device data to WooCommerce's order export.
	 *
	 * @param array<string, string> $props Props.
	 * @param \WC_Order             $order Order.
	 * @return array<string, string>
	 */
	public function order_export_props( $props, $order ) {
		$props[ OrderMeta::DEVICE_ID ]       = __( 'Device identifier', 'disputeguard' );
		$props[ OrderMeta::ACCEPT_LANGUAGE ] = __( 'Browser language', 'disputeguard' );
		return $props;
	}

	/**
	 * Value for our export props.
	 *
	 * @param mixed     $value Value.
	 * @param string    $prop  Prop.
	 * @param \WC_Order $order Order.
	 * @return mixed
	 */
	public function order_export_prop( $value, $prop, $order ) {
		if ( in_array( $prop, OrderMeta::personal_data_keys(), true ) && is_object( $order ) ) {
			return (string) $order->get_meta( $prop, true );
		}
		return $value;
	}
}
