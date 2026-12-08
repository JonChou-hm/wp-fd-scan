<?php
/**
 * Countdown timer frontend component.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once WPEXT_DEALPULSE_PATH . 'includes/settings/class-wpext-dealpulse-timer-settings.php';

/**
 * Renders countdown timer on single product pages.
 */
class WPEXT_Dealpulse_Timer_Component {

	/**
	 * Remaining seconds until end (store time).
	 *
	 * @param int      $end_ts End unix timestamp.
	 * @param int|null $now_ts Optional now unix timestamp.
	 * @return int
	 */
	public static function get_remaining_seconds( $end_ts, $now_ts = null ) {
		$end_ts = (int) $end_ts;
		if ( $end_ts <= 0 ) {
			return 0;
		}

		$now = null !== $now_ts
			? (int) $now_ts
			: WPEXT_Dealpulse_Schedule_Resolver::get_now_timestamp();

		return max( 0, $end_ts - $now );
	}

	/**
	 * Build countdown unit markup for SSR and JS hydration.
	 *
	 * @param int                   $end_ts End unix timestamp.
	 * @param array<string, string> $labels Unit labels.
	 * @param array<string, mixed>  $behavior Timer behavior flags.
	 * @param array<string, mixed>  $options  Skin + pulse options.
	 * @return string
	 */
	public static function render_units_html( $end_ts, $labels, $behavior = array(), $options = array() ) {
		$remaining = self::get_remaining_seconds( $end_ts );
		if ( $remaining <= 0 ) {
			return '';
		}

		$skin = class_exists( 'WPEXT_Dealpulse_Deal_Fields_Helper' )
			? WPEXT_Dealpulse_Deal_Fields_Helper::resolve_timer_skin( $options['skin'] ?? 'default' )
			: sanitize_key( (string) ( $options['skin'] ?? 'default' ) );

		$days    = (int) floor( $remaining / DAY_IN_SECONDS );
		$hours   = (int) floor( ( $remaining % DAY_IN_SECONDS ) / HOUR_IN_SECONDS );
		$minutes = (int) floor( ( $remaining % HOUR_IN_SECONDS ) / MINUTE_IN_SECONDS );
		$seconds = (int) ( $remaining % MINUTE_IN_SECONDS );

		$segments = array();
		if ( ! ( ! empty( $behavior['hide_days'] ) && $remaining < DAY_IN_SECONDS ) ) {
			$segments[] = array(
				'key'   => 'days',
				'value' => $days,
				'label' => $labels['days'] ?? __( 'Days', 'dealpulse' ),
			);
		}
		if ( ! ( ! empty( $behavior['hide_hours'] ) && $remaining < HOUR_IN_SECONDS ) ) {
			$segments[] = array(
				'key'   => 'hours',
				'value' => $hours,
				'label' => $labels['hours'] ?? __( 'Hours', 'dealpulse' ),
			);
		}
		$segments[] = array(
			'key'   => 'minutes',
			'value' => $minutes,
			'label' => $labels['minutes'] ?? __( 'Minutes', 'dealpulse' ),
		);
		$segments[] = array(
			'key'   => 'seconds',
			'value' => $seconds,
			'label' => $labels['seconds'] ?? __( 'Seconds', 'dealpulse' ),
		);

		$html = '';
		foreach ( $segments as $segment ) {
			$html .= self::render_unit_html( $segment, $skin );
		}

		return $html;
	}

	/**
	 * Summary.
	 * @param string $key   Unit key.
	 * @param int    $value Unit value.
	 * @return float
	 */
	private static function get_circle_unit_progress( $key, $value ) {
		$value = max( 0, (int) $value );
		$max   = array(
			'days'    => 30,
			'hours'   => 24,
			'minutes' => 60,
			'seconds' => 60,
		);
		$cap   = $max[ $key ] ?? 60;

		if ( $cap <= 0 ) {
			return 0.0;
		}

		return min( 100.0, ( $value / $cap ) * 100 );
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $segment Segment data.
	 * @param string               $skin    Timer skin.
	 * @return string
	 */
	private static function render_unit_html( $segment, $skin ) {
		$value = esc_html( str_pad( (string) (int) ( $segment['value'] ?? 0 ), 2, '0', STR_PAD_LEFT ) );
		$label = esc_html( (string) ( $segment['label'] ?? '' ) );
		$key   = esc_attr( sanitize_key( (string) ( $segment['key'] ?? '' ) ) );
		$style = '';

		if ( 'circle' === $skin ) {
			$progress = self::get_circle_unit_progress(
				(string) ( $segment['key'] ?? '' ),
				(int) ( $segment['value'] ?? 0 )
			);
			$style    = sprintf(
				' style="--wpext-dealpulse-timer-unit-progress:%s"',
				esc_attr( (string) $progress )
			);
		}

		return sprintf(
			'<span class="wpext-dealpulse-timer__unit" data-unit="%1$s"%4$s><span class="wpext-dealpulse-timer__value">%2$s</span><span class="wpext-dealpulse-timer__label">%3$s</span></span>',
			$key,
			$value,
			$label,
			$style
		);
	}

	/**
	 * Summary.
	 * @return void
	 */
	public function init() {
		add_action( 'wp', array( $this, 'maybe_hook_product' ) );
	}

	/**
	 * Summary.
	 * @return void
	 */
	public function maybe_hook_product() {
		$product = WPEXT_Dealpulse_Theme_Helper::get_viewing_product();
		if ( ! $product ) {
			return;
		}

		$product_id = (int) $product->get_id();
		$deal   = null;
		$timer_mode = 'running';

		// Try running first.
		$deal = WPEXT_Dealpulse_Deal_Engine::get_matched_deal_for_product( $product_id );

		if ( $deal ) {
			$timer_mode = 'running';
		} else {
			// Check for scheduled or finished (any active deal matching product rules).
			$any = WPEXT_Dealpulse_Deal_Engine::get_any_matched_deal_for_product( $product_id );
			if ( $any ) {
				$status = WPEXT_Dealpulse_Schedule_Resolver::get_display_status( $any );
				if ( 'scheduled' === $status ) {
					$deal   = $any;
					$timer_mode = 'scheduled';
				} elseif ( 'finished' === $status ) {
					$deal   = $any;
					$timer_mode = 'finished';
				}
			}
		}

		if ( ! $deal ) {
			/**
			 * Filter a finished deal to show a "finished" timer for when no deal is running.
			 *
			 * @param array<string, mixed>|null $finished_deal Finished deal, or null.
			 * @param int                       $product_id    Product ID.
			 */
			$finished = apply_filters( 'wpext_dealpulse_timer_finished_deal', null, $product_id );
			if ( is_array( $finished ) && ! empty( $finished ) ) {
				$deal       = $finished;
				$timer_mode = 'finished';
			}
		}

		if ( ! $deal ) {
			return;
		}

		$elements = $deal['settings']['elements'] ?? array();
		if ( ( $elements['timer_visibility'] ?? 'hide' ) !== 'show' ) {
			return;
		}

		$position = $elements['timer_position'] ?? 'below_price';
		$hook     = WPEXT_Dealpulse_Theme_Helper::get_single_product_hook( $position );

		add_action(
			$hook['hook'],
			function () use ( $deal, $product_id, $timer_mode ) {
				$this->render( $deal, $product_id, $timer_mode );
			},
			$hook['priority']
		);
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $deal Deal.
	 * @param int                  $product_id Product id.
	 * @param string               $timer_mode running|scheduled|finished.
	 * @return void
	 */
	public function render( $deal, $product_id, $timer_mode = 'running' ) {
		$payload = WPEXT_Dealpulse_Component_Registry::build_payload( $deal, $product_id );
		if ( empty( $payload['timer']['visible'] ) ) {
			return;
		}

		if ( ! WPEXT_Dealpulse_Device_Detect::should_show_on_device( $payload['timer'] ) ) {
			return;
		}

		$end_ts      = (int) ( $payload['end_ts'] ?? 0 );
		$start_ts    = (int) ( $payload['start_ts'] ?? 0 );
		$expiry_text = trim( (string) ( $payload['timer']['expiry_text'] ?? '' ) );
		$remaining   = self::get_remaining_seconds( $end_ts );

		// Finished: show "X ago" text.
		if ( 'finished' === $timer_mode ) {
			$ago_text = self::build_ago_text( $payload );
			if ( '' !== $ago_text ) {
				self::render_expiry_text( $ago_text, $deal, $payload, $product_id );
			}
			return;
		}

		// Scheduled: countdown to start time.
		if ( 'scheduled' === $timer_mode ) {
			// Upcoming timer is opt-in per campaign (off by default).
			if ( empty( $payload['timer']['show_upcoming'] ) || $start_ts <= 0 ) {
				return;
			}
			// Use start_ts as the countdown target and the upcoming text as the message.
			$payload['timer']['display_text'] = (string) ( $payload['timer']['upcoming_text'] ?? '' );
			return $this->render_running_timer( $deal, $payload, $product_id, $start_ts );
		}

		// Running: countdown to end time.
		if ( ( $remaining <= 0 ) && '' !== $expiry_text ) {
			self::render_expiry_text( $expiry_text, $deal, $payload, $product_id );
			return;
		}

		if ( $remaining <= 0 || empty( $payload['end_ts'] ) ) {
			return;
		}

		$this->render_running_timer( $deal, $payload, $product_id, $end_ts );
	}

	/**
	 * Render a ticking countdown timer.
	 *
	 * @param array<string, mixed> $deal   Deal.
	 * @param array<string, mixed> $payload    Payload.
	 * @param int                  $product_id Product id.
	 * @param int                  $target_ts  Target unix timestamp (start or end).
	 * @return void
	 */
	private function render_running_timer( $deal, $payload, $product_id, $target_ts ) {
		// Override payload end to point at the target timestamp for the countdown.
		$payload['end_ts']  = $target_ts;
		$payload['end_at']  = WPEXT_Dealpulse_Schedule_Resolver::ts_to_datetime( $target_ts );

		$timer  = $payload['timer'];
		$skin   = class_exists( 'WPEXT_Dealpulse_Deal_Fields_Helper' )
			? WPEXT_Dealpulse_Deal_Fields_Helper::resolve_timer_skin( $timer['skin'] ?? 'default' )
			: esc_attr( $timer['skin'] );
		$skin   = esc_attr( $skin );
		$labels = $timer['labels'];
		$style  = self::build_timer_style_vars( $timer );

		$merge_context = WPEXT_Dealpulse_Merge_Tags::build_context( $deal, $payload, $product_id );

		$display_parts = WPEXT_Dealpulse_Merge_Tags::parse_display_text(
			$timer['display_text'],
			$merge_context,
			'{{countdown_timer}}'
		);
		$behavior = function_exists( 'wpext_dealpulse_get_timer_general_settings' )
			? wpext_dealpulse_get_timer_general_settings()
			: array(
				'hide_days'     => false,
				'hide_hours'    => false,
				'reload_on_end' => false,
			);

		$target_ts    = (int) $target_ts;
		$units        = self::render_units_html(
			$target_ts,
			$labels,
			$behavior,
			array( 'skin' => $skin )
		);
		$seconds_pulse = ! empty( $timer['seconds_pulse'] );
		$timer_html    = self::build_clock_html( $payload, $timer, $skin, $behavior, $units, $seconds_pulse );

		WPEXT_Dealpulse_Template_Loader::render(
			'timer',
			array(
				'timer'         => $timer,
				'payload'       => $payload,
				'display_parts' => $display_parts,
				'skin'          => $skin,
				'style'         => $style,
				'timer_html'    => $timer_html,
			),
			'lite'
		);
	}

	/**
	 * Build "X ago" text for finished deals.
	 *
	 * @param array<string, mixed> $payload Payload.
	 * @return string
	 */
	private static function build_ago_text( $payload ) {
		$end_ts = (int) ( $payload['end_ts'] ?? 0 );
		if ( $end_ts <= 0 ) {
			return '';
		}

		$now   = WPEXT_Dealpulse_Schedule_Resolver::get_now_timestamp();
		$delta = max( 0, $now - $end_ts );

		if ( $delta < MINUTE_IN_SECONDS ) {
			return __( 'less than 1 min ago', 'dealpulse' );
		}
		if ( $delta < HOUR_IN_SECONDS ) {
			$mins = (int) floor( $delta / MINUTE_IN_SECONDS );
			/* translators: %d: number of minutes */
			return sprintf( _n( '%d min ago', '%d mins ago', $mins, 'dealpulse' ), $mins );
		}
		if ( $delta < DAY_IN_SECONDS ) {
			$hours = (int) floor( $delta / HOUR_IN_SECONDS );
			/* translators: %d: number of hours */
			return sprintf( _n( '%d hour ago', '%d hours ago', $hours, 'dealpulse' ), $hours );
		}

		$days = (int) floor( $delta / DAY_IN_SECONDS );
		/* translators: %d: number of days */
		return sprintf( _n( '%d day ago', '%d days ago', $days, 'dealpulse' ), $days );
	}

	/**
	 * Summary.
	 * @param string               $expiry_text Expiry HTML/text.
	 * @param array<string, mixed> $deal  Deal.
	 * @param array<string, mixed> $payload   Payload.
	 * @param int                  $product_id Product id.
	 * @return void
	 */
	public static function render_expiry_text( $expiry_text, $deal, $payload, $product_id ) {
		$merge_context = WPEXT_Dealpulse_Merge_Tags::build_context( $deal, $payload, $product_id );
		$content       = WPEXT_Dealpulse_Merge_Tags::replace( $expiry_text, $merge_context );
		$content       = WPEXT_Dealpulse_Security::sanitize_storefront_html( $content );

		if ( '' === trim( wp_strip_all_tags( $content ) ) ) {
			return;
		}

		echo '<div class="wpext-dealpulse-timer-expiry">' . wp_kses_post( $content ) . '</div>';
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $payload       Component payload.
	 * @param array<string, mixed> $timer         Timer settings.
	 * @param string               $skin          Skin slug.
	 * @param array<string, mixed> $behavior      Timer behavior.
	 * @param string               $units         Pre-rendered units HTML.
	 * @param bool                 $seconds_pulse Seconds pulse flag.
	 * @return string
	 */
	public static function build_clock_html( $payload, $timer, $skin, $behavior, $units, $seconds_pulse = false ) {
		$labels = $timer['labels'] ?? array();
		$end    = esc_attr( (string) ( $payload['end_at'] ?? '' ) );
		$end_ts = (int) ( $payload['end_ts'] ?? 0 );

		return sprintf(
			'<div class="wpext-dealpulse-timer__clock" data-wpext-dealpulse-timer data-end="%1$s" data-end-ts="%2$d" data-start="%3$s" data-start-ts="%4$d" data-deal="%5$s" data-skin="%6$s" data-label-days="%7$s" data-label-hours="%8$s" data-label-minutes="%9$s" data-label-seconds="%10$s" data-hide-days="%11$s" data-hide-hours="%12$s" data-reload-on-end="%13$s" data-seconds-pulse="%14$s" data-expiry-text="%15$s"><div class="wpext-dealpulse-timer__units" aria-live="polite">%16$s</div></div>',
			$end,
			$end_ts,
			esc_attr( (string) ( $payload['start_at'] ?? '' ) ),
			(int) ( $payload['start_ts'] ?? 0 ),
			esc_attr( (string) ( $payload['deal_id'] ?? 0 ) ),
			esc_attr( $skin ),
			esc_attr( $labels['days'] ?? __( 'Days', 'dealpulse' ) ),
			esc_attr( $labels['hours'] ?? __( 'Hours', 'dealpulse' ) ),
			esc_attr( $labels['minutes'] ?? __( 'Minutes', 'dealpulse' ) ),
			esc_attr( $labels['seconds'] ?? __( 'Seconds', 'dealpulse' ) ),
			! empty( $behavior['hide_days'] ) ? '1' : '0',
			! empty( $behavior['hide_hours'] ) ? '1' : '0',
			! empty( $behavior['reload_on_end'] ) ? '1' : '0',
			$seconds_pulse ? '1' : '0',
			esc_attr( wp_strip_all_tags( (string) ( $timer['expiry_text'] ?? '' ) ) ),
			$units // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in render_units_html().
		);
	}

	/**
	 * Build CSS custom properties for timer skins with readable contrast.
	 *
	 * @param array<string, mixed> $timer Timer settings.
	 * @return string
	 */
	public static function build_timer_style_vars( $timer ) {
		$skin = sanitize_key( (string) ( $timer['skin'] ?? 'default' ) );
		if ( class_exists( 'WPEXT_Dealpulse_Deal_Fields_Helper' ) ) {
			$skin = WPEXT_Dealpulse_Deal_Fields_Helper::resolve_timer_skin( $skin );
		}
		$bg_color    = (string) ( $timer['bg_color'] ?? '#f6f7f7' );
		$label_color = (string) ( $timer['label_color'] ?? '#1d2327' );
		$fill_skins  = array( 'fill' );
		$ghost_skins = array( 'outline' );
		$unit_bg     = $bg_color;
		$value_color = $label_color;
		$label_muted = $label_color;

		if ( in_array( $skin, $fill_skins, true ) ) {
			$unit_bg     = $label_color;
			$value_color = self::pick_contrast_color( $label_color );
			$label_muted = '#ffffff' === $value_color
				? 'rgba(255,255,255,0.82)'
				: 'rgba(29,35,39,0.72)';
		} elseif ( in_array( $skin, $ghost_skins, true ) ) {
			$unit_bg     = 'transparent';
			$value_color = $label_color;
			$label_muted = $label_color;
		} elseif ( in_array( $skin, array( 'vertical', 'circle' ), true ) ) {
			$unit_bg     = $bg_color;
			$value_color = self::pick_readable_text_color( $bg_color, $label_color );
			$label_muted = $value_color;
		} else {
			$unit_bg     = $bg_color;
			$value_color = self::pick_readable_text_color( $bg_color, $label_color );
			$label_muted = $value_color;
		}

		$value_override = self::optional_hex_color( $timer['value_color'] ?? '' );
		if ( '' !== $value_override ) {
			$value_color = $value_override;
		}

		$caption_override = self::optional_hex_color( $timer['caption_color'] ?? '' );
		if ( '' !== $caption_override ) {
			$label_muted = $caption_override;
		}

		$unit_width        = self::clamp_int( $timer['unit_width'] ?? 72, 40, 200 );
		$unit_height       = self::clamp_int( $timer['unit_height'] ?? 72, 40, 200 );
		$unit_padding      = self::clamp_int( $timer['unit_padding'] ?? 10, 0, 40 );
		$unit_radius       = self::clamp_int( $timer['unit_border_radius'] ?? 8, 0, 99 );
		$unit_gap          = self::clamp_int( $timer['unit_gap'] ?? 10, 0, 40 );
		$radius_value      = $unit_radius >= 99 ? '999px' : $unit_radius . 'px';
		$border_style      = sanitize_key( (string) ( $timer['border_style'] ?? 'none' ) );
		$border_width      = self::clamp_int( $timer['border_width'] ?? 0, 0, 20 );
		$has_wrap_border   = 'none' !== $border_style && $border_width > 0;
		$wrap_border_style = $has_wrap_border ? $border_style : 'none';
		$wrap_border_width = $has_wrap_border ? $border_width . 'px' : '0';
		$circle_ring_width = 5;
		if ( 'circle' === $skin && $border_width > 0 ) {
			$circle_ring_width = max( 3, min( 20, $border_width ) );
		}

		return sprintf(
			'--wpext-dealpulse-timer-unit-bg:%1$s;--wpext-dealpulse-timer-value-color:%2$s;--wpext-dealpulse-timer-label-color:%3$s;--wpext-dealpulse-timer-bg:%4$s;--wpext-dealpulse-timer-label:%5$s;--wpext-dealpulse-timer-size-base:%6$dpx;--wpext-dealpulse-timer-label-size-base:%7$dpx;--wpext-dealpulse-timer-wrap-border-style:%8$s;--wpext-dealpulse-timer-wrap-border-width:%9$s;--wpext-dealpulse-timer-wrap-border-color:%10$s;--wpext-dealpulse-timer-mobile-scale:%11$d;--wpext-dealpulse-timer-unit-width-base:%12$dpx;--wpext-dealpulse-timer-unit-height-base:%13$dpx;--wpext-dealpulse-timer-unit-padding-base:%14$dpx;--wpext-dealpulse-timer-unit-radius-base:%15$s;--wpext-dealpulse-timer-unit-gap-base:%16$dpx;--wpext-dealpulse-timer-circle-ring-width-base:%17$dpx;',
			esc_attr( $unit_bg ),
			esc_attr( $value_color ),
			esc_attr( $label_muted ),
			esc_attr( $bg_color ),
			esc_attr( $label_color ),
			(int) $timer['font_size'],
			(int) $timer['label_font_size'],
			esc_attr( $wrap_border_style ),
			esc_attr( $wrap_border_width ),
			esc_attr( $timer['border_color'] ?? '#dcdcde' ),
			(int) $timer['mobile_scale'],
			$unit_width,
			$unit_height,
			$unit_padding,
			esc_attr( $radius_value ),
			$unit_gap,
			$circle_ring_width
		);
	}

	/**
	 * Summary.
	 * @param mixed $value Value.
	 * @param int   $min   Minimum.
	 * @param int   $max   Maximum.
	 * @return int
	 */
	private static function clamp_int( $value, $min, $max ) {
		$value = (int) $value;
		return max( $min, min( $max, $value ) );
	}

	/**
	 * Summary.
	 * @param mixed $value Color value.
	 * @return string Empty string when unset.
	 */
	private static function optional_hex_color( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return '';
		}

		if ( class_exists( 'WPEXT_Dealpulse_Security' ) ) {
			$sanitized = WPEXT_Dealpulse_Security::sanitize_hex_color( $value );
			return is_string( $sanitized ) ? $sanitized : '';
		}

		$sanitized = sanitize_hex_color( $value );
		return is_string( $sanitized ) ? $sanitized : '';
	}

	/**
	 * Summary.
	 * @param string $hex Hex color.
	 * @return string
	 */
	private static function pick_contrast_color( $hex ) {
		$hex = ltrim( (string) $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}

		if ( 6 !== strlen( $hex ) || ! ctype_xdigit( $hex ) ) {
			return '#ffffff';
		}

		$r = hexdec( substr( $hex, 0, 2 ) );
		$g = hexdec( substr( $hex, 2, 2 ) );
		$b = hexdec( substr( $hex, 4, 2 ) );
		$l = ( 0.299 * $r + 0.587 * $g + 0.114 * $b ) / 255;

		return $l > 0.58 ? '#1d2327' : '#ffffff';
	}

	/**
	 * Prefer the configured text color when it is readable on the unit background.
	 *
	 * @param string $bg        Background color.
	 * @param string $preferred Preferred text color.
	 * @return string
	 */
	private static function pick_readable_text_color( $bg, $preferred ) {
		if ( self::contrast_ratio( $bg, $preferred ) >= 3 ) {
			return $preferred;
		}

		return self::pick_contrast_color( $bg );
	}

	/**
	 * Summary.
	 * @param string $bg    Background hex.
	 * @param string $color Foreground hex.
	 * @return float
	 */
	private static function contrast_ratio( $bg, $color ) {
		$l1      = self::relative_luminance( $bg );
		$l2      = self::relative_luminance( $color );
		$lighter = max( $l1, $l2 );
		$darker  = min( $l1, $l2 );

		return ( $lighter + 0.05 ) / ( $darker + 0.05 );
	}

	/**
	 * Summary.
	 * @param string $hex Hex color.
	 * @return float
	 */
	private static function relative_luminance( $hex ) {
		$hex = ltrim( (string) $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}

		if ( 6 !== strlen( $hex ) || ! ctype_xdigit( $hex ) ) {
			return 0.5;
		}

		$channels = array();
		foreach ( array( 0, 2, 4 ) as $offset ) {
			$value      = hexdec( substr( $hex, $offset, 2 ) ) / 255;
			$channels[] = $value <= 0.03928
				? $value / 12.92
				: pow( ( $value + 0.055 ) / 1.055, 2.4 );
		}

		return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
	}
}
