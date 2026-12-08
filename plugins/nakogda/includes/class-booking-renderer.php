<?php
namespace Nakogda;

defined('ABSPATH') || exit;

final class Booking_Renderer {
	public static function block_render($attributes = array()) {
		if (!is_array($attributes)) { return ''; }
		// Штатные служебные атрибуты WordPress не являются параметрами вставки.
		$html = self::render(array_diff_key($attributes, array('metadata' => true, 'lock' => true, 'style' => true, 'className' => true)));
		if ($html === '') { return ''; }
		$css = Assets::block_css_supported() && is_array($attributes['style'] ?? null) ? ($attributes['style']['css'] ?? '') : '';
		$css = is_string($css) ? trim($css) : '';
		if (preg_match('#</?\w+#', $css) || str_contains($css, "\0")) { $css = ''; }
		$extra = array();
		if ($css !== '') {
			$extra['data-nakogda-block-css'] = $css;
			Assets::booking_styles();
		}
		$wrapper = get_block_wrapper_attributes($extra);
		return $wrapper !== '' ? '<div ' . $wrapper . '>' . $html . '</div>' : $html;
	}

	public static function render($attributes = array()) {
		if (!Assets::is_public() || !is_array($attributes) || array_diff(array_keys($attributes), array('widgetUid'))) { return ''; }
		$settings = Settings::get();
		if ($settings['organization_uid'] === '') { return ''; }
		$widget = Embed_Parser::uid(array_key_exists('widgetUid', $attributes) ? $attributes['widgetUid'] : '');
		if (is_wp_error($widget)) { return ''; }
		$widget = $widget !== '' ? $widget : $settings['widget_uid'];
		Assets::booking();
		return '<div data-nakogda-id="' . esc_attr($settings['organization_uid']) . '"'
			. ($widget !== '' ? ' data-nakogda-widget="' . esc_attr($widget) . '"' : '') . '></div>'
			. '<noscript><a href="' . esc_url('https://time.nakogda.ru/' . $settings['organization_uid'] . '/') . '">'
			. esc_html(__('Открыть онлайн-запись НаКогда', 'nakogda')) . '</a></noscript>';
	}

	public static function shortcode($attributes = array()) {
		if ($attributes === '') { $attributes = array(); }
		if (!is_array($attributes) || array_diff(array_keys($attributes), array('widget'))) { return ''; }
		return self::render(array('widgetUid' => array_key_exists('widget', $attributes) ? $attributes['widget'] : ''));
	}
}
