<?php
/**
 * Admin settings class.
 *
 * @package SimpleExitNotifier
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CHRSSEN_Admin
 *
 * Handles admin settings page and plugin configuration.
 *
 * @since 1.0.0
 */
class CHRSSEN_Admin {

	/**
	 * Default settings values.
	 *
	 * @since 2.0.0
	 *
	 * @var array<string, mixed>
	 */
	private array $defaults = [
		// General.
		'enabled'               => 1,
		'trigger_class'         => '',
		'heading'               => '',
		'message'               => '',
		'proceed_text'          => '',
		'cancel_text'           => '',
		'display_external_link' => 0,
		// Custom Popup.
		'custom_popup_enabled'  => 0,
		'custom_popup_class'    => '',
		'custom_popup_heading'  => '',
		'custom_popup_message'  => '',
		'custom_popup_proceed'  => '',
		'custom_popup_cancel'   => '',
		// Appearance.
		'header_bg_color'       => '#cccccc',
		'header_text_color'     => '#000000',
		'body_bg_color'         => '#ffffff',
		'body_text_color'       => '#000000',
		'proceed_bg_color'      => '#4caf50',
		'proceed_text_color'    => '#ffffff',
		'cancel_bg_color'       => '#f44336',
		'cancel_text_color'     => '#ffffff',
		'overlay_opacity'       => '0.7',
		'modal_width'           => '600',
		'animation_style'       => 'fade',
		'custom_css'            => '',
		// Behavior.
		'delay_enabled'         => 0,
		'delay_seconds'         => 5,
		'remember_enabled'      => 0,
		'remember_duration'     => 'session',
		'link_icon_enabled'     => 0,
		'link_icon_position'    => 'after',
		// Exclusions.
		'exception_classes'     => 'noexit',
		'whitelisted_domains'   => '',
		'excluded_pages'        => [],
	];

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		add_action( 'admin_init', [ $this, 'chrssen_register_settings' ] );
		add_action( 'admin_menu', [ $this, 'chrssen_add_admin_menu' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'chrssen_enqueue_admin_scripts' ] );
		add_filter( 'plugin_action_links_' . plugin_basename( CHRSSEN_PLUGIN_PATH . 'simple-exit-notifier.php' ), [ $this, 'chrssen_add_settings_link' ] );
	}

	/**
	 * Get option value with default fallback.
	 *
	 * @since 2.0.0
	 *
	 * @param string $key Option key without prefix.
	 *
	 * @return mixed Option value.
	 */
	private function get_option( string $key ) {
		$default = $this->defaults[ $key ] ?? '';
		return get_option( 'chrssen_' . $key, $default );
	}

	/**
	 * Enqueue admin scripts for the settings page.
	 *
	 * @since 1.0.0
	 *
	 * @param string $hook The current admin page hook.
	 *
	 * @return void
	 */
	public function chrssen_enqueue_admin_scripts( string $hook ): void {
		if ( 'settings_page_simple-exit-notifier' !== $hook ) {
			return;
		}

		// WordPress color picker.
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_script( 'wp-color-picker' );

		wp_enqueue_style(
			'chrssen-admin-css',
			CHRSSEN_PLUGIN_URL . 'assets/css/admin.css',
			[ 'wp-color-picker' ],
			CHRSSEN_VERSION
		);

		wp_enqueue_script(
			'chrssen-settings-js',
			CHRSSEN_PLUGIN_URL . 'assets/js/settings.js',
			[ 'jquery', 'wp-color-picker' ],
			CHRSSEN_VERSION,
			true
		);
	}

	/**
	 * Add a "Settings" link to the plugin on the plugins page.
	 *
	 * @since 1.1.0
	 *
	 * @param array<string> $links Existing plugin action links.
	 *
	 * @return array<string> Modified plugin action links.
	 */
	public function chrssen_add_settings_link( array $links ): array {
		$settings_link = '<a href="' . esc_url( admin_url( 'options-general.php?page=simple-exit-notifier' ) ) . '">' . esc_html__( 'Settings', 'simple-exit-notifier' ) . '</a>';
		array_unshift( $links, $settings_link );
		return $links;
	}

	/**
	 * Register plugin settings.
	 *
	 * Uses separate settings groups per tab to prevent data loss when saving.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function chrssen_register_settings(): void {
		// General settings - separate group.
		register_setting( 'chrssen_general_group', 'chrssen_enabled', [ 'sanitize_callback' => 'absint' ] );
		register_setting( 'chrssen_general_group', 'chrssen_trigger_class', [ 'sanitize_callback' => 'sanitize_text_field' ] );
		register_setting( 'chrssen_general_group', 'chrssen_heading', [ 'sanitize_callback' => 'sanitize_text_field' ] );
		register_setting( 'chrssen_general_group', 'chrssen_message', [ 'sanitize_callback' => 'wp_kses_post' ] );
		register_setting( 'chrssen_general_group', 'chrssen_proceed_text', [ 'sanitize_callback' => 'sanitize_text_field' ] );
		register_setting( 'chrssen_general_group', 'chrssen_cancel_text', [ 'sanitize_callback' => 'sanitize_text_field' ] );
		register_setting( 'chrssen_general_group', 'chrssen_display_external_link', [ 'sanitize_callback' => 'absint' ] );

		// Custom Popup settings - separate group.
		register_setting( 'chrssen_custom_popup_group', 'chrssen_custom_popup_enabled', [ 'sanitize_callback' => 'absint' ] );
		register_setting( 'chrssen_custom_popup_group', 'chrssen_custom_popup_class', [ 'sanitize_callback' => 'sanitize_text_field' ] );
		register_setting( 'chrssen_custom_popup_group', 'chrssen_custom_popup_heading', [ 'sanitize_callback' => 'sanitize_text_field' ] );
		register_setting( 'chrssen_custom_popup_group', 'chrssen_custom_popup_message', [ 'sanitize_callback' => 'wp_kses_post' ] );
		register_setting( 'chrssen_custom_popup_group', 'chrssen_custom_popup_proceed', [ 'sanitize_callback' => 'sanitize_text_field' ] );
		register_setting( 'chrssen_custom_popup_group', 'chrssen_custom_popup_cancel', [ 'sanitize_callback' => 'sanitize_text_field' ] );

		// Appearance settings - separate group.
		register_setting( 'chrssen_appearance_group', 'chrssen_header_bg_color', [ 'sanitize_callback' => 'sanitize_hex_color' ] );
		register_setting( 'chrssen_appearance_group', 'chrssen_header_text_color', [ 'sanitize_callback' => 'sanitize_hex_color' ] );
		register_setting( 'chrssen_appearance_group', 'chrssen_body_bg_color', [ 'sanitize_callback' => 'sanitize_hex_color' ] );
		register_setting( 'chrssen_appearance_group', 'chrssen_body_text_color', [ 'sanitize_callback' => 'sanitize_hex_color' ] );
		register_setting( 'chrssen_appearance_group', 'chrssen_proceed_bg_color', [ 'sanitize_callback' => 'sanitize_hex_color' ] );
		register_setting( 'chrssen_appearance_group', 'chrssen_proceed_text_color', [ 'sanitize_callback' => 'sanitize_hex_color' ] );
		register_setting( 'chrssen_appearance_group', 'chrssen_cancel_bg_color', [ 'sanitize_callback' => 'sanitize_hex_color' ] );
		register_setting( 'chrssen_appearance_group', 'chrssen_cancel_text_color', [ 'sanitize_callback' => 'sanitize_hex_color' ] );
		register_setting( 'chrssen_appearance_group', 'chrssen_overlay_opacity', [ 'sanitize_callback' => [ $this, 'sanitize_opacity' ] ] );
		register_setting( 'chrssen_appearance_group', 'chrssen_modal_width', [ 'sanitize_callback' => [ $this, 'sanitize_modal_width' ] ] );
		register_setting( 'chrssen_appearance_group', 'chrssen_animation_style', [ 'sanitize_callback' => [ $this, 'sanitize_animation' ] ] );
		register_setting( 'chrssen_appearance_group', 'chrssen_custom_css', [ 'sanitize_callback' => [ $this, 'sanitize_css' ] ] );

		// Behavior settings - separate group.
		register_setting( 'chrssen_behavior_group', 'chrssen_delay_enabled', [ 'sanitize_callback' => 'absint' ] );
		register_setting( 'chrssen_behavior_group', 'chrssen_delay_seconds', [ 'sanitize_callback' => [ $this, 'sanitize_delay_seconds' ] ] );
		register_setting( 'chrssen_behavior_group', 'chrssen_remember_enabled', [ 'sanitize_callback' => 'absint' ] );
		register_setting( 'chrssen_behavior_group', 'chrssen_remember_duration', [ 'sanitize_callback' => [ $this, 'sanitize_remember_duration' ] ] );
		register_setting( 'chrssen_behavior_group', 'chrssen_link_icon_enabled', [ 'sanitize_callback' => 'absint' ] );
		register_setting( 'chrssen_behavior_group', 'chrssen_link_icon_position', [ 'sanitize_callback' => [ $this, 'sanitize_icon_position' ] ] );

		// Exclusion settings - separate group.
		register_setting( 'chrssen_exclusions_group', 'chrssen_exception_classes', [ 'sanitize_callback' => 'sanitize_textarea_field' ] );
		register_setting( 'chrssen_exclusions_group', 'chrssen_whitelisted_domains', [ 'sanitize_callback' => 'sanitize_textarea_field' ] );
		register_setting( 'chrssen_exclusions_group', 'chrssen_excluded_pages', [ 'sanitize_callback' => [ $this, 'sanitize_excluded_pages' ] ] );
	}

	/**
	 * Sanitize opacity value.
	 *
	 * @since 2.0.0
	 *
	 * @param mixed $value The opacity value.
	 *
	 * @return string Sanitized opacity.
	 */
	public function sanitize_opacity( $value ): string {
		if ( null === $value || '' === $value ) {
			return '0.7';
		}
		$opacity = (float) $value;
		$opacity = max( 0.1, min( 1.0, $opacity ) );
		return (string) $opacity;
	}

	/**
	 * Sanitize modal width value.
	 *
	 * @since 2.0.0
	 *
	 * @param mixed $value The width value.
	 *
	 * @return int Sanitized width.
	 */
	public function sanitize_modal_width( $value ): int {
		if ( null === $value || '' === $value ) {
			return 600;
		}
		$width = absint( $value );
		return max( 300, min( 1200, $width ) );
	}

	/**
	 * Sanitize delay seconds value.
	 *
	 * @since 2.0.0
	 *
	 * @param mixed $value The delay value.
	 *
	 * @return int Sanitized delay.
	 */
	public function sanitize_delay_seconds( $value ): int {
		if ( null === $value || '' === $value ) {
			return 5;
		}
		$seconds = absint( $value );
		return max( 1, min( 30, $seconds ) );
	}

	/**
	 * Sanitize animation style.
	 *
	 * @since 2.0.0
	 *
	 * @param mixed $value The animation value.
	 *
	 * @return string Sanitized animation.
	 */
	public function sanitize_animation( $value ): string {
		if ( null === $value || '' === $value ) {
			return 'fade';
		}
		$allowed = [ 'fade', 'slide-up', 'slide-down', 'none' ];
		return in_array( $value, $allowed, true ) ? $value : 'fade';
	}

	/**
	 * Sanitize remember duration.
	 *
	 * @since 2.0.0
	 *
	 * @param mixed $value The duration value.
	 *
	 * @return string Sanitized duration.
	 */
	public function sanitize_remember_duration( $value ): string {
		if ( null === $value || '' === $value ) {
			return 'session';
		}
		$allowed = [ 'session', '1day', '7days', '30days', 'forever' ];
		return in_array( $value, $allowed, true ) ? $value : 'session';
	}

	/**
	 * Sanitize icon position.
	 *
	 * @since 2.0.0
	 *
	 * @param mixed $value The position value.
	 *
	 * @return string Sanitized position.
	 */
	public function sanitize_icon_position( $value ): string {
		if ( null === $value || '' === $value ) {
			return 'after';
		}
		$allowed = [ 'before', 'after' ];
		return in_array( $value, $allowed, true ) ? $value : 'after';
	}

	/**
	 * Sanitize custom CSS.
	 *
	 * @since 2.0.0
	 *
	 * @param mixed $value The CSS value.
	 *
	 * @return string Sanitized CSS.
	 */
	public function sanitize_css( $value ): string {
		if ( null === $value || '' === $value ) {
			return '';
		}
		return wp_strip_all_tags( $value );
	}

	/**
	 * Sanitize excluded pages.
	 *
	 * @since 2.0.0
	 *
	 * @param mixed $value The pages value.
	 *
	 * @return array<int> Sanitized page IDs.
	 */
	public function sanitize_excluded_pages( $value ): array {
		if ( ! is_array( $value ) ) {
			return [];
		}
		return array_map( 'absint', $value );
	}

	/**
	 * Add plugin settings page to the admin menu.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function chrssen_add_admin_menu(): void {
		add_options_page(
			__( 'Simple Exit Notifier', 'simple-exit-notifier' ),
			__( 'Exit Notifier', 'simple-exit-notifier' ),
			'manage_options',
			'simple-exit-notifier',
			[ $this, 'chrssen_render_settings_page' ]
		);
	}

	/**
	 * Render the settings page.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function chrssen_render_settings_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Get current tab.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Tab navigation does not require nonce verification.
		$current_tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'general';
		$tabs        = [
			'general'      => __( 'Content 1', 'simple-exit-notifier' ),
			'custom_popup' => __( 'Content 2', 'simple-exit-notifier' ),
			'appearance'   => __( 'Appearance', 'simple-exit-notifier' ),
			'behavior'     => __( 'Behavior', 'simple-exit-notifier' ),
			'exclusions'   => __( 'Exclusions', 'simple-exit-notifier' ),
		];

		// Map tabs to their settings groups.
		$settings_groups = [
			'general'      => 'chrssen_general_group',
			'custom_popup' => 'chrssen_custom_popup_group',
			'appearance'   => 'chrssen_appearance_group',
			'behavior'     => 'chrssen_behavior_group',
			'exclusions'   => 'chrssen_exclusions_group',
		];
		$current_group   = $settings_groups[ $current_tab ] ?? 'chrssen_general_group';
		?>
		<div class="wrap chrssen-wrap">
			<h1><?php esc_html_e( 'Simple Exit Notifier', 'simple-exit-notifier' ); ?></h1>

			<nav class="nav-tab-wrapper chrssen-nav-tabs">
				<?php foreach ( $tabs as $tab_key => $tab_label ) : ?>
					<a href="<?php echo esc_url( add_query_arg( 'tab', $tab_key, admin_url( 'options-general.php?page=simple-exit-notifier' ) ) ); ?>" class="nav-tab <?php echo $current_tab === $tab_key ? 'nav-tab-active' : ''; ?>">
						<?php echo esc_html( $tab_label ); ?>
					</a>
				<?php endforeach; ?>
			</nav>

			<div class="chrssen-settings-container">
				<div class="chrssen-settings-main">
					<form method="post" action="options.php">
						<?php settings_fields( $current_group ); ?>
						<input type="hidden" name="chrssen_active_tab" value="<?php echo esc_attr( $current_tab ); ?>" />

						<?php
						switch ( $current_tab ) {
							case 'custom_popup':
								$this->render_custom_popup_tab();
								break;
							case 'appearance':
								$this->render_appearance_tab();
								break;
							case 'behavior':
								$this->render_behavior_tab();
								break;
							case 'exclusions':
								$this->render_exclusions_tab();
								break;
							default:
								$this->render_general_tab();
								break;
						}
						?>

						<?php submit_button(); ?>
					</form>
				</div>

				<div class="chrssen-settings-preview">
					<?php $this->render_preview(); ?>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render the General tab.
	 *
	 * @since 2.0.0
	 *
	 * @return void
	 */
	private function render_general_tab(): void {
		$enabled               = $this->get_option( 'enabled' );
		$trigger_class         = $this->get_option( 'trigger_class' );
		$heading               = $this->get_option( 'heading' );
		$message               = $this->get_option( 'message' );
		$proceed_text          = $this->get_option( 'proceed_text' );
		$cancel_text           = $this->get_option( 'cancel_text' );
		$display_external_link = $this->get_option( 'display_external_link' );

		// Use translatable defaults for display.
		$heading      = ! empty( $heading ) ? $heading : __( 'Leaving Our Site', 'simple-exit-notifier' );
		$message      = ! empty( $message ) ? $message : __( 'You are about to leave our website. Do you want to proceed?', 'simple-exit-notifier' );
		$proceed_text = ! empty( $proceed_text ) ? $proceed_text : __( 'Proceed', 'simple-exit-notifier' );
		$cancel_text  = ! empty( $cancel_text ) ? $cancel_text : __( 'Cancel', 'simple-exit-notifier' );
		?>
		<div class="chrssen-tab-content" id="chrssen-tab-general">
			<table class="form-table">
				<tr>
					<th scope="row"><?php esc_html_e( 'Enable Exit Notifier', 'simple-exit-notifier' ); ?></th>
					<td>
						<label class="chrssen-toggle">
							<input type="checkbox" id="chrssen_enabled" name="chrssen_enabled" value="1" <?php checked( 1, $enabled ); ?> />
							<span class="chrssen-toggle-slider"></span>
						</label>
						<p class="description"><?php esc_html_e( 'Enable or disable the exit notification popup globally.', 'simple-exit-notifier' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="chrssen_trigger_class"><?php esc_html_e( 'Trigger Class (Optional)', 'simple-exit-notifier' ); ?></label></th>
					<td>
						<input type="text" id="chrssen_trigger_class" name="chrssen_trigger_class" value="<?php echo esc_attr( $trigger_class ); ?>" class="regular-text" placeholder="e.g., external-link" />
						<p class="description"><?php esc_html_e( 'If set, this popup will only apply to external links with this CSS class. Leave empty to apply to all external links.', 'simple-exit-notifier' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="chrssen_heading"><?php esc_html_e( 'Popup Heading', 'simple-exit-notifier' ); ?></label></th>
					<td>
						<input type="text" id="chrssen_heading" name="chrssen_heading" value="<?php echo esc_attr( $heading ); ?>" class="regular-text" />
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="chrssen_message"><?php esc_html_e( 'Popup Message', 'simple-exit-notifier' ); ?></label></th>
					<td>
						<textarea id="chrssen_message" name="chrssen_message" rows="4" class="large-text"><?php echo esc_textarea( $message ); ?></textarea>
						<p class="description"><?php esc_html_e( 'Basic HTML is allowed (bold, italic, links).', 'simple-exit-notifier' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="chrssen_proceed_text"><?php esc_html_e( 'Proceed Button Text', 'simple-exit-notifier' ); ?></label></th>
					<td>
						<input type="text" id="chrssen_proceed_text" name="chrssen_proceed_text" value="<?php echo esc_attr( $proceed_text ); ?>" class="regular-text" />
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="chrssen_cancel_text"><?php esc_html_e( 'Cancel Button Text', 'simple-exit-notifier' ); ?></label></th>
					<td>
						<input type="text" id="chrssen_cancel_text" name="chrssen_cancel_text" value="<?php echo esc_attr( $cancel_text ); ?>" class="regular-text" />
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Show External URL', 'simple-exit-notifier' ); ?></th>
					<td>
						<label>
							<input type="checkbox" id="chrssen_display_external_link" name="chrssen_display_external_link" value="1" <?php checked( 1, $display_external_link ); ?> />
							<?php esc_html_e( 'Display the external link URL in the popup', 'simple-exit-notifier' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Example: "Visit: https://example.com"', 'simple-exit-notifier' ); ?></p>
					</td>
				</tr>
			</table>
		</div>
		<?php
	}

	/**
	 * Render the Custom Popup tab.
	 *
	 * @since 2.1.0
	 *
	 * @return void
	 */
	private function render_custom_popup_tab(): void {
		$custom_popup_enabled = $this->get_option( 'custom_popup_enabled' );
		$custom_popup_class   = $this->get_option( 'custom_popup_class' );
		$custom_popup_heading = $this->get_option( 'custom_popup_heading' );
		$custom_popup_message = $this->get_option( 'custom_popup_message' );
		$custom_popup_proceed = $this->get_option( 'custom_popup_proceed' );
		$custom_popup_cancel  = $this->get_option( 'custom_popup_cancel' );

		// Use translatable defaults for display.
		$custom_popup_heading = ! empty( $custom_popup_heading ) ? $custom_popup_heading : '';
		$custom_popup_message = ! empty( $custom_popup_message ) ? $custom_popup_message : '';
		$custom_popup_proceed = ! empty( $custom_popup_proceed ) ? $custom_popup_proceed : __( 'Proceed', 'simple-exit-notifier' );
		$custom_popup_cancel  = ! empty( $custom_popup_cancel ) ? $custom_popup_cancel : __( 'Cancel', 'simple-exit-notifier' );
		?>
		<div class="chrssen-tab-content" id="chrssen-tab-custom-popup">
			<p class="chrssen-tab-description"><?php esc_html_e( 'Configure a secondary popup that will be shown for external links with a specific CSS class. When enabled, this popup overrides the default popup for matching links.', 'simple-exit-notifier' ); ?></p>

			<table class="form-table">
				<tr>
					<th scope="row"><?php esc_html_e( 'Enable Custom Popup', 'simple-exit-notifier' ); ?></th>
					<td>
						<label class="chrssen-toggle">
							<input type="checkbox" id="chrssen_custom_popup_enabled" name="chrssen_custom_popup_enabled" value="1" <?php checked( 1, $custom_popup_enabled ); ?> />
							<span class="chrssen-toggle-slider"></span>
						</label>
						<p class="description"><?php esc_html_e( 'Enable this secondary popup for specific external links.', 'simple-exit-notifier' ); ?></p>
					</td>
				</tr>
				<tr class="chrssen-custom-popup-row" <?php echo ! $custom_popup_enabled ? 'style="display:none;"' : ''; ?>>
					<th scope="row"><label for="chrssen_custom_popup_class"><?php esc_html_e( 'Trigger Class', 'simple-exit-notifier' ); ?></label></th>
					<td>
						<input type="text" id="chrssen_custom_popup_class" name="chrssen_custom_popup_class" value="<?php echo esc_attr( $custom_popup_class ); ?>" class="regular-text" placeholder="e.g., sponsored-link" />
						<p class="description"><?php esc_html_e( 'CSS class that triggers this popup. Links with this class will show this popup instead of the default one.', 'simple-exit-notifier' ); ?></p>
					</td>
				</tr>
				<tr class="chrssen-custom-popup-row" <?php echo ! $custom_popup_enabled ? 'style="display:none;"' : ''; ?>>
					<th scope="row"><label for="chrssen_custom_popup_heading"><?php esc_html_e( 'Popup Heading', 'simple-exit-notifier' ); ?></label></th>
					<td>
						<input type="text" id="chrssen_custom_popup_heading" name="chrssen_custom_popup_heading" value="<?php echo esc_attr( $custom_popup_heading ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'Leaving Our Site', 'simple-exit-notifier' ); ?>" />
					</td>
				</tr>
				<tr class="chrssen-custom-popup-row" <?php echo ! $custom_popup_enabled ? 'style="display:none;"' : ''; ?>>
					<th scope="row"><label for="chrssen_custom_popup_message"><?php esc_html_e( 'Popup Message', 'simple-exit-notifier' ); ?></label></th>
					<td>
						<textarea id="chrssen_custom_popup_message" name="chrssen_custom_popup_message" rows="4" class="large-text" placeholder="<?php esc_attr_e( 'You are about to leave our website. Do you want to proceed?', 'simple-exit-notifier' ); ?>"><?php echo esc_textarea( $custom_popup_message ); ?></textarea>
						<p class="description"><?php esc_html_e( 'Basic HTML is allowed (bold, italic, links).', 'simple-exit-notifier' ); ?></p>
					</td>
				</tr>
				<tr class="chrssen-custom-popup-row" <?php echo ! $custom_popup_enabled ? 'style="display:none;"' : ''; ?>>
					<th scope="row"><label for="chrssen_custom_popup_proceed"><?php esc_html_e( 'Proceed Button Text', 'simple-exit-notifier' ); ?></label></th>
					<td>
						<input type="text" id="chrssen_custom_popup_proceed" name="chrssen_custom_popup_proceed" value="<?php echo esc_attr( $custom_popup_proceed ); ?>" class="regular-text" />
					</td>
				</tr>
				<tr class="chrssen-custom-popup-row" <?php echo ! $custom_popup_enabled ? 'style="display:none;"' : ''; ?>>
					<th scope="row"><label for="chrssen_custom_popup_cancel"><?php esc_html_e( 'Cancel Button Text', 'simple-exit-notifier' ); ?></label></th>
					<td>
						<input type="text" id="chrssen_custom_popup_cancel" name="chrssen_custom_popup_cancel" value="<?php echo esc_attr( $custom_popup_cancel ); ?>" class="regular-text" />
					</td>
				</tr>
			</table>
		</div>
		<?php
	}

	/**
	 * Render the Appearance tab.
	 *
	 * @since 2.0.0
	 *
	 * @return void
	 */
	private function render_appearance_tab(): void {
		// Use defaults if values are empty.
		$header_bg_color    = $this->get_option( 'header_bg_color' ) ?: $this->defaults['header_bg_color'];
		$header_text_color  = $this->get_option( 'header_text_color' ) ?: $this->defaults['header_text_color'];
		$body_bg_color      = $this->get_option( 'body_bg_color' ) ?: $this->defaults['body_bg_color'];
		$body_text_color    = $this->get_option( 'body_text_color' ) ?: $this->defaults['body_text_color'];
		$proceed_bg_color   = $this->get_option( 'proceed_bg_color' ) ?: $this->defaults['proceed_bg_color'];
		$proceed_text_color = $this->get_option( 'proceed_text_color' ) ?: $this->defaults['proceed_text_color'];
		$cancel_bg_color    = $this->get_option( 'cancel_bg_color' ) ?: $this->defaults['cancel_bg_color'];
		$cancel_text_color  = $this->get_option( 'cancel_text_color' ) ?: $this->defaults['cancel_text_color'];
		$overlay_opacity    = $this->get_option( 'overlay_opacity' ) ?: $this->defaults['overlay_opacity'];
		$modal_width        = $this->get_option( 'modal_width' ) ?: $this->defaults['modal_width'];
		$animation_style    = $this->get_option( 'animation_style' ) ?: $this->defaults['animation_style'];
		$custom_css         = $this->get_option( 'custom_css' );
		?>
		<div class="chrssen-tab-content" id="chrssen-tab-appearance">
			<h2><?php esc_html_e( 'Colors', 'simple-exit-notifier' ); ?></h2>
			<table class="form-table">
				<tr>
					<th scope="row"><?php esc_html_e( 'Header Background', 'simple-exit-notifier' ); ?></th>
					<td>
						<input type="text" id="chrssen_header_bg_color" name="chrssen_header_bg_color" value="<?php echo esc_attr( $header_bg_color ); ?>" class="chrssen-color-picker" data-default-color="#cccccc" />
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Header Text', 'simple-exit-notifier' ); ?></th>
					<td>
						<input type="text" id="chrssen_header_text_color" name="chrssen_header_text_color" value="<?php echo esc_attr( $header_text_color ); ?>" class="chrssen-color-picker" data-default-color="#000000" />
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Body Background', 'simple-exit-notifier' ); ?></th>
					<td>
						<input type="text" id="chrssen_body_bg_color" name="chrssen_body_bg_color" value="<?php echo esc_attr( $body_bg_color ); ?>" class="chrssen-color-picker" data-default-color="#ffffff" />
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Body Text', 'simple-exit-notifier' ); ?></th>
					<td>
						<input type="text" id="chrssen_body_text_color" name="chrssen_body_text_color" value="<?php echo esc_attr( $body_text_color ); ?>" class="chrssen-color-picker" data-default-color="#000000" />
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Proceed Button Background', 'simple-exit-notifier' ); ?></th>
					<td>
						<input type="text" id="chrssen_proceed_bg_color" name="chrssen_proceed_bg_color" value="<?php echo esc_attr( $proceed_bg_color ); ?>" class="chrssen-color-picker" data-default-color="#4caf50" />
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Proceed Button Text', 'simple-exit-notifier' ); ?></th>
					<td>
						<input type="text" id="chrssen_proceed_text_color" name="chrssen_proceed_text_color" value="<?php echo esc_attr( $proceed_text_color ); ?>" class="chrssen-color-picker" data-default-color="#ffffff" />
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Cancel Button Background', 'simple-exit-notifier' ); ?></th>
					<td>
						<input type="text" id="chrssen_cancel_bg_color" name="chrssen_cancel_bg_color" value="<?php echo esc_attr( $cancel_bg_color ); ?>" class="chrssen-color-picker" data-default-color="#f44336" />
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Cancel Button Text', 'simple-exit-notifier' ); ?></th>
					<td>
						<input type="text" id="chrssen_cancel_text_color" name="chrssen_cancel_text_color" value="<?php echo esc_attr( $cancel_text_color ); ?>" class="chrssen-color-picker" data-default-color="#ffffff" />
					</td>
				</tr>
			</table>

			<h2><?php esc_html_e( 'Layout', 'simple-exit-notifier' ); ?></h2>
			<table class="form-table">
				<tr>
					<th scope="row"><label for="chrssen_overlay_opacity"><?php esc_html_e( 'Overlay Opacity', 'simple-exit-notifier' ); ?></label></th>
					<td>
						<input type="range" id="chrssen_overlay_opacity" name="chrssen_overlay_opacity" min="0.1" max="1" step="0.1" value="<?php echo esc_attr( $overlay_opacity ); ?>" />
						<span id="chrssen_overlay_opacity_value"><?php echo esc_html( $overlay_opacity ); ?></span>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="chrssen_modal_width"><?php esc_html_e( 'Modal Width (px)', 'simple-exit-notifier' ); ?></label></th>
					<td>
						<input type="number" id="chrssen_modal_width" name="chrssen_modal_width" value="<?php echo esc_attr( $modal_width ); ?>" min="300" max="1200" step="10" class="small-text" />
						<p class="description"><?php esc_html_e( 'Width in pixels (300-1200). Will be responsive on smaller screens.', 'simple-exit-notifier' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="chrssen_animation_style"><?php esc_html_e( 'Animation Style', 'simple-exit-notifier' ); ?></label></th>
					<td>
						<select id="chrssen_animation_style" name="chrssen_animation_style">
							<option value="fade" <?php selected( $animation_style, 'fade' ); ?>><?php esc_html_e( 'Fade', 'simple-exit-notifier' ); ?></option>
							<option value="slide-up" <?php selected( $animation_style, 'slide-up' ); ?>><?php esc_html_e( 'Slide Up', 'simple-exit-notifier' ); ?></option>
							<option value="slide-down" <?php selected( $animation_style, 'slide-down' ); ?>><?php esc_html_e( 'Slide Down', 'simple-exit-notifier' ); ?></option>
							<option value="none" <?php selected( $animation_style, 'none' ); ?>><?php esc_html_e( 'None', 'simple-exit-notifier' ); ?></option>
						</select>
					</td>
				</tr>
			</table>

			<h2><?php esc_html_e( 'Custom CSS', 'simple-exit-notifier' ); ?></h2>
			<table class="form-table">
				<tr>
					<th scope="row"><label for="chrssen_custom_css"><?php esc_html_e( 'Additional CSS', 'simple-exit-notifier' ); ?></label></th>
					<td>
						<textarea id="chrssen_custom_css" name="chrssen_custom_css" rows="8" class="large-text code"><?php echo esc_textarea( $custom_css ); ?></textarea>
						<p class="description"><?php esc_html_e( 'Add custom CSS to further customize the popup appearance.', 'simple-exit-notifier' ); ?></p>
					</td>
				</tr>
			</table>
		</div>
		<?php
	}

	/**
	 * Render the Behavior tab.
	 *
	 * @since 2.0.0
	 *
	 * @return void
	 */
	private function render_behavior_tab(): void {
		$delay_enabled      = $this->get_option( 'delay_enabled' );
		$delay_seconds      = $this->get_option( 'delay_seconds' );
		$remember_enabled   = $this->get_option( 'remember_enabled' );
		$remember_duration  = $this->get_option( 'remember_duration' );
		$link_icon_enabled  = $this->get_option( 'link_icon_enabled' );
		$link_icon_position = $this->get_option( 'link_icon_position' );
		?>
		<div class="chrssen-tab-content" id="chrssen-tab-behavior">
			<h2><?php esc_html_e( 'Delay Timer', 'simple-exit-notifier' ); ?></h2>
			<table class="form-table">
				<tr>
					<th scope="row"><?php esc_html_e( 'Enable Delay Timer', 'simple-exit-notifier' ); ?></th>
					<td>
						<label>
							<input type="checkbox" id="chrssen_delay_enabled" name="chrssen_delay_enabled" value="1" <?php checked( 1, $delay_enabled ); ?> />
							<?php esc_html_e( 'Show a countdown before allowing users to proceed', 'simple-exit-notifier' ); ?>
						</label>
					</td>
				</tr>
				<tr class="chrssen-delay-row" <?php echo ! $delay_enabled ? 'style="display:none;"' : ''; ?>>
					<th scope="row"><label for="chrssen_delay_seconds"><?php esc_html_e( 'Delay Duration', 'simple-exit-notifier' ); ?></label></th>
					<td>
						<input type="number" id="chrssen_delay_seconds" name="chrssen_delay_seconds" value="<?php echo esc_attr( $delay_seconds ); ?>" min="1" max="30" class="small-text" />
						<span><?php esc_html_e( 'seconds', 'simple-exit-notifier' ); ?></span>
					</td>
				</tr>
			</table>

			<h2><?php esc_html_e( 'Remember User Choice', 'simple-exit-notifier' ); ?></h2>
			<table class="form-table">
				<tr>
					<th scope="row"><?php esc_html_e( 'Enable Remember Choice', 'simple-exit-notifier' ); ?></th>
					<td>
						<label>
							<input type="checkbox" id="chrssen_remember_enabled" name="chrssen_remember_enabled" value="1" <?php checked( 1, $remember_enabled ); ?> />
							<?php esc_html_e( 'Allow users to skip the popup for future visits', 'simple-exit-notifier' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'A "Don\'t show again" checkbox will appear in the popup.', 'simple-exit-notifier' ); ?></p>
					</td>
				</tr>
				<tr class="chrssen-remember-row" <?php echo ! $remember_enabled ? 'style="display:none;"' : ''; ?>>
					<th scope="row"><label for="chrssen_remember_duration"><?php esc_html_e( 'Remember Duration', 'simple-exit-notifier' ); ?></label></th>
					<td>
						<select id="chrssen_remember_duration" name="chrssen_remember_duration">
							<option value="session" <?php selected( $remember_duration, 'session' ); ?>><?php esc_html_e( 'This session only', 'simple-exit-notifier' ); ?></option>
							<option value="1day" <?php selected( $remember_duration, '1day' ); ?>><?php esc_html_e( '1 Day', 'simple-exit-notifier' ); ?></option>
							<option value="7days" <?php selected( $remember_duration, '7days' ); ?>><?php esc_html_e( '7 Days', 'simple-exit-notifier' ); ?></option>
							<option value="30days" <?php selected( $remember_duration, '30days' ); ?>><?php esc_html_e( '30 Days', 'simple-exit-notifier' ); ?></option>
							<option value="forever" <?php selected( $remember_duration, 'forever' ); ?>><?php esc_html_e( 'Forever', 'simple-exit-notifier' ); ?></option>
						</select>
					</td>
				</tr>
			</table>

			<h2><?php esc_html_e( 'External Link Indicator', 'simple-exit-notifier' ); ?></h2>
			<table class="form-table">
				<tr>
					<th scope="row"><?php esc_html_e( 'Show Link Icon', 'simple-exit-notifier' ); ?></th>
					<td>
						<label>
							<input type="checkbox" id="chrssen_link_icon_enabled" name="chrssen_link_icon_enabled" value="1" <?php checked( 1, $link_icon_enabled ); ?> />
							<?php esc_html_e( 'Display an icon next to external links', 'simple-exit-notifier' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Helps users identify which links will trigger the popup.', 'simple-exit-notifier' ); ?></p>
					</td>
				</tr>
				<tr class="chrssen-icon-row" <?php echo ! $link_icon_enabled ? 'style="display:none;"' : ''; ?>>
					<th scope="row"><label for="chrssen_link_icon_position"><?php esc_html_e( 'Icon Position', 'simple-exit-notifier' ); ?></label></th>
					<td>
						<select id="chrssen_link_icon_position" name="chrssen_link_icon_position">
							<option value="before" <?php selected( $link_icon_position, 'before' ); ?>><?php esc_html_e( 'Before link text', 'simple-exit-notifier' ); ?></option>
							<option value="after" <?php selected( $link_icon_position, 'after' ); ?>><?php esc_html_e( 'After link text', 'simple-exit-notifier' ); ?></option>
						</select>
					</td>
				</tr>
			</table>
		</div>
		<?php
	}

	/**
	 * Render the Exclusions tab.
	 *
	 * @since 2.0.0
	 *
	 * @return void
	 */
	private function render_exclusions_tab(): void {
		$exception_classes   = $this->get_option( 'exception_classes' );
		$whitelisted_domains = $this->get_option( 'whitelisted_domains' );
		$excluded_pages      = $this->get_option( 'excluded_pages' );

		// Migrate old single class option if exists.
		$old_class = get_option( 'chrssen_exception_class', '' );
		if ( ! empty( $old_class ) && empty( $exception_classes ) ) {
			$exception_classes = $old_class;
		}
		?>
		<div class="chrssen-tab-content" id="chrssen-tab-exclusions">
			<h2><?php esc_html_e( 'CSS Class Exceptions', 'simple-exit-notifier' ); ?></h2>
			<table class="form-table">
				<tr>
					<th scope="row"><label for="chrssen_exception_classes"><?php esc_html_e( 'Exception Classes', 'simple-exit-notifier' ); ?></label></th>
					<td>
						<textarea id="chrssen_exception_classes" name="chrssen_exception_classes" rows="3" class="large-text"><?php echo esc_textarea( $exception_classes ); ?></textarea>
						<p class="description"><?php esc_html_e( 'Enter CSS class names (one per line or comma-separated) to exclude from the popup. Default: noexit', 'simple-exit-notifier' ); ?></p>
					</td>
				</tr>
			</table>

			<h2><?php esc_html_e( 'Whitelisted Domains', 'simple-exit-notifier' ); ?></h2>
			<table class="form-table">
				<tr>
					<th scope="row"><label for="chrssen_whitelisted_domains"><?php esc_html_e( 'Trusted Domains', 'simple-exit-notifier' ); ?></label></th>
					<td>
						<textarea id="chrssen_whitelisted_domains" name="chrssen_whitelisted_domains" rows="5" class="large-text" placeholder="facebook.com&#10;twitter.com&#10;linkedin.com"><?php echo esc_textarea( $whitelisted_domains ); ?></textarea>
						<p class="description"><?php esc_html_e( 'Enter domain names (one per line) that should not trigger the popup. Do not include http:// or https://', 'simple-exit-notifier' ); ?></p>
					</td>
				</tr>
			</table>

			<h2><?php esc_html_e( 'Page Exclusions', 'simple-exit-notifier' ); ?></h2>
			<table class="form-table">
				<tr>
					<th scope="row"><label for="chrssen_excluded_pages"><?php esc_html_e( 'Excluded Pages', 'simple-exit-notifier' ); ?></label></th>
					<td>
						<select id="chrssen_excluded_pages" name="chrssen_excluded_pages[]" multiple class="chrssen-select-pages" style="width: 100%; max-width: 400px; min-height: 150px;">
							<?php
							$pages = get_pages( [ 'post_status' => 'publish' ] );
							foreach ( $pages as $page ) {
								$selected = in_array( $page->ID, (array) $excluded_pages, true ) ? 'selected' : '';
								printf(
									'<option value="%d" %s>%s</option>',
									esc_attr( $page->ID ),
									esc_attr( $selected ),
									esc_html( $page->post_title )
								);
							}
							?>
						</select>
						<p class="description"><?php esc_html_e( 'Select pages where the popup should not appear. Hold Ctrl/Cmd to select multiple.', 'simple-exit-notifier' ); ?></p>
					</td>
				</tr>
			</table>
		</div>
		<?php
	}

	/**
	 * Render the preview panel.
	 *
	 * @since 2.0.0
	 *
	 * @return void
	 */
	private function render_preview(): void {
		$heading            = $this->get_option( 'heading' );
		$message            = $this->get_option( 'message' );
		$proceed_text       = $this->get_option( 'proceed_text' );
		$cancel_text        = $this->get_option( 'cancel_text' );
		$header_bg_color    = $this->get_option( 'header_bg_color' );
		$header_text_color  = $this->get_option( 'header_text_color' );
		$body_bg_color      = $this->get_option( 'body_bg_color' );
		$body_text_color    = $this->get_option( 'body_text_color' );
		$proceed_bg_color   = $this->get_option( 'proceed_bg_color' );
		$proceed_text_color = $this->get_option( 'proceed_text_color' );
		$cancel_bg_color    = $this->get_option( 'cancel_bg_color' );
		$cancel_text_color  = $this->get_option( 'cancel_text_color' );

		// Use translatable defaults for display.
		$heading      = ! empty( $heading ) ? $heading : __( 'Leaving Our Site', 'simple-exit-notifier' );
		$message      = ! empty( $message ) ? $message : __( 'You are about to leave our website. Do you want to proceed?', 'simple-exit-notifier' );
		$proceed_text = ! empty( $proceed_text ) ? $proceed_text : __( 'Proceed', 'simple-exit-notifier' );
		$cancel_text  = ! empty( $cancel_text ) ? $cancel_text : __( 'Cancel', 'simple-exit-notifier' );
		?>
		<div class="chrssen-preview-box postbox">
			<h2 class="hndle" style="text-align: center;"><?php esc_html_e( 'Preview', 'simple-exit-notifier' ); ?></h2>
			<div class="inside">
				<div id="chrssen-preview-modal">
					<div class="simple-exit-notifier-content" id="chrssen-preview-content" style="background: <?php echo esc_attr( $body_bg_color ); ?>; color: <?php echo esc_attr( $body_text_color ); ?>; box-shadow: 0 0 10px rgba(0, 0, 0, 0.5);">
						<div class="simple-exit-notifier-header" id="chrssen-preview-header" style="padding: 10px 20px; background: <?php echo esc_attr( $header_bg_color ); ?>; color: <?php echo esc_attr( $header_text_color ); ?>;">
							<h2 id="chrssen-preview-heading" style="color: <?php echo esc_attr( $header_text_color ); ?>;"><?php echo esc_html( $heading ); ?></h2>
						</div>
						<div class="simple-exit-notifier-message" style="padding: 20px 20px 0; color: <?php echo esc_attr( $body_text_color ); ?>;">
							<p id="chrssen-preview-message"><?php echo wp_kses_post( $message ); ?></p>
							<p id="chrssen-preview-external-link" style="text-align: center; display: none;">
								<?php esc_html_e( 'Visit: https://example.com', 'simple-exit-notifier' ); ?>
							</p>
						</div>
						<div class="simple-exit-notifier-actions" style="padding: 10px 20px 20px; text-align: center;">
							<a id="chrssen-preview-proceed" href="#" style="margin: 10px; background: <?php echo esc_attr( $proceed_bg_color ); ?>; color: <?php echo esc_attr( $proceed_text_color ); ?>; padding: 10px 20px; text-decoration: none; border-radius: 4px; display: inline-block;"><?php echo esc_html( $proceed_text ); ?></a>
							<button id="chrssen-preview-cancel" type="button" style="margin: 10px; background: <?php echo esc_attr( $cancel_bg_color ); ?>; color: <?php echo esc_attr( $cancel_text_color ); ?>; padding: 10px 20px; border: none; border-radius: 4px; cursor: pointer;"><?php echo esc_html( $cancel_text ); ?></button>
						</div>
					</div>
				</div>
				<p class="chrssen-preview-note"><em><?php esc_html_e( 'This is a live preview. Changes update as you type.', 'simple-exit-notifier' ); ?></em></p>
			</div>
		</div>
		<?php
	}
}
