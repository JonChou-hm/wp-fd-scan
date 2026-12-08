<?php
/**
 * HTML to Markdown converter.
 *
 * @package CreatorAssistantHub
 */

declare( strict_types=1 );

namespace CreatorAssistantHub\Utils;

use WP_HTML_Tag_Processor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Converts post HTML into lightweight Markdown for the vectorizers.
 *
 * Design decision: the vectorizers need the structure of the content
 * (headings, paragraphs, lists) so the summarizer can tell which subtopics a
 * post covers. Only the subset of Markdown that carries that structure is
 * produced; every other tag contributes its text only. Built on
 * WP_HTML_Tag_Processor rather than an external library, per the family rule
 * of preferring WordPress core APIs.
 *
 * Design decision: a class with instance state rather than a static method
 * on Document, because a conversion tracks open lists, blockquote depth, an
 * open code block and table cells. One instance converts one document.
 */
class Html_To_Markdown {

	/**
	 * Tags whose content is discarded.
	 *
	 * For SCRIPT, STYLE and IFRAME the HTML API keeps the content inside the
	 * opening tag token, never as #text, so nothing needs skipping. NOSCRIPT is
	 * not one of them: the Tag Processor runs with scripting disabled and
	 * descends into it. The tags in CHILDREN_TO_SKIP have child tokens skipped
	 * up to their closer.
	 */
	private const SKIPPED_TAGS = array( 'SCRIPT', 'STYLE', 'NOSCRIPT', 'IFRAME', 'OBJECT', 'EMBED', 'SVG', 'CANVAS', 'META', 'LINK' );

	/**
	 * Skipped tags whose children are separate tokens.
	 */
	private const CHILDREN_TO_SKIP = array( 'NOSCRIPT', 'OBJECT', 'SVG', 'CANVAS' );

	/**
	 * Tags that start and end a paragraph-level block.
	 */
	private const BLOCK_TAGS = array( 'P', 'DIV', 'SECTION', 'ARTICLE', 'HEADER', 'FOOTER', 'ASIDE', 'MAIN', 'NAV', 'FIGURE', 'FIGCAPTION', 'DETAILS', 'SUMMARY', 'CAPTION', 'TABLE', 'DL', 'DT', 'DD', 'ADDRESS', 'HGROUP', 'FIELDSET', 'LEGEND' );

	/**
	 * Markdown produced so far.
	 *
	 * @var string
	 */
	private string $output = '';

	/**
	 * Whether the output ends with a paragraph break and nothing after it.
	 *
	 * @var bool
	 */
	private bool $at_break = true;

	/**
	 * Whether the next text starts a line, so its leading whitespace is dropped.
	 *
	 * @var bool
	 */
	private bool $at_line_start = true;

	/**
	 * Stack of the open lists, 'UL' or 'OL', innermost last.
	 *
	 * @var string[]
	 */
	private array $lists = array();

	/**
	 * Number of open blockquotes.
	 *
	 * @var int
	 */
	private int $quote_depth = 0;

	/**
	 * Whether a PRE element is open.
	 *
	 * @var bool
	 */
	private bool $in_pre = false;

	/**
	 * Whether the next token is the first one after an opening PRE tag.
	 *
	 * @var bool
	 */
	private bool $pre_start = false;

	/**
	 * Output offset where the content of the open PRE starts, right after its
	 * opening fence. The fence is only rewritten on the closing tag, once the
	 * longest backtick run inside the block is known.
	 *
	 * @var int
	 */
	private int $pre_content_start = 0;

	/**
	 * Output offset where the content of the open inline CODE starts, right
	 * after its opening backtick; null when no CODE is open.
	 *
	 * @var int|null
	 */
	private ?int $code_start = null;

	/**
	 * Index of the next cell in the current table row.
	 *
	 * @var int
	 */
	private int $cell_index = 0;

	/**
	 * Converts an HTML fragment to Markdown.
	 *
	 * @param string $html The HTML to convert. Shortcodes must already be stripped.
	 *
	 * @return string Normalised Markdown.
	 */
	public static function convert( string $html ): string {
		return ( new self() )->run( $html );
	}

	/**
	 * Walks every token of the document and builds the output.
	 *
	 * @param string $html The HTML to convert.
	 *
	 * @return string Normalised Markdown.
	 */
	private function run( string $html ): string {
		// Classic-editor content often has Windows line endings (textarea submit).
		$html      = str_replace( array( "\r\n", "\r" ), "\n", $html );
		$processor = new WP_HTML_Tag_Processor( $html );

		while ( $processor->next_token() ) {
			$type = $processor->get_token_type();

			if ( '#text' === $type ) {
				$this->text( $processor->get_modifiable_text() );
			} elseif ( '#tag' === $type ) {
				$this->tag( $processor );
			}
		}

		// A PRE left open at the end of the post still gets its closing fence.
		if ( $this->in_pre ) {
			$this->pre( true );
		}

		return Document::normalize_markdown( $this->output );
	}

	/**
	 * Handles a text token.
	 *
	 * Outside code blocks and lists, a blank line in the text is a paragraph
	 * break: classic-editor content is stored without P tags, because
	 * wpautop() adds them only on output. A line holding only non-breaking
	 * spaces counts as blank: it is how the classic editor saves an empty
	 * paragraph.
	 *
	 * Design decision: the converter splits on blank lines itself instead of
	 * calling wpautop() first. wpautop() is a WordPress formatting function
	 * whose real implementation cannot be loaded in this test suite without
	 * clashing with the bootstrap stubs, so a converter-side split keeps the
	 * behaviour testable.
	 *
	 * @param string $text The decoded text.
	 *
	 * @return void
	 */
	private function text( string $text ): void {
		if ( $this->in_pre ) {
			// Design decision: drop one newline right after the PRE opener, as
			// the HTML parsing rules say. The HTML API of WordPress 6.6 keeps
			// it, which would leave an empty first line in the code block.
			if ( $this->pre_start && 0 === strpos( $text, "\n" ) ) {
				$text = substr( $text, 1 );
			}
			$this->pre_start = false;
			$this->append( $text, false );
			return;
		}

		$paragraphs = empty( $this->lists ) ? preg_split( '/\n(?:[ \t]|\xC2\xA0)*\n/', $text ) : false;
		if ( false === $paragraphs ) {
			$paragraphs = array( $text );
		}

		$last = count( $paragraphs ) - 1;
		foreach ( $paragraphs as $index => $paragraph ) {
			$this->inline_text( $paragraph );
			if ( $index < $last ) {
				$this->paragraph_break();
			}
		}
	}

	/**
	 * Appends text that belongs to a single paragraph, collapsing its
	 * whitespace and dropping the leading whitespace at the start of a line.
	 *
	 * @param string $text The decoded text.
	 *
	 * @return void
	 */
	private function inline_text( string $text ): void {
		$text = (string) preg_replace( '/\s+/', ' ', $text );
		if ( $this->at_line_start ) {
			// Design decision: strip leading non-breaking spaces (UTF-8 bytes
			// C2 A0) too, which ltrim() keeps. Classic-editor users indent
			// paragraphs with "&nbsp;" runs; four of them would otherwise
			// survive as spaces and turn the paragraph into an indented code block.
			$text = (string) preg_replace( '/^(?:\s|\xC2\xA0)+/', '', $text );
		}

		if ( '' !== $text ) {
			$this->append( $text, false );
		}
	}

	/**
	 * Handles an opening or closing tag token.
	 *
	 * @param WP_HTML_Tag_Processor $processor Processor positioned on the tag.
	 *
	 * @return void
	 */
	private function tag( WP_HTML_Tag_Processor $processor ): void {
		$tag    = (string) $processor->get_tag();
		$closer = $processor->is_tag_closer();

		// Only a newline directly after the PRE opener is ignored: any tag
		// in between (such as CODE) ends that position.
		$this->pre_start = false;

		if ( in_array( $tag, self::SKIPPED_TAGS, true ) ) {
			if ( ! $closer && ! $processor->has_self_closing_flag() && in_array( $tag, self::CHILDREN_TO_SKIP, true ) ) {
				$this->skip_children( $processor, $tag );
			}
			return;
		}

		// Inside a code block, a BR is a newline of the code; every other tag
		// (CODE, highlighting SPANs) adds nothing.
		if ( $this->in_pre && 'BR' === $tag ) {
			$this->append( "\n", false );
			return;
		}
		if ( $this->in_pre && 'PRE' !== $tag ) {
			return;
		}

		if ( 1 === preg_match( '/^H([1-6])$/', $tag, $matches ) ) {
			$this->paragraph_break();
			if ( ! $closer ) {
				$this->append( str_repeat( '#', (int) $matches[1] ) . ' ', true );
			}
			return;
		}

		switch ( $tag ) {
			case 'UL':
			case 'OL':
				$this->list_tag( $tag, $closer );
				return;
			case 'LI':
				if ( ! $closer ) {
					$this->list_item();
				}
				return;
			case 'BLOCKQUOTE':
				$this->blockquote( $closer );
				return;
			case 'PRE':
				$this->pre( $closer );
				return;
			case 'CODE':
				$this->code( $closer );
				return;
			case 'BR':
				$this->line_break();
				return;
			case 'HR':
				$this->paragraph_break();
				$this->append( '---', false );
				$this->paragraph_break();
				return;
			case 'TR':
				if ( ! $closer ) {
					$this->line_break();
					$this->cell_index = 0;
				}
				return;
			case 'TD':
			case 'TH':
				if ( ! $closer ) {
					$this->table_cell();
				}
				return;
		}

		if ( in_array( $tag, self::BLOCK_TAGS, true ) ) {
			$this->paragraph_break();
		}
	}

	/**
	 * Appends Markdown to the output.
	 *
	 * @param string $markup        The Markdown to append.
	 * @param bool   $at_line_start Whether the next text still starts a line
	 *                              (true after a prefix such as "## " or "- ").
	 *
	 * @return void
	 */
	private function append( string $markup, bool $at_line_start ): void {
		$this->output       .= $markup;
		$this->at_break      = false;
		$this->at_line_start = $at_line_start;
	}

	/**
	 * Ends the current block with a blank line, once.
	 *
	 * Does nothing right after a list marker, so a block inside a list item
	 * (a P, a heading) stays on the marker's line.
	 *
	 * @return void
	 */
	private function paragraph_break(): void {
		if ( $this->at_break ) {
			return;
		}

		// Right after a list marker, a block inside the LI must not separate
		// the marker from its text.
		if ( ! empty( $this->lists ) && $this->at_line_start ) {
			return;
		}

		$this->output       .= "\n\n" . str_repeat( '> ', $this->quote_depth );
		$this->at_break      = true;
		$this->at_line_start = true;
	}

	/**
	 * Starts a new line inside the current block.
	 *
	 * @return void
	 */
	private function line_break(): void {
		$this->append( "\n" . str_repeat( '> ', $this->quote_depth ), true );
	}

	/**
	 * Handles UL and OL tags.
	 *
	 * @param string $tag    'UL' or 'OL'.
	 * @param bool   $closer Whether this is the closing tag.
	 *
	 * @return void
	 */
	private function list_tag( string $tag, bool $closer ): void {
		if ( $closer ) {
			array_pop( $this->lists );
			if ( empty( $this->lists ) ) {
				$this->paragraph_break();
			}
			return;
		}

		if ( empty( $this->lists ) ) {
			$this->paragraph_break();
		}
		$this->lists[] = $tag;
	}

	/**
	 * Starts a list item, indented by its nesting level.
	 *
	 * Starts a new line only when the output is not already at a paragraph
	 * break, so no empty line (an empty "> " line inside a blockquote) is left
	 * before the item.
	 *
	 * @return void
	 */
	private function list_item(): void {
		$depth  = count( $this->lists );
		$marker = ( 'OL' === end( $this->lists ) ) ? '1. ' : '- ';

		if ( ! $this->at_break ) {
			$this->line_break();
		}
		$this->append( str_repeat( '  ', max( 0, $depth - 1 ) ) . $marker, true );
	}

	/**
	 * Handles BLOCKQUOTE tags.
	 *
	 * @param bool $closer Whether this is the closing tag.
	 *
	 * @return void
	 */
	private function blockquote( bool $closer ): void {
		// Drop the "> " prefix left by a break for content that never came:
		// the closer changes the prefix, and so does an opener right after a
		// break.
		// Only the tail is searched: a regex anchored at the end still scans the
		// whole string, and running it on every closer made long posts with
		// many quotes quadratic. The tail holds the "\n\n" of a break and the
		// prefix of the current depth, with room to spare.
		if ( $closer || $this->at_break ) {
			$tail_start   = max( 0, strlen( $this->output ) - 2 * ( $this->quote_depth + 2 ) );
			$this->output = substr( $this->output, 0, $tail_start )
				. preg_replace( '/\n+(?:> )+$/', '', substr( $this->output, $tail_start ) );
		}

		if ( $closer ) {
			$this->quote_depth = max( 0, $this->quote_depth - 1 );
		} else {
			++$this->quote_depth;
		}

		// Force a break even right after another one: the prefix changed.
		$this->at_break = false;
		$this->paragraph_break();
	}

	/**
	 * Handles PRE tags as fenced code blocks.
	 *
	 * @param bool $closer Whether this is the closing tag.
	 *
	 * @return void
	 */
	private function pre( bool $closer ): void {
		if ( $closer ) {
			// Design decision: the fence is one backtick longer than the longest
			// run inside the block, as CommonMark requires. A code block that
			// shows Markdown (a tutorial about Markdown) contains fences of its
			// own, and with a fixed three-backtick fence normalize_markdown()
			// paired the wrong delimiters.
			$fence = str_repeat( '`', max( 3, self::longest_backtick_run( substr( $this->output, $this->pre_content_start ) ) + 1 ) );

			// The opening fence is the four bytes ("```\n") before the content.
			$this->output = substr( $this->output, 0, $this->pre_content_start - 4 )
				. $fence . "\n"
				. rtrim( substr( $this->output, $this->pre_content_start ), "\n" );
			$this->in_pre = false;
			$this->append( "\n" . $fence, false );
			$this->paragraph_break();
			return;
		}

		$this->paragraph_break();
		$this->append( "```\n", false );
		$this->pre_content_start = strlen( $this->output );
		$this->in_pre            = true;
		$this->pre_start         = true;
	}

	/**
	 * Handles CODE tags as inline code.
	 *
	 * The delimiter is one backtick longer than the longest run in the code,
	 * and padded with a space when the code starts or ends with a backtick, so
	 * a snippet that contains a backtick (or three, like a fence) cannot end
	 * the span early or be mistaken for a fenced block.
	 *
	 * @param bool $closer Whether this is the closing tag.
	 *
	 * @return void
	 */
	private function code( bool $closer ): void {
		if ( ! $closer ) {
			$this->append( '`', false );
			$this->code_start = strlen( $this->output );
			return;
		}

		$start            = $this->code_start;
		$this->code_start = null;

		// A stray closer, or code with no backtick in it: the plain delimiter.
		$content = null === $start ? '' : substr( $this->output, $start );
		$run     = self::longest_backtick_run( $content );

		if ( null === $start || 0 === $run ) {
			$this->append( '`', false );
			return;
		}

		$delimiter = str_repeat( '`', $run + 1 );
		$pad       = ( '`' === $content[0] || '`' === substr( $content, -1 ) ) ? ' ' : '';

		// $start - 1 is the opening backtick written by code( false ).
		$this->output = substr( $this->output, 0, $start - 1 ) . $delimiter . $pad . $content . $pad . $delimiter;
	}

	/**
	 * Length of the longest run of consecutive backticks in a string.
	 *
	 * @param string $text Text to inspect.
	 *
	 * @return int 0 when there is no backtick.
	 */
	private static function longest_backtick_run( string $text ): int {
		if ( 0 === preg_match_all( '/`+/', $text, $matches ) ) {
			return 0;
		}

		return max( array_map( 'strlen', $matches[0] ) );
	}

	/**
	 * Separates table cells on the same line.
	 *
	 * @return void
	 */
	private function table_cell(): void {
		if ( $this->cell_index > 0 ) {
			$this->append( ' | ', true );
		}
		++$this->cell_index;
		$this->at_line_start = true;
	}

	/**
	 * Advances the processor past the children of a skipped element.
	 *
	 * Counts nested elements with the same tag name so an inner closer does
	 * not end the skip early; a nested self-closing one (<svg/>) is not
	 * counted, since no closer follows it. If the closer never comes, the
	 * processor is rewound to the opening tag and the children are walked as
	 * ordinary content: an unclosed SVG must not swallow the rest of the post.
	 *
	 * @param WP_HTML_Tag_Processor $processor Processor positioned on the opening tag.
	 * @param string                $tag       The skipped tag name.
	 *
	 * @return void
	 */
	private function skip_children( WP_HTML_Tag_Processor $processor, string $tag ): void {
		$depth      = 1;
		$bookmarked = $processor->set_bookmark( 'skip' );

		while ( $depth > 0 && $processor->next_token() ) {
			if ( '#tag' !== $processor->get_token_type() || $processor->get_tag() !== $tag ) {
				continue;
			}

			if ( $processor->is_tag_closer() ) {
				--$depth;
			} elseif ( ! $processor->has_self_closing_flag() ) {
				++$depth;
			}
		}

		if ( ! $bookmarked ) {
			return;
		}

		if ( $depth > 0 ) {
			$processor->seek( 'skip' );
		}
		$processor->release_bookmark( 'skip' );
	}
}
