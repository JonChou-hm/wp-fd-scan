<?php
/**
 * Front-end output of the "E-E-A-T section" block.
 *
 * Available variables: $attributes (block.json attributes), $content, $block.
 *
 * @package HelloSatya\EEATPostTemplate
 */

use HelloSatya\EEATPostTemplate\Api;
use HelloSatya\EEATPostTemplate\Data;
use HelloSatya\EEATPostTemplate\Frontend\Frontend;

defined( 'ABSPATH' ) || exit;

$eeat_pt_post_id = isset( $block->context['postId'] ) ? (int) $block->context['postId'] : (int) get_the_ID();
$eeat_pt_part    = isset( $attributes['part'] ) ? (string) $attributes['part'] : 'all';

if ( ! $eeat_pt_post_id || ! Data::is_enabled( $eeat_pt_post_id ) ) {
	return;
}

$eeat_pt_html = isset( Frontend::GROUPS[ $eeat_pt_part ] )
	? Frontend::render_group( $eeat_pt_part, $eeat_pt_post_id )
	: Frontend::render_part( $eeat_pt_part, $eeat_pt_post_id );

if ( '' === $eeat_pt_html ) {
	return;
}

// Escaped late, as printed: only the tags and attributes in Api::allowed_html().
echo wp_kses( '<div ' . get_block_wrapper_attributes() . '>' . $eeat_pt_html . '</div>', Api::allowed_html() );
