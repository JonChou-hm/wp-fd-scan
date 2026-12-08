<?php
/**
 * Widget Connectivity Test
 *
 * Tests API and CDN connectivity for the widget.
 *
 * @package Neuroon_Search
 */

if (!defined('ABSPATH')) {
	exit;
}

class Neuroon_Widget_Connectivity
{

	/**
	 * Initialize connectivity test functionality
	 */
	public static function init()
	{
		add_action('wp_ajax_neuroon_test_connectivity', array(__CLASS__, 'test_connectivity'));
	}

	/**
	 * Run connectivity tests via AJAX
	 */
	public static function test_connectivity()
	{
		check_ajax_referer('neuroon_connectivity_test', 'nonce');

		if (!current_user_can('manage_options')) {
			wp_send_json_error(array('message' => __('Insufficient permissions', 'neuroon-search')), 403);
		}

		$results = array(
			'api' => self::test_api(),
			'cdn' => self::test_cdn(),
			'token' => self::test_token_generation(),
		);

		$all_passed = $results['api']['success'] && $results['cdn']['success'] && $results['token']['success'];

		wp_send_json_success(array(
			'results' => $results,
			'all_passed' => $all_passed,
			'timestamp' => current_time('mysql'),
		));
	}

	/**
	 * Test API connectivity
	 *
	 * @return array Test result
	 */
	private static function test_api()
	{
		$blocked = Neuroon_Rate_Limit_Handler::site_url_block('connectivity');
		if (null === $blocked) {
			return self::probe_api();
		}
		return array(
			'success' => false,
			'message' => $blocked->get_error_message(),
			'latency' => 0,
		);
	}

	private static function probe_api()
	{
		$start_time = microtime(true);
		$api_url = neuroon_get_api_url();

		$response = wp_remote_get(
			$api_url . '/health',
			array(
				'timeout' => 10,
				'sslverify' => true,
				'headers' => array(
					'Accept' => 'application/json',
					'Origin' => get_site_url(),
				),
			)
		);

		$latency = round((microtime(true) - $start_time) * 1000);

		if (is_wp_error($response)) {
			return array(
				'success' => false,
				'message' => $response->get_error_message(),
				'latency' => $latency,
				'url' => $api_url,
			);
		}

		$status_code = wp_remote_retrieve_response_code($response);

		if ($status_code >= 200 && $status_code < 300) {
			return array(
				'success' => true,
				/* translators: %d: HTTP status code returned by the API */
				'message' => sprintf( esc_html__('API reachable (HTTP %d)', 'neuroon-search'), $status_code),
				'latency' => $latency,
				'url' => $api_url,
			);
		}

		// API returned an error status
		return array(
			'success' => $status_code < 500, // Consider 4xx as partial success (API is reachable)
			/* translators: %d: HTTP status code returned by the API */
			'message' => sprintf( esc_html__('API returned HTTP %d', 'neuroon-search'), $status_code),
			'latency' => $latency,
			'url' => $api_url,
		);
	}

	/**
	 * Test CDN connectivity
	 *
	 * @return array Test result
	 */
	private static function test_cdn()
	{
		$start_time = microtime(true);
		$cdn_url = Neuroon_Widget_Manager::get_cdn_url();

		$response = wp_remote_head(
			$cdn_url . '/widget.js',
			array(
				'timeout' => 10,
				'sslverify' => true,
			)
		);

		$latency = round((microtime(true) - $start_time) * 1000);

		if (is_wp_error($response)) {
			return array(
				'success' => false,
				'message' => $response->get_error_message(),
				'latency' => $latency,
				'url' => $cdn_url,
			);
		}

		$status_code = wp_remote_retrieve_response_code($response);

		if ($status_code >= 200 && $status_code < 300) {
			return array(
				'success' => true,
				/* translators: %d: HTTP status code returned by the CDN */
				'message' => sprintf( esc_html__('CDN reachable (HTTP %d)', 'neuroon-search'), $status_code),
				'latency' => $latency,
				'url' => $cdn_url,
			);
		}

		return array(
			'success' => false,
			/* translators: %d: HTTP status code returned by the CDN */
			'message' => sprintf( esc_html__('CDN returned HTTP %d', 'neuroon-search'), $status_code),
			'latency' => $latency,
			'url' => $cdn_url,
		);
	}

	/**
	 * Test token generation
	 *
	 * @return array Test result
	 */
	private static function test_token_generation()
	{
		$start_time = microtime(true);

		if (!Neuroon_Widget_Token::is_valid_config()) {
			$latency = round((microtime(true) - $start_time) * 1000);
			return array(
				'success' => false,
				'message' => __('Missing shop ID or API key configuration', 'neuroon-search'),
				'latency' => $latency,
			);
		}

		$token = Neuroon_Widget_Token::generate();

		$latency = round((microtime(true) - $start_time) * 1000);

		if (is_wp_error($token)) {
			return array(
				'success' => false,
				'message' => $token->get_error_message(),
				'latency' => $latency,
			);
		}

		// Verify token format (token is Base64 encoded)
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Connectivity check: decode HMAC token to verify it parses cleanly. Strict mode catches malformed input.
		$decoded_token = base64_decode($token, true);
		if (false === $decoded_token) {
			return array(
				'success' => false,
				'message' => __('Invalid token encoding', 'neuroon-search'),
				'latency' => $latency,
			);
		}

		// Token format: shop_id:timestamp:signature (3 parts)
		$parts = explode(':', $decoded_token);
		if (count($parts) !== 3) {
			return array(
				'success' => false,
				'message' => __('Invalid token format', 'neuroon-search'),
				'latency' => $latency,
			);
		}

		$token_lifetime = Neuroon_Widget_Token::TOKEN_LIFETIME;
		$expires_at = (int) $parts[1] + $token_lifetime;

		return array(
			'success' => true,
			'message' => __('Token generation successful', 'neuroon-search'),
			'latency' => $latency,
			// phpcs:ignore WordPress.DateTime.RestrictedFunctions.date_date -- admin diagnostic display of token expiry in site-local time; not stored
			'expires' => date('Y-m-d H:i:s', $expires_at),
		);
	}

	/**
	 * Render the connectivity test button and results area
	 *
	 * @return string HTML output
	 */
	public static function render_test_ui()
	{
		$nonce = wp_create_nonce('neuroon_connectivity_test');

		ob_start();
		?>
		<div class="neuroon-connectivity-test">
			<button type="button" id="neuroon-test-connection" class="neuroon-btn-v2 neuroon-btn-v2--secondary">
				<?php esc_html_e('Test Connection', 'neuroon-search'); ?>
			</button>
			<span id="neuroon-test-loading" class="neuroon-hidden neuroon-ml-md">
				<span class="spinner is-active"></span>
				<?php esc_html_e('Testing...', 'neuroon-search'); ?>
			</span>

			<div id="neuroon-test-results" class="neuroon-hidden neuroon-mt-md">
				<table class="widefat striped">
					<thead>
						<tr>
							<th style="width: 40%;"><?php esc_html_e('Test', 'neuroon-search'); ?></th>
							<th style="width: 30%;"><?php esc_html_e('Status', 'neuroon-search'); ?></th>
							<th style="width: 30%;"><?php esc_html_e('Latency', 'neuroon-search'); ?></th>
						</tr>
					</thead>
					<tbody>
						<tr id="neuroon-test-api">
							<td><strong><?php esc_html_e('API Server', 'neuroon-search'); ?></strong></td>
							<td class="status"></td>
							<td class="latency"></td>
						</tr>
						<tr id="neuroon-test-cdn">
							<td><strong><?php esc_html_e('CDN (Widget)', 'neuroon-search'); ?></strong></td>
							<td class="status"></td>
							<td class="latency"></td>
						</tr>
						<tr id="neuroon-test-token">
							<td><strong><?php esc_html_e('Token Generation', 'neuroon-search'); ?></strong></td>
							<td class="status"></td>
							<td class="latency"></td>
						</tr>
					</tbody>
				</table>
				<p class="neuroon-test-timestamp neuroon-text-muted neuroon-text-xs neuroon-mt-md"></p>
			</div>
		</div>

		<?php
		$success_icon = self::status_markup(true);
		$error_icon = self::status_markup(false);

		wp_add_inline_script('neuroon-common', '
			jQuery(document).ready(function ($) {
				$("#neuroon-test-connection").on("click", function () {
					var $btn = $(this);
					var $loading = $("#neuroon-test-loading");
					var $results = $("#neuroon-test-results");

					$btn.prop("disabled", true);
					$loading.removeClass("neuroon-hidden");
					$results.addClass("neuroon-hidden");

					$.ajax({
						url: ajaxurl,
						type: "POST",
						data: {
							action: "neuroon_test_connectivity",
							nonce: "' . esc_js($nonce) . '"
						},
						success: function (response) {
							$btn.prop("disabled", false);
							$loading.addClass("neuroon-hidden");

							if (response.success) {
								displayResults(response.data.results);
								$(".neuroon-test-timestamp").text(
									"' . esc_js(__('Last tested:', 'neuroon-search')) . ' " +
									response.data.timestamp
								);
								$results.removeClass("neuroon-hidden");
							} else {
								if (window.NeuroonToast) { NeuroonToast.error(response.data.message || "' . esc_js(__('Test failed', 'neuroon-search')) . '"); }
							}
						},
						error: function () {
							$btn.prop("disabled", false);
							$loading.addClass("neuroon-hidden");
							if (window.NeuroonToast) { NeuroonToast.error("' . esc_js(__('Connection test failed. Please try again.', 'neuroon-search')) . '"); }
						}
					});
				});

				function displayResults(results) {
					displayTestResult("api", results.api);
					displayTestResult("cdn", results.cdn);
					displayTestResult("token", results.token);
				}

				function displayTestResult(type, result) {
					var $row = $("#neuroon-test-" + type);
					var statusIcon = result.success
						? ' . wp_json_encode($success_icon) . '
						: ' . wp_json_encode($error_icon) . ';

					$row.find(".status").html(statusIcon);
					$row.find(".latency").text(result.latency + "ms");
					if (window.lucide && window.lucide.createIcons) {
						window.lucide.createIcons();
					}
				}
			});
		');
		?>
		<?php
		return ob_get_clean();
	}

	public static function status_markup($success)
	{
		$icon = $success ? 'check-circle' : 'x-circle';
		$class = $success ? 'neuroon-text-success' : 'neuroon-text-error';
		$label = $success ? __('OK', 'neuroon-search') : __('Error', 'neuroon-search');

		return neuroon_lucide_icon($icon, $class) . '<span class="screen-reader-text">' . esc_html($label) . '</span>';
	}
}
