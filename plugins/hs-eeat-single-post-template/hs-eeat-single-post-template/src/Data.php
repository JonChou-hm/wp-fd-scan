<?php
/**
 * Reads the E-E-A-T details of a post and its author.
 *
 * Writers fill these in the "E-E-A-T details" box on the post screen
 * (Admin\PostFields) and in their profile (Admin\AuthorFields). Everything
 * that is shown on the page or in the schema comes from Data::for_post().
 *
 * @package HelloSatya\EEATPostTemplate
 */

namespace HelloSatya\EEATPostTemplate;

defined( 'ABSPATH' ) || exit;

/**
 * Post and author data.
 */
class Data extends Api {

	/**
	 * Post meta keys. The leading underscore hides them from the Custom Fields box.
	 */
	const META_ANSWER     = '_eeat_pt_quick_answer'; // The post's own summary (labelled "Summary" in the editor).
	const META_DISCLOSURE = '_eeat_pt_disclosure';
	const META_FAQ        = '_eeat_pt_faq';
	const META_SOURCES    = '_eeat_pt_sources';
	const META_REVIEWER   = '_eeat_pt_reviewer';
	const META_DISABLED   = '_eeat_pt_disabled';

	/**
	 * User meta keys.
	 */
	const USER_JOB_TITLE   = 'eeat_pt_job_title';
	const USER_CREDENTIALS = 'eeat_pt_credentials';
	const USER_EXPERTISE   = 'eeat_pt_expertise';
	const USER_PROFILES    = 'eeat_pt_profiles';

	/**
	 * Words read per minute, for the reading time.
	 */
	const WORDS_PER_MINUTE = 200;

	/**
	 * Post types that get the layout.
	 *
	 * @return string[]
	 */
	public static function post_types() {
		/**
		 * Filters the post types that get the E-E-A-T layout and fields.
		 *
		 * @param string[] $post_types Post type names. Default: post.
		 */
		return (array) apply_filters( 'eeat_pt_post_types', array( 'post' ) );
	}

	/**
	 * Whether a post gets the layout: right post type, and not switched off for it.
	 *
	 * @param \WP_Post|int|null $post Post.
	 * @return bool
	 */
	public static function is_enabled( $post = null ) {
		$post = get_post( $post );
		if ( ! $post || ! in_array( $post->post_type, self::post_types(), true ) ) {
			return false;
		}
		return ! get_post_meta( $post->ID, self::META_DISABLED, true );
	}

	/**
	 * The placement in effect: auto, template or manual.
	 *
	 * "template" on a block theme needs register_block_template() (WordPress 6.7);
	 * on older versions it falls back to "auto".
	 *
	 * @return string
	 */
	public static function placement() {
		$placement = (string) self::get_setting( 'placement', 'auto' );
		if ( 'template' === $placement && wp_is_block_theme() && ! function_exists( 'register_block_template' ) ) {
			return 'auto';
		}
		return in_array( $placement, array( 'auto', 'template', 'manual' ), true ) ? $placement : 'auto';
	}

	/**
	 * Everything the templates and the schema need for one post.
	 *
	 * @param \WP_Post|int|null $post Post.
	 * @return array<string, mixed>|null Null when there is no post.
	 */
	public static function for_post( $post = null ) {
		static $cache = array();

		$post = get_post( $post );
		if ( ! $post ) {
			return null;
		}
		if ( isset( $cache[ $post->ID ] ) ) {
			return $cache[ $post->ID ];
		}

		$published = (int) get_post_time( 'U', true, $post );
		$modified  = (int) get_post_modified_time( 'U', true, $post );
		$reviewer  = (int) get_post_meta( $post->ID, self::META_REVIEWER, true );

		$disclosure = trim( (string) get_post_meta( $post->ID, self::META_DISCLOSURE, true ) );
		if ( '' === $disclosure ) {
			$disclosure = trim( (string) self::get_setting( 'default_disclosure', '' ) );
		}

		$data = array(
			'post_id'      => $post->ID,
			'title'        => get_the_title( $post ),
			'url'          => get_permalink( $post ),
			'excerpt'      => self::excerpt( $post ),
			'image'        => (string) get_the_post_thumbnail_url( $post, 'full' ),
			'published'    => $published,
			'modified'     => $modified,
			'show_updated' => (bool) self::get_setting( 'show_updated', 1 ) && $modified - $published >= DAY_IN_SECONDS,
			'reading_time' => self::get_setting( 'show_reading_time', 1 ) ? self::reading_time( $post->post_content ) : 0,
			'author'       => self::person( (int) $post->post_author ),
			'reviewer'     => $reviewer && $reviewer !== (int) $post->post_author ? self::person( $reviewer ) : null,
			'summary'      => self::summary( $post ),
			'disclosure'   => $disclosure,
			'faq'          => self::faq( $post->ID ),
			'sources'      => self::sources( (string) get_post_meta( $post->ID, self::META_SOURCES, true ) ),
			'policy_url'   => (string) self::get_setting( 'editorial_url', '' ),
			'policy_label' => (string) self::get_setting( 'editorial_label', '' ),
		);

		/**
		 * Filters the E-E-A-T data of a post before it is shown or put in the schema.
		 *
		 * @param array    $data Post data.
		 * @param \WP_Post $post The post.
		 */
		$cache[ $post->ID ] = (array) apply_filters( 'eeat_pt_post_data', $data, $post );
		return $cache[ $post->ID ];
	}

	/**
	 * The summary shown under the title: the post's own summary, or else its
	 * hand-written excerpt. Empty when it has neither (an automatic excerpt
	 * would only repeat the first paragraph).
	 *
	 * @param \WP_Post $post Post.
	 * @return string
	 */
	public static function summary( $post ) {
		$summary = trim( (string) get_post_meta( $post->ID, self::META_ANSWER, true ) );
		if ( '' === $summary ) {
			$summary = trim( wp_strip_all_tags( $post->post_excerpt ) );
		}
		return $summary;
	}

	/**
	 * The headings of a post for the table of contents, with the id each one
	 * gets on the page (see Frontend::add_heading_ids(), which uses the same ids).
	 *
	 * @param \WP_Post|int $post Post.
	 * @return array<int, array{level: int, text: string, id: string}>
	 */
	public static function headings( $post ) {
		$post = get_post( $post );
		if ( ! $post ) {
			return array();
		}
		$max      = '2' === (string) self::get_setting( 'toc_levels', '3' ) ? 2 : 3;
		$headings = array();
		$used     = array();
		// The saved content, not rendered: rendering blocks here would render this
		// plugin's own section block, which asks for the headings again (recursion).
		// Heading blocks and classic content keep their <h2>–<h6> in the saved markup.
		if ( preg_match_all( '#<h([2-6])(\s[^>]*)?>(.*?)</h\1>#is', (string) $post->post_content, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $match ) {
				$id = self::heading_id( $match[2], $match[3], $used );
				if ( (int) $match[1] > $max || '' === $id ) {
					continue;
				}
				$headings[] = array(
					'level' => (int) $match[1],
					'text'  => trim( wp_strip_all_tags( $match[3] ) ),
					'id'    => $id,
				);
			}
		}
		return $headings;
	}

	/**
	 * The id of a heading: its own id attribute, or one made from its text.
	 * Repeated ids get -2, -3 and so on.
	 *
	 * @param string             $attributes The heading's attributes.
	 * @param string             $inner      The heading's inner HTML.
	 * @param array<string, int> $used       Ids used so far on the page (updated).
	 * @return string Empty for a heading without text.
	 */
	public static function heading_id( $attributes, $inner, array &$used ) {
		if ( preg_match( '/\sid=(["\'])(.*?)\1/i', (string) $attributes, $id_match ) ) {
			$id = $id_match[2];
		} else {
			$id = sanitize_title( wp_strip_all_tags( $inner ) );
			if ( '' === $id ) {
				return '';
			}
			if ( preg_match( '/^\d/', $id ) ) {
				$id = 'h-' . $id;
			}
		}
		if ( isset( $used[ $id ] ) ) {
			++$used[ $id ];
			$id .= '-' . $used[ $id ];
		} else {
			$used[ $id ] = 1;
		}
		return $id;
	}

	/**
	 * Related posts: the newest published posts that share a category.
	 *
	 * @param int $post_id Post ID.
	 * @param int $count   How many.
	 * @return \WP_Post[]
	 */
	public static function related( $post_id, $count ) {
		$count      = max( 1, min( 8, (int) $count ) );
		$categories = wp_get_post_categories( $post_id );
		$args       = array(
			'post_type'           => get_post_type( $post_id ),
			'post_status'         => 'publish',
			'posts_per_page'      => $count + 1, // One extra, as the current post is left out below.
			'ignore_sticky_posts' => true,
			'no_found_rows'       => true,
		);
		if ( $categories ) {
			$args['category__in'] = $categories;
		}

		/**
		 * Filters the query for related posts.
		 *
		 * @param array $args    WP_Query arguments.
		 * @param int   $post_id The current post.
		 */
		$query = new \WP_Query( apply_filters( 'eeat_pt_related_query', $args, $post_id ) );
		$posts = array();
		foreach ( $query->posts as $item ) {
			if ( $item instanceof \WP_Post && (int) $item->ID !== (int) $post_id ) {
				$posts[] = $item;
			}
		}
		return array_slice( $posts, 0, $count );
	}

	/**
	 * The social network of a profile link, for its icon: a service name of
	 * the core Social Icon block, or "chain" for any other website.
	 *
	 * @param string $url Link.
	 * @return string
	 */
	public static function social_service( $url ) {
		$host     = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$host     = (string) preg_replace( '/^(www|m|mobile)\./', '', $host );
		$services = array(
			'github.com'             => 'github',
			'linkedin.com'           => 'linkedin',
			'x.com'                  => 'x',
			'twitter.com'            => 'x',
			'facebook.com'           => 'facebook',
			'instagram.com'          => 'instagram',
			'youtube.com'            => 'youtube',
			'youtu.be'               => 'youtube',
			'wordpress.org'          => 'wordpress',
			'profiles.wordpress.org' => 'wordpress',
			'tiktok.com'             => 'tiktok',
			'threads.net'            => 'threads',
			'threads.com'            => 'threads',
			'bsky.app'               => 'bluesky',
			'medium.com'             => 'medium',
			'dribbble.com'           => 'dribbble',
			'behance.net'            => 'behance',
			'pinterest.com'          => 'pinterest',
			'reddit.com'             => 'reddit',
			'twitch.tv'              => 'twitch',
			'tumblr.com'             => 'tumblr',
			'vimeo.com'              => 'vimeo',
			'mastodon.social'        => 'mastodon',
			'gitlab.com'             => 'gitlab',
			'codepen.io'             => 'codepen',
			'patreon.com'            => 'patreon',
			'wa.me'                  => 'whatsapp',
		);
		if ( isset( $services[ $host ] ) ) {
			return $services[ $host ];
		}
		foreach ( $services as $domain => $service ) {
			$suffix = '.' . $domain;
			if ( substr( $host, -strlen( $suffix ) ) === $suffix ) {
				return $service;
			}
		}
		return 'chain';
	}

	/**
	 * A plain-text summary of the post: its excerpt, or the start of its content.
	 *
	 * Doesn't use get_the_excerpt(): that runs the_content, where this plugin
	 * adds its parts, which would call back into Data::for_post().
	 *
	 * @param \WP_Post $post Post.
	 * @return string
	 */
	public static function excerpt( $post ) {
		$summary = self::summary( $post );
		if ( '' !== $summary ) {
			return $summary;
		}
		$text = excerpt_remove_blocks( strip_shortcodes( $post->post_content ) );
		return wp_trim_words( wp_strip_all_tags( $text ), 55, '…' );
	}

	/**
	 * A user's public details: name, links, avatar and their E-E-A-T profile fields.
	 *
	 * @param int $user_id User ID.
	 * @return array<string, mixed>|null Null when the user doesn't exist.
	 */
	public static function person( $user_id ) {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return null;
		}

		$website = (string) $user->user_url;

		return array(
			'id'          => $user->ID,
			'name'        => $user->display_name,
			'archive_url' => get_author_posts_url( $user->ID ),
			'website'     => $website,
			'avatar'      => (string) get_avatar_url( $user->ID, array( 'size' => 192 ) ),
			'bio'         => (string) get_the_author_meta( 'description', $user->ID ),
			'job_title'   => (string) get_user_meta( $user->ID, self::USER_JOB_TITLE, true ),
			'credentials' => (string) get_user_meta( $user->ID, self::USER_CREDENTIALS, true ),
			'expertise'   => self::split_list( (string) get_user_meta( $user->ID, self::USER_EXPERTISE, true ) ),
			'profiles'    => self::urls( (string) get_user_meta( $user->ID, self::USER_PROFILES, true ) ),
		);
	}

	/**
	 * The FAQ of a post: a list of question and answer pairs, empty ones left out.
	 *
	 * @param int $post_id Post ID.
	 * @return array<int, array{q: string, a: string}>
	 */
	public static function faq( $post_id ) {
		$saved = get_post_meta( $post_id, self::META_FAQ, true );
		$faq   = array();
		foreach ( is_array( $saved ) ? $saved : array() as $row ) {
			$question = isset( $row['q'] ) ? trim( (string) $row['q'] ) : '';
			$answer   = isset( $row['a'] ) ? trim( (string) $row['a'] ) : '';
			if ( '' !== $question && '' !== $answer ) {
				$faq[] = array(
					'q' => $question,
					'a' => $answer,
				);
			}
		}
		return $faq;
	}

	/**
	 * Parse the sources box: one per line, "Title | https://link" or just the link.
	 *
	 * @param string $text Saved text.
	 * @return array<int, array{title: string, url: string}>
	 */
	public static function sources( $text ) {
		$sources = array();
		foreach ( (array) preg_split( '/\R/', $text ) as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			$title = '';
			$url   = $line;
			if ( false !== strpos( $line, '|' ) ) {
				list( $title, $url ) = array_map( 'trim', explode( '|', $line, 2 ) );
			}
			$url = self::clean_url( $url );
			if ( '' === $url ) {
				continue;
			}
			$sources[] = array(
				'title' => '' !== $title ? $title : self::url_label( $url ),
				'url'   => $url,
			);
		}
		return $sources;
	}

	/**
	 * Valid http(s) links from text with one link per line.
	 *
	 * @param string $text Saved text.
	 * @return string[]
	 */
	public static function urls( $text ) {
		$urls = array();
		foreach ( (array) preg_split( '/\R/', $text ) as $line ) {
			$url = self::clean_url( (string) $line );
			if ( '' !== $url ) {
				$urls[] = $url;
			}
		}
		return array_values( array_unique( $urls ) );
	}

	/**
	 * Split a comma separated list, trimmed, empty items left out.
	 *
	 * @param string $text Saved text.
	 * @return string[]
	 */
	public static function split_list( $text ) {
		return array_values(
			array_filter(
				array_map( 'trim', explode( ',', $text ) ),
				static function ( $item ) {
					return '' !== $item;
				}
			)
		);
	}

	/**
	 * A clean http(s) link, or an empty string for anything else.
	 *
	 * On its own, esc_url_raw() would turn plain text such as "my site" into
	 * "http://my%20site", so the text must already look like a link.
	 *
	 * @param string $url Text to check.
	 * @return string
	 */
	public static function clean_url( $url ) {
		$url = trim( $url );
		if ( ! preg_match( '#^https?://[^\s/$.?\#][^\s]*$#i', $url ) ) {
			return '';
		}
		return esc_url_raw( $url, array( 'http', 'https' ) );
	}

	/**
	 * A short label for a link: its host without "www.", e.g. linkedin.com.
	 *
	 * @param string $url Link.
	 * @return string
	 */
	public static function url_label( $url ) {
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		return '' !== $host ? preg_replace( '/^www\./', '', $host ) : $url;
	}

	/**
	 * Estimated reading time in minutes (at least 1).
	 *
	 * Counts words by whitespace, so it also works for languages that
	 * str_word_count() doesn't understand.
	 *
	 * @param string $content Post content.
	 * @return int
	 */
	public static function reading_time( $content ) {
		$text  = trim( wp_strip_all_tags( strip_shortcodes( (string) $content ) ) );
		$words = '' === $text ? 0 : count( (array) preg_split( '/\s+/u', $text ) );
		return max( 1, (int) ceil( $words / self::WORDS_PER_MINUTE ) );
	}
}
