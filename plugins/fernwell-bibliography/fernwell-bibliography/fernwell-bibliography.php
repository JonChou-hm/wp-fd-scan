<?php
/**
 * Plugin Name: Fernwell Bibliography
 * Description: A block for bibliographies and reference lists. Numbered or unnumbered, with proper hanging indents, and an anchor on every numbered entry so citation links in your article can jump straight to it.
 * Version: 1.0.1
 * Author: Kenneth Raymond
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: fernwell-bibliography
 *
 * No build step: the editor script is authored in plain ES (global wp.* APIs),
 * registered here with explicit dependencies so load order is correct.
 *
 * @package FernwellBibliography
 */

/*
 * Fernwell Bibliography
 * Copyright (C) 2026 Kenneth Raymond
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License along
 * with this program; if not, write to the Free Software Foundation, Inc.,
 * 51 Franklin Street, Fifth Floor, Boston, MA 02110-1301 USA.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'FERNWELL_BIBLIOGRAPHY_VER', '1.0.1' );

/**
 * Register scripts/styles, then the block from its block.json.
 *
 * block.json references these handles (not file: paths) so we can supply the
 * wp-* dependency array manually, which is what a no-build block needs in
 * place of the *.asset.php a build would have generated.
 */
add_action( 'init', function () {
	$dir = __DIR__ . '/block';
	$url = plugins_url( 'block', __FILE__ );

	wp_register_script(
		'fernwell-bibliography-editor',
		$url . '/index.js',
		array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ),
		FERNWELL_BIBLIOGRAPHY_VER,
		true
	);

	wp_register_style(
		'fernwell-bibliography-style',
		$url . '/style.css',
		array(),
		FERNWELL_BIBLIOGRAPHY_VER
	);

	wp_register_style(
		'fernwell-bibliography-editor-style',
		$url . '/editor.css',
		array( 'fernwell-bibliography-style' ),
		FERNWELL_BIBLIOGRAPHY_VER
	);

	wp_set_script_translations( 'fernwell-bibliography-editor', 'fernwell-bibliography' );

	// render_callback layers numeric anchors onto the saved (static) list. The
	// list is stored statically, so if this plugin is deactivated the markup
	// still renders as a normal numbered bibliography — only the ids drop off.
	register_block_type( $dir, array(
		'render_callback' => 'fernwell_bibliography_render',
	) );
} );

/**
 * Add id="1", id="2", … to each entry of a NUMBERED list so an article's
 * citation links (e.g. .../post/#2) can jump to the matching reference. The
 * ids echo the visible numbers; an optional Anchor prefix turns #2 into, say,
 * #ref-2 for ids that are also valid CSS selectors.
 *
 * The saved markup is passed through unchanged for unnumbered lists, and the
 * whole thing degrades gracefully: no processor, no attributes — just $content.
 *
 * @param array  $attributes Block attributes.
 * @param string $content    Saved block markup (the <ol>/<ul> and its items).
 * @return string
 */
function fernwell_bibliography_render( $attributes, $content ) {
	$list_type = isset( $attributes['listType'] ) ? $attributes['listType'] : 'numbered';

	// Only numbered lists carry number-echoing anchors; unnumbered (author-date)
	// lists aren't referenced by position, so leave them untouched.
	if ( 'numbered' !== $list_type || '' === trim( (string) $content ) ) {
		return wp_kses_post( $content );
	}

	$prefix = isset( $attributes['anchorPrefix'] ) ? sanitize_html_class( $attributes['anchorPrefix'] ) : '';

	// Anchors echo the DISPLAYED number, so a list that begins at 5 gets ids
	// 5, 6, 7… matching the visible markers (and the <ol start> attribute).
	$start = isset( $attributes['start'] ) ? (int) $attributes['start'] : 1;
	if ( $start < 1 ) {
		$start = 1;
	}

	$tags = new WP_HTML_Tag_Processor( $content );
	$n    = $start - 1;
	while ( $tags->next_tag( array( 'tag_name' => 'LI' ) ) ) {
		if ( $tags->is_tag_closer() ) {
			continue;
		}
		$n++;
		$tags->set_attribute( 'id', $prefix . $n );
	}

	return wp_kses_post( $tags->get_updated_html() );
}
