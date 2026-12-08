<?php
/**
 * Content parsing helpers.
 *
 * @package ConditionalContentBlock
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Parse content into analysis-friendly fragments.
 *
 * @param string $content Raw post content.
 * @return array<string, mixed>
 */
function mkaion_ccb_parse_content( $content ) {
	$content          = is_string( $content ) ? $content : '';
	$paragraph_blocks = preg_split( '/\n\s*\n/', wp_strip_all_tags( $content ) );
	$paragraphs       = array_values(
		array_filter(
			array_map( 'trim', is_array( $paragraph_blocks ) ? $paragraph_blocks : array() )
		)
	);

	$word_counts = array();
	$raw_paragraphs = array();

	foreach ( $paragraphs as $paragraph ) {
		$word_counts[] = str_word_count( wp_strip_all_tags( $paragraph ) );
	}

	preg_match_all( '/<p\b[^>]*>.*?<\/p>/is', $content, $raw_paragraph_matches );

	if ( ! empty( $raw_paragraph_matches[0] ) && is_array( $raw_paragraph_matches[0] ) ) {
		$raw_paragraphs = array_values( $raw_paragraph_matches[0] );
	}

	preg_match_all( '/<h([1-6])[^>]*>(.*?)<\/h\1>/i', $content, $heading_matches, PREG_SET_ORDER );
	$headings = array();

	foreach ( $heading_matches as $heading_match ) {
		$headings[] = array(
			'level' => absint( $heading_match[1] ),
			'text'  => wp_strip_all_tags( $heading_match[2] ),
		);
	}

	$quick_answer_position = strpos( $content, 'conditional-content-block/ai-quick-answer' );
	$faq_position          = strpos( $content, 'conditional-content-block/ai-faq' );
	$restricted_quick_answer = preg_match( '/<!-- wp:conditional-content-block\/main[\s\S]*?conditional-content-block\/ai-quick-answer[\s\S]*?<!-- \/wp:conditional-content-block\/main -->/i', $content );
	$restricted_faq          = preg_match( '/<!-- wp:conditional-content-block\/main[\s\S]*?conditional-content-block\/ai-faq[\s\S]*?<!-- \/wp:conditional-content-block\/main -->/i', $content );

	return array(
		'raw'             => $content,
		'plain'           => wp_strip_all_tags( $content ),
		'paragraphs'      => $paragraphs,
		'raw_paragraphs'  => $raw_paragraphs,
		'paragraph_words' => $word_counts,
		'headings'        => $headings,
		'has_table'       => false !== stripos( $content, '<table' ),
		'has_faq_block'   => false !== strpos( $content, 'conditional-content-block/ai-faq' ) || false !== strpos( strtolower( $content ), 'frequently asked questions' ),
		'quick_answer_position' => false === $quick_answer_position ? null : (int) $quick_answer_position,
		'faq_position'          => false === $faq_position ? null : (int) $faq_position,
		'restricted_quick_answer' => ! empty( $restricted_quick_answer ),
		'restricted_faq'          => ! empty( $restricted_faq ),
	);
}
