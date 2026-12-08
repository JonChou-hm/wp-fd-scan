<?php
/**
 * Coordinates the changes add-ons make to post content.
 *
 * @package CreatorAssistantHub
 */

declare( strict_types=1 );

namespace CreatorAssistantHub\Utils\Injection;

use Closure;
use CreatorAssistantHub\Plugin;
use CreatorAssistantHub\Utils\Trace_Inspector;
use Throwable;
use WP_Post;
use WP_Query;

/**
 * Runs, on the_content, every Post_Content_Injector the add-ons register
 * with the creator_assistant_hub_content_injectors filter.
 *
 * The the_content filter gives no context: not the post, not the loop, not whether the
 * content becomes a page, an excerpt, a feed item or a REST field. This
 * class works it out from the caller of apply_filters( 'the_content' ) and
 * from the last loop seen on the_post, and handles the pitfalls (excerpts,
 * password forms, nested loops) once for every add-on.
 *
 * Adapted from code the author wrote for another project. Two changes:
 * - injectors come from a filter, not from a list passed to the
 *   constructor: Hub does not know its add-ons, and the order is the
 *   filter's priority;
 * - a TRANSFORM position, for changes inside the content (Links adds
 *   links there), run before BEFORE and AFTER.
 */
final class Post_Content_Injection_Manager {

	/**
	 * Frames to read: this class, WP_Hook::apply_filters(), apply_filters()
	 * and the caller, with room for call_user_func_array() and wrappers.
	 */
	private const TRACE_DEPTH = 12;

	/**
	 * Replaces get_current_context() in the tests.
	 *
	 * @var callable|null
	 */
	private $context_resolver;

	/**
	 * Injectors by position, read once from the filter.
	 *
	 * @var array<string, Post_Content_Injector[]>|null
	 */
	private ?array $injectors = null;

	/**
	 * Query of the last loop seen on the_post.
	 *
	 * @var WP_Query|null
	 */
	private ?WP_Query $last_looped_wp_query = null;

	/**
	 * Builds the manager.
	 *
	 * @param callable|null $context_resolver Optional. Returns the context instead of reading the call stack (tests). Default null.
	 */
	public function __construct( ?callable $context_resolver = null ) {
		$this->context_resolver = $context_resolver;
	}

	/**
	 * Hooks into WordPress.
	 *
	 * @return void
	 */
	public function register(): void {
		// Priority 11: after wpautop (10), which would otherwise wrap or
		// break the HTML the injectors add. Core's do_shortcode() and
		// capital_P_dangit() also run at 11 and are registered earlier, so
		// injectors see the shortcode output; wp_filter_content_tags (12)
		// runs after them.
		add_filter( 'the_content', Closure::fromCallable( array( $this, 'filter_content' ) ), 11 );
		add_action( 'the_post', Closure::fromCallable( array( $this, 'the_post' ) ), PHP_INT_MAX, 2 );
	}

	/**
	 * Type of context for the function or method that called
	 * apply_filters( 'the_content' ).
	 *
	 * The core callers as of WordPress 7.1 are listed on
	 * https://developer.wordpress.org/reference/hooks/the_content/#related.
	 * This must be updated when core adds or renames one.
	 *
	 * @param mixed $caller Callable from Trace_Inspector::get_callable().
	 *
	 * @return string One of the Post_Content_Injection_Context::TYPE_* constants.
	 */
	public static function context_type_for_caller( $caller ): string {
		if ( 'the_content' === $caller || 'render_block_core_post_content' === $caller ) {
			return Post_Content_Injection_Context::TYPE_FRONTEND;
		}

		if ( 'get_the_content_feed' === $caller ) {
			return Post_Content_Injection_Context::TYPE_FEED;
		}

		if ( 'wp_trim_excerpt' === $caller || 'do_trackbacks' === $caller ) {
			return Post_Content_Injection_Context::TYPE_EXCERPT;
		}

		// Attachments extend the posts controller; revisions do not, and
		// stay unknown.
		if (
			is_array( $caller )
			&& isset( $caller[0], $caller[1] )
			&& 'prepare_item_for_response' === $caller[1]
			&& $caller[0] instanceof \WP_REST_Posts_Controller
		) {
			return Post_Content_Injection_Context::TYPE_REST;
		}

		return Post_Content_Injection_Context::TYPE_UNKNOWN;
	}

	/**
	 * Records the query of the loop.
	 *
	 * This does not handle nested loops correctly: wp_reset_postdata() calls
	 * the_post on the main query, so after a nested loop the main query is
	 * recorded even when that is not right. Also, do_blocks() runs on
	 * the_content at priority 9, so a core/query loop inside a post content
	 * has already reset the recorded query when filter_content() runs. The
	 * query in the context may therefore be wrong;
	 * Post_Content_Injection_Context::is_frontend_main_query_singular()
	 * guards the one case that matters.
	 *
	 * @param mixed $post  Post of the iteration.
	 * @param mixed $query Optional. Query of the loop. Default null.
	 *
	 * @return void
	 */
	private function the_post( $post, $query = null ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- the_post signature.
		// Design decision: no type hints. Third-party code may fire the_post
		// with one argument or with other types, and a strict signature
		// would be a fatal error on every page that does.
		if ( $query instanceof WP_Query ) {
			$this->last_looped_wp_query = $query;
		}
	}

	/**
	 * Runs the injectors on a content.
	 *
	 * @param mixed $content Content from the_content.
	 *
	 * @return mixed
	 */
	private function filter_content( $content ) {
		if ( ! is_string( $content ) ) {
			return $content;
		}

		$injectors = $this->get_injectors();

		// Design decision: without injectors the call stack is never read,
		// so a site with no add-on using this pays nothing.
		if ( ! $this->has_injectors( $injectors ) ) {
			return $content;
		}

		$context = $this->resolve_context();

		if ( null === $context->get_post() ) {
			return $content;
		}

		foreach ( $injectors[ Post_Content_Injector::TRANSFORM ] as $injector ) {
			$content = $this->run( $injector, $context, $content, $content );
		}

		$before = '';
		foreach ( $injectors[ Post_Content_Injector::BEFORE ] as $injector ) {
			$before .= $this->run( $injector, $context, $content, '' );
		}

		$after = '';
		foreach ( $injectors[ Post_Content_Injector::AFTER ] as $injector ) {
			$after .= $this->run( $injector, $context, $content, '' );
		}

		return $before . $content . $after;
	}

	/**
	 * Whether any position has an injector.
	 *
	 * @param array<string, Post_Content_Injector[]> $injectors Injectors by position.
	 *
	 * @return bool
	 */
	private function has_injectors( array $injectors ): bool {
		foreach ( $injectors as $group ) {
			if ( array() !== $group ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Runs one injector if it applies.
	 *
	 * @param Post_Content_Injector          $injector Injector.
	 * @param Post_Content_Injection_Context $context  Context.
	 * @param string                         $content  Content so far.
	 * @param string                         $fallback Value when the injector does not apply or fails.
	 *
	 * @return string
	 */
	private function run( Post_Content_Injector $injector, Post_Content_Injection_Context $context, string $content, string $fallback ): string {
		if ( ! $injector->applies_to( $context ) ) {
			return $fallback;
		}

		// Design decision: an add-on's bug must not break the page; the
		// content goes out unchanged and the error is logged.
		try {
			return $injector->run( $context, $content );
		} catch ( Throwable $e ) {
			Plugin::log( 'Post_Content_Injection_Manager: injector failed on post ' . $context->get_post()->ID . ': ' . $e->getMessage() );

			return $fallback;
		}
	}

	/**
	 * Injectors from the filter, by position.
	 *
	 * @return array<string, Post_Content_Injector[]>
	 */
	private function get_injectors(): array {
		// Design decision: the list is cached only from wp_loaded on. Add-ons
		// register their injectors by then; content rendered earlier (before
		// init, say) must not freeze an empty list for the whole request.
		if ( null !== $this->injectors ) {
			return $this->injectors;
		}

		/**
		 * Filters the injectors that change post content on the_content.
		 *
		 * Register the filter by wp_loaded: the list is read on every call before
		 * that and cached for the request afterwards.
		 *
		 * @param array $injectors Post_Content_Injector objects; the order is the
		 *                         order they run in, per position. Anything else
		 *                         is ignored.
		 */
		$filtered = apply_filters( 'creator_assistant_hub_content_injectors', array() );

		$injectors = array(
			Post_Content_Injector::TRANSFORM => array(),
			Post_Content_Injector::BEFORE    => array(),
			Post_Content_Injector::AFTER     => array(),
		);

		foreach ( (array) $filtered as $injector ) {
			if ( ! $injector instanceof Post_Content_Injector ) {
				Plugin::log( 'creator_assistant_hub_content_injectors: ignoring an entry that is not a Post_Content_Injector.' );
				continue;
			}

			$injectors[ $injector->get_position() ][] = $injector;
		}

		if ( did_action( 'wp_loaded' ) ) {
			$this->injectors = $injectors;
		}

		return $injectors;
	}

	/**
	 * Context of the current call.
	 *
	 * @return Post_Content_Injection_Context
	 */
	private function resolve_context(): Post_Content_Injection_Context {
		if ( null !== $this->context_resolver ) {
			return ( $this->context_resolver )();
		}

		return $this->get_current_context();
	}

	/**
	 * Works out the context from the caller of apply_filters( 'the_content' ).
	 *
	 * @return Post_Content_Injection_Context
	 */
	private function get_current_context(): Post_Content_Injection_Context {
		$trace = Trace_Inspector::from_backtrace( self::TRACE_DEPTH );

		if ( ! $trace->next_frame( 'apply_filters' ) || ! $trace->next_frame() ) {
			return $this->create_context( Post_Content_Injection_Context::TYPE_UNKNOWN );
		}

		$caller    = $trace->get_callable();
		$type      = self::context_type_for_caller( $caller );
		$arguments = $trace->get_arguments() ?? array();

		if ( Post_Content_Injection_Context::TYPE_EXCERPT === $type ) {
			// The post is the second argument of wp_trim_excerpt() and the first of do_trackbacks().
			$post_argument = 'do_trackbacks' === $caller ? ( $arguments[0] ?? null ) : ( $arguments[1] ?? null );

			return $this->create_context( $type, $post_argument, false );
		}

		if ( Post_Content_Injection_Context::TYPE_REST === $type ) {
			// The REST controller receives the post as its first argument.
			return $this->create_context( $type, $arguments[0] ?? null, false );
		}

		if ( 'render_block_core_post_content' === $caller ) {
			// render_block_core_post_content( $attributes, $content, $block ):
			// the block knows its post, which may not be the global one (a
			// post content block inside a query loop or a template).
			$block   = $arguments[2] ?? null;
			$post_id = is_object( $block ) && isset( $block->context['postId'] ) ? $block->context['postId'] : null;

			return $this->create_context( $type, $post_id );
		}

		return $this->create_context( $type );
	}

	/**
	 * Builds a context.
	 *
	 * @param string $type          One of the TYPE_* constants.
	 * @param mixed  $post_argument Optional. Argument for get_post(), null for the global post. Default null.
	 * @param bool   $include_query Optional. Whether to attach the last loop's query. Default true.
	 *
	 * @return Post_Content_Injection_Context
	 */
	private function create_context( string $type, $post_argument = null, bool $include_query = true ): Post_Content_Injection_Context {
		$post = get_post( $post_argument );

		return new Post_Content_Injection_Context(
			$type,
			$post instanceof WP_Post ? $post : null,
			$include_query ? $this->last_looped_wp_query : null
		);
	}
}
