<?php
namespace WooTrendyolSync;

/**
 * Feature list. Every feature in this plugin is fully available to every user.
 * is_pro() only reports whether the separate Pro add-on (a different plugin with its
 * own code) is active, so the settings screen can hide the add-on notice.
 */
class Features {
	const STOCK_SYNC = 'stock_sync';
	const PRICE_SYNC = 'price_sync';
	const FAST_CRON  = 'fast_cron';

	/** @var bool */
	private $pro;

	public function __construct( $pro ) {
		$this->pro = (bool) $pro;
	}

	public function is_pro() {
		return $this->pro;
	}

	public function enabled( $feature ) {
		return true;
	}
}
