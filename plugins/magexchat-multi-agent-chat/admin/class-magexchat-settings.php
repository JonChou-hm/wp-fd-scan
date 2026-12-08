<?php
/**
 * General plugin settings (admin).
 *
 * Registers and renders the **Settings** submenu: WooCommerce placement, analytics toggles,
 * and the uninstall data-removal preference. Not used for the floating widget screen
 * (see `Magexchat_Floating_Widget_Settings`).
 *
 * @package    Magexchat_Multi_Agent_Chat
 * @subpackage Admin
 * @since      1.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * General settings page handler.
 *
 * @since 1.0.0
 */
class Magexchat_Settings {

	/**
	 * Initialize the class and set up hooks.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		add_action( 'admin_init', array( $this, 'magexchat_register_floating_widget_settings' ) );
	}

	/**
	 * Register settings.
	 *
	 * @since 1.0.0
	 */
	public function magexchat_register_floating_widget_settings() {
		register_setting( 'magexchat_general_setting', 'magexchat_woocommerce_settings', array( $this, 'magexchat_sanitize_woocommerce_settings' ) );
		register_setting( 'magexchat_general_setting', 'magexchat_delete_data_on_uninstall', array( $this, 'magexchat_sanitize_delete_on_uninstall' ) );
	}

	/**
	 * Sanitize woocommerce settings.
	 *
	 * @since 1.0.0
	 * @param array $input Raw input values from the settings form.
	 * @return array Sanitized WooCommerce settings.
	 */
	public function magexchat_sanitize_woocommerce_settings( $input ) {

		if ( ! is_array( $input ) ) {
			return array();
		}

		$sanitized                             = array();
		$sanitized['magexchat_woocommerce_enabled']  = sanitize_text_field( $input['magexchat_woocommerce_enabled'] ?? '' );
		$sanitized['magexchat_woocommerce_position'] = sanitize_text_field( $input['magexchat_woocommerce_position'] ?? '' );

		if ( isset( $input['magexchat_woocommerce_selected_agents'] ) && is_array( $input['magexchat_woocommerce_selected_agents'] ) ) {
			$sanitized['magexchat_woocommerce_selected_agents'] = array_map( 'absint', $input['magexchat_woocommerce_selected_agents'] );
		} else {
			$sanitized['magexchat_woocommerce_selected_agents'] = array();
		}

		return $sanitized;
	}

	/**
	 * Sanitize uninstall preference.
	 *
	 * @since 1.0.0
	 * @param mixed $input Raw input value from the settings form.
	 * @return string '1' or '0' based on the sanitized input.
	 */
	public function magexchat_sanitize_delete_on_uninstall( $input ) {
		$val = sanitize_text_field( $input );
		return ( '1' === $val || 'on' === $val ) ? '1' : '0';
	}

	/**
	 * Render settings page.
	 *
	 * @since 1.0.0
	 */
	public function magexchat_render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die(
				esc_html__( 'You do not have permission to access this page.', 'magexchat-multi-agent-chat' )
			);
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Magexchat Settings', 'magexchat-multi-agent-chat' ); ?></h1>
			<h2 class="nav-tab-wrapper">
				<a href="#tab-woocommerce" class="nav-tab nav-tab-active"><?php esc_html_e( 'Woocommerce', 'magexchat-multi-agent-chat' ); ?></a>
			</h2>
			<form method="post" action="options.php">
				<?php settings_fields( 'magexchat_general_setting' ); ?>
				<div id="tab-woocommerce" class="magexchat-tab-content">
					<?php
					$woocommerce_settings        = get_option( 'magexchat_woocommerce_settings', array() );
					$woocommerce_enabled         = $woocommerce_settings['magexchat_woocommerce_enabled'] ?? 'off';
					$woocommerce_position        = $woocommerce_settings['magexchat_woocommerce_position'] ?? 'after-add-to-cart';
					$woocommerce_selected_agents = $woocommerce_settings['magexchat_woocommerce_selected_agents'] ?? '';
					?>
					<p class="woo-notice-message"><?php echo esc_html__( 'This functionality only works if you have WooCommerce installed and activated.', 'magexchat-multi-agent-chat' ); ?></p>
					<table class="form-table">
						<tr>
							<th scope="row"><label for="magexchat_woocommerce_enabled"><?php esc_html_e( 'Enabled', 'magexchat-multi-agent-chat' ); ?></label></th>
							<td>
								<label class="magexchat-switch">
									<input type="checkbox" name="magexchat_woocommerce_settings[magexchat_woocommerce_enabled]" id="magexchat_woocommerce_enabled" value="on" <?php checked( $woocommerce_enabled, 'on' ); ?>>
									<span class="magexchat-slider"></span>
								</label>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="magexchat_woocommerce_position"><?php esc_html_e( 'Position', 'magexchat-multi-agent-chat' ); ?></label></th>
							<td>
								<div class="magexchat-option-wrap">
									<label class="magexchat-option">
										<input
										type="radio"
										name="magexchat_woocommerce_settings[magexchat_woocommerce_position]"
										value="after-add-to-cart"
										<?php checked( $woocommerce_position, 'after-add-to-cart' ); ?>
										/>
										<img src="<?php echo esc_url( MAGEXCHAT_PLUGIN_URL . 'assets/images/after-add-to-cart.png' ); ?>" alt="<?php esc_attr_e( 'After Add to Cart', 'magexchat-multi-agent-chat' ); ?>" />
										<div class="magexchat-position-label"><?php esc_html_e( 'After Add to Cart Button', 'magexchat-multi-agent-chat' ); ?></div>
									</label>

								</div>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="magexchat_woocommerce_account"><?php esc_html_e( 'Select Accounts to display', 'magexchat-multi-agent-chat' ); ?></label></th>
							<td>
								<div class="select-agent-wrap">
									<div class="magexchat-search-agent">
										<input type="text" id="magexchat_agent_search" class="regular-text" autocomplete="off" placeholder="<?php echo esc_attr__( 'Search agent by name...', 'magexchat-multi-agent-chat' ); ?>" />
										<small><?php echo wp_kses_post( __( 'You can add new agents from <strong>Magexchat > Add New Agent</strong>', 'magexchat-multi-agent-chat' ) ); ?></small>
									</div>
									<div id="magexchat_search_results"></div>
								</div>
								<h3><?php esc_html_e( 'Selected Agents', 'magexchat-multi-agent-chat' ); ?></h3>
								<ul id="magexchat_selected_agents_list" class="magexchat-sortable ui-sortable">
									<?php
									if ( ! empty( $woocommerce_selected_agents ) ) {
										foreach ( $woocommerce_selected_agents as $agent_id ) {
											if ( get_post_status( $agent_id ) === 'publish' ) {
												$title      = get_the_title( $agent_id );
												$avatar     = get_post_meta( $agent_id, 'magexchat_avatar', true );
												$agent_dept = get_post_meta( $agent_id, 'magexchat_dept', true );
												$avatar     = $avatar ? esc_url( $avatar ) : MAGEXCHAT_PLUGIN_URL . 'assets/images/whatsapp-default.png';
												?>
												<li class="magexchat-agent-item" data-id="<?php echo esc_attr( $agent_id ); ?>">
													<img src="<?php echo esc_url( $avatar ); ?>" class="magexchat-avatar" />
													<div class="magexchat-agent-info">
														<span class="agent-name"><?php echo esc_html( $title ); ?></span>
														<?php if ( isset( $agent_dept ) && ! empty( $agent_dept ) ) { ?>
															<span class="agent-dept"><?php echo esc_attr( $agent_dept ); ?></span>
														<?php } ?>
														<?php
														$week_days          = Magexchat_Agent_Timing::magexchat_get_week_days_short();
														$agent_availability = Magexchat_Agent_Timing::magexchat_agent_weekday_availability( $agent_id );
														?>
														<div class="magexchat-agent-availability">
															<?php foreach ( $week_days as $key => $day ) { ?>
															<span class="<?php echo ( isset( $agent_availability[ $key ] ) && 1 === $agent_availability[ $key ] ) ? 'magexchat-online' : 'magexchat-offline'; ?>"><?php echo esc_attr( $day ); ?></span>
															<?php } ?>
															
														</div>
														<input type="hidden" name="magexchat_woocommerce_settings[magexchat_woocommerce_selected_agents][]" value="<?php echo esc_attr( $agent_id ); ?>" />
													</div>
													<div class="magexchat-agent-action">
														<a class="magexchat-btn-remove" title="<?php echo esc_attr__( 'Remove', 'magexchat-multi-agent-chat' ); ?>"></a>
													</div>
												</li>
												<?php
											}
										}
									} else {
										echo '<li class="magexchat-no-agent">' . esc_html__( 'No agents selected', 'magexchat-multi-agent-chat' ) . '</li>';
									}
									?>
								</ul>
							</td>
						</tr>
					</table>
				</div>
				<div class="magexchat-delete-section">
				<?php
					$delete_on_uninstall = get_option( 'magexchat_delete_data_on_uninstall', '0' );
				?>
					<h2><?php esc_html_e( 'Uninstall', 'magexchat-multi-agent-chat' ); ?></h2>
					<table class="form-table">
						<tr>
							<th scope="row"><label for="magexchat_delete_data_on_uninstall"><?php esc_html_e( 'Delete plugin data on uninstall', 'magexchat-multi-agent-chat' ); ?></label></th>
							<td>
								<label class="magexchat-switch">
									<input type="checkbox" name="magexchat_delete_data_on_uninstall" id="magexchat_delete_data_on_uninstall" value="1" <?php checked( $delete_on_uninstall, '1' ); ?> />
									<span class="magexchat-slider"></span>
								</label>
								<p class="description"><?php esc_html_e( 'When enabled, all plugin settings and created accounts will be permanently removed when the plugin is deleted.', 'magexchat-multi-agent-chat' ); ?></p>
							</td>
						</tr>
					</table>
				</div>
				<?php submit_button( esc_html__( 'Save Settings', 'magexchat-multi-agent-chat' ) ); ?>
			</form>
		</div>
		<?php
	}
}
