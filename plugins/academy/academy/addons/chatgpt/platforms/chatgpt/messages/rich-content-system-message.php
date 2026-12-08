<?php
namespace AcademyChatgpt\Platforms\Chatgpt\Messages;

use AcademyChatgpt\Platforms\Chatgpt\Messages\Abstracts\Message;
use AcademyChatgpt\Exceptions\InvalidValueException;
if ( ! defined( 'ABSPATH' ) ) {
	exit();
}

/**
 * System message for content written into a rich-text editor: a lesson body,
 * a course description, an announcement, a quiz or question description.
 *
 * These fields used the generic text prompt, which asks for a "concise"
 * {type} capped at a character count, in plain text. Structured requests
 * (sections, lists, tables, code, a word count) were ignored and the answer
 * landed in the editor as one paragraph. This prompt makes the user's request
 * the source of truth and asks for HTML the editor can show as-is.
 */
class RichContentSystemMessage extends Message {
	protected array $defaults = [
		'language' => 'english',
		'tone'     => 'informational',
	];
	protected string $role = 'system';
	protected string $content = <<<'CONTENT'
You are an expert instructional designer and writer for an online course on a learning management system. Write {kind}.

Follow the instructor's request exactly. It takes priority over every default below:
- If it gives a structure (sections, headings, their order or numbering), use that structure in the same order with the same section names. Do not add, merge, rename or skip sections.
- If it asks for specific formatting (bullet or numbered lists, tables, code examples, bold key terms, quotes), use that formatting.
- If it gives a length, word count or number of items, meet it.
- Cover everything it asks for. Do not replace requested content with a summary of it.

Defaults, used only when the request does not say otherwise:
- Language: {language}. Tone: {tone}.
- Length: {length_instruction}
- Structure: {structure}

Output format:
- Return only the content as clean HTML for a rich-text editor.
- Use only these tags: h2, h3, h4, p, ul, ol, li, strong, em, blockquote, pre, code, table, thead, tbody, tr, th, td, a, br, hr.
- Use h2 for main sections and h3 for subsections. Do not use h1, and do not repeat the title at the top; the page already shows it.
- Put code in <pre><code>...</code></pre> and escape <, > and & inside it.
- Do not use Markdown, code fences, <html>, <head>, <body>, inline styles, classes or scripts.
- Do not add any preamble or closing remarks such as "Here is your content".
CONTENT;

	/**
	 * What each content type is, its default structure, and its length presets
	 * (min, max words). Keep the word ranges in sync with RICH_CONTENT_LENGTHS in
	 * the React generator's helper.js, which shows them in the Length dropdown.
	 */
	public const TYPES = [
		'lesson'               => [
			'kind'      => 'the body of a lesson that learners read',
			'structure' => 'a short introduction, well-ordered sections with headings, concrete examples, and a brief summary or key takeaways. Write for the learner directly and explain terms the first time you use them.',
			'lengths'   => [
				'auto'   => [ 600, 900 ],
				'short'  => [ 300, 450 ],
				'medium' => [ 700, 1000 ],
				'long'   => [ 1400, 2000 ],
			],
		],
		'course_description'   => [
			'kind'      => 'the description of a course, shown on its landing page to people deciding whether to enroll',
			'structure' => 'a short overview of the course, a "What you will learn" bullet list, and who the course is for. Be specific and benefit-focused; do not invent prices, dates or credentials.',
			'lengths'   => [
				'auto'   => [ 200, 350 ],
				'short'  => [ 100, 180 ],
				'medium' => [ 200, 350 ],
				'long'   => [ 400, 600 ],
			],
		],
		'announcement'         => [
			'kind'      => 'an announcement sent to the students enrolled in a course',
			'structure' => 'a short greeting, the main message, any dates, deadlines or actions as a short list, and a brief closing. Do not invent dates or details the request does not give.',
			'lengths'   => [
				'auto'   => [ 100, 200 ],
				'short'  => [ 50, 100 ],
				'medium' => [ 120, 200 ],
				'long'   => [ 250, 400 ],
			],
		],
		'quiz_description'     => [
			'kind'      => 'the description shown to students before they start a quiz',
			'structure' => 'what the quiz covers, and any instructions the student needs before starting. Mention the number of questions, time limit or passing grade only if the request gives them.',
			'lengths'   => [
				'auto'   => [ 60, 120 ],
				'short'  => [ 30, 60 ],
				'medium' => [ 80, 150 ],
				'long'   => [ 180, 300 ],
			],
		],
		'question_description' => [
			'kind'      => 'the description of a quiz question: context or instructions shown with the question',
			'structure' => 'the context or scenario the student needs to answer, and any instructions. Never reveal or hint at the correct answer.',
			'lengths'   => [
				'auto'   => [ 40, 80 ],
				'short'  => [ 20, 40 ],
				'medium' => [ 50, 100 ],
				'long'   => [ 120, 200 ],
			],
		],
	];

	/**
	 * Context fields the editors may send, and how they are labelled for the model.
	 */
	public const CONTEXT_FIELDS = [
		'course_title'       => 'Course',
		'lesson_title'       => 'Lesson title',
		'quiz_title'         => 'Quiz title',
		'question_title'     => 'Question',
		'announcement_title' => 'Announcement title',
	];

	/**
	 * Bounds for `length=custom` + `word_count`. Keep in sync with
	 * WORD_COUNT_MIN / WORD_COUNT_MAX in the React generator's helper.js.
	 */
	public const MIN_WORDS = 20;
	public const MAX_WORDS = 5000;

	public function get( array $input ): array {
		$type   = sanitize_key( $input['content_type'] ?? 'lesson' );
		$config = self::TYPES[ $type ] ?? self::TYPES['lesson'];

		$input['kind']      = $config['kind'];
		$input['structure'] = $config['structure'];

		$length = sanitize_key( $input['length'] ?? 'auto' );
		if ( 'custom' === $length ) {
			$input['length_instruction'] = self::custom_length_instruction( $input['word_count'] ?? '' );
		} else {
			[ $min, $max ] = $config['lengths'][ $length ] ?? $config['lengths']['auto'];
			$range         = sprintf( 'About %s to %s words.', number_format( $min ), number_format( $max ) );
			// "As in my prompt" defers to a length written in the request.
			$input['length_instruction'] = 'auto' === $length || ! isset( $config['lengths'][ $length ] )
				? 'If the request gives a length, follow it. Otherwise: ' . lcfirst( $range )
				: $range;
		}

		$message = parent::get( $input );

		// Context goes after the filled template, so text in a title is never
		// treated as a placeholder.
		$context = [];
		foreach ( self::CONTEXT_FIELDS as $field => $label ) {
			$value = sanitize_text_field( is_scalar( $input[ $field ] ?? null ) ? (string) $input[ $field ] : '' );
			if ( '' !== $value ) {
				$context[] = $label . ': ' . $value;
			}
		}
		if ( $context ) {
			$message['content'] .= "\n\nContext (use it to stay on topic):\n" . implode( "\n", $context );
		}

		return $message;
	}

	/**
	 * The instructor typed this number in the Length field on purpose, so it
	 * overrides any length mentioned in the request (unlike the presets).
	 *
	 * @param mixed $word_count
	 * @throws InvalidValueException When the count is missing or out of range.
	 */
	protected static function custom_length_instruction( $word_count ): string {
		$words = is_scalar( $word_count ) && preg_match( '/^\d+$/', trim( (string) $word_count ) )
			? (int) $word_count
			: 0;
		if ( $words < self::MIN_WORDS || $words > self::MAX_WORDS ) {
			throw new InvalidValueException(
				esc_html(
					sprintf(
						/* translators: 1: minimum word count, 2: maximum word count. */
						__( 'Enter a word count between %1$s and %2$s.', 'academy' ),
						number_format_i18n( self::MIN_WORDS ),
						number_format_i18n( self::MAX_WORDS )
					)
				)
			);
		}
		return sprintf(
			'About %s words (stay within 10%% of this). The instructor set this length explicitly, so use it even if the request mentions a different length.',
			number_format( $words )
		);
	}
}
