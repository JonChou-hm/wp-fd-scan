<?php
/**
 * A piece of code that changes a post content.
 *
 * @package CreatorAssistantHub
 */

declare( strict_types=1 );

namespace CreatorAssistantHub\Utils\Injection;

use InvalidArgumentException;

/**
 * One change to the post content: where it goes, what produces it, and in
 * which contexts it applies.
 *
 * An add-on builds it and returns it from the
 * creator_assistant_hub_content_injectors filter; the add-on decides the
 * contexts, Post_Content_Injection_Manager only runs it.
 *
 * The callback receives ( WP_Post $post, string $content, Post_Content_Injection_Context $context ).
 * For BEFORE and AFTER it returns the HTML to add, '' for nothing; for
 * TRANSFORM it returns the whole content, changed or not.
 *
 * Adapted from code the author wrote for another project: TRANSFORM and the
 * feed and REST flags are new.
 */
final class Post_Content_Injector {

	public const BEFORE    = 'before';
	public const AFTER     = 'after';
	public const TRANSFORM = 'transform';

	public const FRONTEND_MAIN_QUERY_SINGULAR_ONLY = 1;
	public const INCLUDE_IN_EXCERPT                = 2;
	public const INCLUDE_IN_PASSWORD_FORM          = 4;
	public const INCLUDE_IN_FEED                   = 8;
	public const INCLUDE_IN_REST                   = 16;

	/**
	 * One of BEFORE, AFTER, TRANSFORM.
	 *
	 * @var string
	 */
	private string $position;

	/**
	 * Produces the HTML or the new content.
	 *
	 * @var callable
	 */
	private $callback;

	/**
	 * Bitmask of the flag constants.
	 *
	 * @var int
	 */
	private int $flags;

	/**
	 * Builds the injector.
	 *
	 * @param string   $position One of BEFORE, AFTER, TRANSFORM.
	 * @param callable $callback See the class docblock.
	 * @param int      $flags    Optional. Flag constants. Default 0: frontend and unknown contexts only.
	 *
	 * @throws InvalidArgumentException For an unknown position.
	 */
	public function __construct( string $position, callable $callback, int $flags = 0 ) {
		if ( ! in_array( $position, array( self::BEFORE, self::AFTER, self::TRANSFORM ), true ) ) {
			throw new InvalidArgumentException( 'Unknown injector position: ' . $position ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- developer message, never rendered.
		}

		$this->position = $position;
		$this->callback = $callback;
		$this->flags    = $flags;
	}

	/**
	 * Position of the change.
	 *
	 * @return string
	 */
	public function get_position(): string {
		return $this->position;
	}

	/**
	 * Whether the injector runs in this context.
	 *
	 * @param Post_Content_Injection_Context $context Context of the call.
	 *
	 * @return bool
	 */
	public function applies_to( Post_Content_Injection_Context $context ): bool {
		if ( $this->has( self::FRONTEND_MAIN_QUERY_SINGULAR_ONLY ) && ! $context->is_frontend_main_query_singular() ) {
			return false;
		}

		// Design decision: excerpts, password forms, feeds and REST are
		// opt-in, so an injector written for pages never leaks into them.
		$opt_ins = array(
			self::INCLUDE_IN_EXCERPT       => $context->is_excerpt(),
			self::INCLUDE_IN_PASSWORD_FORM => $context->is_password_form(),
			self::INCLUDE_IN_FEED          => $context->is_feed(),
			self::INCLUDE_IN_REST          => $context->is_rest(),
		);

		foreach ( $opt_ins as $flag => $is_context ) {
			if ( $is_context && ! $this->has( $flag ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Runs the callback.
	 *
	 * @param Post_Content_Injection_Context $context Context of the call, with a post.
	 * @param string                         $content Content filtered so far.
	 *
	 * @return string HTML to add (BEFORE, AFTER) or the new content (TRANSFORM).
	 */
	public function run( Post_Content_Injection_Context $context, string $content ): string {
		$callback = $this->callback;

		return (string) $callback( $context->get_post(), $content, $context );
	}

	/**
	 * Whether a flag is set.
	 *
	 * @param int $flag Flag constant.
	 *
	 * @return bool
	 */
	private function has( int $flag ): bool {
		return 0 !== ( $this->flags & $flag );
	}
}
