<?php

namespace Dev4Press\Plugin\BreadcrumbsPress\Basic;

use Dev4Press\v56\Core\Quick\Arr;
use WP_Post;
use WP_Term;
use WP_User;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Helper {
	private function __construct() {
	}

	public static function instance() : Helper {
		static $instance = null;

		if ( ! isset( $instance ) ) {
			$instance = new Helper();
		}

		return $instance;
	}

	public function can_read_post( WP_Post $post ) : bool {
		$readable = is_post_publicly_viewable( $post )
		            || current_user_can( 'edit_post', $post->ID )
		            || ( is_post_type_viewable( $post->post_type ) && current_user_can( 'read_post', $post->ID ) );

		if ( ! $readable || ! breadcrumbspress()->has_bbpress() ) {
			return $readable;
		}

		switch ( $post->post_type ) {
			case bbp_get_forum_post_type():
				$forum_id = $post->ID;
				break;
			case bbp_get_topic_post_type():
				$forum_id = bbp_get_topic_forum_id( $post->ID );
				break;
			case bbp_get_reply_post_type():
				$topic_id = bbp_get_reply_topic_id( $post->ID );
				$topic    = $topic_id > 0 ? get_post( $topic_id ) : null;

				return $topic instanceof WP_Post && $topic->post_type === bbp_get_topic_post_type() && $this->can_read_post( $topic );
			default:
				return true;
		}

		$forum = $forum_id > 0 ? get_post( $forum_id ) : null;

		return $forum instanceof WP_Post && $forum->post_type === bbp_get_forum_post_type() && bbp_user_can_view_forum( array( 'forum_id' => $forum_id ) );
	}

	public function can_read_term( WP_Term $term ) : bool {
		$taxonomy = get_taxonomy( $term->taxonomy );

		return $taxonomy && ( is_taxonomy_viewable( $taxonomy ) || current_user_can( 'edit_term', $term->term_id ) );
	}

	public function user_title( int $user_id ) : string {
		$user = get_user_by( 'id', $user_id );
		$name = $user instanceof WP_User ? $user->display_name : _x( 'Unknown', 'Unknown User title', 'breadcrumbspress' );

		return apply_filters( 'breadcrumbspress_builder_user_title', $name, $user_id );
	}

	public function day_title( int $year, int $month, int $day ) : string {
		$date = date_i18n( get_option( 'date_format' ), strtotime( $day . '-' . $month . '-' . $year ) );

		return apply_filters( 'breadcrumbspress_builder_day_title', $date, $year, $month, $day );
	}

	public function month_title( int $year, int $month ) : string {
		global $wp_locale;

		$my_year  = $year;
		$my_month = $wp_locale->get_month( $month );

		return apply_filters( 'breadcrumbspress_builder_month_title', $my_month . ' ' . $my_year, $year, $month );
	}

	public function chain_terms( int $term_id, string $taxonomy, array $chain = array() ) : array {
		$term = get_term( $term_id, $taxonomy );

		if ( $term && ! is_wp_error( $term ) ) {
			if ( $this->can_read_term( $term ) ) {
				$chain[] = $term;
			}

			$parent = $term->parent;

			if ( $parent != 0 ) {
				$chain = $this->chain_terms( $parent, $taxonomy, $chain );
			}
		}

		return $chain;
	}

	public function icon( string $name, string $type = 'icon', string $tag = 'i', string $class = '', bool $aria_hidden = true ) : string {
		$attributes = array(
			'class' => trim( 'breadcrumbspress-icon breadcrumbspress-' . $type . '-' . $name . ' ' . $class ),
		);

		if ( $aria_hidden ) {
			$attributes['aria-hidden'] = true;
		}

		return '<' . $tag . ' ' . Arr::to_html_attributes( $attributes ) . '></' . $tag . '>';
	}
}
