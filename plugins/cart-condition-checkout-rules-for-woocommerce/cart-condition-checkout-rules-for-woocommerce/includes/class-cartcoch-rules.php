<?php
defined( 'ABSPATH' ) || exit;

/**
 * Rule storage and sanitising. Rules live in one option.
 */
class CARTCOCH_Rules {

	const OPTION = 'cartcoch_rules';

	public static function actions() {
		return array(
			'hide_shipping' => __( 'Hide shipping methods', 'cart-condition-checkout-rules-for-woocommerce' ),
			'hide_payment'  => __( 'Hide payment gateways', 'cart-condition-checkout-rules-for-woocommerce' ),
			'add_fee'       => __( 'Add a fee', 'cart-condition-checkout-rules-for-woocommerce' ),
		);
	}

	public static function all() {
		$rules = get_option( self::OPTION, array() );
		return is_array( $rules ) ? $rules : array();
	}

	public static function enabled_by_action( $action ) {
		$out = array();
		foreach ( self::all() as $rule ) {
			if ( ! empty( $rule['enabled'] ) && isset( $rule['action'] ) && $rule['action'] === $action ) {
				$out[] = $rule;
			}
		}
		return $out;
	}

	public static function get( $id ) {
		foreach ( self::all() as $rule ) {
			if ( $rule['id'] === $id ) {
				return $rule;
			}
		}
		return null;
	}

	public static function save_all( array $rules ) {
		update_option( self::OPTION, array_values( $rules ), false );
		// Shipping rates are cached per package. Invalidate so rule edits apply at once.
		if ( class_exists( 'WC_Cache_Helper' ) ) {
			WC_Cache_Helper::get_transient_version( 'shipping', true );
		}
	}

	public static function upsert( array $rule ) {
		$rules = self::all();
		$found = false;
		foreach ( $rules as $i => $r ) {
			if ( $r['id'] === $rule['id'] ) {
				$rules[ $i ] = $rule;
				$found       = true;
			}
		}
		if ( ! $found ) {
			$rules[] = $rule;
		}
		self::save_all( $rules );
	}

	public static function delete( $id ) {
		$rules = array_filter(
			self::all(),
			static function ( $r ) use ( $id ) {
				return $r['id'] !== $id;
			}
		);
		self::save_all( $rules );
	}

	public static function new_id() {
		return 'r' . strtolower( wp_generate_password( 8, false, false ) );
	}

	/**
	 * Clean raw form input into a stored rule.
	 */
	public static function sanitize( $raw, $id ) {
		$raw     = is_array( $raw ) ? wp_unslash( $raw ) : array();
		$actions = self::actions();
		$action  = isset( $raw['action'] ) && isset( $actions[ $raw['action'] ] ) ? $raw['action'] : 'hide_shipping';

		$rule = array(
			'id'         => $id,
			'title'      => isset( $raw['title'] ) ? sanitize_text_field( $raw['title'] ) : '',
			'enabled'    => ! empty( $raw['enabled'] ) ? 1 : 0,
			'action'     => $action,
			'match'      => ( isset( $raw['match'] ) && 'any' === $raw['match'] ) ? 'any' : 'all',
			'targets'    => array(),
			'fee'        => array(
				'label'   => 'Fee',
				'type'    => 'fixed',
				'amount'  => 0,
				'taxable' => 0,
			),
			'conditions' => array(),
		);
		if ( '' === $rule['title'] ) {
			$rule['title'] = $actions[ $action ];
		}

		if ( 'hide_shipping' === $action || 'hide_payment' === $action ) {
			$targets = isset( $raw['targets'] ) && is_array( $raw['targets'] ) ? $raw['targets'] : array();
			$rule['targets'] = array_values( array_filter( array_map( 'sanitize_text_field', $targets ) ) );
		}

		if ( 'add_fee' === $action ) {
			$fee               = isset( $raw['fee'] ) && is_array( $raw['fee'] ) ? $raw['fee'] : array();
			$rule['fee']['label']   = isset( $fee['label'] ) && '' !== trim( $fee['label'] ) ? sanitize_text_field( $fee['label'] ) : __( 'Fee', 'cart-condition-checkout-rules-for-woocommerce' );
			$rule['fee']['type']    = ( isset( $fee['type'] ) && 'percent' === $fee['type'] ) ? 'percent' : 'fixed';
			$rule['fee']['amount']  = isset( $fee['amount'] ) ? (float) wc_format_decimal( $fee['amount'] ) : 0;
			$rule['fee']['taxable'] = ! empty( $fee['taxable'] ) ? 1 : 0;
		}

		$types = CARTCOCH_Conditions::types();
		$ops   = CARTCOCH_Conditions::operators();
		$conds = isset( $raw['conditions'] ) && is_array( $raw['conditions'] ) ? $raw['conditions'] : array();
		foreach ( $conds as $c ) {
			if ( ! is_array( $c ) || empty( $c['type'] ) || ! isset( $types[ $c['type'] ] ) ) {
				continue;
			}
			$type = $c['type'];
			// The chosen shipping method does not exist yet while shipping rates are being filtered.
			if ( 'hide_shipping' === $action && 'shipping_method' === $type ) {
				continue;
			}
			$kind = $types[ $type ]['kind'];
			$op   = isset( $c['op'] ) ? $c['op'] : '';
			if ( 'number' === $kind ) {
				if ( ! in_array( $op, array( 'lt', 'lte', 'gt', 'gte', 'eq' ), true ) || ! isset( $c['value'] ) || is_array( $c['value'] ) || ! is_numeric( $c['value'] ) ) {
					continue;
				}
				$value = (float) $c['value'];
			} else {
				if ( ! in_array( $op, array( 'in', 'not_in' ), true ) ) {
					continue;
				}
				$value = isset( $c['value'] ) && is_array( $c['value'] ) ? array_values( array_filter( array_map( 'sanitize_text_field', $c['value'] ), 'strlen' ) ) : array();
				if ( empty( $value ) ) {
					continue;
				}
			}
			if ( ! isset( $ops[ $op ] ) ) {
				continue;
			}
			$rule['conditions'][] = array(
				'type'  => $type,
				'op'    => $op,
				'value' => $value,
			);
		}
		return $rule;
	}
}
