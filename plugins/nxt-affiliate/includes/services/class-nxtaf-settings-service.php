<?php
/**
 * Plugin settings business logic.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Settings_Service
 */
class NXTAF_Settings_Service {


	/**
	 * Settings validator.
	 *
	 * @var NXTAF_Settings_Validator
	 */
	protected $validator;

	/**
	 * Email settings validator.
	 *
	 * @var NXTAF_Email_Settings_Validator|null
	 */
	protected $email_settings_validator;

	/**
	 * Notification registry.
	 *
	 * @var NXTAF_Notification_Registry|null
	 */
	protected $notification_registry;

	/**
	 * Constructor.
	 *
	 * @param NXTAF_Settings_Validator       $validator                Settings validator.
	 * @param NXTAF_Email_Settings_Validator $email_settings_validator Email settings validator.
	 * @param NXTAF_Notification_Registry    $notification_registry    Notification registry.
	 */
	public function __construct( $validator, $email_settings_validator = null, $notification_registry = null ) {
		$this->validator                = $validator;
		$this->email_settings_validator = $email_settings_validator;
		$this->notification_registry    = $notification_registry;
	}

	/**
	 * Get merged settings.
	 *
	 * @return array<string, mixed>
	 */
	public function get_settings() {
		$settings = NXTAF_Config::get_settings();

		if ( $this->notification_registry instanceof NXTAF_Notification_Registry ) {
			$settings = $this->notification_registry->merge_email_settings( $settings );
		}

		return $settings;
	}

	/**
	 * Get the active settings tab.
	 *
	 * @param  string $tab Raw tab key.
	 * @return string
	 */
	public function get_active_tab( $tab ) {
		return $this->validator->sanitize_tab( $tab );
	}

	/**
	 * Save settings for the current tab.
	 *
	 * @param  string $tab          Active tab.
	 * @param  array  $raw_settings Raw settings payload.
	 * @return array<string, mixed>
	 */
	public function save_settings( $tab, $raw_settings ) {
		$tab      = $this->get_active_tab( $tab );
		$settings = $this->get_settings();

		switch ( $tab ) {
			case 'general':
			case 'registration':
			case 'tracking':
			case 'commissions':
			case 'affiliate_management':
				$settings = $this->validator->sanitize_settings( $raw_settings, $settings );
				break;
			case 'email':
				if ( $this->email_settings_validator instanceof NXTAF_Email_Settings_Validator && $this->notification_registry instanceof NXTAF_Notification_Registry ) {
					$settings = $this->email_settings_validator->sanitize_settings( $raw_settings, $settings, $this->notification_registry );
				}
				break;
			default:
				$settings = $this->validator->sanitize_settings( $raw_settings, $settings );
				break;
		}

		$settings = $this->normalize_settings_relations( $settings );

		update_option( NXTAF_Config::get_settings_option_name(), $settings, false );

		return $settings;
	}

	/**
	 * Persist shared settings outside the standard tab-save workflow.
	 *
	 * This keeps Free as the owner of the shared settings option while still
	 * allowing trusted add-ons to save their own keys through one wrapper.
	 *
	 * @param  array  $raw_settings Raw settings payload.
	 * @param  string $mode         Merge mode: patch or replace.
	 * @return array<string, mixed>
	 */
	public function persist_settings( $raw_settings, $mode = 'patch' ) {
		$raw_settings = is_array( $raw_settings ) ? $raw_settings : array();
		$mode         = 'replace' === sanitize_key( (string) $mode ) ? 'replace' : 'patch';
		$stored       = get_option( NXTAF_Config::get_settings_option_name(), array() );
		$stored       = is_array( $stored ) ? $stored : array();
		$settings     = 'replace' === $mode ? $raw_settings : array_replace_recursive( $stored, $raw_settings );
		$settings     = $this->normalize_settings_relations( $settings );

		update_option( NXTAF_Config::get_settings_option_name(), $settings, false );

		return $this->get_settings();
	}

	/**
	 * Normalize settings values that depend on WordPress state.
	 *
	 * @param  array $settings Sanitized settings.
	 * @return array<string, mixed>
	 */
	protected function normalize_settings_relations( $settings ) {
		$settings                             = is_array( $settings ) ? $settings : array();
		$settings['terms_conditions_page_id'] = $this->normalize_page_setting( isset( $settings['terms_conditions_page_id'] ) ? $settings['terms_conditions_page_id'] : 0 );
		$settings['affiliate_portal_page_id'] = $this->normalize_page_setting( isset( $settings['affiliate_portal_page_id'] ) ? $settings['affiliate_portal_page_id'] : 0 );

		unset( $settings['initial_commission_status'] );

		return wp_parse_args( $settings, NXTAF_Config::get_settings_defaults() );
	}

	/**
	 * Normalize a page setting to a published page ID or zero.
	 *
	 * @param  mixed $page_id Raw page ID.
	 * @return int
	 */
	protected function normalize_page_setting( $page_id ) {
		$page_id = absint( $page_id );

		if ( $page_id < 1 ) {
			return 0;
		}

		$page = get_post( $page_id );

		if ( ! $page || 'page' !== $page->post_type ) {
			return 0;
		}

		return $page_id;
	}
}
