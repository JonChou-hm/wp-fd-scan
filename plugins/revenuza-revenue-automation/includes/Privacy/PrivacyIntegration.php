<?php
/**
 * WordPress Privacy Policy & Data Exporter/Eraser integration.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\Privacy;

use Revenuza\RevenueAutomation\Cart\CartRepository;
use Revenuza\RevenueAutomation\Messages\MessageRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Class PrivacyIntegration
 */
class PrivacyIntegration {

	/**
	 * Cart repository.
	 *
	 * @var CartRepository
	 */
	private CartRepository $carts;

	/**
	 * Message repository.
	 *
	 * @var MessageRepository
	 */
	private MessageRepository $messages;

	/**
	 * Constructor.
	 *
	 * @param CartRepository|null    $carts    Cart repository.
	 * @param MessageRepository|null $messages Message repository.
	 */
	public function __construct( ?CartRepository $carts = null, ?MessageRepository $messages = null ) {
		$this->carts    = $carts ?? new CartRepository();
		$this->messages = $messages ?? new MessageRepository();
	}

	/**
	 * Register WordPress Privacy hooks.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'admin_init', array( $this, 'add_privacy_policy_content' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'register_eraser' ) );
	}

	/**
	 * Add suggested privacy policy content to WordPress Privacy Guide.
	 *
	 * @return void
	 */
	public function add_privacy_policy_content(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$content = sprintf(
			'<h2>%1$s</h2><p>%2$s</p><h3>%3$s</h3><p>%4$s</p>',
			esc_html__( 'WhatsApp Order Communication & Revenue Automation', 'revenuza-revenue-automation' ),
			esc_html__( 'We collect and process customer phone numbers and order details to send automated transactional notifications, order updates, and cart recovery reminders via Meta WhatsApp Business Cloud API.', 'revenuza-revenue-automation' ),
			esc_html__( 'Third-Party Service Disclosure', 'revenuza-revenue-automation' ),
			esc_html__( 'Transactional WhatsApp messages are transmitted through Meta Platforms Cloud API (https://graph.facebook.com). Phone numbers and parameter variables are shared with Meta to facilitate message delivery.', 'revenuza-revenue-automation' )
		);

		wp_add_privacy_policy_content( __( 'Revenuza Revenue Automation', 'revenuza-revenue-automation' ), $content );
	}

	/**
	 * Register personal data exporter callback.
	 *
	 * @param array<string, mixed> $exporters Existing exporters.
	 * @return array<string, mixed>
	 */
	public function register_exporter( array $exporters ): array {
		$exporters['revenuza-revenue-automation'] = array(
			'exporter_friendly_name' => __( 'Revenue Automation Data', 'revenuza-revenue-automation' ),
			'callback'               => array( $this, 'export_personal_data' ),
		);
		return $exporters;
	}

	/**
	 * Register personal data eraser callback.
	 *
	 * @param array<string, mixed> $erasers Existing erasers.
	 * @return array<string, mixed>
	 */
	public function register_eraser( array $erasers ): array {
		$erasers['revenuza-revenue-automation'] = array(
			'eraser_friendly_name' => __( 'Revenue Automation Data', 'revenuza-revenue-automation' ),
			'callback'             => array( $this, 'erase_personal_data' ),
		);
		return $erasers;
	}

	/**
	 * Export personal data for a user by email or phone.
	 *
	 * @param string $email_address Customer email address.
	 * @param int    $page          Page index.
	 * @return array<string, mixed>
	 */
	public function export_personal_data( string $email_address, int $page = 1 ): array {
		$data_to_export = array();
		$carts          = $this->carts->query(
			array(
				'search'   => $email_address,
				'page'     => $page,
				'per_page' => 50,
			)
		);

		foreach ( $carts as $cart ) {
			$data_to_export[] = array(
				'group_id'    => 'revenuza_abandoned_carts',
				'group_label' => __( 'WhatsApp Abandoned Carts', 'revenuza-revenue-automation' ),
				'item_id'     => 'cart-' . $cart['id'],
				'data'        => array(
					array(
						'name'  => __( 'Phone Number', 'revenuza-revenue-automation' ),
						'value' => $cart['phone'],
					),
					array(
						'name'  => __( 'Email', 'revenuza-revenue-automation' ),
						'value' => $cart['email'],
					),
					array(
						'name'  => __( 'Status', 'revenuza-revenue-automation' ),
						'value' => $cart['status'],
					),
					array(
						'name'  => __( 'Created At', 'revenuza-revenue-automation' ),
						'value' => $cart['created_at'],
					),
				),
			);
		}

		return array(
			'data' => $data_to_export,
			'done' => count( $carts ) < 50,
		);
	}

	/**
	 * Erase personal data for a user by email.
	 *
	 * @param string $email_address Customer email address.
	 * @param int    $page          Page index.
	 * @return array<string, mixed>
	 */
	public function erase_personal_data( string $email_address, int $page = 1 ): array {
		$carts         = $this->carts->query(
			array(
				'search'   => $email_address,
				'page'     => $page,
				'per_page' => 50,
			)
		);
		$items_removed = false;

		foreach ( $carts as $cart ) {
			$this->carts->update_status(
				(int) $cart['id'],
				'cancelled',
				array(
					'email' => 'anonymized@privacy.local',
					'phone' => '',
				)
			);
			$items_removed = true;
		}

		return array(
			'items_removed'  => $items_removed,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => count( $carts ) < 50,
		);
	}
}
