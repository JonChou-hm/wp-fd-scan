<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Quickout_Gutenberg {

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_blocks' ) );
	}

	public static function register_blocks() {
		$blocks_dir = QUICKOUT_PATH . 'builders/gutenberg/blocks/';
		$blocks_url = QUICKOUT_URL . 'builders/gutenberg/blocks/';

		$deps = array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' );

		wp_register_script(
			'quickout-checkout-form-editor',
			$blocks_url . 'checkout-form/index.js',
			$deps,
			QUICKOUT_VERSION,
			true
		);

		wp_register_script(
			'quickout-next-step-button-editor',
			$blocks_url . 'next-step-button/index.js',
			$deps,
			QUICKOUT_VERSION,
			true
		);

		wp_register_script(
			'quickout-product-buybox-editor',
			$blocks_url . 'product-buybox/index.js',
			array( 'wp-blocks', 'wp-element', 'wp-i18n' ),
			QUICKOUT_VERSION,
			true
		);

		register_block_type( $blocks_dir . 'checkout-form' );
		register_block_type( $blocks_dir . 'next-step-button' );
		register_block_type( $blocks_dir . 'product-buybox' );
	}
}
