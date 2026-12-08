<?php
/**
 * Created by PhpStorm.
 * User: Villatheme-Thanh
 * Date: 04-05-19
 * Time: 2:55 PM
 */

namespace WooVR;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Intentional wvr_ / WVR_ / WooVR prefixes.

class Data {

	protected static $instance = null;
	protected $options;

	private function __construct() {
		$this->get_params();
	}

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	protected $default_data = array(
		'cmt_frontend'            => array(
			'Good quality.',
			'The product is firmly packed.',
			'Good service.',
			'Very well worth the money.',
			'Very fast delivery.',
		),
		'auto_rating'             => 0,
		'auto_fill_review'        => 'Good quality.',
		'canned_style_desktop'    => 'select',
		'canned_style_mobile'     => 'slide',
		'canned_text_color'       => '#000000',
		'canned_bg_color'         => '#dddddd',
		'canned_text_hover_color' => '#ffffff',
		'canned_hover_color'      => '#ff0000',
		'show_canned'             => 0,
		'show_purchased_label'    => 0,
		'purchased_label_icon'    => 'e900',
		'purchased_icon_color'    => '#000000',
		'purchased_text_color'    => '#000000',
		'purchased_bg_color'      => '#eeeeee',
		'custom_css'              => '',
	);

	public static function get_icons() {
		return array(
			'no_icon' => 'wvr-icon-no-icon',
			'e900'    => 'wvr-icon-shopping-bag',
			'e902'    => 'wvr-icon-cart-arrow-down',
			'e93f'    => 'wvr-icon-credit-card',
			'e903'    => 'wvr-icon-currency-dollar',
			'e904'    => 'wvr-icon-location-shopping',
		);
	}

	public function get_params() {
		$option = get_option( WVR_OPTION, array() );
		if ( ! is_array( $option ) ) {
			$option = array();
		}

		$data          = apply_filters( 'wvr_default_data', $this->default_data );
		$this->options = wp_parse_args( $option, is_array( $data ) ? $data : $this->default_data );

		return $this->options;
	}

	public function get_param( $option ) {
		return $this->options[ $option ] ?? '';
	}

	public static function is_enabled( $value ) {
		return in_array( $value, array( '1', 1, true, 'yes', 'on' ), true );
	}
}
