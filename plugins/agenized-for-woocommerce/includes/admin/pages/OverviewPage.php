<?php
/**
 * Overview admin page.
 *
 * @package AgenizedChatWidget
 */

namespace AgenizedChatWidget\AdminPages;

use AgenizedChatWidget\Defaults;
use AgenizedChatWidget\OAuth;

if (!defined('ABSPATH')) {
	exit;
}

final class OverviewPage {
	public static function render(): void {
		if (!current_user_can('manage_options')) {
			return;
		}

		$is_connected = OAuth::is_connected();
		$signup_url = Defaults::signup_url();

		?>
		<div class="wrap">
			<h1><?php esc_html_e('Agenized', 'agenized-for-woocommerce'); ?></h1>

			<div class="card" style="max-width: 800px; margin: 20px 0;">
				<h2 style="margin-top: 0;"><?php esc_html_e('What is Agenized?', 'agenized-for-woocommerce'); ?></h2>
				<p>
					<?php esc_html_e('Agenized is an AI-powered platform that helps you deploy intelligent agents for your e-commerce store. These agents handle customer conversations across multiple channels-from website chat widgets to messaging apps-providing 24/7 customer support, product recommendations, and sales assistance.', 'agenized-for-woocommerce'); ?>
				</p>
				<p>
					<?php esc_html_e("With Agenized, you can create specialized AI agents that understand your products, policies, and brand voice. They can answer questions, help customers find the right products, process orders, handle returns, and provide personalized shopping experiences-all while learning from your store's data and knowledge base.", 'agenized-for-woocommerce'); ?>
				</p>
				<p>
					<?php esc_html_e('This WordPress plugin connects your store to Agenized, allowing you to embed chat widgets, connect your WooCommerce catalog, and sync your website content so your agents have everything they need to serve your customers effectively.', 'agenized-for-woocommerce'); ?>
				</p>
			</div>

			<?php if (!$is_connected): ?>
				<p>
					<a class="button button-primary" href="<?php echo esc_url($signup_url); ?>" target="_blank" rel="noreferrer noopener">
						<?php esc_html_e('Create an account', 'agenized-for-woocommerce'); ?>
					</a>
					<a class="button button-secondary" href="<?php echo esc_url(admin_url('admin.php?page=agenized-connection')); ?>">
						<?php esc_html_e('Connect via OAuth', 'agenized-for-woocommerce'); ?>
					</a>
				</p>
			<?php else: ?>
				<p><strong><?php esc_html_e('Status:', 'agenized-for-woocommerce'); ?></strong> <?php esc_html_e('Connected', 'agenized-for-woocommerce'); ?></p>
				<p>
					<a class="button button-primary" href="<?php echo esc_url(admin_url('admin.php?page=agenized-channels')); ?>">
						<?php esc_html_e('Channels & Agents', 'agenized-for-woocommerce'); ?>
					</a>
					<a class="button" href="<?php echo esc_url(admin_url('admin.php?page=agenized-sources-woocommerce')); ?>">
						<?php esc_html_e('WooCommerce', 'agenized-for-woocommerce'); ?>
					</a>
					<a class="button" href="<?php echo esc_url(admin_url('admin.php?page=agenized-sources-sitemap')); ?>">
						<?php esc_html_e('Sitemap', 'agenized-for-woocommerce'); ?>
					</a>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}
}


