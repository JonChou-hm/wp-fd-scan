<?php
/**
 * Frontend Widget & Display Handler Class.
 *
 * @package Abhinavdev_WhatsApp_Chat
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Abhinavdev_WhatsApp_Chat_Frontend
 */
class Abhinavdev_WhatsApp_Chat_Frontend {

	/**
	 * Settings cache.
	 *
	 * @var array
	 */
	private $options;

	/**
	 * Is business currently offline.
	 *
	 * @var bool
	 */
	private $is_offline = false;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->options = Abhinavdev_WhatsApp_Chat_Core::get_settings();

		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_assets' ) );
		add_action( 'wp_footer', array( $this, 'render_widget' ) );
	}

	/**
	 * Determine if widget should be rendered on current page/device.
	 *
	 * @return bool
	 */
	public function should_display() {
		// Master toggle.
		if ( empty( $this->options['enabled'] ) ) {
			return false;
		}

		// Phone number must not be empty.
		if ( empty( $this->options['phone_number'] ) ) {
			return false;
		}

		// Page visibility rules.
		$pages_rule = ! empty( $this->options['visibility_pages'] ) ? $this->options['visibility_pages'] : 'all';
		$current_id = get_queried_object_id();

		// Excluded IDs check.
		if ( ! empty( $this->options['exclude_ids'] ) ) {
			$excluded = array_map( 'absint', array_filter( explode( ',', $this->options['exclude_ids'] ) ) );
			if ( in_array( $current_id, $excluded, true ) ) {
				return false;
			}
		}

		if ( 'home_only' === $pages_rule && ! ( is_front_page() || is_home() ) ) {
			return false;
		}

		if ( 'posts_only' === $pages_rule && ! is_single() ) {
			return false;
		}

		if ( 'pages_only' === $pages_rule && ! is_page() ) {
			return false;
		}

		if ( 'woo_only' === $pages_rule ) {
			$is_woo = false;
			if ( function_exists( 'is_woocommerce' ) && ( is_woocommerce() || is_shop() || is_product_category() || is_product_tag() || is_product() ) ) {
				$is_woo = true;
			}
			if ( ! $is_woo ) {
				return false;
			}
		}

		/**
		 * Filter whether the widget should display on the current request.
		 *
		 * Device targeting and business hours are evaluated in the browser so that
		 * full-page caches serve the correct state to every visitor.
		 *
		 * @param bool  $display Whether to display.
		 * @param array $options Plugin settings.
		 */
		return (bool) apply_filters( 'abhinavdev_c2c_should_display', true, $this->options );
	}

	/**
	 * Verify if current time is within business hours.
	 *
	 * @return bool
	 */
	public function check_business_hours() {
		return Abhinavdev_WhatsApp_Chat_Core::is_within_business_hours( $this->options );
	}

	/**
	 * Enqueue styles and scripts.
	 */
	public function enqueue_frontend_assets() {
		if ( ! $this->should_display() ) {
			return;
		}

		wp_enqueue_style(
			'abhinavdev-wa-frontend',
			ABHINAVDEV_C2C_URL . 'assets/css/frontend.css',
			array(),
			ABHINAVDEV_C2C_VERSION
		);

		// Output dynamic CSS variables.
		$custom_vars = sprintf(
			':root {
				--abhinavdev-wa-theme: %s;
				--abhinavdev-wa-theme-dark: %s;
				--abhinavdev-wa-header-text: %s;
				--abhinavdev-wa-offset-bottom: %dpx;
				--abhinavdev-wa-offset-side: %dpx;
			}',
			esc_attr( $this->options['theme_color'] ),
			esc_attr( $this->options['theme_color_dark'] ),
			esc_attr( $this->options['header_text_color'] ),
			absint( $this->options['offset_bottom'] ),
			absint( $this->options['offset_side'] )
		);

		wp_add_inline_style( 'abhinavdev-wa-frontend', $custom_vars );

		wp_enqueue_script(
			'abhinavdev-wa-frontend',
			ABHINAVDEV_C2C_URL . 'assets/js/frontend.js',
			array(),
			ABHINAVDEV_C2C_VERSION,
			true
		);

		$hours_on = ! empty( $this->options['enable_business_hours'] );
		$tz       = ! empty( $this->options['timezone'] ) && 'site' !== $this->options['timezone']
			? $this->options['timezone']
			: wp_timezone_string();

		$data = array(
			'phone'           => Abhinavdev_WhatsApp_Chat_Core::clean_phone( $this->options['phone_number'] ),
			'defaultMessage'  => $this->options['default_message'], // Raw; tags are resolved in JS.
			'buttonType'      => $this->options['button_type'],
			'openInNewTab'    => ! empty( $this->options['open_in_new_tab'] ),
			'autoOpenDelay'   => absint( $this->options['auto_open_delay'] ),
			'scrollTrigger'   => absint( $this->options['scroll_trigger'] ),
			'trackGA4'        => ! empty( $this->options['track_ga4'] ),
			'trackGTM'        => ! empty( $this->options['track_gtm'] ),
			'trackMetaPixel'  => ! empty( $this->options['track_meta_pixel'] ),
			'device'          => $this->options['visibility_device'],
			'siteTitle'       => get_bloginfo( 'name' ),
			'welcomeMessage'  => $this->options['welcome_message'],
			'agentStatus'     => $this->options['agent_status'],
			'offlineMessage'  => $this->options['offline_message'],
			'offlineStatus'   => __( 'Offline', 'abhinavdev-visitor-chat-widget' ),
			'businessHours'   => array(
				'enabled'  => $hours_on,
				'timezone' => $tz,
				'behavior' => $this->options['offline_behavior'],
				'schedule' => $this->options['schedule'],
			),
		);

		wp_add_inline_script(
			'abhinavdev-wa-frontend',
			'window.abhinavdevWaData = ' . wp_json_encode( $data ) . ';',
			'before'
		);
	}

	/**
	 * Replace dynamic placeholders in message string.
	 *
	 * @param string $message Raw message string.
	 * @return string
	 */
	public function replace_dynamic_tags( $message ) {
		return Abhinavdev_WhatsApp_Chat_Core::replace_dynamic_tags( $message );
	}

	/**
	 * Inline WhatsApp glyph (single source for every icon instance).
	 *
	 * @param int    $size Width/height in px.
	 * @param string $fill Fill attribute.
	 * @return string
	 */
	public static function whatsapp_svg( $size = 32, $fill = 'currentColor' ) {
		return '<svg viewBox="0 0 32 32" width="' . (int) $size . '" height="' . (int) $size . '" fill="' . esc_attr( $fill ) . '" aria-hidden="true" focusable="false"><path d="M16 2.667C8.636 2.667 2.667 8.636 2.667 16c0 2.52.7 4.907 2.027 7.027L2.667 29.333l6.507-1.987A13.25 13.25 0 0016 29.333c7.364 0 13.333-5.969 13.333-13.333S23.364 2.667 16 2.667zm6.733 18.84c-.28.787-1.627 1.453-2.267 1.547-.6.08-1.373.12-2.24-.16-.547-.173-1.253-.413-2.147-.8-3.773-1.627-6.227-5.453-6.413-5.707-.187-.253-1.533-2.04-1.533-3.893 0-1.853.973-2.76 1.32-3.133.347-.373.76-.467 1.013-.467.253 0 .507 0 .733.013.24.013.56-.093.88.667.333.787 1.133 2.76 1.227 2.96.107.2.173.44.04.707-.133.267-.2.427-.4.653-.2.227-.413.507-.587.68-.2.2-.413.413-.173.813.24.413 1.067 1.76 2.293 2.853 1.587 1.413 2.907 1.853 3.32 2.053.413.2.667.173.907-.107.253-.28 1.067-1.24 1.36-1.667.28-.413.573-.347.96-.2.4.133 2.533 1.2 2.973 1.413.44.227.733.333.84.52.12.2.12 1.147-.16 1.933z"/></svg>';
	}

	/**
	 * Render widget markup in footer.
	 */
	public function render_widget() {
		if ( ! $this->should_display() ) {
			return;
		}

		$this->is_offline = ! empty( $this->options['enable_business_hours'] ) && ! $this->check_business_hours();

		$wa_url = 'https://wa.me/' . Abhinavdev_WhatsApp_Chat_Core::clean_phone( $this->options['phone_number'] ) . '?text=' . rawurlencode( $this->replace_dynamic_tags( $this->options['default_message'] ) );

		// Markup is built from escaped parts inside build_widget_markup().
		echo self::build_widget_markup( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			$this->options,
			array(
				'offline'        => $this->is_offline,
				'wa_url'         => $wa_url,
				'target_attr'    => ! empty( $this->options['open_in_new_tab'] ) ? 'target="_blank" rel="noopener noreferrer"' : '',
				'needs_js_check' => 'all' !== $this->options['visibility_device'] || ! empty( $this->options['enable_business_hours'] ),
			)
		);
	}

	/**
	 * Build the widget HTML. Shared by the live site and the admin live preview
	 * so that what you see in settings is exactly what visitors get.
	 *
	 * @param array $o    Plugin settings.
	 * @param array $args {
	 *     @type bool   $preview        Always render popup + button element (admin preview).
	 *     @type bool   $offline        Render in offline state.
	 *     @type string $wa_url         Pre-filled WhatsApp URL.
	 *     @type string $target_attr    Pre-escaped target/rel attributes.
	 *     @type bool   $needs_js_check Hide until the script checked device / hours.
	 * }
	 * @return string
	 */
	public static function build_widget_markup( $o, $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'preview'        => false,
				'offline'        => false,
				'wa_url'         => '#',
				'target_attr'    => '',
				'needs_js_check' => false,
			)
		);

		$preview     = (bool) $args['preview'];
		$offline     = (bool) $args['offline'];
		$position    = ! empty( $o['button_position'] ) ? $o['button_position'] : 'bottom_right';
		$button_type = ! empty( $o['button_type'] ) ? $o['button_type'] : 'popup';
		$styles      = Abhinavdev_WhatsApp_Chat_Core::get_button_styles();
		$sizes       = Abhinavdev_WhatsApp_Chat_Core::get_button_sizes();
		$style       = ( ! empty( $o['button_style'] ) && isset( $styles[ $o['button_style'] ] ) ) ? $o['button_style'] : 'circle';
		$size        = ( ! empty( $o['button_size'] ) && isset( $sizes[ $o['button_size'] ] ) ) ? $o['button_size'] : 'medium';
		$label       = isset( $o['button_label'] ) ? trim( $o['button_label'] ) : '';
		$has_label   = in_array( $style, array( 'pill', 'bubble' ), true ) && '' !== $label;
		$has_popup   = $preview || 'popup' === $button_type;
		$is_link     = ! $preview && 'direct' === $button_type;

		$classes = array(
			'abhinavdev-wa-wrapper',
			'abhinavdev-pos-' . sanitize_html_class( $position ),
			'abhinavdev-style-' . $style,
			'abhinavdev-size-' . $size,
		);
		if ( $has_label ) {
			$classes[] = 'has-label';
		}
		if ( $args['needs_js_check'] && ! $preview ) {
			$classes[] = 'abhinavdev-wa-pending';
		}

		$btn_class = 'abhinavdev-wa-btn' . ( ! empty( $o['pulse_animation'] ) ? ' has-pulse' : '' );
		$greeting  = ( $offline && ! empty( $o['offline_message'] ) ) ? $o['offline_message'] : $o['welcome_message'];
		$status    = $offline ? __( 'Offline', 'abhinavdev-visitor-chat-widget' ) : $o['agent_status'];
		$time      = $preview ? '10:45 AM' : current_time( 'g:i A' );

		ob_start();
		?>
		<div id="abhinavdev-whatsapp-widget" class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>" data-position="<?php echo esc_attr( $position ); ?>">

			<?php if ( $has_popup ) : ?>
				<div id="abhinavdev-wa-popup" class="abhinavdev-wa-popup" role="dialog" aria-modal="false" aria-labelledby="abhinavdev-wa-title" aria-hidden="true">
					<div class="abhinavdev-wa-header">
						<div class="abhinavdev-wa-agent">
							<div class="abhinavdev-wa-avatar">
								<?php if ( ! empty( $o['agent_avatar_url'] ) ) : ?>
									<img src="<?php echo esc_url( $o['agent_avatar_url'] ); ?>" alt="<?php echo esc_attr( $o['agent_name'] ); ?>">
								<?php else : ?>
									<span class="abhinavdev-wa-default-icon"><?php echo self::whatsapp_svg( 22, '#FFFFFF' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
								<?php endif; ?>
								<span class="abhinavdev-wa-online-dot <?php echo $offline ? 'is-offline' : 'is-online'; ?>"></span>
							</div>
							<div class="abhinavdev-wa-info">
								<h3 id="abhinavdev-wa-title"><?php echo esc_html( $o['agent_name'] ); ?></h3>
								<p class="abhinavdev-wa-status"><?php echo esc_html( $status ); ?></p>
							</div>
						</div>
						<button type="button" id="abhinavdev-wa-close-btn" class="abhinavdev-wa-close" aria-label="<?php esc_attr_e( 'Close WhatsApp Chat', 'abhinavdev-visitor-chat-widget' ); ?>">&times;</button>
					</div>

					<div class="abhinavdev-wa-body">
						<div class="abhinavdev-wa-bubble">
							<div class="abhinavdev-wa-bubble-author"><?php echo esc_html( $o['agent_name'] ); ?></div>
							<div class="abhinavdev-wa-bubble-text"><?php echo nl2br( esc_html( $greeting ) ); ?></div>
							<div class="abhinavdev-wa-bubble-time"><?php echo esc_html( $time ); ?></div>
						</div>
					</div>

					<div class="abhinavdev-wa-footer">
						<form id="abhinavdev-wa-chat-form" class="abhinavdev-wa-input-row" onsubmit="return false;">
							<input type="text" id="abhinavdev-wa-user-msg" class="abhinavdev-wa-input" placeholder="<?php echo esc_attr( $o['input_placeholder'] ); ?>" autocomplete="off">
							<button type="button" id="abhinavdev-wa-send-btn" class="abhinavdev-wa-send-btn" aria-label="<?php esc_attr_e( 'Send to WhatsApp', 'abhinavdev-visitor-chat-widget' ); ?>">
								<svg viewBox="0 0 24 24" width="20" height="20" fill="currentColor" aria-hidden="true"><path d="M2.01 21L23 12 2.01 3 2 10l15 2-15 2z"/></svg>
							</button>
						</form>
						<a href="<?php echo esc_url( $args['wa_url'] ); ?>" <?php echo $args['target_attr']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> id="abhinavdev-wa-cta-link" class="abhinavdev-wa-cta-btn">
							<span class="abhinavdev-wa-cta-icon"><?php echo self::whatsapp_svg( 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
							<span class="abhinavdev-wa-cta-text"><?php echo esc_html( $o['cta_btn_text'] ); ?></span>
						</a>
						<div class="abhinavdev-wa-powered">
							<svg viewBox="0 0 24 24" width="12" height="12" fill="currentColor" aria-hidden="true"><path d="M18 8h-1V6c0-2.76-2.24-5-5-5S7 3.24 7 6v2H6c-1.1 0-2 .9-2 2v10c0 1.1.9 2 2 2h12c1.1 0 2-.9 2-2V10c0-1.1-.9-2-2-2zm-6 9c-1.1 0-2-.9-2-2s.9-2 2-2 2 .9 2 2-.9 2-2 2zm3.1-9H8.9V6c0-1.71 1.39-3.1 3.1-3.1 1.71 0 3.1 1.39 3.1 3.1v2z"/></svg>
							<span><?php esc_html_e( 'End-to-end encrypted on WhatsApp', 'abhinavdev-visitor-chat-widget' ); ?></span>
						</div>
					</div>
				</div>
			<?php endif; ?>

			<div class="abhinavdev-wa-button-container">
				<?php if ( $preview || ( ! empty( $o['show_tooltip'] ) && ! empty( $o['tooltip_text'] ) ) ) : ?>
					<div class="abhinavdev-wa-tooltip" id="abhinavdev-wa-tooltip" aria-hidden="true"<?php echo ( $preview && ( empty( $o['show_tooltip'] ) || empty( $o['tooltip_text'] ) ) ) ? ' style="display:none"' : ''; ?>>
						<span><?php echo esc_html( $o['tooltip_text'] ); ?></span>
					</div>
				<?php endif; ?>

				<?php if ( $is_link ) : ?>
					<a href="<?php echo esc_url( $args['wa_url'] ); ?>" <?php echo $args['target_attr']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> id="abhinavdev-wa-btn" class="<?php echo esc_attr( $btn_class ); ?>" aria-label="<?php esc_attr_e( 'Chat on WhatsApp', 'abhinavdev-visitor-chat-widget' ); ?>">
				<?php else : ?>
					<button type="button" id="abhinavdev-wa-btn" class="<?php echo esc_attr( $btn_class ); ?>" aria-label="<?php esc_attr_e( 'Open WhatsApp Chat', 'abhinavdev-visitor-chat-widget' ); ?>" aria-expanded="false">
				<?php endif; ?>

					<?php if ( $preview || ! empty( $o['notification_badge'] ) ) : ?>
						<span class="abhinavdev-wa-badge" aria-hidden="true"<?php echo ( $preview && empty( $o['notification_badge'] ) ) ? ' style="display:none"' : ''; ?>><?php echo esc_html( $o['notification_count'] ); ?></span>
					<?php endif; ?>

					<span class="abhinavdev-wa-icon-chat"><?php echo self::whatsapp_svg( 34, '#FFFFFF' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>

					<?php if ( $has_popup ) : ?>
						<span class="abhinavdev-wa-icon-close">
							<svg viewBox="0 0 24 24" width="26" height="26" fill="#FFFFFF" aria-hidden="true"><path d="M19 6.41L17.59 5 12 10.59 6.41 5 5 6.41 10.59 12 5 17.59 6.41 19 12 13.41 17.59 19 19 17.59 13.41 12z"/></svg>
						</span>
					<?php endif; ?>

					<?php if ( $preview || $has_label ) : ?>
						<span class="abhinavdev-wa-btn-label"><?php echo esc_html( $label ); ?></span>
					<?php endif; ?>

				<?php if ( $is_link ) : ?>
					</a>
				<?php else : ?>
					</button>
				<?php endif; ?>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}
}
