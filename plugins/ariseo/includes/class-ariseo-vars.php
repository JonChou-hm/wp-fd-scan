<?php
/**
 * Template variables such as %title% and %sitename%.
 *
 * @package AriSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Variable replacement.
 */
class AriSEO_Vars {

	/**
	 * Variables shown in the admin, grouped for the picker.
	 *
	 * @return array var => description
	 */
	public static function catalogue() {
		return array(
			'%title%'            => __( 'Title of the post, page, term or author', 'ariseo' ),
			'%sitename%'         => __( 'Site title', 'ariseo' ),
			'%tagline%'          => __( 'Site tagline', 'ariseo' ),
			'%sep%'              => __( 'Separator', 'ariseo' ),
			'%page%'             => __( '“Page 2 of 4” on paginated pages, otherwise empty', 'ariseo' ),
			'%excerpt%'          => __( 'Excerpt, or the start of the content when there is none', 'ariseo' ),
			'%excerpt_only%'     => __( 'Excerpt only (empty when none is written)', 'ariseo' ),
			'%category%'         => __( 'Primary category', 'ariseo' ),
			'%categories%'       => __( 'All categories, comma separated', 'ariseo' ),
			'%tags%'             => __( 'Tags, comma separated', 'ariseo' ),
			'%term%'             => __( 'Term name on category and tag archives', 'ariseo' ),
			'%term_description%' => __( 'Term description', 'ariseo' ),
			'%author%'           => __( 'Author display name', 'ariseo' ),
			'%author_bio%'       => __( 'Author biography', 'ariseo' ),
			'%date%'             => __( 'Publish date, or the date on date archives', 'ariseo' ),
			'%modified%'         => __( 'Last modified date', 'ariseo' ),
			'%currentyear%'      => __( 'Current year', 'ariseo' ),
			'%currentmonth%'     => __( 'Current month name', 'ariseo' ),
			'%pt_single%'        => __( 'Post type name, singular', 'ariseo' ),
			'%pt_plural%'        => __( 'Post type name, plural', 'ariseo' ),
			'%searchphrase%'     => __( 'Search phrase', 'ariseo' ),
			'%focuskw%'          => __( 'Focus keyphrase', 'ariseo' ),
			'%parent_title%'     => __( 'Parent page title', 'ariseo' ),
			'%id%'               => __( 'Post ID', 'ariseo' ),
			'%cf_name%'          => __( 'Value of the custom field “name” (replace name with the field key)', 'ariseo' ),
		);
	}

	/**
	 * Replace variables in a template.
	 *
	 * @param string $template Template.
	 * @param array  $ctx      Context: post, term, user, pt, search, date_label, paged, max_pages.
	 * @return string
	 */
	public static function replace( $template, array $ctx = array() ) {
		$template = (string) $template;
		if ( false === strpos( $template, '%' ) ) {
			return self::clean( $template );
		}

		$ctx  = array_merge(
			array(
				'post'       => null,
				'term'       => null,
				'user'       => null,
				'pt'         => null,
				'search'     => '',
				'date_label' => '',
				'paged'      => 1,
				'max_pages'  => 0,
			),
			$ctx
		);
		// Accept the %%var%% spelling used by Yoast SEO and SEOPress.
		$template = preg_replace( '/%%([a-z][A-Za-z0-9_\-]*)%%/', '%$1%', $template );

		$out = preg_replace_callback(
			'/%([a-z]+(?:_[A-Za-z0-9\-]+)*)%/',
			function ( $m ) use ( $ctx ) {
				$value = AriSEO_Vars::value( $m[1], $ctx );
				// Unknown variables (for example from an imported template) never reach the page.
				return null === $value ? '' : $value;
			},
			$template
		);

		return self::clean( $out );
	}

	/**
	 * Value of one variable.
	 *
	 * @param string $name Variable name without % signs.
	 * @param array  $ctx  Context.
	 * @return string|null Null when the variable is unknown.
	 */
	public static function value( $name, array $ctx ) {
		$ctx  = array_merge(
			array(
				'post'       => null,
				'term'       => null,
				'user'       => null,
				'pt'         => null,
				'search'     => '',
				'date_label' => '',
				'paged'      => 1,
				'max_pages'  => 0,
			),
			$ctx
		);
		$post = $ctx['post'] instanceof WP_Post ? $ctx['post'] : null;
		$term = $ctx['term'] instanceof WP_Term ? $ctx['term'] : null;
		$user = $ctx['user'] instanceof WP_User ? $ctx['user'] : null;

		if ( 0 === strpos( $name, 'cf_' ) ) {
			$key = substr( $name, 3 );
			if ( ! $post || '' === $key || is_protected_meta( $key, 'post' ) ) {
				return '';
			}
			$val = get_post_meta( $post->ID, $key, true );
			return is_scalar( $val ) ? wp_strip_all_tags( (string) $val ) : '';
		}

		switch ( $name ) {
			case 'sep':
				return AriSEO_Options::separator();
			case 'sitename':
				return self::site_name();
			case 'tagline':
				return self::tagline();
			case 'title':
				if ( $post ) {
					return self::post_title( $post );
				}
				if ( $term ) {
					return $term->name;
				}
				if ( $user ) {
					return $user->display_name;
				}
				if ( $ctx['pt'] instanceof WP_Post_Type ) {
					return $ctx['pt']->labels->name;
				}
				return '';
			case 'page':
				$paged = (int) $ctx['paged'];
				if ( $paged < 2 ) {
					return '';
				}
				$max = (int) $ctx['max_pages'];
				return $max > 1
					/* translators: 1: current page, 2: number of pages */
					? sprintf( __( 'Page %1$d of %2$d', 'ariseo' ), $paged, $max )
					/* translators: %d: current page */
					: sprintf( __( 'Page %d', 'ariseo' ), $paged );
			case 'pagenumber':
				return (string) max( 1, (int) $ctx['paged'] );
			case 'pagetotal':
				return (string) max( 1, (int) $ctx['max_pages'] );
			case 'excerpt':
				return $post ? self::excerpt( $post ) : '';
			case 'excerpt_only':
				return $post && has_excerpt( $post ) ? self::trim_text( wp_strip_all_tags( $post->post_excerpt, true ), 160 ) : '';
			case 'category':
				if ( $post ) {
					$tax  = self::main_taxonomy( $post->post_type );
					$main = $tax ? AriSEO_Meta::primary_term( $post->ID, $tax ) : null;
					return $main ? $main->name : '';
				}
				return $term ? $term->name : '';
			case 'categories':
				return $post ? self::term_list( $post->ID, self::main_taxonomy( $post->post_type ) ) : '';
			case 'tags':
				return $post ? self::term_list( $post->ID, 'post_tag' ) : '';
			case 'term':
				return $term ? $term->name : '';
			case 'term_description':
				return $term ? self::trim_text( wp_strip_all_tags( term_description( $term ), true ), 160 ) : '';
			case 'author':
				if ( $post ) {
					return get_the_author_meta( 'display_name', (int) $post->post_author );
				}
				return $user ? $user->display_name : '';
			case 'author_bio':
				$uid = $user ? $user->ID : ( $post ? (int) $post->post_author : 0 );
				return $uid ? self::trim_text( wp_strip_all_tags( get_the_author_meta( 'description', $uid ), true ), 160 ) : '';
			case 'date':
				if ( '' !== $ctx['date_label'] ) {
					return $ctx['date_label'];
				}
				return $post ? get_the_date( '', $post ) : '';
			case 'modified':
				return $post ? get_the_modified_date( '', $post ) : '';
			case 'currentyear':
			case 'year':
				return wp_date( 'Y' );
			case 'currentmonth':
			case 'month':
				return wp_date( 'F' );
			case 'currentday':
				return wp_date( 'j' );
			case 'currentdate':
				return wp_date( (string) get_option( 'date_format' ) );
			case 'pt_single':
			case 'pt_plural':
				$pt = $ctx['pt'] instanceof WP_Post_Type ? $ctx['pt'] : ( $post ? get_post_type_object( $post->post_type ) : null );
				if ( ! $pt ) {
					return '';
				}
				return 'pt_single' === $name ? $pt->labels->singular_name : $pt->labels->name;
			case 'searchphrase':
				return wp_strip_all_tags( (string) $ctx['search'], true );
			case 'search_title':
				/* translators: %s: search phrase */
				return sprintf( __( 'Search results for “%s”', 'ariseo' ), wp_strip_all_tags( (string) $ctx['search'], true ) );
			case 'notfound_title':
				return __( 'Page not found', 'ariseo' );
			case 'focuskw':
				if ( $post ) {
					return AriSEO_Meta::post( $post->ID, 'focus' );
				}
				return $term ? AriSEO_Meta::term( $term->term_id, 'focus' ) : '';
			case 'parent_title':
				$parent = $post && $post->post_parent ? get_post( $post->post_parent ) : null;
				return $parent ? self::post_title( $parent ) : '';
			case 'id':
				return $post ? (string) $post->ID : '';
		}
		return null;
	}

	/**
	 * Term name as plain text (WordPress stores names HTML-escaped).
	 *
	 * @param WP_Term $term Term.
	 * @return string
	 */
	public static function term_name( WP_Term $term ) {
		return html_entity_decode( (string) $term->name, ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Site title as plain text (WordPress stores it HTML-escaped).
	 *
	 * @return string
	 */
	public static function site_name() {
		return trim( html_entity_decode( wp_strip_all_tags( (string) get_bloginfo( 'name' ), true ), ENT_QUOTES, 'UTF-8' ) );
	}

	/**
	 * Tagline as plain text.
	 *
	 * @return string
	 */
	public static function tagline() {
		return trim( html_entity_decode( wp_strip_all_tags( (string) get_bloginfo( 'description' ), true ), ENT_QUOTES, 'UTF-8' ) );
	}

	/**
	 * Post title without the “Protected:” or “Private:” prefix WordPress adds.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	public static function post_title( WP_Post $post ) {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core filter.
		$title = apply_filters( 'the_title', $post->post_title, $post->ID );
		return trim( html_entity_decode( wp_strip_all_tags( (string) $title, true ), ENT_QUOTES, get_bloginfo( 'charset' ) ) );
	}

	/**
	 * Main hierarchical taxonomy of a post type (category for posts).
	 *
	 * @param string $post_type Post type.
	 * @return string
	 */
	public static function main_taxonomy( $post_type ) {
		if ( 'post' === $post_type ) {
			return 'category';
		}
		if ( 'product' === $post_type && taxonomy_exists( 'product_cat' ) ) {
			return 'product_cat';
		}
		foreach ( get_object_taxonomies( $post_type, 'objects' ) as $tax ) {
			if ( $tax->hierarchical && $tax->public ) {
				return $tax->name;
			}
		}
		return '';
	}

	/**
	 * Comma separated term names.
	 *
	 * @param int    $post_id  Post ID.
	 * @param string $taxonomy Taxonomy.
	 * @return string
	 */
	private static function term_list( $post_id, $taxonomy ) {
		if ( ! $taxonomy ) {
			return '';
		}
		$terms = get_the_terms( $post_id, $taxonomy );
		if ( empty( $terms ) || is_wp_error( $terms ) ) {
			return '';
		}
		return implode( ', ', wp_list_pluck( $terms, 'name' ) );
	}

	/**
	 * Excerpt for meta descriptions: manual excerpt, else the start of the content.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	public static function excerpt( WP_Post $post ) {
		if ( post_password_required( $post ) ) {
			return '';
		}
		if ( has_excerpt( $post ) ) {
			$text = $post->post_excerpt;
		} else {
			$text = $post->post_content;
			if ( function_exists( 'excerpt_remove_blocks' ) ) {
				$text = excerpt_remove_blocks( $text );
			}
			$text = strip_shortcodes( $text );
			// Drop shortcodes of plugins that are not active (page builders leave many).
			$text = preg_replace( '/\[\/?[a-zA-Z0-9_\-]+[^\]]*\]/', ' ', $text );
			// Headings rarely read well as a description; keep paragraph text.
			$text = preg_replace( '#<(h[1-6]|figcaption|script|style)[^>]*>.*?</\1>#is', ' ', $text );
		}
		// Keep a space where block elements end, so paragraphs do not run together.
		$text = preg_replace( '#</(p|div|li|h[1-6]|td|th|blockquote|section|article)>|<br\s*/?>#i', '$0 ', (string) $text );
		$text = html_entity_decode( wp_strip_all_tags( $text, true ), ENT_QUOTES, get_bloginfo( 'charset' ) );
		return self::trim_text( $text, 156 );
	}

	/**
	 * Trim text at a word boundary.
	 *
	 * @param string $text  Text.
	 * @param int    $limit Characters.
	 * @return string
	 */
	public static function trim_text( $text, $limit = 156 ) {
		$text = trim( preg_replace( '/\s+/u', ' ', (string) $text ) );
		if ( mb_strlen( $text ) <= $limit ) {
			return $text;
		}
		$cut   = mb_substr( $text, 0, $limit + 1 );
		$space = function_exists( 'mb_strrpos' ) ? mb_strrpos( $cut, ' ' ) : strrpos( $cut, ' ' );
		if ( false !== $space && $space > $limit * 0.6 ) {
			$cut = mb_substr( $cut, 0, $space );
		} else {
			$cut = mb_substr( $text, 0, $limit );
		}
		return rtrim( $cut, " \t,.;:–—-" ) . '…';
	}

	/**
	 * Tidy a filled template: collapse spaces, drop dangling or doubled separators.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function clean( $text ) {
		// Values arrive HTML-escaped from the database (&amp;); output escapes them again.
		$text = html_entity_decode( (string) $text, ENT_QUOTES, 'UTF-8' );
		$text = trim( preg_replace( '/\s+/u', ' ', $text ) );
		$sep  = preg_quote( AriSEO_Options::separator(), '/' );
		if ( '' !== $sep ) {
			// "A - - B" → "A - B".
			$text = preg_replace( '/(?:\s*' . $sep . ')+\s*' . $sep . '\s*/u', ' ' . AriSEO_Options::separator() . ' ', $text );
			// Leading or trailing separator.
			$text = preg_replace( '/^\s*' . $sep . '\s*|\s*' . $sep . '\s*$/u', '', $text );
		}
		return trim( $text );
	}
}
