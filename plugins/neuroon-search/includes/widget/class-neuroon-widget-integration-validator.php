<?php
/**
 * Widget Integration Validator
 *
 * Validates that the Neuroon widget is properly integrated on the live site.
 *
 * @package Neuroon_Search
 */

if (!defined('ABSPATH')) {
	exit;
}

class Neuroon_Widget_Integration_Validator
{

	const PAGE_VISIBLE = 'visible';
	const PAGE_MISSING = 'missing';
	const PAGE_UNMEASURED = 'unmeasured';

	const STATE_GOOD = 'good';
	const STATE_REVIEW = 'review';
	const STATE_CRITICAL = 'critical';
	const STATE_UNMEASURED = 'unmeasured';

	public static function init()
	{
		add_action('wp_ajax_neuroon_validate_integration', array(__CLASS__, 'validate_integration'));
	}

	public static function validate_integration()
	{
		if (!check_ajax_referer('neuroon_integration_validator', 'nonce', false)) {
			wp_send_json_error(array(
				'message' => __('Security check failed. Please reload the page and try again.', 'neuroon-search')
			), 403);
		}

		if (!current_user_can('manage_options')) {
			wp_send_json_error(array(
				'message' => __('Insufficient permissions', 'neuroon-search')
			), 403);
		}

		$pages = array();
		$pages_to_check = array(
			'home' => home_url('/'),
		);

		if (function_exists('wc_get_page_id')) {
			$shop_page_id = wc_get_page_id('shop');
			if ($shop_page_id > 0) {
				$shop_url = get_permalink($shop_page_id);
				if ($shop_url) {
					$pages_to_check['shop'] = $shop_url;
				}
			}
		}

		$pages_to_check = array_filter($pages_to_check);

		foreach ($pages_to_check as $page_key => $url) {
			$pages[$page_key] = self::measure_page($url, self::fetch_page($url));
		}

		wp_send_json_success(array(
			'results' => $pages,
			'summary' => self::summarize(array_values($pages))
		));
	}

	private static function fetch_page($url)
	{
		return wp_remote_get(
			add_query_arg('neuroon_cb', wp_generate_password(12, false), $url),
			array(
				'timeout' => 10,
				'headers' => array(
					'Cache-Control' => 'no-cache'
				)
			)
		);
	}

	public static function measure_page($url, $response)
	{
		if (is_wp_error($response)) {
			return self::unmeasured_page($url, $response->get_error_message());
		}

		$code = (int) wp_remote_retrieve_response_code($response);
		if ($code !== 200) {
			/* translators: %d: HTTP status code the page answered with. */
			return self::unmeasured_page($url, sprintf(__('The page answered with HTTP %d, so we could not read it.', 'neuroon-search'), $code));
		}

		return array_merge(array('url' => $url, 'error' => null), self::classify_html(wp_remote_retrieve_body($response)));
	}

	private static function unmeasured_page($url, $error)
	{
		return array(
			'url' => $url,
			'state' => self::PAGE_UNMEASURED,
			'entry_points' => array(),
			'shortcode_unrendered' => false,
			'error' => $error
		);
	}

	public static function classify_html($html)
	{
		$html = (string) $html;

		$entry_points = array();
		if (preg_match('/\sdata-neuroon-config="/i', $html)) {
			$entry_points[] = 'widget';
		}
		if (preg_match('/\sclass="[^"]*\bneuroon-seamless-replacement\b/i', $html)) {
			$entry_points[] = 'seamless';
		}

		$visible = !empty($entry_points);

		return array(
			'state' => $visible ? self::PAGE_VISIBLE : self::PAGE_MISSING,
			'entry_points' => $entry_points,
			'shortcode_unrendered' => !$visible
				&& (stripos($html, '[neuroon_search') !== false || stripos($html, '[neuroon_widget') !== false)
		);
	}

	public static function summarize(array $pages)
	{
		$total = count($pages);
		$found = self::count_pages($pages, self::PAGE_VISIBLE);
		$measured = $total - self::count_pages($pages, self::PAGE_UNMEASURED);

		if ($measured === 0) {
			$state = self::STATE_UNMEASURED;
		} elseif ($found === 0) {
			$state = self::STATE_CRITICAL;
		} elseif ($found === $total) {
			$state = self::STATE_GOOD;
		} else {
			$state = self::STATE_REVIEW;
		}

		return array(
			'state' => $state,
			'found' => $found,
			'measured' => $measured,
			'total' => $total,
			'message' => self::summary_message($state, $found, $total)
		);
	}

	private static function count_pages(array $pages, $state)
	{
		return count(array_filter($pages, function ($page) use ($state) {
			return $page['state'] === $state;
		}));
	}

	private static function summary_message($state, $found, $total)
	{
		if ($state === self::STATE_GOOD) {
			/* translators: 1: pages that show the search, 2: pages checked. */
			return sprintf(__('The search shows on %1$d of %2$d pages we checked.', 'neuroon-search'), $found, $total);
		}
		if ($state === self::STATE_REVIEW) {
			/* translators: 1: pages that show the search, 2: pages checked. */
			return sprintf(__('The search shows on %1$d of %2$d pages we checked. Review the pages that do not show it.', 'neuroon-search'), $found, $total);
		}
		return $state === self::STATE_CRITICAL
			? __('No page we checked shows the search. Add the Neuroon Search block or the [neuroon_search] shortcode to your home page or your shop. If your theme has a search form, turn on «Replace search forms automatically».', 'neuroon-search')
			: __('We could not read your pages, so there is nothing to confirm yet. Try again in a few minutes.', 'neuroon-search');
	}

	public static function render()
	{
		wp_enqueue_script(
			'neuroon-integration-validator',
			NEUROON_PLUGIN_URL . 'assets/js/neuroon-integration-validator.js',
			array('jquery'),
			NEUROON_VERSION,
			true
		);

		wp_localize_script('neuroon-integration-validator', 'neuroonIntegrationValidator', array(
			'ajaxUrl' => admin_url('admin-ajax.php'),
			'nonce'   => wp_create_nonce('neuroon_integration_validator'),
			'i18n'    => array(
				'pageStates'          => array(
					self::PAGE_VISIBLE    => __('Shows the search', 'neuroon-search'),
					self::PAGE_MISSING    => __('Does not show the search', 'neuroon-search'),
					self::PAGE_UNMEASURED => __('Not measured', 'neuroon-search'),
				),
				'summaryStates'       => array(
					self::STATE_GOOD       => __('Good', 'neuroon-search'),
					self::STATE_REVIEW     => __('Review', 'neuroon-search'),
					self::STATE_CRITICAL   => __('Critical', 'neuroon-search'),
					self::STATE_UNMEASURED => __('Not measured', 'neuroon-search'),
				),
				'shortcodeUnrendered' => __('Shortcode present but not rendered. Place it inside content where your theme processes shortcodes.', 'neuroon-search'),
				'requestFailed'       => __('Request failed. Please try again.', 'neuroon-search'),
			),
		));

		ob_start();
		?>
		<div class="neuroon-integration-validator">
			<div class="neuroon-card-v2">
				<div class="neuroon-card-header-v2">
					<?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('check-circle') ); ?>
					<h3><?php esc_html_e('Integration Check', 'neuroon-search'); ?></h3>
				</div>
				<div class="neuroon-card-body-v2">
					<p class="neuroon-text-muted">
						<?php esc_html_e('Verify that the widget is properly installed on your site.', 'neuroon-search'); ?>
					</p>
					<button type="button" id="neuroon-validate-integration" class="neuroon-btn-v2 neuroon-btn-v2--secondary">
						<?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('search') ); ?>
						<?php esc_html_e('Check Integration', 'neuroon-search'); ?>
					</button>
					<div id="neuroon-validation-results" class="neuroon-hidden neuroon-mt-md">
						<div class="neuroon-validation-loading neuroon-hidden">
							<span class="spinner is-active"></span>
							<?php esc_html_e('Checking pages...', 'neuroon-search'); ?>
						</div>
						<div class="neuroon-validation-content"></div>
					</div>
				</div>
			</div>
		</div>

		<?php
		return ob_get_clean();
	}
}
