<?php

namespace Heureka\Settings;

use Heureka\Abstracts\AbstractSettings;
use Heureka\Settings;

class CustomerVerifiedSettings extends AbstractSettings {

	const INPUT_OPTOUT_NAME = 'heureka_optout';

	public function setup() {
		if ( ! $this->settings_repository->is_feature_enabled( GeneralSettings::FEATURE_CUSTOMERS_VERIFIED ) ) {
			return;
		}
		add_action( 'init', array( $this, 'register_settings' ) );
	}

	public function register_settings() {
		$items = array(
			array(
				'id'          => 'country',
				'type'        => 'select',
				'label'       => __( 'Country', 'heureka' ),
				'description' => __( 'Select country', 'heureka' ),
				'default'     => 'CZ',
				'options'     => array(
					array(
						'label' => __( 'Heureka CZ', 'heureka' ),
						'value' => 'CZ',
					),
					array(
						'label' => __( 'Heureka SK', 'heureka' ),
						'value' => 'SK',
					),
				),
			),
			array(
				'id'          => 'api_key',
				'type'        => 'text',
				'label'       => __( 'Secret Key', 'heureka' ),
				'description' => sprintf( __( 'Enter the Secret Key for Verified Customers can be found in the <a href="%s" target="_blank">Verified Customers settings</a>', 'heureka' ), __( 'https://sluzby.heureka.cz/n/sluzby/certifikat-spokojenosti/', 'heureka' ) ),
			),
			array(
				'id'          => 'enable_optout',
				'type'        => 'toggle',
				'label'       => __( 'Enable Opt-Out', 'heureka' ),
				'description' => __( 'Check if you want to enable opt out on the checkout', 'heureka' ),
				'default'     => false,
			),
			array(
				'id'          => 'optin_mode',
				'type'        => 'toggle',
				'label'       => __( 'Use Opt-In instead of Opt-Out', 'heureka' ),
				'description' => __( 'Switch the logic to require explicit customer consent (GDPR friendly). The checkbox has to be ticked for the order to be sent to Heureka.', 'heureka' ),
				'default'     => false,
			),
			array(
				'id'          => 'enable_optout_text',
				'type'        => 'text',
				'label'       => __( 'Opt-Out Text', 'heureka' ),
				'description' => __( 'Enter the text of the Opt-out checkbox to refuse the questionnaire. Default text: ', 'heureka' ) .
				                 __( "I don't want to receive survey from Heureka ověřeno zákazníky", 'heureka' ),
				'default'     => __( "I don't want to receive survey from Heureka ověřeno zákazníky", 'heureka' ),
			),
			array(
				'id'          => 'widget_enabled',
				'type'        => 'toggle',
				'label'       => __( 'Enable Certification Widget', 'heureka' ),
				'description' => __( 'Check if you want to enable certification widget.', 'heureka' ),
				'default'     => false,
			),
			array(
				'id'          => 'widget_code',
				'type'        => 'code',
				'label'       => __( 'Certification widget code', 'heureka' ),
				'description' => __( 'Copy the HTML code from your Heureka account.', 'heureka' ),
			),
			array(
				'id'          => 'send_async',
				'type'        => 'toggle',
				'label'       => __( 'Send asynchronously', 'heureka' ),
				'description' => __( 'By default the order is sent to Heureka synchronously, which is required. Under some circumstances this can cause issues - toggle on if you want to schedule the event and send it asynchronously.', 'heureka' ),
				'default'     => false,
			),
		);

		$this->create_woocommerce_settings(
			array(
				'section_id'  => Settings::SECTION_CUSTOMER_VERIFIED,
				'label'       => __( 'Customer verified', 'heureka' ),
				'description' => __( 'Configure Heureka Verified by Customers — questionnaire, opt-out and certification widget.', 'heureka' ),
				'items'       => $items,
			)
		);
	}
}
