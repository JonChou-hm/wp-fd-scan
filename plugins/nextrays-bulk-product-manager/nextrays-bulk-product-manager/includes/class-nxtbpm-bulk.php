<?php
/**
 * Bulk edit engine for Nextrays Bulk Product Manager.
 *
 * FREE VERSION (wordpress.org): bulk operations on all 10 editable
 * fields — title, regular price, sale price, SKU, stock quantity,
 * stock status, categories, tags, featured and status. Modes: set for
 * all fields; increase and decrease (fixed amount or percent) for the
 * numeric fields only. The Pro version adds bulk editing of the
 * remaining 12 fields, find & replace, taxonomy operations, bulk
 * delete and duplication, and undo/history.
 *
 * Applies a list of operations to an explicit list of product IDs.
 * The engine operates ONLY on the IDs it is given and never re-derives a
 * product set from filters server-side: the caller (AJAX handler) builds
 * the ID list from the user's selection and hands it in. This is the
 * central safety rule — a bulk run must never touch products the user
 * did not select.
 *
 * All writes go through WooCommerce CRUD, so HPOS (custom order tables)
 * and the product lookup table stay consistent. Every product is handled
 * in isolation: one product's validation error never blocks the others.
 * Each product's before/after snapshot is diffed so the caller can
 * report exactly what changed — and so the QA snapshot suite can prove
 * that untouched products are byte-identical.
 *
 * @package Bulk_Product_Manager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NXTBPM_Bulk {

	/**
	 * Maximum products per apply_bulk() call. The AJAX handler chunks
	 * larger runs into batches of this size.
	 */
	const CHUNK_SIZE = 25;

	/**
	 * Fields the free bulk engine supports: all 10 editable fields.
	 * The order matches NXTBPM_Product_Service::get_editable_fields().
	 */
	const BULK_FIELDS = array(
		'title',
		'regular_price',
		'sale_price',
		'sku',
		'stock_quantity',
		'stock_status',
		'categories',
		'tags',
		'featured',
		'status',
	);

	/**
	 * Numeric fields (support increase / decrease).
	 */
	const NUMERIC_FIELDS = array( 'regular_price', 'sale_price', 'stock_quantity' );

	/**
	 * Get the bulk field definitions (key => label + type, plus the
	 * option list for select fields) for the bulk panel UI.
	 *
	 * @return array
	 */
	public static function get_bulk_fields() {
		$all    = NXTBPM_Product_Service::get_editable_fields();
		$fields = array();
		foreach ( self::BULK_FIELDS as $key ) {
			if ( ! isset( $all[ $key ] ) ) {
				continue;
			}
			$fields[ $key ] = array(
				'label' => $all[ $key ]['label'],
				'type'  => $all[ $key ]['type'],
			);
			// Select fields carry their option list so the panel can
			// render a dropdown without hard-coding values in JS.
			if ( 'select' === $all[ $key ]['type'] ) {
				if ( 'stock_status' === $key ) {
					$fields[ $key ]['options'] = NXTBPM_Product_Service::get_stock_statuses();
				} elseif ( 'status' === $key ) {
					$fields[ $key ]['options'] = NXTBPM_Product_Service::get_statuses();
				}
			}
		}
		return $fields;
	}

	/**
	 * Validate and sanitise a raw operations array.
	 *
	 * @param mixed $operations Raw operations (decoded JSON).
	 * @return array|WP_Error Sanitised operations, or WP_Error.
	 */
	public static function sanitize_operations( $operations ) {
		if ( ! is_array( $operations ) || empty( $operations ) ) {
			return new WP_Error( 'nxtbpm_no_operations', __( 'No operations given.', 'nextrays-bulk-product-manager' ) );
		}

		$allowed_modes = array( 'set', 'increase', 'decrease' );
		$clean         = array();
		foreach ( $operations as $op ) {
			if ( ! is_array( $op ) || empty( $op['field'] ) ) {
				return new WP_Error( 'nxtbpm_bad_operation', __( 'Each operation needs a field.', 'nextrays-bulk-product-manager' ) );
			}
			$field = sanitize_key( $op['field'] );
			if ( ! in_array( $field, self::BULK_FIELDS, true ) ) {
				return new WP_Error(
					'nxtbpm_bad_operation',
					sprintf(
						/* translators: %s: field key. */
						__( 'Field "%s" cannot be bulk edited.', 'nextrays-bulk-product-manager' ),
						$field
					)
				);
			}
			$mode = isset( $op['mode'] ) ? sanitize_key( $op['mode'] ) : 'set';
			if ( ! in_array( $mode, $allowed_modes, true ) ) {
				return new WP_Error(
					'nxtbpm_bad_operation',
					sprintf(
						/* translators: %s: mode name. */
						__( 'Unknown mode "%s".', 'nextrays-bulk-product-manager' ),
						$mode
					)
				);
			}
			if ( ( 'increase' === $mode || 'decrease' === $mode ) && ! in_array( $field, self::NUMERIC_FIELDS, true ) ) {
				return new WP_Error( 'nxtbpm_bad_operation', __( 'Only numeric fields support increase / decrease.', 'nextrays-bulk-product-manager' ) );
			}

			$value = isset( $op['value'] ) ? $op['value'] : '';
			$value = self::sanitize_bulk_value( $field, $mode, $value );
			if ( is_wp_error( $value ) ) {
				return $value;
			}

			$clean_op = array(
				'field' => $field,
				'mode'  => $mode,
				'value' => $value,
			);
			if ( 'increase' === $mode || 'decrease' === $mode ) {
				$unit              = isset( $op['unit'] ) ? sanitize_key( $op['unit'] ) : 'fixed';
				$clean_op['unit']  = in_array( $unit, array( 'fixed', 'percent' ), true ) ? $unit : 'fixed';
			}
			$clean[] = $clean_op;
		}

		return $clean;
	}

	/**
	 * Validate and sanitise one operation value for its field and mode.
	 *
	 * Every field the product service can set is bulk-editable: set for
	 * all fields; increase / decrease only for the numeric fields.
	 * An empty value on a set operation clears the field where the
	 * service supports clearing (prices, SKU, stock quantity,
	 * categories, tags); a title may not be cleared.
	 *
	 * @param string $field Field key.
	 * @param string $mode  Operation mode (set / increase / decrease).
	 * @param mixed  $value Raw value.
	 * @return mixed|WP_Error Sanitised value, or WP_Error.
	 */
	protected static function sanitize_bulk_value( $field, $mode, $value ) {
		$err = 'nxtbpm_bad_operation';

		// Numeric fields: increase / decrease need a numeric value;
		// set accepts a number or an empty value (clears the field).
		if ( in_array( $field, self::NUMERIC_FIELDS, true ) ) {
			if ( 'set' === $mode && ( '' === $value || null === $value ) ) {
				return '';
			}
			if ( ! is_numeric( $value ) ) {
				return new WP_Error( $err, __( 'Numeric operations need a numeric value.', 'nextrays-bulk-product-manager' ) );
			}
			return (string) $value;
		}

		// Select fields: the value must be one of the service's options.
		if ( 'stock_status' === $field ) {
			$value = sanitize_key( $value );
			if ( ! array_key_exists( $value, NXTBPM_Product_Service::get_stock_statuses() ) ) {
				return new WP_Error( $err, __( 'Invalid stock status.', 'nextrays-bulk-product-manager' ) );
			}
			return $value;
		}
		if ( 'status' === $field ) {
			$value = sanitize_key( $value );
			if ( ! array_key_exists( $value, NXTBPM_Product_Service::get_statuses() ) ) {
				return new WP_Error( $err, __( 'Invalid product status.', 'nextrays-bulk-product-manager' ) );
			}
			return $value;
		}

		// Multi-value fields (categories, tags): an array of term IDs,
		// or a comma-separated string of IDs; an empty value clears.
		if ( 'categories' === $field || 'tags' === $field ) {
			if ( '' === $value || null === $value ) {
				return array();
			}
			if ( ! is_array( $value ) ) {
				$value = explode( ',', (string) $value );
			}
			$ids = array();
			foreach ( (array) $value as $id ) {
				$id = absint( $id );
				if ( $id > 0 ) {
					$ids[] = $id;
				}
			}
			return array_values( array_unique( $ids ) );
		}

		// Featured: a yes/no value, normalised to '1' / '0'.
		if ( 'featured' === $field ) {
			if ( is_bool( $value ) ) {
				return $value ? '1' : '0';
			}
			$value = strtolower( trim( (string) $value ) );
			if ( in_array( $value, array( '1', 'yes', 'true' ), true ) ) {
				return '1';
			}
			if ( in_array( $value, array( '0', 'no', 'false', '' ), true ) ) {
				return '0';
			}
			return new WP_Error( $err, __( 'Featured must be Yes or No.', 'nextrays-bulk-product-manager' ) );
		}

		// Text fields: title (must not be empty) and SKU (may be cleared).
		if ( 'title' === $field ) {
			$value = sanitize_text_field( (string) $value );
			if ( '' === $value ) {
				return new WP_Error( $err, __( 'Title cannot be empty.', 'nextrays-bulk-product-manager' ) );
			}
			return $value;
		}
		if ( 'sku' === $field ) {
			return sanitize_text_field( (string) $value );
		}

		return new WP_Error( $err, __( 'Field cannot be bulk edited.', 'nextrays-bulk-product-manager' ) );
	}

	/**
	 * Apply operations to a list of product IDs.
	 *
	 * @param array $ids        Product IDs (explicit selection only).
	 * @param array $operations Sanitised operations from sanitize_operations().
	 * @return array ['updated'=>[product IDs], 'errors'=>[['product_id'=>, 'message'=>]], 'notices'=>[['message'=>]], 'changes'=>[id=>[field=>['old'=>,'new'=>]]]]
	 */
	public static function apply_bulk( $ids, $operations ) {
		$ids = array_values( array_unique( array_map( 'absint', (array) $ids ) ) );
		$ids = array_filter(
			$ids,
			function ( $id ) {
				return $id > 0;
			}
		);

		$result = array(
			'updated' => array(),
			'errors'  => array(),
			'notices' => array(),
			'changes' => array(),
		);

		$stock_status_blocked = array(); // stock-managed products whose status WC re-derived.
		$stock_status_var     = array(); // variable parents (status comes from variations).
		$price_var            = array(); // variable parents (price comes from variations).
		$changes              = array();

		foreach ( $ids as $id ) {
			$product = wc_get_product( $id );
			if ( ! $product ) {
				$result['errors'][] = array(
					'product_id' => $id,
					'message'    => __( 'Product not found.', 'nextrays-bulk-product-manager' ),
				);
				continue;
			}

			$before = NXTBPM_Product_Service::get_snapshot( $id );
			if ( is_wp_error( $before ) ) {
				$result['errors'][] = array(
					'product_id' => $id,
					'message'    => $before->get_error_message(),
				);
				continue;
			}

			$failed = false;
			foreach ( $operations as $op ) {
				$field   = $op['field'];
				$current = NXTBPM_Product_Service::get_field_value( $product, $field );
				$new     = self::compute_value( $field, $op, $current );
				if ( is_wp_error( $new ) ) {
					$result['errors'][] = array(
						'product_id' => $id,
						'message'    => $new->get_error_message(),
					);
					$failed             = true;
					break;
				}
				$set = NXTBPM_Product_Service::set_field_value( $product, $field, $new );
				if ( is_wp_error( $set ) ) {
					$result['errors'][] = array(
						'product_id' => $id,
						'message'    => $set->get_error_message(),
					);
					$failed             = true;
					break;
				}
			}
			if ( $failed ) {
				continue;
			}

			try {
				$product->save();
			} catch ( \Exception $e ) {
				$result['errors'][] = array(
					'product_id' => $id,
					'message'    => $e->getMessage(),
				);
				continue;
			} catch ( \Throwable $e ) {
				$result['errors'][] = array(
					'product_id' => $id,
					'message'    => $e->getMessage(),
				);
				continue;
			}

			$after = NXTBPM_Product_Service::get_snapshot( $id );
			if ( is_wp_error( $after ) ) {
				$result['errors'][] = array(
					'product_id' => $id,
					'message'    => $after->get_error_message(),
				);
				continue;
			}
			$diff = self::diff_snapshots( $before, $after );
			if ( ! empty( $diff ) ) {
				$result['updated'][] = $id;
				$changes[ $id ]      = $diff;
			}

			// WooCommerce re-derives stock status from quantity for
			// stock-managed products and from variations for variable
			// parents, so a requested stock_status change can silently
			// not stick. Report it instead of failing silently.
			foreach ( $operations as $op ) {
				if ( 'stock_status' !== $op['field'] ) {
					continue;
				}
				if ( isset( $diff['stock_status'] ) ) {
					continue;
				}
				if ( 'variable' === $product->get_type() ) {
					$stock_status_var[] = $id;
				} elseif ( $product->get_manage_stock( 'edit' ) ) {
					$stock_status_blocked[] = $id;
				}
			}

			// Variable parents get their price from their variations, so
			// a price operation on a variable parent does not change its
			// displayed price. Report it instead of failing silently.
			foreach ( $operations as $op ) {
				if ( ! in_array( $op['field'], array( 'regular_price', 'sale_price' ), true ) ) {
					continue;
				}
				if ( isset( $diff[ $op['field'] ] ) ) {
					continue;
				}
				if ( 'variable' === $product->get_type() ) {
					$price_var[] = $id;
				}
			}
		}

		if ( $stock_status_blocked ) {
			$result['notices'][] = array(
				'message' => sprintf(
					/* translators: %d: number of products. */
					_n(
						'%d product is stock-managed, so WooCommerce sets its stock status from the quantity — the requested stock status was not applied.',
						'%d products are stock-managed, so WooCommerce sets their stock status from the quantity — the requested stock status was not applied.',
						count( $stock_status_blocked ),
						'nextrays-bulk-product-manager'
					),
					count( $stock_status_blocked )
				),
			);
		}
		if ( $stock_status_var ) {
			$result['notices'][] = array(
				'message' => sprintf(
					/* translators: %d: number of products. */
					_n(
						'%d product is a variable product, so WooCommerce derives its stock status from its variations — expand the product in the grid and edit its variations instead.',
						'%d products are variable products, so WooCommerce derives their stock status from their variations — expand the products in the grid and edit their variations instead.',
						count( $stock_status_var ),
						'nextrays-bulk-product-manager'
					),
					count( $stock_status_var )
				),
			);
		}
		if ( $price_var ) {
			$result['notices'][] = array(
				'message' => sprintf(
					/* translators: %d: number of products. */
					_n(
						'%d product is a variable product, so its price comes from its variations — expand the product in the grid and edit the variation prices instead.',
						'%d products are variable products, so their prices come from their variations — expand the products in the grid and edit the variation prices instead.',
						count( $price_var ),
						'nextrays-bulk-product-manager'
					),
					count( $price_var )
				),
			);
		}

		$result['changes'] = $changes;
		return $result;
	}

	/**
	 * Compute the new value for one operation from the current value.
	 *
	 * @param string $field   Field key.
	 * @param array  $op      Sanitised operation.
	 * @param mixed  $current Current field value.
	 * @return mixed|WP_Error New value, or WP_Error.
	 */
	protected static function compute_value( $field, $op, $current ) {
		$mode  = $op['mode'];
		$value = $op['value'];

		if ( 'set' === $mode ) {
			return $value;
		}

		// increase / decrease: numeric fields only (validated earlier).
		$base = '' === $current || null === $current ? 0 : (float) $current;
		$amt  = (float) $value;
		if ( isset( $op['unit'] ) && 'percent' === $op['unit'] ) {
			$amt = $base * $amt / 100;
		}
		$result = 'increase' === $mode ? $base + $amt : $base - $amt;
		if ( $result < 0 ) {
			return new WP_Error( 'nxtbpm_invalid_value', __( 'The result would be negative.', 'nextrays-bulk-product-manager' ) );
		}
		if ( 'stock_quantity' === $field ) {
			return (string) (int) round( $result );
		}
		// Prices round to 2 decimals (currency): 19.99 + 10% is 21.99,
		// not 21.989. (wc_format_decimal() with no $dp does NOT round.)
		return (string) round( $result, 2 );
	}

	/**
	 * Diff two snapshots: [field => ['old'=>, 'new'=>]] for changed fields.
	 *
	 * @param array $before Before snapshot.
	 * @param array $after  After snapshot.
	 * @return array
	 */
	public static function diff_snapshots( $before, $after ) {
		$diff = array();
		$keys = array_unique( array_merge( array_keys( $before ), array_keys( $after ) ) );
		foreach ( $keys as $key ) {
			$old = isset( $before[ $key ] ) ? $before[ $key ] : null;
			$new = isset( $after[ $key ] ) ? $after[ $key ] : null;
			if ( ! self::values_equal( $old, $new ) ) {
				$diff[ $key ] = array(
					'old' => $old,
					'new' => $new,
				);
			}
		}
		return $diff;
	}

	/**
	 * Loose value comparison (numeric strings compare as numbers, arrays
	 * compare order-insensitively).
	 *
	 * @param mixed $a First value.
	 * @param mixed $b Second value.
	 * @return bool
	 */
	protected static function values_equal( $a, $b ) {
		if ( is_array( $a ) && is_array( $b ) ) {
			sort( $a );
			sort( $b );
			return $a === $b;
		}
		if ( is_numeric( $a ) && is_numeric( $b ) ) {
			return (float) $a === (float) $b;
		}
		if ( '' === $a && null === $b ) {
			return true;
		}
		if ( null === $a && '' === $b ) {
			return true;
		}
		return $a === $b;
	}
}
