<?php
/**
 * Elementor editor integration: assets, modal markup and AJAX actions.
 *
 * @package OgnividLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Elementor\Core\Common\Modules\Ajax\Module as Ajax;

/**
 * Adds the OGNIVID button and template modal to the Elementor editor.
 */
final class Ognivid_Lib_Library {

	/**
	 * Remote template source.
	 *
	 * @var Ognivid_Lib_Source|null
	 */
	private static $source = null;

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'elementor/editor/after_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'elementor/editor/footer', array( __CLASS__, 'print_templates' ) );
		add_action( 'elementor/ajax/register_actions', array( __CLASS__, 'register_ajax' ) );
		add_action( 'elementor/preview/enqueue_styles', array( __CLASS__, 'enqueue_preview' ) );
	}

	/**
	 * Shared source instance.
	 *
	 * @return Ognivid_Lib_Source
	 */
	private static function source() {
		if ( null === self::$source ) {
			self::$source = new Ognivid_Lib_Source();
		}
		return self::$source;
	}

	/**
	 * Editor scripts, styles and strings.
	 */
	public static function enqueue() {
		wp_enqueue_style( 'ognivid-lib-editor', OGNIVID_LIB_URL . 'assets/editor.css', array( 'elementor-editor' ), OGNIVID_LIB_VERSION );
		wp_enqueue_script( 'ognivid-lib-editor', OGNIVID_LIB_URL . 'assets/editor.js', array( 'elementor-editor', 'jquery', 'underscore' ), OGNIVID_LIB_VERSION, true );
		wp_localize_script(
			'ognivid-lib-editor',
			'OgnividLibConfig',
			array(
				'licensed'   => Ognivid_Lib_License::is_valid(),
				'licenseUrl' => Ognivid_Lib_License::page_url(),
				'storeUrl'   => OGNIVID_LIB_STORE_URL,
				'logoUrl'    => OGNIVID_LIB_URL . 'assets/ognivid-logo.png',
				'i18n'       => array(
					'title'       => 'OGNIVID Library',
					'all'         => __( 'All', 'ognivid-library' ),
					'free'        => __( 'Free', 'ognivid-library' ),
					'pro'         => __( 'Pro', 'ognivid-library' ),
					'search'      => __( 'Search templates…', 'ognivid-library' ),
					'insert'      => __( 'Insert', 'ognivid-library' ),
					'preview'     => __( 'Preview', 'ognivid-library' ),
					'livePreview' => __( 'Open live preview', 'ognivid-library' ),
					'previewNote' => __( 'The live preview opens on assets.ognivid.com in a new tab.', 'ognivid-library' ),
					'back'        => __( 'Back to library', 'ognivid-library' ),
					'sync'        => __( 'Reload library', 'ognivid-library' ),
					'loading'     => __( 'Loading…', 'ognivid-library' ),
					'empty'       => __( 'No templates in this category yet.', 'ognivid-library' ),
					'noResults'   => __( 'No templates match your search.', 'ognivid-library' ),
					'serverError' => __( 'The library could not be loaded. Please try reloading in a moment.', 'ognivid-library' ),
					'needLicense' => __( 'Free templates can be inserted right away. Activate a license key to unlock Pro templates.', 'ognivid-library' ),
					'proLocked'   => __( 'This is a Pro template. Activate a license key to insert it.', 'ognivid-library' ),
					'activate'    => __( 'Activate license', 'ognivid-library' ),
					'getLicense'  => __( 'Get a license', 'ognivid-library' ),
					'errorTitle'  => __( 'The template could not be inserted', 'ognivid-library' ),
					'addButton'   => __( 'Add OGNIVID template', 'ognivid-library' ),
					/* translators: %d: number of templates */
					'count'       => __( '%d templates', 'ognivid-library' ),
				),
			)
		);
	}

	/**
	 * Button styles inside the Elementor editor canvas.
	 */
	public static function enqueue_preview() {
		wp_enqueue_style( 'ognivid-lib-preview', OGNIVID_LIB_URL . 'assets/preview.css', array(), OGNIVID_LIB_VERSION );
	}

	/**
	 * Print the modal markup.
	 */
	public static function print_templates() {
		include OGNIVID_LIB_DIR . 'templates/editor-templates.php';
	}

	/**
	 * Register Elementor AJAX actions.
	 *
	 * @param Ajax $ajax Elementor AJAX module.
	 */
	public static function register_ajax( Ajax $ajax ) {
		$ajax->register_ajax_action( 'ognivid_lib_get_library', array( __CLASS__, 'ajax_library' ) );
		$ajax->register_ajax_action( 'ognivid_lib_get_template', array( __CLASS__, 'ajax_template' ) );
	}

	/**
	 * Check permissions and switch Elementor to the edited post.
	 *
	 * @param array $data Request data.
	 * @throws \Exception When access is denied.
	 */
	private static function switch_post( $data ) {
		if ( ! current_user_can( 'edit_posts' ) ) {
			throw new \Exception( esc_html__( 'Access denied.', 'ognivid-library' ) );
		}
		if ( ! empty( $data['editor_post_id'] ) ) {
			$post_id = absint( $data['editor_post_id'] );
			if ( ! get_post( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
				throw new \Exception( esc_html__( 'Page not found.', 'ognivid-library' ) );
			}
			\Elementor\Plugin::instance()->db->switch_to_post( $post_id );
		}
	}

	/**
	 * AJAX: template list.
	 *
	 * @param array $data Request data.
	 * @return array
	 */
	public static function ajax_library( $data ) {
		self::switch_post( $data );
		$library = Ognivid_Lib_Source::get_library_data( ! empty( $data['sync'] ) );
		return array(
			'templates'  => $library['templates'],
			'categories' => $library['categories'],
			'error'      => ! empty( $library['error'] ),
			'licensed'   => Ognivid_Lib_License::is_valid(),
		);
	}

	/**
	 * AJAX: template content.
	 *
	 * @param array $data Request data.
	 * @return array
	 * @throws \Exception When the template ID is missing.
	 */
	public static function ajax_template( $data ) {
		self::switch_post( $data );
		if ( empty( $data['template_id'] ) ) {
			throw new \Exception( esc_html__( 'Missing template ID.', 'ognivid-library' ) );
		}
		return self::source()->get_data( $data );
	}
}
