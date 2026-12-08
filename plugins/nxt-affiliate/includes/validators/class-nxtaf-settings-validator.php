<?php
/**
 * Settings validation and sanitization.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Settings_Validator
 */
class NXTAF_Settings_Validator {


	/**
	 * Sanitize a settings tab.
	 *
	 * @param  string $tab Raw tab key.
	 * @return string
	 */
	public function sanitize_tab( $tab ) {
		$allowed_tabs = array_keys( NXTAF_Config::get_settings_tabs() );
		$tab          = sanitize_key( wp_unslash( (string) $tab ) );

		if ( ! in_array( $tab, $allowed_tabs, true ) ) {
			return 'general';
		}

		return $tab;
	}

	/**
	 * Sanitize settings for storage.
	 *
	 * @param  array $raw_settings      Raw settings.
	 * @param  array $existing_settings Existing settings.
	 * @return array<string, mixed>
	 */
	public function sanitize_settings( $raw_settings, $existing_settings = array() ) {
		$settings     = wp_parse_args(
			is_array( $existing_settings ) ? $existing_settings : array(),
			NXTAF_Config::get_settings_defaults()
		);
		$raw_settings = is_array( $raw_settings ) ? $raw_settings : array();

		if ( array_key_exists( 'application_number_prefix', $raw_settings ) ) {
			$prefix                                = NXTAF_Sanitizer::clean_text( $raw_settings['application_number_prefix'] );
			$settings['application_number_prefix'] = '' !== $prefix ? $prefix : NXTAF_Config::get_settings_defaults()['application_number_prefix'];
		}

		if ( array_key_exists( 'delete_all_data_on_uninstall', $raw_settings ) ) {
			$settings['delete_all_data_on_uninstall'] = ! empty( $raw_settings['delete_all_data_on_uninstall'] ) ? 1 : 0;
		}

		if ( array_key_exists( 'login_button_url', $raw_settings ) ) {
			$settings['login_button_url'] = $this->sanitize_login_button_url( $raw_settings['login_button_url'] );
		}

		if ( array_key_exists( 'integration_rest_api_enabled', $raw_settings ) ) {
			$settings['integration_rest_api_enabled'] = ! empty( $raw_settings['integration_rest_api_enabled'] ) ? 1 : 0;
		}

		if ( array_key_exists( 'registration_access', $raw_settings ) ) {
			$settings['registration_access'] = $this->sanitize_registration_access( $raw_settings['registration_access'] );
		}

		if ( array_key_exists( 'affiliate_portal_page_id', $raw_settings ) ) {
			$settings['affiliate_portal_page_id'] = $this->sanitize_page_id( $raw_settings['affiliate_portal_page_id'] );
		}

		if ( array_key_exists( 'auto_enable_portal_on_approval', $raw_settings ) ) {
			$settings['auto_enable_portal_on_approval'] = ! empty( $raw_settings['auto_enable_portal_on_approval'] ) ? 1 : 0;
		}

		if ( array_key_exists( 'terms_conditions_page_id', $raw_settings ) ) {
			$settings['terms_conditions_page_id'] = $this->sanitize_page_id( $raw_settings['terms_conditions_page_id'] );
		}

		if ( array_key_exists( 'enable_coupon_tracking', $raw_settings ) ) {
			$settings['enable_coupon_tracking'] = ! empty( $raw_settings['enable_coupon_tracking'] ) ? 1 : 0;
		}

		if ( array_key_exists( 'store_rejected_tracking_records', $raw_settings ) ) {
			$settings['store_rejected_tracking_records'] = ! empty( $raw_settings['store_rejected_tracking_records'] ) ? 1 : 0;
		}

		if ( array_key_exists( 'winning_coupon_strategy', $raw_settings ) ) {
			$settings['winning_coupon_strategy'] = $this->sanitize_winning_coupon_strategy( $raw_settings['winning_coupon_strategy'] );
		}

		if ( array_key_exists( 'affiliate_trash_retention_days', $raw_settings ) ) {
			$settings['affiliate_trash_retention_days'] = $this->sanitize_trash_retention_days( $raw_settings['affiliate_trash_retention_days'] );
		}

		if ( array_key_exists( 'affiliate_auto_cleanup_trashed', $raw_settings ) ) {
			$settings['affiliate_auto_cleanup_trashed'] = ! empty( $raw_settings['affiliate_auto_cleanup_trashed'] ) ? 1 : 0;
		}

		if ( array_key_exists( 'enable_commission_generation', $raw_settings ) ) {
			$settings['enable_commission_generation'] = ! empty( $raw_settings['enable_commission_generation'] ) ? 1 : 0;
		}

		if ( array_key_exists( 'commission_type', $raw_settings ) ) {
			$settings['commission_type'] = $this->sanitize_commission_type( $raw_settings['commission_type'] );
		}

		if ( array_key_exists( 'commission_value', $raw_settings ) ) {
			$settings['commission_value'] = $this->sanitize_commission_value(
				$raw_settings['commission_value'],
				isset( $settings['commission_type'] ) ? $settings['commission_type'] : ''
			);
		}

		if ( array_key_exists( 'commission_base', $raw_settings ) ) {
			$settings['commission_base'] = $this->sanitize_commission_base( $raw_settings['commission_base'] );
		}

		if ( array_key_exists( 'commission_auto_approval_mode', $raw_settings ) ) {
			$settings['commission_auto_approval_mode'] = $this->sanitize_commission_auto_approval_mode( $raw_settings['commission_auto_approval_mode'] );
		}

		if ( empty( $settings['enable_coupon_tracking'] ) ) {
			$settings['store_rejected_tracking_records'] = 0;
		}

		return $settings;
	}

	/**
	 * Sanitize a page ID setting.
	 *
	 * @param  mixed $page_id Raw page ID.
	 * @return int
	 */
	protected function sanitize_page_id( $page_id ) {
		return absint( $page_id );
	}

	/**
	 * Sanitize the registration access setting.
	 *
	 * @param  mixed $access Raw access mode.
	 * @return string
	 */
	protected function sanitize_registration_access( $access ) {
		$access = sanitize_key( wp_unslash( (string) $access ) );
		$modes  = NXTAF_Config::get_registration_access_modes();

		if ( ! isset( $modes[ $access ] ) ) {
			return 'anybody';
		}

		return $access;
	}

	/**
	 * Sanitize the shared login button URL setting.
	 *
	 * Accepts a same-domain absolute URL or a root-relative path.
	 *
	 * @param  mixed $value Raw login URL value.
	 * @return string
	 */
	protected function sanitize_login_button_url( $value ) {
		if ( is_array( $value ) || is_object( $value ) ) {
			return '';
		}

		$value = trim( wp_unslash( (string) $value ) );

		if ( '' === $value ) {
			return '';
		}

		if ( '/' === substr( $value, 0, 1 ) ) {
			return esc_url_raw( $value );
		}

		$url = esc_url_raw( $value, array( 'http', 'https' ) );

		if ( '' === $url || ! wp_http_validate_url( $url ) ) {
			return '';
		}

		$site_parts  = wp_parse_url( home_url( '/' ) );
		$value_parts = wp_parse_url( $url );

		$site_host    = isset( $site_parts['host'] ) ? strtolower( (string) $site_parts['host'] ) : '';
		$value_host   = isset( $value_parts['host'] ) ? strtolower( (string) $value_parts['host'] ) : '';
		$value_scheme = isset( $value_parts['scheme'] ) ? strtolower( (string) $value_parts['scheme'] ) : '';

		if ( '' === $site_host || $site_host !== $value_host ) {
			return '';
		}

		if ( ! in_array( $value_scheme, array( 'http', 'https' ), true ) ) {
			return '';
		}

		return $url;
	}

	/**
	 * Sanitize trash retention days.
	 *
	 * @param  mixed $days Raw retention days.
	 * @return int
	 */
	protected function sanitize_trash_retention_days( $days ) {
		$days = absint( $days );

		if ( $days < 1 ) {
			return 30;
		}

		return $days;
	}

	/**
	 * Sanitize the winning coupon strategy setting.
	 *
	 * @param  mixed $strategy Raw strategy key.
	 * @return string
	 */
	protected function sanitize_winning_coupon_strategy( $strategy ) {
		$strategy   = sanitize_key( wp_unslash( (string) $strategy ) );
		$strategies = NXTAF_Config::get_tracking_winning_coupon_strategies();

		if ( ! isset( $strategies[ $strategy ] ) ) {
			return 'first_valid_affiliate_coupon';
		}

		return $strategy;
	}

	/**
	 * Sanitize the commission type setting.
	 *
	 * @param  mixed $commission_type Raw commission type.
	 * @return string
	 */
	protected function sanitize_commission_type( $commission_type ) {
		$commission_type = sanitize_key( wp_unslash( (string) $commission_type ) );
		$types           = NXTAF_Config::get_commission_types();

		if ( ! isset( $types[ $commission_type ] ) ) {
			return 'percentage';
		}

		return $commission_type;
	}

	/**
	 * Sanitize the commission value setting.
	 *
	 * @param  mixed  $commission_value Raw commission value.
	 * @param  string $commission_type  Sanitized commission type.
	 * @return string
	 */
	protected function sanitize_commission_value( $commission_value, $commission_type = '' ) {
		$commission_value = is_scalar( $commission_value ) ? (string) $commission_value : '0';
		$commission_value = preg_replace( '/[^0-9.\\-]/', '', $commission_value );
		$commission_value = is_string( $commission_value ) ? $commission_value : '0';
		$commission_value = (float) $commission_value;
		$commission_type  = sanitize_key( (string) $commission_type );

		if ( $commission_value < 0 ) {
			$commission_value = 0;
		}

		if ( 'percentage' === $commission_type && $commission_value > 100 ) {
			$commission_value = 100;
		}

		return number_format( $commission_value, 2, '.', '' );
	}

	/**
	 * Sanitize the commission base setting.
	 *
	 * @param  mixed $commission_base Raw commission base.
	 * @return string
	 */
	protected function sanitize_commission_base( $commission_base ) {
		$commission_base = sanitize_key( wp_unslash( (string) $commission_base ) );
		$bases           = NXTAF_Config::get_commission_base_options();

		if ( ! isset( $bases[ $commission_base ] ) ) {
			return 'discounted_product_subtotal_excl_shipping_tax';
		}

		return $commission_base;
	}

	/**
	 * Sanitize the commission auto-approval mode setting.
	 *
	 * @param  mixed $commission_auto_approval_mode Raw auto-approval mode.
	 * @return string
	 */
	protected function sanitize_commission_auto_approval_mode( $commission_auto_approval_mode ) {
		$commission_auto_approval_mode = sanitize_key( wp_unslash( (string) $commission_auto_approval_mode ) );
		$modes                         = NXTAF_Config::get_commission_auto_approval_modes();

		if ( ! isset( $modes[ $commission_auto_approval_mode ] ) ) {
			return 'completed_only';
		}

		return $commission_auto_approval_mode;
	}
}
