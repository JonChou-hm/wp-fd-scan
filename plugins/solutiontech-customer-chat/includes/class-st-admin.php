<?php
/**
 * Admin Panel & Settings Management for Solutiontech Chat.
 *
 * @package Solutiontech_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Solutiontech_WhatsApp_Admin
 */
class Solutiontech_WhatsApp_Admin {

	/**
	 * Singleton instance.
	 *
	 * @var Solutiontech_WhatsApp_Admin|null
	 */
	private static $instance = null;

	/**
	 * Get singleton instance.
	 *
	 * @return Solutiontech_WhatsApp_Admin
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_filter( 'plugin_action_links_' . ST_WA_BASENAME, array( $this, 'add_plugin_action_links' ) );
	}

	/**
	 * Add Settings action link in the plugins table.
	 *
	 * @param array $links Array of plugin links.
	 * @return array Modified array of plugin links.
	 */
	public function add_plugin_action_links( $links ) {
		$settings_link = sprintf(
			'<a href="%s">%s</a>',
			esc_url( admin_url( 'admin.php?page=solutiontech-customer-chat' ) ),
			esc_html__( 'Ajustes', 'solutiontech-customer-chat' )
		);
		array_unshift( $links, $settings_link );
		return $links;
	}

	/**
	 * Add menu item in WP-Admin.
	 */
	public function add_admin_menu() {
		add_menu_page(
			__( 'Solutiontech Customer Chat', 'solutiontech-customer-chat' ),
			__( 'Customer Chat', 'solutiontech-customer-chat' ),
			'manage_options',
			'solutiontech-customer-chat',
			array( $this, 'render_admin_page' ),
			'dashicons-format-chat',
			85
		);
	}

	/**
	 * Register settings with WordPress Settings API.
	 */
	public function register_settings() {
		register_setting(
			'st_wa_settings_group',
			'st_wa_settings',
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
			)
		);
	}

	/**
	 * Sanitize and validate all incoming settings.
	 *
	 * @param array $input Raw user inputs.
	 * @return array Sanitized inputs.
	 */
	public function sanitize_settings( $input ) {
		$output = array();

		// General Tab.
		$output['enabled']         = ! empty( $input['enabled'] ) ? '1' : '0';
		$output['phone_number']    = ! empty( $input['phone_number'] ) ? Solutiontech_WhatsApp_Helpers::clean_phone( $input['phone_number'] ) : '';
		$output['agent_name']      = ! empty( $input['agent_name'] ) ? sanitize_text_field( $input['agent_name'] ) : '';
		$output['agent_role']      = ! empty( $input['agent_role'] ) ? sanitize_text_field( $input['agent_role'] ) : '';
		$output['default_message'] = ! empty( $input['default_message'] ) ? sanitize_textarea_field( $input['default_message'] ) : '';
		$output['multi_agent']     = ! empty( $input['multi_agent'] ) ? '1' : '0';

		// Multi-Agent list.
		$output['agents'] = array();
		if ( ! empty( $input['agents'] ) && is_array( $input['agents'] ) ) {
			foreach ( $input['agents'] as $agent ) {
				if ( ! empty( $agent['phone'] ) ) {
					$output['agents'][] = array(
						'name'   => sanitize_text_field( $agent['name'] ?? '' ),
						'role'   => sanitize_text_field( $agent['role'] ?? '' ),
						'phone'  => Solutiontech_WhatsApp_Helpers::clean_phone( $agent['phone'] ?? '' ),
						'avatar' => esc_url_raw( $agent['avatar'] ?? '' ),
					);
				}
			}
		}

		// Popup settings.
		$output['popup_enabled'] = ! empty( $input['popup_enabled'] ) ? '1' : '0';
		$output['popup_title']   = ! empty( $input['popup_title'] ) ? sanitize_text_field( $input['popup_title'] ) : '';
		$output['popup_intro']   = ! empty( $input['popup_intro'] ) ? sanitize_textarea_field( $input['popup_intro'] ) : '';
		$output['btn_cta_text']  = ! empty( $input['btn_cta_text'] ) ? sanitize_text_field( $input['btn_cta_text'] ) : '';

		// Design settings.
		$allowed_positions  = array( 'bottom-right', 'bottom-left' );
		$output['position'] = in_array( $input['position'] ?? '', $allowed_positions, true ) ? $input['position'] : 'bottom-right';

		$output['offset_x'] = isset( $input['offset_x'] ) ? absint( $input['offset_x'] ) : 20;
		$output['offset_y'] = isset( $input['offset_y'] ) ? absint( $input['offset_y'] ) : 20;

		$allowed_layouts       = array( 'icon_only', 'button_text' );
		$output['layout_type'] = in_array( $input['layout_type'] ?? '', $allowed_layouts, true ) ? $input['layout_type'] : 'button_text';

		$output['btn_text'] = ! empty( $input['btn_text'] ) ? sanitize_text_field( $input['btn_text'] ) : '';

		// Colors.
		$output['primary_color'] = sanitize_hex_color( $input['primary_color'] ?? '#25D366' );
		$output['header_color']  = sanitize_hex_color( $input['header_color'] ?? '#075E54' );

		// Animations.
		$allowed_animations   = array( 'pulse', 'bounce', 'none' );
		$output['animation'] = in_array( $input['animation'] ?? '', $allowed_animations, true ) ? $input['animation'] : 'pulse';

		// Visibility.
		$allowed_visibilities        = array( 'all', 'desktop', 'mobile' );
		$output['device_visibility'] = in_array( $input['device_visibility'] ?? '', $allowed_visibilities, true ) ? $input['device_visibility'] : 'all';

		$output['hide_on_pages'] = array();
		if ( ! empty( $input['hide_on_pages'] ) && is_array( $input['hide_on_pages'] ) ) {
			foreach ( $input['hide_on_pages'] as $page_type ) {
				$output['hide_on_pages'][] = sanitize_key( $page_type );
			}
		}

		// WooCommerce settings.
		$output['woo_enabled']        = ! empty( $input['woo_enabled'] ) ? '1' : '0';
		$output['woo_btn_position']   = sanitize_text_field( $input['woo_btn_position'] ?? 'woocommerce_after_add_to_cart_button' );
		$output['woo_btn_text']       = ! empty( $input['woo_btn_text'] ) ? sanitize_text_field( $input['woo_btn_text'] ) : '';
		$output['woo_message']        = ! empty( $input['woo_message'] ) ? sanitize_textarea_field( $input['woo_message'] ) : '';
		$output['woo_cart_enabled']   = ! empty( $input['woo_cart_enabled'] ) ? '1' : '0';
		$output['woo_cart_btn_text']  = ! empty( $input['woo_cart_btn_text'] ) ? sanitize_text_field( $input['woo_cart_btn_text'] ) : '';

		// Analytics.
		$output['track_ga4']   = ! empty( $input['track_ga4'] ) ? '1' : '0';
		$output['track_pixel'] = ! empty( $input['track_pixel'] ) ? '1' : '0';

		// Feature 1: Notification Badge.
		$output['badge_enabled'] = ! empty( $input['badge_enabled'] ) ? '1' : '0';
		$output['badge_delay']   = isset( $input['badge_delay'] ) ? absint( $input['badge_delay'] ) : 3;

		// Feature 2: Smart Triggers.
		$output['auto_open_delay'] = isset( $input['auto_open_delay'] ) ? absint( $input['auto_open_delay'] ) : 0;
		$output['scroll_trigger']  = ! empty( $input['scroll_trigger'] ) ? '1' : '0';
		$output['scroll_percent']  = isset( $input['scroll_percent'] ) ? min( 100, max( 10, absint( $input['scroll_percent'] ) ) ) : 50;
		$output['exit_intent']     = ! empty( $input['exit_intent'] ) ? '1' : '0';

		// Feature 3: Business Hours.
		$output['business_hours_enabled'] = ! empty( $input['business_hours_enabled'] ) ? '1' : '0';
		$output['business_days']          = array();
		if ( ! empty( $input['business_days'] ) && is_array( $input['business_days'] ) ) {
			foreach ( $input['business_days'] as $day ) {
				$output['business_days'][] = sanitize_key( $day );
			}
		}
		$output['business_start']      = ! empty( $input['business_start'] ) ? sanitize_text_field( $input['business_start'] ) : '09:00';
		$output['business_end']        = ! empty( $input['business_end'] ) ? sanitize_text_field( $input['business_end'] ) : '18:00';
		$allowed_offline               = array( 'offline_notice', 'hide_widget' );
		$output['offline_behavior']    = in_array( $input['offline_behavior'] ?? '', $allowed_offline, true ) ? $input['offline_behavior'] : 'offline_notice';
		$output['offline_status_text'] = ! empty( $input['offline_status_text'] ) ? sanitize_text_field( $input['offline_status_text'] ) : '';
		$output['offline_notice']      = ! empty( $input['offline_notice'] ) ? sanitize_textarea_field( $input['offline_notice'] ) : '';

		// Feature 4: Desktop QR Code.
		$output['qr_enabled'] = ! empty( $input['qr_enabled'] ) ? '1' : '0';

		// Feature 5: Privacy / GDPR.
		$output['gdpr_enabled'] = ! empty( $input['gdpr_enabled'] ) ? '1' : '0';
		$output['gdpr_text']    = ! empty( $input['gdpr_text'] ) ? sanitize_textarea_field( $input['gdpr_text'] ) : '';

		// Feature 6: Notification Sound.
		$output['sound_enabled'] = ! empty( $input['sound_enabled'] ) ? '1' : '0';

		return $output;
	}

	/**
	 * Enqueue admin CSS and JS.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 */
	public function enqueue_admin_assets( $hook_suffix ) {
		if ( 'toplevel_page_solutiontech-customer-chat' !== $hook_suffix ) {
			return;
		}

		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_media();

		wp_enqueue_style(
			'st-wa-admin-css',
			ST_WA_URL . 'assets/css/st-admin.css',
			array( 'wp-color-picker' ),
			ST_WA_VERSION
		);

		wp_enqueue_script(
			'st-wa-admin-js',
			ST_WA_URL . 'assets/js/st-admin.js',
			array( 'jquery', 'wp-color-picker' ),
			ST_WA_VERSION,
			true
		);

		wp_localize_script(
			'st-wa-admin-js',
			'stWaAdmin',
			array(
				'strings' => array(
					'confirmDelete' => __( '¿Estás seguro de que deseas eliminar este asesor?', 'solutiontech-customer-chat' ),
					'chooseAvatar'  => __( 'Seleccionar Avatar del Asesor', 'solutiontech-customer-chat' ),
					'useImage'      => __( 'Usar esta imagen', 'solutiontech-customer-chat' ),
				),
			)
		);
	}

	/**
	 * Render settings page.
	 */
	public function render_admin_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'No tienes permisos suficientes para acceder a esta página.', 'solutiontech-customer-chat' ) );
		}

		$settings = Solutiontech_WhatsApp_Helpers::get_settings();
		?>
		<div class="wrap st-wa-admin-wrap">
			<div class="st-wa-header">
				<div class="st-wa-header-brand">
					<span class="st-wa-logo-icon"><?php echo Solutiontech_WhatsApp_Helpers::get_whatsapp_icon_svg(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					<div class="st-wa-header-text">
						<h1><?php esc_html_e( 'Solutiontech Customer Chat', 'solutiontech-customer-chat' ); ?></h1>
						<p><?php esc_html_e( 'Configuración completa de chat inteligente, asesores de venta, horarios y conversión.', 'solutiontech-customer-chat' ); ?></p>
					</div>
				</div>
				<div class="st-wa-header-badge">
					<span>v<?php echo esc_html( ST_WA_VERSION ); ?></span>
				</div>
			</div>

			<div class="st-wa-dashboard">

				<!-- 1. BARRA LATERAL VERTICAL DE NAVEGACIÓN (CERO SCROLL HORIZONTAL) -->
				<aside class="st-wa-nav-sidebar">
					<ul class="st-wa-nav-list">
						<li>
							<button type="button" class="st-wa-nav-item active" data-tab="general">
								<span class="st-wa-nav-icon">⚙️</span>
								<span class="st-wa-nav-text"><?php esc_html_e( 'General y Asesor', 'solutiontech-customer-chat' ); ?></span>
							</button>
						</li>
						<li>
							<button type="button" class="st-wa-nav-item" data-tab="multi-agent">
								<span class="st-wa-nav-icon">👥</span>
								<span class="st-wa-nav-text"><?php esc_html_e( 'Equipo y Asesores', 'solutiontech-customer-chat' ); ?></span>
							</button>
						</li>
						<li>
							<button type="button" class="st-wa-nav-item" data-tab="design">
								<span class="st-wa-nav-icon">🎨</span>
								<span class="st-wa-nav-text"><?php esc_html_e( 'Diseño y Botón', 'solutiontech-customer-chat' ); ?></span>
							</button>
						</li>
						<li>
							<button type="button" class="st-wa-nav-item" data-tab="woocommerce">
								<span class="st-wa-nav-icon">🛒</span>
								<span class="st-wa-nav-text"><?php esc_html_e( 'Ventas WooCommerce', 'solutiontech-customer-chat' ); ?></span>
							</button>
						</li>
						<li>
							<button type="button" class="st-wa-nav-item" data-tab="triggers">
								<span class="st-wa-nav-icon">⚡</span>
								<span class="st-wa-nav-text"><?php esc_html_e( 'Disparadores y Avisos', 'solutiontech-customer-chat' ); ?></span>
							</button>
						</li>
						<li>
							<button type="button" class="st-wa-nav-item" data-tab="horarios">
								<span class="st-wa-nav-icon">🕒</span>
								<span class="st-wa-nav-text"><?php esc_html_e( 'Horarios de Atención', 'solutiontech-customer-chat' ); ?></span>
							</button>
						</li>
						<li>
							<button type="button" class="st-wa-nav-item" data-tab="privacy">
								<span class="st-wa-nav-icon">🔒</span>
								<span class="st-wa-nav-text"><?php esc_html_e( 'Privacidad y RGPD', 'solutiontech-customer-chat' ); ?></span>
							</button>
						</li>
						<li>
							<button type="button" class="st-wa-nav-item" data-tab="analytics">
								<span class="st-wa-nav-icon">📊</span>
								<span class="st-wa-nav-text"><?php esc_html_e( 'Analítica y Métricas', 'solutiontech-customer-chat' ); ?></span>
							</button>
						</li>
						<li>
							<button type="button" class="st-wa-nav-item" data-tab="shortcodes">
								<span class="st-wa-nav-icon">📖</span>
								<span class="st-wa-nav-text"><?php esc_html_e( 'Códigos Cortos', 'solutiontech-customer-chat' ); ?></span>
							</button>
						</li>
					</ul>
				</aside>

				<!-- 2. ÁREA CENTRAL DE CONTENIDO DE AJUSTES -->
				<main class="st-wa-content-area">
					<form method="post" action="options.php" class="st-wa-form">
						<?php settings_fields( 'st_wa_settings_group' ); ?>

						<!-- TAB: GENERAL -->
						<div class="st-wa-tab-content active" id="tab-general">
							<h2><?php esc_html_e( 'Configuración General y Asesor Principal', 'solutiontech-customer-chat' ); ?></h2>

							<div class="st-wa-field-row">
								<label class="st-wa-label" for="st_wa_enabled"><?php esc_html_e( 'Activar Widget de Chat', 'solutiontech-customer-chat' ); ?></label>
								<div class="st-wa-field">
									<label class="st-wa-switch">
										<input type="checkbox" id="st_wa_enabled" name="st_wa_settings[enabled]" value="1" <?php checked( '1', $settings['enabled'] ); ?>>
										<span class="st-wa-slider"></span>
									</label>
									<span class="description"><?php esc_html_e( 'Muestra el botón flotante de WhatsApp en tu sitio web.', 'solutiontech-customer-chat' ); ?></span>
								</div>
							</div>

							<div class="st-wa-field-row">
								<label class="st-wa-label" for="st_wa_phone"><?php esc_html_e( 'Número Telefónico de WhatsApp', 'solutiontech-customer-chat' ); ?></label>
								<div class="st-wa-field">
									<input type="text" id="st_wa_phone" name="st_wa_settings[phone_number]" value="<?php echo esc_attr( $settings['phone_number'] ); ?>" class="regular-text" placeholder="Ej. 56912345678">
									<p class="description"><?php esc_html_e( 'Ingresa el código internacional del país sin el signo más (+), sin espacios ni guiones. Ej. para Chile: 569..., para España: 346..., para México: 521...', 'solutiontech-customer-chat' ); ?></p>
								</div>
							</div>

							<div class="st-wa-field-row">
								<label class="st-wa-label" for="st_wa_agent_name"><?php esc_html_e( 'Nombre del Asesor o Negocio', 'solutiontech-customer-chat' ); ?></label>
								<div class="st-wa-field">
									<input type="text" id="st_wa_agent_name" name="st_wa_settings[agent_name]" value="<?php echo esc_attr( $settings['agent_name'] ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'Equipo de Soporte', 'solutiontech-customer-chat' ); ?>">
								</div>
							</div>

							<div class="st-wa-field-row">
								<label class="st-wa-label" for="st_wa_agent_role"><?php esc_html_e( 'Subtítulo / Mensaje de Estado', 'solutiontech-customer-chat' ); ?></label>
								<div class="st-wa-field">
									<input type="text" id="st_wa_agent_role" name="st_wa_settings[agent_role]" value="<?php echo esc_attr( $settings['agent_role'] ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'Suele responder en pocos minutos', 'solutiontech-customer-chat' ); ?>">
								</div>
							</div>

							<div class="st-wa-field-row">
								<label class="st-wa-label" for="st_wa_default_msg"><?php esc_html_e( 'Mensaje Predeterminado', 'solutiontech-customer-chat' ); ?></label>
								<div class="st-wa-field">
									<textarea id="st_wa_default_msg" name="st_wa_settings[default_message]" rows="3" class="large-text"><?php echo esc_textarea( $settings['default_message'] ); ?></textarea>
									<p class="description"><?php esc_html_e( 'Variables dinámicas disponibles: {page_title}, {page_url}, {site_name}.', 'solutiontech-customer-chat' ); ?></p>
								</div>
							</div>

							<hr class="st-wa-divider">
							<h3><?php esc_html_e( 'Ventana Emergente de Chat (Popup)', 'solutiontech-customer-chat' ); ?></h3>

							<div class="st-wa-field-row">
								<label class="st-wa-label" for="st_wa_popup_enabled"><?php esc_html_e( 'Activar Ventana de Chat', 'solutiontech-customer-chat' ); ?></label>
								<div class="st-wa-field">
									<label class="st-wa-switch">
										<input type="checkbox" id="st_wa_popup_enabled" name="st_wa_settings[popup_enabled]" value="1" <?php checked( '1', $settings['popup_enabled'] ); ?>>
										<span class="st-wa-slider"></span>
									</label>
									<span class="description"><?php esc_html_e( 'Al hacer clic, abre una ventana interactiva de chat antes de redirigir a WhatsApp.', 'solutiontech-customer-chat' ); ?></span>
								</div>
							</div>

							<div class="st-wa-field-row">
								<label class="st-wa-label" for="st_wa_popup_title"><?php esc_html_e( 'Título en Cabecera del Popup', 'solutiontech-customer-chat' ); ?></label>
								<div class="st-wa-field">
									<input type="text" id="st_wa_popup_title" name="st_wa_settings[popup_title]" value="<?php echo esc_attr( $settings['popup_title'] ); ?>" class="regular-text">
								</div>
							</div>

							<div class="st-wa-field-row">
								<label class="st-wa-label" for="st_wa_popup_intro"><?php esc_html_e( 'Mensaje de Bienvenida', 'solutiontech-customer-chat' ); ?></label>
								<div class="st-wa-field">
									<textarea id="st_wa_popup_intro" name="st_wa_settings[popup_intro]" rows="2" class="large-text"><?php echo esc_textarea( $settings['popup_intro'] ); ?></textarea>
								</div>
							</div>

							<div class="st-wa-field-row">
								<label class="st-wa-label" for="st_wa_btn_cta"><?php esc_html_e( 'Texto del Botón de Contacto', 'solutiontech-customer-chat' ); ?></label>
								<div class="st-wa-field">
									<input type="text" id="st_wa_btn_cta" name="st_wa_settings[btn_cta_text]" value="<?php echo esc_attr( $settings['btn_cta_text'] ); ?>" class="regular-text">
								</div>
							</div>
						</div>

						<!-- TAB: MULTI AGENT -->
						<div class="st-wa-tab-content" id="tab-multi-agent">
							<h2><?php esc_html_e( 'Soporte de Equipo y Multi-Asesores', 'solutiontech-customer-chat' ); ?></h2>
							<p><?php esc_html_e( 'Permite a tus visitantes elegir entre diferentes departamentos o ejecutivos (Ventas, Soporte, Facturación, etc.).', 'solutiontech-customer-chat' ); ?></p>

							<div class="st-wa-field-row">
								<label class="st-wa-label" for="st_wa_multi_agent"><?php esc_html_e( 'Activar Modo Multi-Asesores', 'solutiontech-customer-chat' ); ?></label>
								<div class="st-wa-field">
									<label class="st-wa-switch">
										<input type="checkbox" id="st_wa_multi_agent" name="st_wa_settings[multi_agent]" value="1" <?php checked( '1', $settings['multi_agent'] ); ?>>
										<span class="st-wa-slider"></span>
									</label>
									<span class="description"><?php esc_html_e( 'Muestra el listado de tus asesores en la ventana emergente.', 'solutiontech-customer-chat' ); ?></span>
								</div>
							</div>

							<div id="st-wa-agents-container" class="st-wa-agents-list">
								<?php
								$agents = ! empty( $settings['agents'] ) ? $settings['agents'] : array();
								if ( empty( $agents ) ) {
									$agents = array(
										array(
											'name'   => 'Equipo de Ventas',
											'role'   => 'Consultas y Cotizaciones',
											'phone'  => '',
											'avatar' => '',
										),
									);
								}

								foreach ( $agents as $idx => $agent ) :
									?>
									<div class="st-wa-agent-card" data-index="<?php echo esc_attr( $idx ); ?>">
										<div class="st-wa-agent-row">
											<div class="st-wa-agent-col">
												<label><?php esc_html_e( 'Nombre del Asesor o Depto.', 'solutiontech-customer-chat' ); ?></label>
												<input type="text" name="st_wa_settings[agents][<?php echo esc_attr( $idx ); ?>][name]" value="<?php echo esc_attr( $agent['name'] ?? '' ); ?>" placeholder="<?php esc_attr_e( 'Ej. Ventas y Cotizaciones', 'solutiontech-customer-chat' ); ?>">
											</div>
											<div class="st-wa-agent-col">
												<label><?php esc_html_e( 'Rol o Subtítulo', 'solutiontech-customer-chat' ); ?></label>
												<input type="text" name="st_wa_settings[agents][<?php echo esc_attr( $idx ); ?>][role]" value="<?php echo esc_attr( $agent['role'] ?? '' ); ?>" placeholder="<?php esc_attr_e( 'Ej. En línea ahora', 'solutiontech-customer-chat' ); ?>">
											</div>
											<div class="st-wa-agent-col">
												<label><?php esc_html_e( 'Número WhatsApp (Intl.)', 'solutiontech-customer-chat' ); ?></label>
												<input type="text" name="st_wa_settings[agents][<?php echo esc_attr( $idx ); ?>][phone]" value="<?php echo esc_attr( $agent['phone'] ?? '' ); ?>" placeholder="<?php esc_attr_e( 'Ej. 56912345678', 'solutiontech-customer-chat' ); ?>">
											</div>
											<div class="st-wa-agent-col st-wa-avatar-col">
												<label><?php esc_html_e( 'Avatar / Foto (opcional)', 'solutiontech-customer-chat' ); ?></label>
												<div class="st-wa-avatar-input-wrap">
													<input type="text" class="st-wa-avatar-url" name="st_wa_settings[agents][<?php echo esc_attr( $idx ); ?>][avatar]" value="<?php echo esc_url( $agent['avatar'] ?? '' ); ?>" placeholder="<?php esc_attr_e( 'URL de la imagen', 'solutiontech-customer-chat' ); ?>">
													<button type="button" class="button st-wa-upload-avatar-btn"><?php esc_html_e( 'Subir', 'solutiontech-customer-chat' ); ?></button>
												</div>
											</div>
											<div class="st-wa-agent-col-action">
												<button type="button" class="button button-link-delete st-wa-remove-agent-btn" title="<?php esc_attr_e( 'Eliminar asesor', 'solutiontech-customer-chat' ); ?>">&times;</button>
											</div>
										</div>
									</div>
								<?php endforeach; ?>
							</div>

							<div class="st-wa-add-agent-wrap">
								<button type="button" id="st-wa-add-agent-btn" class="button button-secondary">
									+ <?php esc_html_e( 'Añadir Otro Asesor', 'solutiontech-customer-chat' ); ?>
								</button>
							</div>
						</div>

						<!-- TAB: DESIGN & DISPLAY -->
						<div class="st-wa-tab-content" id="tab-design">
							<h2><?php esc_html_e( 'Diseño y Apariencia del Botón Flotante', 'solutiontech-customer-chat' ); ?></h2>

							<div class="st-wa-field-row">
								<label class="st-wa-label"><?php esc_html_e( 'Posición en Pantalla', 'solutiontech-customer-chat' ); ?></label>
								<div class="st-wa-field">
									<label class="st-wa-radio">
										<input type="radio" name="st_wa_settings[position]" value="bottom-right" <?php checked( 'bottom-right', $settings['position'] ); ?>>
										<?php esc_html_e( 'Inferior Derecha', 'solutiontech-customer-chat' ); ?>
									</label>
									&nbsp;&nbsp;&nbsp;&nbsp;
									<label class="st-wa-radio">
										<input type="radio" name="st_wa_settings[position]" value="bottom-left" <?php checked( 'bottom-left', $settings['position'] ); ?>>
										<?php esc_html_e( 'Inferior Izquierda', 'solutiontech-customer-chat' ); ?>
									</label>
								</div>
							</div>

							<div class="st-wa-field-row">
								<label class="st-wa-label" for="st_wa_offset_x"><?php esc_html_e( 'Márgenes de Separación (px)', 'solutiontech-customer-chat' ); ?></label>
								<div class="st-wa-field">
									<span>X (Lateral): </span><input type="number" id="st_wa_offset_x" name="st_wa_settings[offset_x]" value="<?php echo esc_attr( $settings['offset_x'] ); ?>" class="small-text" min="0" max="200"> px
									&nbsp;&nbsp;&nbsp;&nbsp;
									<span>Y (Inferior): </span><input type="number" id="st_wa_offset_y" name="st_wa_settings[offset_y]" value="<?php echo esc_attr( $settings['offset_y'] ); ?>" class="small-text" min="0" max="200"> px
								</div>
							</div>

							<div class="st-wa-field-row">
								<label class="st-wa-label"><?php esc_html_e( 'Estilo Visual del Botón', 'solutiontech-customer-chat' ); ?></label>
								<div class="st-wa-field">
									<label class="st-wa-radio">
										<input type="radio" name="st_wa_settings[layout_type]" value="button_text" <?php checked( 'button_text', $settings['layout_type'] ); ?>>
										<?php esc_html_e( 'Pastilla con Ícono + Texto', 'solutiontech-customer-chat' ); ?>
									</label>
									&nbsp;&nbsp;&nbsp;&nbsp;
									<label class="st-wa-radio">
										<input type="radio" name="st_wa_settings[layout_type]" value="icon_only" <?php checked( 'icon_only', $settings['layout_type'] ); ?>>
										<?php esc_html_e( 'Solo Ícono Circular', 'solutiontech-customer-chat' ); ?>
									</label>
								</div>
							</div>

							<div class="st-wa-field-row">
								<label class="st-wa-label" for="st_wa_btn_text"><?php esc_html_e( 'Texto del Botón', 'solutiontech-customer-chat' ); ?></label>
								<div class="st-wa-field">
									<input type="text" id="st_wa_btn_text" name="st_wa_settings[btn_text]" value="<?php echo esc_attr( $settings['btn_text'] ); ?>" class="regular-text" placeholder="<?php esc_attr_e( '¿Necesitas ayuda?', 'solutiontech-customer-chat' ); ?>">
								</div>
							</div>

							<div class="st-wa-field-row">
								<label class="st-wa-label" for="st_wa_primary_color"><?php esc_html_e( 'Color Principal del Botón', 'solutiontech-customer-chat' ); ?></label>
								<div class="st-wa-field">
									<input type="text" id="st_wa_primary_color" name="st_wa_settings[primary_color]" value="<?php echo esc_attr( $settings['primary_color'] ); ?>" class="st-color-picker">
								</div>
							</div>

							<div class="st-wa-field-row">
								<label class="st-wa-label" for="st_wa_header_color"><?php esc_html_e( 'Color de Cabecera del Popup', 'solutiontech-customer-chat' ); ?></label>
								<div class="st-wa-field">
									<input type="text" id="st_wa_header_color" name="st_wa_settings[header_color]" value="<?php echo esc_attr( $settings['header_color'] ); ?>" class="st-color-picker">
								</div>
							</div>

							<div class="st-wa-field-row">
								<label class="st-wa-label" for="st_wa_animation"><?php esc_html_e( 'Animación de Entrada', 'solutiontech-customer-chat' ); ?></label>
								<div class="st-wa-field">
									<select id="st_wa_animation" name="st_wa_settings[animation]">
										<option value="pulse" <?php selected( 'pulse', $settings['animation'] ); ?>><?php esc_html_e( 'Pulso Suave (Recomendado)', 'solutiontech-customer-chat' ); ?></option>
										<option value="bounce" <?php selected( 'bounce', $settings['animation'] ); ?>><?php esc_html_e( 'Rebote Llamativo', 'solutiontech-customer-chat' ); ?></option>
										<option value="none" <?php selected( 'none', $settings['animation'] ); ?>><?php esc_html_e( 'Estático (Sin animación)', 'solutiontech-customer-chat' ); ?></option>
									</select>
								</div>
							</div>

							<div class="st-wa-field-row">
								<label class="st-wa-label"><?php esc_html_e( 'Visibilidad por Dispositivo', 'solutiontech-customer-chat' ); ?></label>
								<div class="st-wa-field">
									<label class="st-wa-radio">
										<input type="radio" name="st_wa_settings[device_visibility]" value="all" <?php checked( 'all', $settings['device_visibility'] ); ?>>
										<?php esc_html_e( 'Todos los dispositivos', 'solutiontech-customer-chat' ); ?>
									</label>
									&nbsp;&nbsp;
									<label class="st-wa-radio">
										<input type="radio" name="st_wa_settings[device_visibility]" value="desktop" <?php checked( 'desktop', $settings['device_visibility'] ); ?>>
										<?php esc_html_e( 'Solo computadoras de escritorio', 'solutiontech-customer-chat' ); ?>
									</label>
									&nbsp;&nbsp;
									<label class="st-wa-radio">
										<input type="radio" name="st_wa_settings[device_visibility]" value="mobile" <?php checked( 'mobile', $settings['device_visibility'] ); ?>>
										<?php esc_html_e( 'Solo teléfonos móviles', 'solutiontech-customer-chat' ); ?>
									</label>
								</div>
							</div>
						</div>

						<!-- TAB: WOOCOMMERCE -->
						<div class="st-wa-tab-content" id="tab-woocommerce">
							<h2><?php esc_html_e( 'Integración con Tienda WooCommerce', 'solutiontech-customer-chat' ); ?></h2>
							<?php if ( ! class_exists( 'WooCommerce' ) ) : ?>
								<div class="notice notice-warning inline">
									<p><?php esc_html_e( 'WooCommerce no está activo en este sitio. Estas funciones se activarán automáticamente una vez instales y actives WooCommerce.', 'solutiontech-customer-chat' ); ?></p>
								</div>
							<?php endif; ?>

							<div class="st-wa-field-row">
								<label class="st-wa-label" for="st_wa_woo_enabled"><?php esc_html_e( 'Botón en Páginas de Producto', 'solutiontech-customer-chat' ); ?></label>
								<div class="st-wa-field">
									<label class="st-wa-switch">
										<input type="checkbox" id="st_wa_woo_enabled" name="st_wa_settings[woo_enabled]" value="1" <?php checked( '1', $settings['woo_enabled'] ); ?>>
										<span class="st-wa-slider"></span>
									</label>
									<span class="description"><?php esc_html_e( 'Añade el botón de compra o consulta directa por WhatsApp en las fichas de producto.', 'solutiontech-customer-chat' ); ?></span>
								</div>
							</div>

							<div class="st-wa-field-row">
								<label class="st-wa-label" for="st_wa_woo_pos"><?php esc_html_e( 'Ubicación del Botón', 'solutiontech-customer-chat' ); ?></label>
								<div class="st-wa-field">
									<select id="st_wa_woo_pos" name="st_wa_settings[woo_btn_position]">
										<option value="woocommerce_after_add_to_cart_button" <?php selected( 'woocommerce_after_add_to_cart_button', $settings['woo_btn_position'] ); ?>><?php esc_html_e( 'Junto / Debajo del botón Añadir al Carrito', 'solutiontech-customer-chat' ); ?></option>
										<option value="woocommerce_before_add_to_cart_button" <?php selected( 'woocommerce_before_add_to_cart_button', $settings['woo_btn_position'] ); ?>><?php esc_html_e( 'Encima del botón Añadir al Carrito', 'solutiontech-customer-chat' ); ?></option>
										<option value="woocommerce_single_product_summary" <?php selected( 'woocommerce_single_product_summary', $settings['woo_btn_position'] ); ?>><?php esc_html_e( 'Al final del resumen del producto', 'solutiontech-customer-chat' ); ?></option>
									</select>
								</div>
							</div>

							<div class="st-wa-field-row">
								<label class="st-wa-label" for="st_wa_woo_btn_text"><?php esc_html_e( 'Texto del Botón de Producto', 'solutiontech-customer-chat' ); ?></label>
								<div class="st-wa-field">
									<input type="text" id="st_wa_woo_btn_text" name="st_wa_settings[woo_btn_text]" value="<?php echo esc_attr( $settings['woo_btn_text'] ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'Pedir por WhatsApp', 'solutiontech-customer-chat' ); ?>">
								</div>
							</div>

							<div class="st-wa-field-row">
								<label class="st-wa-label" for="st_wa_woo_msg"><?php esc_html_e( 'Mensaje Pre-llenado de Compra', 'solutiontech-customer-chat' ); ?></label>
								<div class="st-wa-field">
									<textarea id="st_wa_woo_msg" name="st_wa_settings[woo_message]" rows="3" class="large-text"><?php echo esc_textarea( $settings['woo_message'] ); ?></textarea>
									<p class="description"><?php esc_html_e( 'Variables dinámicas: {product_name}, {product_sku}, {product_price}, {product_url}, {site_name}.', 'solutiontech-customer-chat' ); ?></p>
								</div>
							</div>

							<div class="st-wa-field-row">
								<label class="st-wa-label" for="st_wa_woo_cart"><?php esc_html_e( 'Botón en la Página del Carrito', 'solutiontech-customer-chat' ); ?></label>
								<div class="st-wa-field">
									<label class="st-wa-switch">
										<input type="checkbox" id="st_wa_woo_cart" name="st_wa_settings[woo_cart_enabled]" value="1" <?php checked( '1', $settings['woo_cart_enabled'] ); ?>>
										<span class="st-wa-slider"></span>
									</label>
									<span class="description"><?php esc_html_e( 'Permite al cliente enviar el detalle de los productos en su carrito para pedir asistencia o concretar la venta.', 'solutiontech-customer-chat' ); ?></span>
								</div>
							</div>
						</div>

						<!-- TAB: TRIGGERS & BADGE -->
						<div class="st-wa-tab-content" id="tab-triggers">
							<h2><?php esc_html_e( 'Disparadores Inteligentes y Notificaciones', 'solutiontech-customer-chat' ); ?></h2>
							<p><?php esc_html_e( 'Configura llamadas de atención automáticas basadas en el comportamiento del visitante para maximizar tu tasa de contacto.', 'solutiontech-customer-chat' ); ?></p>

							<div class="st-wa-field-row">
								<label class="st-wa-label" for="st_wa_badge_enabled"><?php esc_html_e( 'Globito con Contador ("1")', 'solutiontech-customer-chat' ); ?></label>
								<div class="st-wa-field">
									<label class="st-wa-switch">
										<input type="checkbox" id="st_wa_badge_enabled" name="st_wa_settings[badge_enabled]" value="1" <?php checked( '1', $settings['badge_enabled'] ); ?>>
										<span class="st-wa-slider"></span>
									</label>
									<span class="description"><?php esc_html_e( 'Muestra un círculo rojo animado de mensaje no leído sobre el botón de WhatsApp.', 'solutiontech-customer-chat' ); ?></span>
								</div>
							</div>

							<div class="st-wa-field-row">
								<label class="st-wa-label" for="st_wa_badge_delay"><?php esc_html_e( 'Retardo de Aparición del Globito', 'solutiontech-customer-chat' ); ?></label>
								<div class="st-wa-field">
									<input type="number" id="st_wa_badge_delay" name="st_wa_settings[badge_delay]" value="<?php echo esc_attr( $settings['badge_delay'] ); ?>" class="small-text" min="1" max="60"> <?php esc_html_e( 'segundos tras cargar la página', 'solutiontech-customer-chat' ); ?>
								</div>
							</div>

							<div class="st-wa-field-row">
								<label class="st-wa-label" for="st_wa_sound_enabled"><?php esc_html_e( 'Sonido de Notificación ("Pop")', 'solutiontech-customer-chat' ); ?></label>
								<div class="st-wa-field">
									<label class="st-wa-switch">
										<input type="checkbox" id="st_wa_sound_enabled" name="st_wa_settings[sound_enabled]" value="1" <?php checked( '1', $settings['sound_enabled'] ); ?>>
										<span class="st-wa-slider"></span>
									</label>
									<span class="description"><?php esc_html_e( 'Reproduce un sutil sonido de burbuja al activarse el globito o abrirse el chat (0 KB de carga externa).', 'solutiontech-customer-chat' ); ?></span>
								</div>
							</div>

							<hr class="st-wa-divider">
							<h3><?php esc_html_e( 'Disparadores Automáticos (Triggers)', 'solutiontech-customer-chat' ); ?></h3>

							<div class="st-wa-field-row">
								<label class="st-wa-label" for="st_wa_auto_open_delay"><?php esc_html_e( 'Apertura Automática por Tiempo', 'solutiontech-customer-chat' ); ?></label>
								<div class="st-wa-field">
									<input type="number" id="st_wa_auto_open_delay" name="st_wa_settings[auto_open_delay]" value="<?php echo esc_attr( $settings['auto_open_delay'] ); ?>" class="small-text" min="0" max="120"> <?php esc_html_e( 'segundos (0 para desactivar)', 'solutiontech-customer-chat' ); ?>
									<p class="description"><?php esc_html_e( 'Despliega la ventana de chat si el visitante pasa esta cantidad de segundos en tu web.', 'solutiontech-customer-chat' ); ?></p>
								</div>
							</div>

							<div class="st-wa-field-row">
								<label class="st-wa-label" for="st_wa_scroll_trigger"><?php esc_html_e( 'Disparador por Desplazamiento (Scroll)', 'solutiontech-customer-chat' ); ?></label>
								<div class="st-wa-field">
									<label class="st-wa-switch">
										<input type="checkbox" id="st_wa_scroll_trigger" name="st_wa_settings[scroll_trigger]" value="1" <?php checked( '1', $settings['scroll_trigger'] ); ?>>
										<span class="st-wa-slider"></span>
									</label>
									<input type="number" name="st_wa_settings[scroll_percent]" value="<?php echo esc_attr( $settings['scroll_percent'] ); ?>" class="small-text" min="10" max="95"> %
									<p class="description"><?php esc_html_e( 'Abre el chat cuando el visitante hace scroll hacia abajo hasta este porcentaje del contenido.', 'solutiontech-customer-chat' ); ?></p>
								</div>
							</div>

							<div class="st-wa-field-row">
								<label class="st-wa-label" for="st_wa_exit_intent"><?php esc_html_e( 'Intención de Salida (Exit-Intent)', 'solutiontech-customer-chat' ); ?></label>
								<div class="st-wa-field">
									<label class="st-wa-switch">
										<input type="checkbox" id="st_wa_exit_intent" name="st_wa_settings[exit_intent]" value="1" <?php checked( '1', $settings['exit_intent'] ); ?>>
										<span class="st-wa-slider"></span>
									</label>
									<span class="description"><?php esc_html_e( 'En computadoras de escritorio, abre el chat si el usuario mueve el cursor hacia arriba para cerrar la pestaña.', 'solutiontech-customer-chat' ); ?></span>
								</div>
							</div>

							<hr class="st-wa-divider">
							<h3><?php esc_html_e( 'Código QR para Computadoras', 'solutiontech-customer-chat' ); ?></h3>

							<div class="st-wa-field-row">
								<label class="st-wa-label" for="st_wa_qr_enabled"><?php esc_html_e( 'Botón Escáner QR en Cabecera', 'solutiontech-customer-chat' ); ?></label>
								<div class="st-wa-field">
									<label class="st-wa-switch">
										<input type="checkbox" id="st_wa_qr_enabled" name="st_wa_settings[qr_enabled]" value="1" <?php checked( '1', $settings['qr_enabled'] ); ?>>
										<span class="st-wa-slider"></span>
									</label>
									<span class="description"><?php esc_html_e( 'Permite a los usuarios en PC/Mac escanear un código QR con su celular para iniciar la charla directamente en su móvil.', 'solutiontech-customer-chat' ); ?></span>
								</div>
							</div>
						</div>

						<!-- TAB: BUSINESS HOURS -->
						<div class="st-wa-tab-content" id="tab-horarios">
							<h2><?php esc_html_e( 'Horarios de Atención Comercial', 'solutiontech-customer-chat' ); ?></h2>
							<p><?php esc_html_e( 'Define tu jornada de trabajo. El plugin valida automáticamente la hora local de tu WordPress.', 'solutiontech-customer-chat' ); ?></p>

							<div class="st-wa-field-row">
								<label class="st-wa-label" for="st_wa_hours_enabled"><?php esc_html_e( 'Activar Control de Horarios', 'solutiontech-customer-chat' ); ?></label>
								<div class="st-wa-field">
									<label class="st-wa-switch">
										<input type="checkbox" id="st_wa_hours_enabled" name="st_wa_settings[business_hours_enabled]" value="1" <?php checked( '1', $settings['business_hours_enabled'] ); ?>>
										<span class="st-wa-slider"></span>
									</label>
									<span class="description"><?php esc_html_e( 'Aplica reglas automáticas de disponibilidad.', 'solutiontech-customer-chat' ); ?></span>
								</div>
							</div>

							<div class="st-wa-field-row">
								<label class="st-wa-label"><?php esc_html_e( 'Días Laborables', 'solutiontech-customer-chat' ); ?></label>
								<div class="st-wa-field st-wa-days-grid">
									<?php
									$days_labels = array(
										'mon' => __( 'Lunes', 'solutiontech-customer-chat' ),
										'tue' => __( 'Martes', 'solutiontech-customer-chat' ),
										'wed' => __( 'Miércoles', 'solutiontech-customer-chat' ),
										'thu' => __( 'Jueves', 'solutiontech-customer-chat' ),
										'fri' => __( 'Viernes', 'solutiontech-customer-chat' ),
										'sat' => __( 'Sábado', 'solutiontech-customer-chat' ),
										'sun' => __( 'Domingo', 'solutiontech-customer-chat' ),
									);
									$active_days = ! empty( $settings['business_days'] ) && is_array( $settings['business_days'] ) ? $settings['business_days'] : array();

									foreach ( $days_labels as $day_key => $day_name ) :
										?>
										<label class="st-wa-day-item">
											<input type="checkbox" name="st_wa_settings[business_days][]" value="<?php echo esc_attr( $day_key ); ?>" <?php checked( in_array( $day_key, $active_days, true ) ); ?>>
											<span><?php echo esc_html( $day_name ); ?></span>
										</label>
									<?php endforeach; ?>
								</div>
							</div>

							<div class="st-wa-field-row">
								<label class="st-wa-label"><?php esc_html_e( 'Horario de Trabajo', 'solutiontech-customer-chat' ); ?></label>
								<div class="st-wa-field">
									<span><?php esc_html_e( 'Desde:', 'solutiontech-customer-chat' ); ?> </span>
									<input type="time" name="st_wa_settings[business_start]" value="<?php echo esc_attr( $settings['business_start'] ); ?>">
									&nbsp;&nbsp;&nbsp;&nbsp;
									<span><?php esc_html_e( 'Hasta:', 'solutiontech-customer-chat' ); ?> </span>
									<input type="time" name="st_wa_settings[business_end]" value="<?php echo esc_attr( $settings['business_end'] ); ?>">
									<p class="description"><?php printf( /* translators: %s: Current site time */ esc_html__( 'Hora actual en tu servidor: %s', 'solutiontech-customer-chat' ), esc_html( wp_date( 'H:i (e)' ) ) ); ?></p>
								</div>
							</div>

							<div class="st-wa-field-row">
								<label class="st-wa-label"><?php esc_html_e( 'Acción Fuera de Horario Laboral', 'solutiontech-customer-chat' ); ?></label>
								<div class="st-wa-field">
									<label class="st-wa-radio">
										<input type="radio" name="st_wa_settings[offline_behavior]" value="offline_notice" <?php checked( 'offline_notice', $settings['offline_behavior'] ); ?>>
										<?php esc_html_e( 'Mantener visible y mostrar aviso "Fuera de línea"', 'solutiontech-customer-chat' ); ?>
									</label>
									<br><br>
									<label class="st-wa-radio">
										<input type="radio" name="st_wa_settings[offline_behavior]" value="hide_widget" <?php checked( 'hide_widget', $settings['offline_behavior'] ); ?>>
										<?php esc_html_e( 'Ocultar el widget de WhatsApp por completo', 'solutiontech-customer-chat' ); ?>
									</label>
								</div>
							</div>

							<div class="st-wa-field-row">
								<label class="st-wa-label" for="st_wa_offline_status"><?php esc_html_e( 'Texto de Estado Fuera de Horario', 'solutiontech-customer-chat' ); ?></label>
								<div class="st-wa-field">
									<input type="text" id="st_wa_offline_status" name="st_wa_settings[offline_status_text]" value="<?php echo esc_attr( $settings['offline_status_text'] ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'Fuera de horario laboral', 'solutiontech-customer-chat' ); ?>">
								</div>
							</div>

							<div class="st-wa-field-row">
								<label class="st-wa-label" for="st_wa_offline_notice"><?php esc_html_e( 'Mensaje de Aviso Fuera de Horario', 'solutiontech-customer-chat' ); ?></label>
								<div class="st-wa-field">
									<textarea id="st_wa_offline_notice" name="st_wa_settings[offline_notice]" rows="2" class="large-text"><?php echo esc_textarea( $settings['offline_notice'] ); ?></textarea>
								</div>
							</div>
						</div>

						<!-- TAB: PRIVACY & GDPR -->
						<div class="st-wa-tab-content" id="tab-privacy">
							<h2><?php esc_html_e( 'Privacidad y Consentimiento Legal (RGPD)', 'solutiontech-customer-chat' ); ?></h2>
							<p><?php esc_html_e( 'Cumple con normativas de protección de datos personales requiriendo la aceptación expresa de tus políticas.', 'solutiontech-customer-chat' ); ?></p>

							<div class="st-wa-field-row">
								<label class="st-wa-label" for="st_wa_gdpr_enabled"><?php esc_html_e( 'Casilla de Consentimiento Obligatoria', 'solutiontech-customer-chat' ); ?></label>
								<div class="st-wa-field">
									<label class="st-wa-switch">
										<input type="checkbox" id="st_wa_gdpr_enabled" name="st_wa_settings[gdpr_enabled]" value="1" <?php checked( '1', $settings['gdpr_enabled'] ); ?>>
										<span class="st-wa-slider"></span>
									</label>
									<span class="description"><?php esc_html_e( 'Los visitantes deben marcar esta casilla para poder hacer clic y abrir WhatsApp.', 'solutiontech-customer-chat' ); ?></span>
								</div>
							</div>

							<div class="st-wa-field-row">
								<label class="st-wa-label" for="st_wa_gdpr_text"><?php esc_html_e( 'Texto Legal de la Casilla', 'solutiontech-customer-chat' ); ?></label>
								<div class="st-wa-field">
									<textarea id="st_wa_gdpr_text" name="st_wa_settings[gdpr_text]" rows="2" class="large-text"><?php echo esc_textarea( $settings['gdpr_text'] ); ?></textarea>
									<p class="description"><?php esc_html_e( 'Soporta enlaces HTML, ej: Acepto los términos y la <a href="/privacidad" target="_blank">Política de Privacidad</a>.', 'solutiontech-customer-chat' ); ?></p>
								</div>
							</div>
						</div>

						<!-- TAB: ANALYTICS -->
						<div class="st-wa-tab-content" id="tab-analytics">
							<h2><?php esc_html_e( 'Medición y Seguimiento de Conversiones', 'solutiontech-customer-chat' ); ?></h2>
							<p><?php esc_html_e( 'Mide automáticamente tus clientes potenciales con eventos estándar de analítica.', 'solutiontech-customer-chat' ); ?></p>

							<div class="st-wa-field-row">
								<label class="st-wa-label" for="st_wa_ga4"><?php esc_html_e( 'Google Analytics 4 (GA4)', 'solutiontech-customer-chat' ); ?></label>
								<div class="st-wa-field">
									<label class="st-wa-switch">
										<input type="checkbox" id="st_wa_ga4" name="st_wa_settings[track_ga4]" value="1" <?php checked( '1', $settings['track_ga4'] ); ?>>
										<span class="st-wa-slider"></span>
									</label>
									<span class="description"><?php esc_html_e( 'Dispara automáticamente el evento gtag("event", "whatsapp_click", ...) cuando un cliente hace clic.', 'solutiontech-customer-chat' ); ?></span>
								</div>
							</div>

							<div class="st-wa-field-row">
								<label class="st-wa-label" for="st_wa_pixel"><?php esc_html_e( 'Meta Pixel (Facebook Ads)', 'solutiontech-customer-chat' ); ?></label>
								<div class="st-wa-field">
									<label class="st-wa-switch">
										<input type="checkbox" id="st_wa_pixel" name="st_wa_settings[track_pixel]" value="1" <?php checked( '1', $settings['track_pixel'] ); ?>>
										<span class="st-wa-slider"></span>
									</label>
									<span class="description"><?php esc_html_e( 'Dispara el evento fbq("trackCustom", "WhatsAppClick", ...) para optimizar tus campañas de anuncios.', 'solutiontech-customer-chat' ); ?></span>
								</div>
							</div>
						</div>

						<!-- TAB: SHORTCODES -->
						<div class="st-wa-tab-content" id="tab-shortcodes">
							<h2><?php esc_html_e( 'Guía de Códigos Cortos (Shortcodes)', 'solutiontech-customer-chat' ); ?></h2>
							<p><?php esc_html_e( 'Inserta botones de WhatsApp personalizados en cualquier página, artículo o bloque usando el siguiente shortcode:', 'solutiontech-customer-chat' ); ?></p>

							<div class="st-wa-code-box">
								<code>[solutiontech_whatsapp]</code>
							</div>

							<h3><?php esc_html_e( 'Parámetros Disponibles', 'solutiontech-customer-chat' ); ?></h3>
							<table class="widefat striped">
								<thead>
									<tr>
										<th><?php esc_html_e( 'Atributo', 'solutiontech-customer-chat' ); ?></th>
										<th><?php esc_html_e( 'Valor por Defecto', 'solutiontech-customer-chat' ); ?></th>
										<th><?php esc_html_e( 'Descripción', 'solutiontech-customer-chat' ); ?></th>
									</tr>
								</thead>
								<tbody>
									<tr>
										<td><code>phone</code></td>
										<td><em><?php esc_html_e( 'Número principal', 'solutiontech-customer-chat' ); ?></em></td>
										<td><?php esc_html_e( 'Número telefónico específico (con código de país, sin espacios).', 'solutiontech-customer-chat' ); ?></td>
									</tr>
									<tr>
										<td><code>text</code></td>
										<td><code>"Chatear por WhatsApp"</code></td>
										<td><?php esc_html_e( 'Texto del botón.', 'solutiontech-customer-chat' ); ?></td>
									</tr>
									<tr>
										<td><code>message</code></td>
										<td><em><?php esc_html_e( 'Mensaje predeterminado', 'solutiontech-customer-chat' ); ?></em></td>
										<td><?php esc_html_e( 'Mensaje inicial prellenado. Soporta {page_title} y {page_url}.', 'solutiontech-customer-chat' ); ?></td>
									</tr>
									<tr>
										<td><code>color</code></td>
										<td><code>#25D366</code></td>
										<td><?php esc_html_e( 'Color de fondo en hexadecimal.', 'solutiontech-customer-chat' ); ?></td>
									</tr>
									<tr>
										<td><code>class</code></td>
										<td><em><?php esc_html_e( 'vacío', 'solutiontech-customer-chat' ); ?></em></td>
										<td><?php esc_html_e( 'Clase CSS personalizada para dar estilos extra.', 'solutiontech-customer-chat' ); ?></td>
									</tr>
								</tbody>
							</table>

							<br>
							<h4><?php esc_html_e( 'Ejemplo de uso:', 'solutiontech-customer-chat' ); ?></h4>
							<div class="st-wa-code-box">
								<code>[solutiontech_whatsapp phone="56912345678" text="Cotizar Proyecto" message="Hola, me gustaría cotizar un servicio de desarrollo."]</code>
							</div>
						</div>

						<div class="st-wa-submit-wrap">
							<?php submit_button( __( 'Guardar Todos los Cambios', 'solutiontech-customer-chat' ), 'primary large' ); ?>
						</div>
					</form>
				</main>

				<!-- 3. BARRA LATERAL DERECHA (VISTA PREVIA Y SOPORTE) -->
				<aside class="st-wa-right-sidebar">
					<div class="st-wa-card">
						<h3><?php esc_html_e( 'Vista Previa en Vivo', 'solutiontech-customer-chat' ); ?></h3>
						<p class="description"><?php esc_html_e( 'Muestra cómo luce el botón flotante en tu sitio.', 'solutiontech-customer-chat' ); ?></p>

						<div class="st-wa-preview-stage">
							<div id="st-wa-preview-btn" class="st-wa-preview-button">
								<span class="st-wa-preview-icon"><?php echo Solutiontech_WhatsApp_Helpers::get_whatsapp_icon_svg(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
								<span id="st-wa-preview-text" class="st-wa-preview-label"><?php echo esc_html( $settings['btn_text'] ); ?></span>
							</div>
						</div>
					</div>

					<div class="st-wa-card">
						<h3><?php esc_html_e( 'Soporte y Recursos', 'solutiontech-customer-chat' ); ?></h3>
						<p><?php esc_html_e( 'Solutiontech Customer Chat es un proyecto de código abierto mantenido por Solutiontech.', 'solutiontech-customer-chat' ); ?></p>
						<p style="display:flex;gap:8px;flex-wrap:wrap;">
							<a href="https://solutiontech.cl" target="_blank" class="button button-primary">
								<?php esc_html_e( 'Sitio Oficial', 'solutiontech-customer-chat' ); ?>
							</a>
							<a href="https://github.com/Dusanap1991/Solutiontech_Whatsapp" target="_blank" class="button button-secondary">
								<?php esc_html_e( 'GitHub Repo', 'solutiontech-customer-chat' ); ?>
							</a>
						</p>
					</div>
				</aside>

			</div>
		</div>
		<?php
	}
}
