<?php
/**
 * Setup page (connect, channel selection, optional WooCommerce link).
 *
 * @package AgenizedChatWidget
 */

namespace AgenizedChatWidget\AdminPages;

use AgenizedChatWidget\AgenizedApi;
use AgenizedChatWidget\Defaults;
use AgenizedChatWidget\OAuth;
use AgenizedChatWidget\Options;

if (!defined('ABSPATH')) {
	exit;
}

final class SetupPage {
	public static function register_settings(): void {
		register_setting('agenized_chat_widget', Options::OPT_OAUTH_CLIENT_ID, [
			'type' => 'string',
			'sanitize_callback' => 'sanitize_text_field',
			'default' => Defaults::oauth_client_id(),
		]);
		register_setting('agenized_chat_widget', Options::OPT_ENABLE_CONTEXT_EVENTS, [
			'type' => 'boolean',
			'sanitize_callback' => 'rest_sanitize_boolean',
			'default' => true,
		]);
		register_setting('agenized_chat_widget', Options::OPT_ENABLE_ORDER_WEBHOOKS, [
			'type' => 'boolean',
			'sanitize_callback' => 'rest_sanitize_boolean',
			'default' => true,
		]);
	}

	public static function render(): void {
		if (!current_user_can('manage_options')) {
			return;
		}

		$notice = null;

		// Handle OAuth callback if present.
		$oauth_result = OAuth::handle_callback_if_present();
		if (is_array($oauth_result)) {
			$notice = [
				'type' => $oauth_result['ok'] ? 'success' : 'error',
				'text' => (string) ($oauth_result['message'] ?? ''),
			];
			// Prevent stale OAuth query params from triggering callback handling again on refresh.
			$oauth_params = ['code', 'state', 'error', 'error_description', 'error_uri'];
			$has_oauth_params = false;
			foreach ($oauth_params as $param) {
				if (isset($_GET[$param])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					$has_oauth_params = true;
					break;
				}
			}
			if ($has_oauth_params) {
				$redirect_url = remove_query_arg($oauth_params);
				$redirect_url = add_query_arg(
					[
						'agenized_notice' => $oauth_result['ok'] ? 'connected' : 'oauth_error',
					],
					$redirect_url
				);
				wp_safe_redirect($redirect_url);
				exit;
			}
		}
		// Show OAuth outcome after redirect cleanup.
		if (!is_array($oauth_result) && isset($_GET['agenized_notice'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$notice_key = sanitize_text_field(wp_unslash($_GET['agenized_notice'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ($notice_key === 'connected') {
				$notice = ['type' => 'success', 'text' => __('Connected to Agenized', 'agenized-for-woocommerce')];
			} elseif ($notice_key === 'oauth_error') {
				$notice = ['type' => 'error', 'text' => __('Authentication failed. Please try connecting again.', 'agenized-for-woocommerce')];
			}
		}

		if (isset($_POST['agenized_setup_action'])) {
			check_admin_referer('agenized_setup_actions');
			$action = sanitize_text_field(wp_unslash($_POST['agenized_setup_action']));

			if ($action === 'disconnect') {
				OAuth::disconnect();
				$notice = ['type' => 'success', 'text' => __('Disconnected.', 'agenized-for-woocommerce')];
			}

			if ($action === 'save_channel') {
				$channel_id = isset($_POST['channel_id']) ? sanitize_text_field(wp_unslash($_POST['channel_id'])) : '';
				if ($channel_id === '') {
					Options::delete(Options::OPT_CHANNEL_ID);
					Options::delete(Options::OPT_CHANNEL_PUBLIC_KEY);
					Options::update_bool(Options::OPT_ENABLE_WIDGET, false);
					$notice = ['type' => 'success', 'text' => __('Channel selection cleared. Widget disabled.', 'agenized-for-woocommerce')];
				} else {
					$ch = AgenizedApi::get_channel($channel_id);
					if (!$ch['ok']) {
						$notice = ['type' => 'error', 'text' => __('Failed to load selected channel.', 'agenized-for-woocommerce')];
					} else {
						$channel = $ch['channel'] ?? [];
						$public_key = is_array($channel) && isset($channel['public_key']) ? (string) $channel['public_key'] : '';
						if ($public_key === '') {
							$notice = ['type' => 'error', 'text' => __('Selected channel has no public key.', 'agenized-for-woocommerce')];
						} else {
							Options::update_string(Options::OPT_CHANNEL_ID, $channel_id);
							Options::update_string(Options::OPT_CHANNEL_PUBLIC_KEY, $public_key);
							$notice = ['type' => 'success', 'text' => __('Channel saved. The widget is active.', 'agenized-for-woocommerce')];
						}
					}
				}
			}

			if ($action === 'toggle_widget') {
				$currently_enabled = Options::get_bool(Options::OPT_ENABLE_WIDGET, true);
				$next_enabled = !$currently_enabled;
				$public_key = Options::get_string(Options::OPT_CHANNEL_PUBLIC_KEY, '');
				if ($next_enabled && $public_key === '') {
					$notice = ['type' => 'error', 'text' => __('Select and save a channel before enabling the widget.', 'agenized-for-woocommerce')];
				} else {
					Options::update_bool(Options::OPT_ENABLE_WIDGET, $next_enabled);
					$notice = [
						'type' => 'success',
						'text' => $next_enabled ? __('Widget enabled on your site.', 'agenized-for-woocommerce') : __('Widget disabled on your site.', 'agenized-for-woocommerce'),
					];
				}
			}

			if ($action === 'connect_woocommerce') {
				$result = self::connect_woocommerce_provider();
				$notice = [
					'type' => $result['ok'] ? 'success' : 'error',
					'text' => (string) ($result['message'] ?? ''),
				];
			}
		}

		$is_connected = OAuth::is_connected();
		$connect_url = OAuth::begin_auth_url();
		$signup_url = Defaults::signup_url();
		$dashboard_url = Defaults::merchant_portal_base_url();
		$store_url = rtrim(home_url(), '/');
		$dev_mode_enabled = Defaults::is_dev_mode();
		$oauth_client_id_value = Options::get_string(Options::OPT_OAUTH_CLIENT_ID, '');
		if ($oauth_client_id_value === '') {
			$oauth_client_id_value = Defaults::oauth_client_id();
		}

		$connected_email = '';
		$connected_merchant = '';
		$connected_account = '';
		if ($is_connected) {
			$me_res = AgenizedApi::get_me_context();
			if (!empty($me_res['ok']) && isset($me_res['me']) && is_array($me_res['me'])) {
				$me = $me_res['me'];
				$merchant = isset($me['merchant']) && is_array($me['merchant']) ? $me['merchant'] : [];
				$active_account = isset($me['active_account']) && is_array($me['active_account']) ? $me['active_account'] : [];
				$connected_merchant = isset($merchant['name']) ? (string) $merchant['name'] : '';
				$connected_account = isset($active_account['name']) ? (string) $active_account['name'] : '';
			}
		}

		$channels_res = $is_connected ? AgenizedApi::list_chat_widget_channels() : ['ok' => false, 'channels' => [], 'message' => ''];
		$channels = ($is_connected && !empty($channels_res['ok'])) ? (array) ($channels_res['channels'] ?? []) : [];

		$selected_channel_id = Options::get_string(Options::OPT_CHANNEL_ID, '');
		$selected_channel_name = '';
		$widget_enabled = Options::get_bool(Options::OPT_ENABLE_WIDGET, true);
		$has_widget_channel = Options::get_string(Options::OPT_CHANNEL_PUBLIC_KEY, '') !== '';
		$widget_effective_enabled = $widget_enabled && $has_widget_channel;
		foreach ($channels as $channel) {
			if (!is_array($channel)) {
				continue;
			}
			$id = isset($channel['id']) ? (string) $channel['id'] : '';
			if ($id === $selected_channel_id) {
				$selected_channel_name = isset($channel['name']) ? (string) $channel['name'] : $id;
				break;
			}
		}

		$has_woocommerce = class_exists('WooCommerce');
		$wc_connected = false;
		$wc_linked_to_site = false;
		$wc_has_any_connection = false;
		$wc_connection_id = Options::get_string(Options::OPT_WC_ACTION_CONNECTION_ID, '');
		if ($is_connected) {
			$providers_res = AgenizedApi::list_action_providers();
			if (!empty($providers_res['ok']) && isset($providers_res['providers']) && is_array($providers_res['providers'])) {
				foreach ($providers_res['providers'] as $provider) {
					if (!is_array($provider)) {
						continue;
					}
					$key = isset($provider['provider']) ? (string) $provider['provider'] : '';
					if ($key !== 'woocommerce') {
						continue;
					}
					$count = isset($provider['connection_count']) ? (int) $provider['connection_count'] : 0;
					if ($count > 0) {
						$wc_has_any_connection = true;
					}
					break;
				}
			}

			$list = AgenizedApi::list_provider_connections('woocommerce');
			if (!empty($list['ok']) && isset($list['connections']) && is_array($list['connections'])) {
				foreach ($list['connections'] as $conn) {
					if (!is_array($conn)) {
						continue;
					}
					$id = isset($conn['id']) ? (string) $conn['id'] : '';
					$config = isset($conn['config']) && is_array($conn['config']) ? $conn['config'] : [];
					$base = isset($config['base_url']) ? rtrim((string) $config['base_url'], '/') : '';

					if ($id !== '') {
						$wc_has_any_connection = true;
					}
					if ($id !== '' && $wc_connection_id !== '' && $id === $wc_connection_id) {
						$wc_connected = true;
					}
					if ($base !== '' && $base === $store_url) {
						$wc_linked_to_site = true;
						$wc_connected = true;
						if ($wc_connection_id === '' && $id !== '') {
							Options::update_string(Options::OPT_WC_ACTION_CONNECTION_ID, $id);
							$wc_connection_id = $id;
						}
					}
				}
			}

			if (!$wc_connected && $wc_connection_id !== '') {
				Options::delete(Options::OPT_WC_ACTION_CONNECTION_ID);
				Options::delete(Options::OPT_WC_KEY_ID);
			}
		}
		$wc_status_connected = $wc_connected || $wc_has_any_connection;

		?>
		<div class="wrap">
			<h1><?php esc_html_e('Setup', 'agenized-for-woocommerce'); ?></h1>
			<p><?php esc_html_e('Agenized helps your store answer customer questions and automate conversations with AI agents. From the first visit to post-purchase support, Agenized uses live customer behavior events to deliver timely guidance, answer questions, and help shoppers convert - like a real sales assistant in a physical store, available 24/7.', 'agenized-for-woocommerce'); ?></p>

			<?php if ($notice): ?>
				<div class="notice notice-<?php echo esc_attr($notice['type']); ?> is-dismissible">
					<p><?php echo esc_html($notice['text']); ?></p>
				</div>
			<?php endif; ?>

			<hr style="margin: 28px 0;" />

			<h2><?php esc_html_e('1) Connect Account', 'agenized-for-woocommerce'); ?></h2>
			<p class="description"><?php esc_html_e('Connect your Agenized account by signing in to your account. This will create a stable OAuth connection and continue setup.', 'agenized-for-woocommerce'); ?></p>
			<?php if ($is_connected): ?>
				<p><strong><?php esc_html_e('Status:', 'agenized-for-woocommerce'); ?></strong> <span style="color:#00a32a;"><?php esc_html_e('Connected', 'agenized-for-woocommerce'); ?></span></p>
				<?php if ($connected_account !== ''): ?>
					<p style="color:#3c434a;">
						<strong><?php esc_html_e('Account:', 'agenized-for-woocommerce'); ?></strong> <?php echo esc_html($connected_account); ?>
					</p>
				<?php endif; ?>
				<form method="post" style="margin-top: 0;">
					<?php wp_nonce_field('agenized_setup_actions'); ?>
					<input type="hidden" name="agenized_setup_action" value="disconnect" />
					<?php submit_button(__('Disconnect', 'agenized-for-woocommerce'), 'secondary', 'submit', false); ?>
				</form>
			<?php else: ?>
				<p><strong><?php esc_html_e('Status:', 'agenized-for-woocommerce'); ?></strong> <span style="color:#d63638;"><?php esc_html_e('Not connected', 'agenized-for-woocommerce'); ?></span></p>
				<?php if ($connect_url === ''): ?>
					<p><?php esc_html_e('Missing OAuth client ID. Configure it in the Developer section below.', 'agenized-for-woocommerce'); ?></p>
				<?php else: ?>
					<p><a class="button button-primary" href="<?php echo esc_url($connect_url); ?>"><?php esc_html_e('Connect Agenized', 'agenized-for-woocommerce'); ?></a></p>
						<p class="description"><?php esc_html_e('If you are not redirected directly back to WordPress, click the button again to connect.', 'agenized-for-woocommerce'); ?></p>
				<?php endif; ?>
				<p class="description">
					<?php esc_html_e("Don't have an account?", 'agenized-for-woocommerce'); ?>
					<a href="<?php echo esc_url($signup_url); ?>" target="_blank" rel="noreferrer noopener"><?php esc_html_e('Create one here', 'agenized-for-woocommerce'); ?></a>.
				</p>
			<?php endif; ?>

			<hr style="margin: 28px 0;" />

			<h2><?php esc_html_e('2) Choose Chat Widget', 'agenized-for-woocommerce'); ?></h2>
			<p class="description">
				<?php esc_html_e('Choose the chat widget you created in your Agenized account to make it visible on your website, so visitors can start conversations and your AI agent can respond in real time. If you have not created a chat widget yet, you can do it', 'agenized-for-woocommerce'); ?>
				<a href="<?php echo esc_url(rtrim($dashboard_url, '/') . '/settings/channels'); ?>" target="_blank" rel="noreferrer noopener"><?php esc_html_e('here', 'agenized-for-woocommerce'); ?></a>.
			</p>
			<p>
				<strong><?php esc_html_e('Status:', 'agenized-for-woocommerce'); ?></strong>
				<?php if ($widget_effective_enabled): ?>
					<span style="color:#00a32a;"><?php esc_html_e('Enabled', 'agenized-for-woocommerce'); ?></span>
				<?php else: ?>
					<span style="color:#d63638;"><?php esc_html_e('Disabled', 'agenized-for-woocommerce'); ?></span>
				<?php endif; ?>
			</p>
			<p>
				<strong><?php esc_html_e('Widget:', 'agenized-for-woocommerce'); ?></strong>
				<?php echo esc_html($selected_channel_name !== '' ? $selected_channel_name : __('No channel selected', 'agenized-for-woocommerce')); ?>
			</p>
			<div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap; margin-bottom:10px;">
				<form method="post" style="margin:0; display:flex; align-items:center; gap:8px;">
					<?php wp_nonce_field('agenized_setup_actions'); ?>
					<input type="hidden" name="agenized_setup_action" value="save_channel" />
					<select name="channel_id" <?php disabled(!$is_connected || empty($channels_res['ok']) || count($channels) === 0); ?>>
						<option value=""><?php esc_html_e('- Select -', 'agenized-for-woocommerce'); ?></option>
						<?php foreach ($channels as $channel): ?>
							<?php
							$id = is_array($channel) && isset($channel['id']) ? (string) $channel['id'] : '';
							$name = is_array($channel) && isset($channel['name']) ? (string) $channel['name'] : $id;
							?>
							<option value="<?php echo esc_attr($id); ?>" <?php selected($selected_channel_id, $id); ?>>
								<?php echo esc_html($name); ?>
							</option>
						<?php endforeach; ?>
					</select>
					<?php submit_button(__('Save channel', 'agenized-for-woocommerce'), 'primary', 'submit', false, (!$is_connected || empty($channels_res['ok']) || count($channels) === 0) ? ['disabled' => 'disabled'] : []); ?>
				</form>
				<form method="post" style="margin:0;">
					<?php wp_nonce_field('agenized_setup_actions'); ?>
					<input type="hidden" name="agenized_setup_action" value="toggle_widget" />
					<?php submit_button($widget_effective_enabled ? __('Disable widget', 'agenized-for-woocommerce') : __('Enable widget', 'agenized-for-woocommerce'), 'secondary', 'submit', false, (!$is_connected || !$has_widget_channel) ? ['disabled' => 'disabled'] : []); ?>
				</form>
			</div>
			<?php if (!$is_connected): ?>
				<p class="description"><?php esc_html_e('Connect your account first to enable these controls.', 'agenized-for-woocommerce'); ?></p>
			<?php elseif (empty($channels_res['ok'])): ?>
				<p class="description">
					<?php esc_html_e('Unable to load channels right now. Please try again.', 'agenized-for-woocommerce'); ?>
					<?php if (!empty($channels_res['message'])): ?>
						<?php echo esc_html(' ' . (string) $channels_res['message']); ?>
					<?php endif; ?>
				</p>
			<?php elseif (count($channels) === 0): ?>
				<p class="description"><?php esc_html_e('No chat widgets found. Create one in Agenized dashboard, then refresh.', 'agenized-for-woocommerce'); ?></p>
			<?php elseif (!$has_widget_channel): ?>
				<p class="description"><?php esc_html_e('Select and save a chat widget first to enable it on your site.', 'agenized-for-woocommerce'); ?></p>
			<?php endif; ?>

			<hr style="margin: 28px 0;" />

			<h2><?php esc_html_e('3) WooCommerce (recommended)', 'agenized-for-woocommerce'); ?></h2>
			<p class="description">
				<?php esc_html_e('Connect WooCommerce as an action provider in your Agenized account. Once WooCommerce is connected, it appears under Settings -> Actions in Agenized.', 'agenized-for-woocommerce'); ?>
				<a href="<?php echo esc_url(rtrim($dashboard_url, '/') . '/settings/actions'); ?>" target="_blank" rel="noreferrer noopener"><?php esc_html_e('Open Settings -> Actions', 'agenized-for-woocommerce'); ?></a>.
			</p>
			<p class="description">
				<a href="<?php echo esc_url(rtrim($dashboard_url, '/') . '/agents'); ?>" target="_blank" rel="noreferrer noopener"><?php esc_html_e('Next, enable WooCommerce for your agent and choose which actions the agent can use.', 'agenized-for-woocommerce'); ?></a>
				<?php esc_html_e('For example, allow the agent to use Resend Order Confirmation.', 'agenized-for-woocommerce'); ?>
			</p>
			<p>
				<strong><?php esc_html_e('Status:', 'agenized-for-woocommerce'); ?></strong>
				<?php if ($wc_status_connected): ?>
					<span style="color:#00a32a;"><?php esc_html_e('Connected', 'agenized-for-woocommerce'); ?></span>
					<?php if ($wc_linked_to_site): ?>
						<span class="description"><?php esc_html_e('(linked to this site)', 'agenized-for-woocommerce'); ?></span>
					<?php endif; ?>
				<?php else: ?>
					<span style="color:#dba617;"><?php esc_html_e('Not connected', 'agenized-for-woocommerce'); ?></span>
				<?php endif; ?>
			</p>
			<form method="post" style="margin-top: 8px;">
				<?php wp_nonce_field('agenized_setup_actions'); ?>
				<input type="hidden" name="agenized_setup_action" value="connect_woocommerce" />
				<?php submit_button($wc_connected ? __('Link/Recheck this site', 'agenized-for-woocommerce') : __('Connect WooCommerce', 'agenized-for-woocommerce'), 'secondary', 'submit', false, (!$is_connected || !$has_woocommerce) ? ['disabled' => 'disabled'] : []); ?>
			</form>
			<?php if (!$is_connected): ?>
				<p class="description"><?php esc_html_e('Connect your account first to enable this control.', 'agenized-for-woocommerce'); ?></p>
			<?php elseif (!$has_woocommerce): ?>
				<p class="description"><?php esc_html_e('WooCommerce plugin is not active on this site.', 'agenized-for-woocommerce'); ?></p>
			<?php endif; ?>

			<hr style="margin: 28px 0;" />

			<h2><?php esc_html_e('4) Data Sharing (recommended)', 'agenized-for-woocommerce'); ?></h2>
			<p class="description"><?php esc_html_e('Configure what store events and order data Agenized can use to power automations.', 'agenized-for-woocommerce'); ?></p>
			<form method="post" action="options.php">
				<?php settings_fields('agenized_chat_widget'); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e('Events', 'agenized-for-woocommerce'); ?></th>
						<td>
							<label for="<?php echo esc_attr(Options::OPT_ENABLE_CONTEXT_EVENTS); ?>">
								<input name="<?php echo esc_attr(Options::OPT_ENABLE_CONTEXT_EVENTS); ?>" id="<?php echo esc_attr(Options::OPT_ENABLE_CONTEXT_EVENTS); ?>" type="checkbox" value="1"
									<?php checked(Options::get_bool(Options::OPT_ENABLE_CONTEXT_EVENTS, true)); ?> />
								<?php esc_html_e('Enable events', 'agenized-for-woocommerce'); ?>
							</label>
							<p class="description"><?php esc_html_e('Proactive messaging relies on these events. If disabled, proactive messaging will not work.', 'agenized-for-woocommerce'); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e('Order webhooks', 'agenized-for-woocommerce'); ?></th>
						<td>
							<label for="<?php echo esc_attr(Options::OPT_ENABLE_ORDER_WEBHOOKS); ?>">
								<input name="<?php echo esc_attr(Options::OPT_ENABLE_ORDER_WEBHOOKS); ?>" id="<?php echo esc_attr(Options::OPT_ENABLE_ORDER_WEBHOOKS); ?>" type="checkbox" value="1"
									<?php checked(Options::get_bool(Options::OPT_ENABLE_ORDER_WEBHOOKS, true)); ?> />
								<?php esc_html_e('Enable order webhooks', 'agenized-for-woocommerce'); ?>
							</label>
							<p class="description"><?php esc_html_e('Without order webhooks, order-level tracking and order-based automations are limited.', 'agenized-for-woocommerce'); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button(__('Save Settings', 'agenized-for-woocommerce')); ?>
			</form>

			<details style="max-width: 680px; margin-top: 12px;">
				<summary style="cursor: pointer; font-size: 13px; color: #50575e;">
					<?php esc_html_e('Developer', 'agenized-for-woocommerce'); ?>
				</summary>
				<div style="margin-top: 10px;">
					<form method="post" action="options.php" style="margin-bottom: 10px;">
						<?php settings_fields('agenized_chat_widget'); ?>
						<table class="form-table" role="presentation">
							<tr>
								<th scope="row"><label for="<?php echo esc_attr(Options::OPT_OAUTH_CLIENT_ID); ?>"><?php esc_html_e('OAuth Client ID', 'agenized-for-woocommerce'); ?></label></th>
								<td>
									<input
										name="<?php echo esc_attr(Options::OPT_OAUTH_CLIENT_ID); ?>"
										id="<?php echo esc_attr(Options::OPT_OAUTH_CLIENT_ID); ?>"
										type="password"
										class="regular-text"
										value="<?php echo esc_attr($oauth_client_id_value); ?>"
										readonly
										autocomplete="off"
									/>
									<button type="button" class="button button-secondary" id="agenized-edit-oauth-client-id" style="margin-left: 8px;">
										<?php esc_html_e('Edit', 'agenized-for-woocommerce'); ?>
									</button>
									<p class="description" id="agenized-oauth-client-id-warning" style="display:none; margin-top:8px; color:#b32d2e;">
										<?php esc_html_e('Warning: Only change this value if Agenized Support asks you to.', 'agenized-for-woocommerce'); ?>
									</p>
								</td>
							</tr>
						</table>
						<?php submit_button(__('Save Developer Settings', 'agenized-for-woocommerce'), 'secondary'); ?>
					</form>
					<p>
						<?php esc_html_e('Developer mode is configured in wp-config.php:', 'agenized-for-woocommerce'); ?>
						<code>define('AGENIZED_DEV_MODE', true);</code>
					</p>
					<p>
						<strong><?php esc_html_e('Current status:', 'agenized-for-woocommerce'); ?></strong>
						<?php echo $dev_mode_enabled ? esc_html__('Enabled', 'agenized-for-woocommerce') : esc_html__('Disabled', 'agenized-for-woocommerce'); ?>
					</p>
				</div>
			</details>
		</div>
		<?php
	}

	/**
	 * @return array{ok:bool,message:string}
	 */
	private static function connect_woocommerce_provider(): array {
		if (!class_exists('WooCommerce')) {
			return ['ok' => false, 'message' => __('WooCommerce is not installed/active.', 'agenized-for-woocommerce')];
		}

		$store_url = rtrim(home_url(), '/');
		$list = AgenizedApi::list_provider_connections('woocommerce');
		if (empty($list['ok'])) {
			return ['ok' => false, 'message' => __('Failed to check existing WooCommerce connections.', 'agenized-for-woocommerce')];
		}

		$connections = is_array($list['connections'] ?? null) ? $list['connections'] : [];
		foreach ($connections as $conn) {
			if (!is_array($conn)) {
				continue;
			}
			$config = isset($conn['config']) && is_array($conn['config']) ? $conn['config'] : [];
			$base = isset($config['base_url']) ? rtrim((string) $config['base_url'], '/') : '';
			$connection_id = isset($conn['id']) ? (string) $conn['id'] : '';
			if ($base === $store_url && $connection_id !== '') {
				Options::update_string(Options::OPT_WC_ACTION_CONNECTION_ID, $connection_id);
				return ['ok' => true, 'message' => __('WooCommerce connection already exists and is now linked.', 'agenized-for-woocommerce')];
			}
		}

		$key_res = self::create_woocommerce_keys();
		if (empty($key_res['ok'])) {
			return ['ok' => false, 'message' => (string) ($key_res['message'] ?? __('Failed to create WooCommerce keys.', 'agenized-for-woocommerce'))];
		}

		$payload = [
			'name' => __('WooCommerce:', 'agenized-for-woocommerce') . ' ' . wp_parse_url($store_url, PHP_URL_HOST),
			'auth_type' => 'api_key',
			'config' => [
				'base_url' => $store_url,
				'consumer_key' => (string) $key_res['consumer_key'],
				'consumer_secret' => (string) $key_res['consumer_secret'],
			],
		];
		$conn = AgenizedApi::create_provider_connection('woocommerce', $payload);
		if (empty($conn['ok'])) {
			return ['ok' => false, 'message' => __('Failed to create WooCommerce connection in Agenized.', 'agenized-for-woocommerce')];
		}

		$connection = $conn['connection'] ?? [];
		$connection_id = is_array($connection) && isset($connection['id']) ? (string) $connection['id'] : '';
		if ($connection_id === '') {
			return ['ok' => false, 'message' => __('WooCommerce connection created but missing ID.', 'agenized-for-woocommerce')];
		}

		Options::update_string(Options::OPT_WC_ACTION_CONNECTION_ID, $connection_id);
		Options::update_string(Options::OPT_WC_KEY_ID, (string) $key_res['key_id']);

		return ['ok' => true, 'message' => __('WooCommerce connected to Agenized.', 'agenized-for-woocommerce')];
	}

	/**
	 * @return array{ok:bool,consumer_key?:string,consumer_secret?:string,key_id?:string,message?:string}
	 */
	private static function create_woocommerce_keys(): array {
		global $wpdb;

		$user_id = get_current_user_id();
		if (!$user_id) {
			return ['ok' => false, 'message' => __('No current user.', 'agenized-for-woocommerce')];
		}

		try {
			$rand_hash = function_exists('wc_rand_hash')
				? wc_rand_hash()
				: bin2hex(random_bytes(20));
			$consumer_key = 'ck_' . $rand_hash;
			$consumer_secret = 'cs_' . bin2hex(random_bytes(20));
			$hashed_key = function_exists('wc_api_hash')
				? wc_api_hash($consumer_key)
				: hash_hmac('sha256', $consumer_key, 'wc-api');

			$table_name = $wpdb->prefix . 'woocommerce_api_keys';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$result = $wpdb->insert(
				$table_name,
				[
					'user_id' => $user_id,
					'description' => __('Agenized Integration', 'agenized-for-woocommerce'),
					'permissions' => 'read_write',
					'consumer_key' => $hashed_key,
					'consumer_secret' => $consumer_secret,
					'truncated_key' => substr($consumer_key, -7),
					'last_access' => null,
				],
				['%d', '%s', '%s', '%s', '%s', '%s', '%s']
			);
			if ($result === false) {
				return ['ok' => false, 'message' => __('Failed to insert WooCommerce API key into database:', 'agenized-for-woocommerce') . ' ' . $wpdb->last_error];
			}

			return [
				'ok' => true,
				'consumer_key' => $consumer_key,
				'consumer_secret' => $consumer_secret,
				'key_id' => (string) $wpdb->insert_id,
			];
		} catch (\Throwable $e) {
			return ['ok' => false, 'message' => __('Failed to create WooCommerce keys.', 'agenized-for-woocommerce')];
		}
	}
}

