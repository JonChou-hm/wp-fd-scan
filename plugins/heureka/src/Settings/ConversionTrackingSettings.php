<?php

namespace Heureka\Settings;

use Heureka\Abstracts\AbstractSettings;
use Heureka\Settings;

class ConversionTrackingSettings extends AbstractSettings {

	const INPUT_OPTOUT_NAME = 'wpify_woo_heureka_optout';

	public function setup() {
		if ( ! $this->settings_repository->is_feature_enabled( GeneralSettings::FEATURE_CONVERSION_TRACKING ) ) {
			return;
		}
		add_action( 'init', array( $this, 'register_settings' ) );
	}

	public function register_settings() {
		$items = array(
			array(
				'id'          => 'api_key',
				'type'        => 'text',
				'label'       => __( 'Public key for conversions', 'heureka' ),
				'description' => sprintf( __( 'Enter the public key for the conversion measurement code can be found in the <a href="%s" target="_blank">Heureka administration</a>', 'heureka' ), __( 'https://sluzby.heureka.cz/obchody/mereni-konverzi/', 'heureka' ) ),
			),
			array(
				'id'          => 'country',
				'type'        => 'select',
				'options'     => [
					[
						'label' => 'CZ',
						'value' => 'cz',
					],
					[
						'label' => 'SK',
						'value' => 'sk',
					],
				],
				'label'       => __( 'Country', 'heureka' ),
				'description' => __( 'Select country for tracking', 'heureka' ),
				'default'     => 'cz',
			),
		);

		$this->create_woocommerce_settings(
			array(
				'section_id'  => Settings::SECTION_CONVERSION_TRACKING,
				'label'       => __( 'Conversion tracking', 'heureka' ),
				'description' => __( 'Configure Heureka conversion tracking on the thank-you page (OCM SDK).', 'heureka' ),
				'items'       => $items,
			)
		);
	}
}
