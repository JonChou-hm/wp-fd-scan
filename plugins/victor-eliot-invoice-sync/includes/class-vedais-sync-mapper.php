<?php
/**
 * Schema-safe payload, partial refund, webhook, and proforma settlement helpers.
 *
 * @package VictorEliotInvoiceSync
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pure/stateless mapping helpers keeping Doklad.ai API invariants isolated and testable.
 */
final class VEDAIS_Sync_Mapper {

	/**
	 * Format an item quantity as a non-empty decimal string accepted by Doklad.ai.
	 *
	 * @param float $quantity Quantity.
	 * @return string
	 */
	public static function format_quantity_string( $quantity ) {
		$qty = max( 0.0001, (float) $quantity );
		if ( abs( $qty - round( $qty ) ) < 0.00001 ) {
			return (string) (int) round( $qty );
		}
		return rtrim( rtrim( number_format( $qty, 4, '.', '' ), '0' ), '.' );
	}

	/**
	 * Format a monetary value as a decimal string.
	 *
	 * @param float $amount Monetary value.
	 * @param int   $precision Decimal places.
	 * @return string
	 */
	public static function format_money_string( $amount, $precision = 2 ) {
		$decimals = max( 0, (int) $precision );
		return number_format( round( (float) $amount, $decimals ), $decimals, '.', '' );
	}

	/**
	 * Format a unit price up to 6 decimal places (Doklad.ai item precision) so qty * unitPrice preserves line net.
	 *
	 * @param float $unit_price Unit price.
	 * @param int   $min_precision Minimum decimal places for clean display.
	 * @return string
	 */
	public static function format_unit_price_string( $unit_price, $min_precision = 2 ) {
		$min_dec = max( 0, min( 6, (int) $min_precision ) );
		$rounded = round( (float) $unit_price, 6 );
		if ( abs( $rounded - round( $rounded, $min_dec ) ) < 0.0000005 ) {
			return number_format( round( $rounded, $min_dec ), $min_dec, '.', '' );
		}
		$full    = number_format( $rounded, 6, '.', '' );
		$trimmed = rtrim( rtrim( $full, '0' ), '.' );
		$dot_pos = strpos( $trimmed, '.' );
		if ( false === $dot_pos && $min_dec > 0 ) {
			return $trimmed . '.' . str_repeat( '0', $min_dec );
		}
		if ( false !== $dot_pos ) {
			$cur_dec = strlen( $trimmed ) - $dot_pos - 1;
			if ( $cur_dec < $min_dec ) {
				return $trimmed . str_repeat( '0', $min_dec - $cur_dec );
			}
		}
		return $trimmed;
	}

	/**
	 * Compute VAT rate string and snap penny-rounding drift (e.g. 21.01 -> "21").
	 *
	 * @param float $net Net line total.
	 * @param float $tax Line tax total.
	 * @param bool  $is_reverse_charge Whether reverse charge applies.
	 * @return string
	 */
	public static function snap_vat_rate_string( $net, $tax, $is_reverse_charge = false ) {
		$net_f = (float) $net;
		$tax_f = (float) $tax;
		if ( $is_reverse_charge || abs( $net_f ) < 0.00001 || abs( $tax_f ) < 0.00001 ) {
			return '0';
		}

		$raw        = ( $tax_f / $net_f ) * 100.0;
		$candidates = array( 0, 5, 7, 8, 9, 10, 12, 13, 15, 19, 20, 21, 22, 23, 24, 25, 27 );
		$closest    = null;
		$best_diff  = 999.0;
		foreach ( $candidates as $rate ) {
			$diff = abs( $raw - (float) $rate );
			if ( $diff < $best_diff ) {
				$best_diff = $diff;
				$closest   = $rate;
			}
		}

		if ( null !== $closest && $best_diff <= 0.6 ) {
			return (string) $closest;
		}

		return rtrim( rtrim( number_format( round( $raw, 2 ), 2, '.', '' ), '0' ), '.' );
	}

	/**
	 * Apportion raw floating-point line amounts into integer minor units matching the rounded aggregate (Hamilton / largest-remainder).
	 *
	 * @param array $raw_amounts Unrounded line amounts.
	 * @param float $target_amount Authoritative aggregate amount before final rounding.
	 * @param int   $decimals Currency decimals.
	 * @return array Integer minor units per line summing to round($target_amount * 10^$decimals).
	 */
	public static function apportion_minor_units( array $raw_amounts, $target_amount, $decimals = 2 ) {
		$decimals = max( 0, (int) $decimals );
		$scale    = pow( 10, $decimals );
		$count    = count( $raw_amounts );
		if ( 0 === $count ) {
			return array();
		}

		$exact = array();
		$units = array();
		$rem   = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$val         = (float) $raw_amounts[ $i ];
			$exact[ $i ] = $val * $scale;
			$units[ $i ] = (int) round( $exact[ $i ], 0, PHP_ROUND_HALF_UP );
			$rem[ $i ]   = $exact[ $i ] - $units[ $i ];
		}

		$target_u = (int) round( (float) $target_amount * $scale, 0, PHP_ROUND_HALF_UP );
		$diff     = $target_u - array_sum( $units );
		if ( 0 === $diff ) {
			return $units;
		}

		$indices = range( 0, $count - 1 );
		$step    = $diff > 0 ? 1 : -1;
		usort(
			$indices,
			function ( $a, $b ) use ( $rem, $step ) {
				if ( abs( $rem[ $a ] - $rem[ $b ] ) > 1e-9 ) {
					return $step > 0
						? ( $rem[ $a ] < $rem[ $b ] ? 1 : -1 )
						: ( $rem[ $a ] > $rem[ $b ] ? 1 : -1 );
				}
				return $a < $b ? -1 : ( $a > $b ? 1 : 0 );
			}
		);

		$remaining = abs( $diff );
		$passes    = 0;
		$max_pass  = max( 4, (int) ceil( $remaining / max( 1, $count ) ) + 2 );
		while ( $remaining > 0 && $passes < $max_pass ) {
			$progressed = false;
			foreach ( $indices as $idx ) {
				if ( 0 === $remaining ) {
					break;
				}
				$raw_v = (float) $raw_amounts[ $idx ];
				if ( abs( $raw_v ) < 1e-9 ) {
					continue;
				}
				if ( $step < 0 && $raw_v >= 0.0 && $units[ $idx ] <= 0 ) {
					continue;
				}
				if ( $step > 0 && $raw_v <= 0.0 && $raw_v < -1e-9 && $units[ $idx ] >= 0 ) {
					continue;
				}
				$units[ $idx ] += $step;
				$remaining--;
				$progressed = true;
			}
			if ( ! $progressed ) {
				$units[ $indices[0] ] += ( $step * $remaining );
				break;
			}
			$passes++;
		}

		return $units;
	}

	/**
	 * Reconcile per-line net totals and sourceVatAmount strings so their rounded sum equals WooCommerce's rounded subtotal & tax.
	 *
	 * @param array      $items Prepared item arrays.
	 * @param array      $raw_nets Raw unrounded line net totals from WooCommerce.
	 * @param array      $raw_taxes Raw unrounded line tax totals from WooCommerce.
	 * @param bool       $is_reverse_charge Whether reverse charge applies.
	 * @param int        $precision Currency decimals.
	 * @param float|null $source_net Optional authoritative aggregate net.
	 * @param float|null $source_tax Optional authoritative aggregate tax.
	 * @return array Reconciled item arrays.
	 */
	public static function reconcile_source_items( array $items, array $raw_nets, array $raw_taxes, $is_reverse_charge = false, $precision = 2, $source_net = null, $source_tax = null ) {
		$count = count( $items );
		if ( 0 === $count || count( $raw_nets ) !== $count || count( $raw_taxes ) !== $count ) {
			return $items;
		}
		$decimals   = max( 0, (int) $precision );
		$scale      = pow( 10, $decimals );
		$target_net = null !== $source_net ? (float) $source_net : array_sum( $raw_nets );
		$target_tax = $is_reverse_charge ? 0.0 : ( null !== $source_tax ? (float) $source_tax : array_sum( $raw_taxes ) );
		$net_units  = self::apportion_minor_units( $raw_nets, $target_net, $decimals );
		$tax_units  = $is_reverse_charge ? array_fill( 0, $count, 0 ) : self::apportion_minor_units( $raw_taxes, $target_tax, $decimals );

		for ( $i = 0; $i < $count; $i++ ) {
			$net_str                        = self::format_money_string( $net_units[ $i ] / $scale, $decimals );
			$tax_str                        = self::format_money_string( $tax_units[ $i ] / $scale, $decimals );
			$items[ $i ]['total']           = $net_str;
			$items[ $i ]['sourceVatAmount'] = $tax_str;
			$qty                            = isset( $items[ $i ]['quantity'] ) ? (float) $items[ $i ]['quantity'] : 1.0;
			if ( abs( $qty - 1.0 ) < 0.000001 ) {
				$items[ $i ]['unitPrice'] = $net_str;
			}
		}

		return $items;
	}

	/**
	 * Compute subtotal, vatAmount, and total matching Doklad.ai rateRow() and reconciling WooCommerce source totals.
	 *
	 * @param array      $items Prepared invoice items with string quantity/unitPrice/vatRate.
	 * @param bool       $is_reverse_charge Whether reverse charge applies.
	 * @param int        $precision Decimal precision.
	 * @param float|null $source_net Optional authoritative sum of included WooCommerce line nets.
	 * @param float|null $source_tax Optional authoritative sum of included WooCommerce line taxes.
	 * @return array
	 */
	public static function compute_totals_from_items( array $items, $is_reverse_charge = false, $precision = 2, $source_net = null, $source_tax = null ) {
		$decimals = max( 0, (int) $precision );
		$scale    = pow( 10, $decimals );
		$by_rate  = array();

		foreach ( $items as $item ) {
			$qty        = isset( $item['quantity'] ) ? (float) $item['quantity'] : 1.0;
			$unit_price = isset( $item['unitPrice'] ) ? (float) $item['unitPrice'] : 0.0;
			$rate_key   = $is_reverse_charge ? '0' : ( isset( $item['vatRate'] ) ? (string) $item['vatRate'] : '0' );
			if ( ! isset( $by_rate[ $rate_key ] ) ) {
				$by_rate[ $rate_key ] = 0.0;
			}
			$by_rate[ $rate_key ] += $qty * $unit_price;
		}

		$base_units = 0;
		$vat_units  = 0;
		foreach ( $by_rate as $rate_key => $rate_base ) {
			$rate_num = (float) $rate_key;
			if ( abs( $rate_num ) < 0.000001 ) {
				$row_base   = (int) round( $rate_base * $scale, 0, PHP_ROUND_HALF_UP );
				$base_units += $row_base;
			} else {
				$gross_u     = (int) round( $rate_base * ( 100.0 + $rate_num ) / 100.0 * $scale, 0, PHP_ROUND_HALF_UP );
				$row_vat     = (int) round( $gross_u * $rate_num / ( 100.0 + $rate_num ), 0, PHP_ROUND_HALF_UP );
				$base_units += ( $gross_u - $row_vat );
				$vat_units  += $row_vat;
			}
		}

		$calc_sub   = $base_units / $scale;
		$calc_vat   = $vat_units / $scale;
		$calc_total = ( $base_units + $vat_units ) / $scale;

		if ( null !== $source_net && null !== $source_tax ) {
			$src_sub   = round( (float) $source_net, $decimals );
			$src_vat   = $is_reverse_charge ? 0.0 : round( (float) $source_tax, $decimals );
			$src_total = round( $src_sub + $src_vat, $decimals );
			return array(
				'subtotal'     => self::format_money_string( $src_sub, $decimals ),
				'vatAmount'    => self::format_money_string( $src_vat, $decimals ),
				'total'        => self::format_money_string( $src_total, $decimals ),
				'totalsByRate' => null,
			);
		}

		$has_item_source_vat = false;
		$item_sub_sum        = 0.0;
		$item_vat_sum        = 0.0;
		foreach ( $items as $item ) {
			if ( isset( $item['sourceVatAmount'] ) && '' !== (string) $item['sourceVatAmount'] ) {
				$has_item_source_vat = true;
			}
			$line_base     = isset( $item['total'] ) && '' !== (string) $item['total']
				? (float) $item['total']
				: ( ( isset( $item['quantity'] ) ? (float) $item['quantity'] : 1.0 ) * ( isset( $item['unitPrice'] ) ? (float) $item['unitPrice'] : 0.0 ) );
			$line_vat      = $is_reverse_charge
				? 0.0
				: ( isset( $item['sourceVatAmount'] ) && '' !== (string) $item['sourceVatAmount']
					? (float) $item['sourceVatAmount']
					: ( $line_base * ( isset( $item['vatRate'] ) ? (float) $item['vatRate'] : 0.0 ) / 100.0 ) );
			$item_sub_sum += round( $line_base, $decimals );
			$item_vat_sum += round( $line_vat, $decimals );
		}
		if ( $has_item_source_vat ) {
			$src_sub   = round( $item_sub_sum, $decimals );
			$src_vat   = round( $item_vat_sum, $decimals );
			$src_total = round( $src_sub + $src_vat, $decimals );
			return array(
				'subtotal'     => self::format_money_string( $src_sub, $decimals ),
				'vatAmount'    => self::format_money_string( $src_vat, $decimals ),
				'total'        => self::format_money_string( $src_total, $decimals ),
				'totalsByRate' => null,
			);
		}

		return array(
			'subtotal'     => self::format_money_string( $calc_sub, $decimals ),
			'vatAmount'    => self::format_money_string( $calc_vat, $decimals ),
			'total'        => self::format_money_string( $calc_total, $decimals ),
			'totalsByRate' => true,
		);
	}

	/**
	 * Build a partial or full credit note payload without ever emitting full credit on unmappable partial refunds.
	 *
	 * @param WC_Order        $order Original order.
	 * @param WC_Order_Refund $refund Refund object.
	 * @param array           $options Plugin options.
	 * @param int             $precision Decimal precision.
	 * @return array|null|WP_Error Null ONLY for verified full refunds; array for mapped partial refunds; WP_Error otherwise.
	 */
	public static function build_credit_note_payload( WC_Order $order, WC_Order_Refund $refund, array $options, $precision = 2 ) {
		$refund_amount = abs( (float) $refund->get_amount() );
		$order_total   = abs( (float) $order->get_total() );
		if ( $order_total > 0 && $refund_amount + 0.01 >= $order_total ) {
			return null;
		}

		$item_indexes  = array();
		$item_max_qtys = array();
		$index         = 0;
		foreach ( $order->get_items( 'line_item' ) as $item_id => $item ) {
			$orig_qty                        = method_exists( $item, 'get_quantity' ) ? max( 0.0001, abs( (float) $item->get_quantity() ) ) : 1.0;
			$item_indexes[ (int) $item_id ]  = $index++;
			$item_max_qtys[ (int) $item_id ] = $orig_qty;
		}
		if ( isset( $options['include_shipping'] ) && 'yes' === $options['include_shipping'] ) {
			foreach ( $order->get_items( 'shipping' ) as $item_id => $item ) {
				if ( 0.0 !== (float) $item->get_total() || 0.0 !== (float) $item->get_total_tax() ) {
					$item_indexes[ (int) $item_id ]  = $index++;
					$item_max_qtys[ (int) $item_id ] = 1.0;
				}
			}
		}
		if ( isset( $options['include_fees'] ) && 'yes' === $options['include_fees'] ) {
			foreach ( $order->get_items( 'fee' ) as $item_id => $item ) {
				if ( 0.0 !== (float) $item->get_total() || 0.0 !== (float) $item->get_total_tax() ) {
					$item_indexes[ (int) $item_id ]  = $index++;
					$item_max_qtys[ (int) $item_id ] = 1.0;
				}
			}
		}

		$selected     = array();
		$raw_nets     = array();
		$raw_taxes    = array();
		$mapped_gross = 0.0;
		$item_types   = array( 'line_item', 'shipping', 'fee' );
		foreach ( $item_types as $item_type ) {
			foreach ( $refund->get_items( $item_type ) as $refund_item ) {
				$original_id = absint( $refund_item->get_meta( '_refunded_item_id' ) );
				$total       = abs( (float) $refund_item->get_total() );
				$tax         = abs( (float) $refund_item->get_total_tax() );
				if ( 0.0 === $total && 0.0 === $tax ) {
					continue;
				}
				if ( ! isset( $item_indexes[ $original_id ] ) ) {
					return new WP_Error(
						'vedais_unmappable_partial_refund',
						__( 'Partial refund includes an item not present on the Doklad.ai invoice; please create the partial credit note manually in Doklad.ai.', 'victor-eliot-invoice-sync' ),
						array( 'retryable' => false )
					);
				}

				$max_qty = isset( $item_max_qtys[ $original_id ] ) ? $item_max_qtys[ $original_id ] : 1.0;
				$raw_qty = method_exists( $refund_item, 'get_quantity' ) ? abs( (float) $refund_item->get_quantity() ) : 0.0;
				if ( 'line_item' === $item_type ) {
					$qty = $raw_qty > 0.0 ? min( $raw_qty, $max_qty ) : min( 1.0, $max_qty );
				} else {
					$qty = 1.0;
				}
				if ( $qty <= 0.0 ) {
					$qty = min( 1.0, max( 0.0001, $max_qty ) );
				}

				$selected[]    = array(
					'itemIndex' => $item_indexes[ $original_id ],
					'quantity'  => self::format_quantity_string( $qty ),
					'unitPrice' => self::format_unit_price_string( $total / $qty, $precision ),
				);
				$raw_nets[]    = $total;
				$raw_taxes[]   = $tax;
				$mapped_gross += $total + $tax;
			}
		}

		if ( empty( $selected ) || abs( $mapped_gross - $refund_amount ) > 0.05 ) {
			return new WP_Error(
				'vedais_unmappable_partial_refund',
				__( 'Amount-only or unmapped partial refund cannot be automatically matched to invoice lines; please create the partial credit note manually in Doklad.ai.', 'victor-eliot-invoice-sync' ),
				array( 'retryable' => false )
			);
		}

		$decimals   = max( 0, (int) $precision );
		$scale      = pow( 10, $decimals );
		$target_net = array_sum( $raw_nets );
		$target_tax = array_sum( $raw_taxes );
		if ( method_exists( $refund, 'get_total_tax' ) ) {
			$refund_tax_total = abs( (float) $refund->get_total_tax() );
			if ( abs( ( $target_net + $refund_tax_total ) - $refund_amount ) <= 0.05 ) {
				$target_net = max( 0.0, $refund_amount - $refund_tax_total );
				$target_tax = $refund_tax_total;
			}
		}
		$net_units = self::apportion_minor_units( $raw_nets, $target_net, $decimals );
		$tax_units = self::apportion_minor_units( $raw_taxes, $target_tax, $decimals );
		$count     = count( $selected );
		for ( $i = 0; $i < $count; $i++ ) {
			$net_str                           = self::format_money_string( $net_units[ $i ] / $scale, $decimals );
			$tax_str                           = self::format_money_string( $tax_units[ $i ] / $scale, $decimals );
			$selected[ $i ]['sourceNetAmount'] = $net_str;
			$selected[ $i ]['sourceVatAmount'] = $tax_str;
			$qty_num                           = (float) $selected[ $i ]['quantity'];
			if ( abs( $qty_num - 1.0 ) < 0.000001 ) {
				$selected[ $i ]['unitPrice'] = $net_str;
			} elseif ( $qty_num > 0.0 ) {
				$selected[ $i ]['unitPrice'] = self::format_unit_price_string( ( $net_units[ $i ] / $scale ) / $qty_num, $decimals );
			}
		}

		return array( 'selectedItems' => $selected );
	}

	/**
	 * Determine document status from webhook event without treating partial payments as full settlement.
	 *
	 * @param string $event_type Webhook event name.
	 * @param array  $payload Webhook payload.
	 * @return string Empty string when document status should not be overwritten.
	 */
	public static function resolve_webhook_status( $event_type, array $payload ) {
		$payload_status = isset( $payload['status'] ) && is_scalar( $payload['status'] ) ? sanitize_key( (string) $payload['status'] ) : '';
		$fully_paid     = ( isset( $payload['fullyPaid'] ) && true === $payload['fullyPaid'] )
			|| ( isset( $payload['invoice'] ) && is_array( $payload['invoice'] ) && isset( $payload['invoice']['status'] ) && 'paid' === $payload['invoice']['status'] );

		if ( 'invoice.paid' === $event_type || 'paid' === $payload_status || ( in_array( $event_type, array( 'payment.received', 'payment.matched' ), true ) && $fully_paid ) ) {
			return 'paid';
		}
		if ( 'invoice.cancelled' === $event_type ) {
			return 'cancelled';
		}
		if ( 'invoice.overdue' === $event_type ) {
			return 'overdue';
		}
		if ( 'invoice.sent' === $event_type ) {
			return 'sent';
		}
		if ( in_array( $event_type, array( 'payment.received', 'payment.matched' ), true ) ) {
			return '';
		}
		return $payload_status;
	}

	/**
	 * Return a persistent per-WordPress-installation identifier so separate shops never collide on Idempotency-Key.
	 *
	 * @return string
	 */
	public static function get_site_scope_id() {
		$opt_name = 'vedais_site_instance_id';
		if ( function_exists( 'get_option' ) ) {
			$existing = (string) get_option( $opt_name, '' );
			if ( preg_match( '/^[a-f0-9]{8,24}$/', $existing ) ) {
				return $existing;
			}
		}
		$seed = ( function_exists( 'home_url' ) ? (string) home_url( '/' ) : __DIR__ ) . '|' . ( function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : uniqid( '', true ) );
		$id   = substr( hash( 'sha256', $seed ), 0, 12 );
		if ( function_exists( 'update_option' ) ) {
			update_option( $opt_name, $id, false );
		}
		return $id;
	}

	/**
	 * Build an ASCII-safe, installation-scoped Idempotency-Key <= 120 chars.
	 *
	 * @param string $suffix Operation-specific suffix (e.g. 'order-42-invoice').
	 * @return string
	 */
	public static function build_idempotency_key( $suffix ) {
		$clean = preg_replace( '/[^a-zA-Z0-9_\-:.]/', '-', (string) $suffix );
		$key   = 'vedais-' . self::get_site_scope_id() . '-' . trim( $clean, '-' );
		if ( strlen( $key ) > 120 ) {
			$key = substr( $key, 0, 96 ) . '-' . substr( hash( 'sha256', $key ), 0, 16 );
		}
		return $key;
	}

	/**
	 * Build deterministic order meta key for a pending idempotent operation payload.
	 *
	 * @param string $operation_slot Local order operation slot (e.g. 'doc:invoice').
	 * @return string
	 */
	public static function pending_payload_meta_key( $operation_slot ) {
		return '_vedais_pending_payload_' . md5( (string) $operation_slot );
	}

	/**
	 * Return persisted (idempotency_key + payload) envelope for retries, or build & persist a new one.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $operation_slot Local order operation slot (e.g. 'doc:invoice').
	 * @param string   $key_suffix Suffix for build_idempotency_key when creating a fresh operation.
	 * @param callable $builder Builder returning array|null|WP_Error.
	 * @return array|WP_Error Array with keys 'idempotency_key' and 'payload', or WP_Error.
	 */
	public static function get_or_create_pending_operation( WC_Order $order, $operation_slot, $key_suffix, $builder ) {
		$legacy_key = 0 === strpos( (string) $key_suffix, 'vedais-' )
			? (string) $key_suffix
			: 'vedais-' . ltrim( (string) $key_suffix, '-' );
		$meta_key   = self::pending_payload_meta_key( $operation_slot );
		$raw        = $order->get_meta( $meta_key, true );
		if ( is_string( $raw ) && '' !== $raw ) {
			$decoded = json_decode( $raw, true );
			if ( is_array( $decoded ) && array_key_exists( 'payload', $decoded ) ) {
				return array(
					'idempotency_key' => ! empty( $decoded['idempotency_key'] ) ? (string) $decoded['idempotency_key'] : $legacy_key,
					'payload'         => $decoded['payload'],
				);
			}
		}

		if ( (string) $operation_slot !== $legacy_key ) {
			$legacy_meta_key = self::pending_payload_meta_key( $legacy_key );
			$legacy_raw      = $order->get_meta( $legacy_meta_key, true );
			if ( is_string( $legacy_raw ) && '' !== $legacy_raw ) {
				$legacy_decoded = json_decode( $legacy_raw, true );
				if ( is_array( $legacy_decoded ) && array_key_exists( 'payload', $legacy_decoded ) ) {
					$migrated = array(
						'idempotency_key' => ! empty( $legacy_decoded['idempotency_key'] ) ? (string) $legacy_decoded['idempotency_key'] : $legacy_key,
						'payload'         => $legacy_decoded['payload'],
					);
					$encoded  = function_exists( 'wp_json_encode' ) ? wp_json_encode( $migrated ) : json_encode( $migrated );
					if ( is_string( $encoded ) && '' !== $encoded ) {
						$order->update_meta_data( $meta_key, $encoded );
						$order->delete_meta_data( $legacy_meta_key );
						$order->save();
					}
					return $migrated;
				}
			}
		}

		$built = call_user_func( $builder );
		if ( is_wp_error( $built ) ) {
			return $built;
		}

		$idem_key = self::build_idempotency_key( $key_suffix );
		$envelope = array(
			'idempotency_key' => $idem_key,
			'payload'         => $built,
		);
		$encoded  = function_exists( 'wp_json_encode' ) ? wp_json_encode( $envelope ) : json_encode( $envelope );
		if ( is_string( $encoded ) && '' !== $encoded ) {
			$order->update_meta_data( $meta_key, $encoded );
			$order->save();
		}

		return $envelope;
	}

	/**
	 * Backwards-compatible wrapper returning payload only.
	 */
	public static function get_or_create_pending_payload( WC_Order $order, $operation_key, $builder ) {
		$res = self::get_or_create_pending_operation( $order, $operation_key, $operation_key, $builder );
		return is_wp_error( $res ) ? $res : $res['payload'];
	}

	/**
	 * Delete persisted pending payload after operation succeeds.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $operation_key Operation slot or legacy identifier.
	 * @param string   $key_suffix Optional key suffix to also purge any unmigrated legacy meta entry.
	 */
	public static function clear_pending_payload( WC_Order $order, $operation_key, $key_suffix = '' ) {
		$order->delete_meta_data( self::pending_payload_meta_key( $operation_key ) );
		if ( '' !== (string) $key_suffix ) {
			$legacy_key = 0 === strpos( (string) $key_suffix, 'vedais-' )
				? (string) $key_suffix
				: 'vedais-' . ltrim( (string) $key_suffix, '-' );
			$order->delete_meta_data( self::pending_payload_meta_key( $legacy_key ) );
		}
	}

	/**
	 * Keep pending payload on uncertain/retryable errors (timeouts, 5xx, 409), clear only on definitive 4xx validation errors.
	 *
	 * @param mixed $error WP_Error from API request.
	 * @return bool
	 */
	public static function should_clear_pending_payload_on_error( $error ) {
		if ( ! is_wp_error( $error ) ) {
			return false;
		}
		$data   = $error->get_error_data();
		$status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0;
		$retry  = is_array( $data ) && ! empty( $data['retryable'] );
		return ! $retry && $status >= 400 && $status < 500 && 409 !== $status;
	}

	/**
	 * Retrieve the server-generated child tax invoice created when a proforma is paid.
	 *
	 * @param VEDAIS_API_Client $api API client.
	 * @param string            $proforma_id Proforma ID.
	 * @param array             $payment_data Decoded payment or webhook payload.
	 * @return array|null
	 */
	public static function extract_or_fetch_proforma_child_invoice( VEDAIS_API_Client $api, $proforma_id, array $payment_data ) {
		if ( isset( $payment_data['generatedInvoice'] ) && is_array( $payment_data['generatedInvoice'] ) && ! empty( $payment_data['generatedInvoice']['id'] ) ) {
			return $payment_data['generatedInvoice'];
		}
		if ( ! empty( $payment_data['generatedInvoiceId'] ) ) {
			$child_res = $api->request( 'GET', '/invoices/' . rawurlencode( (string) $payment_data['generatedInvoiceId'] ) );
			if ( ! is_wp_error( $child_res ) && isset( $child_res['data']['id'] ) ) {
				return $child_res['data'];
			}
		}
		$list_res = $api->request( 'GET', '/invoices?type=invoice&parentInvoiceId=' . rawurlencode( (string) $proforma_id ) . '&limit=10' );
		if ( is_wp_error( $list_res ) || ! isset( $list_res['data'] ) || ! is_array( $list_res['data'] ) ) {
			return null;
		}
		$rows = isset( $list_res['data']['data'] ) && is_array( $list_res['data']['data'] ) ? $list_res['data']['data'] : $list_res['data'];
		foreach ( $rows as $row ) {
			if (
				is_array( $row )
				&& isset( $row['parentInvoiceId'] )
				&& (string) $row['parentInvoiceId'] === (string) $proforma_id
				&& ! empty( $row['id'] )
				&& ( ! isset( $row['status'] ) || 'cancelled' !== (string) $row['status'] )
			) {
				return $row;
			}
		}
		return null;
	}
}
