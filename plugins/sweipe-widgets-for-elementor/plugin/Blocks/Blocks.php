<?php
/**
 * Blocks manager — the Gutenberg twins of the Elementor widgets.
 *
 * Registration only: each block folder carries a block.json whose attributes mirror
 * the widget's control keys, and a render.php that calls the same Render\* class the
 * widget calls (plus inline_styles() for the styling Elementor's `selectors` would
 * otherwise generate). One edit script serves every Sweipe block — the inspector UI
 * is generated from the schema in plugin/Blocks/editor.js, so a new block is a
 * block.json + a render.php + a schema entry.
 *
 * A site with neither Elementor nor Gutenberg-theme tooling still gets the widget CSS,
 * because the style handle is registered here and declared as the block's `style`.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Blocks;

defined( 'ABSPATH' ) || exit;

/**
 * Class Blocks
 */
class Blocks {

	/**
	 * Shared editor script handle.
	 */
	private const EDITOR_HANDLE = 'sweipe-blocks-editor';

	/**
	 * Block folder slug => widget stylesheet, relative to the plugin root.
	 *
	 * The stylesheets are the same files the Elementor widgets enqueue, so both
	 * editors render from one CSS source.
	 *
	 * @var array<string,string>
	 */
	private const STYLES = array(
		'stats'          => 'assets/css/elementor/stats.css',
		'call-to-action' => 'assets/css/elementor/call-to-action.css',
		'meta-row'       => 'assets/css/elementor/meta-row.css',
		'switches'       => 'assets/css/elementor/switches.css',
		'blockquote'     => 'assets/css/elementor/blockquote.css',
		'share-buttons'  => 'assets/css/elementor/share-buttons.css',
	);

	/**
	 * Hook registration.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'init', array( __CLASS__, 'register_blocks' ) );
		add_filter( 'block_categories_all', array( __CLASS__, 'register_category' ) );
	}

	/**
	 * Add the Sweipe block category.
	 *
	 * @param array<int,array<string,mixed>> $categories Registered categories.
	 * @return array<int,array<string,mixed>>
	 */
	public static function register_category( array $categories ): array {
		array_unshift(
			$categories,
			array(
				'slug'  => 'sweipe',
				'title' => esc_html__( 'Sweipe', 'sweipe-widgets-for-elementor' ),
				'icon'  => null,
			)
		);

		return $categories;
	}

	/**
	 * Register the editor script and every block folder.
	 *
	 * @return void
	 */
	public static function register_blocks(): void {
		self::register_editor_script();

		foreach ( self::STYLES as $slug => $stylesheet ) {
			$dir = __DIR__ . '/' . $slug;

			if ( ! file_exists( $dir . '/block.json' ) ) {
				continue;
			}

			$handle = 'sweipe-block-' . $slug;
			wp_register_style( $handle, SWEIPE_WIDGETS_URL . $stylesheet, array(), SWEIPE_WIDGETS_VERSION );

			register_block_type(
				$dir,
				array(
					'style'         => $handle,
					'editor_script' => self::EDITOR_HANDLE,
				)
			);
		}
	}

	/**
	 * Register the shared editor script.
	 *
	 * Hand-written (no build step): the inspector is schema-driven, so the file is
	 * small enough to read and keeps working without the Vite pipeline in the loop.
	 *
	 * @return void
	 */
	private static function register_editor_script(): void {
		wp_register_script(
			self::EDITOR_HANDLE,
			SWEIPE_WIDGETS_URL . 'plugin/Blocks/editor.js',
			array(
				'wp-blocks',
				'wp-element',
				'wp-components',
				'wp-block-editor',
				'wp-i18n',
				'wp-server-side-render',
				'wp-api-fetch',
			),
			SWEIPE_WIDGETS_VERSION,
			true
		);
	}
}
