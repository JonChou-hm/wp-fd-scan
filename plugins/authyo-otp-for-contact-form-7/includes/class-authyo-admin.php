<?php
if (!defined('ABSPATH'))
	exit;

class CF7_Authyo_Admin
{
	public function __construct()
	{
		add_action('admin_menu', [$this, 'menu']);
		add_action('admin_init', [$this, 'register_settings']);
		add_action('admin_init', [$this, 'handle_admin_actions']);
		add_action('rest_api_init', [$this, 'register_rest']);
		add_filter('wp_redirect', [$this, 'preserve_tab_on_redirect'], 10, 2);
		add_filter('plugin_action_links_' . plugin_basename(AUTHYO_CF7_FILE), [$this, 'add_action_links']);
	}

	/**
	 * Render YouTube video embed
	 * 
	 * @param string $title Optional title for the video
	 * @param string $context Optional context: 'popup' or 'tab' (default: 'tab')
	 */
	private function render_youtube_video($title = '', $context = 'tab')
	{
		$video_id = 'YL5CQBd8Rg0';
		$embed_url = 'https://www.youtube.com/embed/' . $video_id;

		// Different sizing for popup vs tabs
		if ($context === 'popup') {
			$max_width = '50%';
			$container_style = 'margin: 20px 0;';
		} else {
			$max_width = '50%';
			$container_style = 'margin: 0;';
		}
		?>
		<div class="authyo-video-container" style="<?php echo esc_attr($container_style); ?>">
			<?php if (!empty($title)): ?>
				<h3 style="margin-bottom: 12px; font-size: 16px;"><?php echo esc_html($title); ?></h3>
			<?php endif; ?>
			<div class="authyo-video-wrapper"
				style="position: relative; padding-bottom: 20%; height: 0; overflow: hidden; max-width: <?php echo esc_attr($max_width); ?>; width: 100%; background: #000; border-radius: 6px; box-shadow: 0 2px 6px rgba(0,0,0,0.1); margin: 0;">
				<iframe style="position: absolute; top: 0; left: 0; width: 100%; height: 100%; border: 0;"
					src="<?php echo esc_url($embed_url); ?>?rel=0&modestbranding=1"
					allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
					allowfullscreen
					title="<?php esc_attr_e('Authyo OTP for CF7 Plugin Tutorial', 'authyo-otp-for-contact-form-7'); ?>">
				</iframe>
			</div>
		</div>
		<?php
	}

	public function menu()
	{
		add_menu_page(
			__('Authyo OTP for CF7', 'authyo-otp-for-contact-form-7'),
			__('Authyo OTP for CF7', 'authyo-otp-for-contact-form-7'),
			'manage_options',
			'authyo-cf7',
			[$this, 'render_settings'],
			'dashicons-shield-alt'
		);
	}

	public function register_settings()
	{
		register_setting('authyo_cf7_group', 'authyo_cf7_settings', [
			'type' => 'array',
			'sanitize_callback' => [$this, 'sanitize'],
			'show_in_rest' => false,
		]);
	}

	public function sanitize($input)
	{
		// Verify nonce for security
		check_admin_referer('authyo_cf7_group-options');

		// Identify which tab is being saved to avoid overwriting data from other tabs
		$active_tab = isset($_POST['authyo_active_tab']) ? sanitize_text_field(wp_unslash($_POST['authyo_active_tab'])) : 'general';

		$existing = function_exists('authyo_cf7_get_settings')
			? authyo_cf7_get_settings()
			: (function_exists('cf7_authyo_get_settings') ? cf7_authyo_get_settings() : []);

		// --- SMART MERGE START ---
		// We start with existing settings and only update what is relevant to the active tab
		$out = $existing;

		// 1. General Settings (General Tab)
		if ($active_tab === 'general' || isset($input['client_id'])) {
			$out['app_id'] = isset($input['app_id']) ? trim(wp_unslash($input['app_id'])) : ($existing['app_id'] ?? '');
			$out['client_id'] = isset($input['client_id']) ? trim(wp_unslash($input['client_id'])) : ($existing['client_id'] ?? '');
			$out['client_secret'] = isset($input['client_secret']) ? trim(wp_unslash($input['client_secret'])) : ($existing['client_secret'] ?? '');
		}

		// 2. Methods & Defaults (Verification Methods Tab)
		if ($active_tab === 'methods' || isset($input['channels'])) {
			$out['channels'] = [
				'email' => 1, // Always enabled
				'sms' => !empty($input['channels']['sms']) ? 1 : 0,
				'whatsapp' => !empty($input['channels']['whatsapp']) ? 1 : 0,
				'voicecall' => !empty($input['channels']['voicecall']) ? 1 : 0,
			];

			$out['defaults'] = [
				'otp_length' => max(4, min(8, intval($input['defaults']['otp_length'] ?? ($existing['defaults']['otp_length'] ?? 6)))),
				'expiry_minutes' => max(1, min(10, intval($input['defaults']['expiry_minutes'] ?? ($existing['defaults']['expiry_minutes'] ?? 5)))),
				'resend_cooldown' => max(10, min(120, intval($input['defaults']['resend_cooldown'] ?? ($existing['defaults']['resend_cooldown'] ?? 30)))),
				'max_resends' => max(1, min(5, intval($input['defaults']['max_resends'] ?? ($existing['defaults']['max_resends'] ?? 3)))),
				'primary_phone_method' => in_array($input['defaults']['primary_phone_method'] ?? 'sms', ['sms', 'whatsapp', 'voicecall'], true)
					? sanitize_text_field($input['defaults']['primary_phone_method'])
					: ($existing['defaults']['primary_phone_method'] ?? 'sms'),
				'fallback_timer' => max(15, min(120, intval($input['defaults']['fallback_timer'] ?? ($existing['defaults']['fallback_timer'] ?? 30)))),
				'allow_visitor_method_choice' => !empty($input['defaults']['allow_visitor_method_choice']) ? 1 : 0,
			];
		}

		// 3. Google Sheets Global (Google Sheets Tab)
		if ($active_tab === 'google_sheets' || isset($input['google_sheets']['webapp_url'])) {
			$out['google_sheets']['enabled'] = !empty($input['google_sheets']['enabled']) ? 1 : 0;
			$out['google_sheets']['webapp_url'] = esc_url_raw($input['google_sheets']['webapp_url'] ?? $existing['google_sheets']['webapp_url'] ?? '');

			// Handle Mappings
			if (isset($input['google_sheets']['mappings']) && is_array($input['google_sheets']['mappings'])) {
				$out['google_sheets']['mappings'] = [];
				foreach ($input['google_sheets']['mappings'] as $fid => $mapping) {
					if (is_array($mapping)) {
						foreach ($mapping as $f_name => $m_key) {
							$out['google_sheets']['mappings'][(int) $fid][sanitize_text_field($f_name)] = sanitize_text_field($m_key);
						}
					}
				}
			}

			// Handle Sheet Names
			if (isset($input['google_sheets']['sheet_names']) && is_array($input['google_sheets']['sheet_names'])) {
				$out['google_sheets']['sheet_names'] = [];
				foreach ($input['google_sheets']['sheet_names'] as $fid => $s_name) {
					$out['google_sheets']['sheet_names'][(int) $fid] = sanitize_text_field($s_name);
				}
			}
		}

		// 4. Form Integration (Form Integration Tab)
		// This is where the GS Integration per-form toggle lives
		$submitted_forms = is_array($input['forms'] ?? null) ? $input['forms'] : [];

		// Only trust the forms input if we are on the forms tab OR it was explicitly sent
		if ($active_tab === 'forms' || !empty($submitted_forms)) {
			$all_forms = $this->get_cf7_forms();
			$clean_forms = $existing['forms'] ?? [];

			foreach ($all_forms as $form_info) {
				$fid = (int) $form_info['id'];
				if (!isset($submitted_forms[$fid])) {
					// If on forms tab and form is missing from submission, it means it's unchecked
					if ($active_tab === 'forms') {
						$clean_forms[$fid]['enabled'] = 0;
						$out['google_sheets']['forms'][$fid] = 0;
					}
					continue;
				}

				$row = $submitted_forms[$fid];

				$clean_forms[$fid]['enabled'] = !empty($row['enabled']) ? 1 : 0;
				$clean_forms[$fid]['redirect_url'] = esc_url_raw($row['redirect_url'] ?? '');

				// Preserve fields that are no longer in the UI but required for functionality
				$clean_forms[$fid]['target_field'] = sanitize_text_field($row['target_field'] ?? ($existing['forms'][$fid]['target_field'] ?? ''));
				$clean_forms[$fid]['channel'] = sanitize_text_field($row['channel'] ?? ($existing['forms'][$fid]['channel'] ?? 'email'));

				// GS Integration toggle - ONLY update if we are on the forms tab
				// This prevents resetting values from other tabs where checkboxes might not be submitted correctly
				if ($active_tab === 'forms') {
					$new_gs_val = !empty($row['gs_enabled']) ? 1 : 0;
					$out['google_sheets']['forms'][$fid] = $new_gs_val;
				}
			}
			$out['forms'] = $clean_forms;
		}

		// 5. Country Config (Verification Methods Tab)
		if ($active_tab === 'methods' || isset($input['country_config'])) {
			$display_mode = sanitize_text_field($input['country_config']['display_mode'] ?? 'all');
			if (!in_array($display_mode, ['all', 'selected', 'single'], true)) {
				$display_mode = 'all';
			}

			$selected_countries = [];
			if (isset($input['country_config']['selected_countries']) && is_array($input['country_config']['selected_countries'])) {
				foreach ($input['country_config']['selected_countries'] as $code) {
					$code = sanitize_text_field($code);
					if (!empty($code)) {
						$selected_countries[] = $code;
					}
				}
			}

			$out['country_config'] = [
				'display_mode' => $display_mode,
				'selected_countries' => $selected_countries,
				'single_country' => sanitize_text_field($input['country_config']['single_country'] ?? ''),
			];
		}
		// 6. Skip Verification (Verification Methods Tab)
		if ($active_tab === 'methods' || isset($input['skip_verification'])) {
			$out['skip_verification'] = [
				'email' => !empty($input['skip_verification']['email']) ? 1 : 0,
				'phone' => !empty($input['skip_verification']['phone']) ? 1 : 0,
			];
		}

		// 7. Advanced Phone Validation (Verification Methods Tab)
		if ($active_tab === 'methods' || isset($input['advanced_phone_validation'])) {
			$out['advanced_phone_validation'] = !empty($input['advanced_phone_validation']) ? 1 : 0;
		}

		// 8. WhatsApp Notifications (WhatsApp Notify Tab)
		if ( $active_tab === 'whatsapp_notify' || isset( $input['whatsapp_notify'] ) ) {
			$wn_input = is_array( $input['whatsapp_notify'] ?? null ) ? $input['whatsapp_notify'] : [];

			// Global toggle
			$out['whatsapp_notify']['enabled'] = ! empty( $wn_input['enabled'] ) ? 1 : 0;

			// Admin WhatsApp number — strip anything that isn't digits, +, or spaces.
			$raw_phone = sanitize_text_field( $wn_input['admin_phone'] ?? '' );
			$out['whatsapp_notify']['admin_phone'] = mb_substr( $raw_phone, 0, CF7_Authyo_WhatsApp_Notify::MAX_PHONE_CHARS );

			// Per-form enable/disable only.
			$all_forms      = $this->get_cf7_forms();
			$existing_wn    = $existing['whatsapp_notify']['forms'] ?? [];
			$wn_forms_input = is_array( $wn_input['forms'] ?? null ) ? $wn_input['forms'] : [];

			foreach ( $all_forms as $form_info ) {
				$fid = (int) $form_info['id'];

				if ( $active_tab === 'whatsapp_notify' ) {
					$row = is_array( $wn_forms_input[ $fid ] ?? null ) ? $wn_forms_input[ $fid ] : [];
					$out['whatsapp_notify']['forms'][ $fid ] = [
						'enabled' => ! empty( $row['enabled'] ) ? 1 : 0,
					];
				} else {
					// Saving from another tab — preserve existing values untouched.
					$out['whatsapp_notify']['forms'][ $fid ] = $existing_wn[ $fid ] ?? [ 'enabled' => 0 ];
				}
			}
		}
		// 9. Consent Tab
		if ( $active_tab === 'consent' || isset( $input['consent'] ) ) {
			$cn_input = is_array( $input['consent'] ?? null ) ? $input['consent'] : [];

			// Global toggle
			$out['consent']['enabled'] = ! empty( $cn_input['enabled'] ) ? 1 : 0;

			// URLs — validate as proper URLs, fall back to empty string if invalid.
			$raw_privacy = esc_url_raw( $cn_input['privacy_url'] ?? '' );
			$raw_terms   = esc_url_raw( $cn_input['terms_url'] ?? '' );
			$out['consent']['privacy_url'] = $raw_privacy;
			$out['consent']['terms_url']   = $raw_terms;

			// Consent text — plain text only; links are generated by the plugin from the URLs above.
			$raw_text = sanitize_textarea_field( $cn_input['consent_text'] ?? '' );
			$out['consent']['consent_text'] = '' !== $raw_text
				? $raw_text
				: CF7_Authyo_Consent::DEFAULT_TEXT;

			// Per-form enable/disable.
			$all_forms        = $this->get_cf7_forms();
			$existing_cn      = $existing['consent']['forms'] ?? [];
			$cn_forms_input   = is_array( $cn_input['forms'] ?? null ) ? $cn_input['forms'] : [];

			foreach ( $all_forms as $form_info ) {
				$fid = (int) $form_info['id'];

				if ( $active_tab === 'consent' ) {
					$row = is_array( $cn_forms_input[ $fid ] ?? null ) ? $cn_forms_input[ $fid ] : [];
					$out['consent']['forms'][ $fid ] = [
						'enabled' => ! empty( $row['enabled'] ) ? 1 : 0,
					];
				} else {
					// Saving from another tab — preserve existing values untouched.
					$out['consent']['forms'][ $fid ] = $existing_cn[ $fid ] ?? [ 'enabled' => 0 ];
				}
			}
		}

		// --- SMART MERGE END ---

		// Mirror new keys to dedicated options for quick access
		update_option('authyo_enabled_channels', $out['channels']);
		update_option('authyo_cf7_form_settings', $out['forms']);

		// Set a flag to trigger tracking after option is saved
		set_transient('authyo_cf7_trigger_tracking', $out, 60);

		return $out;
	}

	private function get_cf7_forms(): array
	{
		$args = [
			'post_type' => 'wpcf7_contact_form',
			'posts_per_page' => -1,
			'post_status' => ['publish', 'draft'],
			'orderby' => 'title',
			'order' => 'ASC',
			'suppress_filters' => false,
			'no_found_rows' => true,
		];
		$q = new WP_Query($args);
		if (!$q->have_posts())
			return [];
		$list = [];
		foreach ($q->posts as $p) {
			$list[] = ['id' => (int) $p->ID, 'title' => get_the_title($p), 'status' => get_post_status($p)];
		}
		return $list;
	}

	public function render_settings()
	{
		if (!current_user_can('manage_options'))
			return;
		$s = function_exists('authyo_cf7_get_settings')
			? authyo_cf7_get_settings()
			: (function_exists('cf7_authyo_get_settings') ? cf7_authyo_get_settings() : []);

		// Get active tab from URL parameter or default to general
		// Note: Hash fragments (#forms, #howto) are handled by JavaScript, not PHP
		$active_tab = 'general';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only UI state; value is sanitized and whitelisted below.
		if (isset($_GET['tab'])) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only UI state; value is sanitized and whitelisted.
			$tab_param = sanitize_text_field(wp_unslash($_GET['tab']));
			$allowed_tabs = ['general', 'methods', 'forms', 'google_sheets', 'gs_howto', 'howto', 'leads', 'whatsapp_notify', 'consent', 'support'];
			if (in_array($tab_param, $allowed_tabs, true)) {
				$active_tab = $tab_param;
			}
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e('Authyo OTP for Contact Form 7', 'authyo-otp-for-contact-form-7'); ?></h1>

			<form method="post" action="options.php" id="authyo-cf7-settings-form">
				<?php settings_fields('authyo_cf7_group'); ?>
				<input type="hidden" id="authyo-active-tab" name="authyo_active_tab"
					value="<?php echo esc_attr($active_tab); ?>" />
				<h2 class="nav-tab-wrapper">
					<a href="#general"
						class="nav-tab <?php echo $active_tab === 'general' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e('General', 'authyo-otp-for-contact-form-7'); ?></a>
					<a href="#methods"
						class="nav-tab <?php echo $active_tab === 'methods' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e('Verification Methods', 'authyo-otp-for-contact-form-7'); ?></a>
					<a href="#forms"
						class="nav-tab <?php echo $active_tab === 'forms' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e('Form Integration', 'authyo-otp-for-contact-form-7'); ?></a>
					<a href="#google_sheets"
						class="nav-tab <?php echo $active_tab === 'google_sheets' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e('Google Sheets', 'authyo-otp-for-contact-form-7'); ?></a>
					<a href="#gs_howto"
						class="nav-tab <?php echo $active_tab === 'gs_howto' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e('GS Setup Guide', 'authyo-otp-for-contact-form-7'); ?></a>
					<a href="#leads"
						class="nav-tab <?php echo $active_tab === 'leads' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e('Leads Management', 'authyo-otp-for-contact-form-7'); ?></a>
					<a href="#whatsapp_notify"
						class="nav-tab <?php echo $active_tab === 'whatsapp_notify' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e('WhatsApp Notify', 'authyo-otp-for-contact-form-7'); ?></a>
					<a href="#consent"
						class="nav-tab <?php echo $active_tab === 'consent' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e('Consent', 'authyo-otp-for-contact-form-7'); ?></a>
					<a href="#howto"
						class="nav-tab <?php echo $active_tab === 'howto' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e('How to Use', 'authyo-otp-for-contact-form-7'); ?></a>
					<a href="#support"
						class="nav-tab <?php echo $active_tab === 'support' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e('Support', 'authyo-otp-for-contact-form-7'); ?></a>
				</h2>

				<div id="general" class="cf7-authyo-tab <?php echo $active_tab === 'general' ? 'active' : ''; ?>">
					<div class="authyo-settings-card">
						<div class="authyo-card-header">
							<h3 class="authyo-card-title">
								<span class="dashicons dashicons-admin-settings"></span>
								<?php esc_html_e('API Credentials', 'authyo-otp-for-contact-form-7'); ?>
							</h3>
							<p class="authyo-card-subtitle">
								<?php esc_html_e('Enter your Authyo API credentials from your Authyo dashboard', 'authyo-otp-for-contact-form-7'); ?>
							</p>
						</div>
						<div class="authyo-card-body">
							<div class="authyo-form-row">
								<div class="authyo-form-field">
									<label for="app_id" class="authyo-field-label">
										<span class="dashicons dashicons-admin-generic"></span>
										<?php esc_html_e('App ID', 'authyo-otp-for-contact-form-7'); ?>
									</label>
									<input type="text" name="authyo_cf7_settings[app_id]" id="app_id"
										value="<?php echo esc_attr($s['app_id'] ?? ''); ?>" class="authyo-field-input"
										placeholder="<?php esc_attr_e('Enter your App ID', 'authyo-otp-for-contact-form-7'); ?>" />
								</div>
								<div class="authyo-form-field">
									<label for="client_id" class="authyo-field-label">
										<span class="dashicons dashicons-admin-users"></span>
										<?php esc_html_e('Client ID', 'authyo-otp-for-contact-form-7'); ?>
									</label>
									<input type="text" name="authyo_cf7_settings[client_id]" id="client_id"
										value="<?php echo esc_attr($s['client_id'] ?? ''); ?>" class="authyo-field-input"
										placeholder="<?php esc_attr_e('Enter your Client ID', 'authyo-otp-for-contact-form-7'); ?>" />
								</div>
								<div class="authyo-form-field">
									<label for="client_secret" class="authyo-field-label">
										<span class="dashicons dashicons-lock"></span>
										<?php esc_html_e('Client Secret', 'authyo-otp-for-contact-form-7'); ?>
									</label>
									<input type="password" name="authyo_cf7_settings[client_secret]" id="client_secret"
										value="<?php echo esc_attr($s['client_secret'] ?? ''); ?>" class="authyo-field-input"
										placeholder="<?php esc_attr_e('Enter your Client Secret', 'authyo-otp-for-contact-form-7'); ?>" />
									<button type="button" class="authyo-toggle-password" data-target="client_secret"
										aria-label="<?php esc_attr_e('Toggle password visibility', 'authyo-otp-for-contact-form-7'); ?>">
										<span class="dashicons dashicons-visibility"></span>
									</button>
								</div>
							</div>
							<div class="authyo-help-text">
								<span class="dashicons dashicons-info"></span>
								<?php esc_html_e('Get these credentials from your Authyo dashboard at', 'authyo-otp-for-contact-form-7'); ?>
								<a href="https://app.authyo.io/application/userapplication"
									target="_blank" rel="noopener">app.authyo.io/application/userapplication</a>
							</div>
							<div class="authyo-credentials-sample" style="margin-top:14px;">
								<p style="margin:0 0 8px; font-size:13px; color:#555;">
									<?php esc_html_e('Your credentials will look like this on the Authyo dashboard:', 'authyo-otp-for-contact-form-7'); ?>
								</p>
								<img src="<?php echo esc_url(AUTHYO_CF7_URL . 'assets/authyo-app-id.png'); ?>"
									alt="<?php esc_attr_e('Sample Authyo App ID, Client ID and Client Secret', 'authyo-otp-for-contact-form-7'); ?>"
									style="max-width:100%; border:1px solid #ddd; border-radius:6px;" />
							</div>
						</div>
					</div>

					<!-- Auto-Verification Info Card -->
					<div class="authyo-settings-card">
						<div class="authyo-card-header">
							<h3 class="authyo-card-title">
								<span class="dashicons dashicons-shield"></span>
								<?php esc_html_e('Failsafe Protection', 'authyo-otp-for-contact-form-7'); ?>
							</h3>
							<p class="authyo-card-subtitle">
								<?php esc_html_e('Automatic protection against service interruption.', 'authyo-otp-for-contact-form-7'); ?>
							</p>
						</div>
						<div class="authyo-card-body">
							<div style="background: #f0f6fc; border-left: 4px solid #72aee6; padding: 12px;">
								<p style="margin: 0; font-weight: 500;">
									<?php esc_html_e('Auto-verification when Authyo balance is exhausted', 'authyo-otp-for-contact-form-7'); ?>
								</p>
								<p style="margin: 8px 0 0; font-size: 13px; color: #50575e;">
									<?php esc_html_e('If your Authyo wallet balance runs out, the plugin will automatically bypass OTP verification to ensure your forms continue to work without blocking users. This behavior is managed automatically by Authyo.', 'authyo-otp-for-contact-form-7'); ?>
								</p>
							</div>
						</div>
					</div>

					<!-- Tutorial Video - Compact inline style -->
					<div
						style="background: #f8f9fa; border: 1px solid #dcdcde; border-radius: 6px; padding: 20px; margin: 20px 0;">
						<div style="display: flex; align-items: center; gap: 15px; margin-bottom: 15px;">
							<span class="dashicons dashicons-video-alt3" style="font-size: 24px; color: #2271b1;"></span>
							<div>
								<h3 style="margin: 0 0 5px 0; font-size: 16px;">
									<?php esc_html_e('Video Tutorial', 'authyo-otp-for-contact-form-7'); ?>
								</h3>
								<p style="margin: 0; color: #646970; font-size: 13px;">
									<?php esc_html_e('Watch this quick tutorial to learn how to set up the plugin', 'authyo-otp-for-contact-form-7'); ?>
								</p>
							</div>
						</div>
						<?php $this->render_youtube_video(); ?>
					</div>
				</div>

				<div id="methods" class="cf7-authyo-tab <?php echo $active_tab === 'methods' ? 'active' : ''; ?>">
					<div class="authyo-methods-grid">
						<!-- OTP Channels Card -->
						<div class="authyo-settings-card">
							<div class="authyo-card-header">
								<h3 class="authyo-card-title">
									<span class="dashicons dashicons-email-alt"></span>
									<?php esc_html_e('Enable OTP Channels', 'authyo-otp-for-contact-form-7'); ?>
								</h3>
								<p class="authyo-card-subtitle">
									<?php esc_html_e('Select which OTP delivery methods you want to enable. For phone-based methods, make sure your Contact Form 7 form includes a phone number field.', 'authyo-otp-for-contact-form-7'); ?>
								</p>
								<p class="description"
									style="background:#fff3cd; padding:10px 15px; border-left:4px solid #ffc107; margin-top:10px; border-radius:4px; color: #856404; font-weight: 500;">
									<span class="dashicons dashicons-warning"
										style="color: #856404; vertical-align: text-bottom; margin-right: 5px;"></span>
									<?php esc_html_e('Note: Voice Call is currently available only for India.', 'authyo-otp-for-contact-form-7'); ?>
								</p>
							</div>
							<div class="authyo-card-body">
								<?php $ch = $s['channels'] ?? ['email' => 1, 'sms' => 0, 'whatsapp' => 0, 'voicecall' => 0]; ?>
								<div class="authyo-channels-grid">
									<label class="authyo-channel-option">
										<input type="checkbox" name="authyo_cf7_settings[channels][email]" <?php checked(!empty($ch['email'])); ?>>
										<span class="authyo-channel-label">
											<span class="dashicons dashicons-email"></span>
											<?php esc_html_e('Email', 'authyo-otp-for-contact-form-7'); ?>
										</span>
									</label>
									<label class="authyo-channel-option">
										<input type="checkbox" name="authyo_cf7_settings[channels][sms]" <?php checked(!empty($ch['sms'])); ?>>
										<span class="authyo-channel-label">
											<span class="dashicons dashicons-smartphone"></span>
											<?php esc_html_e('SMS', 'authyo-otp-for-contact-form-7'); ?>
										</span>
									</label>
									<label class="authyo-channel-option">
										<input type="checkbox" name="authyo_cf7_settings[channels][whatsapp]" <?php checked(!empty($ch['whatsapp'])); ?>>
										<span class="authyo-channel-label">
											<span class="dashicons dashicons-whatsapp"></span>
											<?php esc_html_e('WhatsApp', 'authyo-otp-for-contact-form-7'); ?>
										</span>
									</label>
									<label class="authyo-channel-option">
										<input type="checkbox" name="authyo_cf7_settings[channels][voicecall]" <?php checked(!empty($ch['voicecall'])); ?>>
										<span class="authyo-channel-label">
											<span class="dashicons dashicons-phone"></span>
											<?php esc_html_e('Voice Call', 'authyo-otp-for-contact-form-7'); ?>
										</span>
									</label>
								</div>
							</div>
						</div>

						<!-- Phone Settings Card -->
						<div class="authyo-settings-card">
							<div class="authyo-card-header">
								<h3 class="authyo-card-title">
									<span class="dashicons dashicons-smartphone"></span>
									<?php esc_html_e('Phone OTP Settings', 'authyo-otp-for-contact-form-7'); ?>
								</h3>
								<p class="authyo-card-subtitle">
									<?php esc_html_e('Configure primary phone method and fallback options for phone-based OTP delivery.', 'authyo-otp-for-contact-form-7'); ?>
								</p>
							</div>
							<div class="authyo-card-body">
								<div class="authyo-form-row">
									<div class="authyo-form-field">
										<label for="primary_phone_method" class="authyo-field-label">
											<span class="dashicons dashicons-admin-settings"></span>
											<?php esc_html_e('Primary Phone OTP Method', 'authyo-otp-for-contact-form-7'); ?>
										</label>
										<div class="authyo-radio-group">
											<?php $ppm = $s['defaults']['primary_phone_method'] ?? 'sms'; ?>
											<label class="authyo-radio-option">
												<input type="radio" name="authyo_cf7_settings[defaults][primary_phone_method]"
													value="sms" <?php checked($ppm, 'sms'); ?>>
												<span><?php esc_html_e('SMS', 'authyo-otp-for-contact-form-7'); ?></span>
											</label>
											<label class="authyo-radio-option">
												<input type="radio" name="authyo_cf7_settings[defaults][primary_phone_method]"
													value="whatsapp" <?php checked($ppm, 'whatsapp'); ?>>
												<span><?php esc_html_e('WhatsApp', 'authyo-otp-for-contact-form-7'); ?></span>
											</label>
											<label class="authyo-radio-option">
												<input type="radio" name="authyo_cf7_settings[defaults][primary_phone_method]"
													value="voicecall" <?php checked($ppm, 'voicecall'); ?>>
												<span><?php esc_html_e('Voice Call', 'authyo-otp-for-contact-form-7'); ?></span>
											</label>
										</div>
										<p class="description">
											<?php esc_html_e('Choose which method to use first when sending phone OTPs. Users can select fallback methods if the OTP is not received.', 'authyo-otp-for-contact-form-7'); ?>
										</p>
									</div>
									<div class="authyo-form-field">
										<label for="allow_visitor_method_choice" class="authyo-field-label">
											<span class="dashicons dashicons-admin-users"></span>
											<?php esc_html_e('Allow Visitor Method Choice', 'authyo-otp-for-contact-form-7'); ?>
										</label>
										<div class="authyo-checkbox-wrapper">
											<label class="authyo-checkbox-label">
												<input type="checkbox"
													name="authyo_cf7_settings[defaults][allow_visitor_method_choice]"
													id="allow_visitor_method_choice" value="1" <?php checked(!empty($s['defaults']['allow_visitor_method_choice']), true); ?>>
												<span><?php esc_html_e('Enable visitor to choose OTP method immediately after entering phone number', 'authyo-otp-for-contact-form-7'); ?></span>
											</label>
										</div>
										<p class="description">
											<?php esc_html_e('When enabled, visitors can select their preferred OTP method (SMS/WhatsApp/Voice) right after entering their phone number. When disabled, the primary method is used first and fallback options appear after timeout.', 'authyo-otp-for-contact-form-7'); ?>
										</p>
									</div>
									<div class="authyo-form-field">
										<label for="fallback_timer" class="authyo-field-label">
											<span class="dashicons dashicons-clock"></span>
											<?php esc_html_e('Fallback Timer (seconds)', 'authyo-otp-for-contact-form-7'); ?>
										</label>
										<input type="number" min="15" max="120"
											name="authyo_cf7_settings[defaults][fallback_timer]" id="fallback_timer"
											value="<?php echo esc_attr($s['defaults']['fallback_timer'] ?? 30); ?>"
											class="authyo-field-input">
										<p class="description">
											<?php esc_html_e('Time before showing fallback options (WhatsApp/SMS/Voice) for phone OTP. Only applies when visitor method choice is disabled.', 'authyo-otp-for-contact-form-7'); ?>
										</p>
									</div>
								</div>
							</div>
						</div>

						<!-- OTP Defaults Card -->
						<div class="authyo-settings-card">
							<div class="authyo-card-header">
								<h3 class="authyo-card-title">
									<span class="dashicons dashicons-admin-generic"></span>
									<?php esc_html_e('OTP Defaults', 'authyo-otp-for-contact-form-7'); ?>
								</h3>
								<p class="authyo-card-subtitle">
									<?php esc_html_e('Configure default settings for OTP generation, expiry, and resend behavior.', 'authyo-otp-for-contact-form-7'); ?>
								</p>
							</div>
							<div class="authyo-card-body">
								<div class="authyo-form-row">
									<div class="authyo-form-field">
										<label for="otp_length" class="authyo-field-label">
											<span class="dashicons dashicons-editor-ol"></span>
											<?php esc_html_e('OTP Length', 'authyo-otp-for-contact-form-7'); ?>
										</label>
										<input type="number" min="4" max="8" name="authyo_cf7_settings[defaults][otp_length]"
											id="otp_length" value="<?php echo esc_attr($s['defaults']['otp_length'] ?? 6); ?>"
											class="authyo-field-input">
									</div>
									<div class="authyo-form-field">
										<label for="expiry_minutes" class="authyo-field-label">
											<span class="dashicons dashicons-clock"></span>
											<?php esc_html_e('Expiry (minutes)', 'authyo-otp-for-contact-form-7'); ?>
										</label>
										<input type="number" min="1" max="10"
											name="authyo_cf7_settings[defaults][expiry_minutes]" id="expiry_minutes"
											value="<?php echo esc_attr($s['defaults']['expiry_minutes'] ?? 5); ?>"
											class="authyo-field-input">
									</div>
									<div class="authyo-form-field">
										<label for="resend_cooldown" class="authyo-field-label">
											<span class="dashicons dashicons-update"></span>
											<?php esc_html_e('Resend Cooldown (seconds)', 'authyo-otp-for-contact-form-7'); ?>
										</label>
										<input type="number" min="10" max="120"
											name="authyo_cf7_settings[defaults][resend_cooldown]" id="resend_cooldown"
											value="<?php echo esc_attr($s['defaults']['resend_cooldown'] ?? 30); ?>"
											class="authyo-field-input">
									</div>
									<div class="authyo-form-field">
										<label for="max_resends" class="authyo-field-label">
											<span class="dashicons dashicons-admin-settings"></span>
											<?php esc_html_e('Max Resends', 'authyo-otp-for-contact-form-7'); ?>
										</label>
										<input type="number" min="1" max="5" name="authyo_cf7_settings[defaults][max_resends]"
											id="max_resends" value="<?php echo esc_attr($s['defaults']['max_resends'] ?? 3); ?>"
											class="authyo-field-input">
									</div>
								</div>
							</div>
						</div>

						<!-- Skip Verification Card -->
						<div class="authyo-settings-card">
							<div class="authyo-card-header">
								<h3 class="authyo-card-title">
									<span class="dashicons dashicons-flag"></span>
									<?php esc_html_e('Optional Verification', 'authyo-otp-for-contact-form-7'); ?>
								</h3>
								<p class="authyo-card-subtitle">
									<?php esc_html_e('Allow users to skip verification and submit the form directly if they face issues or have privacy concerns.', 'authyo-otp-for-contact-form-7'); ?>
								</p>
							</div>
							<div class="authyo-card-body" style="padding: 20px;">
								<div class="authyo-form-row">
									<div class="authyo-form-field" style="flex: 1;">
										<label class="authyo-checkbox-label"
											style="display: flex; align-items: center; gap: 10px;">
											<input type="checkbox" name="authyo_cf7_settings[skip_verification][email]"
												value="1" <?php checked(!empty($s['skip_verification']['email'])); ?>>
											<strong><?php esc_html_e('Allow Skip for Email OTP', 'authyo-otp-for-contact-form-7'); ?></strong>
										</label>
									</div>
									<div class="authyo-form-field" style="flex: 1;">
										<label class="authyo-checkbox-label"
											style="display: flex; align-items: center; gap: 10px;">
											<input type="checkbox" name="authyo_cf7_settings[skip_verification][phone]"
												value="1" <?php checked(!empty($s['skip_verification']['phone'])); ?>>
											<strong><?php esc_html_e('Allow Skip for Phone OTP', 'authyo-otp-for-contact-form-7'); ?></strong>
										</label>
									</div>
								</div>
								<div
									style="margin-top: 15px; padding: 12px; background: #fff8e1; border-left: 4px solid #ffb300; border-radius: 4px;">
									<p style="margin: 0; color: #856404; font-size: 13px;">
										<span class="dashicons dashicons-info"
											style="font-size: 18px; width: 18px; height: 18px;"></span>
										<?php esc_html_e('By default, verification is mandatory. Enabling these adds a "Skip Verification" button to the form.', 'authyo-otp-for-contact-form-7'); ?>
									</p>
								</div>
							</div>
						</div>

						<!-- Country Selector Configuration Card -->
						<div class="authyo-settings-card">
							<div class="authyo-card-header">
								<h3 class="authyo-card-title">
									<span class="dashicons dashicons-admin-site"></span>
									<?php esc_html_e('Country Selector Configuration', 'authyo-otp-for-contact-form-7'); ?>
								</h3>
								<p class="authyo-card-subtitle">
									<?php esc_html_e('Configure which countries appear in the phone number country dropdown. This helps simplify the form for your target audience.', 'authyo-otp-for-contact-form-7'); ?>
								</p>
							</div>
							<div class="authyo-card-body">
								<?php
								$country_config = $s['country_config'] ?? ['display_mode' => 'all', 'selected_countries' => [], 'single_country' => ''];
								$display_mode = $country_config['display_mode'] ?? 'all';
								$selected_countries = $country_config['selected_countries'] ?? [];
								$single_country = $country_config['single_country'] ?? '';
								$all_countries = authyo_cf7_get_country_list();
								?>

								<div class="authyo-form-field">
									<label class="authyo-field-label">
										<span class="dashicons dashicons-admin-settings"></span>
										<?php esc_html_e('Country Display Mode', 'authyo-otp-for-contact-form-7'); ?>
									</label>
									<div class="authyo-radio-group authyo-radio-vertical">
										<label class="authyo-radio-option">
											<input type="radio" name="authyo_cf7_settings[country_config][display_mode]"
												value="all" <?php checked($display_mode, 'all'); ?> class="authyo-country-mode">
											<div>
												<strong><?php esc_html_e('All Countries', 'authyo-otp-for-contact-form-7'); ?></strong>
												<span
													class="description"><?php esc_html_e('Show all available countries in the dropdown (default)', 'authyo-otp-for-contact-form-7'); ?></span>
											</div>
										</label>
										<label class="authyo-radio-option">
											<input type="radio" name="authyo_cf7_settings[country_config][display_mode]"
												value="selected" <?php checked($display_mode, 'selected'); ?>
												class="authyo-country-mode">
											<div>
												<strong><?php esc_html_e('Selected Countries', 'authyo-otp-for-contact-form-7'); ?></strong>
												<span
													class="description"><?php esc_html_e('Show only specific countries you select (e.g., 4-5 countries where you operate)', 'authyo-otp-for-contact-form-7'); ?></span>
											</div>
										</label>
									</div>
								</div>

								<div id="authyo-selected-countries-row"
									style="<?php echo $display_mode === 'selected' ? '' : 'display: none;'; ?>"
									class="authyo-form-field">
									<label class="authyo-field-label">
										<span class="dashicons dashicons-admin-site-alt3"></span>
										<?php esc_html_e('Select Countries', 'authyo-otp-for-contact-form-7'); ?>
									</label>
									<div>
										<div class="authyo-country-selector-wrapper">
											<!-- Selected Countries Display -->
											<div id="authyo-selected-countries-display"
												class="authyo-selected-countries-display"
												style="min-height: 50px; padding: 10px; border: 1px solid #dcdcde; border-radius: 4px; background: #f9f9f9; margin-bottom: 10px;">
												<?php if (!empty($selected_countries) && !empty($all_countries)): ?>
													<?php foreach ($selected_countries as $sel_code): ?>
														<?php
														$sel_country = null;
														foreach ($all_countries as $c) {
															$c_code = $c['code'] ?? $c['countryIso'] ?? $c['countryCode'] ?? $c['iso'] ?? '';
															if ($c_code === $sel_code) {
																$sel_country = $c;
																break;
															}
														}
														if ($sel_country):
															$sel_name = $sel_country['name'] ?? $sel_country['countryName'] ?? '';
															$sel_dial = $sel_country['dial_code'] ?? $sel_country['dialCode'] ?? $sel_country['phoneCode'] ?? $sel_country['phone_code'] ?? '';
															?>
															<span class="authyo-country-tag" data-code="<?php echo esc_attr($sel_code); ?>">
																<?php echo esc_html($sel_name); ?>
																<?php if (!empty($sel_dial)): ?>
																	<small>(<?php echo esc_html($sel_dial); ?>)</small>
																<?php endif; ?>
																<span class="authyo-remove-country"
																	title="<?php esc_attr_e('Remove', 'authyo-otp-for-contact-form-7'); ?>">×</span>
															</span>
														<?php endif; ?>
													<?php endforeach; ?>
												<?php else: ?>
													<span class="authyo-no-selection"
														style="color: #646970; font-style: italic;"><?php esc_html_e('No countries selected. Use the search below to add countries.', 'authyo-otp-for-contact-form-7'); ?></span>
												<?php endif; ?>
											</div>

											<!-- Search and Dropdown -->
											<div class="authyo-country-search-wrapper" style="position: relative;">
												<input type="text" id="authyo-country-search"
													placeholder="<?php esc_attr_e('Type to search countries...', 'authyo-otp-for-contact-form-7'); ?>"
													class="regular-text" autocomplete="off"
													style="width: 100%; max-width: 600px;">
												<span class="dashicons dashicons-search"
													style="position: absolute; right: 10px; top: 50%; transform: translateY(-50%); color: #646970; pointer-events: none;"></span>
												<div id="authyo-country-dropdown" class="authyo-country-dropdown"
													style="display: none; position: absolute; top: 100%; left: 0; right: 0; max-width: 600px; max-height: 300px; overflow-y: auto; border: 1px solid #dcdcde; border-radius: 4px; background: #fff; box-shadow: 0 2px 8px rgba(0,0,0,0.1); z-index: 1000; margin-top: 2px;">
													<div id="authyo-country-dropdown-list"></div>
												</div>
											</div>

											<!-- Hidden inputs for selected countries -->
											<div id="authyo-country-hidden-inputs">
												<?php if (!empty($selected_countries)): ?>
													<?php foreach ($selected_countries as $sel_code): ?>
														<input type="hidden"
															name="authyo_cf7_settings[country_config][selected_countries][]"
															value="<?php echo esc_attr($sel_code); ?>"
															class="authyo-country-hidden-input">
													<?php endforeach; ?>
												<?php endif; ?>
											</div>

											<p class="description" style="margin-top: 10px;">
												<?php esc_html_e('Type in the search box above to find and select countries. Selected countries will appear as tags above.', 'authyo-otp-for-contact-form-7'); ?>
											</p>
										</div>
									</div>
								</div>
							</div>
						</div>

						<!-- Country Selector Data Card -->
						<div class="authyo-settings-card">
							<div class="authyo-card-header">
								<h3 class="authyo-card-title">
									<span class="dashicons dashicons-database"></span>
									<?php esc_html_e('Country Selector Data', 'authyo-otp-for-contact-form-7'); ?>
								</h3>
								<p class="authyo-card-subtitle">
									<?php esc_html_e('The country dropdown for phone numbers uses cached data from Authyo API. The cache is automatically refreshed every 7 days.', 'authyo-otp-for-contact-form-7'); ?>
								</p>
							</div>
							<div class="authyo-card-body">
								<div id="country-cache-status" class="authyo-cache-status">
									<div class="authyo-cache-item">
										<strong><?php esc_html_e('Cache Status:', 'authyo-otp-for-contact-form-7'); ?></strong>
										<span
											id="cache-status-text"><?php esc_html_e('Loading...', 'authyo-otp-for-contact-form-7'); ?></span>
									</div>
									<div class="authyo-cache-item">
										<strong><?php esc_html_e('Countries Loaded:', 'authyo-otp-for-contact-form-7'); ?></strong>
										<span id="cache-count-text">-</span>
									</div>
									<div class="authyo-cache-item">
										<strong><?php esc_html_e('Last Updated:', 'authyo-otp-for-contact-form-7'); ?></strong>
										<span id="cache-age-text">-</span>
									</div>
								</div>
								<div style="margin-top: 20px;">
									<button type="button" id="refresh-country-cache" class="button button-secondary">
										<span class="dashicons dashicons-update" style="margin-top: 3px;"></span>
										<?php esc_html_e('Refresh Country List Now', 'authyo-otp-for-contact-form-7'); ?>
									</button>
									<span id="refresh-country-status" style="margin-left: 10px;"></span>
								</div>
							</div>
						</div>

					<!-- Advanced Phone Validation Card -->
					<div class="authyo-settings-card">
						<div class="authyo-card-header">
							<h3 class="authyo-card-title">
								<span class="dashicons dashicons-yes-alt"></span>
								<?php esc_html_e('Advanced Phone Validation', 'authyo-otp-for-contact-form-7'); ?>
							</h3>
							<p class="authyo-card-subtitle">
								<?php esc_html_e('Optional module for accurate, country-specific phone number validation using Google\'s libphonenumber library.', 'authyo-otp-for-contact-form-7'); ?>
							</p>
						</div>
						<div class="authyo-card-body" style="padding: 20px;">
							<div class="authyo-form-field" style="max-width: none;">
								<label class="authyo-checkbox-label" style="display: flex; align-items: start; gap: 10px; cursor: pointer;">
									<input type="checkbox"
										name="authyo_cf7_settings[advanced_phone_validation]"
										value="1"
										<?php checked($s['advanced_phone_validation'] ?? 0, 1); ?>
										style="margin-top: 3px;">
									<div>
										<span style="font-weight: 600; font-size: 14px;">
											<?php esc_html_e('Enable Advanced Phone Validation (libphonenumber)', 'authyo-otp-for-contact-form-7'); ?>
										</span>
										<p class="description" style="margin: 2px 0 0 0;">
											<?php esc_html_e('Uses Google\'s phone number library for accurate country-specific validation. Validates number format, length, and type (mobile/landline) for the selected country. Adds ~150KB to frontend page load when phone fields are present.', 'authyo-otp-for-contact-form-7'); ?>
										</p>
									</div>
								</label>
							</div>
							<div style="margin-top: 15px; padding: 12px; background: #f0f6fc; border-left: 4px solid #72aee6; border-radius: 4px;">
								<p style="margin: 0; color: #50575e; font-size: 13px;">
									<span class="dashicons dashicons-info" style="font-size: 18px; width: 18px; height: 18px; vertical-align: text-bottom; margin-right: 5px;"></span>
									<?php esc_html_e('When enabled, visitors see real-time digit count feedback (e.g., "3 / 10 digits"), landline warnings, and country-specific validation errors. When disabled, the plugin uses basic regex validation with zero additional page load.', 'authyo-otp-for-contact-form-7'); ?>
								</p>
							</div>
						</div>
					</div>
					</div>
				</div>

				<div id="google_sheets" class="cf7-authyo-tab <?php echo $active_tab === 'google_sheets' ? 'active' : ''; ?>">
					<h3><?php esc_html_e('Google Sheets Integration', 'authyo-otp-for-contact-form-7'); ?></h3>
					<p class="description">
						<?php esc_html_e('Enable the global toggle and provide the Web App URL from your Google Apps Script to start syncing entries.', 'authyo-otp-for-contact-form-7'); ?>
					</p>
					<div class="authyo-settings-card">
						<div class="authyo-card-header">
							<h3 class="authyo-card-title">
								<span class="dashicons dashicons-admin-links"></span>
								<?php esc_html_e('Global Settings', 'authyo-otp-for-contact-form-7'); ?>
							</h3>
						</div>
						<div class="authyo-card-body">
							<div class="authyo-form-row">
								<div class="authyo-form-field">
									<label class="authyo-checkbox-label">
										<input type="checkbox" name="authyo_cf7_settings[google_sheets][enabled]" value="1"
											<?php checked(!empty($s['google_sheets']['enabled'])); ?>>
										<strong><?php esc_html_e('Enable Google Sheets Integration', 'authyo-otp-for-contact-form-7'); ?></strong>
									</label>
									<p class="description">
										<?php esc_html_e('Master switch for the Google Sheets integration.', 'authyo-otp-for-contact-form-7'); ?>
									</p>
								</div>
								<div class="authyo-form-field" style="margin-top: 15px;">
									<label for="webapp_url" class="authyo-field-label">
										<?php esc_html_e('Google Apps Script Web App URL', 'authyo-otp-for-contact-form-7'); ?>
									</label>
									<input type="text" name="authyo_cf7_settings[google_sheets][webapp_url]" id="webapp_url"
										value="<?php echo esc_attr($s['google_sheets']['webapp_url'] ?? ''); ?>"
										class="authyo-field-input" placeholder="https://script.google.com/macros/s/.../exec"
										style="width: 100%;" />
									<p class="description">
										<?php esc_html_e('Paste your Google Apps Script Web App URL here.', 'authyo-otp-for-contact-form-7'); ?>
									</p>
								</div>
							</div>
						</div>
					</div>

					<div class="authyo-settings-card" style="margin-top: 30px; border-top: 1px solid #ddd; padding-top: 20px;">
						<div class="authyo-card-header">
							<h3 class="authyo-card-title">
								<span class="dashicons dashicons-layout"></span>
								<?php esc_html_e('Form Field Mapping', 'authyo-otp-for-contact-form-7'); ?>
							</h3>
							<p class="authyo-card-subtitle">
								<?php esc_html_e('Map your Contact Form 7 fields to specific Google Sheets column headers. If left empty, the original field name will be used.', 'authyo-otp-for-contact-form-7'); ?>
							</p>
						</div>
						<div class="authyo-card-body">
							<?php
							$all_cf7_forms = $this->get_cf7_forms();
							$has_gs_forms = false;

							foreach ($all_cf7_forms as $form_info) {
								$fid = (int) $form_info['id'];
								$gs_enabled = !empty($s['google_sheets']['forms'][$fid]);

								if ($gs_enabled) {
									$has_gs_forms = true;
									$contact_form = WPCF7_ContactForm::get_instance($fid);
									if (!$contact_form)
										continue;

									$tags = $contact_form->scan_form_tags();
									$mappings = $s['google_sheets']['mappings'][$fid] ?? [];
									?>
									<div class="authyo-form-mapping-box"
										style="margin-bottom: 25px; padding: 15px; background: #fff; border: 1px solid #ccd0d4; border-radius: 4px;">
										<h4 style="margin-top: 0; border-bottom: 1px solid #eee; padding-bottom: 10px;">
											<span class="dashicons dashicons-feedback" style="vertical-align: middle;"></span>
											<?php echo esc_html($form_info['title']); ?>
											<small style="font-weight: normal; color: #666;">(ID: <?php echo esc_html($fid); ?>)</small>
										</h4>
										<div class="authyo-sheet-name-row"
											style="margin-bottom: 15px; padding: 10px; background: #f9f9f9; border-radius: 4px; border: 1px dashed #ccc;">
											<label style="display: block; margin-bottom: 5px; font-weight: 600;">
												<?php esc_html_e('Google Sheet Tab Name', 'authyo-otp-for-contact-form-7'); ?>
											</label>
											<input type="text"
												name="authyo_cf7_settings[google_sheets][sheet_names][<?php echo esc_attr($fid); ?>]"
												value="<?php echo esc_attr($s['google_sheets']['sheet_names'][$fid] ?? ''); ?>"
												placeholder="<?php echo esc_attr($form_info['title']); ?>" class="regular-text"
												style="width: 100%;" />
											<p class="description" style="margin-top: 5px;">
												<?php esc_html_e('Optional. If left empty, the form title will be used as the tab name.', 'authyo-otp-for-contact-form-7'); ?>
											</p>
										</div>
										<div class="authyo-mapping-fields"
											style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px;">
											<?php
											$field_found = false;
											foreach ($tags as $tag) {
												if (empty($tag->name))
													continue;
												// Skip submit components, etc.
												if (in_array($tag->type, ['submit', 'authyo_email', 'authyo_phone', 'only-country-dropdown']))
													continue;

												$field_found = true;
												$val = $mappings[$tag->name] ?? '';
												?>
												<div class="authyo-mapping-row" style="display: flex; align-items: center; gap: 10px;">
													<div style="flex: 1; font-weight: 500; color: #2c3338;">
														<code><?php echo esc_html($tag->name); ?></code>
														<span
															style="font-size: 11px; color: #999; display: block;">(<?php echo esc_html($tag->type); ?>)</span>
													</div>
													<div style="flex: 2;">
														<input type="text"
															name="authyo_cf7_settings[google_sheets][mappings][<?php echo esc_attr($fid); ?>][<?php echo esc_attr($tag->name); ?>]"
															value="<?php echo esc_attr($val); ?>"
															placeholder="<?php echo esc_attr($tag->name); ?>" class="regular-text"
															style="width: 100%;" />
													</div>
												</div>
												<?php
											}

											if (!$field_found) {
												echo '<p class="description">' . esc_html__('No input fields found in this form.', 'authyo-otp-for-contact-form-7') . '</p>';
											}
											?>
										</div>
									</div>
									<?php
								}
							}

							if (!$has_gs_forms) {
								echo '<div class="notice notice-info inline"><p>';
								esc_html_e('No forms have Google Sheets integration enabled. Enable it in the "Form Integration" tab first.', 'authyo-otp-for-contact-form-7');
								echo '</p></div>';
							}
							?>
						</div>
					</div>
				</div>

				<div id="gs_howto" class="cf7-authyo-tab <?php echo $active_tab === 'gs_howto' ? 'active' : ''; ?>">
					<div class="authyo-info-grid">
						<div class="authyo-info-card" style="grid-column: span 2;">
							<div class="authyo-info-header">
								<h3><?php esc_html_e('How to Setup Google Sheets Integration', 'authyo-otp-for-contact-form-7'); ?>
								</h3>
							</div>
							<div class="authyo-info-body">
								<ol>
									<li><?php esc_html_e('Create a new Google Sheet.', 'authyo-otp-for-contact-form-7'); ?>
									</li>
									<li><?php esc_html_e('Navigate to', 'authyo-otp-for-contact-form-7'); ?>
										<strong>Extensions > Apps Script</strong>.
									</li>
									<li><?php esc_html_e('Delete any existing code and paste the following script:', 'authyo-otp-for-contact-form-7'); ?>
									</li>
								</ol>
								<div class="authyo-code-container">
									<button type="button" class="authyo-copy-btn" title="<?php esc_attr_e('Copy to clipboard', 'authyo-otp-for-contact-form-7'); ?>">
										<span class="dashicons dashicons-clipboard copy-default-icon"></span>
										<span class="dashicons dashicons-yes copy-success-icon"></span>
									</button>
									<pre class="authyo-code-block"><code>function doPost(e) {
  /**
   * Authyo Google Sheets Script v1.1
   * Supports mapping and dynamic tabs.
   */
  try {
    var data = JSON.parse(e.postData.contents);
    var sheetName = data['_sheet_name'] || "Form Submissions";
    console.log("Routing to: " + sheetName);

    // Remove internal routing key
    delete data['_sheet_name'];

    var ss = SpreadsheetApp.getActiveSpreadsheet();
    var sheet = ss.getSheetByName(sheetName);

    // Create sheet if it doesn't exist
    if (!sheet) {
      sheet = ss.insertSheet(sheetName);
      var headers = Object.keys(data);
      sheet.appendRow(headers);
      sheet.getRange(1, 1, 1, headers.length).setFontWeight("bold").setBackground("#f3f3f3");
    }

    var headers = sheet.getRange(1, 1, 1, sheet.getLastColumn()).getValues()[0];
    var newRow = headers.map(function(header) {
      var val = data[header] !== undefined ? data[header] : "";
      // Prefix with single quote if it starts with = to avoid formula errors
      if (typeof val === 'string' && val.indexOf('=') === 0) val = "'" + val;
      return val;
    });

    sheet.appendRow(newRow);

    return ContentService.createTextOutput(JSON.stringify({"result": "success", "sheet": sheetName}))
      .setMimeType(ContentService.MimeType.JSON);

  } catch (error) {
    console.error(error.toString());
    return ContentService.createTextOutput(JSON.stringify({"result": "error", "message": error.toString()}))
      .setMimeType(ContentService.MimeType.JSON);
  }
}</code></pre>
								</div>
								<ol start="4">
									<li><?php esc_html_e('Click the', 'authyo-otp-for-contact-form-7'); ?>
										<strong>Deploy</strong>
										<?php esc_html_e('button and select', 'authyo-otp-for-contact-form-7'); ?>
										<strong>Manage Deployments</strong>.
									</li>
									<li><?php esc_html_e('Click the', 'authyo-otp-for-contact-form-7'); ?> <strong>pencil
											(Edit)</strong> icon, then in the <strong>Version</strong> dropdown, select
										<strong>New version</strong>.
									</li>
									<li><?php esc_html_e('Select type:', 'authyo-otp-for-contact-form-7'); ?> <strong>Web
											App</strong>.</li>
									<li><?php esc_html_e('Set', 'authyo-otp-for-contact-form-7'); ?> <strong>Execute
											as:</strong> "Me" <?php esc_html_e('and', 'authyo-otp-for-contact-form-7'); ?>
										<strong>Who has access:</strong> "Anyone".
									</li>
									<li><?php esc_html_e('Click', 'authyo-otp-for-contact-form-7'); ?>
										<strong>Deploy</strong>,
										<?php esc_html_e('authorize the script, and copy the', 'authyo-otp-for-contact-form-7'); ?>
										<strong>Web App URL</strong>.
									</li>
									<li><?php esc_html_e('Paste this URL into the', 'authyo-otp-for-contact-form-7'); ?>
										<strong>Google Sheets</strong>
										<?php esc_html_e('tab in this plugin\'s settings.', 'authyo-otp-for-contact-form-7'); ?>
									</li>
									<li><?php esc_html_e('In the', 'authyo-otp-for-contact-form-7'); ?> <strong>Form
											Integration</strong>
										<?php esc_html_e('tab, check the "GS Integration" box for the forms you want to sync.', 'authyo-otp-for-contact-form-7'); ?>
									</li>
								</ol>
							</div>
						</div>
					</div>
				</div>

				<div id="forms" class="cf7-authyo-tab <?php echo $active_tab === 'forms' ? 'active' : ''; ?>">
					<h3><?php esc_html_e('Enable OTP for Forms', 'authyo-otp-for-contact-form-7'); ?></h3>
					<p class="description" style="margin-bottom: 20px;">
						<?php esc_html_e('Enable OTP verification for your Contact Form 7 forms. You can optionally set a redirect URL for each form - users will be redirected to that URL after successful form submission.', 'authyo-otp-for-contact-form-7'); ?>
					</p>
					<?php
					$forms = $this->get_cf7_forms();
					if (!empty($forms)) {
						echo '<table class="widefat striped"><thead><tr><th>' . esc_html__('Form', 'authyo-otp-for-contact-form-7') . '</th><th>' . esc_html__('Enable OTP', 'authyo-otp-for-contact-form-7') . '</th><th>' . esc_html__('GS Integration', 'authyo-otp-for-contact-form-7') . '</th><th>' . esc_html__('Redirect URL (Optional)', 'authyo-otp-for-contact-form-7') . '</th></tr></thead><tbody>';
						foreach ($forms as $form_row) {
							$id = $form_row['id'];
							$title = $form_row['title'];
							$form_cfg = $s['forms'][$id] ?? ['enabled' => 0, 'target_field' => '', 'channel' => 'email', 'redirect_url' => ''];
							$redirect_url = $form_cfg['redirect_url'] ?? '';
							$gs_enabled = $s['google_sheets']['forms'][$id] ?? 0;
							echo '<tr>';
							echo '<td>' . esc_html($title) . ' <small>(ID: ' . esc_html($id) . ')</small></td>';
							echo '<td><input type="checkbox" name="authyo_cf7_settings[forms][' . esc_attr($id) . '][enabled]" ' . checked(!empty($form_cfg['enabled']), true, false) . '></td>';
							echo '<td><input type="checkbox" name="authyo_cf7_settings[forms][' . esc_attr($id) . '][gs_enabled]" value="1" ' . checked($gs_enabled, 1, false) . '></td>';
							echo '<td><input type="url" name="authyo_cf7_settings[forms][' . esc_attr($id) . '][redirect_url]" value="' . esc_attr($redirect_url) . '" class="regular-text" placeholder="' . esc_attr__('https://example.com/thank-you', 'authyo-otp-for-contact-form-7') . '" /></td>';
							echo '</tr>';
						}
						echo '</tbody></table>';
					} else {
						echo '<p>' . esc_html__('No Contact Form 7 forms found. Create one under "Contact → Contact Forms".', 'authyo-otp-for-contact-form-7') . '</p>';
					}
					?>
					<div style="margin-top: 20px; padding: 15px; background: #f0f6fc; border-left: 4px solid #0073aa;">
						<h4 style="margin-top: 0;">
							<?php esc_html_e('📌 Field Detection Now Automatic', 'authyo-otp-for-contact-form-7'); ?>
						</h4>
						<p><?php esc_html_e('The plugin now automatically detects email and phone fields based on the shortcodes you use in your forms:', 'authyo-otp-for-contact-form-7'); ?>
						</p>
						<ul>
							<li><strong>[authyo_email]</strong>
								<?php esc_html_e('— Auto-detects email fields (type="email" or name containing "email")', 'authyo-otp-for-contact-form-7'); ?>
							</li>
							<li><strong>[authyo_phone]</strong>
								<?php esc_html_e('— Auto-detects phone fields (type="tel" or name containing "phone"/"tel")', 'authyo-otp-for-contact-form-7'); ?>
							</li>
						</ul>
						<p><?php esc_html_e('No manual field mapping needed! See the "How to Use" tab for examples.', 'authyo-otp-for-contact-form-7'); ?>
						</p>
					</div>
				</div>

				<div id="howto" class="cf7-authyo-tab <?php echo $active_tab === 'howto' ? 'active' : ''; ?>">
					<!-- Tutorial Video - Compact inline style -->
					<div
						style="background: #f8f9fa; border: 1px solid #dcdcde; border-radius: 6px; padding: 20px; margin-bottom: 30px;">
						<div style="display: flex; align-items: center; gap: 15px; margin-bottom: 15px;">
							<span class="dashicons dashicons-video-alt3" style="font-size: 24px; color: #2271b1;"></span>
							<div>
								<h3 style="margin: 0 0 5px 0; font-size: 16px;">
									<?php esc_html_e('Video Tutorial', 'authyo-otp-for-contact-form-7'); ?>
								</h3>
								<p style="margin: 0; color: #646970; font-size: 13px;">
									<?php esc_html_e('Watch this comprehensive tutorial to learn how to set up and use the Authyo OTP for CF7 plugin', 'authyo-otp-for-contact-form-7'); ?>
								</p>
							</div>
						</div>
						<?php $this->render_youtube_video(); ?>
					</div>

					<div class="authyo-info-grid">
						<div class="authyo-info-card">
							<div class="authyo-info-header">
								<h3><?php esc_html_e('Setup Instructions', 'authyo-otp-for-contact-form-7'); ?></h3>
							</div>
							<div class="authyo-info-body">
								<ol>
									<li><?php esc_html_e('Go to', 'authyo-otp-for-contact-form-7'); ?> <a
											href="https://app.authyo.io/account/welcome?utm_source=plugin-authyo-otp-for-contact-form-7"
											target="_blank" rel="noopener">https://authyo.io/</a>
										<?php esc_html_e('and set up a free account.', 'authyo-otp-for-contact-form-7'); ?>
									</li>
									<li><?php esc_html_e('Enter your email to get an OTP and create your account.', 'authyo-otp-for-contact-form-7'); ?>
									</li>
									<li><?php esc_html_e('In the left menu, go to', 'authyo-otp-for-contact-form-7'); ?>
										<strong><?php esc_html_e('Application', 'authyo-otp-for-contact-form-7'); ?></strong>
										<?php esc_html_e('tab.', 'authyo-otp-for-contact-form-7'); ?>
									</li>
									<li><?php esc_html_e('Click on', 'authyo-otp-for-contact-form-7'); ?>
										<strong><?php esc_html_e('Create Application', 'authyo-otp-for-contact-form-7'); ?></strong>
										<?php esc_html_e('button.', 'authyo-otp-for-contact-form-7'); ?>
									</li>
									<li><?php esc_html_e('Add an application name and configure OTP settings (expiry, length, etc.).', 'authyo-otp-for-contact-form-7'); ?>
									</li>
									<li><?php esc_html_e('Click', 'authyo-otp-for-contact-form-7'); ?>
										<strong><?php esc_html_e('Create', 'authyo-otp-for-contact-form-7'); ?></strong>.
									</li>
									<li><?php esc_html_e('Copy', 'authyo-otp-for-contact-form-7'); ?>
										<strong><?php esc_html_e('App ID', 'authyo-otp-for-contact-form-7'); ?></strong>,
										<strong><?php esc_html_e('Client ID', 'authyo-otp-for-contact-form-7'); ?></strong>,
										<strong><?php esc_html_e('Client Secret', 'authyo-otp-for-contact-form-7'); ?></strong>
										<?php esc_html_e('into the General tab above.', 'authyo-otp-for-contact-form-7'); ?>
									</li>
									<li><?php esc_html_e('Enable the desired channels in the', 'authyo-otp-for-contact-form-7'); ?>
										<strong><?php esc_html_e('Verification Methods', 'authyo-otp-for-contact-form-7'); ?></strong>
										<?php esc_html_e('tab.', 'authyo-otp-for-contact-form-7'); ?>
									</li>
									<li><?php esc_html_e('Enable OTP for your forms in the', 'authyo-otp-for-contact-form-7'); ?>
										<strong><?php esc_html_e('Form Integration', 'authyo-otp-for-contact-form-7'); ?></strong>
										<?php esc_html_e('tab.', 'authyo-otp-for-contact-form-7'); ?>
									</li>
									<li><?php esc_html_e('Add shortcodes to your Contact Form 7 forms (see examples below).', 'authyo-otp-for-contact-form-7'); ?>
									</li>
								</ol>
							</div>
						</div>

						<div class="authyo-info-card">
							<div class="authyo-info-header">
								<h3><?php esc_html_e('💡 Key Features', 'authyo-otp-for-contact-form-7'); ?></h3>
							</div>
							<div class="authyo-info-body">
								<ul>
									<li><?php esc_html_e('Auto-detects email/phone fields — no manual configuration needed', 'authyo-otp-for-contact-form-7'); ?>
									</li>
									<li><?php esc_html_e('Phone OTP includes fallback options (WhatsApp → SMS → Voice)', 'authyo-otp-for-contact-form-7'); ?>
									</li>
									<li><?php esc_html_e('Configurable primary method and fallback timer', 'authyo-otp-for-contact-form-7'); ?>
									</li>
									<li><?php esc_html_e('Fully responsive and accessible UI', 'authyo-otp-for-contact-form-7'); ?>
									</li>
									<li><?php esc_html_e('Standalone country dropdown shortcode for phone fields', 'authyo-otp-for-contact-form-7'); ?>
									</li>
								</ul>
							</div>
						</div>
					</div>

					<h3 style="margin-top: 30px;"><?php esc_html_e('Shortcode Usage', 'authyo-otp-for-contact-form-7'); ?>
					</h3>

					<div class="authyo-shortcode-grid">
						<div class="authyo-shortcode-card">
							<div class="authyo-shortcode-header">
								<h4><?php esc_html_e('📧 Email OTP Only', 'authyo-otp-for-contact-form-7'); ?></h4>
							</div>
							<div class="authyo-shortcode-body">
								<p><?php esc_html_e('Basic email verification setup:', 'authyo-otp-for-contact-form-7'); ?></p>
								<div class="authyo-code-container">
									<button type="button" class="authyo-copy-btn"
										title="<?php esc_attr_e('Copy to clipboard', 'authyo-otp-for-contact-form-7'); ?>">
										<span class="dashicons dashicons-clipboard copy-default-icon"></span>
										<span class="dashicons dashicons-yes copy-success-icon"></span>
									</button>
									<pre class="authyo-code-block"><code>&lt;label&gt; Your Email
																							[email* your-email] [authyo_email]
																						&lt;/label&gt;

																						[submit "Submit"]</code></pre>
								</div>
							</div>
						</div>

						<div class="authyo-shortcode-card">
							<div class="authyo-shortcode-header">
								<h4><?php esc_html_e('📱 Phone OTP Only', 'authyo-otp-for-contact-form-7'); ?></h4>
							</div>
							<div class="authyo-shortcode-body">
								<p><?php esc_html_e('Phone verification (SMS/WhatsApp/Voice):', 'authyo-otp-for-contact-form-7'); ?>
								</p>
								<div class="authyo-code-container">
									<button type="button" class="authyo-copy-btn"
										title="<?php esc_attr_e('Copy to clipboard', 'authyo-otp-for-contact-form-7'); ?>">
										<span class="dashicons dashicons-clipboard copy-default-icon"></span>
										<span class="dashicons dashicons-yes copy-success-icon"></span>
									</button>
									<pre class="authyo-code-block"><code>&lt;label&gt; Your Phone
																							[tel* your-phone] [authyo_phone]
																						&lt;/label&gt;

																						[submit "Submit"]</code></pre>
								</div>
							</div>
						</div>

						<div class="authyo-shortcode-card">
							<div class="authyo-shortcode-header">
								<h4><?php esc_html_e('🔄 Dual Channel', 'authyo-otp-for-contact-form-7'); ?></h4>
							</div>
							<div class="authyo-shortcode-body">
								<p><?php esc_html_e('Both email and phone verification:', 'authyo-otp-for-contact-form-7'); ?>
								</p>
								<div class="authyo-code-container">
									<button type="button" class="authyo-copy-btn"
										title="<?php esc_attr_e('Copy to clipboard', 'authyo-otp-for-contact-form-7'); ?>">
										<span class="dashicons dashicons-clipboard copy-default-icon"></span>
										<span class="dashicons dashicons-yes copy-success-icon"></span>
									</button>
									<pre class="authyo-code-block"><code>&lt;label&gt; Email
																							[email* your-email] [authyo_email]
																						&lt;/label&gt;

																						&lt;label&gt; Phone
																							[tel* your-phone] [authyo_phone]
																						&lt;/label&gt;

																						[submit "Submit"]</code></pre>
								</div>
							</div>
						</div>

						<div class="authyo-shortcode-card">
							<div class="authyo-shortcode-header">
								<h4><?php esc_html_e('🌍 Country Dropdown', 'authyo-otp-for-contact-form-7'); ?></h4>
							</div>
							<div class="authyo-shortcode-body">
								<p><?php esc_html_e('Load dropdown without OTP:', 'authyo-otp-for-contact-form-7'); ?></p>
								<div class="authyo-code-container">
									<button type="button" class="authyo-copy-btn"
										title="<?php esc_attr_e('Copy to clipboard', 'authyo-otp-for-contact-form-7'); ?>">
										<span class="dashicons dashicons-clipboard copy-default-icon"></span>
										<span class="dashicons dashicons-yes copy-success-icon"></span>
									</button>
									<pre class="authyo-code-block"><code>&lt;label&gt; Your Phone
																							[tel* your-phone] [only-country-dropdown]
																						&lt;/label&gt;

																						[submit "Submit"]</code></pre>
								</div>
							</div>
						</div>

						<div class="authyo-shortcode-card">
							<div class="authyo-shortcode-header">
								<h4><?php esc_html_e('💬 WhatsApp Only', 'authyo-otp-for-contact-form-7'); ?></h4>
							</div>
							<div class="authyo-shortcode-body">
								<p><?php esc_html_e('Force primary method to WhatsApp:', 'authyo-otp-for-contact-form-7'); ?>
								</p>
								<div class="authyo-code-container">
									<button type="button" class="authyo-copy-btn"
										title="<?php esc_attr_e('Copy to clipboard', 'authyo-otp-for-contact-form-7'); ?>">
										<span class="dashicons dashicons-clipboard copy-default-icon"></span>
										<span class="dashicons dashicons-yes copy-success-icon"></span>
									</button>
									<pre class="authyo-code-block"><code>&lt;label&gt; WhatsApp
																							[tel* your-phone] [authyo_phone]
																						&lt;/label&gt;</code></pre>
								</div>
								<p style="font-size: 11px; margin-top: 10px;">
									<?php esc_html_e('Set "Primary Phone Method" to WhatsApp in the Verification Methods tab.', 'authyo-otp-for-contact-form-7'); ?>
								</p>
							</div>
						</div>

						<div class="authyo-shortcode-card">
							<div class="authyo-shortcode-header">
								<h4><?php esc_html_e('⚙️ Auto-Detection', 'authyo-otp-for-contact-form-7'); ?></h4>
							</div>
							<div class="authyo-shortcode-body">
								<p><?php esc_html_e('The plugin scans for fields with types "email" or "tel" nearby the shortcode.', 'authyo-otp-for-contact-form-7'); ?>
								</p>
								<p style="font-size: 11px;">
									<?php esc_html_e('If multiple fields exist, it uses the one closest to the shortcode.', 'authyo-otp-for-contact-form-7'); ?>
								</p>
							</div>
						</div>
					</div>


					<p class="description" style="margin-top: 20px;">
						<?php esc_html_e('When both shortcodes are present, users can choose which channel(s) to verify. The plugin automatically detects which shortcodes are used in your form.', 'authyo-otp-for-contact-form-7'); ?>
					</p>
				</div>

				<div id="leads" class="cf7-authyo-tab <?php echo $active_tab === 'leads' ? 'active' : ''; ?>">
					<div class="authyo-settings-card">
						<div class="authyo-card-header">
							<h3 class="authyo-card-title">
								<span class="dashicons dashicons-groups"></span>
								<?php esc_html_e('Lead Management', 'authyo-otp-for-contact-form-7'); ?>
							</h3>
							<p class="authyo-card-subtitle">
								<?php esc_html_e('View and manage form submissions captured by Authyo OTP.', 'authyo-otp-for-contact-form-7'); ?>
							</p>
						</div>
						<div class="authyo-card-body" style="padding: 0;">
							<?php
							$leads_manager = new CF7_Authyo_Leads_Manager();
							$distinct_forms = $leads_manager->get_distinct_forms();

							// Read filter values from URL (read-only display filters on admin page, no state change)
							// phpcs:ignore WordPress.Security.NonceVerification.Recommended
							$filter_status    = isset($_GET['lead_status']) ? sanitize_text_field(wp_unslash($_GET['lead_status'])) : '';
							// phpcs:ignore WordPress.Security.NonceVerification.Recommended
							$filter_form_id   = isset($_GET['lead_form_id']) ? (int) $_GET['lead_form_id'] : 0;
							// phpcs:ignore WordPress.Security.NonceVerification.Recommended
							$filter_date_from = isset($_GET['lead_date_from']) ? sanitize_text_field(wp_unslash($_GET['lead_date_from'])) : '';
							// phpcs:ignore WordPress.Security.NonceVerification.Recommended
							$filter_date_to   = isset($_GET['lead_date_to']) ? sanitize_text_field(wp_unslash($_GET['lead_date_to'])) : '';
							// phpcs:ignore WordPress.Security.NonceVerification.Recommended
							$leads_paged      = isset($_GET['leads_paged']) ? max(1, (int) $_GET['leads_paged']) : 1;
							// phpcs:ignore WordPress.Security.NonceVerification.Recommended
							$per_page         = isset($_GET['leads_per_page']) ? max(1, (int) $_GET['leads_per_page']) : 20;

							$result = $leads_manager->get_leads_filtered([
								'status'    => $filter_status,
								'form_id'   => $filter_form_id,
								'date_from' => $filter_date_from,
								'date_to'   => $filter_date_to,
								'per_page'  => $per_page,
								'paged'     => $leads_paged,
							]);
							$leads       = $result['leads'];
							$total_leads = $result['total'];
							$total_pages = $per_page > 0 ? (int) ceil($total_leads / $per_page) : 1;
							$has_filters = $filter_status || $filter_form_id || $filter_date_from || $filter_date_to;
							?>

							<!-- Filters Bar -->
							<div class="authyo-leads-filters">
								<div class="authyo-leads-filters-row">
									<div class="authyo-leads-filter-group">
										<label for="authyo-filter-status"><?php esc_html_e('Status', 'authyo-otp-for-contact-form-7'); ?></label>
										<select id="authyo-filter-status" class="authyo-leads-filter-select">
											<option value=""><?php esc_html_e('All Statuses', 'authyo-otp-for-contact-form-7'); ?></option>
											<option value="verified" <?php selected($filter_status, 'verified'); ?>><?php esc_html_e('Verified', 'authyo-otp-for-contact-form-7'); ?></option>
											<option value="skipped" <?php selected($filter_status, 'skipped'); ?>><?php esc_html_e('Skipped', 'authyo-otp-for-contact-form-7'); ?></option>
											<option value="unverified" <?php selected($filter_status, 'unverified'); ?>><?php esc_html_e('Unverified', 'authyo-otp-for-contact-form-7'); ?></option>
										</select>
									</div>
									<div class="authyo-leads-filter-group">
										<label for="authyo-filter-form"><?php esc_html_e('Form', 'authyo-otp-for-contact-form-7'); ?></label>
										<select id="authyo-filter-form" class="authyo-leads-filter-select">
											<option value="0"><?php esc_html_e('All Forms', 'authyo-otp-for-contact-form-7'); ?></option>
											<?php foreach ($distinct_forms as $form): ?>
												<option value="<?php echo esc_attr($form->form_id); ?>" <?php selected($filter_form_id, (int) $form->form_id); ?>>
													<?php echo esc_html($form->form_title); ?>
												</option>
											<?php endforeach; ?>
										</select>
									</div>
									<div class="authyo-leads-filter-group">
										<label for="authyo-filter-date-from"><?php esc_html_e('From', 'authyo-otp-for-contact-form-7'); ?></label>
										<input type="date" id="authyo-filter-date-from" class="authyo-leads-filter-date" value="<?php echo esc_attr($filter_date_from); ?>">
									</div>
									<div class="authyo-leads-filter-group">
										<label for="authyo-filter-date-to"><?php esc_html_e('To', 'authyo-otp-for-contact-form-7'); ?></label>
										<input type="date" id="authyo-filter-date-to" class="authyo-leads-filter-date" value="<?php echo esc_attr($filter_date_to); ?>">
									</div>
									<div class="authyo-leads-filter-actions">
										<button type="button" id="authyo-leads-filter-btn" class="button button-primary">
											<span class="dashicons dashicons-filter"></span>
											<?php esc_html_e('Filter', 'authyo-otp-for-contact-form-7'); ?>
										</button>
										<?php if ($has_filters): ?>
											<button type="button" id="authyo-leads-clear-filters-btn" class="button">
												<?php esc_html_e('Clear', 'authyo-otp-for-contact-form-7'); ?>
											</button>
										<?php endif; ?>
									</div>
								</div>
							</div>

							<!-- Bulk Actions Bar -->
							<div class="authyo-leads-bulk-bar">
								<div class="authyo-leads-bulk-left">
									<select id="authyo-leads-bulk-action" class="authyo-leads-filter-select">
										<option value=""><?php esc_html_e('Bulk Actions', 'authyo-otp-for-contact-form-7'); ?></option>
										<option value="delete"><?php esc_html_e('Delete Selected', 'authyo-otp-for-contact-form-7'); ?></option>
									</select>
									<button type="button" id="authyo-leads-bulk-apply" class="button">
										<?php esc_html_e('Apply', 'authyo-otp-for-contact-form-7'); ?>
									</button>
									<span id="authyo-leads-selected-count" class="authyo-leads-selected-info" style="display:none;"></span>
								</div>
								<div class="authyo-leads-bulk-right">
									<span class="authyo-leads-total-count">
										<?php
										printf(
											/* translators: %d: total lead count */
											esc_html__('%d lead(s) found', 'authyo-otp-for-contact-form-7'),
											(int) $total_leads
										);
										?>
									</span>
									<button type="button" id="authyo-leads-export-btn" class="button" <?php echo empty($leads) ? 'disabled' : ''; ?>>
										<span class="dashicons dashicons-download"></span>
										<?php esc_html_e('Export CSV', 'authyo-otp-for-contact-form-7'); ?>
									</button>
								</div>
							</div>

							<table class="wp-list-table widefat fixed striped" id="authyo-leads-table">
								<thead>
									<tr>
										<td class="manage-column column-cb check-column" style="width: 40px; padding: 10px 0 10px 10px;">
											<input type="checkbox" id="authyo-leads-select-all" title="<?php esc_attr_e('Select All', 'authyo-otp-for-contact-form-7'); ?>">
										</td>
										<th style="width: 50px;"><?php esc_html_e('ID', 'authyo-otp-for-contact-form-7'); ?></th>
										<th><?php esc_html_e('Date', 'authyo-otp-for-contact-form-7'); ?></th>
										<th><?php esc_html_e('Form Title', 'authyo-otp-for-contact-form-7'); ?></th>
										<th><?php esc_html_e('Lead Details', 'authyo-otp-for-contact-form-7'); ?></th>
										<th><?php esc_html_e('Status', 'authyo-otp-for-contact-form-7'); ?></th>
										<th><?php esc_html_e('Channel', 'authyo-otp-for-contact-form-7'); ?></th>
										<th style="width: 80px;"><?php esc_html_e('WhatsApp', 'authyo-otp-for-contact-form-7'); ?></th>
										<th style="width: 100px;"><?php esc_html_e('Actions', 'authyo-otp-for-contact-form-7'); ?></th>
									</tr>
								</thead>
								<tbody>
									<?php if (empty($leads)): ?>
										<tr>
											<td colspan="9" style="padding: 20px; text-align: center; color: #666;">
												<?php
												if ($has_filters) {
													esc_html_e('No leads match your filters.', 'authyo-otp-for-contact-form-7');
												} else {
													esc_html_e('No leads found yet.', 'authyo-otp-for-contact-form-7');
												}
												?>
											</td>
										</tr>
									<?php else:
										foreach ($leads as $lead):
											$data = json_decode($lead->lead_data, true);
											?>
											<tr data-lead-id="<?php echo esc_attr($lead->id); ?>">
												<td class="check-column" style="padding: 10px 0 10px 10px;">
													<input type="checkbox" class="authyo-lead-checkbox" value="<?php echo esc_attr($lead->id); ?>">
												</td>
												<td><?php echo esc_html($lead->id); ?></td>
												<td><?php echo esc_html($lead->created_at); ?></td>
												<td><?php echo esc_html($lead->form_title); ?></td>
												<td>
													<div style="max-height: 100px; overflow-y: auto; font-size: 11px;">
														<?php if (is_array($data)):
															foreach ($data as $key => $val): ?>
																<strong><?php echo esc_html($key); ?>:</strong>
																<?php echo esc_html(is_array($val) ? implode(', ', $val) : $val); ?><br>
															<?php endforeach;
														endif; ?>
													</div>
												</td>
												<td>
													<?php
													$status_lower = strtolower($lead->verification_status);
													if (strpos($status_lower, 'verified') !== false && strpos($status_lower, 'unverified') === false):
														?>
														<span class="authyo-lead-status authyo-lead-status-verified">
															<span class="dashicons dashicons-yes-alt"
																style="font-size: 14px; width: 14px; height: 14px; vertical-align: middle;"></span>
															<?php echo esc_html($lead->verification_status); ?>
														</span>
													<?php elseif (strpos($status_lower, 'skipped') !== false): ?>
														<span class="authyo-lead-status authyo-lead-status-skipped">
															<span class="dashicons dashicons-warning"
																style="font-size: 14px; width: 14px; height: 14px; vertical-align: middle;"></span>
															<?php echo esc_html($lead->verification_status); ?>
														</span>
													<?php else: ?>
														<span class="authyo-lead-status authyo-lead-status-unverified">
															<?php echo esc_html($lead->verification_status); ?>
														</span>
													<?php endif; ?>
												</td>
												<td><?php echo esc_html(strtoupper($lead->verification_channel)); ?></td>
												<td style="text-align:center;">
													<?php
													$wa_status = $lead->whatsapp_status ?? null;
													if ( $wa_status === 'sent' ) {
														echo '<span style="display:inline-block;padding:2px 8px;border-radius:10px;font-size:11px;font-weight:600;background:#d4edda;color:#155724;">' . esc_html__( 'Sent', 'authyo-otp-for-contact-form-7' ) . '</span>';
													} elseif ( $wa_status === 'failed' ) {
														echo '<span style="display:inline-block;padding:2px 8px;border-radius:10px;font-size:11px;font-weight:600;background:#f8d7da;color:#721c24;">' . esc_html__( 'Failed', 'authyo-otp-for-contact-form-7' ) . '</span>';
													} else {
														echo '<span style="color:#aaa;font-size:13px;">&#8212;</span>';
													}
													?>
												</td>
												<td>
													<a href="<?php echo esc_url(wp_nonce_url(admin_url('admin.php?page=authyo-cf7&tab=leads&action=delete_lead&lead_id=' . $lead->id), 'delete_lead_' . $lead->id)); ?>"
														class="button button-small button-link-delete"
														onclick="return confirm('<?php esc_attr_e('Are you sure you want to delete this lead?', 'authyo-otp-for-contact-form-7'); ?>');">
														<?php esc_html_e('Delete', 'authyo-otp-for-contact-form-7'); ?>
													</a>
												</td>
											</tr>
										<?php endforeach;
									endif; ?>
								</tbody>
							</table>

							<div class="authyo-leads-pagination">
								<div class="authyo-leads-pagination-left">
									<label for="authyo-leads-per-page"><?php esc_html_e('Show', 'authyo-otp-for-contact-form-7'); ?></label>
									<select id="authyo-leads-per-page" class="authyo-leads-filter-select authyo-leads-per-page-select">
										<?php foreach ([10, 20, 50, 100] as $opt): ?>
											<option value="<?php echo esc_attr($opt); ?>" <?php selected($per_page, $opt); ?>><?php echo esc_html($opt); ?></option>
										<?php endforeach; ?>
									</select>
									<label><?php esc_html_e('entries per page', 'authyo-otp-for-contact-form-7'); ?></label>
								</div>
								<?php if ($total_pages > 1): ?>
									<span class="authyo-leads-pagination-info">
										<?php
										printf(
											/* translators: 1: current page, 2: total pages */
											esc_html__('Page %1$d of %2$d', 'authyo-otp-for-contact-form-7'),
											(int) $leads_paged,
											(int) $total_pages
										);
										?>
									</span>
									<div class="authyo-leads-pagination-links">
										<?php
										$base_url = admin_url('admin.php?page=authyo-cf7&tab=leads');
										if ($filter_status) $base_url = add_query_arg('lead_status', $filter_status, $base_url);
										if ($filter_form_id) $base_url = add_query_arg('lead_form_id', $filter_form_id, $base_url);
										if ($filter_date_from) $base_url = add_query_arg('lead_date_from', $filter_date_from, $base_url);
										if ($filter_date_to) $base_url = add_query_arg('lead_date_to', $filter_date_to, $base_url);
										if ($per_page !== 20) $base_url = add_query_arg('leads_per_page', $per_page, $base_url);

										if ($leads_paged > 1): ?>
											<a href="<?php echo esc_url(add_query_arg('leads_paged', 1, $base_url)); ?>" class="button button-small">&laquo;</a>
											<a href="<?php echo esc_url(add_query_arg('leads_paged', $leads_paged - 1, $base_url)); ?>" class="button button-small">&lsaquo;</a>
										<?php endif;

										$start = max(1, $leads_paged - 2);
										$end = min($total_pages, $leads_paged + 2);

										for ($i = $start; $i <= $end; $i++):
											if ($i === $leads_paged): ?>
												<span class="button button-small button-primary authyo-leads-page-current"><?php echo esc_html($i); ?></span>
											<?php else: ?>
												<a href="<?php echo esc_url(add_query_arg('leads_paged', $i, $base_url)); ?>" class="button button-small"><?php echo esc_html($i); ?></a>
											<?php endif;
										endfor;

										if ($leads_paged < $total_pages): ?>
											<a href="<?php echo esc_url(add_query_arg('leads_paged', $leads_paged + 1, $base_url)); ?>" class="button button-small">&rsaquo;</a>
											<a href="<?php echo esc_url(add_query_arg('leads_paged', $total_pages, $base_url)); ?>" class="button button-small">&raquo;</a>
										<?php endif; ?>
									</div>
								<?php endif; ?>
							</div>
						</div>
					</div>
				</div>

				<!-- WhatsApp Notify Tab -->
				<div id="whatsapp_notify" class="cf7-authyo-tab <?php echo $active_tab === 'whatsapp_notify' ? 'active' : ''; ?>">

					<?php
					$wn           = $s['whatsapp_notify'] ?? [];
					$wn_on        = ! empty( $wn['enabled'] );
					$wn_phone     = $wn['admin_phone'] ?? '';
					$wn_forms     = $wn['forms'] ?? [];
					$all_wn_forms = $this->get_cf7_forms();
					?>

					<!-- Global Settings Card -->
					<div class="authyo-settings-card">
						<div class="authyo-card-header">
							<h3 class="authyo-card-title">
								<span class="dashicons dashicons-whatsapp"></span>
								<?php esc_html_e( 'WhatsApp Notifications', 'authyo-otp-for-contact-form-7' ); ?>
							</h3>
							<p class="authyo-card-subtitle">
								<?php esc_html_e( 'Receive a WhatsApp message on your number every time someone submits a verified form. Uses your existing Authyo credentials — no extra setup needed.', 'authyo-otp-for-contact-form-7' ); ?>
							</p>
						</div>
						<div class="authyo-card-body">

							<!-- Master enable toggle -->
							<label class="authyo-checkbox-label" style="display:flex;align-items:flex-start;gap:10px;cursor:pointer;">
								<input type="checkbox"
									name="authyo_cf7_settings[whatsapp_notify][enabled]"
									value="1"
									<?php checked( $wn_on ); ?>
									style="margin-top:3px;">
								<div>
									<span style="font-weight:600;font-size:14px;">
										<?php esc_html_e( 'Enable WhatsApp Notifications', 'authyo-otp-for-contact-form-7' ); ?>
									</span>
									<p class="description" style="margin:2px 0 0 0;">
										<?php esc_html_e( 'Master switch. Turn this off to stop all WhatsApp notifications across every form instantly.', 'authyo-otp-for-contact-form-7' ); ?>
									</p>
								</div>
							</label>

							<!-- Admin WhatsApp number -->
							<div class="authyo-form-field" style="margin-top:20px;">
								<label for="wn_admin_phone" class="authyo-field-label">
									<span class="dashicons dashicons-smartphone"></span>
									<?php esc_html_e( 'Your WhatsApp Number', 'authyo-otp-for-contact-form-7' ); ?>
								</label>
								<input type="text"
									id="wn_admin_phone"
									name="authyo_cf7_settings[whatsapp_notify][admin_phone]"
									value="<?php echo esc_attr( $wn_phone ); ?>"
									class="regular-text"
									maxlength="<?php echo esc_attr( CF7_Authyo_WhatsApp_Notify::MAX_PHONE_CHARS ); ?>"
									placeholder="<?php esc_attr_e( '+91XXXXXXXXXX', 'authyo-otp-for-contact-form-7' ); ?>" />
								<p class="description" style="margin-top:6px;">
									<?php esc_html_e( 'Enter your WhatsApp number with country code (e.g. +91XXXXXXXXXX). Form submission details will be delivered to this number.', 'authyo-otp-for-contact-form-7' ); ?>
								</p>
							</div>

							<!-- Info note -->
							<div style="margin-top:18px;padding:12px;background:#f0f6fc;border-left:4px solid #72aee6;border-radius:4px;">
								<p style="margin:0;color:#50575e;font-size:13px;">
									<span class="dashicons dashicons-info" style="font-size:18px;width:18px;height:18px;vertical-align:text-bottom;margin-right:5px;"></span>
									<?php esc_html_e( 'Notifications are sent using the Client ID and Client Secret you added in the General tab. No additional credentials are required.', 'authyo-otp-for-contact-form-7' ); ?>
								</p>
							</div>

						</div>
					</div>

					<!-- Per-Form Enable/Disable -->
					<div class="authyo-settings-card" style="margin-top:20px;">
						<div class="authyo-card-header">
							<h3 class="authyo-card-title">
								<span class="dashicons dashicons-feedback"></span>
								<?php esc_html_e( 'Enable per Form', 'authyo-otp-for-contact-form-7' ); ?>
							</h3>
							<p class="authyo-card-subtitle">
								<?php esc_html_e( 'Choose which forms should trigger a WhatsApp notification on submission.', 'authyo-otp-for-contact-form-7' ); ?>
							</p>
						</div>
						<div class="authyo-card-body">

							<?php if ( ! empty( $all_wn_forms ) ) : ?>

								<table class="widefat striped">
									<thead>
										<tr>
											<th><?php esc_html_e( 'Form', 'authyo-otp-for-contact-form-7' ); ?></th>
											<th style="width:180px;text-align:center;"><?php esc_html_e( 'Send WhatsApp Notification', 'authyo-otp-for-contact-form-7' ); ?></th>
										</tr>
									</thead>
									<tbody>
										<?php foreach ( $all_wn_forms as $form_info ) :
											$fid       = (int) $form_info['id'];
											$f_enabled = ! empty( $wn_forms[ $fid ]['enabled'] );
											?>
											<tr>
												<td>
													<strong><?php echo esc_html( $form_info['title'] ); ?></strong>
													<small style="color:#888;"> (ID: <?php echo esc_html( $fid ); ?>)</small>
												</td>
												<td style="text-align:center;">
													<input type="checkbox"
														name="authyo_cf7_settings[whatsapp_notify][forms][<?php echo esc_attr( $fid ); ?>][enabled]"
														value="1"
														<?php checked( $f_enabled ); ?>>
												</td>
											</tr>
										<?php endforeach; ?>
									</tbody>
								</table>

							<?php else : ?>

								<div class="notice notice-info inline">
									<p><?php esc_html_e( 'No Contact Form 7 forms found. Create one under Contact → Contact Forms.', 'authyo-otp-for-contact-form-7' ); ?></p>
								</div>

							<?php endif; ?>

						</div>
					</div>

				</div><!-- /#whatsapp_notify -->

				<!-- Consent Tab -->
				<div id="consent" class="cf7-authyo-tab <?php echo $active_tab === 'consent' ? 'active' : ''; ?>">

					<?php
					$cn          = $s['consent'] ?? [];
					$cn_on       = ! empty( $cn['enabled'] );
					$cn_privacy  = $cn['privacy_url'] ?? '';
					$cn_terms    = $cn['terms_url'] ?? '';
					$cn_text     = $cn['consent_text'] ?? CF7_Authyo_Consent::DEFAULT_TEXT;
					$cn_forms    = $cn['forms'] ?? [];
					$all_cn_forms = $this->get_cf7_forms();
					?>

					<!-- Global Settings Card -->
					<div class="authyo-settings-card">
						<div class="authyo-card-header">
							<h3 class="authyo-card-title">
								<span class="dashicons dashicons-privacy"></span>
								<?php esc_html_e( 'Consent Settings', 'authyo-otp-for-contact-form-7' ); ?>
							</h3>
						</div>
						<div class="authyo-card-body">

							<p style="margin-top:0;color:#555;">
								<?php esc_html_e( 'Show a consent notice before the submit button on enabled forms. Visitors can optionally tick the checkbox to acknowledge your Privacy Policy and Terms of Use.', 'authyo-otp-for-contact-form-7' ); ?>
							</p>

							<!-- Global toggle -->
							<table class="form-table" role="presentation">
								<tr>
									<th scope="row">
										<?php esc_html_e( 'Enable Consent Checkbox', 'authyo-otp-for-contact-form-7' ); ?>
									</th>
									<td>
										<label>
											<input type="checkbox" name="authyo_cf7_settings[consent][enabled]" value="1" <?php checked( $cn_on ); ?>>
											<?php esc_html_e( 'Master switch. When enabled, the consent checkbox is injected before the submit button on forms you select below.', 'authyo-otp-for-contact-form-7' ); ?>
										</label>
									</td>
								</tr>
								<tr>
									<th scope="row">
										<label for="authyo_consent_privacy_url"><?php esc_html_e( 'Privacy Policy URL', 'authyo-otp-for-contact-form-7' ); ?></label>
									</th>
									<td>
										<input type="url" id="authyo_consent_privacy_url"
											name="authyo_cf7_settings[consent][privacy_url]"
											value="<?php echo esc_attr( $cn_privacy ); ?>"
											class="regular-text"
											placeholder="https://example.com/privacy-policy">
										<p class="description"><?php esc_html_e( 'Used for the {privacy_link} placeholder in the consent text below.', 'authyo-otp-for-contact-form-7' ); ?></p>
									</td>
								</tr>
								<tr>
									<th scope="row">
										<label for="authyo_consent_terms_url"><?php esc_html_e( 'Terms of Use URL', 'authyo-otp-for-contact-form-7' ); ?></label>
									</th>
									<td>
										<input type="url" id="authyo_consent_terms_url"
											name="authyo_cf7_settings[consent][terms_url]"
											value="<?php echo esc_attr( $cn_terms ); ?>"
											class="regular-text"
											placeholder="https://example.com/terms">
										<p class="description"><?php esc_html_e( 'Used for the {terms_link} placeholder in the consent text below.', 'authyo-otp-for-contact-form-7' ); ?></p>
									</td>
								</tr>
								<tr>
									<th scope="row">
										<label for="authyo_consent_text"><?php esc_html_e( 'Consent Text', 'authyo-otp-for-contact-form-7' ); ?></label>
									</th>
									<td>
										<textarea id="authyo_consent_text"
											name="authyo_cf7_settings[consent][consent_text]"
											rows="3"
											class="large-text"><?php echo esc_textarea( $cn_text ); ?></textarea>
										<p class="description">
											<?php esc_html_e( 'Use {terms_link} and {privacy_link} as placeholders — they will be replaced with clickable links to the URLs above.', 'authyo-otp-for-contact-form-7' ); ?>
											<br>
											<?php esc_html_e( 'Default: By submitting this form, I agree to the {terms_link} and {privacy_link}.', 'authyo-otp-for-contact-form-7' ); ?>
										</p>
									</td>
								</tr>
							</table>

						</div>
					</div>

					<!-- Per-Form Settings Card -->
					<div class="authyo-settings-card">
						<div class="authyo-card-header">
							<h3 class="authyo-card-title">
								<span class="dashicons dashicons-feedback"></span>
								<?php esc_html_e( 'Per-Form Consent', 'authyo-otp-for-contact-form-7' ); ?>
							</h3>
						</div>
						<div class="authyo-card-body">

							<p style="margin-top:0;color:#555;">
								<?php esc_html_e( 'Choose which forms should display the consent checkbox.', 'authyo-otp-for-contact-form-7' ); ?>
							</p>

							<?php if ( empty( $all_cn_forms ) ) : ?>
								<p><?php esc_html_e( 'No Contact Form 7 forms found.', 'authyo-otp-for-contact-form-7' ); ?></p>
							<?php else : ?>
								<table class="widefat striped" style="max-width:600px;">
									<thead>
										<tr>
											<th><?php esc_html_e( 'Form', 'authyo-otp-for-contact-form-7' ); ?></th>
											<th style="width:180px;text-align:center;"><?php esc_html_e( 'Show Consent Checkbox', 'authyo-otp-for-contact-form-7' ); ?></th>
										</tr>
									</thead>
									<tbody>
										<?php foreach ( $all_cn_forms as $form_info ) :
											$fid         = (int) $form_info['id'];
											$form_enabled = ! empty( $cn_forms[ $fid ]['enabled'] );
											?>
											<tr>
												<td><?php echo esc_html( $form_info['title'] ); ?></td>
												<td style="text-align:center;">
													<input type="checkbox"
														name="authyo_cf7_settings[consent][forms][<?php echo esc_attr( $fid ); ?>][enabled]"
														value="1"
														<?php checked( $form_enabled ); ?>>
												</td>
											</tr>
										<?php endforeach; ?>
									</tbody>
								</table>
							<?php endif; ?>

						</div>
					</div>

				</div><!-- /#consent -->

				<!-- Single Submit Button for all tabs -->
				<div id="authyo-cf7-submit-wrap" style="margin-top: 20px; padding: 10px; border-top: 1px solid #ddd; background: #fff;">
					<?php submit_button(); ?>
				</div>
			</form>

			<!-- Support tab is rendered OUTSIDE the settings <form> to avoid
			     nested-form issues (HTML spec forbids nested forms, and browsers
			     silently discard the inner <form> tag, breaking JS submit handlers). -->
			<div id="support" class="cf7-authyo-tab <?php echo $active_tab === 'support' ? 'active' : ''; ?>">
				<?php
				if (class_exists('CF7_Authyo_Support')) {
					CF7_Authyo_Support::render_tab();
				}
				?>
			</div>
		</div>
		<?php
	}

	public function register_rest()
	{
		register_rest_route('authyo-cf7/v1', '/admin-test/send', [
			'methods' => 'POST',
			'callback' => [$this, 'rest_admin_test_send'],
			'permission_callback' => function () {
				return current_user_can('manage_options');
			},
		]);
		register_rest_route('authyo-cf7/v1', '/admin-test/verify', [
			'methods' => 'POST',
			'callback' => [$this, 'rest_admin_test_verify'],
			'permission_callback' => function () {
				return current_user_can('manage_options');
			},
		]);
		register_rest_route('authyo-cf7/v1', '/admin-test/diagnostics', [
			'methods' => 'GET',
			'callback' => [$this, 'rest_admin_diagnostics'],
			'permission_callback' => function () {
				return current_user_can('manage_options');
			},
		]);
		register_rest_route('authyo-cf7/v1', '/admin/refresh-countries', [
			'methods' => 'POST',
			'callback' => [$this, 'rest_refresh_countries'],
			'permission_callback' => function () {
				return current_user_can('manage_options');
			},
		]);
		register_rest_route('authyo-cf7/v1', '/admin/country-cache-info', [
			'methods' => 'GET',
			'callback' => [$this, 'rest_country_cache_info'],
			'permission_callback' => function () {
				return current_user_can('manage_options');
			},
		]);

		register_rest_route('authyo-cf7/v1', '/admin/leads-bulk-delete', [
			'methods' => 'POST',
			'callback' => [$this, 'rest_leads_bulk_delete'],
			'permission_callback' => function () {
				return current_user_can('manage_options');
			},
		]);

		register_rest_route('authyo-cf7/v1', '/admin/leads-export', [
			'methods' => 'GET',
			'callback' => [$this, 'rest_leads_export'],
			'permission_callback' => function () {
				return current_user_can('manage_options');
			},
		]);
	}

	public function rest_admin_test_send(WP_REST_Request $req)
	{
		// Don't use check_ajax_referer for REST API - permission_callback handles auth
		// check_ajax_referer( 'wp_rest', '_wpnonce' );
		$email = sanitize_email($req->get_param('email'));
		if (!is_email($email))
			return new WP_Error('invalid_email', __('Invalid email', 'authyo-otp-for-contact-form-7'), ['status' => 400]);

		$settings = function_exists('authyo_cf7_get_settings')
			? authyo_cf7_get_settings()
			: (function_exists('cf7_authyo_get_settings') ? cf7_authyo_get_settings() : []);

		$api = new CF7_Authyo_API();
		$resp = $api->send_otp($email, 'email', (int) $settings['defaults']['otp_length'], (int) $settings['defaults']['expiry_minutes'] * 60);

		if (is_wp_error($resp)) {
			return new WP_REST_Response([
				'success' => false,
				'error' => [
					'code' => $resp->get_error_code(),
					'message' => $resp->get_error_message(),
				],
			], $resp->get_error_data()['status'] ?? 500);
		}

		$token = cf7_authyo_session_token('admin');
		cf7_authyo_set_mask($token, 'admin', $resp['maskId'], (int) $settings['defaults']['expiry_minutes'] * 60 + 120);

		return [
			'success' => true,
			'token' => $token,
			'cooldown' => (int) $settings['defaults']['resend_cooldown'],
		];
	}

	public function rest_admin_test_verify(WP_REST_Request $req)
	{
		// Don't use check_ajax_referer for REST API - permission_callback handles auth
		// check_ajax_referer( 'wp_rest', '_wpnonce' );
		$token = sanitize_text_field($req->get_param('token'));
		$otp = sanitize_text_field($req->get_param('otp'));

		$mask = cf7_authyo_get_mask($token, 'admin');
		if (!$mask)
			return new WP_Error('no_mask', __('Session expired. Send OTP again.', 'authyo-otp-for-contact-form-7'), ['status' => 400]);

		$api = new CF7_Authyo_API();
		$resp = $api->verify_otp($mask, $otp);

		if (is_wp_error($resp)) {
			return new WP_REST_Response([
				'success' => false,
				'error' => [
					'code' => $resp->get_error_code(),
					'message' => $resp->get_error_message(),
				],
			], $resp->get_error_data()['status'] ?? 500);
		}

		cf7_authyo_clear_mask($token, 'admin');
		return ['success' => true];
	}

	public function rest_admin_diagnostics(WP_REST_Request $req)
	{
		// Don't use check_ajax_referer for REST API - permission_callback handles auth
		// check_ajax_referer( 'wp_rest', '_wpnonce' );

		$diag = [
			'wp' => [
				'WP_HTTP_BLOCK_EXTERNAL' => defined('WP_HTTP_BLOCK_EXTERNAL') ? WP_HTTP_BLOCK_EXTERNAL : null,
				'WP_ACCESSIBLE_HOSTS' => defined('WP_ACCESSIBLE_HOSTS') ? WP_ACCESSIBLE_HOSTS : null,
			],
			'transports' => [
				'curl' => function_exists('curl_version'),
				'openssl' => function_exists('openssl_encrypt'),
				'fsock' => function_exists('fsockopen'),
			],
			'dns' => [],
			'http' => [],
		];

		$host = 'app.authyo.io';
		$diag['dns']['gethostbyname'] = @gethostbyname($host);

		$ping = wp_remote_get('https://app.authyo.io/', ['timeout' => 10]);
		$diag['http']['ping'] = is_wp_error($ping) ? ['error' => $ping->get_error_message()] : [
			'status' => wp_remote_retrieve_response_code($ping),
		];

		$settings = function_exists('authyo_cf7_get_settings')
			? authyo_cf7_get_settings()
			: (function_exists('cf7_authyo_get_settings') ? cf7_authyo_get_settings() : []);

		$api = new CF7_Authyo_API();
		$test_email = sanitize_email($req->get_param('email')) ?: 'noreply@example.com';
		$send = $api->send_otp($test_email, 'email', (int) ($settings['defaults']['otp_length'] ?? 6), (int) ($settings['defaults']['expiry_minutes'] ?? 5) * 60);
		if (is_wp_error($send)) {
			$diag['http']['sendotp'] = [
				'success' => false,
				'error' => [
					'code' => $send->get_error_code(),
					'message' => $send->get_error_message(),
				],
			];
		} else {
			$diag['http']['sendotp'] = [
				'success' => true,
			];
		}
		return $diag;
	}

	public function rest_refresh_countries(WP_REST_Request $req)
	{
		// Don't use check_ajax_referer for REST API - permission_callback handles auth
		// check_ajax_referer( 'wp_rest', '_wpnonce' );

		// Clear cache
		authyo_cf7_clear_country_cache();

		// Try to fetch fresh data - get the actual API response to see errors
		$api = new CF7_Authyo_API();
		$resp = $api->get_country_list();

		// Check if API call returned an error
		if (is_wp_error($resp)) {
			$error_data = $resp->get_error_data();
			$error_message = $resp->get_error_message();

			// Provide detailed error information
			return new WP_Error(
				'api_error',
				sprintf(
					/* translators: %s: error message */
					__('API Error: %s', 'authyo-otp-for-contact-form-7'),
					$error_message
				),
				[
					'status' => 500,
					'message' => __('Please check your API credentials in the API Settings tab. Make sure Client ID, Client Secret, and App ID are correct.', 'authyo-otp-for-contact-form-7')
				]
			);
		}

		// Now use the helper function to cache it
		$countries = authyo_cf7_get_country_list();

		if (empty($countries)) {
			return new WP_Error(
				'fetch_failed',
				__('Country list is empty after fetch.', 'authyo-otp-for-contact-form-7'),
				[
					'status' => 500,
					'message' => __('The API responded but returned no countries. Please contact Authyo support.', 'authyo-otp-for-contact-form-7')
				]
			);
		}

		return [
			'success' => true,
			'count' => count($countries),
			'message' => sprintf(
				/* translators: %d: number of countries */
				__('Country list refreshed successfully. %d countries loaded.', 'authyo-otp-for-contact-form-7'),
				count($countries)
			),
		];
	}

	public function rest_country_cache_info(WP_REST_Request $req)
	{
		// Don't use check_ajax_referer for REST API - permission_callback handles auth
		// check_ajax_referer( 'wp_rest', '_wpnonce' );

		$countries = get_transient('authyo_cf7_country_list');
		$cache_time = authyo_cf7_get_country_cache_time();
		$is_cached = is_array($countries) && !empty($countries);

		return [
			'is_cached' => $is_cached,
			'count' => $is_cached ? count($countries) : 0,
			'cache_time' => $cache_time,
			'cache_age' => $cache_time ? human_time_diff($cache_time, current_time('timestamp')) : null,
		];
	}

	public function rest_leads_bulk_delete(WP_REST_Request $req)
	{
		$ids = $req->get_param('ids');

		if (empty($ids) || !is_array($ids)) {
			return new WP_Error('invalid_ids', __('No leads selected.', 'authyo-otp-for-contact-form-7'), ['status' => 400]);
		}

		$leads_manager = new CF7_Authyo_Leads_Manager();
		$deleted = $leads_manager->delete_leads_bulk($ids);

		return new WP_REST_Response([
			'success' => true,
			'deleted' => $deleted,
			'message' => sprintf(
				/* translators: %d: number of deleted leads */
				__('%d lead(s) deleted successfully.', 'authyo-otp-for-contact-form-7'),
				$deleted
			),
		], 200);
	}

	public function rest_leads_export(WP_REST_Request $req)
	{
		$args = [
			'status'    => sanitize_text_field($req->get_param('status') ?? ''),
			'form_id'   => (int) ($req->get_param('form_id') ?? 0),
			'date_from' => sanitize_text_field($req->get_param('date_from') ?? ''),
			'date_to'   => sanitize_text_field($req->get_param('date_to') ?? ''),
		];

		$leads_manager = new CF7_Authyo_Leads_Manager();
		$leads = $leads_manager->get_leads_for_export($args);

		// Collect all unique field keys from lead_data
		$all_keys = [];
		$parsed_leads = [];
		foreach ($leads as $lead) {
			$data = json_decode($lead->lead_data, true);
			if (is_array($data)) {
				foreach (array_keys($data) as $key) {
					if (!in_array($key, $all_keys, true)) {
						$all_keys[] = $key;
					}
				}
			}
			$parsed_leads[] = [
				'lead'  => $lead,
				'data'  => is_array($data) ? $data : [],
			];
		}

		// Build CSV rows
		$header = array_merge(['ID', 'Date', 'Form Title'], $all_keys, ['Verification Status', 'Verification Channel']);
		$rows = [$header];

		foreach ($parsed_leads as $item) {
			$row = [
				$item['lead']->id,
				$item['lead']->created_at,
				$item['lead']->form_title,
			];
			foreach ($all_keys as $key) {
				$val = $item['data'][$key] ?? '';
				$row[] = is_array($val) ? implode(', ', $val) : $val;
			}
			$row[] = $item['lead']->verification_status;
			$row[] = $item['lead']->verification_channel;
			$rows[] = $row;
		}

		return new WP_REST_Response([
			'success' => true,
			'rows'    => $rows,
			'count'   => count($leads),
		], 200);
	}

	public function preserve_tab_on_redirect($location, $status)
	{
		// Only modify redirects for our settings page
		if (strpos($location, 'page=authyo-cf7') !== false || strpos($location, 'settings-updated=true') !== false) {
			// Check if we have a tab in POST data and verify settings nonce before using it
			if (isset($_POST['authyo_active_tab'], $_POST['_wpnonce'])) {
				$nonce = sanitize_text_field(wp_unslash($_POST['_wpnonce']));
				if (wp_verify_nonce($nonce, 'authyo_cf7_group-options')) {
					$tab = sanitize_text_field(wp_unslash($_POST['authyo_active_tab']));
					$allowed_tabs = ['general', 'methods', 'forms', 'google_sheets', 'gs_howto', 'howto', 'leads', 'whatsapp_notify', 'consent', 'support'];
					if (in_array($tab, $allowed_tabs, true)) {
						// Add tab parameter to redirect URL
						$separator = strpos($location, '?') !== false ? '&' : '?';
						$location = $location . $separator . 'tab=' . urlencode($tab);
					}
				}
			}
		}
		return $location;
	}

	public function handle_admin_actions()
	{
		if (!current_user_can('manage_options')) {
			return;
		}

		if (isset($_GET['action']) && $_GET['action'] === 'delete_lead' && isset($_GET['lead_id'])) {
			$lead_id = (int) $_GET['lead_id'];
			if (isset($_GET['_wpnonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'delete_lead_' . $lead_id)) {
				$leads_manager = new CF7_Authyo_Leads_Manager();
				$leads_manager->delete_lead($lead_id);

				// Redirect back to leads tab with success message
				wp_safe_redirect(add_query_arg(['page' => 'authyo-cf7', 'tab' => 'leads', 'message' => 'deleted'], admin_url('admin.php')));
				exit;
			}
		}
	}

	/**
	 * Add Settings link to plugin action links
	 *
	 * @param array $links Existing plugin action links
	 * @return array Modified plugin action links
	 */
	public function add_action_links($links)
	{
		$settings_link = sprintf(
			'<a href="%s">%s</a>',
			esc_url(admin_url('admin.php?page=authyo-cf7')),
			esc_html__('Settings', 'authyo-otp-for-contact-form-7')
		);

		// Add Settings link at the beginning of the array (before Deactivate)
		array_unshift($links, $settings_link);

		return $links;
	}

}