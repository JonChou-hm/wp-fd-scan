<?php
/**
 * Channels & Agents admin page (placeholder - implemented in agents-channels todo).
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

final class ChannelsAgentsPage {
	public static function render(): void {
		if (!current_user_can('manage_options')) {
			return;
		}

		if (!OAuth::is_connected()) {
			?>
			<div class="wrap">
				<h1><?php esc_html_e('Agenized - Channels', 'agenized-for-woocommerce'); ?></h1>
				<p><?php esc_html_e('Please connect via OAuth first.', 'agenized-for-woocommerce'); ?></p>
				<p><a class="button button-primary" href="<?php echo esc_url(admin_url('admin.php?page=agenized-connection')); ?>"><?php esc_html_e('Go to Connection', 'agenized-for-woocommerce'); ?></a></p>
			</div>
			<?php
			return;
		}

		$notice = null;

		// Actions (selection only)
		if (isset($_POST['agenized_action'])) {
			check_admin_referer('agenized_admin_actions');
			$action = sanitize_text_field(wp_unslash($_POST['agenized_action']));

			if ($action === 'save_embed_channel') {
				$channel_id = isset($_POST['embed_channel_id']) ? sanitize_text_field(wp_unslash($_POST['embed_channel_id'])) : '';
				if ($channel_id === '') {
					Options::delete(Options::OPT_CHANNEL_ID);
					Options::delete(Options::OPT_CHANNEL_PUBLIC_KEY);
					$notice = ['type' => 'success', 'text' => __('Embed channel cleared.', 'agenized-for-woocommerce')];
				} else {
					$ch = AgenizedApi::get_channel($channel_id);
					if (!$ch['ok']) {
						$notice = ['type' => 'error', 'text' => __('Failed to fetch channel:', 'agenized-for-woocommerce') . ' ' . ($ch['message'] ?? '')];
					} else {
						$channel = $ch['channel'] ?? [];
						$public_key = is_array($channel) && isset($channel['public_key']) ? (string) $channel['public_key'] : '';
						if ($public_key === '') {
							$notice = ['type' => 'error', 'text' => __('Channel has no public_key.', 'agenized-for-woocommerce')];
						} else {
							Options::update_string(Options::OPT_CHANNEL_ID, $channel_id);
							Options::update_string(Options::OPT_CHANNEL_PUBLIC_KEY, $public_key);
							$notice = ['type' => 'success', 'text' => __('Embed channel saved.', 'agenized-for-woocommerce')];
						}
					}
				}
			}

			if ($action === 'use_channel_for_widget') {
				$channel_id = isset($_POST['channel_id']) ? sanitize_text_field(wp_unslash($_POST['channel_id'])) : '';
				if ($channel_id === '') {
					$notice = ['type' => 'error', 'text' => __('Missing channel id.', 'agenized-for-woocommerce')];
				} else {
					$ch = AgenizedApi::get_channel($channel_id);
					if (!$ch['ok']) {
						$notice = ['type' => 'error', 'text' => __('Failed to fetch channel:', 'agenized-for-woocommerce') . ' ' . ($ch['message'] ?? '')];
					} else {
						$channel = $ch['channel'] ?? [];
						$public_key = is_array($channel) && isset($channel['public_key']) ? (string) $channel['public_key'] : '';
						if ($public_key === '') {
							$notice = ['type' => 'error', 'text' => __('This channel has no public_key yet.', 'agenized-for-woocommerce')];
						} else {
							Options::update_string(Options::OPT_CHANNEL_ID, $channel_id);
							Options::update_string(Options::OPT_CHANNEL_PUBLIC_KEY, $public_key);
							$notice = ['type' => 'success', 'text' => __('Widget will now use this channel.', 'agenized-for-woocommerce')];
						}
					}
				}
			}
		}

		$channels_res = AgenizedApi::list_chat_widget_channels();

		$channels = $channels_res['ok'] ? ($channels_res['channels'] ?? []) : [];

		$selected_channel_id = Options::get_string(Options::OPT_CHANNEL_ID, '');
		$selected_public_key = Options::get_string(Options::OPT_CHANNEL_PUBLIC_KEY, '');
		$dashboard_url = Defaults::merchant_portal_base_url();

		?>
		<div class="wrap">
			<h1><?php esc_html_e('Agenized - Channels', 'agenized-for-woocommerce'); ?></h1>

			<div class="card" style="max-width: 800px; margin: 20px 0;">
				<p>
					<?php esc_html_e('Select a chat channel to use for the widget. Create and manage channels in the', 'agenized-for-woocommerce'); ?>
					<a href="<?php echo esc_url($dashboard_url); ?>" target="_blank" rel="noreferrer noopener"><?php esc_html_e('Agenized dashboard', 'agenized-for-woocommerce'); ?></a>.
				</p>
			</div>

			<?php if ($notice): ?>
				<div class="notice notice-<?php echo esc_attr($notice['type']); ?> is-dismissible">
					<p><?php echo esc_html($notice['text']); ?></p>
				</div>
			<?php endif; ?>

			<?php if (!$channels_res['ok']): ?>
				<div class="notice notice-error">
					<p><?php esc_html_e('Failed to load channels:', 'agenized-for-woocommerce'); ?> <?php echo esc_html($channels_res['message'] ?? ''); ?></p>
				</div>
			<?php elseif (!is_array($channels) || count($channels) === 0): ?>
				<div class="notice notice-info">
					<p><?php esc_html_e('No chat channels found. Create one in the Agenized dashboard, then refresh this page.', 'agenized-for-woocommerce'); ?></p>
				</div>
			<?php else: ?>
				<table class="widefat fixed striped">
					<thead>
						<tr>
							<th style="width: 30%;"><?php esc_html_e('Name', 'agenized-for-woocommerce'); ?></th>
							<th style="width: 30%;">ID</th>
							<th style="width: 20%;"><?php esc_html_e('Connected Agents', 'agenized-for-woocommerce'); ?></th>
							<th style="width: 20%;"><?php esc_html_e('Actions', 'agenized-for-woocommerce'); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php foreach ($channels as $c): ?>
						<?php
						$c_name = is_array($c) && isset($c['name']) ? (string) $c['name'] : '';
						$c_id = is_array($c) && isset($c['id']) ? (string) $c['id'] : '';
						$c_agent_id = is_array($c) && isset($c['agent_id']) ? $c['agent_id'] : null;
						
						// Count connected agents
						$agent_count = 0;
						if ($c_agent_id !== null && $c_agent_id !== '') {
							if (is_array($c_agent_id)) {
								$agent_count = count($c_agent_id);
							} else {
								$agent_count = 1;
							}
						}

						$is_selected = ($selected_channel_id !== '' && $selected_channel_id === $c_id);
						?>
						<tr>
							<td>
								<strong><?php echo esc_html($c_name ?: __('(unnamed)', 'agenized-for-woocommerce')); ?></strong>
								<?php if ($is_selected): ?>
									<span class="description" style="margin-left:6px; color: #00a32a;"><?php esc_html_e('(selected)', 'agenized-for-woocommerce'); ?></span>
								<?php endif; ?>
							</td>
							<td><code><?php echo esc_html($c_id); ?></code></td>
							<td><?php echo esc_html($agent_count); ?></td>
							<td>
								<?php if (!$is_selected): ?>
									<form method="post" style="display: inline;">
										<?php wp_nonce_field('agenized_admin_actions'); ?>
										<input type="hidden" name="agenized_action" value="use_channel_for_widget" />
										<input type="hidden" name="channel_id" value="<?php echo esc_attr($c_id); ?>" />
										<?php submit_button(__('Select', 'agenized-for-woocommerce'), 'primary', 'submit', false); ?>
									</form>
								<?php else: ?>
									<span class="description"><?php esc_html_e('Selected', 'agenized-for-woocommerce'); ?></span>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>

				<?php if ($selected_channel_id !== ''): ?>
					<p style="margin-top: 20px;">
						<form method="post" style="display: inline;">
							<?php wp_nonce_field('agenized_admin_actions'); ?>
							<input type="hidden" name="agenized_action" value="save_embed_channel" />
							<input type="hidden" name="embed_channel_id" value="" />
							<?php submit_button(__('Deselect', 'agenized-for-woocommerce'), 'delete', 'submit', false); ?>
						</form>
					</p>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
	}
}


