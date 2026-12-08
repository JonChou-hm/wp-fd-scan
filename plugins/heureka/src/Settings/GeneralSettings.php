<?php

namespace Heureka\Settings;

use Heureka\Abstracts\AbstractSettings;
use Heureka\Settings;

class GeneralSettings extends AbstractSettings {
	const FEATURE_FEEDS = 'feeds';
	const FEATURE_MARKETPLACE = 'marketplace';
	const FEATURE_CUSTOMERS_VERIFIED = 'customers_verified';
	const FEATURE_CONVERSION_TRACKING = 'conversion_tracking';

	public function setup() {
		add_action( 'init', array( $this, 'register_settings' ) );
	}

	public function register_settings() {
		$items = array(
			array(
				'label'   => __( 'Enabled features', 'heureka' ),
				'id'      => 'enabled_features',
				'type'    => 'multi_toggle',
				'options' => [
					[
						'label' => __( 'Feeds', 'heureka' ),
						'value' => self::FEATURE_FEEDS,
					],
					[
						'label' => __( 'Marketplace', 'heureka' ),
						'value' => self::FEATURE_MARKETPLACE,
					],
					[
						'label' => __( 'Verified by customers', 'heureka' ),
						'value' => self::FEATURE_CUSTOMERS_VERIFIED,
					],
					[
						'label' => __( 'Conversion tracking', 'heureka' ),
						'value' => self::FEATURE_CONVERSION_TRACKING,
					],
				],
			),
		);

		$this->create_woocommerce_settings(
			array(
				'section_id'  => Settings::SECTION_GENERAL,
				'label'       => __( 'General settings', 'heureka' ),
				'description' => __( 'Enable or disable Heureka features for this store.', 'heureka' ),
				'items'       => $items,
			)
		);
	}
}
