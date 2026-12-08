<?php

if (!defined('ABSPATH')) {
	exit;
}

class Neuroon_Widget_Settings {

	public static function init() {
		add_action('admin_post_neuroon_save_widget_settings', array(__CLASS__, 'handle_save'));
	}

	public static function handle_save() {
		if (
			!isset($_POST['neuroon_widget_settings_nonce']) ||
			!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['neuroon_widget_settings_nonce'])), 'neuroon_widget_settings')
		) {
			wp_die(esc_html__('Security check failed. Please try again.', 'neuroon-search'));
		}



		if (!current_user_can('manage_options')) {
			wp_die(esc_html__('You do not have permission to modify this setting.', 'neuroon-search'));
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$post = $_POST;

		$neuroon_options = self::basic_options($post);
		$neuroon_options['features'] = self::feature_options($post);

		$neuroon_options['styles'] = self::dimension_styles($post, self::color_styles($post));

		Neuroon_Widget_Config::save_options($neuroon_options);

		Neuroon_Widget_Seamless::save_settings(self::seamless_settings($post));

		self::save_menu_and_placement($post);

		// Advanced settings
		update_option('neuroon_widget_debug', !empty($post['neuroon_widget_debug']));

		self::save_developer_options($post);

		set_transient('neuroon_admin_notice', array(
			'type' => 'success',
			'message' => __('Widget settings saved successfully. If your site uses a page-caching plugin (e.g. WP Fastest Cache, WP Rocket, LiteSpeed Cache, W3 Total Cache), purge its cache to see the changes on the frontend.', 'neuroon-search'),
		), 45);

		$neuroon_redirect_tab = isset($post['neuroon_active_widget_tab']) ? sanitize_key(wp_unslash($post['neuroon_active_widget_tab'])) : 'quick-start';
		wp_safe_redirect(admin_url('admin.php?page=neuroon-search&tab=widget&widget_tab=' . $neuroon_redirect_tab . '&saved=true'));
		exit;
	}

	private static function basic_options($post) {
		$launcher_style = isset($post['neuroon_launcher_style']) ? sanitize_text_field(wp_unslash($post['neuroon_launcher_style'])) : 'inline';

		return array(
			'theme' => isset($post['neuroon_theme']) ? sanitize_text_field(wp_unslash($post['neuroon_theme'])) : 'auto',
			'locale' => isset($post['neuroon_locale']) ? sanitize_text_field(wp_unslash($post['neuroon_locale'])) : 'auto',
			'display_mode' => isset($post['neuroon_display_mode']) ? sanitize_text_field(wp_unslash($post['neuroon_display_mode'])) : 'fullscreen',
			'results_per_page' => isset($post['neuroon_results_per_page']) ? absint(wp_unslash($post['neuroon_results_per_page'])) : 20,
			'layout' => isset($post['neuroon_layout']) ? sanitize_text_field(wp_unslash($post['neuroon_layout'])) : 'grid',
			'launcher_style' => $launcher_style,
			'fab_position' => isset($post['neuroon_fab_position']) ? sanitize_text_field(wp_unslash($post['neuroon_fab_position'])) : 'bottom-right',
		) + self::fab_hint_options($post, $launcher_style);
	}

	private static function fab_hint_options($post, $launcher_style) {
		$saved = Neuroon_Widget_Config::get_saved_options();
		if ('bubble' !== $launcher_style) {
			return array(
				'show_fab_hint' => $saved['show_fab_hint'],
				'fab_hint' => $saved['fab_hint'],
			);
		}

		$show_fab_hint = isset($post['neuroon_show_fab_hint']);
		$fab_hint = $saved['fab_hint'];
		if ($show_fab_hint && isset($post['neuroon_fab_hint'])) {
			$fab_hint = sanitize_text_field(wp_unslash($post['neuroon_fab_hint']));
		}

		return array(
			'show_fab_hint' => $show_fab_hint,
			'fab_hint' => $fab_hint,
		);
	}

	private static function feature_options($post) {
		return array(
			'suggestions' => isset($post['neuroon_feature_suggestions']),
			'filters' => isset($post['neuroon_feature_filters']),
			'voiceSearch' => isset($post['neuroon_feature_voice']),
			'imageSearch' => isset($post['neuroon_feature_image']),
			'aiAssistant' => isset($post['neuroon_feature_ai']),
			'comparison' => isset($post['neuroon_feature_comparison']),
			'cart' => isset($post['neuroon_feature_cart']),
			'shipping' => isset($post['neuroon_feature_shipping']),
			'prices' => isset($post['neuroon_feature_prices']),
			'brands' => isset($post['neuroon_feature_brands']),
			'clickTrack' => isset($post['neuroon_feature_click_track']),
			'agentSearch' => isset($post['neuroon_feature_agent_search']),
			'fastSearch' => isset($post['neuroon_feature_fast_search']),
			'mentions' => isset($post['neuroon_feature_mentions']),
		);
	}

	private static function color_styles($post) {
		if (!isset($post['neuroon_widget_styles']) || !is_array($post['neuroon_widget_styles'])) {
			$neuroon_existing_config = Neuroon_Widget_Config::get_saved_options();
			return isset($neuroon_existing_config['styles']) ? $neuroon_existing_config['styles'] : array();
		}

		$neuroon_raw_styles = wp_unslash($post['neuroon_widget_styles']);
		if (isset($neuroon_raw_styles['light']) || isset($neuroon_raw_styles['dark'])) {
			return Neuroon_Widget_Colors::sanitize_themed_colors($neuroon_raw_styles);
		}

		$neuroon_sanitized = Neuroon_Widget_Colors::sanitize_colors(array_map('sanitize_text_field', $neuroon_raw_styles));
		return Neuroon_Widget_Colors::migrate_to_themed($neuroon_sanitized);
	}

	private static function dimension_styles($post, $styles) {
		if (isset($post['neuroon_widget_layout']) && is_array($post['neuroon_widget_layout'])) {
			$neuroon_raw_dimensions = array_map('sanitize_text_field', wp_unslash($post['neuroon_widget_layout']));
			return array_merge($styles, Neuroon_Widget_Layout::sanitize_dimensions($neuroon_raw_dimensions));
		}

		$neuroon_existing_config = Neuroon_Widget_Config::get_saved_options();
		if (!isset($neuroon_existing_config['styles'])) {
			return $styles;
		}

		foreach (Neuroon_Widget_Layout::get_dimension_keys() as $neuroon_key) {
			if (isset($neuroon_existing_config['styles'][$neuroon_key]) && !isset($styles[$neuroon_key])) {
				$styles[$neuroon_key] = $neuroon_existing_config['styles'][$neuroon_key];
			}
		}

		return $styles;
	}

	private static function seamless_settings($post) {
		return array(
			'enabled' => isset($post['neuroon_seamless_enabled']),
			'mode' => isset($post['neuroon_seamless_mode']) ? sanitize_text_field(wp_unslash($post['neuroon_seamless_mode'])) : 'conservative',
			'custom_selectors' => isset($post['neuroon_seamless_custom']) ? sanitize_textarea_field(wp_unslash($post['neuroon_seamless_custom'])) : '',
			'exclude_selectors' => isset($post['neuroon_seamless_exclude']) ? sanitize_textarea_field(wp_unslash($post['neuroon_seamless_exclude'])) : '',
			'layout' => isset($post['neuroon_seamless_layout']) ? sanitize_text_field(wp_unslash($post['neuroon_seamless_layout'])) : 'compact',
		);
	}

	private static function save_menu_and_placement($post) {
		$bloques_visibles = isset($post['neuroon_menu_block_hooks_field']);
		$bloques_marcados = $bloques_visibles && isset($post['neuroon_menu_block_hooks']);
		$bloques_estaban_apagados = ! Neuroon_Search_Placement::is_menu_block_hooks_active();
		$menu_marcado = isset($post['neuroon_menu_enabled']) || ($bloques_marcados && $bloques_estaban_apagados);

		$neuroon_menu_data = array(
			'enabled' => $menu_marcado,
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- wp_unslash is applied on the next line.
			'locations' => isset($post['neuroon_menu_locations']) && is_array($post['neuroon_menu_locations'])
				? array_map('sanitize_text_field', wp_unslash($post['neuroon_menu_locations']))
				: array(),
			'position' => isset($post['neuroon_menu_position']) ? sanitize_text_field(wp_unslash($post['neuroon_menu_position'])) : 'end',
			'layout' => isset($post['neuroon_menu_layout']) ? sanitize_text_field(wp_unslash($post['neuroon_menu_layout'])) : 'icon',
			'placeholder' => isset($post['neuroon_menu_placeholder']) ? sanitize_text_field(wp_unslash($post['neuroon_menu_placeholder'])) : '',
		);
		Neuroon_Widget_Menu::save_settings($neuroon_menu_data);

		$neuroon_placement_data = array(
			'global_bubble' => isset($post['neuroon_global_bubble']),
		);
		if ($bloques_visibles) {
			$neuroon_placement_data['menu_block_hooks'] = $bloques_marcados;
		}
		Neuroon_Search_Placement::save_settings($neuroon_placement_data);
	}

	private static function save_developer_options($post) {
		if (defined('WP_DEBUG') && WP_DEBUG) {
			$neuroon_dev_api_url = isset($post['neuroon_dev_api_url']) ? esc_url_raw(wp_unslash($post['neuroon_dev_api_url'])) : '';
			update_option('neuroon_dev_api_url', $neuroon_dev_api_url);
		}
	}
}
