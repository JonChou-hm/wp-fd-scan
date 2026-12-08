<?php
/**
 * Frontend component registry (timer, bar, product CTA).
 *
 * Extra components (for example sticky bars, custom text or a sale badge) are
 * registered by add-ons through `wpext_dealpulse_register_components`. Their
 * payload configs are only built when a component with that id is registered.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and boots storefront components.
 */
class WPEXT_Dealpulse_Component_Registry {

	/** @var array<string, object> */
	private static $components = array();

	/**
	 * Summary.
	 * @return void
	 */
	public static function init() {
		require_once WPEXT_DEALPULSE_PATH . 'includes/components/class-template-loader.php';
		require_once WPEXT_DEALPULSE_PATH . 'includes/components/class-merge-tags.php';
		require_once WPEXT_DEALPULSE_PATH . 'includes/components/class-timer-component.php';
		require_once WPEXT_DEALPULSE_PATH . 'includes/components/class-bar-component.php';
		require_once WPEXT_DEALPULSE_PATH . 'includes/components/class-product-cta-component.php';

		self::register( 'timer', new WPEXT_Dealpulse_Timer_Component() );
		self::register( 'bar', new WPEXT_Dealpulse_Bar_Component() );
		self::register( 'product_cta', new WPEXT_Dealpulse_Product_Cta_Component() );

		/**
		 * Register add-on components before init() runs.
		 *
		 * @param class-string<WPEXT_Dealpulse_Component_Registry> $registry Registry class name.
		 */
		do_action( 'wpext_dealpulse_register_components', self::class );

		foreach ( self::$components as $component ) {
			if ( method_exists( $component, 'init' ) ) {
				$component->init();
			}
		}
	}

	/**
	 * Summary.
	 * @param string $id Component id.
	 * @param object $component Component instance.
	 * @return void
	 */
	public static function register( $id, $component ) {
		self::$components[ sanitize_key( $id ) ] = $component;
	}

	/**
	 * Summary.
	 * @param string $id Component id.
	 * @return object|null
	 */
	public static function get( $id ) {
		return self::$components[ sanitize_key( $id ) ] ?? null;
	}

	/**
	 * Whether a component with the given id has been registered.
	 *
	 * @param string $id Component id.
	 * @return bool
	 */
	public static function has( $id ) {
		return null !== self::get( $id );
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $deal Deal.
	 * @param int                  $product_id Product id.
	 * @return array<string, mixed>
	 */
	public static function build_payload( $deal, $product_id = 0 ) {
		$elements          = $deal['settings']['elements'] ?? array();
		$window            = $deal['active_window'] ?? array();
		$inventory         = $deal['settings']['inventory'] ?? array();
		$product           = $product_id > 0 && function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;
		$inventory_applies = $product && class_exists( 'WPEXT_Dealpulse_Inventory_Module' )
			? WPEXT_Dealpulse_Inventory_Module::inventory_applies_to_product( $product, $deal, $inventory )
			: true;

		$progress = class_exists( 'WPEXT_Dealpulse_Inventory_Module' ) && $inventory_applies
			? WPEXT_Dealpulse_Inventory_Module::get_progress( $deal, $product_id )
			: array(
				'sold'    => 0,
				'goal'    => 0,
				'percent' => 0,
			);

		$start_at  = $window['start'] ?? ( $deal['start_at'] ?? '' );
		$end_at    = $window['end'] ?? ( $deal['end_at'] ?? '' );

		// Fallback for scheduled deals — use resolved DB dates.
		if ( '' === $start_at ) {
			$start_at = WPEXT_Dealpulse_Schedule_Resolver::resolve_deal_start_at( $deal );
		}
		if ( '' === $end_at ) {
			$end_at = WPEXT_Dealpulse_Schedule_Resolver::resolve_deal_end_at( $deal );
		}

		/**
		 * Filter the countdown window shown for a deal.
		 *
		 * Schedule types registered by an add-on can return their next or last window here.
		 *
		 * @param array{start: string, end: string} $display_window Window shown by the timer.
		 * @param array<string, mixed>              $deal           Deal.
		 */
		$display_window = apply_filters(
			'wpext_dealpulse_component_display_window',
			array(
				'start' => $start_at,
				'end'   => $end_at,
			),
			$deal
		);
		if ( is_array( $display_window ) ) {
			$start_at = (string) ( $display_window['start'] ?? $start_at );
			$end_at   = (string) ( $display_window['end'] ?? $end_at );
		}

		$start_ts  = WPEXT_Dealpulse_Schedule_Resolver::get_store_timestamp( $start_at );
		$end_ts    = WPEXT_Dealpulse_Schedule_Resolver::get_store_timestamp( $end_at );
		$remaining = class_exists( 'WPEXT_Dealpulse_Inventory_Module' ) && $product_id > 0 && $inventory_applies
			? WPEXT_Dealpulse_Inventory_Module::get_remaining_units( $deal, $product_id )
			: max( 0, (int) $progress['goal'] - (int) $progress['sold'] );

		$payload = array(
			'deal_id' => (int) $deal['id'],
			'product_id'  => $product_id,
			'end_at'      => $end_at,
			'end_ts'      => $end_ts,
			'start_at'    => $start_at,
			'start_ts'    => $start_ts,
			'timer'       => array(
				'visible'            => ( $elements['timer_visibility'] ?? 'hide' ) === 'show',
				'skin'               => class_exists( 'WPEXT_Dealpulse_Deal_Fields_Helper' )
					? WPEXT_Dealpulse_Deal_Fields_Helper::resolve_timer_skin( $elements['timer_skin'] ?? 'default' )
					: ( $elements['timer_skin'] ?? 'default' ),
				'position'           => $elements['timer_position'] ?? 'below_price',
				'display_text'       => $elements['timer_display_text'] ?? '',
				'show_upcoming'      => ! empty( $elements['timer_show_upcoming'] ),
				'upcoming_text'      => $elements['timer_upcoming_text'] ?? __( 'Prices go up when the timer hits zero.', 'dealpulse' ),
				'bg_color'           => $elements['timer_bg_color'] ?? '#f6f7f7',
				'label_color'        => $elements['timer_label_color'] ?? '#1d2327',
				'value_color'        => $elements['timer_value_color'] ?? '',
				'caption_color'      => $elements['timer_caption_color'] ?? '',
				'unit_width'         => isset( $elements['timer_unit_width'] ) ? absint( $elements['timer_unit_width'] ) : 72,
				'unit_height'        => isset( $elements['timer_unit_height'] ) ? absint( $elements['timer_unit_height'] ) : 72,
				'unit_padding'       => isset( $elements['timer_unit_padding'] ) ? absint( $elements['timer_unit_padding'] ) : 10,
				'unit_border_radius' => isset( $elements['timer_unit_border_radius'] ) ? absint( $elements['timer_unit_border_radius'] ) : 8,
				'unit_gap'           => isset( $elements['timer_unit_gap'] ) ? absint( $elements['timer_unit_gap'] ) : 10,
				'font_size'          => isset( $elements['timer_font_size'] ) ? absint( $elements['timer_font_size'] ) : 26,
				'label_font_size'    => isset( $elements['timer_label_font_size'] ) ? absint( $elements['timer_label_font_size'] ) : 13,
				'border_style'       => $elements['timer_border_style'] ?? 'none',
				'border_width'       => isset( $elements['timer_border_width'] ) ? absint( $elements['timer_border_width'] ) : 0,
				'border_color'       => $elements['timer_border_color'] ?? '#cccccc',
				'mobile_scale'       => isset( $elements['timer_mobile_scale'] ) ? absint( $elements['timer_mobile_scale'] ) : 90,
				'hide_mobile'        => ! empty( $elements['timer_hide_mobile'] ),
				'hide_tablet'        => ! empty( $elements['timer_hide_tablet'] ),
				'hide_desktop'       => ! empty( $elements['timer_hide_desktop'] ),
				'seconds_pulse'      => ( $elements['timer_seconds_pulse'] ?? 'hide' ) === 'show',
				'labels'             => array(
					'days'    => $elements['timer_label_days'] ?? __( 'Days', 'dealpulse' ),
					'hours'   => $elements['timer_label_hrs'] ?? __( 'Hours', 'dealpulse' ),
					'minutes' => $elements['timer_label_mins'] ?? __( 'Minutes', 'dealpulse' ),
					'seconds' => $elements['timer_label_secs'] ?? __( 'Seconds', 'dealpulse' ),
				),
			),
			'bar'         => array(
				'visible'            => ( $elements['bar_visibility'] ?? 'hide' ) === 'show' && $inventory_applies,
				'position'           => $elements['bar_position'] ?? 'below_price',
				'display_text'       => $elements['bar_display_text'] ?? '',
				'headline'           => $elements['bar_headline'] ?? '',
				'headline_font_size' => isset( $elements['bar_headline_font_size'] ) ? absint( $elements['bar_headline_font_size'] ) : 16,
				'hide_mobile'        => ! empty( $elements['bar_hide_mobile'] ),
				'hide_tablet'        => ! empty( $elements['bar_hide_tablet'] ),
				'hide_desktop'       => ! empty( $elements['bar_hide_desktop'] ),
				'bg_color'           => $elements['bar_bg_color'] ?? '#f0f0f1',
				'active_color'       => $elements['bar_active_color'] ?? '#d63638',
				'height'             => isset( $elements['bar_height'] ) ? absint( $elements['bar_height'] ) : 12,
				'edges'              => $elements['bar_edges'] ?? 'rounded',
				'direction'          => $elements['bar_direction'] ?? 'ltr',
				'skin'               => $elements['bar_skin'] ?? 'fill',
				'width'              => isset( $elements['bar_width'] ) ? absint( $elements['bar_width'] ) : 100,
				'position_offset'    => isset( $elements['bar_position_offset'] ) ? absint( $elements['bar_position_offset'] ) : 50,
				'border_style'       => $elements['bar_border_style'] ?? 'none',
				'border_width'       => isset( $elements['bar_border_width'] ) ? absint( $elements['bar_border_width'] ) : 0,
				'border_color'       => $elements['bar_border_color'] ?? '#cccccc',
				'delay'              => isset( $elements['bar_delay'] ) ? absint( $elements['bar_delay'] ) : 0,
				'delay_item'         => isset( $elements['bar_delay_item'] ) ? absint( $elements['bar_delay_item'] ) : 0,
				'delay_remaining'    => isset( $elements['bar_delay_item_remaining'] ) ? absint( $elements['bar_delay_item_remaining'] ) : 0,
				'percent'            => $progress['percent'],
				'sold'               => $progress['sold'],
				'goal'               => $progress['goal'],
				'remaining'          => $remaining,
			),
			'product_cta' => self::build_product_cta_config( $elements ),
		);

		/**
		 * Filter the component payload before it is sanitized.
		 *
		 * @param array<string, mixed> $payload    Payload.
		 * @param array<string, mixed> $deal       Deal.
		 * @param int                  $product_id Product ID.
		 */
		$payload = (array) apply_filters( 'wpext_dealpulse_component_payload_raw', $payload, $deal, $product_id );

		return apply_filters( 'wpext_dealpulse_component_payload', WPEXT_Dealpulse_Security::sanitize_component_payload( $payload ), $deal, $product_id );
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $elements Element settings.
	 * @return array<string, mixed>
	 */
	public static function build_product_cta_config( $elements ) {
		if ( ( $elements['product_cta_visibility'] ?? 'hide' ) !== 'show' ) {
			return array( 'visible' => false );
		}

		return array(
			'visible'      => true,
			'position'     => $elements['product_cta_position'] ?? 'below_price',
			'description'  => $elements['product_description'] ?? '',
			'button_label' => $elements['product_button_label'] ?? '',
			'button_link'  => $elements['product_button_link'] ?? '',
		);
	}
}

/**
 * Summary.
 * @param string $id Component id.
 * @param object $component Component.
 * @return void
 */
function wpext_dealpulse_register_component( $id, $component ) {
	WPEXT_Dealpulse_Component_Registry::register( $id, $component );
}
