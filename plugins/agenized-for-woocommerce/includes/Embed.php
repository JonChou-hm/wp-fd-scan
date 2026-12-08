<?php
/**
 * Frontend embed logic.
 *
 * @package AgenizedChatWidget
 */

namespace AgenizedChatWidget;

if (!defined('ABSPATH')) {
	exit;
}

final class Embed {
	public static function init(): void {
		add_action('wp_enqueue_scripts', [self::class, 'enqueue']);
	}

	public static function enqueue(): void {
		if (is_admin()) {
			return;
		}
		if (!Options::get_bool(Options::OPT_ENABLE_WIDGET, true)) {
			return;
		}

		$public_key = Options::get_string(Options::OPT_CHANNEL_PUBLIC_KEY, '');
		if ($public_key === '') {
			return;
		}

		$widget_api_base = Defaults::widget_api_base_url();
		$widget_api_base = rtrim($widget_api_base, '/');

		$script_url = Defaults::widget_script_url();
		$use_bundled = ($script_url === '');

		$handle = 'agenized-chat-widget';
		$src = $use_bundled ? (AGENIZED_CHAT_WIDGET_PLUGIN_URL . 'assets/widget.js') : $script_url;

		wp_register_script($handle, $src, [], AGENIZED_CHAT_WIDGET_VERSION, true);

		$inline = '(function(){' .
			'window.myPlatform=window.myPlatform||{};' .
			'window.myPlatform.chatWidget={' .
				'widgetId:' . wp_json_encode($public_key) . ',' .
				'apiBaseUrl:' . wp_json_encode($widget_api_base) . ',' .
				'autoOpen:false' .
			'};' .
			'window.AgenizedWidget=window.AgenizedWidget||{};' .
			'window.AgenizedWidget.publicKey=' . wp_json_encode($public_key) . ';' .
			'window.AgenizedWidget.apiBaseUrl=' . wp_json_encode($widget_api_base) . ';' .
		'})();';
		wp_add_inline_script($handle, $inline, 'before');

		wp_enqueue_script($handle);

		// Context events for proactive messaging (product_view, cart_view, add_to_cart, etc.)
		$context_handle = 'agenized-context';
		wp_register_script(
			$context_handle,
			AGENIZED_CHAT_WIDGET_PLUGIN_URL . 'assets/agenized-context.js',
			[$handle],
			AGENIZED_CHAT_WIDGET_VERSION,
			true
		);
		wp_enqueue_script($context_handle);
	}
}


