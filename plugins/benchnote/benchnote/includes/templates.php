<?php
/**
 * Default templates for a single project and the work archive.
 *
 * They use the theme's header and footer, and any block theme can replace them with
 * its own single-benchnote_project.html and archive-benchnote_project.html.
 *
 * @package Benchnote
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the two templates (WordPress 6.7 and later).
 */
function benchnote_register_templates() {
	if ( ! function_exists( 'register_block_template' ) ) {
		return;
	}
	register_block_template(
		'benchnote//single-' . BENCHNOTE_POST_TYPE,
		array(
			'title'       => __( 'Single project', 'benchnote' ),
			'description' => __( 'Shows one project with its period, status, facts, log and related projects.', 'benchnote' ),
			'content'     => benchnote_single_template_markup(),
		)
	);
	register_block_template(
		'benchnote//archive-' . BENCHNOTE_POST_TYPE,
		array(
			'title'       => __( 'Work archive', 'benchnote' ),
			'description' => __( 'Shows all projects in a grid.', 'benchnote' ),
			'content'     => benchnote_archive_template_markup(),
		)
	);
}
add_action( 'init', 'benchnote_register_templates' );

/**
 * Block markup of the single project template.
 *
 * @return string
 */
function benchnote_single_template_markup() {
	return '<!-- wp:template-part {"slug":"header","tagName":"header"} /-->

<!-- wp:group {"tagName":"main","className":"benchnote-single","layout":{"type":"constrained"}} -->
<main class="wp-block-group benchnote-single"><!-- wp:group {"className":"benchnote-meta","layout":{"type":"flex","flexWrap":"wrap"}} -->
<div class="wp-block-group benchnote-meta"><!-- wp:benchnote/period /-->

<!-- wp:benchnote/status /-->

<!-- wp:post-terms {"term":"benchnote_category"} /--></div>
<!-- /wp:group -->

<!-- wp:post-title {"level":1} /-->

<!-- wp:post-excerpt {"className":"benchnote-lede"} /-->

<!-- wp:post-featured-image {"align":"wide"} /-->

<!-- wp:post-content {"layout":{"type":"constrained"}} /-->

<!-- wp:benchnote/facts /-->

<!-- wp:benchnote/log /-->

<!-- wp:benchnote/related {"align":"wide"} /--></main>
<!-- /wp:group -->

<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->';
}

/**
 * Block markup of the work archive template.
 *
 * @return string
 */
function benchnote_archive_template_markup() {
	return '<!-- wp:template-part {"slug":"header","tagName":"header"} /-->

<!-- wp:group {"tagName":"main","layout":{"type":"constrained"}} -->
<main class="wp-block-group"><!-- wp:query-title {"type":"archive","showPrefix":false,"align":"wide"} /-->

<!-- wp:query {"queryId":1,"query":{"perPage":12,"pages":0,"offset":0,"postType":"benchnote_project","order":"desc","orderBy":"date","author":"","search":"","exclude":[],"sticky":"","inherit":true},"align":"wide"} -->
<div class="wp-block-query alignwide"><!-- wp:post-template {"layout":{"type":"grid","columnCount":3}} -->
<!-- wp:post-featured-image {"isLink":true,"aspectRatio":"4/3"} /-->

<!-- wp:post-title {"level":2,"isLink":true,"fontSize":"large"} /-->

<!-- wp:benchnote/period /-->

<!-- wp:post-excerpt {"excerptLength":20} /-->
<!-- /wp:post-template -->

<!-- wp:query-pagination -->
<!-- wp:query-pagination-previous /-->

<!-- wp:query-pagination-next /-->
<!-- /wp:query-pagination --></div>
<!-- /wp:query --></main>
<!-- /wp:group -->

<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->';
}
