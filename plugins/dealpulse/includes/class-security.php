<?php
/**
 * Security helpers (nonces, capabilities, sanitization).
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin security utilities.
 */
class WPEXT_Dealpulse_Security {

	/**
	 * Admin capability for REST + settings (filterable).
	 *
	 * @return string
	 */
	public static function admin_capability() {
		/**
		 * Capability required for plugin admin REST routes and settings.
		 *
		 * @param string $capability Default manage_options.
		 */
		return apply_filters( 'wpext_dealpulse_admin_capability', 'manage_options' );
	}

	/**
	 * Summary.
	 * @return bool
	 */
	public static function current_user_can_manage() {
		return is_user_logged_in() && current_user_can( self::admin_capability() );
	}

	/**
	 * Permission callback for authenticated admin REST routes.
	 *
	 * @param WP_REST_Request|null $request Request.
	 * @return bool|WP_Error
	 */
	public static function rest_admin_permission( $request = null ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		if ( ! is_user_logged_in() ) {
			return new WP_Error(
				'rest_forbidden',
				__( 'You must be logged in to access this endpoint.', 'dealpulse' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}

		if ( ! current_user_can( self::admin_capability() ) ) {
			return new WP_Error(
				'rest_forbidden',
				__( 'Sorry, you are not allowed to access this endpoint.', 'dealpulse' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}

		return true;
	}

	/**
	 * Permission callback for public read-only storefront REST routes.
	 *
	 * @param WP_REST_Request|null $request Request.
	 * @return bool
	 */
	public static function rest_public_read_permission( $request = null ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		if ( ! self::check_public_rest_rate_limit() ) {
			return false;
		}

		/**
		 * Filter public REST read access (active deals payload).
		 *
		 * @param bool            $allowed Default true.
		 * @param WP_REST_Request $request Request.
		 */
		return (bool) apply_filters( 'wpext_dealpulse_public_rest_read_allowed', true, $request );
	}

	/**
	 * Optional per-client rate limit for public read routes.
	 *
	 * Off by default: storefront traffic behind a CDN / proxy shares one REMOTE_ADDR, so a
	 * per-IP limit would block every visitor at once, and counting in transients would write
	 * to the options table on every request. When enabled via `wpext_dealpulse_rest_rate_limit`
	 * (return requests per minute, > 0), hits are counted only in a persistent object cache;
	 * without one the limit is skipped (never a database write per request).
	 *
	 * @return bool True when the request may proceed.
	 */
	private static function check_public_rest_rate_limit() {
		/**
		 * Requests per minute per client for public DealPulse REST routes. 0 disables (default).
		 *
		 * @param int $limit Limit.
		 */
		$limit = (int) apply_filters( 'wpext_dealpulse_rest_rate_limit', 0 );

		// Back-compat with the previous filter name, only when explicitly hooked.
		if ( $limit <= 0 && has_filter( 'wpext_dealpulse_public_rest_rate_limit' ) ) {
			$limit = (int) apply_filters( 'wpext_dealpulse_public_rest_rate_limit', 0 );
		}

		if ( $limit <= 0 || ! wp_using_ext_object_cache() ) {
			return true;
		}

		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		/**
		 * Client key used for rate limiting (e.g. a trusted CDN client-IP header).
		 *
		 * @param string $ip Remote address.
		 */
		$client = (string) apply_filters( 'wpext_dealpulse_rest_rate_limit_client', $ip );
		if ( '' === $client ) {
			return true;
		}

		$key   = 'rest_' . md5( $client );
		$group = 'wpext_dealpulse_rate';

		if ( false === wp_cache_add( $key, 0, $group, MINUTE_IN_SECONDS ) ) {
			$hits = (int) wp_cache_get( $key, $group );
			if ( $hits >= $limit ) {
				return false;
			}
		}

		wp_cache_incr( $key, 1, $group );

		return true;
	}

	/**
	 * Sanitize rule groups saved from admin (AND / OR builder).
	 *
	 * @param mixed $rules Raw rules.
	 * @return array<string, array<string, array<string, string>>>
	 */
	public static function sanitize_rule_groups( $rules ) {
		if ( ! is_array( $rules ) ) {
			return array();
		}

		$clean = array();

		foreach ( $rules as $group_id => $group ) {
			$group_id = sanitize_key( (string) $group_id );
			if ( '' === $group_id || ! is_array( $group ) ) {
				continue;
			}

			$clean_group = array();

			foreach ( $group as $rule_id => $rule ) {
				$rule_id = sanitize_key( (string) $rule_id );
				if ( '' === $rule_id || ! is_array( $rule ) ) {
					continue;
				}

				$slug = sanitize_key( $rule['rule_type'] ?? '' );
				if ( '' === $slug ) {
					continue;
				}

				$type = class_exists( 'WPEXT_Dealpulse_Rule_Type_Registry' )
					? WPEXT_Dealpulse_Rule_Type_Registry::get( $slug )
					: null;

				$operators = $type ? wp_list_pluck( $type->get_operators(), 'value' ) : array( '==', '!=' );
				$operator  = isset( $rule['operator'] ) ? sanitize_text_field( (string) $rule['operator'] ) : '==';
				if ( ! in_array( $operator, $operators, true ) ) {
					$operator = '==';
				}

				$clean_rule = array(
					'rule_type' => $slug,
					'operator'  => $operator,
					'condition' => isset( $rule['condition'] )
						? sanitize_text_field( (string) $rule['condition'] )
						: '',
				);

				if ( $type ) {
					foreach ( $type->get_fields() as $field ) {
						$key = isset( $field['key'] ) ? sanitize_key( $field['key'] ) : '';
						if ( '' === $key || 'condition' === $key || ! array_key_exists( $key, $rule ) ) {
							continue;
						}
						$clean_rule[ $key ] = sanitize_text_field( (string) $rule[ $key ] );
					}
				}

				$clean_group[ $rule_id ] = $clean_rule;
			}

			if ( ! empty( $clean_group ) ) {
				$clean[ $group_id ] = $clean_group;
			}
		}

		return $clean;
	}

	/**
	 * Sanitize deal tab settings using the PHP field schema.
	 *
	 * @param array<string, mixed>|null $settings Raw settings.
	 * @return array<string, mixed>
	 */
	public static function sanitize_deal_settings( $settings ) {
		if ( ! class_exists( 'WPEXT_Dealpulse_Deal_Fields_Registry' ) ) {
			return is_array( $settings ) ? $settings : array();
		}

		$merged = WPEXT_Dealpulse_Deal_Fields_Registry::merge_settings_with_defaults( $settings );

		foreach ( WPEXT_Dealpulse_Deal_Fields_Registry::get_all_sections() as $tab_id => $sections ) {
			if ( ! isset( $merged[ $tab_id ] ) || ! is_array( $merged[ $tab_id ] ) ) {
				continue;
			}
			foreach ( $sections as $section ) {
				foreach ( $section['fields'] ?? array() as $field ) {
					$field_id = sanitize_key( $field['id'] ?? '' );
					if ( '' === $field_id || ! array_key_exists( $field_id, $merged[ $tab_id ] ) ) {
						continue;
					}
					if ( function_exists( 'wpext_dealpulse_sanitize_settings_field_value' ) ) {
						$merged[ $tab_id ][ $field_id ] = wpext_dealpulse_sanitize_settings_field_value(
							$field,
							$merged[ $tab_id ][ $field_id ]
						);
					} else {
						$merged[ $tab_id ][ $field_id ] = sanitize_text_field(
							(string) $merged[ $tab_id ][ $field_id ]
						);
					}
				}
			}
		}

		if ( isset( $merged['schedule'] ) && is_array( $merged['schedule'] ) && class_exists( 'WPEXT_Dealpulse_Schedule_Resolver' ) ) {
			$merged['schedule'] = WPEXT_Dealpulse_Schedule_Resolver::normalize_schedule_settings( $merged['schedule'] );
		}

		return $merged;
	}

	/**
	 * Sanitize storefront component payload (public REST + frontend).
	 *
	 * @param array<string, mixed> $payload Component payload.
	 * @return array<string, mixed>
	 */
	public static function sanitize_component_payload( $payload ) {
		if ( ! is_array( $payload ) ) {
			return array();
		}

		$allowed_timer_skins = array( 'default', 'fill', 'outline', 'vertical', 'circle' );
		$allowed_bar_edges   = array( 'rounded', 'smooth', 'sharp' );
		$allowed_bar_skins   = array( 'fill', 'stripe', 'stripe_animate' );

		if ( isset( $payload['timer'] ) && is_array( $payload['timer'] ) ) {
			$t                = $payload['timer'];
			$payload['timer'] = array(
				'visible'            => ! empty( $t['visible'] ),
				'skin'               => self::sanitize_timer_skin( $t['skin'] ?? 'default' ),
				'position'           => sanitize_key( $t['position'] ?? 'below_price' ),
				'display_text'       => isset( $t['display_text'] ) ? self::sanitize_storefront_html( (string) $t['display_text'] ) : '',
				'show_upcoming'      => ! empty( $t['show_upcoming'] ),
				'upcoming_text'      => isset( $t['upcoming_text'] ) ? self::sanitize_storefront_html( (string) $t['upcoming_text'] ) : '',
				'bg_color'           => self::sanitize_hex_color( $t['bg_color'] ?? '#ffffff' ),
				'label_color'        => self::sanitize_hex_color( $t['label_color'] ?? '#333333' ),
				'value_color'        => self::sanitize_hex_color( $t['value_color'] ?? '' ),
				'caption_color'      => self::sanitize_hex_color( $t['caption_color'] ?? '' ),
				'unit_width'         => min( 200, max( 40, absint( $t['unit_width'] ?? 72 ) ) ),
				'unit_height'        => min( 200, max( 40, absint( $t['unit_height'] ?? 72 ) ) ),
				'unit_padding'       => min( 40, max( 0, absint( $t['unit_padding'] ?? 10 ) ) ),
				'unit_border_radius' => min( 99, max( 0, absint( $t['unit_border_radius'] ?? 8 ) ) ),
				'unit_gap'           => min( 40, max( 0, absint( $t['unit_gap'] ?? 10 ) ) ),
				'font_size'          => isset( $t['font_size'] ) ? absint( $t['font_size'] ) : 26,
				'label_font_size'    => isset( $t['label_font_size'] ) ? absint( $t['label_font_size'] ) : 13,
				'border_style'       => sanitize_key( $t['border_style'] ?? 'none' ),
				'border_width'       => isset( $t['border_width'] ) ? absint( $t['border_width'] ) : 1,
				'border_color'       => self::sanitize_hex_color( $t['border_color'] ?? '#cccccc' ),
				'mobile_scale'       => min( 100, max( 50, absint( $t['mobile_scale'] ?? 90 ) ) ),
				'hide_mobile'        => ! empty( $t['hide_mobile'] ),
				'hide_tablet'        => ! empty( $t['hide_tablet'] ),
				'hide_desktop'       => ! empty( $t['hide_desktop'] ),
				'seconds_pulse'      => self::sanitize_yes_no_flag( $t['seconds_pulse'] ?? false ),
				'labels'             => array(
					'days'    => isset( $t['labels']['days'] ) ? sanitize_text_field( (string) $t['labels']['days'] ) : '',
					'hours'   => isset( $t['labels']['hours'] ) ? sanitize_text_field( (string) $t['labels']['hours'] ) : '',
					'minutes' => isset( $t['labels']['minutes'] ) ? sanitize_text_field( (string) $t['labels']['minutes'] ) : '',
					'seconds' => isset( $t['labels']['seconds'] ) ? sanitize_text_field( (string) $t['labels']['seconds'] ) : '',
				),
			);
		}

		if ( isset( $payload['bar'] ) && is_array( $payload['bar'] ) ) {
			$b              = $payload['bar'];
			$payload['bar'] = array(
				'visible'            => ! empty( $b['visible'] ),
				'position'           => sanitize_key( $b['position'] ?? 'below_price' ),
				'display_text'       => isset( $b['display_text'] ) ? self::sanitize_storefront_html( (string) $b['display_text'] ) : '',
				'headline'           => isset( $b['headline'] ) ? self::sanitize_storefront_html( (string) $b['headline'] ) : '',
				'headline_font_size' => min( 48, max( 10, absint( $b['headline_font_size'] ?? 16 ) ) ),
				'hide_mobile'        => ! empty( $b['hide_mobile'] ),
				'hide_tablet'        => ! empty( $b['hide_tablet'] ),
				'hide_desktop'       => ! empty( $b['hide_desktop'] ),
				'bg_color'           => self::sanitize_hex_color( $b['bg_color'] ?? '#eeeeee' ),
				'active_color'       => self::sanitize_hex_color( $b['active_color'] ?? '#2271b1' ),
				'height'             => min( 48, max( 4, absint( $b['height'] ?? 12 ) ) ),
				'edges'              => in_array( $b['edges'] ?? '', $allowed_bar_edges, true ) ? $b['edges'] : 'rounded',
				'skin'               => in_array( $b['skin'] ?? '', $allowed_bar_skins, true ) ? $b['skin'] : 'fill',
				'width'              => min( 100, max( 1, absint( $b['width'] ?? 100 ) ) ),
				'position_offset'    => min( 100, max( 1, absint( $b['position_offset'] ?? 50 ) ) ),
				'direction'          => in_array( $b['direction'] ?? '', array( 'ltr', 'rtl' ), true ) ? $b['direction'] : 'ltr',
				'border_style'       => sanitize_key( $b['border_style'] ?? 'none' ),
				'border_width'       => min( 8, max( 0, absint( $b['border_width'] ?? 0 ) ) ),
				'border_color'       => self::sanitize_hex_color( $b['border_color'] ?? '#cccccc' ),
				'delay'              => absint( $b['delay'] ?? 0 ),
				'delay_item'         => absint( $b['delay_item'] ?? 0 ),
				'delay_remaining'    => absint( $b['delay_remaining'] ?? 0 ),
				'percent'            => min( 100, max( 0, absint( $b['percent'] ?? 0 ) ) ),
				'sold'               => absint( $b['sold'] ?? 0 ),
				'goal'               => absint( $b['goal'] ?? 0 ),
				'remaining'          => absint( $b['remaining'] ?? 0 ),
			);
		}

		$payload['deal_id'] = isset( $payload['deal_id'] ) ? absint( $payload['deal_id'] ) : 0;
		$payload['product_id']  = isset( $payload['product_id'] ) ? absint( $payload['product_id'] ) : 0;
		$payload['end_at']      = isset( $payload['end_at'] ) ? sanitize_text_field( (string) $payload['end_at'] ) : '';
		$payload['start_at']    = isset( $payload['start_at'] ) ? sanitize_text_field( (string) $payload['start_at'] ) : '';
		$payload['end_ts']      = isset( $payload['end_ts'] ) ? absint( $payload['end_ts'] ) : 0;
		$payload['start_ts']    = isset( $payload['start_ts'] ) ? absint( $payload['start_ts'] ) : 0;

		return $payload;
	}

	private static function sanitize_yes_no_flag( $value ) {
		if ( class_exists( 'WPEXT_Dealpulse_Deal_Fields_Helper' ) ) {
			return WPEXT_Dealpulse_Deal_Fields_Helper::is_yes( $value );
		}

		return 'show' === $value || true === $value || 1 === $value || '1' === $value;
	}

	/**
	 * Summary.
	 * @param string $skin Raw skin value.
	 * @return string
	 */
	private static function sanitize_timer_skin( $skin ) {
		if ( class_exists( 'WPEXT_Dealpulse_Deal_Fields_Helper' ) ) {
			return WPEXT_Dealpulse_Deal_Fields_Helper::resolve_timer_skin( $skin );
		}

		$allowed = array( 'default', 'fill', 'outline', 'vertical', 'circle' );
		$skin    = sanitize_key( (string) $skin );

		return in_array( $skin, $allowed, true ) ? $skin : 'default';
	}

	/**
	 * Strip HTML from strings destined for React text nodes.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function sanitize_text_for_js( $value ) {
		return wp_strip_all_tags( (string) $value );
	}

	/**
	 * Tighter HTML allowlist for storefront deal copy (vs wp_kses_post).
	 *
	 * @param string $html Raw HTML.
	 * @return string
	 */
	public static function sanitize_storefront_html( $html ) {
		return wp_kses( (string) $html, self::storefront_allowed_html() );
	}

	/**
	 * Allowed HTML for storefront deal copy. Use with wp_kses() at the point of output.
	 *
	 * @return array<string, array<string, bool>>
	 */
	public static function storefront_allowed_html() {
		return array(
			'a'      => array(
				'href'   => true,
				'title'  => true,
				'class'  => true,
				'target' => true,
				'rel'    => true,
			),
			'b'      => array(),
			'strong' => array(),
			'em'     => array(),
			'i'      => array(),
			'u'      => array(),
			'span'   => array(
				'class' => true,
			),
			'br'     => array(),
			'p'      => array(
				'class' => true,
			),
		);
	}

	/**
	 * Sanitize custom CSS saved from deal settings.
	 *
	 * @param string $css Raw CSS.
	 * @return string
	 */
	public static function sanitize_css_value( $css ) {
		$css = wp_strip_all_tags( (string) $css );
		$css = preg_replace( '/<\s*(script|style|iframe|object|embed)[^>]*>.*?<\s*\/\s*\1\s*>/is', '', $css );
		$css = preg_replace( '/expression\s*\(/i', '', $css );
		$css = preg_replace( '/javascript\s*:/i', '', $css );
		$css = preg_replace( '/@import\b/i', '', $css );
		$css = preg_replace( '/behavior\s*:/i', '', $css );

		return trim( (string) $css );
	}

	/**
	 * Sanitize dynamic tag replacement output before merging into display text.
	 *
	 * @param mixed $value Tag value.
	 * @return string
	 */
	public static function sanitize_dynamic_tag_value( $value ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}

		$value = (string) $value;

		if ( false !== strpos( $value, '<' ) ) {
			return self::sanitize_storefront_html( $value );
		}

		return sanitize_text_field( $value );
	}

	/**
	 * Sanitize white-label config before wp_localize_script.
	 *
	 * @param array<string, mixed> $white_label White label config.
	 * @return array<string, mixed>
	 */
	public static function sanitize_white_label_for_js( $white_label ) {
		if ( ! is_array( $white_label ) ) {
			return array();
		}

		$clean = $white_label;

		if ( isset( $clean['admin_menu_page'] ) && is_array( $clean['admin_menu_page'] ) ) {
			$menu                     = $clean['admin_menu_page'];
			$clean['admin_menu_page'] = array(
				'page_title' => self::sanitize_text_for_js( $menu['page_title'] ?? '' ),
				'menu_title' => self::sanitize_text_for_js( $menu['menu_title'] ?? '' ),
				'menu_slug'  => sanitize_key( $menu['menu_slug'] ?? '' ),
				'icon_url'   => isset( $menu['icon_url'] ) ? esc_url_raw( (string) $menu['icon_url'] ) : '',
				'position'   => isset( $menu['position'] ) ? $menu['position'] : null,
			);
		}

		if ( isset( $clean['dashboard'] ) && is_array( $clean['dashboard'] ) ) {
			$clean['dashboard']['logo'] = isset( $clean['dashboard']['logo'] ) ? esc_url_raw( (string) $clean['dashboard']['logo'] ) : '';
		}

		if ( isset( $clean['landingPage'] ) && is_array( $clean['landingPage'] ) ) {
			unset( $clean['landingPage']['banner'] );
			$clean['landingPage'] = self::sanitize_landing_sections_for_js( $clean['landingPage'] );
		}

		return $clean;
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $landing Landing page config.
	 * @return array<string, mixed>
	 */
	private static function sanitize_landing_sections_for_js( $landing ) {
		foreach ( array( 'identity', 'contact' ) as $section_key ) {
			if ( ! isset( $landing[ $section_key ] ) || ! is_array( $landing[ $section_key ] ) ) {
				continue;
			}
			$section = $landing[ $section_key ];
			if ( isset( $section['title'] ) ) {
				$section['title'] = self::sanitize_text_for_js( $section['title'] );
			}
			if ( isset( $section['logo'] ) ) {
				$section['logo'] = esc_url_raw( (string) $section['logo'] );
			}
			if ( ! empty( $section['buttons'] ) && is_array( $section['buttons'] ) ) {
				foreach ( $section['buttons'] as $i => $btn ) {
					if ( ! is_array( $btn ) ) {
						continue;
					}
					$section['buttons'][ $i ] = array(
						'text'    => self::sanitize_text_for_js( $btn['text'] ?? '' ),
						'url'     => isset( $btn['url'] ) ? esc_url_raw( (string) $btn['url'] ) : '',
						'variant' => sanitize_key( $btn['variant'] ?? 'secondary' ),
					);
				}
			}
			$landing[ $section_key ] = $section;
		}

		return $landing;
	}

	/**
	 * Summary.
	 * @param string $color Hex color.
	 * @param string $fallback Fallback.
	 * @return string
	 */
	public static function sanitize_hex_color( $color, $fallback = '#000000' ) {
		$color = sanitize_hex_color( (string) $color );

		return $color ? $color : $fallback;
	}

	/**
	 * Sanitize admin / notice button URLs (preserve SPA hash routes).
	 *
	 * @param string $url Raw URL.
	 * @return string
	 */
	public static function sanitize_admin_link( $url ) {
		$url = (string) $url;
		if ( '' === $url ) {
			return '';
		}

		if ( false !== strpos( $url, '#/' ) ) {
			list( $base, $fragment ) = explode( '#', $url, 2 );
			$base                    = esc_url_raw( $base );
			$fragment                = preg_replace( '/[^a-zA-Z0-9_\-\/]/', '', (string) $fragment );

			return $base && $fragment ? $base . '#' . $fragment : $base;
		}

		return esc_url_raw( $url );
	}

	/**
	 * Extract internal React hash route from an admin URL.
	 *
	 * @param string $url Admin URL.
	 * @return string Route like /tools or empty.
	 */
	public static function extract_admin_hash_route( $url ) {
		if ( preg_match( '/#\/([a-zA-Z0-9_\-\/]+)/', (string) $url, $matches ) ) {
			return '/' . ltrim( $matches[1], '/' );
		}

		return '';
	}

	/**
	 * Sanitize a notice button for JSON export.
	 *
	 * @param array<string, mixed> $btn Button definition.
	 * @return array<string, string>
	 */
	public static function sanitize_notice_button( $btn ) {
		if ( ! is_array( $btn ) || empty( $btn['text'] ) ) {
			return array();
		}

		$url   = isset( $btn['url'] ) ? self::sanitize_admin_link( (string) $btn['url'] ) : '';
		$route = isset( $btn['route'] ) ? sanitize_text_field( (string) $btn['route'] ) : '';

		if ( '' === $route && $url ) {
			$route = self::extract_admin_hash_route( $url );
		}

		if ( $route && '/' !== $route[0] ) {
			$route = '/' . $route;
		}

		return array(
			'text'        => self::sanitize_text_for_js( $btn['text'] ),
			'url'         => $url,
			'route'       => $route,
			'variant'     => sanitize_key( $btn['variant'] ?? 'secondary' ),
			'action_type' => sanitize_key( $btn['action_type'] ?? $btn['type'] ?? 'link' ),
			'ajax_action' => sanitize_key( $btn['ajax_action'] ?? '' ),
		);
	}
}
