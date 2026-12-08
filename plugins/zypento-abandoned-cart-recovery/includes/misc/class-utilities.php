<?php
/**
 * The file that defines the core plugin class
 *
 * @link       http://zypento.com
 * @since      1.0.0
 *
 * @package    zypento
 * @subpackage zypento/includes
 */

namespace Zypento_Abandoned_Cart\Misc;

/**
 * The core plugin class.
 *
 * @since      1.0.0
 * @package    zypento
 * @subpackage zypento/includes
 * @author     Zypento <dev@zypento.com>
 */
class Utilities {

	/**
	 * Retrieves the data center and API key from the settings.
	 *
	 * @param array $settings The settings array containing the API key.
	 * @return array|false An array with 'dc' and 'key' if successful, false otherwise.
	 */
	public function get_key( $settings ) {

		if ( ! array_key_exists( 'api', $settings ) || ! is_string( $settings['api'] ) || '' === $settings['api'] ) {
			return false;
		}

		preg_match( '/-([a-zA-Z0-9]+)$/', $settings['api'], $matches );
		return array(
			'dc'  => $matches[1],
			'key' => $settings['api'],
		);

	}

	/**
	 * Retrieves the Mailchimp settings.
	 *
	 * @return array|false The settings array if successful, false otherwise.
	 */
	public function get_options() {

		global $zypento_ac_objects;

		$settings = $zypento_ac_objects['admin']->get_settings();

		$options = get_option( 'zypento_settings', array() );

		foreach ( $settings as $setting => $setting_data ) {

			if ( ! array_key_exists( $setting, $options ) || '' === $options[ $setting ] ) {
				return false;
			}
		}

		return $options;

	}

	/**
	 * Generates a random alphanumeric key of the specified length.
	 *
	 * @param int $length The length of the random key. Default is 16.
	 * @return string The generated random key.
	 */
	public function random_key( $length = 16 ) {

		$characters        = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
		$characters_length = strlen( $characters );
		$random_key        = '';

		for ( $i = 0; $i < $length; $i++ ) {
			$random_key .= $characters[ random_int( 0, $characters_length - 1 ) ];
		}

		return $random_key;

	}

	/**
	 * Retrieves API keys from the options or transient cache.
	 *
	 * @return array|false An array containing 'business_id' and 'api_key' if both are available, false otherwise.
	 */
	public function get_api_keys() {

		$transient_name = 'zypento_api_keys';

		$transient_value = get_transient( $transient_name );

		if ( false !== $transient_value ) {
			return $transient_value;
		}

		$options = get_option( 'zypento_settings', array() );

		$api_keys = array();
		if ( array_key_exists( 'business_id', $options ) && '' !== $options['business_id'] ) {
			$api_keys['business_id'] = $options['business_id'];
		}
		if ( array_key_exists( 'api_key', $options ) && '' !== $options['api_key'] ) {
			$api_keys['api_key'] = $options['api_key'];
		}

		if ( 2 === count( $api_keys ) ) {

			set_transient( $transient_name, $api_keys );
			return $api_keys;

		}

		return false;

	}





}
