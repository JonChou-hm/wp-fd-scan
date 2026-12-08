<?php
namespace Nakogda;

defined('ABSPATH') || exit;

final class Plugin {
	public static function boot() {
		add_action('init', array(self::class, 'register'));
		add_action('admin_init', array(Settings::class, 'register'));
		add_action('admin_menu', array(Settings::class, 'menu'));
		add_action('wp_enqueue_scripts', array(Assets::class, 'enqueue_chat'));
		add_filter('script_loader_tag', array(Assets::class, 'script_tag'), 10, 2);
	}

	public static function register() {
		$directory = dirname(NAKOGDA_PLUGIN_FILE) . '/blocks/booking';
		$asset = require $directory . '/index.asset.php';
		wp_register_script('nakogda-booking-editor', plugins_url('blocks/booking/index.js', NAKOGDA_PLUGIN_FILE), $asset['dependencies'], $asset['version'], true);
		$settings = Settings::get();
		wp_localize_script('nakogda-booking-editor', 'NakogdaBookingEditor', array(
			'connection' => array('organizationUid' => $settings['organization_uid']),
			'logoUrl' => plugins_url('blocks/booking/logo.svg', NAKOGDA_PLUGIN_FILE),
			'css' => array(
				'supported' => Assets::block_css_supported(),
				'canEdit' => current_user_can('edit_css'),
				'helpUrl' => 'https://cabinet.nakogda.ru/docs/widget/#widget-style-categories',
			),
		));
		wp_set_script_translations('nakogda-booking-editor', 'nakogda', dirname(NAKOGDA_PLUGIN_FILE) . '/languages');
		register_block_type($directory, array('render_callback' => array(Booking_Renderer::class, 'block_render')));
		add_shortcode('nakogda_booking', array(Booking_Renderer::class, 'shortcode'));
	}

	public static function activate($network_wide) {
		if ($network_wide) {
			wp_die(esc_html(__('Сетевая активация НаКогда не поддерживается. Активируйте плагин отдельно на каждом сайте.', 'nakogda')), esc_html(__('НаКогда', 'nakogda')), array('back_link' => true));
		}
	}
}
