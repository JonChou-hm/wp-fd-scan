<?php
/**
 * Core (Lite) dynamic tags — marketing essentials.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Summary.
 *
 * @return void
 */
function wpext_dealpulse_register_basic_dynamic_tags() {
	$register = static function ( $name, $label, $group, $callback, $args = array() ) {
		wpext_dealpulse_register_dynamic_tag(
			$group,
			new WPEXT_Dealpulse_Dynamic_Tag_Callback( $name, $label, $group, $callback, $args ),
			wpext_dealpulse_dynamic_tag_group_label( $group )
		);
	};

	// General — site & store.
	$register(
		'site_name',
		__( 'Site name', 'dealpulse' ),
		'general',
		static function () {
			return get_bloginfo( 'name' );
		},
		array(
			'contexts' => array( 'deal', 'product', 'cart' ),
			'priority' => 5,
		)
	);

	$register(
		'site_url',
		__( 'Site URL', 'dealpulse' ),
		'general',
		static function () {
			return home_url( '/' );
		},
		array( 'contexts' => array( 'deal', 'product', 'cart' ) )
	);

	$register(
		'shop_url',
		__( 'Shop URL', 'dealpulse' ),
		'general',
		static function () {
			return function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' );
		},
		array( 'contexts' => array( 'deal', 'product', 'cart' ) )
	);

	$register(
		'cart_url',
		__( 'Cart URL', 'dealpulse' ),
		'general',
		static function () {
			return function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : home_url( '/' );
		},
		array( 'contexts' => array( 'deal', 'cart' ) )
	);

	$register(
		'store_email',
		__( 'Store email', 'dealpulse' ),
		'general',
		static function () {
			return get_option( 'woocommerce_email_from_address', get_option( 'admin_email' ) );
		},
		array( 'contexts' => array( 'deal', 'product', 'cart' ) )
	);

	$register(
		'current_date',
		__( 'Current date', 'dealpulse' ),
		'general',
		static function () {
			return wp_date( get_option( 'date_format' ) );
		},
		array( 'contexts' => array( 'deal', 'product', 'cart' ) )
	);

	$register(
		'current_time',
		__( 'Current time', 'dealpulse' ),
		'general',
		static function () {
			return wp_date( get_option( 'time_format' ) );
		},
		array( 'contexts' => array( 'deal', 'product', 'cart' ) )
	);

	// Deal — urgency & timing.
	$register(
		'deal_name',
		__( 'Deal name', 'dealpulse' ),
		'deal',
		static function ( $ctx ) {
			return isset( $ctx['deal_title'] ) ? (string) $ctx['deal_title'] : '';
		}
	);

	$register(
		'deal_start_date',
		__( 'Deal start date', 'dealpulse' ),
		'deal',
		static function ( $ctx ) {
			return wpext_dealpulse_format_dynamic_datetime( $ctx['start_at'] ?? '', 'date' );
		}
	);

	$register(
		'deal_end_date',
		__( 'Deal end date', 'dealpulse' ),
		'deal',
		static function ( $ctx ) {
			return wpext_dealpulse_format_dynamic_datetime( $ctx['end_at'] ?? '', 'date' );
		}
	);

	$register(
		'deal_start_time',
		__( 'Deal start time', 'dealpulse' ),
		'deal',
		static function ( $ctx ) {
			return wpext_dealpulse_format_dynamic_datetime( $ctx['start_at'] ?? '', 'time' );
		}
	);

	$register(
		'deal_end_time',
		__( 'Deal end time', 'dealpulse' ),
		'deal',
		static function ( $ctx ) {
			return wpext_dealpulse_format_dynamic_datetime( $ctx['end_at'] ?? '', 'time' );
		}
	);

	$register(
		'days_remaining',
		__( 'Days remaining', 'dealpulse' ),
		'deal',
		static function ( $ctx ) {
			return (string) wpext_dealpulse_dynamic_remaining_part( $ctx, 'days' );
		}
	);

	$register(
		'hours_remaining',
		__( 'Hours remaining', 'dealpulse' ),
		'deal',
		static function ( $ctx ) {
			return (string) wpext_dealpulse_dynamic_remaining_part( $ctx, 'hours' );
		}
	);

	$register(
		'minutes_remaining',
		__( 'Minutes remaining', 'dealpulse' ),
		'deal',
		static function ( $ctx ) {
			return (string) wpext_dealpulse_dynamic_remaining_part( $ctx, 'minutes' );
		}
	);

	$register(
		'countdown_timer',
		__( 'Countdown timer (component)', 'dealpulse' ),
		'deal',
		static function () {
			return '';
		},
		array( 'contexts' => array( 'deal', 'product' ) )
	);

	$register(
		'counter_bar',
		__( 'Counter bar (component)', 'dealpulse' ),
		'deal',
		static function () {
			return '';
		},
		array( 'contexts' => array( 'deal', 'product' ) )
	);

	// Inventory urgency.
	$register(
		'remaining_units',
		__( 'Remaining units', 'dealpulse' ),
		'inventory',
		static function ( $ctx ) {
			return isset( $ctx['remaining_units'] ) ? (string) $ctx['remaining_units'] : '0';
		},
		array( 'contexts' => array( 'deal', 'product' ) )
	);

	$register(
		'sold_units',
		__( 'Sold units', 'dealpulse' ),
		'inventory',
		static function ( $ctx ) {
			return isset( $ctx['sold_units'] ) ? (string) $ctx['sold_units'] : '0';
		},
		array( 'contexts' => array( 'deal', 'product' ) )
	);

	$register(
		'total_units',
		__( 'Total units goal', 'dealpulse' ),
		'inventory',
		static function ( $ctx ) {
			return isset( $ctx['total_units'] ) ? (string) $ctx['total_units'] : '0';
		},
		array( 'contexts' => array( 'deal', 'product' ) )
	);

	$register(
		'stock_percent',
		__( 'Stock sold (%)', 'dealpulse' ),
		'inventory',
		static function ( $ctx ) {
			return isset( $ctx['stock_percent'] ) ? (string) $ctx['stock_percent'] : '0';
		},
		array( 'contexts' => array( 'deal', 'product' ) )
	);

	// Product (when on product page).
	$register(
		'product_name',
		__( 'Product name', 'dealpulse' ),
		'product',
		static function ( $ctx ) {
			return isset( $ctx['product_name'] ) ? (string) $ctx['product_name'] : '';
		},
		array( 'contexts' => array( 'product', 'deal' ) )
	);

	$register(
		'product_price',
		__( 'Product regular price', 'dealpulse' ),
		'product',
		static function ( $ctx ) {
			return isset( $ctx['product_price'] ) ? (string) $ctx['product_price'] : '';
		},
		array( 'contexts' => array( 'product' ) )
	);

	$register(
		'product_sale_price',
		__( 'Product sale price', 'dealpulse' ),
		'product',
		static function ( $ctx ) {
			return isset( $ctx['product_sale_price'] ) ? (string) $ctx['product_sale_price'] : '';
		},
		array( 'contexts' => array( 'product' ) )
	);

	$register(
		'product_url',
		__( 'Product URL', 'dealpulse' ),
		'product',
		static function ( $ctx ) {
			return isset( $ctx['product_url'] ) ? (string) $ctx['product_url'] : '';
		},
		array( 'contexts' => array( 'product', 'deal' ) )
	);

	$register(
		'discount_percent',
		__( 'Discount (%)', 'dealpulse' ),
		'product',
		static function ( $ctx ) {
			return isset( $ctx['discount_percent'] ) ? (string) $ctx['discount_percent'] : '';
		},
		array( 'contexts' => array( 'product', 'deal' ) )
	);

	// Customer (logged-in).
	$register(
		'customer_first_name',
		__( 'Customer first name', 'dealpulse' ),
		'customer',
		static function () {
			if ( ! is_user_logged_in() ) {
				return '';
			}
			return (string) get_user_meta( get_current_user_id(), 'first_name', true );
		},
		array( 'contexts' => array( 'deal', 'product', 'cart' ) )
	);

	$register(
		'customer_email',
		__( 'Customer email', 'dealpulse' ),
		'customer',
		static function () {
			if ( ! is_user_logged_in() ) {
				return '';
			}
			$user = wp_get_current_user();
			return $user ? (string) $user->user_email : '';
		},
		array( 'contexts' => array( 'deal', 'product', 'cart' ) )
	);
}

add_action( 'wpext_dealpulse_dynamic_tags_loaded', 'wpext_dealpulse_register_basic_dynamic_tags', 5 );

/**
 * Summary.
 *
 * @param string $group Group key.
 * @return string
 */
function wpext_dealpulse_dynamic_tag_group_label( $group ) {
	$labels = array(
		'general'   => __( 'General', 'dealpulse' ),
		'deal'  => __( 'Deal', 'dealpulse' ),
		'inventory' => __( 'Inventory & urgency', 'dealpulse' ),
		'product'   => __( 'Product', 'dealpulse' ),
		'customer'  => __( 'Customer', 'dealpulse' ),
		'cart'      => __( 'Cart', 'dealpulse' ),
	);

	return $labels[ $group ] ?? ucfirst( $group );
}

/**
 * Summary.
 *
 * @param string $datetime Datetime string.
 * @param string $part     date|time|datetime.
 * @return string
 */
function wpext_dealpulse_format_dynamic_datetime( $datetime, $part = 'datetime' ) {
	if ( '' === $datetime ) {
		return '';
	}

	$ts = strtotime( $datetime );
	if ( ! $ts ) {
		return '';
	}

	if ( 'date' === $part ) {
		return wp_date( get_option( 'date_format' ), $ts );
	}
	if ( 'time' === $part ) {
		return wp_date( get_option( 'time_format' ), $ts );
	}

	return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $ts );
}

/**
 * Summary.
 *
 * @param array<string, mixed> $context Context.
 * @param string               $part    days|hours|minutes.
 * @return int
 */
function wpext_dealpulse_dynamic_remaining_part( $context, $part ) {
	$end = $context['end_at'] ?? '';
	if ( '' === $end ) {
		return 0;
	}

	$end_ts = class_exists( 'WPEXT_Dealpulse_Schedule_Resolver' )
		? WPEXT_Dealpulse_Schedule_Resolver::get_store_timestamp( $end )
		: strtotime( $end );

	if ( ! $end_ts ) {
		return 0;
	}

	$now       = class_exists( 'WPEXT_Dealpulse_Schedule_Resolver' )
		? WPEXT_Dealpulse_Schedule_Resolver::get_now_timestamp()
		: time();
	$remaining = max( 0, $end_ts - $now );

	if ( 'days' === $part ) {
		return (int) floor( $remaining / DAY_IN_SECONDS );
	}
	if ( 'hours' === $part ) {
		return (int) floor( ( $remaining % DAY_IN_SECONDS ) / HOUR_IN_SECONDS );
	}

	return (int) floor( ( $remaining % HOUR_IN_SECONDS ) / MINUTE_IN_SECONDS );
}
