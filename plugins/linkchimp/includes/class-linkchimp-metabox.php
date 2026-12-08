<?php
/**
 * Editor Metabox Class for LinkChimp
 *
 * Displays internal link suggestions inside the Post Editor sidebar in real-time.
 *
 * @package           LinkChimp
 * @subpackage        LinkChimp/includes
 * @author            Chimpjar <support@chimpjar.com>
 * @license           GPL-2.0+
 * @link              https://chimpjar.com
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class LinkChimp_Metabox
 */
class LinkChimp_Metabox {

	/**
	 * Initialize the class and register hooks.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		add_action( 'add_meta_boxes', array( $this, 'add_linkchimp_metabox' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_editor_assets' ) );
	}

	/**
	 * Register metabox for posts and pages.
	 *
	 * @since 1.0.0
	 */
	public function add_linkchimp_metabox() {
		$screens = array( 'post', 'page' );

		foreach ( $screens as $screen ) {
			add_meta_box(
				'linkchimp_suggestions_metabox',
				esc_html__( 'LinkChimp – Live Link Suggestions', 'linkchimp' ),
				array( $this, 'render_metabox_content' ),
				$screen,
				'side',
				'default'
			);
		}
	}

	/**
	 * Enqueue JS script for real-time live scanning in editor.
	 *
	 * @since 1.0.0
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_editor_assets( $hook ) {
		if ( 'post.php' !== $hook && 'post-new.php' !== $hook ) {
			return;
		}

		wp_enqueue_script(
			'linkchimp-editor-js',
			LINKCHIMP_URL . 'assets/js/editor.js',
			array( 'jquery' ),
			LINKCHIMP_VERSION,
			true
		);

		// Pass DB Keywords to JavaScript safely
		$keywords = LinkChimp_DB::get_all_keywords();
		wp_localize_script(
			'linkchimp-editor-js',
			'linkchimpEditorData',
			array(
				'keywords' => ! empty( $keywords ) ? $keywords : array(),
				'i18n'     => array(
					'found'     => esc_html__( 'Matching Keywords Found Live:', 'linkchimp' ),
					'not_found' => esc_html__( 'No keyword matches found in this draft yet.', 'linkchimp' ),
				),
			)
		);
	}

	/**
	 * Render the metabox HTML container.
	 *
	 * @since 1.0.0
	 * @param WP_Post $post Current post object.
	 */
	public function render_metabox_content( $post ) {
		echo '<div id="linkchimp-live-matches">';
		echo '<p style="color:#666;">' . esc_html__( 'Scanning draft content live...', 'linkchimp' ) . '</p>';
		echo '</div>';
	}
}

new LinkChimp_Metabox();