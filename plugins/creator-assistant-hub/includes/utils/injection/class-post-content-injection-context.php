<?php
/**
 * Context of a the_content call.
 *
 * @package CreatorAssistantHub
 */

declare( strict_types=1 );

namespace CreatorAssistantHub\Utils\Injection;

use WP_Post;
use WP_Query;

/**
 * What the_content is processing: which post, from which loop, for what.
 *
 * WordPress passes none of this to the filter; Post_Content_Injection_Manager
 * works it out from the call stack. Adapted from code the author wrote for
 * another project, with the feed and REST types added.
 */
final class Post_Content_Injection_Context {

	public const TYPE_EXCERPT  = 'excerpt';
	public const TYPE_FEED     = 'feed';
	public const TYPE_FRONTEND = 'frontend';
	public const TYPE_REST     = 'rest';
	public const TYPE_UNKNOWN  = 'unknown';

	/**
	 * One of the TYPE_* constants.
	 *
	 * @var string
	 */
	private string $type;

	/**
	 * Post whose content is filtered, when known.
	 *
	 * @var WP_Post|null
	 */
	private ?WP_Post $post;

	/**
	 * Query of the loop the post comes from, when known.
	 *
	 * @var WP_Query|null
	 */
	private ?WP_Query $query;

	/**
	 * Builds the context.
	 *
	 * @param string        $type  One of the TYPE_* constants.
	 * @param WP_Post|null  $post  Post, or null.
	 * @param WP_Query|null $query Loop query, or null.
	 */
	public function __construct( string $type, ?WP_Post $post, ?WP_Query $query ) {
		$this->type  = $type;
		$this->post  = $post;
		$this->query = $query;
	}

	/**
	 * Type of call.
	 *
	 * @return string One of the TYPE_* constants.
	 */
	public function get_type(): string {
		return $this->type;
	}

	/**
	 * Post whose content is filtered.
	 *
	 * @return WP_Post|null
	 */
	public function get_post(): ?WP_Post {
		return $this->post;
	}

	/**
	 * Query of the loop.
	 *
	 * @return WP_Query|null
	 */
	public function get_query(): ?WP_Query {
		return $this->query;
	}

	/**
	 * Whether the loop is the main query.
	 *
	 * @return bool
	 */
	public function is_main_query(): bool {
		global $wp_the_query;

		return null !== $this->query && $this->query === $wp_the_query;
	}

	/**
	 * Whether this may be a page of the site (not an excerpt, feed or REST).
	 *
	 * @return bool
	 */
	public function is_maybe_frontend(): bool {
		return null !== $this->query && in_array( $this->type, array( self::TYPE_FRONTEND, self::TYPE_UNKNOWN ), true );
	}

	/**
	 * Whether the content becomes an automatic excerpt.
	 *
	 * @return bool
	 */
	public function is_excerpt(): bool {
		return self::TYPE_EXCERPT === $this->type;
	}

	/**
	 * Whether the content goes to a feed.
	 *
	 * @return bool
	 */
	public function is_feed(): bool {
		return self::TYPE_FEED === $this->type;
	}

	/**
	 * Whether the content goes to a REST response (content.rendered).
	 *
	 * @return bool
	 */
	public function is_rest(): bool {
		return self::TYPE_REST === $this->type;
	}

	/**
	 * Whether the visitor sees the password form instead of the content.
	 *
	 * @return bool
	 */
	public function is_password_form(): bool {
		return null !== $this->post && post_password_required( $this->post );
	}

	/**
	 * Whether this is the post of the main query on a singular page.
	 *
	 * @return bool
	 */
	public function is_frontend_main_query_singular(): bool {
		if ( ! $this->is_maybe_frontend() || ! $this->is_main_query() || ! $this->query->is_singular() ) {
			return false;
		}

		// The same WP_Post instance, not just the same ID: WP_Query builds new
		// instances, so this tells the main post apart from the same post in
		// a nested loop. The query recorded on the_post can be the main one
		// inside a subloop (see Post_Content_Injection_Manager), and this
		// check catches that case.
		// A main query without a post and a context without a post must not
		// count as the main post, hence the null check.
		return null !== $this->post && $this->query->post === $this->post;
	}
}
