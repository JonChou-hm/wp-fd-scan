<?php
/**
 * Extensible deal settings tabs (Schedule, Discount, and tabs from add-ons).
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Deal tab registry.
 */
class WPEXT_Dealpulse_Deal_Tab_Registry {

	/**
	 * Summary.
	 * @var array<int, array<string, mixed>>|null
	 */
	private static $tabs = null;

	/**
	 * Summary.
	 * @return void
	 */
	public static function init() {
		self::register_core_tabs();
	}

	/**
	 * Summary.
	 * @return void
	 */
	private static function register_core_tabs() {
		$tabs = array(
			array(
				'id'          => 'schedule',
				'label'       => __( 'Schedule', 'dealpulse' ),
				'description' => __( 'When the deal runs.', 'dealpulse' ),
				'icon'        => 'calendar',
				'default'     => true,
				'component'   => 'schedule',
				'order'       => 10,
			),
			array(
				'id'          => 'discount',
				'label'       => __( 'Discount', 'dealpulse' ),
				'description' => __( 'Product discounts.', 'dealpulse' ),
				'icon'        => 'tag',
				'component'   => 'discount',
				'order'       => 20,
			),
			array(
				'id'          => 'inventory',
				'label'       => __( 'Inventory', 'dealpulse' ),
				'description' => __( 'Stock goals.', 'dealpulse' ),
				'icon'        => 'inventory',
				'component'   => 'inventory',
				'order'       => 30,
			),
			array(
				'id'          => 'elements',
				'label'       => __( 'Elements', 'dealpulse' ),
				'description' => __( 'Timer, bar, badges.', 'dealpulse' ),
				'icon'        => 'dashboard',
				'component'   => 'elements',
				'order'       => 40,
			),
			array(
				'id'          => 'rules',
				'label'       => __( 'Rules', 'dealpulse' ),
				'description' => __( 'Conditional display rules.', 'dealpulse' ),
				'icon'        => 'filter',
				'component'   => 'rules',
				'order'       => 999,
			),
		);

		foreach ( $tabs as $tab ) {
			self::register( $tab );
		}
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $tab Tab config.
	 * @return void
	 */
	public static function register( $tab ) {
		if ( empty( $tab['id'] ) ) {
			return;
		}

		if ( null === self::$tabs ) {
			self::$tabs = array();
		}

		$id = sanitize_key( $tab['id'] );

		$sections = WPEXT_Dealpulse_Deal_Fields_Registry::get_sections( $id );

		self::$tabs[ $id ] = wp_parse_args(
			$tab,
			array(
				'id'          => $id,
				'label'       => '',
				'description' => '',
				'icon'        => '',
				'component'   => $id,
				'order'       => 50,
				'addon'       => '',
				'default'     => false,
				'sections'    => $sections,
			)
		);

		if ( ! empty( $sections ) ) {
			self::$tabs[ $id ]['sections'] = $sections;
		}
	}

	/**
	 * Summary.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_tabs() {
		if ( null === self::$tabs ) {
			self::init();
		}

		$tabs = array_values( self::$tabs );

		foreach ( $tabs as $index => $tab ) {
			if ( empty( $tab['id'] ) ) {
				continue;
			}
			$sections = WPEXT_Dealpulse_Deal_Fields_Registry::get_sections( $tab['id'] );
			if ( ! empty( $sections ) ) {
				$tabs[ $index ]['sections'] = $sections;
			}
		}

		usort(
			$tabs,
			static function ( $a, $b ) {
				return (int) $a['order'] - (int) $b['order'];
			}
		);

		return apply_filters( 'wpext_dealpulse_deal_tabs', $tabs );
	}
}

/**
 * Register a deal tab from add-ons.
 *
 * @param array<string, mixed> $tab Tab config.
 * @return void
 */
function wpext_dealpulse_register_deal_tab( $tab ) {
	WPEXT_Dealpulse_Deal_Tab_Registry::register( $tab );
}
