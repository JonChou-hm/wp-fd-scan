<?php
/**
 * Global plugin settings with a typed schema.
 *
 * @package Webkul\SalesforceConnector
 */

namespace Webkul\SalesforceConnector\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Stored in the non-autoloaded option `wksfc_settings`.
 */
class Settings {

	const OPTION = 'wksfc_settings';

	/**
	 * Schema: key => [type, default]. Types: bool, int, string, email_list, array.
	 *
	 * @return array<string,array{0:string,1:mixed}>
	 */
	public function schema() {
		$schema = array(
			'sync_on_update'           => array( 'bool', false ),
			'delete_on_trash'          => array( 'bool', false ),
			'recreate_on_restore'      => array( 'bool', false ),
			'sync_order_notes'         => array( 'bool', false ),
			'log_retention_days'       => array( 'int', 30 ),
			'log_successful'           => array( 'bool', true ),
			'debug_mode'               => array( 'bool', false ),
			'delete_data_on_uninstall' => array( 'bool', false ),
			'product_sync_enabled'     => array( 'bool', false ),
			'product_sync_account'     => array( 'int', 0 ),
			'product_sync_on_save'     => array( 'bool', true ),
			'product_update_existing'  => array( 'bool', true ),
			'product_sync_inactive'    => array( 'bool', false ),
			'product_sync_variations'  => array( 'bool', false ),
		);

		/**
		 * Filter the settings schema. Extensions add their own keys here so they are
		 * validated and exposed through the settings REST endpoint.
		 *
		 * @since 1.0.0
		 * @param array<string,array{0:string,1:mixed}> $schema key => [type, default]. Types: bool,int,string,email_list,array.
		 */
		return (array) apply_filters( 'wksfc_settings_schema', $schema );
	}

	/**
	 * All settings merged with defaults.
	 *
	 * @return array
	 */
	public function all() {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		$out    = array();
		foreach ( $this->schema() as $key => $def ) {
			$out[ $key ] = array_key_exists( $key, $stored ) ? $this->cast( $def[0], $stored[ $key ] ) : $def[1];
		}
		return $out;
	}

	/**
	 * Single setting.
	 *
	 * @param string $key     Key.
	 * @param mixed  $default Fallback when unknown.
	 * @return mixed
	 */
	public function get( $key, $default = null ) {
		$all = $this->all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $default;
	}

	/**
	 * Update a subset of settings (unknown keys are ignored).
	 *
	 * @param array $values Values.
	 * @return array Saved settings.
	 */
	public function update( array $values ) {
		$schema  = $this->schema();
		$current = get_option( self::OPTION, array() );
		$current = is_array( $current ) ? $current : array();
		foreach ( $values as $key => $value ) {
			if ( isset( $schema[ $key ] ) ) {
				$current[ $key ] = $this->cast( $schema[ $key ][0], $value );
			}
		}
		update_option( self::OPTION, $current, false );

		/**
		 * Fires after settings were saved.
		 *
		 * @since 1.0.0
		 * @param array $settings All settings.
		 */
		do_action( 'wksfc_settings_saved', $this->all() );
		return $this->all();
	}

	/**
	 * Cast / sanitize.
	 *
	 * @param string $type  Type.
	 * @param mixed  $value Value.
	 * @return mixed
	 */
	private function cast( $type, $value ) {
		switch ( $type ) {
			case 'bool':
				return rest_sanitize_boolean( $value );
			case 'int':
				return max( 0, (int) $value );
			case 'email_list':
				$emails = array_filter( array_map( 'sanitize_email', array_map( 'trim', explode( ',', (string) $value ) ) ) );
				return implode( ', ', $emails );
			case 'array':
				return is_array( $value ) ? map_deep( $value, 'sanitize_text_field' ) : array();
			default:
				return sanitize_text_field( (string) $value );
		}
	}
}
