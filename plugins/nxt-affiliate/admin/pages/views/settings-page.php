<?php
// phpcs:ignoreFile WordPress.Files.FileName.InvalidClassFileName -- Project architecture uses controller/view filenames without class- prefixes.
/**
 * Settings page markup.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Settings_Page
 */
class NXTAF_Settings_Page {

	/**
	 * Render the settings page.
	 *
	 * @param array $view_data Settings view data.
	 * @return void
	 */
	public static function render( $view_data ) {
		$page_title       = isset( $view_data['page_title'] ) ? $view_data['page_title'] : __( 'Settings', 'nxt-affiliate' );
		$page_slug        = isset( $view_data['page_slug'] ) ? $view_data['page_slug'] : NXTAF_Config::get_settings_page_slug();
		$tabs             = isset( $view_data['tabs'] ) && is_array( $view_data['tabs'] ) ? $view_data['tabs'] : array();
		$active_tab       = isset( $view_data['active_tab'] ) ? $view_data['active_tab'] : 'general';
		$settings         = isset( $view_data['settings'] ) && is_array( $view_data['settings'] ) ? $view_data['settings'] : NXTAF_Config::get_settings_defaults();
		$settings_updated = ! empty( $view_data['settings_updated'] );
		$active_section   = isset( $view_data['active_section'] ) ? sanitize_key( (string) $view_data['active_section'] ) : '';
		$email_context    = isset( $view_data['email_context'] ) && is_array( $view_data['email_context'] ) ? $view_data['email_context'] : array();
		$admin_notice     = isset( $view_data['admin_notice'] ) && is_array( $view_data['admin_notice'] ) ? $view_data['admin_notice'] : array();
		$delete_all_data_on_uninstall = ! empty( $settings['delete_all_data_on_uninstall'] );
		$login_button_url = isset( $settings['login_button_url'] ) ? (string) $settings['login_button_url'] : '';
		$integration_rest_api_enabled = ! empty( $settings['integration_rest_api_enabled'] );
		$integration_query_endpoint   = rest_url( 'nxtaf/v1/contract/query' );
		$integration_command_endpoint = rest_url( 'nxtaf/v1/contract/command' );
		$affiliate_portal_page_id = isset( $settings['affiliate_portal_page_id'] ) ? absint( $settings['affiliate_portal_page_id'] ) : 0;
		$auto_enable_portal_on_approval = ! empty( $settings['auto_enable_portal_on_approval'] );
		$registration_access = isset( $settings['registration_access'] ) ? sanitize_key( (string) $settings['registration_access'] ) : 'anybody';
		$registration_access_modes = NXTAF_Config::get_registration_access_modes();
		$terms_page_id    = isset( $settings['terms_conditions_page_id'] ) ? absint( $settings['terms_conditions_page_id'] ) : 0;
		$enable_tracking  = ! empty( $settings['enable_coupon_tracking'] );
		$store_rejected   = ! empty( $settings['store_rejected_tracking_records'] );
		$winning_strategy = isset( $settings['winning_coupon_strategy'] ) ? sanitize_key( (string) $settings['winning_coupon_strategy'] ) : 'first_valid_affiliate_coupon';
		$retention_days   = isset( $settings['affiliate_trash_retention_days'] ) ? max( 1, absint( $settings['affiliate_trash_retention_days'] ) ) : 30;
		$auto_cleanup     = ! empty( $settings['affiliate_auto_cleanup_trashed'] );
		$strategies       = NXTAF_Config::get_tracking_winning_coupon_strategies();
		$enable_commission_generation = ! empty( $settings['enable_commission_generation'] );
		$commission_type              = isset( $settings['commission_type'] ) ? sanitize_key( (string) $settings['commission_type'] ) : 'percentage';
		$commission_value             = isset( $settings['commission_value'] ) ? (string) $settings['commission_value'] : '10.00';
		$commission_base              = isset( $settings['commission_base'] ) ? sanitize_key( (string) $settings['commission_base'] ) : 'discounted_product_subtotal_excl_shipping_tax';
		$commission_auto_approval_mode = isset( $settings['commission_auto_approval_mode'] ) ? sanitize_key( (string) $settings['commission_auto_approval_mode'] ) : 'completed_only';
		$commission_types             = NXTAF_Config::get_commission_types();
		$commission_bases             = NXTAF_Config::get_commission_base_options();
		$commission_auto_approval_modes = NXTAF_Config::get_commission_auto_approval_modes();
		?>
		<div class="wrap">
			<h1><?php echo esc_html( $page_title ); ?></h1>

			<?php if ( $settings_updated ) : ?>
				<div class="notice notice-success is-dismissible">
					<p><?php esc_html_e( 'Settings saved.', 'nxt-affiliate' ); ?></p>
				</div>
			<?php endif; ?>

			<?php if ( ! empty( $admin_notice['message'] ) ) : ?>
				<div class="notice notice-<?php echo esc_attr( 'error' === $admin_notice['type'] ? 'error' : 'success' ); ?> is-dismissible">
					<p><?php echo esc_html( $admin_notice['message'] ); ?></p>
				</div>
			<?php endif; ?>

			<h2 class="nav-tab-wrapper">
				<?php foreach ( $tabs as $tab_key => $tab_label ) : ?>
					<?php
					$tab_url = add_query_arg(
						array(
							'page' => $page_slug,
							'tab'  => $tab_key,
						),
						admin_url( 'admin.php' )
					);
					?>
					<a class="nav-tab <?php echo esc_attr( $active_tab === $tab_key ? 'nav-tab-active' : '' ); ?>" href="<?php echo esc_url( $tab_url ); ?>">
						<?php echo esc_html( $tab_label ); ?>
					</a>
				<?php endforeach; ?>
			</h2>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="nxtaf_save_settings" />
				<input type="hidden" name="nxtaf_settings_tab" value="<?php echo esc_attr( $active_tab ); ?>" />
				<input type="hidden" name="nxtaf_settings_section" value="<?php echo esc_attr( $active_section ); ?>" />
				<?php wp_nonce_field( 'nxtaf_save_settings', 'nxtaf_settings_nonce' ); ?>

				<?php if ( 'email' === $active_tab ) : ?>
					<div class="nxtaf-settings-email-shell">
						<?php if ( ! empty( $email_context['is_manage_view'] ) ) : ?>
							<?php self::render_email_manage_view( $page_slug, $email_context ); ?>
						<?php else : ?>
							<?php self::render_email_list_view( $page_slug, $email_context ); ?>
						<?php endif; ?>
					</div>
				<?php else : ?>
					<table class="form-table" role="presentation">
						<tbody>
							<?php if ( 'general' === $active_tab ) : ?>
							<tr>
								<th scope="row">
									<label for="nxtaf-login-button-url"><?php esc_html_e( 'Registration & Dashboard Login URL', 'nxt-affiliate' ); ?></label>
								</th>
								<td>
									<input
										type="text"
										id="nxtaf-login-button-url"
										name="nxtaf_settings[login_button_url]"
										value="<?php echo esc_attr( $login_button_url ); ?>"
										class="regular-text code"
										placeholder="<?php echo esc_attr( '/login/' ); ?>"
									/>
									<p class="description"><?php esc_html_e( 'Enter a same-domain full URL or a root-relative path like /login/. Leave empty to use the default WordPress login page.', 'nxt-affiliate' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Enable Integration REST API', 'nxt-affiliate' ); ?></th>
								<td>
									<input type="hidden" name="nxtaf_settings[integration_rest_api_enabled]" value="0" />
									<label for="nxtaf-integration-rest-api-enabled">
										<input
											type="checkbox"
											id="nxtaf-integration-rest-api-enabled"
											name="nxtaf_settings[integration_rest_api_enabled]"
											value="1"
											<?php checked( $integration_rest_api_enabled ); ?>
										/>
										<?php esc_html_e( 'Expose authenticated NXT Affiliate integration endpoints for external systems.', 'nxt-affiliate' ); ?>
									</label>
									<p class="description"><?php esc_html_e( 'External requests must authenticate with WordPress and have the Affiliate management capability. A dedicated admin user with a WordPress Application Password is the recommended setup for server-to-server integrations.', 'nxt-affiliate' ); ?></p>
									<?php if ( $integration_rest_api_enabled ) : ?>
										<p class="description">
											<?php esc_html_e( 'Query endpoint:', 'nxt-affiliate' ); ?>
											<code><?php echo esc_html( $integration_query_endpoint ); ?></code>
										</p>
										<p class="description">
											<?php esc_html_e( 'Command endpoint:', 'nxt-affiliate' ); ?>
											<code><?php echo esc_html( $integration_command_endpoint ); ?></code>
										</p>
									<?php endif; ?>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Delete Data on Uninstall', 'nxt-affiliate' ); ?></th>
								<td>
									<input type="hidden" name="nxtaf_settings[delete_all_data_on_uninstall]" value="0" />
									<label for="nxtaf-delete-all-data-on-uninstall">
										<input
											type="checkbox"
											id="nxtaf-delete-all-data-on-uninstall"
											name="nxtaf_settings[delete_all_data_on_uninstall]"
											value="1"
											<?php checked( $delete_all_data_on_uninstall ); ?>
										/>
										<?php esc_html_e( 'Delete all NXT Affiliate and NXT Affiliate Pro data when uninstalling the free plugin.', 'nxt-affiliate' ); ?>
									</label>
									<p class="description"><?php esc_html_e( 'When enabled, uninstalling the free plugin removes plugin tables, settings, user preferences, scheduled hooks, and Pro referral/license tables too. Uninstalling the Pro plugin alone does not remove Pro tables.', 'nxt-affiliate' ); ?></p>
								</td>
							</tr>
							<?php elseif ( 'affiliate_management' === $active_tab ) : ?>
							<tr>
								<th scope="row">
									<label for="nxtaf-affiliate-trash-retention-days"><?php esc_html_e( 'Trash Retention Days', 'nxt-affiliate' ); ?></label>
								</th>
								<td>
									<input
										type="number"
										min="1"
										step="1"
										id="nxtaf-affiliate-trash-retention-days"
										name="nxtaf_settings[affiliate_trash_retention_days]"
										value="<?php echo esc_attr( (string) $retention_days ); ?>"
										class="small-text"
									/>
									<p class="description"><?php esc_html_e( 'Number of days to keep trashed affiliates before permanent deletion.', 'nxt-affiliate' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Auto Cleanup Trashed Affiliates', 'nxt-affiliate' ); ?></th>
								<td>
									<input type="hidden" name="nxtaf_settings[affiliate_auto_cleanup_trashed]" value="0" />
									<label for="nxtaf-affiliate-auto-cleanup-trashed">
										<input
											type="checkbox"
											id="nxtaf-affiliate-auto-cleanup-trashed"
											name="nxtaf_settings[affiliate_auto_cleanup_trashed]"
											value="1"
											<?php checked( $auto_cleanup ); ?>
										/>
										<?php esc_html_e( 'Automatically permanently delete trashed affiliates after the retention period.', 'nxt-affiliate' ); ?>
									</label>
								</td>
							</tr>
						<?php elseif ( 'tracking' === $active_tab ) : ?>
							<tr>
								<th scope="row"><?php esc_html_e( 'Enable Coupon Tracking', 'nxt-affiliate' ); ?></th>
								<td>
									<input type="hidden" name="nxtaf_settings[enable_coupon_tracking]" value="0" />
									<label for="nxtaf-enable-coupon-tracking">
										<input
											type="checkbox"
											id="nxtaf-enable-coupon-tracking"
											name="nxtaf_settings[enable_coupon_tracking]"
											value="1"
											<?php checked( $enable_tracking ); ?>
										/>
										<?php esc_html_e( 'Track WooCommerce order attributions from affiliate-linked coupons.', 'nxt-affiliate' ); ?>
									</label>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Store Rejected Tracking Records', 'nxt-affiliate' ); ?></th>
								<td>
									<input type="hidden" name="nxtaf_settings[store_rejected_tracking_records]" value="0" />
									<label for="nxtaf-store-rejected-tracking-records">
										<input
											type="checkbox"
											id="nxtaf-store-rejected-tracking-records"
											name="nxtaf_settings[store_rejected_tracking_records]"
											value="1"
											<?php checked( $store_rejected ); ?>
											<?php disabled( ! $enable_tracking ); ?>
										/>
										<?php esc_html_e( 'Store rejected coupon attribution attempts for support, debugging, and future audit history.', 'nxt-affiliate' ); ?>
									</label>
								</td>
							</tr>
							<tr>
								<th scope="row">
									<label for="nxtaf-winning-coupon-strategy"><?php esc_html_e( 'Winning Coupon Strategy', 'nxt-affiliate' ); ?></label>
								</th>
								<td>
									<select id="nxtaf-winning-coupon-strategy" name="nxtaf_settings[winning_coupon_strategy]">
										<?php foreach ( $strategies as $strategy_key => $strategy_label ) : ?>
											<option value="<?php echo esc_attr( $strategy_key ); ?>" <?php selected( $winning_strategy, $strategy_key ); ?>>
												<?php echo esc_html( $strategy_label ); ?>
											</option>
										<?php endforeach; ?>
									</select>
									<p class="description"><?php esc_html_e( 'Free uses the first valid affiliate coupon found on the order.', 'nxt-affiliate' ); ?></p>
								</td>
							</tr>
						<?php elseif ( 'commissions' === $active_tab ) : ?>
							<tr>
								<th scope="row"><?php esc_html_e( 'Enable Commission Generation', 'nxt-affiliate' ); ?></th>
								<td>
									<input type="hidden" name="nxtaf_settings[enable_commission_generation]" value="0" />
									<label for="nxtaf-enable-commission-generation">
										<input
											type="checkbox"
											id="nxtaf-enable-commission-generation"
											name="nxtaf_settings[enable_commission_generation]"
											value="1"
											<?php checked( $enable_commission_generation ); ?>
										/>
										<?php esc_html_e( 'Generate affiliate commissions from valid tracked coupon attributions.', 'nxt-affiliate' ); ?>
									</label>
								</td>
							</tr>
							<tr>
								<th scope="row">
									<label for="nxtaf-commission-type"><?php esc_html_e( 'Commission Type', 'nxt-affiliate' ); ?></label>
								</th>
								<td>
									<select id="nxtaf-commission-type" name="nxtaf_settings[commission_type]">
										<?php foreach ( $commission_types as $commission_type_key => $commission_type_label ) : ?>
											<option value="<?php echo esc_attr( $commission_type_key ); ?>" <?php selected( $commission_type, $commission_type_key ); ?>>
												<?php echo esc_html( $commission_type_label ); ?>
											</option>
										<?php endforeach; ?>
									</select>
								</td>
							</tr>
							<tr>
								<th scope="row">
									<label for="nxtaf-commission-value"><?php esc_html_e( 'Commission Value', 'nxt-affiliate' ); ?></label>
								</th>
								<td>
									<input
										type="number"
										min="0"
										step="0.01"
										<?php if ( 'percentage' === $commission_type ) : ?>
											max="100"
										<?php endif; ?>
										id="nxtaf-commission-value"
										name="nxtaf_settings[commission_value]"
										value="<?php echo esc_attr( $commission_value ); ?>"
										class="regular-text"
										data-percentage-max="100"
									/>
									<p class="description"><?php esc_html_e( 'Use a fixed amount or percentage rate depending on the selected commission type.', 'nxt-affiliate' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row">
									<label for="nxtaf-commission-base"><?php esc_html_e( 'Commission Base', 'nxt-affiliate' ); ?></label>
								</th>
								<td>
									<select id="nxtaf-commission-base" name="nxtaf_settings[commission_base]">
										<?php foreach ( $commission_bases as $commission_base_key => $commission_base_label ) : ?>
											<option value="<?php echo esc_attr( $commission_base_key ); ?>" <?php selected( $commission_base, $commission_base_key ); ?>>
												<?php echo esc_html( $commission_base_label ); ?>
											</option>
										<?php endforeach; ?>
									</select>
								</td>
							</tr>
							<tr>
								<th scope="row">
									<label for="nxtaf-commission-auto-approval-mode"><?php esc_html_e( 'Auto-approve commission when order status reaches', 'nxt-affiliate' ); ?></label>
								</th>
								<td>
									<select id="nxtaf-commission-auto-approval-mode" name="nxtaf_settings[commission_auto_approval_mode]">
										<?php foreach ( $commission_auto_approval_modes as $commission_auto_approval_mode_key => $commission_auto_approval_mode_label ) : ?>
											<option value="<?php echo esc_attr( $commission_auto_approval_mode_key ); ?>" <?php selected( $commission_auto_approval_mode, $commission_auto_approval_mode_key ); ?>>
												<?php echo esc_html( $commission_auto_approval_mode_label ); ?>
											</option>
										<?php endforeach; ?>
									</select>
									<p class="description"><?php esc_html_e( 'Commissions start as pending. Choose when they should auto-approve based on the WooCommerce order status.', 'nxt-affiliate' ); ?></p>
								</td>
							</tr>
						<?php elseif ( self::render_custom_tab_rows( $active_tab, $settings, $view_data ) ) : ?>
						<?php else : ?>
							<tr>
								<th scope="row">
									<label for="nxtaf-registration-access"><?php esc_html_e( 'Allow to Register for Affiliate Program', 'nxt-affiliate' ); ?></label>
								</th>
								<td>
									<select id="nxtaf-registration-access" name="nxtaf_settings[registration_access]">
										<?php foreach ( $registration_access_modes as $registration_access_key => $registration_access_label ) : ?>
											<option value="<?php echo esc_attr( $registration_access_key ); ?>" <?php selected( $registration_access, $registration_access_key ); ?>>
												<?php echo esc_html( $registration_access_label ); ?>
											</option>
										<?php endforeach; ?>
									</select>
									<p class="description"><?php esc_html_e( 'Choose whether anyone can apply, only logged-in users can apply, or the registration shortcode should stay disabled.', 'nxt-affiliate' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row">
									<label for="nxtaf-affiliate-portal-page-id"><?php esc_html_e( 'Affiliate Portal Page', 'nxt-affiliate' ); ?></label>
								</th>
								<td>
									<?php
									// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Safe core-generated markup from wp_dropdown_pages().
									echo wp_dropdown_pages(
										array(
											'name'              => 'nxtaf_settings[affiliate_portal_page_id]',
											'id'                => 'nxtaf-affiliate-portal-page-id',
											'selected'          => $affiliate_portal_page_id,
											'echo'              => 0,
											'show_option_none'  => __( 'Select a page', 'nxt-affiliate' ),
											'option_none_value' => '0',
										)
									);
									?>
									<p class="description"><?php esc_html_e( 'Choose the page that contains the affiliate portal shortcode. This page is used for portal links shown in registration states and notifications.', 'nxt-affiliate' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Auto Enable Portal on Approval', 'nxt-affiliate' ); ?></th>
								<td>
									<input type="hidden" name="nxtaf_settings[auto_enable_portal_on_approval]" value="0" />
									<label for="nxtaf-auto-enable-portal-on-approval">
										<input
											type="checkbox"
											id="nxtaf-auto-enable-portal-on-approval"
											name="nxtaf_settings[auto_enable_portal_on_approval]"
											value="1"
											<?php checked( $auto_enable_portal_on_approval ); ?>
										/>
										<?php esc_html_e( 'Automatically enable affiliate portal access when an application is approved.', 'nxt-affiliate' ); ?>
									</label>
									<p class="description"><?php esc_html_e( 'When enabled, newly created affiliates from approved applications get portal status Enabled. Existing matched affiliates only auto-enable when their current portal status is Pending.', 'nxt-affiliate' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row">
									<label for="nxtaf-terms-conditions-page-id"><?php esc_html_e( 'Terms and Conditions Page', 'nxt-affiliate' ); ?></label>
								</th>
								<td>
									<?php
									// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Safe core-generated markup from wp_dropdown_pages().
									echo wp_dropdown_pages(
										array(
											'name'     => 'nxtaf_settings[terms_conditions_page_id]',
											'id'       => 'nxtaf-terms-conditions-page-id',
											'selected' => $terms_page_id,
											'echo'     => 0,
											'show_option_none' => __( 'Select a page', 'nxt-affiliate' ),
											'option_none_value' => '0',
										)
									);
									?>
									<p class="description"><?php esc_html_e( 'This page is used for the consent link in the affiliate registration form.', 'nxt-affiliate' ); ?></p>
								</td>
							</tr>
							<?php endif; ?>
						</tbody>
					</table>
				<?php endif; ?>

				<?php if ( 'email' === $active_tab ) : ?>
					<?php self::render_email_form_actions( $email_context ); ?>
				<?php else : ?>
					<?php submit_button( __( 'Save Settings', 'nxt-affiliate' ) ); ?>
				<?php endif; ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Render custom settings tab rows injected by add-ons.
	 *
	 * @param string $active_tab Active tab key.
	 * @param array  $settings Current settings.
	 * @param array  $view_data Full view data.
	 * @return bool
	 */
	protected static function render_custom_tab_rows( $active_tab, $settings, $view_data ) {
		$active_tab   = sanitize_key( (string) $active_tab );
		$core_tabs    = array( 'general', 'registration', 'tracking', 'commissions', 'affiliate_management', 'email' );
		$settings     = is_array( $settings ) ? $settings : array();
		$view_data    = is_array( $view_data ) ? $view_data : array();
		$has_specific = has_action( 'nxtaf_settings_render_tab_' . $active_tab );
		$has_generic  = has_action( 'nxtaf_settings_render_custom_tab' );

		if ( '' === $active_tab || in_array( $active_tab, $core_tabs, true ) || ( ! $has_specific && ! $has_generic ) ) {
			return false;
		}

		ob_start();

		if ( $has_specific ) {
			do_action( 'nxtaf_settings_render_tab_' . $active_tab, $settings, $view_data );
		}

		if ( $has_generic ) {
			do_action( 'nxtaf_settings_render_custom_tab', $active_tab, $settings, $view_data );
		}

		$output = trim( (string) ob_get_clean() );

		if ( '' === $output ) {
			return false;
		}

		echo $output; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Custom-tab render callbacks are responsible for escaping their own markup.
		return true;
	}

	/**
	 * Render the Email tab overview.
	 *
	 * @param string $page_slug Page slug.
	 * @param array  $email_context Email context.
	 * @return void
	 */
	protected static function render_email_list_view( $page_slug, $email_context ) {
		$rows   = isset( $email_context['rows'] ) && is_array( $email_context['rows'] ) ? $email_context['rows'] : array();
		$global = isset( $email_context['global'] ) && is_array( $email_context['global'] ) ? $email_context['global'] : array();
		?>
		<div class="nxtaf-settings-email-list">
			<p class="description"><?php esc_html_e( 'Email notifications are configured per event below. Click Manage to customize the subject, heading, body, recipients, preview, and test send for one notification.', 'nxt-affiliate' ); ?></p>
			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Enabled', 'nxt-affiliate' ); ?></th>
						<th><?php esc_html_e( 'Email', 'nxt-affiliate' ); ?></th>
						<th><?php esc_html_e( 'Content Type', 'nxt-affiliate' ); ?></th>
						<th><?php esc_html_e( 'Recipient', 'nxt-affiliate' ); ?></th>
						<th><?php esc_html_e( 'Manage', 'nxt-affiliate' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $rows as $row ) : ?>
						<tr>
							<td><?php echo ! empty( $row['enabled'] ) ? '&#10003;' : '&ndash;'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static symbols only. ?></td>
							<td>
								<strong><?php echo esc_html( isset( $row['label'] ) ? $row['label'] : '' ); ?></strong>
								<?php if ( ! empty( $row['description'] ) ) : ?>
									<div class="description"><?php echo esc_html( $row['description'] ); ?></div>
								<?php endif; ?>
							</td>
							<td><?php echo esc_html( isset( $row['content_type_label'] ) ? $row['content_type_label'] : '' ); ?></td>
							<td><?php echo esc_html( isset( $row['recipient_mode_label'] ) ? $row['recipient_mode_label'] : '' ); ?></td>
							<td>
								<a
									class="button"
									href="<?php echo esc_url( add_query_arg( array( 'page' => $page_slug, 'tab' => 'email', 'section' => isset( $row['key'] ) ? $row['key'] : '' ), admin_url( 'admin.php' ) ) ); ?>"
								>
									<?php esc_html_e( 'Manage', 'nxt-affiliate' ); ?>
								</a>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>

		<div class="nxtaf-settings-email-global">
			<?php
			$logo_url                = isset( $global['logo_url'] ) ? $global['logo_url'] : '';
			$logo_width              = isset( $global['logo_width'] ) ? absint( $global['logo_width'] ) : 50;
			$header_align            = isset( $global['header_alignment'] ) ? $global['header_alignment'] : 'center';
			$font_family             = isset( $global['font_family'] ) ? $global['font_family'] : 'helvetica';
			$logo_has_image          = '' !== $logo_url;
			$logo_image_hidden_attr  = $logo_has_image ? '' : ' hidden="hidden"';
			$logo_text_hidden_attr   = $logo_has_image ? ' hidden="hidden"' : '';
			?>
			<h2><?php esc_html_e( 'Email Sender Options', 'nxt-affiliate' ); ?></h2>
			<table class="form-table" role="presentation">
				<tbody>
					<tr>
						<th scope="row"><?php esc_html_e( 'Enable Email Notifications', 'nxt-affiliate' ); ?></th>
						<td>
							<input type="hidden" name="nxtaf_settings[notifications][email][global][enabled]" value="0" />
							<label for="nxtaf-email-global-enabled">
								<input type="checkbox" id="nxtaf-email-global-enabled" name="nxtaf_settings[notifications][email][global][enabled]" value="1" <?php checked( ! empty( $global['enabled'] ) ); ?> />
								<?php esc_html_e( 'Allow NXT Affiliate to send email notifications.', 'nxt-affiliate' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="nxtaf-email-from-name"><?php esc_html_e( '"From" name', 'nxt-affiliate' ); ?></label>
						</th>
						<td>
							<input type="text" id="nxtaf-email-from-name" name="nxtaf_settings[notifications][email][global][from_name]" value="<?php echo esc_attr( isset( $global['from_name'] ) ? $global['from_name'] : '' ); ?>" class="regular-text" />
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="nxtaf-email-from-address"><?php esc_html_e( '"From" address', 'nxt-affiliate' ); ?></label>
						</th>
						<td>
							<input type="email" id="nxtaf-email-from-address" name="nxtaf_settings[notifications][email][global][from_address]" value="<?php echo esc_attr( isset( $global['from_address'] ) ? $global['from_address'] : '' ); ?>" class="regular-text" />
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="nxtaf-email-reply-to"><?php esc_html_e( 'Reply-to address', 'nxt-affiliate' ); ?></label>
						</th>
						<td>
							<input type="email" id="nxtaf-email-reply-to" name="nxtaf_settings[notifications][email][global][reply_to_address]" value="<?php echo esc_attr( isset( $global['reply_to_address'] ) ? $global['reply_to_address'] : '' ); ?>" class="regular-text" />
						</td>
					</tr>
				</tbody>
			</table>

			<h2><?php esc_html_e( 'Email Template', 'nxt-affiliate' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Customize the email template and preview it below.', 'nxt-affiliate' ); ?></p>
			<table class="form-table" role="presentation">
				<tbody>
					<tr>
						<th scope="row">
							<label for="nxtaf-email-content-type"><?php esc_html_e( 'Content Type', 'nxt-affiliate' ); ?></label>
						</th>
						<td>
							<select id="nxtaf-email-content-type" name="nxtaf_settings[notifications][email][global][content_type]">
								<?php foreach ( NXTAF_Config::get_notification_email_content_types() as $content_type_key => $content_type_label ) : ?>
									<option value="<?php echo esc_attr( $content_type_key ); ?>" <?php selected( isset( $global['content_type'] ) ? $global['content_type'] : 'text/html', $content_type_key ); ?>><?php echo esc_html( $content_type_label ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Logo', 'nxt-affiliate' ); ?></th>
						<td>
							<input type="hidden" id="nxtaf-email-logo-url" name="nxtaf_settings[notifications][email][global][logo_url]" value="<?php echo esc_attr( $logo_url ); ?>" />
							<div class="nxtaf-settings-email-logo-picker" data-logo-picker>
								<div id="nxtaf-email-logo-preview" class="nxtaf-settings-email-logo-preview <?php echo esc_attr( $logo_has_image ? 'has-image' : '' ); ?>">
									<img src="<?php echo esc_url( $logo_url ); ?>" alt=""<?php echo $logo_image_hidden_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static attribute string. ?> />
									<span class="nxtaf-settings-email-logo-placeholder"<?php echo $logo_text_hidden_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static attribute string. ?>><?php esc_html_e( 'Upload logo', 'nxt-affiliate' ); ?></span>
								</div>
								<div class="nxtaf-settings-email-logo-actions">
									<button
										type="button"
										class="button"
										data-logo-upload
										data-target-input="nxtaf-email-logo-url"
										data-target-preview="nxtaf-email-logo-preview"
									>
										<?php esc_html_e( 'Upload Logo', 'nxt-affiliate' ); ?>
									</button>
									<button
										type="button"
										class="button button-link-delete"
										data-logo-remove
										data-target-input="nxtaf-email-logo-url"
										data-target-preview="nxtaf-email-logo-preview"
										<?php disabled( ! $logo_has_image ); ?>
									>
										<?php esc_html_e( 'Remove Logo', 'nxt-affiliate' ); ?>
									</button>
								</div>
							</div>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="nxtaf-email-logo-width"><?php esc_html_e( 'Logo width (px)', 'nxt-affiliate' ); ?></label>
						</th>
						<td>
							<input type="number" min="40" max="600" step="1" id="nxtaf-email-logo-width" name="nxtaf_settings[notifications][email][global][logo_width]" value="<?php echo esc_attr( (string) $logo_width ); ?>" class="small-text" />
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="nxtaf-email-header-alignment"><?php esc_html_e( 'Header alignment', 'nxt-affiliate' ); ?></label>
						</th>
						<td>
							<select id="nxtaf-email-header-alignment" name="nxtaf_settings[notifications][email][global][header_alignment]">
								<?php foreach ( NXTAF_Config::get_notification_email_header_alignments() as $alignment_key => $alignment_label ) : ?>
									<option value="<?php echo esc_attr( $alignment_key ); ?>" <?php selected( $header_align, $alignment_key ); ?>><?php echo esc_html( $alignment_label ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="nxtaf-email-font-family"><?php esc_html_e( 'Font family', 'nxt-affiliate' ); ?></label>
						</th>
						<td>
							<select id="nxtaf-email-font-family" name="nxtaf_settings[notifications][email][global][font_family]">
								<?php foreach ( NXTAF_Config::get_notification_email_font_families() as $font_family_key => $font_family_label ) : ?>
									<option value="<?php echo esc_attr( $font_family_key ); ?>" <?php selected( $font_family, $font_family_key ); ?>><?php echo esc_html( $font_family_label ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="nxtaf-email-accent-color"><?php esc_html_e( 'Accent', 'nxt-affiliate' ); ?></label>
						</th>
						<td>
							<input type="text" id="nxtaf-email-accent-color" class="nxtaf-color-picker" data-default-color="#2271b1" name="nxtaf_settings[notifications][email][global][accent_color]" value="<?php echo esc_attr( isset( $global['accent_color'] ) ? $global['accent_color'] : '#2271b1' ); ?>" />
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="nxtaf-email-background-color"><?php esc_html_e( 'Email background', 'nxt-affiliate' ); ?></label>
						</th>
						<td>
							<input type="text" id="nxtaf-email-background-color" class="nxtaf-color-picker" data-default-color="#f6f7f7" name="nxtaf_settings[notifications][email][global][background_color]" value="<?php echo esc_attr( isset( $global['background_color'] ) ? $global['background_color'] : '#f6f7f7' ); ?>" />
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="nxtaf-email-body-background-color"><?php esc_html_e( 'Content background', 'nxt-affiliate' ); ?></label>
						</th>
						<td>
							<input type="text" id="nxtaf-email-body-background-color" class="nxtaf-color-picker" data-default-color="#ffffff" name="nxtaf_settings[notifications][email][global][body_background_color]" value="<?php echo esc_attr( isset( $global['body_background_color'] ) ? $global['body_background_color'] : '#ffffff' ); ?>" />
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="nxtaf-email-text-color"><?php esc_html_e( 'Heading & text', 'nxt-affiliate' ); ?></label>
						</th>
						<td>
							<input type="text" id="nxtaf-email-text-color" class="nxtaf-color-picker" data-default-color="#1d2327" name="nxtaf_settings[notifications][email][global][text_color]" value="<?php echo esc_attr( isset( $global['text_color'] ) ? $global['text_color'] : '#1d2327' ); ?>" />
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="nxtaf-email-footer-text"><?php esc_html_e( 'Footer text', 'nxt-affiliate' ); ?></label>
						</th>
						<td>
							<textarea id="nxtaf-email-footer-text" name="nxtaf_settings[notifications][email][global][footer_text]" rows="4"><?php echo esc_textarea( isset( $global['footer_text'] ) ? $global['footer_text'] : '' ); ?></textarea>
						</td>
					</tr>
				</tbody>
			</table>
		</div>
		<?php self::render_json_data_script( 'nxtaf-email-global-defaults', isset( $email_context['global_defaults'] ) ? $email_context['global_defaults'] : array() ); ?>
		<?php
	}

	/**
	 * Render one Email manage screen.
	 *
	 * @param string $page_slug Page slug.
	 * @param array  $email_context Email context.
	 * @return void
	 */
	protected static function render_email_manage_view( $page_slug, $email_context ) {
		$current_event       = isset( $email_context['current_event'] ) && is_array( $email_context['current_event'] ) ? $email_context['current_event'] : array();
		$event_settings      = isset( $email_context['event_settings'] ) && is_array( $email_context['event_settings'] ) ? $email_context['event_settings'] : array();
		$event_defaults      = isset( $email_context['event_defaults'] ) && is_array( $email_context['event_defaults'] ) ? $email_context['event_defaults'] : array();
		$preview             = isset( $email_context['preview'] ) && is_array( $email_context['preview'] ) ? $email_context['preview'] : array();
		$preview_data        = isset( $email_context['preview_data'] ) && is_array( $email_context['preview_data'] ) ? $email_context['preview_data'] : array();
		$recipient_modes     = isset( $email_context['recipient_modes'] ) && is_array( $email_context['recipient_modes'] ) ? $email_context['recipient_modes'] : array();
		$placeholder_catalog = isset( $email_context['placeholder_catalog'] ) && is_array( $email_context['placeholder_catalog'] ) ? $email_context['placeholder_catalog'] : array();
		$event_key           = isset( $current_event['key'] ) ? $current_event['key'] : '';
		$body_editor_id      = 'nxtaf-email-event-body-' . sanitize_key( (string) $event_key );
		$recipient_mode      = isset( $event_settings['recipient_mode'] ) ? (string) $event_settings['recipient_mode'] : '';
		$custom_enabled      = false !== strpos( $recipient_mode, 'custom' );
		$back_url            = add_query_arg( array( 'page' => $page_slug, 'tab' => 'email' ), admin_url( 'admin.php' ) );
		$test_url            = '' !== $event_key
			? wp_nonce_url(
				add_query_arg(
					array(
						'action'                      => 'nxtaf_send_test_notification_email',
						'nxtaf_notification_event_key' => $event_key,
					),
					admin_url( 'admin-post.php' )
				),
				'nxtaf_send_test_notification_email',
				'nxtaf_test_notification_nonce'
			)
			: '';
		?>
		<div class="nxtaf-settings-email-manage" data-preview-source="nxtaf-email-preview-data" data-body-editor-id="<?php echo esc_attr( $body_editor_id ); ?>">
			<p><a href="<?php echo esc_url( $back_url ); ?>">&larr; <?php esc_html_e( 'Back to Email Notifications', 'nxt-affiliate' ); ?></a></p>
			<h2><?php echo esc_html( isset( $current_event['label'] ) ? $current_event['label'] : __( 'Email Notification', 'nxt-affiliate' ) ); ?></h2>
			<?php if ( ! empty( $current_event['description'] ) ) : ?>
				<p class="description"><?php echo esc_html( $current_event['description'] ); ?></p>
			<?php endif; ?>

			<table class="form-table" role="presentation">
				<tbody>
					<tr>
						<th scope="row"><?php esc_html_e( 'Enable This Email', 'nxt-affiliate' ); ?></th>
						<td>
							<input type="hidden" name="nxtaf_settings[notifications][email][events][<?php echo esc_attr( $event_key ); ?>][enabled]" value="0" />
							<label for="nxtaf-email-event-enabled">
								<input type="checkbox" id="nxtaf-email-event-enabled" name="nxtaf_settings[notifications][email][events][<?php echo esc_attr( $event_key ); ?>][enabled]" value="1" <?php checked( ! empty( $event_settings['enabled'] ) ); ?> />
								<?php esc_html_e( 'Send this email when the matching event is triggered.', 'nxt-affiliate' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="nxtaf-email-event-recipient-mode"><?php esc_html_e( 'Recipient Mode', 'nxt-affiliate' ); ?></label>
						</th>
						<td>
							<select id="nxtaf-email-event-recipient-mode" name="nxtaf_settings[notifications][email][events][<?php echo esc_attr( $event_key ); ?>][recipient_mode]" data-custom-recipient-toggle="nxtaf-email-event-custom-recipients">
								<?php foreach ( $recipient_modes as $recipient_mode_key => $recipient_mode_label ) : ?>
									<option value="<?php echo esc_attr( $recipient_mode_key ); ?>" <?php selected( $recipient_mode, $recipient_mode_key ); ?>><?php echo esc_html( $recipient_mode_label ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="nxtaf-email-event-custom-recipients"><?php esc_html_e( 'Custom Recipients', 'nxt-affiliate' ); ?></label>
						</th>
						<td>
							<input type="text" id="nxtaf-email-event-custom-recipients" name="nxtaf_settings[notifications][email][events][<?php echo esc_attr( $event_key ); ?>][custom_recipients]" value="<?php echo esc_attr( isset( $event_settings['custom_recipients'] ) ? $event_settings['custom_recipients'] : '' ); ?>" <?php disabled( ! $custom_enabled ); ?> />
							<p class="description"><?php esc_html_e( 'Comma-separated email addresses. This field is available only when the selected recipient mode supports custom recipients.', 'nxt-affiliate' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="nxtaf-email-event-subject"><?php esc_html_e( 'Subject', 'nxt-affiliate' ); ?></label>
						</th>
						<td>
							<input type="text" id="nxtaf-email-event-subject" name="nxtaf_settings[notifications][email][events][<?php echo esc_attr( $event_key ); ?>][subject_template]" value="<?php echo esc_attr( isset( $event_settings['subject_template'] ) ? $event_settings['subject_template'] : '' ); ?>" />
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="nxtaf-email-event-heading"><?php esc_html_e( 'Heading', 'nxt-affiliate' ); ?></label>
						</th>
						<td>
							<input type="text" id="nxtaf-email-event-heading" name="nxtaf_settings[notifications][email][events][<?php echo esc_attr( $event_key ); ?>][heading_template]" value="<?php echo esc_attr( isset( $event_settings['heading_template'] ) ? $event_settings['heading_template'] : '' ); ?>" />
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="<?php echo esc_attr( $body_editor_id ); ?>"><?php esc_html_e( 'Body', 'nxt-affiliate' ); ?></label>
						</th>
						<td>
							<p class="description"><?php esc_html_e( 'Use the Visual or Text editor to compose the notification body. The preview below updates from your current edits.', 'nxt-affiliate' ); ?></p>
							<?php
							wp_editor(
								isset( $event_settings['body_template'] ) ? (string) $event_settings['body_template'] : '',
								$body_editor_id,
								array(
									'textarea_name' => 'nxtaf_settings[notifications][email][events][' . sanitize_key( (string) $event_key ) . '][body_template]',
									'textarea_rows' => 12,
									'media_buttons' => false,
									'teeny'         => false,
									'quicktags'     => true,
								)
							);
							?>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="nxtaf-email-event-additional"><?php esc_html_e( 'Additional Content', 'nxt-affiliate' ); ?></label>
						</th>
						<td>
							<textarea id="nxtaf-email-event-additional" name="nxtaf_settings[notifications][email][events][<?php echo esc_attr( $event_key ); ?>][additional_content]" rows="4"><?php echo esc_textarea( isset( $event_settings['additional_content'] ) ? $event_settings['additional_content'] : '' ); ?></textarea>
						</td>
					</tr>
				</tbody>
			</table>

			<?php if ( ! empty( $placeholder_catalog ) ) : ?>
				<div class="nxtaf-settings-email-placeholders">
					<h3><?php esc_html_e( 'Available Placeholders', 'nxt-affiliate' ); ?></h3>
					<div class="nxtaf-settings-email-placeholder-grid">
						<?php foreach ( $placeholder_catalog as $placeholder_key => $placeholder_label ) : ?>
							<div class="nxtaf-settings-email-placeholder">
								<code>{<?php echo esc_html( $placeholder_key ); ?>}</code>
								<span><?php echo esc_html( $placeholder_label ); ?></span>
							</div>
						<?php endforeach; ?>
					</div>
				</div>
			<?php endif; ?>

			<div class="nxtaf-settings-email-preview">
				<h3><?php esc_html_e( 'Preview', 'nxt-affiliate' ); ?></h3>
				<p><strong><?php esc_html_e( 'Subject:', 'nxt-affiliate' ); ?></strong> <span id="nxtaf-email-preview-subject"><?php echo esc_html( isset( $preview['subject'] ) ? $preview['subject'] : '' ); ?></span></p>
				<?php if ( 'text/plain' === ( isset( $preview['content_type'] ) ? $preview['content_type'] : 'text/html' ) ) : ?>
					<div class="nxtaf-notification-preview">
						<pre id="nxtaf-email-preview-text"><?php echo esc_html( isset( $preview['message_text'] ) ? $preview['message_text'] : '' ); ?></pre>
					</div>
				<?php else : ?>
					<div class="nxtaf-settings-email-preview-modes">
						<button type="button" class="button button-secondary is-active" data-preview-mode="desktop"><?php esc_html_e( 'Desktop', 'nxt-affiliate' ); ?></button>
						<button type="button" class="button button-secondary" data-preview-mode="mobile"><?php esc_html_e( 'Mobile', 'nxt-affiliate' ); ?></button>
					</div>
					<div class="nxtaf-settings-email-preview-frame is-desktop" data-preview-frame>
						<iframe
							id="nxtaf-email-preview-html"
							title="<?php esc_attr_e( 'Email preview', 'nxt-affiliate' ); ?>"
							srcdoc="<?php echo esc_attr( isset( $preview['message_html'] ) ? $preview['message_html'] : '' ); ?>"
							sandbox=""
						></iframe>
					</div>
				<?php endif; ?>
				<?php if ( '' !== $test_url ) : ?>
					<p>
						<a class="button" href="<?php echo esc_url( $test_url ); ?>">
							<?php esc_html_e( 'Send Test Email To My Account', 'nxt-affiliate' ); ?>
						</a>
					</p>
				<?php endif; ?>
			</div>
		</div>
		<?php self::render_json_data_script( 'nxtaf-email-event-defaults', $event_defaults ); ?>
		<?php self::render_json_data_script( 'nxtaf-email-preview-data', $preview_data ); ?>
		<?php
	}

	/**
	 * Render Email-form action buttons.
	 *
	 * @param array $email_context Email context.
	 * @return void
	 */
	protected static function render_email_form_actions( $email_context ) {
		$email_context   = is_array( $email_context ) ? $email_context : array();
		$is_manage_view  = ! empty( $email_context['is_manage_view'] );
		$default_source  = $is_manage_view ? 'nxtaf-email-event-defaults' : 'nxtaf-email-global-defaults';
		$button_label    = __( 'Save Email Settings', 'nxt-affiliate' );
		?>
		<div class="nxtaf-settings-email-actions">
			<button type="button" class="button button-secondary" data-nxtaf-reset-defaults="<?php echo esc_attr( $default_source ); ?>">
				<?php esc_html_e( 'Reset Default', 'nxt-affiliate' ); ?>
			</button>
			<?php submit_button( $button_label, 'primary', 'submit', false ); ?>
		</div>
		<?php
	}

	/**
	 * Render one JSON payload for JS behavior.
	 *
	 * @param string $element_id Element ID.
	 * @param array  $payload Data payload.
	 * @return void
	 */
	protected static function render_json_data_script( $element_id, $payload ) {
		$payload = is_array( $payload ) ? $payload : array();
		?>
		<script type="application/json" id="<?php echo esc_attr( $element_id ); ?>">
			<?php echo wp_json_encode( $payload ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Safe JSON payload for client-side settings UI. ?>
		</script>
		<?php
	}
}
