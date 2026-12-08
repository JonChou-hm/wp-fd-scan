<?php
/**
 * Blocks and the block theme template.
 *
 * - Registers every block built into build/ (the E-E-A-T section block).
 *   Block sources live in blocks/<name>/; `npm run build` compiles them.
 * - Placement "template" on a block theme: registers the "Single post with
 *   E-E-A-T" template and puts it first in the single post template
 *   hierarchy, so it replaces the theme's single post template. It can be
 *   edited in Appearance → Editor → Templates like any other template.
 *
 * @package HelloSatya\EEATPostTemplate
 */

namespace HelloSatya\EEATPostTemplate\Blocks;

use HelloSatya\EEATPostTemplate\Api;
use HelloSatya\EEATPostTemplate\Data;

defined( 'ABSPATH' ) || exit;

/**
 * Block loader.
 */
class Blocks extends Api {

	/**
	 * Slug of the block template.
	 */
	const TEMPLATE = 'single-eeat-post';

	/**
	 * Register blocks and the template on init.
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'register_blocks' ) );
		add_action( 'init', array( $this, 'register_template' ) );
		add_filter( 'single_template_hierarchy', array( $this, 'template_hierarchy' ) );
	}

	/**
	 * Register each build/<name>/block.json.
	 *
	 * @return void
	 */
	public function register_blocks() {
		$block_files = glob( EEAT_PT_DIR_PATH . 'build/*/block.json' );
		foreach ( $block_files ? $block_files : array() as $block_json ) {
			register_block_type( dirname( $block_json ) );
		}
	}

	/**
	 * Whether the block template is in use: block theme, placement "template".
	 *
	 * @return bool
	 */
	public static function template_active() {
		return function_exists( 'register_block_template' ) && wp_is_block_theme() && 'template' === Data::placement();
	}

	/**
	 * Register the block template (WordPress 6.7 and later).
	 *
	 * @return void
	 */
	public function register_template() {
		if ( ! self::template_active() ) {
			return;
		}
		register_block_template(
			'hs-eeat-single-post-template//' . self::TEMPLATE,
			array(
				'title'       => __( 'Single post with E-E-A-T', 'hs-eeat-single-post-template' ),
				'description' => __( 'A two-column single post layout: title, summary and author details, disclosure, content, FAQ and author box, with a sticky table of contents, share buttons and related posts beside it.', 'hs-eeat-single-post-template' ),
				'content'     => self::template_content(),
				'post_types'  => Data::post_types(),
			)
		);
	}

	/**
	 * Put the block template first for posts that use the layout.
	 *
	 * @param string[] $templates Template candidates, most specific first.
	 * @return string[]
	 */
	public function template_hierarchy( $templates ) {
		if ( ! self::template_active() || ! Data::is_enabled( get_queried_object_id() ) ) {
			return $templates;
		}
		array_unshift( $templates, self::TEMPLATE . '.php' );
		return $templates;
	}

	/**
	 * Block markup of the template. Uses the theme's header and footer parts.
	 *
	 * @return string
	 */
	public static function template_content() {
		$content = implode(
			"\n",
			array(
				'<!-- wp:template-part {"slug":"header","tagName":"header"} /-->',
				'',
				'<!-- wp:group {"tagName":"main","className":"eeat-pt-single eeat-pt-layout","layout":{"type":"default"}} -->',
				'<main class="wp-block-group eeat-pt-single eeat-pt-layout">',
				'<!-- wp:group {"className":"eeat-pt-main","layout":{"type":"default"}} -->',
				'<div class="wp-block-group eeat-pt-main">',
				'<!-- wp:hs-eeat-single-post-template/section {"part":"header"} /-->',
				'<!-- wp:hs-eeat-single-post-template/section {"part":"toc"} /-->',
				'<!-- wp:hs-eeat-single-post-template/section {"part":"disclosure"} /-->',
				'<!-- wp:post-content {"className":"eeat-pt-content","layout":{"type":"default"}} /-->',
				'<!-- wp:hs-eeat-single-post-template/section {"part":"after-content"} /-->',
				'<!-- wp:post-terms {"term":"post_tag","className":"eeat-pt-tags"} /-->',
				'',
				'</div>',
				'<!-- /wp:group -->',
				'',
				'<!-- wp:group {"tagName":"aside","className":"eeat-pt-sidebar","layout":{"type":"default"}} -->',
				'<aside class="wp-block-group eeat-pt-sidebar">',
				'<!-- wp:hs-eeat-single-post-template/section {"part":"sidebar"} /-->',
				'</aside>',
				'<!-- /wp:group -->',
				'',
				'<!-- wp:group {"className":"eeat-pt-comments","layout":{"type":"default"}} -->',
				'<div class="wp-block-group eeat-pt-comments">',
				'<!-- wp:comments -->',
				'<div class="wp-block-comments">',
				'<!-- wp:comments-title /-->',
				'<!-- wp:comment-template -->',
				'<!-- wp:comment-author-name /-->',
				'<!-- wp:comment-date /-->',
				'<!-- wp:comment-content /-->',
				'<!-- wp:comment-reply-link /-->',
				'<!-- /wp:comment-template -->',
				'<!-- wp:comments-pagination -->',
				'<!-- wp:comments-pagination-previous /-->',
				'<!-- wp:comments-pagination-numbers /-->',
				'<!-- wp:comments-pagination-next /-->',
				'<!-- /wp:comments-pagination -->',
				'<!-- wp:post-comments-form /-->',
				'</div>',
				'<!-- /wp:comments -->',
				'</div>',
				'<!-- /wp:group -->',
				'</main>',
				'<!-- /wp:group -->',
				'',
				'<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->',
			)
		);

		/**
		 * Filters the block markup of the "Single post with E-E-A-T" template.
		 *
		 * @param string $content Block markup.
		 */
		return (string) apply_filters( 'eeat_pt_block_template', $content );
	}
}
