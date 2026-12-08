<?php
if (!defined('ABSPATH')) {
	exit;
}

class Neuroon_Status_Labels {

	public static function rejected_line($reason) {
		$labels = array(
			'productNotFound'            => __('Rejected lines: product not found in the shop', 'neuroon-search'),
			'searchlogNotFound'          => __('Rejected lines: search not found', 'neuroon-search'),
			'searchlogidInvalid'         => __('Rejected lines: invalid search identifier', 'neuroon-search'),
			'search_log_productNotFound' => __('Rejected lines: product not found in the search', 'neuroon-search'),
			'unreported'                 => __('Rejected lines: reason not reported by Neuroon', 'neuroon-search'),
			'other'                      => __('Rejected lines: other reason', 'neuroon-search'),
		);

		return isset($labels[$reason]) ? $labels[$reason] : (string) $reason;
	}

	public static function signal_channel($channel) {
		$labels = array(
			'cookie'     => __('Attribution cookie', 'neuroon-search'),
			'meta'       => __('Order metadata', 'neuroon-search'),
			'session'    => __('Store session', 'neuroon-search'),
			'post_field' => __('Checkout form field', 'neuroon-search'),
			'store_api'  => __('Store API (blocks)', 'neuroon-search'),
		);

		return isset($labels[$channel]) ? $labels[$channel] : (string) $channel;
	}

	public static function percent($rate) {
		return sprintf(
			/* translators: %s: rate as a number, with the locale's decimal separator, e.g. 61.1 */
			__('%s%%', 'neuroon-search'),
			number_format_i18n(round($rate * 100, 1), 1)
		);
	}
}
