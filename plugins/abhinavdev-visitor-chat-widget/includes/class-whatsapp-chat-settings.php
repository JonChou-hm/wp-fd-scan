<?php
/**
 * Admin Settings & Interface Class.
 *
 * @package Abhinavdev_WhatsApp_Chat
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Abhinavdev_WhatsApp_Chat_Settings
 */
class Abhinavdev_WhatsApp_Chat_Settings {

	/**
	 * Settings hook suffix.
	 *
	 * @var string
	 */
	private $hook_suffix = '';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
	}

	/**
	 * Register admin menu item.
	 */
	public function add_admin_menu() {
		$this->hook_suffix = add_menu_page(
			__( 'Visitor Chat Settings', 'abhinavdev-visitor-chat-widget' ),
			__( 'Visitor Chat', 'abhinavdev-visitor-chat-widget' ),
			'manage_options',
			'abhinavdev-visitor-chat-widget',
			array( $this, 'render_settings_page' ),
			'dashicons-format-chat',
			68
		);
	}

	/**
	 * Cache-busting version for an admin asset (plugin version + file mtime).
	 *
	 * @param string $relative Path relative to the plugin directory.
	 * @return string
	 */
	private function asset_version( $relative ) {
		$file = plugin_dir_path( dirname( __FILE__ ) ) . $relative;
		$time = file_exists( $file ) ? filemtime( $file ) : 0;
		return ABHINAVDEV_C2C_VERSION . ( $time ? '.' . $time : '' );
	}

	/**
	 * Enqueue admin scripts & styles.
	 *
	 * @param string $hook Page hook suffix.
	 */
	public function enqueue_admin_assets( $hook ) {
		if ( $this->hook_suffix !== $hook ) {
			return;
		}

		// WordPress core media uploader & color picker.
		wp_enqueue_media();
		wp_enqueue_style( 'wp-color-picker' );

		// Plugin admin style & scripts.
		wp_enqueue_style(
			'abhinavdev-wa-admin',
			ABHINAVDEV_C2C_URL . 'assets/css/admin.css',
			array( 'wp-color-picker' ),
			$this->asset_version( 'assets/css/admin.css' )
		);

		wp_enqueue_script(
			'abhinavdev-wa-admin',
			ABHINAVDEV_C2C_URL . 'assets/js/admin.js',
			array( 'jquery', 'wp-color-picker' ),
			$this->asset_version( 'assets/js/admin.js' ),
			true
		);

		wp_localize_script(
			'abhinavdev-wa-admin',
			'abhinavdevWaAdmin',
			array(
				'optionName'        => ABHINAVDEV_C2C_OPTION_NAME,
				'unsavedText'       => __( 'You have unsaved changes', 'abhinavdev-visitor-chat-widget' ),
				'statusLive'        => __( 'Live on your site', 'abhinavdev-visitor-chat-widget' ),
				'statusPaused'      => __( 'Paused', 'abhinavdev-visitor-chat-widget' ),
				'statusPhone'       => __( 'Add your phone number', 'abhinavdev-visitor-chat-widget' ),
				'previewDoc'        => $this->get_preview_document(),
				'selectAvatarTitle' => __( 'Select or Upload Agent Avatar', 'abhinavdev-visitor-chat-widget' ),
				'useAvatarButton'   => __( 'Use as Avatar', 'abhinavdev-visitor-chat-widget' ),
			)
		);
	}

	/**
	 * Build the full HTML document rendered inside the live-preview iframe.
	 * It loads the real frontend stylesheet and the real widget markup.
	 *
	 * @return string
	 */
	private function get_preview_document() {
		$options = Abhinavdev_WhatsApp_Chat_Core::get_settings();
		$css_url = add_query_arg( 'ver', ABHINAVDEV_C2C_VERSION, ABHINAVDEV_C2C_URL . 'assets/css/frontend.css' );
		$markup  = Abhinavdev_WhatsApp_Chat_Frontend::build_widget_markup( $options, array( 'preview' => true ) );

		$vars = sprintf(
			':root{--abhinavdev-wa-theme:%s;--abhinavdev-wa-theme-dark:%s;--abhinavdev-wa-header-text:%s;--abhinavdev-wa-offset-bottom:%dpx;--abhinavdev-wa-offset-side:%dpx;}',
			esc_attr( $options['theme_color'] ),
			esc_attr( $options['theme_color_dark'] ),
			esc_attr( $options['header_text_color'] ),
			absint( $options['offset_bottom'] ),
			absint( $options['offset_side'] )
		);

		$page_css = 'html,body{margin:0;height:100%;overflow:hidden;background:#F3F4F6;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif}'
			. '.pv-nav{height:56px;background:#fff;border-bottom:1px solid #E5E7EB;display:flex;align-items:center;gap:14px;padding:0 24px}'
			. '.pv-logo{width:84px;height:18px;border-radius:4px;background:#D1D5DB}.pv-link{width:48px;height:10px;border-radius:4px;background:#E5E7EB}'
			. '.pv-hero{margin:28px 24px 0;height:150px;border-radius:12px;background:linear-gradient(135deg,#E5E7EB,#F9FAFB)}'
			. '.pv-line{height:11px;border-radius:5px;background:#E5E7EB;margin:14px 24px 0}.pv-line.s{width:55%}.pv-line.m{width:75%}'
			. '.pv-grid{display:flex;gap:14px;margin:26px 24px 0}.pv-card{flex:1;height:110px;border-radius:10px;background:#fff;border:1px solid #E5E7EB}';

		$page = '<div class="pv-nav"><span class="pv-logo"></span><span class="pv-link"></span><span class="pv-link"></span><span class="pv-link"></span></div>'
			. '<div class="pv-hero"></div><div class="pv-line m"></div><div class="pv-line"></div><div class="pv-line s"></div>'
			. '<div class="pv-grid"><div class="pv-card"></div><div class="pv-card"></div><div class="pv-card"></div></div>';

		return '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
			. '<link rel="stylesheet" href="' . esc_url( $css_url ) . '">'
			. '<style id="pv-vars">' . $vars . '</style>'
			. '<style>' . $page_css . '</style>'
			. '</head><body>' . $page . $markup . '</body></html>';
	}

	/**
	 * Register settings with WordPress Settings API.
	 */
	public function register_settings() {
		register_setting(
			'abhinavdev_click_to_chat_group',
			ABHINAVDEV_C2C_OPTION_NAME,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => Abhinavdev_WhatsApp_Chat_Core::get_default_settings(),
			)
		);
	}

	/**
	 * Sanitize all input fields.
	 *
	 * @param array $input Raw form data.
	 * @return array
	 */
	public function sanitize_settings( $input ) {
		$output   = array();
		$defaults = Abhinavdev_WhatsApp_Chat_Core::get_default_settings();

		if ( ! is_array( $input ) ) {
			return $defaults;
		}

		// Checkbox flags.
		$output['enabled']               = ! empty( $input['enabled'] ) ? 1 : 0;
		$output['show_tooltip']          = ! empty( $input['show_tooltip'] ) ? 1 : 0;
		$output['open_in_new_tab']       = ! empty( $input['open_in_new_tab'] ) ? 1 : 0;
		$output['pulse_animation']       = ! empty( $input['pulse_animation'] ) ? 1 : 0;
		$output['notification_badge']    = ! empty( $input['notification_badge'] ) ? 1 : 0;
		$output['enable_business_hours'] = ! empty( $input['enable_business_hours'] ) ? 1 : 0;
		$output['track_ga4']             = ! empty( $input['track_ga4'] ) ? 1 : 0;
		$output['track_gtm']             = ! empty( $input['track_gtm'] ) ? 1 : 0;
		$output['track_meta_pixel']      = ! empty( $input['track_meta_pixel'] ) ? 1 : 0;

		// Phone number: digits only (wa.me format), 8-15 digits (E.164).
		$phone = isset( $input['phone_number'] ) ? Abhinavdev_WhatsApp_Chat_Core::clean_phone( sanitize_text_field( $input['phone_number'] ) ) : '';
		if ( '' !== $phone && ! Abhinavdev_WhatsApp_Chat_Core::is_valid_phone( $phone ) ) {
			add_settings_error(
				'abhinavdev_c2c_messages',
				'abhinavdev_c2c_invalid_phone',
				__( 'The WhatsApp number looks invalid. Use the full international number (8-15 digits) including the country code. The previous number was kept.', 'abhinavdev-visitor-chat-widget' ),
				'error'
			);
			$previous = get_option( ABHINAVDEV_C2C_OPTION_NAME, array() );
			$phone    = ( is_array( $previous ) && isset( $previous['phone_number'] ) ) ? $previous['phone_number'] : '';
		}
		$output['phone_number'] = $phone;

		// Text & Textarea fields.
		$output['default_message']   = isset( $input['default_message'] ) ? sanitize_textarea_field( $input['default_message'] ) : $defaults['default_message'];
		$output['tooltip_text']      = isset( $input['tooltip_text'] ) ? sanitize_text_field( $input['tooltip_text'] ) : $defaults['tooltip_text'];
		$output['agent_name']        = isset( $input['agent_name'] ) ? sanitize_text_field( $input['agent_name'] ) : $defaults['agent_name'];
		$output['agent_status']      = isset( $input['agent_status'] ) ? sanitize_text_field( $input['agent_status'] ) : $defaults['agent_status'];
		$output['agent_avatar_url']  = isset( $input['agent_avatar_url'] ) ? esc_url_raw( $input['agent_avatar_url'] ) : '';
		$output['welcome_message']   = isset( $input['welcome_message'] ) ? sanitize_textarea_field( $input['welcome_message'] ) : $defaults['welcome_message'];
		$output['cta_btn_text']      = isset( $input['cta_btn_text'] ) ? sanitize_text_field( $input['cta_btn_text'] ) : $defaults['cta_btn_text'];
		$output['input_placeholder'] = isset( $input['input_placeholder'] ) ? sanitize_text_field( $input['input_placeholder'] ) : $defaults['input_placeholder'];
		$output['notification_count']= isset( $input['notification_count'] ) ? sanitize_text_field( $input['notification_count'] ) : '1';
		$output['offline_message']   = isset( $input['offline_message'] ) ? sanitize_textarea_field( $input['offline_message'] ) : $defaults['offline_message'];
		$output['exclude_ids']       = isset( $input['exclude_ids'] ) ? implode( ',', array_filter( array_map( 'absint', explode( ',', sanitize_text_field( $input['exclude_ids'] ) ) ) ) ) : '';
		$output['timezone']          = isset( $input['timezone'] ) ? sanitize_text_field( $input['timezone'] ) : 'site';
		if ( 'site' !== $output['timezone'] && ! in_array( $output['timezone'], timezone_identifiers_list(), true ) ) {
			$output['timezone'] = 'site';
		}

		// Select options validation.
		$allowed_positions = array( 'bottom_right', 'bottom_left', 'top_right', 'top_left' );
		$output['button_position'] = ( isset( $input['button_position'] ) && in_array( $input['button_position'], $allowed_positions, true ) ) ? $input['button_position'] : 'bottom_right';

		$output['button_style'] = ( isset( $input['button_style'] ) && array_key_exists( $input['button_style'], Abhinavdev_WhatsApp_Chat_Core::get_button_styles() ) ) ? $input['button_style'] : 'circle';
		$output['button_size']  = ( isset( $input['button_size'] ) && array_key_exists( $input['button_size'], Abhinavdev_WhatsApp_Chat_Core::get_button_sizes() ) ) ? $input['button_size'] : 'medium';
		$output['button_label'] = isset( $input['button_label'] ) ? sanitize_text_field( $input['button_label'] ) : $defaults['button_label'];

		$allowed_types = array( 'popup', 'direct' );
		$output['button_type'] = ( isset( $input['button_type'] ) && in_array( $input['button_type'], $allowed_types, true ) ) ? $input['button_type'] : 'popup';

		$allowed_devices = array( 'all', 'mobile', 'desktop' );
		$output['visibility_device'] = ( isset( $input['visibility_device'] ) && in_array( $input['visibility_device'], $allowed_devices, true ) ) ? $input['visibility_device'] : 'all';

		$allowed_pages = array( 'all', 'home_only', 'posts_only', 'pages_only', 'woo_only', 'exclude' );
		$output['visibility_pages'] = ( isset( $input['visibility_pages'] ) && in_array( $input['visibility_pages'], $allowed_pages, true ) ) ? $input['visibility_pages'] : 'all';

		$allowed_offline = array( 'hide', 'offline_message' );
		$output['offline_behavior'] = ( isset( $input['offline_behavior'] ) && in_array( $input['offline_behavior'], $allowed_offline, true ) ) ? $input['offline_behavior'] : 'offline_message';

		// Numeric offsets & triggers.
		$output['offset_bottom']   = isset( $input['offset_bottom'] ) ? absint( $input['offset_bottom'] ) : 24;
		$output['offset_side']     = isset( $input['offset_side'] ) ? absint( $input['offset_side'] ) : 24;
		$output['auto_open_delay'] = isset( $input['auto_open_delay'] ) ? absint( $input['auto_open_delay'] ) : 0;
		$output['scroll_trigger']  = isset( $input['scroll_trigger'] ) ? min( 100, absint( $input['scroll_trigger'] ) ) : 0;

		// Colors.
		$output['theme_color']       = ( ! empty( $input['theme_color'] ) && sanitize_hex_color( $input['theme_color'] ) ) ? sanitize_hex_color( $input['theme_color'] ) : $defaults['theme_color'];
		$output['theme_color_dark']  = ( ! empty( $input['theme_color_dark'] ) && sanitize_hex_color( $input['theme_color_dark'] ) ) ? sanitize_hex_color( $input['theme_color_dark'] ) : $defaults['theme_color_dark'];
		$output['header_text_color'] = ( ! empty( $input['header_text_color'] ) && sanitize_hex_color( $input['header_text_color'] ) ) ? sanitize_hex_color( $input['header_text_color'] ) : $defaults['header_text_color'];

		// Business Hours Schedule.
		$days = array( 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday' );
		$schedule_out = array();
		foreach ( $days as $day ) {
			$day_enabled = ! empty( $input['schedule'][ $day ]['enabled'] ) ? 1 : 0;
			$start = isset( $input['schedule'][ $day ]['start'] ) ? sanitize_text_field( $input['schedule'][ $day ]['start'] ) : '09:00';
			$end   = isset( $input['schedule'][ $day ]['end'] ) ? sanitize_text_field( $input['schedule'][ $day ]['end'] ) : '18:00';

			// Format HH:MM check.
			if ( ! preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $start ) ) {
				$start = '09:00';
			}
			if ( ! preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $end ) ) {
				$end = '18:00';
			}

			$schedule_out[ $day ] = array(
				'enabled' => $day_enabled,
				'start'   => $start,
				'end'     => $end,
			);
		}
		$output['schedule'] = $schedule_out;

		return $output;
	}

	/**
	 * Render the entire settings page view.
	 */
	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$options = Abhinavdev_WhatsApp_Chat_Core::get_settings();
		?>
		<div class="wrap abhinavdev-wa-admin-wrap">
			<?php
			$phone_ok = Abhinavdev_WhatsApp_Chat_Core::is_valid_phone( Abhinavdev_WhatsApp_Chat_Core::clean_phone( $options['phone_number'] ) );
			if ( empty( $options['enabled'] ) ) {
				$status_class = '';
				$status_text  = __( 'Paused', 'abhinavdev-visitor-chat-widget' );
			} elseif ( ! $phone_ok ) {
				$status_class = 'is-warn';
				$status_text  = __( 'Add your phone number', 'abhinavdev-visitor-chat-widget' );
			} else {
				$status_class = 'is-live';
				$status_text  = __( 'Live on your site', 'abhinavdev-visitor-chat-widget' );
			}
			?>
			<div class="abhinavdev-wa-header">
				<div class="abhinavdev-wa-header-brand">
					<span class="abhinavdev-wa-brand-icon"><?php echo Abhinavdev_WhatsApp_Chat_Frontend::whatsapp_svg( 30, '#FFFFFF' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					<div class="abhinavdev-wa-header-text">
						<h1><?php esc_html_e( 'Visitor Chat Widget', 'abhinavdev-visitor-chat-widget' ); ?><span class="abhinavdev-badge">v<?php echo esc_html( ABHINAVDEV_C2C_VERSION ); ?></span></h1>
						<p><?php esc_html_e( 'Turn website visitors into WhatsApp conversations.', 'abhinavdev-visitor-chat-widget' ); ?></p>
					</div>
				</div>
				<div class="abhinavdev-wa-header-actions">
					<span class="abhinavdev-status-pill <?php echo esc_attr( $status_class ); ?>" id="abhinavdev-status-pill"><i></i><span id="abhinavdev-status-text"><?php echo esc_html( $status_text ); ?></span></span>
					<a href="https://wordpress.org/support/plugin/abhinavdev-visitor-chat-widget/" target="_blank" rel="noopener noreferrer" class="abhinavdev-ghost-btn"><span class="dashicons dashicons-sos"></span><?php esc_html_e( 'Support', 'abhinavdev-visitor-chat-widget' ); ?></a>
					<a href="https://profiles.wordpress.org/abhinavdev/" target="_blank" rel="noopener noreferrer" class="abhinavdev-ghost-btn"><span class="dashicons dashicons-admin-users"></span><?php esc_html_e( 'Developer', 'abhinavdev-visitor-chat-widget' ); ?></a>
				</div>
			</div>
			<hr class="wp-header-end">

			<?php settings_errors( 'abhinavdev_c2c_messages' ); ?>
			<?php if ( isset( $_GET['settings-updated'] ) && 'true' === $_GET['settings-updated'] && ! get_settings_errors( 'abhinavdev_c2c_messages' ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'abhinavdev-visitor-chat-widget' ); ?></p></div>
			<?php endif; ?>

			<div class="abhinavdev-wa-layout">
				<!-- Sidebar navigation -->
				<aside class="abhinavdev-wa-sidebar">
					<nav class="abhinavdev-wa-tabs" aria-label="<?php esc_attr_e( 'Settings sections', 'abhinavdev-visitor-chat-widget' ); ?>">
						<a href="#tab-general" class="abhinavdev-nav-item is-active" data-tab="general">
							<span class="abhinavdev-nav-icon"><span class="dashicons dashicons-admin-generic"></span></span>
							<span class="abhinavdev-nav-label"><strong><?php esc_html_e( 'General', 'abhinavdev-visitor-chat-widget' ); ?></strong><small><?php esc_html_e( 'Number & behaviour', 'abhinavdev-visitor-chat-widget' ); ?></small></span>
						</a>
						<a href="#tab-design" class="abhinavdev-nav-item" data-tab="design">
							<span class="abhinavdev-nav-icon"><span class="dashicons dashicons-art"></span></span>
							<span class="abhinavdev-nav-label"><strong><?php esc_html_e( 'Design & Content', 'abhinavdev-visitor-chat-widget' ); ?></strong><small><?php esc_html_e( 'Button, popup & colours', 'abhinavdev-visitor-chat-widget' ); ?></small></span>
						</a>
						<a href="#tab-visibility" class="abhinavdev-nav-item" data-tab="visibility">
							<span class="abhinavdev-nav-icon"><span class="dashicons dashicons-visibility"></span></span>
							<span class="abhinavdev-nav-label"><strong><?php esc_html_e( 'Targeting & Rules', 'abhinavdev-visitor-chat-widget' ); ?></strong><small><?php esc_html_e( 'Where & on what devices', 'abhinavdev-visitor-chat-widget' ); ?></small></span>
						</a>
						<a href="#tab-hours" class="abhinavdev-nav-item" data-tab="hours">
							<span class="abhinavdev-nav-icon"><span class="dashicons dashicons-clock"></span></span>
							<span class="abhinavdev-nav-label"><strong><?php esc_html_e( 'Business Hours', 'abhinavdev-visitor-chat-widget' ); ?></strong><small><?php esc_html_e( 'Schedule & offline mode', 'abhinavdev-visitor-chat-widget' ); ?></small></span>
						</a>
						<a href="#tab-analytics" class="abhinavdev-nav-item" data-tab="analytics">
							<span class="abhinavdev-nav-icon"><span class="dashicons dashicons-chart-bar"></span></span>
							<span class="abhinavdev-nav-label"><strong><?php esc_html_e( 'Analytics & Shortcode', 'abhinavdev-visitor-chat-widget' ); ?></strong><small><?php esc_html_e( 'Tracking & embeds', 'abhinavdev-visitor-chat-widget' ); ?></small></span>
						</a>
					</nav>
					<div class="abhinavdev-help-card">
						<h4><?php esc_html_e( 'Enjoying the plugin?', 'abhinavdev-visitor-chat-widget' ); ?></h4>
						<p><?php esc_html_e( 'A quick 5-star review helps other site owners find it.', 'abhinavdev-visitor-chat-widget' ); ?></p>
						<a href="https://wordpress.org/support/plugin/abhinavdev-visitor-chat-widget/reviews/#new-post" target="_blank" rel="noopener noreferrer">&#9733; <?php esc_html_e( 'Rate us', 'abhinavdev-visitor-chat-widget' ); ?></a>
						<a class="is-ghost" href="https://wordpress.org/support/plugin/abhinavdev-visitor-chat-widget/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Get help', 'abhinavdev-visitor-chat-widget' ); ?></a>
					</div>
				</aside>

				<!-- Settings Form Column -->
				<div class="abhinavdev-wa-form-col">
					<form method="post" action="options.php" id="abhinavdev-wa-form">
						<?php
						settings_fields( 'abhinavdev_click_to_chat_group' );
						?>

						<!-- TAB 1: GENERAL -->
						<div class="abhinavdev-wa-tab-content active" id="tab-general">
							<div class="abhinavdev-card">
								<h3><?php esc_html_e( 'Main Configuration', 'abhinavdev-visitor-chat-widget' ); ?></h3>
								<p class="abhinavdev-card-sub"><?php esc_html_e( 'Connect your WhatsApp number and choose how the button behaves.', 'abhinavdev-visitor-chat-widget' ); ?></p>
								<div class="abhinavdev-callout" id="abhinavdev-phone-callout" <?php echo $phone_ok ? 'hidden' : ''; ?>>
									<span class="dashicons dashicons-warning"></span>
									<div><strong><?php esc_html_e( 'One last step:', 'abhinavdev-visitor-chat-widget' ); ?></strong> <?php esc_html_e( 'enter your WhatsApp number (with country code) below. The chat button stays hidden until a valid number is saved.', 'abhinavdev-visitor-chat-widget' ); ?></div>
								</div>

								<table class="form-table" role="presentation">
									<tr>
										<th scope="row"><?php esc_html_e( 'Enable WhatsApp Chat', 'abhinavdev-visitor-chat-widget' ); ?></th>
										<td>
											<label class="abhinavdev-switch">
												<input type="checkbox" name="<?php echo esc_attr( ABHINAVDEV_C2C_OPTION_NAME ); ?>[enabled]" value="1" <?php checked( $options['enabled'], 1 ); ?>>
												<span class="slider round"></span>
											</label>
											<p class="description"><?php esc_html_e( 'Enable or temporarily disable the WhatsApp chat button across the site.', 'abhinavdev-visitor-chat-widget' ); ?></p>
										</td>
									</tr>

									<tr>
										<th scope="row">
											<label for="wa-phone"><?php esc_html_e( 'WhatsApp Phone Number', 'abhinavdev-visitor-chat-widget' ); ?> <span class="required">*</span></label>
										</th>
										<td>
											<input type="text" id="wa-phone" name="<?php echo esc_attr( ABHINAVDEV_C2C_OPTION_NAME ); ?>[phone_number]" value="<?php echo esc_attr( $options['phone_number'] ); ?>" class="regular-text" placeholder="e.g. 15551234567 or 919876543210" required>
											<p class="description">
												<?php esc_html_e( 'Include your country code without "+" or special characters. (e.g. For US: 15551234567, For UK: 447911123456, For India: 919876543210).', 'abhinavdev-visitor-chat-widget' ); ?>
											</p>
										</td>
									</tr>

									<tr>
										<th scope="row">
											<label for="wa-btn-type"><?php esc_html_e( 'Button Click Behavior', 'abhinavdev-visitor-chat-widget' ); ?></label>
										</th>
										<td>
											<select id="wa-btn-type" name="<?php echo esc_attr( ABHINAVDEV_C2C_OPTION_NAME ); ?>[button_type]">
												<option value="popup" <?php selected( $options['button_type'], 'popup' ); ?>><?php esc_html_e( 'Interactive Chat Popup (Recommended)', 'abhinavdev-visitor-chat-widget' ); ?></option>
												<option value="direct" <?php selected( $options['button_type'], 'direct' ); ?>><?php esc_html_e( 'Direct WhatsApp Link (Opens chat immediately)', 'abhinavdev-visitor-chat-widget' ); ?></option>
											</select>
											<p class="description"><?php esc_html_e( 'Choose whether clicking the button opens an on-screen WhatsApp chat box or redirects straight to WhatsApp.', 'abhinavdev-visitor-chat-widget' ); ?></p>
										</td>
									</tr>

									<tr>
										<th scope="row">
											<label for="wa-default-msg"><?php esc_html_e( 'Default Pre-filled Message', 'abhinavdev-visitor-chat-widget' ); ?></label>
										</th>
										<td>
											<textarea id="wa-default-msg" name="<?php echo esc_attr( ABHINAVDEV_C2C_OPTION_NAME ); ?>[default_message]" rows="3" class="large-text"><?php echo esc_textarea( $options['default_message'] ); ?></textarea>
											<p class="description">
												<?php esc_html_e( 'The message automatically loaded into the user\'s WhatsApp chat. Dynamic tags allowed:', 'abhinavdev-visitor-chat-widget' ); ?>
												<code>{page_title}</code>, <code>{page_url}</code>, <code>{site_title}</code>
											</p>
										</td>
									</tr>

									<tr>
										<th scope="row">
											<label for="wa-position"><?php esc_html_e( 'Button Position', 'abhinavdev-visitor-chat-widget' ); ?></label>
										</th>
										<td>
											<select id="wa-position" name="<?php echo esc_attr( ABHINAVDEV_C2C_OPTION_NAME ); ?>[button_position]">
												<option value="bottom_right" <?php selected( $options['button_position'], 'bottom_right' ); ?>><?php esc_html_e( 'Bottom Right', 'abhinavdev-visitor-chat-widget' ); ?></option>
												<option value="bottom_left" <?php selected( $options['button_position'], 'bottom_left' ); ?>><?php esc_html_e( 'Bottom Left', 'abhinavdev-visitor-chat-widget' ); ?></option>
												<option value="top_right" <?php selected( $options['button_position'], 'top_right' ); ?>><?php esc_html_e( 'Top Right', 'abhinavdev-visitor-chat-widget' ); ?></option>
												<option value="top_left" <?php selected( $options['button_position'], 'top_left' ); ?>><?php esc_html_e( 'Top Left', 'abhinavdev-visitor-chat-widget' ); ?></option>
											</select>
										</td>
									</tr>

									<tr>
										<th scope="row"><?php esc_html_e( 'Screen Edge Offsets', 'abhinavdev-visitor-chat-widget' ); ?></th>
										<td>
											<label for="wa-offset-bottom"><?php esc_html_e( 'Bottom offset (px):', 'abhinavdev-visitor-chat-widget' ); ?></label>
											<input type="number" id="wa-offset-bottom" name="<?php echo esc_attr( ABHINAVDEV_C2C_OPTION_NAME ); ?>[offset_bottom]" value="<?php echo esc_attr( $options['offset_bottom'] ); ?>" min="0" max="300" class="small-text">
											&nbsp;&nbsp;
											<label for="wa-offset-side"><?php esc_html_e( 'Side offset (px):', 'abhinavdev-visitor-chat-widget' ); ?></label>
											<input type="number" id="wa-offset-side" name="<?php echo esc_attr( ABHINAVDEV_C2C_OPTION_NAME ); ?>[offset_side]" value="<?php echo esc_attr( $options['offset_side'] ); ?>" min="0" max="300" class="small-text">
											<p class="description"><?php esc_html_e( 'Distance of the floating button from the edge of the viewport.', 'abhinavdev-visitor-chat-widget' ); ?></p>
										</td>
									</tr>

									<tr>
										<th scope="row"><?php esc_html_e( 'Open in New Tab', 'abhinavdev-visitor-chat-widget' ); ?></th>
										<td>
											<label>
												<input type="checkbox" name="<?php echo esc_attr( ABHINAVDEV_C2C_OPTION_NAME ); ?>[open_in_new_tab]" value="1" <?php checked( $options['open_in_new_tab'], 1 ); ?>>
												<?php esc_html_e( 'Open WhatsApp web / app link in a new browser tab', 'abhinavdev-visitor-chat-widget' ); ?>
											</label>
										</td>
									</tr>
								</table>
							</div>
						</div>

						<!-- TAB 2: DESIGN & APPEARANCE -->
						<div class="abhinavdev-wa-tab-content" id="tab-design">
							<div class="abhinavdev-card">
								<h3><?php esc_html_e( 'Chat Popup & Floating Button Design', 'abhinavdev-visitor-chat-widget' ); ?></h3>
								<p class="abhinavdev-card-sub"><?php esc_html_e( 'Pick a button style, brand colours and the text visitors see. Watch the preview update live.', 'abhinavdev-visitor-chat-widget' ); ?></p>

								<table class="form-table" role="presentation">
									<tr>
										<th scope="row"><?php esc_html_e( 'Floating Button Style', 'abhinavdev-visitor-chat-widget' ); ?></th>
										<td>
											<div class="abhinavdev-style-picker" role="radiogroup" aria-label="<?php esc_attr_e( 'Floating Button Style', 'abhinavdev-visitor-chat-widget' ); ?>">
												<?php foreach ( Abhinavdev_WhatsApp_Chat_Core::get_button_styles() as $slug => $style_label ) : ?>
													<label class="abhinavdev-style-card">
														<input type="radio" name="<?php echo esc_attr( ABHINAVDEV_C2C_OPTION_NAME ); ?>[button_style]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( $options['button_style'], $slug ); ?>>
														<span class="abhinavdev-style-swatch swatch-<?php echo esc_attr( $slug ); ?>">
															<span class="abhinavdev-swatch-btn"><?php echo Abhinavdev_WhatsApp_Chat_Frontend::whatsapp_svg( 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php if ( in_array( $slug, array( 'pill', 'bubble' ), true ) ) : ?><em><?php esc_html_e( 'Chat', 'abhinavdev-visitor-chat-widget' ); ?></em><?php endif; ?></span>
														</span>
														<span class="abhinavdev-style-name"><?php echo esc_html( $style_label ); ?></span>
													</label>
												<?php endforeach; ?>
											</div>
										</td>
									</tr>

									<tr>
										<th scope="row">
											<label for="wa-btn-size"><?php esc_html_e( 'Button Size', 'abhinavdev-visitor-chat-widget' ); ?></label>
										</th>
										<td>
											<select id="wa-btn-size" name="<?php echo esc_attr( ABHINAVDEV_C2C_OPTION_NAME ); ?>[button_size]">
												<?php foreach ( Abhinavdev_WhatsApp_Chat_Core::get_button_sizes() as $slug => $size_label ) : ?>
													<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $options['button_size'], $slug ); ?>><?php echo esc_html( $size_label ); ?></option>
												<?php endforeach; ?>
											</select>
											<p class="description"><?php esc_html_e( 'Buttons are automatically slightly smaller on phones.', 'abhinavdev-visitor-chat-widget' ); ?></p>
										</td>
									</tr>

									<tr id="wa-btn-label-row">
										<th scope="row">
											<label for="wa-btn-label"><?php esc_html_e( 'Button Label', 'abhinavdev-visitor-chat-widget' ); ?></label>
										</th>
										<td>
											<input type="text" id="wa-btn-label" name="<?php echo esc_attr( ABHINAVDEV_C2C_OPTION_NAME ); ?>[button_label]" value="<?php echo esc_attr( $options['button_label'] ); ?>" class="regular-text" maxlength="30">
											<p class="description"><?php esc_html_e( 'Text next to the icon. Used by the "Pill with Label" and "Speech Bubble" styles.', 'abhinavdev-visitor-chat-widget' ); ?></p>
										</td>
									</tr>

									<tr>
										<th scope="row">
											<label for="wa-agent-name"><?php esc_html_e( 'Agent / Support Name', 'abhinavdev-visitor-chat-widget' ); ?></label>
										</th>
										<td>
											<input type="text" id="wa-agent-name" name="<?php echo esc_attr( ABHINAVDEV_C2C_OPTION_NAME ); ?>[agent_name]" value="<?php echo esc_attr( $options['agent_name'] ); ?>" class="regular-text">
											<p class="description"><?php esc_html_e( 'Displayed in the header of the chat popup window.', 'abhinavdev-visitor-chat-widget' ); ?></p>
										</td>
									</tr>

									<tr>
										<th scope="row">
											<label for="wa-agent-status"><?php esc_html_e( 'Status / Subtitle', 'abhinavdev-visitor-chat-widget' ); ?></label>
										</th>
										<td>
											<input type="text" id="wa-agent-status" name="<?php echo esc_attr( ABHINAVDEV_C2C_OPTION_NAME ); ?>[agent_status]" value="<?php echo esc_attr( $options['agent_status'] ); ?>" class="regular-text">
											<p class="description"><?php esc_html_e( 'e.g. "Typically replies in minutes" or "Online now"', 'abhinavdev-visitor-chat-widget' ); ?></p>
										</td>
									</tr>

									<tr>
										<th scope="row">
											<label for="wa-avatar-url"><?php esc_html_e( 'Agent Avatar Photo', 'abhinavdev-visitor-chat-widget' ); ?></label>
										</th>
										<td>
											<div class="abhinavdev-avatar-uploader">
												<input type="text" id="wa-avatar-url" name="<?php echo esc_attr( ABHINAVDEV_C2C_OPTION_NAME ); ?>[agent_avatar_url]" value="<?php echo esc_attr( $options['agent_avatar_url'] ); ?>" class="regular-text">
												<button type="button" class="button button-secondary" id="wa-upload-avatar-btn"><?php esc_html_e( 'Upload / Select Image', 'abhinavdev-visitor-chat-widget' ); ?></button>
												<button type="button" class="button button-link-delete" id="wa-remove-avatar-btn" <?php echo empty( $options['agent_avatar_url'] ) ? 'style="display:none;"' : ''; ?>><?php esc_html_e( 'Remove', 'abhinavdev-visitor-chat-widget' ); ?></button>
											</div>
											<p class="description"><?php esc_html_e( 'Upload your agent or company logo photo. If empty, the default WhatsApp icon is shown.', 'abhinavdev-visitor-chat-widget' ); ?></p>
										</td>
									</tr>

									<tr>
										<th scope="row">
											<label for="wa-welcome-msg"><?php esc_html_e( 'Chat Bubble Greeting', 'abhinavdev-visitor-chat-widget' ); ?></label>
										</th>
										<td>
											<textarea id="wa-welcome-msg" name="<?php echo esc_attr( ABHINAVDEV_C2C_OPTION_NAME ); ?>[welcome_message]" rows="4" class="large-text"><?php echo esc_textarea( $options['welcome_message'] ); ?></textarea>
											<p class="description"><?php esc_html_e( 'Welcome message shown in the speech bubble inside the chat box.', 'abhinavdev-visitor-chat-widget' ); ?></p>
										</td>
									</tr>

									<tr>
										<th scope="row">
											<label for="wa-cta-btn"><?php esc_html_e( 'Start Chat Button Text', 'abhinavdev-visitor-chat-widget' ); ?></label>
										</th>
										<td>
											<input type="text" id="wa-cta-btn" name="<?php echo esc_attr( ABHINAVDEV_C2C_OPTION_NAME ); ?>[cta_btn_text]" value="<?php echo esc_attr( $options['cta_btn_text'] ); ?>" class="regular-text">
										</td>
									</tr>

									<tr>
										<th scope="row">
											<label for="wa-input-placeholder"><?php esc_html_e( 'Input Field Placeholder', 'abhinavdev-visitor-chat-widget' ); ?></label>
										</th>
										<td>
											<input type="text" id="wa-input-placeholder" name="<?php echo esc_attr( ABHINAVDEV_C2C_OPTION_NAME ); ?>[input_placeholder]" value="<?php echo esc_attr( $options['input_placeholder'] ); ?>" class="regular-text">
										</td>
									</tr>

									<tr>
										<th scope="row">
											<label for="wa-tooltip-text"><?php esc_html_e( 'Floating Button Tooltip', 'abhinavdev-visitor-chat-widget' ); ?></label>
										</th>
										<td>
											<input type="text" id="wa-tooltip-text" name="<?php echo esc_attr( ABHINAVDEV_C2C_OPTION_NAME ); ?>[tooltip_text]" value="<?php echo esc_attr( $options['tooltip_text'] ); ?>" class="regular-text">
											<label style="margin-left: 15px;">
												<input type="checkbox" name="<?php echo esc_attr( ABHINAVDEV_C2C_OPTION_NAME ); ?>[show_tooltip]" value="1" <?php checked( $options['show_tooltip'], 1 ); ?>>
												<?php esc_html_e( 'Show tooltip bubble beside floating button', 'abhinavdev-visitor-chat-widget' ); ?>
											</label>
										</td>
									</tr>

									<tr>
										<th scope="row"><?php esc_html_e( 'Animations & Badges', 'abhinavdev-visitor-chat-widget' ); ?></th>
										<td>
											<label style="margin-right: 25px;">
												<input type="checkbox" name="<?php echo esc_attr( ABHINAVDEV_C2C_OPTION_NAME ); ?>[pulse_animation]" value="1" <?php checked( $options['pulse_animation'], 1 ); ?>>
												<?php esc_html_e( 'Enable pulse / radar ripple animation', 'abhinavdev-visitor-chat-widget' ); ?>
											</label>
											<label>
												<input type="checkbox" id="wa-show-badge" name="<?php echo esc_attr( ABHINAVDEV_C2C_OPTION_NAME ); ?>[notification_badge]" value="1" <?php checked( $options['notification_badge'], 1 ); ?>>
												<?php esc_html_e( 'Show unread message badge count', 'abhinavdev-visitor-chat-widget' ); ?>
											</label>
											<label style="margin-left: 25px;" for="wa-badge-count">
												<?php esc_html_e( 'Badge number:', 'abhinavdev-visitor-chat-widget' ); ?>
												<input type="text" id="wa-badge-count" name="<?php echo esc_attr( ABHINAVDEV_C2C_OPTION_NAME ); ?>[notification_count]" value="<?php echo esc_attr( $options['notification_count'] ); ?>" class="small-text" maxlength="3">
											</label>
										</td>
									</tr>

									<tr>
										<th scope="row"><?php esc_html_e( 'Brand Theme Colors', 'abhinavdev-visitor-chat-widget' ); ?></th>
										<td>
											<div class="abhinavdev-color-row">
												<div class="abhinavdev-color-field">
													<label for="wa-theme-color"><?php esc_html_e( 'Primary Color', 'abhinavdev-visitor-chat-widget' ); ?></label><br>
													<input type="text" id="wa-theme-color" name="<?php echo esc_attr( ABHINAVDEV_C2C_OPTION_NAME ); ?>[theme_color]" value="<?php echo esc_attr( $options['theme_color'] ); ?>" class="abhinavdev-color-picker">
												</div>
												<div class="abhinavdev-color-field">
													<label for="wa-theme-dark"><?php esc_html_e( 'Header Dark Accent', 'abhinavdev-visitor-chat-widget' ); ?></label><br>
													<input type="text" id="wa-theme-dark" name="<?php echo esc_attr( ABHINAVDEV_C2C_OPTION_NAME ); ?>[theme_color_dark]" value="<?php echo esc_attr( $options['theme_color_dark'] ); ?>" class="abhinavdev-color-picker">
												</div>
												<div class="abhinavdev-color-field">
													<label for="wa-header-text"><?php esc_html_e( 'Header Text Color', 'abhinavdev-visitor-chat-widget' ); ?></label><br>
													<input type="text" id="wa-header-text" name="<?php echo esc_attr( ABHINAVDEV_C2C_OPTION_NAME ); ?>[header_text_color]" value="<?php echo esc_attr( $options['header_text_color'] ); ?>" class="abhinavdev-color-picker">
												</div>
											</div>
										</td>
									</tr>

								</table>
							</div>
						</div>

						<!-- TAB 3: TARGETING & RULES -->
						<div class="abhinavdev-wa-tab-content" id="tab-visibility">
							<div class="abhinavdev-card">
								<h3><?php esc_html_e( 'Device & Page Display Rules', 'abhinavdev-visitor-chat-widget' ); ?></h3>
								<p class="abhinavdev-card-sub"><?php esc_html_e( 'Control which visitors and which pages see the chat button.', 'abhinavdev-visitor-chat-widget' ); ?></p>

								<table class="form-table" role="presentation">
									<tr>
										<th scope="row">
											<label for="wa-device"><?php esc_html_e( 'Device Targeting', 'abhinavdev-visitor-chat-widget' ); ?></label>
										</th>
										<td>
											<select id="wa-device" name="<?php echo esc_attr( ABHINAVDEV_C2C_OPTION_NAME ); ?>[visibility_device]">
												<option value="all" <?php selected( $options['visibility_device'], 'all' ); ?>><?php esc_html_e( 'All Devices (Mobile, Tablet, Desktop)', 'abhinavdev-visitor-chat-widget' ); ?></option>
												<option value="mobile" <?php selected( $options['visibility_device'], 'mobile' ); ?>><?php esc_html_e( 'Mobile & Tablets Only', 'abhinavdev-visitor-chat-widget' ); ?></option>
												<option value="desktop" <?php selected( $options['visibility_device'], 'desktop' ); ?>><?php esc_html_e( 'Desktop Computers Only', 'abhinavdev-visitor-chat-widget' ); ?></option>
											</select>
										</td>
									</tr>

									<tr>
										<th scope="row">
											<label for="wa-pages"><?php esc_html_e( 'Page Visibility', 'abhinavdev-visitor-chat-widget' ); ?></label>
										</th>
										<td>
											<select id="wa-pages" name="<?php echo esc_attr( ABHINAVDEV_C2C_OPTION_NAME ); ?>[visibility_pages]">
												<option value="all" <?php selected( $options['visibility_pages'], 'all' ); ?>><?php esc_html_e( 'Entire Website (All Pages)', 'abhinavdev-visitor-chat-widget' ); ?></option>
												<option value="home_only" <?php selected( $options['visibility_pages'], 'home_only' ); ?>><?php esc_html_e( 'Front Page / Homepage Only', 'abhinavdev-visitor-chat-widget' ); ?></option>
												<option value="posts_only" <?php selected( $options['visibility_pages'], 'posts_only' ); ?>><?php esc_html_e( 'Blog Posts Only', 'abhinavdev-visitor-chat-widget' ); ?></option>
												<option value="pages_only" <?php selected( $options['visibility_pages'], 'pages_only' ); ?>><?php esc_html_e( 'Pages Only', 'abhinavdev-visitor-chat-widget' ); ?></option>
												<option value="woo_only" <?php selected( $options['visibility_pages'], 'woo_only' ); ?>><?php esc_html_e( 'WooCommerce Products & Shop Only', 'abhinavdev-visitor-chat-widget' ); ?></option>
												<option value="exclude" <?php selected( $options['visibility_pages'], 'exclude' ); ?>><?php esc_html_e( 'Everywhere except excluded IDs below', 'abhinavdev-visitor-chat-widget' ); ?></option>
											</select>
										</td>
									</tr>

									<tr>
										<th scope="row">
											<label for="wa-exclude-ids"><?php esc_html_e( 'Exclude Post / Page IDs', 'abhinavdev-visitor-chat-widget' ); ?></label>
										</th>
										<td>
											<input type="text" id="wa-exclude-ids" name="<?php echo esc_attr( ABHINAVDEV_C2C_OPTION_NAME ); ?>[exclude_ids]" value="<?php echo esc_attr( $options['exclude_ids'] ); ?>" class="regular-text" placeholder="e.g. 12, 45, 108">
											<p class="description"><?php esc_html_e( 'Comma-separated post or page IDs where the chat button must NEVER appear.', 'abhinavdev-visitor-chat-widget' ); ?></p>
										</td>
									</tr>

									<tr>
										<th scope="row">
											<label for="wa-auto-delay"><?php esc_html_e( 'Auto-Open Delay (Seconds)', 'abhinavdev-visitor-chat-widget' ); ?></label>
										</th>
										<td>
											<input type="number" id="wa-auto-delay" name="<?php echo esc_attr( ABHINAVDEV_C2C_OPTION_NAME ); ?>[auto_open_delay]" value="<?php echo esc_attr( $options['auto_open_delay'] ); ?>" min="0" max="120" class="small-text">
											<p class="description"><?php esc_html_e( 'Automatically expand the chat popup after X seconds. Set to 0 to disable auto-open.', 'abhinavdev-visitor-chat-widget' ); ?></p>
										</td>
									</tr>

									<tr>
										<th scope="row">
											<label for="wa-scroll-trigger"><?php esc_html_e( 'Scroll Trigger (%)', 'abhinavdev-visitor-chat-widget' ); ?></label>
										</th>
										<td>
											<input type="number" id="wa-scroll-trigger" name="<?php echo esc_attr( ABHINAVDEV_C2C_OPTION_NAME ); ?>[scroll_trigger]" value="<?php echo esc_attr( $options['scroll_trigger'] ); ?>" min="0" max="100" class="small-text">
											<p class="description"><?php esc_html_e( 'Only reveal the button once the user scrolls down X percent of the page. Set to 0 to show immediately.', 'abhinavdev-visitor-chat-widget' ); ?></p>
										</td>
									</tr>
								</table>
							</div>
						</div>

						<!-- TAB 4: BUSINESS HOURS -->
						<div class="abhinavdev-wa-tab-content" id="tab-hours">
							<div class="abhinavdev-card">
								<h3><?php esc_html_e( 'Operating Hours & Availability', 'abhinavdev-visitor-chat-widget' ); ?></h3>
								<p class="abhinavdev-card-sub"><?php esc_html_e( 'Show an offline notice, or hide the button, outside your working hours.', 'abhinavdev-visitor-chat-widget' ); ?></p>

								<table class="form-table" role="presentation">
									<tr>
										<th scope="row"><?php esc_html_e( 'Enable Business Hours', 'abhinavdev-visitor-chat-widget' ); ?></th>
										<td>
											<label class="abhinavdev-switch">
												<input type="checkbox" name="<?php echo esc_attr( ABHINAVDEV_C2C_OPTION_NAME ); ?>[enable_business_hours]" value="1" <?php checked( $options['enable_business_hours'], 1 ); ?>>
												<span class="slider round"></span>
											</label>
											<p class="description"><?php esc_html_e( 'Limit WhatsApp availability to your business working hours.', 'abhinavdev-visitor-chat-widget' ); ?></p>
										</td>
									</tr>

									<tr>
										<th scope="row">
											<label for="wa-timezone"><?php esc_html_e( 'Timezone', 'abhinavdev-visitor-chat-widget' ); ?></label>
										</th>
										<td>
											<select id="wa-timezone" name="<?php echo esc_attr( ABHINAVDEV_C2C_OPTION_NAME ); ?>[timezone]">
												<option value="site" <?php selected( $options['timezone'], 'site' ); ?>><?php esc_html_e( 'Use WordPress Site Timezone', 'abhinavdev-visitor-chat-widget' ); ?> (<?php echo esc_html( wp_timezone_string() ); ?>)</option>
												<?php
												$timezones = timezone_identifiers_list();
												foreach ( $timezones as $tz ) {
													echo '<option value="' . esc_attr( $tz ) . '" ' . selected( $options['timezone'], $tz, false ) . '>' . esc_html( $tz ) . '</option>';
												}
												?>
											</select>
										</td>
									</tr>

									<tr>
										<th scope="row"><?php esc_html_e( 'Offline Action', 'abhinavdev-visitor-chat-widget' ); ?></th>
										<td>
											<fieldset>
												<label>
													<input type="radio" name="<?php echo esc_attr( ABHINAVDEV_C2C_OPTION_NAME ); ?>[offline_behavior]" value="offline_message" <?php checked( $options['offline_behavior'], 'offline_message' ); ?>>
													<?php esc_html_e( 'Keep widget visible but display offline message', 'abhinavdev-visitor-chat-widget' ); ?>
												</label><br>
												<label>
													<input type="radio" name="<?php echo esc_attr( ABHINAVDEV_C2C_OPTION_NAME ); ?>[offline_behavior]" value="hide" <?php checked( $options['offline_behavior'], 'hide' ); ?>>
													<?php esc_html_e( 'Completely hide the WhatsApp button when offline', 'abhinavdev-visitor-chat-widget' ); ?>
												</label>
											</fieldset>
										</td>
									</tr>

									<tr>
										<th scope="row">
											<label for="wa-offline-msg"><?php esc_html_e( 'Offline Notice Message', 'abhinavdev-visitor-chat-widget' ); ?></label>
										</th>
										<td>
											<textarea id="wa-offline-msg" name="<?php echo esc_attr( ABHINAVDEV_C2C_OPTION_NAME ); ?>[offline_message]" rows="3" class="large-text"><?php echo esc_textarea( $options['offline_message'] ); ?></textarea>
										</td>
									</tr>

									<tr>
										<th scope="row"><?php esc_html_e( 'Weekly Schedule', 'abhinavdev-visitor-chat-widget' ); ?></th>
										<td>
											<table class="abhinavdev-schedule-table">
												<thead>
													<tr>
														<th><?php esc_html_e( 'Day', 'abhinavdev-visitor-chat-widget' ); ?></th>
														<th><?php esc_html_e( 'Status', 'abhinavdev-visitor-chat-widget' ); ?></th>
														<th><?php esc_html_e( 'Opens At', 'abhinavdev-visitor-chat-widget' ); ?></th>
														<th><?php esc_html_e( 'Closes At', 'abhinavdev-visitor-chat-widget' ); ?></th>
													</tr>
												</thead>
												<tbody>
													<?php
													$days = array(
														'monday'    => __( 'Monday', 'abhinavdev-visitor-chat-widget' ),
														'tuesday'   => __( 'Tuesday', 'abhinavdev-visitor-chat-widget' ),
														'wednesday' => __( 'Wednesday', 'abhinavdev-visitor-chat-widget' ),
														'thursday'  => __( 'Thursday', 'abhinavdev-visitor-chat-widget' ),
														'friday'    => __( 'Friday', 'abhinavdev-visitor-chat-widget' ),
														'saturday'  => __( 'Saturday', 'abhinavdev-visitor-chat-widget' ),
														'sunday'    => __( 'Sunday', 'abhinavdev-visitor-chat-widget' ),
													);

													foreach ( $days as $key => $label ) :
														$day_data = isset( $options['schedule'][ $key ] ) ? $options['schedule'][ $key ] : array( 'enabled' => 0, 'start' => '09:00', 'end' => '18:00' );
														?>
														<tr>
															<td><strong><?php echo esc_html( $label ); ?></strong></td>
															<td>
																<label>
																	<input type="checkbox" name="<?php echo esc_attr( ABHINAVDEV_C2C_OPTION_NAME ); ?>[schedule][<?php echo esc_attr( $key ); ?>][enabled]" value="1" <?php checked( ! empty( $day_data['enabled'] ), 1 ); ?>>
																	<?php esc_html_e( 'Open', 'abhinavdev-visitor-chat-widget' ); ?>
																</label>
															</td>
															<td>
																<input type="time" name="<?php echo esc_attr( ABHINAVDEV_C2C_OPTION_NAME ); ?>[schedule][<?php echo esc_attr( $key ); ?>][start]" value="<?php echo esc_attr( $day_data['start'] ); ?>">
															</td>
															<td>
																<input type="time" name="<?php echo esc_attr( ABHINAVDEV_C2C_OPTION_NAME ); ?>[schedule][<?php echo esc_attr( $key ); ?>][end]" value="<?php echo esc_attr( $day_data['end'] ); ?>">
															</td>
														</tr>
													<?php endforeach; ?>
												</tbody>
											</table>
										</td>
									</tr>
								</table>
							</div>
						</div>

						<!-- TAB 5: ANALYTICS & SHORTCODE -->
						<div class="abhinavdev-wa-tab-content" id="tab-analytics">
							<div class="abhinavdev-card">
								<h3><?php esc_html_e( 'Conversion & Analytics Tracking', 'abhinavdev-visitor-chat-widget' ); ?></h3>
								<p class="abhinavdev-card-sub"><?php esc_html_e( 'Send an event to your analytics tools each time a visitor starts a chat.', 'abhinavdev-visitor-chat-widget' ); ?></p>

								<table class="form-table" role="presentation">
									<tr>
										<th scope="row"><?php esc_html_e( 'Google Analytics 4 (GA4)', 'abhinavdev-visitor-chat-widget' ); ?></th>
										<td>
											<label>
												<input type="checkbox" name="<?php echo esc_attr( ABHINAVDEV_C2C_OPTION_NAME ); ?>[track_ga4]" value="1" <?php checked( $options['track_ga4'], 1 ); ?>>
												<?php esc_html_e( 'Trigger GA4 event (gtag.js): "whatsapp_chat_click"', 'abhinavdev-visitor-chat-widget' ); ?>
											</label>
											<p class="description"><?php esc_html_e( 'Automatically dispatches an event to your active Google tag whenever a visitor starts a chat.', 'abhinavdev-visitor-chat-widget' ); ?></p>
										</td>
									</tr>

									<tr>
										<th scope="row"><?php esc_html_e( 'Google Tag Manager (GTM)', 'abhinavdev-visitor-chat-widget' ); ?></th>
										<td>
											<label>
												<input type="checkbox" name="<?php echo esc_attr( ABHINAVDEV_C2C_OPTION_NAME ); ?>[track_gtm]" value="1" <?php checked( $options['track_gtm'], 1 ); ?>>
												<?php esc_html_e( 'Push event to window.dataLayer: { event: "whatsapp_chat_click" }', 'abhinavdev-visitor-chat-widget' ); ?>
											</label>
										</td>
									</tr>

									<tr>
										<th scope="row"><?php esc_html_e( 'Meta / Facebook Pixel', 'abhinavdev-visitor-chat-widget' ); ?></th>
										<td>
											<label>
												<input type="checkbox" name="<?php echo esc_attr( ABHINAVDEV_C2C_OPTION_NAME ); ?>[track_meta_pixel]" value="1" <?php checked( $options['track_meta_pixel'], 1 ); ?>>
												<?php esc_html_e( 'Track Facebook Pixel Lead/Contact event: fbq("trackCustom", "WhatsAppChatClick")', 'abhinavdev-visitor-chat-widget' ); ?>
											</label>
										</td>
									</tr>
								</table>

								<hr style="margin: 24px 0; border: none; border-top: 1px solid #E5E7EB;">

								<h3><?php esc_html_e( 'Shortcode Usage', 'abhinavdev-visitor-chat-widget' ); ?></h3>
								<p><?php esc_html_e( 'In addition to the floating button, you can embed inline WhatsApp chat buttons anywhere on your pages, posts, or page builders (Elementor, Divi, Gutenberg, etc.) using this shortcode:', 'abhinavdev-visitor-chat-widget' ); ?></p>

								<div class="abhinavdev-code-box">
									<code>[abhinavdev_whatsapp_chat]</code>
								</div>

								<p><strong><?php esc_html_e( 'Available Shortcode Attributes:', 'abhinavdev-visitor-chat-widget' ); ?></strong></p>
								<ul class="abhinavdev-shortcode-list">
									<li><code>text="Chat with us"</code> - <?php esc_html_e( 'Custom button label.', 'abhinavdev-visitor-chat-widget' ); ?></li>
									<li><code>phone="15551234567"</code> - <?php esc_html_e( 'Override the default phone number for this button.', 'abhinavdev-visitor-chat-widget' ); ?></li>
									<li><code>message="Hi, I need pricing info"</code> - <?php esc_html_e( 'Override the pre-filled message.', 'abhinavdev-visitor-chat-widget' ); ?></li>
									<li><code>type="button"</code> - <?php esc_html_e( 'Style as "button" or "link".', 'abhinavdev-visitor-chat-widget' ); ?></li>
									<li><code>class="my-custom-btn"</code> - <?php esc_html_e( 'Add extra CSS class.', 'abhinavdev-visitor-chat-widget' ); ?></li>
								</ul>

								<p><strong><?php esc_html_e( 'Example:', 'abhinavdev-visitor-chat-widget' ); ?></strong></p>
								<div class="abhinavdev-code-box">
									<code>[abhinavdev_whatsapp_chat text="Talk to Sales" phone="15551234567" message="Hi! I am inquiring about product {page_title}"]</code>
								</div>
							</div>
						</div>

						<div class="abhinavdev-savebar" id="abhinavdev-savebar">
							<span class="abhinavdev-savebar-status"><i></i><span id="abhinavdev-savebar-text"><?php esc_html_e( 'All changes saved', 'abhinavdev-visitor-chat-widget' ); ?></span></span>
							<button type="submit" name="submit" id="submit" class="button button-primary abhinavdev-save-btn"><?php esc_html_e( 'Save Settings', 'abhinavdev-visitor-chat-widget' ); ?></button>
						</div>
					</form>
				</div>

				<!-- Live Preview Column -->
				<div class="abhinavdev-wa-preview-col">
					<div class="abhinavdev-preview-sticky">
						<div class="abhinavdev-preview-card" id="abhinavdev-preview-card">
							<div class="abhinavdev-preview-header">
								<span class="dashicons dashicons-visibility"></span>
								<h4><?php esc_html_e( 'Live Widget Preview', 'abhinavdev-visitor-chat-widget' ); ?></h4>
								<button type="button" class="button-link abhinavdev-pv-expand" id="abhinavdev-pv-expand" aria-label="<?php esc_attr_e( 'Toggle large preview', 'abhinavdev-visitor-chat-widget' ); ?>" title="<?php esc_attr_e( 'Toggle large preview', 'abhinavdev-visitor-chat-widget' ); ?>">
									<span class="dashicons dashicons-editor-expand"></span>
								</button>
							</div>

							<div class="abhinavdev-pv-toolbar">
								<div class="abhinavdev-pv-segment" role="group" aria-label="<?php esc_attr_e( 'Preview device', 'abhinavdev-visitor-chat-widget' ); ?>">
									<button type="button" class="abhinavdev-pv-device-btn is-active" data-device="desktop"><span class="dashicons dashicons-desktop"></span><?php esc_html_e( 'Desktop', 'abhinavdev-visitor-chat-widget' ); ?></button>
									<button type="button" class="abhinavdev-pv-device-btn" data-device="mobile"><span class="dashicons dashicons-smartphone"></span><?php esc_html_e( 'Mobile', 'abhinavdev-visitor-chat-widget' ); ?></button>
								</div>
								<label class="abhinavdev-pv-toggle"><input type="checkbox" id="abhinavdev-pv-open"> <?php esc_html_e( 'Chat open', 'abhinavdev-visitor-chat-widget' ); ?></label>
								<label class="abhinavdev-pv-toggle"><input type="checkbox" id="abhinavdev-pv-offline"> <?php esc_html_e( 'Offline', 'abhinavdev-visitor-chat-widget' ); ?></label>
							</div>

							<div class="abhinavdev-pv-viewport" id="abhinavdev-pv-viewport">
								<div class="abhinavdev-pv-device is-desktop" id="abhinavdev-pv-device">
									<div class="abhinavdev-pv-scaler" id="abhinavdev-pv-scaler">
										<iframe id="abhinavdev-pv-frame" title="<?php esc_attr_e( 'Widget live preview', 'abhinavdev-visitor-chat-widget' ); ?>" tabindex="-1"></iframe>
									</div>
								</div>
							</div>
							<p class="description" style="margin: 10px 0 14px;">
								<?php esc_html_e( 'Uses the real widget code and updates as you edit. Click the button in the preview to open the chat.', 'abhinavdev-visitor-chat-widget' ); ?>
							</p>
						</div>
					</div>
				</div>
			</div>

			<p class="abhinavdev-wa-footer-note">
				<?php
				printf(
					/* translators: %s: author link */
					esc_html__( 'Made with care by %s', 'abhinavdev-visitor-chat-widget' ),
					'<a href="https://profiles.wordpress.org/abhinavdev/" target="_blank" rel="noopener noreferrer">Abhinav Saxena</a>'
				);
				?>
			</p>
		</div>
		<?php
	}
}

