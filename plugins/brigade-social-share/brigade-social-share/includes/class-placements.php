<?php
/**
 * Inline (the_content) and floating sidebar (wp_footer) placements, plus display rules.
 *
 * @package BrigadeThemes\SocialShare
 */

namespace BrigadeThemes\SocialShare;

defined( 'ABSPATH' ) || exit;

class Placements {

	/** @var Settings */
	private $settings;

	/** @var Renderer */
	private $renderer;

	/** @var Assets */
	private $assets;

	/** @var bool True while the inline bar is being rendered. */
	private $rendering = false;

	public function __construct( Settings $settings, Renderer $renderer, Assets $assets ) {
		$this->settings = $settings;
		$this->renderer = $renderer;
		$this->assets   = $assets;
	}

	public function register() {
		add_filter( 'the_content', array( $this, 'inline' ), 20 );
		add_action( 'wp_footer', array( $this, 'sidebar' ), 5 );
		add_filter( 'brigade_share_page_needs_assets', array( $this, 'page_needs_assets' ) );
	}

	public function page_needs_assets( $needs ) {
		return $needs || $this->should_display( 'inline' ) || $this->should_display( 'sidebar' );
	}

	public function inline( $content ) {
		// A share bar is never added inside content that is filtered while a bar is being built.
		if ( $this->rendering || ! in_the_loop() || ! is_main_query() || ! $this->should_display( 'inline' ) ) {
			return $content;
		}
		$s               = $this->settings->value( 'placements.inline' );
		$args            = array( 'context' => 'inline', 'title' => $s['title'] ) + self::overrides( $s );
		$this->rendering = true;
		try {
			$bar = $this->renderer->render( $args );
			$top = '' !== $bar && $s['title'] ? $this->renderer->render( array_merge( $args, array( 'title' => '' ) ) ) : $bar;
		} finally {
			$this->rendering = false;
		}
		if ( '' === $bar ) {
			return $content;
		}

		switch ( $s['position'] ) {
			case 'above':
				return $top . $content;
			case 'both':
				return $top . $content . $bar;
			default:
				return $content . $bar;
		}
	}

	public function sidebar() {
		if ( ! $this->should_display( 'sidebar' ) ) {
			return;
		}
		echo $this->renderer->render( array( 'context' => 'sidebar' ) + self::overrides( $this->settings->value( 'placements.sidebar' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Renderer.
	}

	/**
	 * Renderer args for a placement's own networks/design.
	 */
	public static function overrides( array $conf ) {
		$args = array();
		if ( 'custom' === $conf['networks'] && $conf['network_ids'] ) {
			$args['networks'] = $conf['network_ids'];
		}
		if ( 'custom' === $conf['design'] && is_array( $conf['design_custom'] ) ) {
			$args['design'] = $conf['design_custom'];
		}
		return $args;
	}

	/**
	 * Display rules for automatic placements.
	 *
	 * @param string $placement inline|sidebar.
	 * @return bool
	 */
	public function should_display( $placement ) {
		$s    = $this->settings->get();
		$conf = isset( $s['placements'][ $placement ] ) ? $s['placements'][ $placement ] : null;
		if ( ! $conf || empty( $conf['enabled'] ) || is_admin() || is_feed() ) {
			return false;
		}

		$r = $s['rules'];
		if ( ( $r['hide_home'] && ( is_front_page() || is_home() ) ) || ( $r['hide_archives'] && is_archive() ) || ( $r['hide_search'] && is_search() ) ) {
			return false;
		}
		if ( ! is_singular() ) {
			return (bool) apply_filters( 'brigade_share_display', false, $placement, null );
		}

		$post = get_queried_object();
		if ( ! $post instanceof \WP_Post ) {
			return false;
		}
		$types = array_intersect( $conf['post_types'], $r['post_types'] ? $r['post_types'] : $conf['post_types'] );
		$show  = in_array( $post->post_type, $types, true );

		if ( $show && Post_Meta::get( $post->ID )['disable'] ) {
			$show = false;
		}
		if ( $show && in_array( (int) $post->ID, $r['exclude_ids'], true ) ) {
			$show = false;
		}
		if ( $show && $r['exclude_categories'] && has_term( $r['exclude_categories'], 'category', $post ) ) {
			$show = false;
		}
		if ( $show && $r['exclude_tags'] && has_term( $r['exclude_tags'], 'post_tag', $post ) ) {
			$show = false;
		}
		if ( $show && $r['min_words'] > 0 && str_word_count( wp_strip_all_tags( $post->post_content ) ) < $r['min_words'] ) {
			$show = false;
		}
		if ( $show && $r['exclude_roles'] && is_user_logged_in() && array_intersect( $r['exclude_roles'], (array) wp_get_current_user()->roles ) ) {
			$show = false;
		}

		/**
		 * Final say on whether a placement shows.
		 *
		 * @param bool          $show      Whether to show.
		 * @param string        $placement inline|sidebar.
		 * @param \WP_Post|null $post      Current post.
		 */
		return (bool) apply_filters( 'brigade_share_display', $show, $placement, $post );
	}
}
