<?php
/**
 * Turning a finding into work somebody can actually do.
 *
 * Two jobs, both aimed at the gap between "here is a violation" and "it is
 * fixed":
 *
 * 1. An effort estimate, so an agency can quote the remediation rather than
 *    guess at it.
 * 2. A paste-ready prompt for an AI assistant, containing the offending
 *    markup, the criterion it breaks, why it fails, and what "done" looks
 *    like. Most WordPress developers already have Claude or ChatGPT open;
 *    handing them a complete prompt removes the slowest step in the loop.
 *
 * @package Auditwright
 */

namespace Auditwright;

defined( 'ABSPATH' ) || exit;

/**
 * Effort estimates and developer handoff prompts.
 */
class Remediation {

	/**
	 * Roughly how much work each rule tends to be.
	 *
	 * Judged by what the fix touches, not by severity. A missing alt attribute
	 * is critical and trivial. A keyboard trap is serious and can eat a day.
	 * Conflating the two is why "critical first" is bad advice for planning.
	 *
	 * easy    - edit content, or one attribute
	 * medium  - template or CSS change, needs testing
	 * complex - structural, interaction, or design decision required
	 *
	 * @return array<string,string>
	 */
	public static function effort_map() {
		return array(
			// Content edits.
			'image-alt'                  => 'easy',
			'input-image-alt'            => 'easy',
			'area-alt'                   => 'easy',
			'object-alt'                 => 'easy',
			'document-title'             => 'easy',
			'html-has-lang'              => 'easy',
			'html-lang-valid'            => 'easy',
			'valid-lang'                 => 'easy',
			'frame-title'                => 'easy',
			'link-name'                  => 'easy',
			'button-name'                => 'easy',
			'empty-heading'              => 'easy',
			'duplicate-id-aria'          => 'easy',

			// Template or CSS work.
			'label'                      => 'medium',
			'form-field-multiple-labels' => 'medium',
			'color-contrast'             => 'medium',
			'link-in-text-block'         => 'medium',
			'list'                       => 'medium',
			'listitem'                   => 'medium',
			'definition-list'            => 'medium',
			'dlitem'                     => 'medium',
			'heading-order'              => 'medium',
			'landmark-one-main'          => 'medium',
			'region'                     => 'medium',
			'bypass'                     => 'medium',
			'td-headers-attr'            => 'medium',
			'th-has-data-cells'          => 'medium',
			'meta-viewport'              => 'medium',
			'target-size'                => 'medium',

			// Structural or interaction work.
			'aria-required-children'     => 'complex',
			'aria-required-parent'       => 'complex',
			'aria-valid-attr-value'      => 'complex',
			'aria-allowed-role'          => 'complex',
			'aria-hidden-focus'          => 'complex',
			'nested-interactive'         => 'complex',
			'scrollable-region-focusable' => 'complex',
			'focus-order-semantics'      => 'complex',
			'video-caption'              => 'complex',
			'audio-caption'              => 'complex',
			'frame-focusable-content'    => 'complex',
		);
	}

	/**
	 * Effort for one rule.
	 *
	 * Unknown rules get "medium" rather than a guess in either direction:
	 * calling unfamiliar work "easy" makes an agency underquote, and calling
	 * it "complex" makes them walk away from a five-minute fix.
	 *
	 * @param string $rule_id Rule.
	 * @return string easy|medium|complex
	 */
	public static function effort( $rule_id ) {
		$map = self::effort_map();
		return $map[ $rule_id ] ?? 'medium';
	}

	/**
	 * Human label for an effort level.
	 *
	 * @param string $effort Level.
	 * @return string
	 */
	public static function effort_label( $effort ) {
		switch ( $effort ) {
			case 'easy':
				return __( 'Easy', 'auditwright-wcag-accessibility-scanner' );
			case 'complex':
				return __( 'Complex', 'auditwright-wcag-accessibility-scanner' );
			default:
				return __( 'Medium', 'auditwright-wcag-accessibility-scanner' );
		}
	}

	/**
	 * Roll effort counts up across a set of issues, for quoting.
	 *
	 * @param array $issues Issue rows.
	 * @return array{easy:int, medium:int, complex:int}
	 */
	public static function effort_totals( $issues ) {
		$totals = array(
			'easy'    => 0,
			'medium'  => 0,
			'complex' => 0,
		);

		foreach ( $issues as $issue ) {
			$effort = self::effort( $issue['rule_id'] ?? '' );
			if ( isset( $totals[ $effort ] ) ) {
				$totals[ $effort ]++;
			}
		}

		return $totals;
	}

	/**
	 * Build a paste-ready prompt for an AI assistant.
	 *
	 * Deliberately instructs the assistant not to invent alt text or labels.
	 * An AI guessing what an image depicts produces confident nonsense that a
	 * screen reader user then has to trust, which is worse than no alt text
	 * because it cannot be detected as wrong.
	 *
	 * @param array  $issue      Issue row.
	 * @param string $page_title Page the issue is on.
	 * @param string $page_url   Public URL of that page.
	 * @return string
	 */
	public static function build_prompt( $issue, $page_title = '', $page_url = '' ) {
		$criteria = array_filter( explode( ',', (string) ( $issue['wcag_tags'] ?? '' ) ) );
		$readable = array();

		foreach ( $criteria as $tag ) {
			$number = self::tag_to_criterion( $tag );
			if ( $number ) {
				$readable[] = $number;
			}
		}

		$lines = array();

		$lines[] = 'I need to fix an accessibility issue on a WordPress site.';
		$lines[] = '';
		$lines[] = 'ISSUE';
		$lines[] = trim( (string) ( $issue['help'] ?? '' ) );
		$lines[] = '';
		$lines[] = 'WCAG CRITERION';
		$lines[] = $readable ? implode( ', ', $readable ) : 'See the reference link below.';

		if ( ! empty( $issue['help_url'] ) ) {
			$lines[] = 'Reference: ' . $issue['help_url'];
		}

		$lines[] = '';
		$lines[] = 'WHERE';

		if ( $page_title ) {
			$lines[] = 'Page: ' . $page_title . ( $page_url ? ' (' . $page_url . ')' : '' );
		}

		$lines[] = 'CSS selector: ' . (string) ( $issue['target'] ?? '' );
		$lines[] = '';
		$lines[] = 'CURRENT MARKUP';
		$lines[] = (string) ( $issue['html'] ?? '' );
		$lines[] = '';
		$lines[] = 'WHAT I NEED';
		$lines[] = '1. Explain in one or two sentences why this fails, and who it affects.';
		$lines[] = '2. Give me the corrected markup.';
		$lines[] = '3. Tell me whether this is a content edit, a template change, or a CSS change,';
		$lines[] = '   and if it is in a theme or plugin file, which file is likely responsible.';
		$lines[] = '';
		$lines[] = 'ACCEPTANCE CRITERIA';
		$lines[] = '- The fix resolves the failure above without changing the visual design.';
		$lines[] = '- It does not rely on ARIA where native HTML would do the job.';
		$lines[] = '- It still works with the keyboard alone.';
		$lines[] = '';
		$lines[] = 'IMPORTANT';
		$lines[] = 'Do not invent alt text, labels, or link text describing content you cannot see.';
		$lines[] = 'If the correct wording depends on the actual image or purpose, say so and tell me';
		$lines[] = 'what to write instead. Wrong alt text is worse than none, because a screen reader';
		$lines[] = 'user has no way to tell it is wrong.';

		return implode( "\n", $lines );
	}

	/**
	 * Turn an axe tag such as "wcag143" into "1.4.3".
	 *
	 * @param string $tag axe tag.
	 * @return string Empty when the tag is a level, not a criterion.
	 */
	public static function tag_to_criterion( $tag ) {
		if ( ! preg_match( '/^wcag(\d{3,4})$/', $tag, $m ) ) {
			return '';
		}

		$digits = $m[1];

		// 1.4.10 and friends: the last two digits are one number.
		if ( 4 === strlen( $digits ) ) {
			return $digits[0] . '.' . $digits[1] . '.' . substr( $digits, 2 );
		}

		return $digits[0] . '.' . $digits[1] . '.' . $digits[2];
	}
}
