<?php
/**
 * Dynamic Gutenberg block registration.
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the SobiForms contact block.
 */
class Sobiforms_Block {

	/**
	 * Editor script handle.
	 */
	const EDITOR_SCRIPT = 'sobiforms-block-editor';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_filter( 'block_categories_all', array( __CLASS__, 'register_category' ), 10, 2 );
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'enqueue_editor_assets' ) );
	}

	/**
	 * @param array[] $categories Block categories.
	 * @return array[]
	 */
	public static function register_category( $categories ) {
		$categories[] = array(
			'slug'  => 'sobiforms',
			'title' => Sobiforms_Branding::get_display_name(),
			'icon'  => null);
		return $categories;
	}

	/**
	 * Register block type.
	 */
	public static function register() {
		wp_register_script(
			self::EDITOR_SCRIPT,
			SOBIFORMS_URL . 'blocks/sobiforms-contact/editor.js',
			array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-i18n' ),
			SOBIFORMS_VERSION,
			true
		);

		$display_name = Sobiforms_Branding::get_display_name();
		$keywords     = array( 'sobiforms', 'contact', 'email', 'formulaire' );
		if ( Sobiforms_Branding::has_custom_name() ) {
			$keywords[] = strtolower( $display_name );
		} else {
			$keywords[] = 'sobi forms';
		}

		register_block_type(
			'sobiforms/contact',
			array(
				'api_version'     => 3,
				'title'           => $display_name,
				'description'     => Sobiforms_Branding::get_block_description(),
				'category'        => 'sobiforms',
				'icon'            => 'email-alt',
				'keywords'        => $keywords,
				'attributes'      => array(
					'formId' => array(
						'type'    => 'number',
						'default' => 0)),
				'supports'        => array(
					'html'     => false,
					'multiple' => true),
				'editor_script'   => self::EDITOR_SCRIPT,
				'render_callback' => array( 'Sobiforms_Form_Renderer', 'render_block' ))
		);
	}

	/**
	 * Pass forms list to block editor script.
	 */
	public static function enqueue_editor_assets() {
		if ( ! wp_script_is( self::EDITOR_SCRIPT, 'registered' ) ) {
			return;
		}

		$forms = Sobiforms_Form_Repository::get_all_light();
		$list  = array();

		foreach ( $forms as $form ) {
			$list[] = array(
				'id'    => (int) $form['id'],
				'title' => $form['title']);
		}

		$display_name = Sobiforms_Branding::get_display_name();
		$keywords     = array( 'sobiforms', 'contact', 'email', 'formulaire' );
		if ( Sobiforms_Branding::has_custom_name() ) {
			$keywords[] = strtolower( $display_name );
		} else {
			$keywords[] = 'sobi forms';
		}

		wp_localize_script(
			self::EDITOR_SCRIPT,
			'sobiformsBlockForms',
			array( 'forms' => $list )
		);

		wp_localize_script(
			self::EDITOR_SCRIPT,
			'sobiformsBlockBranding',
			array(
				'displayName' => $display_name,
				'description' => Sobiforms_Branding::get_block_description(),
				'fieldLabel'  => Sobiforms_Branding::get_block_field_label(),
				'keywords'    => $keywords,
			)
		);
	}
}
