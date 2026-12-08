<?php

namespace Rma\Helpers;

defined( 'ABSPATH' ) || exit;

function build_url(array $elements)
{
	$e = $elements;
	return (isset($e['host']) ? (
		(isset($e['scheme']) ? "$e[scheme]://" : '//') .
		(isset($e['user']) ? $e['user'] . (isset($e['pass']) ? ":$e[pass]" : '') . '@' : '') .
		$e['host'] .
		(isset($e['port']) ? ":$e[port]" : '')
	) : '') .
		(isset($e['path']) ? $e['path'] : '/') .
		(isset($e['query']) ? '?' . (is_array($e['query']) ? http_build_query($e['query'], '', '&') : $e['query']) : '') .
		(isset($e['fragment']) ? "#$e[fragment]" : '');
}

class TemplateHelpers
{
	static function render_partial(string $path, array $vars = []): string
	{
		// Use a closure to avoid extract() and variable collision
		$render = function () use ($path, $vars) {
			// Make variables available to the template without extract()
			foreach ($vars as $__key => $__value) {
				$$__key = $__value;
			}
			unset($__key, $__value);

			ob_start();
			include $path;
			return ob_get_clean();
		};

		return $render();
	}

	static function render_shortcode(string $shortcodeName, array $properties = []): string
	{
		$props = array_map(function ($v, $k) {
			return $k . '="' . $v . '"';
		}, array_values($properties), array_keys($properties));
		$propString = implode(' ', $props);

		$shortCode = '[' . $shortcodeName . ' ' . $propString . ']';
		ob_start();
		echo do_shortcode($shortCode);
		$html = ob_get_contents();
		ob_get_clean();

		return $html;
	}

	static function notification(string $type, string $message, bool $dismissible = true)
	{
		ob_start(); ?>
		<div class="notice notice-<?php echo esc_attr($type) ?> <?php echo $dismissible ? 'is-dismissible' : '' ?>">
			<p><strong> <?php echo esc_html($message) ?></strong></p>
		</div>
		<?php
		ob_get_contents();

		return ob_get_clean();
	}

	static function trixelImg(string $url = '', string $category = 'Unknown')
	{
		if ($url === '') {
			$trixelUrl = 'https://trixels.ratemyagent.com.au/trixel/init';
		} else {
			$parts = wp_parse_url($url);

			$params = [];
			parse_str($parts['query'], $params);
			$params['c'] = "RateMyAgent:WordpressPlugin:" . ucwords($category);
			$parts['query'] = $params;
			$trixelUrl = build_url($parts);
		}

		ob_start();
        ?>

		<img src="<?php echo esc_url($trixelUrl) ?>" style="position:relative; height:0; width:0;" loading="lazy" />

		<?php
		ob_get_contents();

		return ob_get_clean();
	}


	static function pluginVersion()
	{
		ob_start();
        ?>
		<span style="display:none; font: 0/0 a">RMA plugin version: <?php echo esc_attr(RMA_PLUGIN_VERSION) ?></span>
		<?php
		ob_get_contents();
		return ob_get_clean();
	}

	static function card_header()
	{
		ob_start();
        ?>
		<header class="rma-block-header">
			<span class="rma-block-header-logo"><?php esc_html_e('RateMyAgent', 'ratemyagent-official') ?></span>
		</header>
		<?php
		ob_get_contents();

		return ob_get_clean();
	}

	static function generate_id($length = ValidationConstants::DEFAULT_ID_LENGTH, $prefix = ''): string
	{
		$random = '';
		for ($i = 0; $i < $length; $i++) {
			$random .= chr(wp_rand(ord('a'), ord('z')));
		}

		return $prefix . $random;
	}

	static function placeholderFallback(string $url, string $type = 'property'): string
	{
		$placeholder = 'https://static.ratemyagent.com.au/assets/images/placeholder/no-property-placeholder.png';

		if (str_contains($url, '/cdn/staticLocation/')) {
			return $placeholder;
		}
		if (str_ends_with($url, 'no-property-placeholder.png')) {
			return $placeholder;
		}

		// Transform image URL to use crop mode for consistent dimensions
		if ($url !== '') {
			// Replace c_fill with c_crop for hard crop to exact dimensions
			$url = str_replace('c_fill', 'c_crop', $url);

			// If no crop mode specified but has dimensions, add c_crop
			if (preg_match('/w_\d+,h_\d+/', $url) && !str_contains($url, 'c_crop') && !str_contains($url, 'c_fill')) {
				$url = preg_replace('/(w_\d+,h_\d+)/', 'c_crop,$1', $url);
			}
		}

		return $url !== '' ? $url : $placeholder;
	}

	static function allowed_html(): array
	{
		return [
			"header" => ["class" => []],
			"h1" => ["class" => []],
			"h2" => ["class" => []],

			"span" => ["class" => [], "style" => ['display', 'line-height']],
			"a" => [
				"target" => [],
				"class" => [],
				"href" => [],
				"title" => []
			],
			"img" => [
				"src" => [],
				"alt" => [],
				"width" => [],
				"height" => [],
				"style" => []
			],
			"nav" => [
				"class" => [],
			],
			"form" => [
				"id" => [],
				"action" => [],
				"method" => []
			],
			"br" => [],
			"em" => [],
			"strong" => [],
			"div" => ["class" => []],
			"table" => [
				"class" => [],
				"role" => ["presentation"]
			],
			"tbody" => [],
			"tr" => [],
			"td" => [],
			"th" => ["scope" => ["row"]],
			"label" => ["for"],
			"select" => [
				"id" => [],
				"name" => [],
				"class" => [],
			],
			"option" => [
				"value" => [],
				"selected" => []
			],
			"input" => [
				"type" => [],
				"id" => [],
				"name" => [],
				"required" => [],
				"value" => [],
				"class" => [],
			],
			"p" => [
				"class" => ""
			],
			"button" => ["type" => ["submit", "button"], "id" => [], "class" => []]
		];
	}
}
