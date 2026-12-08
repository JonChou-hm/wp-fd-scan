<?php
/**
 * Settings of the plugin: the issuer basics (CNPJ, state registration, legal
 * name), stored only, and the uninstall choice.
 *
 * @package DotesFiscal
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Option "dotes_fiscal_settings".
 */
class Dotes_Fiscal_Settings {

	const OPTION = 'dotes_fiscal_settings';
	const GROUP  = 'dotes_fiscal_settings';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_filter( 'option_page_capability_' . self::GROUP, 'dotes_fiscal_capability' );
	}

	/**
	 * Default values.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults() {
		return array(
			'cnpj'        => '',
			'ie'          => '',
			'legal_name'  => '',
			'delete_data' => false,
		);
	}

	/**
	 * Registers the option.
	 */
	public static function register() {
		register_setting(
			self::GROUP,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);
	}

	/**
	 * All settings merged with the defaults.
	 *
	 * @return array<string,mixed>
	 */
	public static function get_all() {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * One setting.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::get_all();
		return $all[ $key ] ?? null;
	}

	/**
	 * Sanitizes the submitted settings.
	 *
	 * @param mixed $input Submitted values.
	 * @return array<string,mixed>
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$out   = self::defaults();

		$cnpj = dotes_fiscal_digits( $input['cnpj'] ?? '' );
		if ( '' !== $cnpj && ! dotes_fiscal_is_valid_cnpj( $cnpj ) ) {
			add_settings_error( self::OPTION, 'cnpj', __( 'The CNPJ is not valid (check the digits). It was not saved.', 'dotes-fiscal' ) );
			$cnpj = (string) self::get( 'cnpj' );
		}
		$out['cnpj'] = $cnpj;

		$ie        = strtoupper( sanitize_text_field( (string) ( $input['ie'] ?? '' ) ) );
		$out['ie'] = 'ISENTO' === $ie ? $ie : dotes_fiscal_digits( $ie );

		$out['legal_name']  = sanitize_text_field( (string) ( $input['legal_name'] ?? '' ) );
		$out['delete_data'] = ! empty( $input['delete_data'] );

		return $out;
	}
}
