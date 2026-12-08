<?php
/**
 * Plugin Name:       Vickery Finance Calculators
 * Plugin URI:        https://vickeryfinance.com
 * Description:       Six free small-business and money calculators — Rental Property ROI, Freelance Tax Estimator (2025 federal tables), Break-Even, Mortgage Payoff, Profit Margin & Markup, and a Savings Goal planner. Know your numbers, without the accounting software.
 * Version:           1.0.2
 * Requires at least: 5.6
 * Requires PHP:      7.4
 * Author:            Vickery Finance
 * Author URI:        https://profiles.wordpress.org/vickeryfinance/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       vickery-finance-calculators
 *
 * Vickery Finance Calculators is free software: you can redistribute it
 * and/or modify it under the terms of the GNU General Public License as
 * published by the Free Software Foundation, either version 2 of the
 * License, or (at your option) any later version.
 *
 * Vickery Finance Calculators is distributed in the hope that it will be
 * useful, but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU
 * General Public License for more details.
 *
 * @package VickeryFinanceCalculators
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'VICKFICA_VERSION', '1.0.2' );
define( 'VICKFICA_PLUGIN_FILE', __FILE__ );
define( 'VICKFICA_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'VICKFICA_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'VICKFICA_DB_VERSION', '1' );

require_once VICKFICA_PLUGIN_DIR . 'includes/class-vickfica-history.php';
require_once VICKFICA_PLUGIN_DIR . 'includes/class-vickfica-calculators.php';
require_once VICKFICA_PLUGIN_DIR . 'includes/class-vickfica-admin.php';

/**
 * Activation: create the history table and seed defaults. Safe to run
 * repeatedly; stores nothing outside this site's database.
 */
function vickfica_activate() {
	VICKFICA_History::install();
	update_option( 'vickfica_db_version', VICKFICA_DB_VERSION );
	if ( false === get_option( 'vickfica_settings', false ) ) {
		add_option(
			'vickfica_settings',
			array(
				'show_credit' => 0,
			)
		);
	}
}
register_activation_hook( __FILE__, 'vickfica_activate' );

/**
 * Keep the history table in step with the plugin version.
 */
function vickfica_maybe_upgrade() {
	if ( get_option( 'vickfica_db_version' ) !== VICKFICA_DB_VERSION ) {
		VICKFICA_History::install();
		update_option( 'vickfica_db_version', VICKFICA_DB_VERSION );
	}
}
add_action( 'plugins_loaded', 'vickfica_maybe_upgrade' );

/**
 * Shortcodes.
 */
function vickfica_register_shortcodes() {
	add_shortcode( 'vickfica_calculators', array( 'VICKFICA_Calculators', 'shortcode_all' ) );
	add_shortcode( 'vickfica_history', array( 'VICKFICA_Calculators', 'shortcode_history' ) );

	$map = array(
		'vickfica_rental'        => 'rental',
		'vickfica_freelance_tax' => 'freelance',
		'vickfica_breakeven'     => 'breakeven',
		'vickfica_mortgage'      => 'mortgage',
		'vickfica_profit'        => 'profit',
		'vickfica_savings'       => 'savings',
	);
	foreach ( $map as $shortcode => $slug ) {
		add_shortcode(
			$shortcode,
			function () use ( $slug ) {
				return VICKFICA_Calculators::shortcode_single( $slug );
			}
		);
	}
}
add_action( 'init', 'vickfica_register_shortcodes' );

/**
 * Gutenberg block: "Vickery Finance Calculators" — a dynamic block whose
 * server render reuses the shortcode markup, so the editor and the
 * front end can never drift apart.
 */
function vickfica_register_block() {
	if ( ! function_exists( 'register_block_type' ) ) {
		return;
	}
	wp_register_script(
		'vickfica-calculators-block',
		VICKFICA_PLUGIN_URL . 'blocks/calculators/index.js',
		array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'wp-server-side-render' ),
		VICKFICA_VERSION,
		true
	);
	register_block_type(
		VICKFICA_PLUGIN_DIR . 'blocks/calculators/block.json',
		array(
			'render_callback' => 'vickfica_render_block',
		)
	);
}
add_action( 'init', 'vickfica_register_block' );

/**
 * Block render callback.
 *
 * @param array $attributes Block attributes ('calculator' slug or 'all').
 * @return string HTML.
 */
function vickfica_render_block( $attributes ) {
	$slug = isset( $attributes['calculator'] ) ? sanitize_key( $attributes['calculator'] ) : 'all';
	if ( 'all' === $slug || '' === $slug ) {
		return VICKFICA_Calculators::shortcode_all( array() );
	}
	return VICKFICA_Calculators::shortcode_single( $slug );
}

/**
 * AJAX: save a calculation to the current user's history.
 *
 * Guard rails: requires a logged-in user, a valid nonce, a known
 * calculator slug, and a bounded number of label/value pairs whose text
 * is sanitized. Nothing is ever written for anonymous visitors.
 */
function vickfica_ajax_save_history() {
	if ( ! is_user_logged_in() ) {
		wp_send_json_error( array( 'message' => __( 'You must be logged in.', 'vickery-finance-calculators' ) ), 403 );
	}
	check_ajax_referer( 'vickfica_history', 'nonce' );

	$slug = isset( $_POST['calculator'] ) ? sanitize_key( wp_unslash( $_POST['calculator'] ) ) : '';
	$defs = VICKFICA_Calculators::definitions();
	if ( ! isset( $defs[ $slug ] ) ) {
		wp_send_json_error( array( 'message' => __( 'Unknown calculator.', 'vickery-finance-calculators' ) ), 400 );
	}

	$inputs  = isset( $_POST['inputs'] ) ? json_decode( wp_unslash( $_POST['inputs'] ), true ) : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Decoded as JSON, then every pair is sanitized below.
	$results = isset( $_POST['results'] ) ? json_decode( wp_unslash( $_POST['results'] ), true ) : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Decoded as JSON, then every pair is sanitized below.
	if ( ! is_array( $inputs ) || ! is_array( $results ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid payload.', 'vickery-finance-calculators' ) ), 400 );
	}

	$clean = function ( $pairs ) {
		$out = array();
		foreach ( array_slice( (array) $pairs, 0, 40 ) as $pair ) {
			if ( isset( $pair['label'], $pair['value'] ) ) {
				$out[] = array(
					'label' => sanitize_text_field( (string) $pair['label'] ),
					'value' => sanitize_text_field( (string) $pair['value'] ),
				);
			}
		}
		return $out;
	};

	$id = VICKFICA_History::add(
		get_current_user_id(),
		$slug,
		$defs[ $slug ]['title'],
		$clean( $inputs ),
		$clean( $results )
	);
	if ( ! $id ) {
		wp_send_json_error( array( 'message' => __( 'Could not save. Please try again.', 'vickery-finance-calculators' ) ), 500 );
	}
	wp_send_json_success( array( 'id' => $id ) );
}
add_action( 'wp_ajax_vickfica_save_history', 'vickfica_ajax_save_history' );

/**
 * Admin screens.
 */
if ( is_admin() ) {
	VICKFICA_Admin::init();
}
