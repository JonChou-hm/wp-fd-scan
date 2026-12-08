<?php
/**
 * Analytics aggregator service for KPI dashboard metrics and performance stats.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\Analytics;

use Revenuza\RevenueAutomation\Cart\CartRepository;
use Revenuza\RevenueAutomation\COD\CODRepository;
use Revenuza\RevenueAutomation\Messages\MessageRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Class AnalyticsService
 */
class AnalyticsService {

	/**
	 * Revenue repository.
	 *
	 * @var RevenueRepository
	 */
	private RevenueRepository $revenue;

	/**
	 * Message repository.
	 *
	 * @var MessageRepository
	 */
	private MessageRepository $messages;

	/**
	 * Cart repository.
	 *
	 * @var CartRepository
	 */
	private CartRepository $carts;

	/**
	 * COD repository.
	 *
	 * @var CODRepository
	 */
	private CODRepository $cod;

	/**
	 * Constructor.
	 *
	 * @param RevenueRepository|null $revenue  Revenue repository.
	 * @param MessageRepository|null $messages Message repository.
	 * @param CartRepository|null    $carts     Cart repository.
	 * @param CODRepository|null     $cod       COD repository.
	 */
	public function __construct(
		?RevenueRepository $revenue = null,
		?MessageRepository $messages = null,
		?CartRepository $carts = null,
		?CODRepository $cod = null
	) {
		$this->revenue  = $revenue ?? new RevenueRepository();
		$this->messages = $messages ?? new MessageRepository();
		$this->carts    = $carts ?? new CartRepository();
		$this->cod      = $cod ?? new CODRepository();
	}

	/**
	 * Get summary KPI metrics for dashboard view.
	 *
	 * @param int $days Number of days to filter (0 for all time).
	 * @return array<string, mixed>
	 */
	public function get_summary_metrics( int $days = 0 ): array {
		$args = $days > 0 ? array( 'days' => $days ) : array();

		$total_recovered = $this->revenue->get_total_recovered_revenue( $args );
		$by_type         = $this->revenue->get_revenue_by_type( $args );

		// Message Stats.
		$total_sent      = $this->messages->count_messages();
		$total_delivered = $this->messages->count_messages( array( 'status' => 'delivered' ) );
		$total_read      = $this->messages->count_messages( array( 'status' => 'read' ) );
		$total_failed    = $this->messages->count_messages( array( 'status' => 'failed' ) );

		$delivery_rate = $total_sent > 0 ? round( ( $total_delivered / $total_sent ) * 100, 1 ) : 0.0;
		$read_rate     = $total_sent > 0 ? round( ( $total_read / $total_sent ) * 100, 1 ) : 0.0;

		// Cart Recovery Stats.
		$abandoned_carts = $this->carts->count_carts( array( 'status' => 'abandoned' ) );
		$recovered_carts = $this->carts->count_carts( array( 'status' => 'recovered' ) );
		$cart_rate       = ( $abandoned_carts + $recovered_carts ) > 0 ? round( ( $recovered_carts / ( $abandoned_carts + $recovered_carts ) ) * 100, 1 ) : 0.0;

		// COD Stats.
		$cod_sent      = $this->cod->count( array( 'status' => 'verification_sent' ) );
		$cod_confirmed = $this->cod->count( array( 'status' => 'confirmed' ) );
		$cod_declined  = $this->cod->count( array( 'status' => 'declined' ) );
		$cod_rate      = ( $cod_sent + $cod_confirmed + $cod_declined ) > 0 ? round( ( $cod_confirmed / max( 1, $cod_sent + $cod_confirmed + $cod_declined ) ) * 100, 1 ) : 0.0;

		$currency_symbol = function_exists( 'get_woocommerce_currency_symbol' ) ? get_woocommerce_currency_symbol() : '$';

		return array(
			'total_recovered'     => $total_recovered,
			'formatted_recovered' => $currency_symbol . number_format( $total_recovered, 2 ),
			'by_type'             => $by_type,
			'messages'            => array(
				'sent'          => $total_sent,
				'delivered'     => $total_delivered,
				'read'          => $total_read,
				'failed'        => $total_failed,
				'delivery_rate' => $delivery_rate,
				'read_rate'     => $read_rate,
			),
			'cart_recovery'       => array(
				'abandoned' => $abandoned_carts,
				'recovered' => $recovered_carts,
				'rate'      => $cart_rate,
				'total'     => floatval( $by_type['cart_recovery']['total'] ?? 0.00 ),
			),
			'cod_verification'    => array(
				'sent'      => $cod_sent,
				'confirmed' => $cod_confirmed,
				'declined'  => $cod_declined,
				'rate'      => $cod_rate,
				'total'     => floatval( $by_type['cod_recovery']['total'] ?? 0.00 ),
			),
		);
	}
}
