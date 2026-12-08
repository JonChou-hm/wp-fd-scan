<?php
/**
 * Rule-based scoring engine.
 *
 * @package ConditionalContentBlock
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Analyze content for citation readiness.
 *
 * @param string $content Post content.
 * @return array<string, mixed>
 */
function mkaion_ccb_analyze_content_rules( $content ) {
	$parsed       = mkaion_ccb_parse_content( $content );
	$paragraphs   = $parsed['paragraphs'];
	$raw_paragraphs = isset( $parsed['raw_paragraphs'] ) ? $parsed['raw_paragraphs'] : array();
	$word_counts  = $parsed['paragraph_words'];
	$headings     = $parsed['headings'];
	$plain        = $parsed['plain'];
	$content_len  = strlen( $content );
	$issues       = array();
	$suggestions  = array();
	$actions      = array();
	$rules        = array();
	$score        = 0;

	$first_paragraph   = isset( $paragraphs[0] ) ? $paragraphs[0] : '';
	$first_words       = str_word_count( $first_paragraph );
	$definition_signal = preg_match( '/\b(is|are|refers to|means|defined as)\b/i', $first_paragraph );

	$rules['definition_paragraph'] = array(
		'label'  => __( 'Definition paragraph', 'conditional-content-block' ),
		'passed' => ! empty( $first_paragraph ) && $definition_signal,
		'weight' => 15,
	);

	$quick_answer_signal   = preg_match( '/\b(in short|quick answer|the answer is|summary)\b/i', $plain ) || false !== strpos( $content, 'conditional-content-block/ai-quick-answer' );
	$quick_answer_near_top = ! empty( $quick_answer_signal ) && (
		null === $parsed['quick_answer_position'] ||
		$parsed['quick_answer_position'] <= max( 800, (int) floor( $content_len * 0.2 ) )
	);
	$rules['quick_answer'] = array(
		'label'  => __( 'Quick answer', 'conditional-content-block' ),
		'passed' => (bool) $quick_answer_near_top,
		'weight' => 15,
	);

	$rules['faq_presence'] = array(
		'label'  => __( 'FAQ presence', 'conditional-content-block' ),
		'passed' => ! empty( $parsed['has_faq_block'] ),
		'weight' => 15,
	);

	$heading_hierarchy_passed = true;
	$last_heading_level       = 0;

	foreach ( $headings as $heading ) {
		if ( $last_heading_level && $heading['level'] > ( $last_heading_level + 1 ) ) {
			$heading_hierarchy_passed = false;
			break;
		}

		$last_heading_level = $heading['level'];
	}

	$rules['heading_hierarchy'] = array(
		'label'  => __( 'Heading hierarchy', 'conditional-content-block' ),
		'passed' => ! empty( $headings ) && $heading_hierarchy_passed,
		'weight' => 15,
	);

	$long_paragraphs = array();

	foreach ( $word_counts as $index => $count ) {
		if ( $count > 150 ) {
			$long_paragraphs[] = array(
				'index'      => $index,
				'word_count' => $count,
				'content'    => $paragraphs[ $index ],
				'raw_html'   => isset( $raw_paragraphs[ $index ] ) ? $raw_paragraphs[ $index ] : '',
				'excerpt'    => wp_trim_words( $paragraphs[ $index ], 25, '...' ),
			);
		}
	}

	$rules['paragraph_length'] = array(
		'label'  => __( 'Paragraph length', 'conditional-content-block' ),
		'passed' => empty( $long_paragraphs ),
		'weight' => 15,
	);

	$rules['intro_length'] = array(
		'label'  => __( 'Intro length', 'conditional-content-block' ),
		'passed' => $first_words >= 40 && $first_words <= 120,
		'weight' => 10,
	);

	$rules['tables'] = array(
		'label'  => __( 'Tables present', 'conditional-content-block' ),
		'passed' => ! empty( $parsed['has_table'] ),
		'weight' => 15,
	);

	$missing_questions = mkaion_ccb_generate_missing_questions( $parsed );

	foreach ( $rules as $rule_key => $rule ) {
		if ( ! empty( $rule['passed'] ) ) {
			$score += (int) $rule['weight'];
		} else {
			$issues[] = sprintf(
				/* translators: %s: rule label */
				__( '%s needs improvement.', 'conditional-content-block' ),
				$rule['label']
			);
		}
	}

	if ( ! $rules['definition_paragraph']['passed'] ) {
		$suggestions[] = __( 'Open with a clear definition paragraph that directly explains the topic.', 'conditional-content-block' );
		$actions[]     = array(
			'type'  => 'insert_definition_intro',
			'label' => __( 'Insert definition paragraph at top', 'conditional-content-block' ),
			'mode'  => 'local',
		);
	}

	if ( ! $rules['quick_answer']['passed'] ) {
		$suggestions[] = __( 'Add a short direct answer near the top of the article.', 'conditional-content-block' );
		$actions[]     = array(
			'type'  => 'insert_quick_answer_top',
			'label' => __( 'Insert AI Quick Answer at top', 'conditional-content-block' ),
			'mode'  => 'local',
		);
	}

	if ( ! $rules['faq_presence']['passed'] ) {
		$suggestions[] = __( 'Add an FAQ section that targets follow-up questions people ask after the main answer.', 'conditional-content-block' );
		$actions[]     = array(
			'type'  => 'insert_faq_bottom',
			'label' => __( 'Insert AI FAQ near end', 'conditional-content-block' ),
			'mode'  => 'local',
		);
	}

	if ( ! $rules['heading_hierarchy']['passed'] ) {
		$suggestions[] = __( 'Fix heading jumps so sections move in a predictable H2 to H3 structure.', 'conditional-content-block' );
	}

	if ( ! empty( $parsed['restricted_quick_answer'] ) ) {
		$issues[]       = __( 'Your Quick Answer is inside conditional content.', 'conditional-content-block' );
		$suggestions[]  = __( 'Keep the main Quick Answer publicly visible so readers and AI systems can access it.', 'conditional-content-block' );
	}

	if ( ! empty( $parsed['restricted_faq'] ) ) {
		$issues[]       = __( 'Your FAQ is inside conditional content.', 'conditional-content-block' );
		$suggestions[]  = __( 'Keep FAQ answers public when they support discoverability or citations.', 'conditional-content-block' );
	}

	if ( ! $rules['intro_length']['passed'] ) {
		$suggestions[] = __( 'Keep the introduction focused and scannable, ideally around 40 to 120 words.', 'conditional-content-block' );
	}

	if ( ! $rules['tables']['passed'] ) {
		$suggestions[] = __( 'Consider adding a comparison table if the topic includes specs, steps, prices, or feature differences.', 'conditional-content-block' );
		$actions[]     = array(
			'type'        => 'insert_content_table',
			'label'       => __( 'Generate article table with AI', 'conditional-content-block' ),
			'mode'        => 'ai',
			'instruction' => __( 'Create a concise, article-specific summary or comparison table based on the content. Use actual facts from the article only.', 'conditional-content-block' ),
		);
	}

	if ( ! empty( $long_paragraphs ) ) {
		$first_long = $long_paragraphs[0];
		$actions[]  = array(
			'type'           => 'rewrite_long_paragraph',
			'label'          => __( 'Rewrite longest paragraph with AI', 'conditional-content-block' ),
			'mode'           => 'ai',
			'instruction'    => __( 'Rewrite the target paragraph into shorter, more extractable paragraphs while preserving facts.', 'conditional-content-block' ),
			'target_excerpt' => ! empty( $first_long['raw_html'] ) ? $first_long['raw_html'] : $first_long['content'],
		);
	}

	if ( ! empty( $long_paragraphs ) ) {
		$suggestions[] = __( 'Break long paragraphs into smaller chunks so answers are easier for AI systems to extract.', 'conditional-content-block' );
	}

	$citation_probability = min( 100, max( 5, $score ) );

	return array(
		'score'                => min( 100, $score ),
		'citation_probability' => $citation_probability,
		'issues'               => array_values( array_unique( $issues ) ),
		'suggestions'          => array_values( array_unique( $suggestions ) ),
		'missing_questions'    => $missing_questions,
		'long_paragraphs'      => $long_paragraphs,
		'rules'                => $rules,
		'actions'              => $actions,
	);
}

/**
 * Infer missing follow-up questions from the current structure.
 *
 * @param array<string, mixed> $parsed Parsed content.
 * @return array<int, string>
 */
function mkaion_ccb_generate_missing_questions( $parsed ) {
	$plain             = isset( $parsed['plain'] ) ? strtolower( (string) $parsed['plain'] ) : '';
	$default_questions = array(
		__( 'What is the short answer someone could quote in one sentence?', 'conditional-content-block' ),
		__( 'What are the main pros, cons, or trade-offs?', 'conditional-content-block' ),
		__( 'When should someone choose an alternative option?', 'conditional-content-block' ),
		__( 'What common mistake or misconception should be clarified?', 'conditional-content-block' ),
	);

	$questions = array();

	foreach ( $default_questions as $question ) {
		if ( false === strpos( $plain, strtolower( wp_strip_all_tags( $question ) ) ) ) {
			$questions[] = $question;
		}
	}

	return array_slice( $questions, 0, 4 );
}
