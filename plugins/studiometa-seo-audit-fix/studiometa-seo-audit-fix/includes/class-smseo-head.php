<?php
/**
 * The search description and structured data, on a site with no SEO plugin.
 *
 * WordPress prints no meta description of its own, so a site without Yoast,
 * Rank Math or the like had none, and this plugin refused to write one: "install
 * an SEO plugin first". A new customer (aarenocare.ca) met that on their first
 * Tasks screen, for every page. Now the description is stored by this plugin
 * (SMSEO_Content_Source::OWN_DESCRIPTION_KEY) and printed here, with the
 * structured data from SMSEO_Schema.
 *
 * Only what was written for a page is printed: no description is made up from
 * an excerpt. With an SEO plugin active nothing is printed, and the stored
 * descriptions are moved into that plugin (move_to_seo_plugin), so a page never
 * carries two.
 *
 * A theme can print its own description and JSON-LD too (the studiometa theme
 * prints both), so the head is read before anything is added: the finished page
 * comes through WordPress's template enhancement output buffer (6.9), and ours
 * goes into its head only where the page has none.
 *
 * @package StudioMeta_SEO_Audit_Fix
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SMSEO_Head {

	/** Set to the SEO plugin once every stored description was moved into it. */
	const MOVED_OPTION = 'smseo_own_descriptions_moved';

	/** Descriptions moved per admin page load: Yoast saves each post to pick its up. */
	const MOVE_BATCH = 50;

	public static function register_public() {
		// Not yet: SEO plugins that load after this one are not defined when this
		// runs.
		add_action( 'template_redirect', array( __CLASS__, 'prepare_page' ) );
	}

	public static function prepare_page() {
		if ( '' !== SMSEO_Content_Source::detect_seo_plugin() ) {
			return;
		}
		add_filter( 'pre_get_document_title', array( __CLASS__, 'filter_title' ), 20 );
		// Registering the filter is what makes WordPress buffer the template.
		add_filter( 'wp_template_enhancement_output_buffer', array( __CLASS__, 'filter_page' ) );
	}

	/** The search title written for the page being shown, in place of WordPress's. */
	public static function filter_title( $title ) {
		if ( ! is_singular() && ! is_front_page() && ! is_home() ) {
			return $title;
		}
		$id   = get_queried_object_id();
		$ours = $id ? trim( (string) get_post_meta( $id, SMSEO_Content_Source::OWN_TITLE_KEY, true ) ) : '';
		// WordPress prints what this returns as it is.
		return '' === $ours ? $title : esc_html( $ours );
	}

	public static function register() {
		add_action( 'admin_init', array( __CLASS__, 'move_to_seo_plugin' ) );
	}

	/** The description of the page being shown, or '' for none. */
	public static function current_description() {
		if ( is_singular() || is_front_page() || is_home() ) {
			$id = get_queried_object_id();
			if ( is_home() && ! $id ) {
				// The front page lists the latest posts: there is no page to read.
				return '';
			}
			return $id ? (string) get_post_meta( $id, SMSEO_Content_Source::OWN_DESCRIPTION_KEY, true ) : '';
		}
		if ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			return $term instanceof WP_Term ? (string) get_term_meta( $term->term_id, SMSEO_Content_Source::OWN_DESCRIPTION_KEY, true ) : '';
		}
		return '';
	}

	/**
	 * Add what the head is missing to a finished page.
	 *
	 * @param string $html The page as WordPress, the theme and other plugins printed it.
	 * @return string
	 */
	public static function filter_page( $html ) {
		$html = (string) $html;
		if ( '' !== SMSEO_Content_Source::detect_seo_plugin() ) {
			return $html;
		}
		$end = self::head_end( $html );
		if ( null === $end ) {
			return $html;
		}
		$additions = self::additions( substr( $html, 0, $end ) );
		return '' === $additions ? $html : substr( $html, 0, $end ) . $additions . substr( $html, $end );
	}

	/**
	 * Where the head closes: the "</head>" that the body follows, so that the
	 * same text inside a script is not taken for it.
	 *
	 * @return int|null
	 */
	private static function head_end( $html ) {
		if ( preg_match( '~</head\s*>(?=\s*(?:<!--.*?-->\s*)*<body[\s>/])~is', $html, $found, PREG_OFFSET_CAPTURE ) ) {
			return $found[0][1];
		}
		$at = stripos( $html, '</head>' );
		return false === $at ? null : $at;
	}

	/**
	 * What this plugin adds to a head that already reads $head: a description
	 * when it has none, structured data when it has none.
	 */
	public static function additions( $head ) {
		$out         = '';
		$description = trim( self::current_description() );
		if ( '' !== $description && ! self::has_description( $head ) ) {
			$out .= '<meta name="description" content="' . esc_attr( $description ) . '" />' . "\n";
		}
		if ( false === stripos( $head, 'application/ld+json' ) ) {
			$out .= SMSEO_Schema::jsonld();
		}
		return $out;
	}

	/** Whether this HTML already has a meta description. */
	public static function has_description( $html ) {
		return (bool) preg_match( '/<meta\s[^>]*name\s*=\s*["\']?description["\'\s\/>]/i', (string) $html );
	}

	/**
	 * Move stored descriptions into the SEO plugin the owner installed.
	 *
	 * A value the SEO plugin already has for that page is kept: it was written
	 * there by hand. Ours is removed either way, so the plugin that prints the
	 * description is the one that holds it, and Undo writes back to the same
	 * place. Done a batch at a time on admin page loads.
	 */
	public static function move_to_seo_plugin() {
		$plugin = SMSEO_Content_Source::detect_seo_plugin();
		if ( '' === $plugin || get_option( self::MOVED_OPTION ) === $plugin || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		global $wpdb;
		$key = SMSEO_Content_Source::OWN_DESCRIPTION_KEY;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a one-off scan by meta key, nothing to cache.
		$posts = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s LIMIT %d", $key, self::MOVE_BATCH ) );
		$their = SMSEO_Content_Source::META_DESCRIPTION_KEYS[ $plugin ] ?? '';
		if ( '' === $their ) {
			return;
		}
		foreach ( $posts as $row ) {
			$post_id = (int) $row->post_id;
			// The active plugin's own field only: get_meta_description() also
			// reads fields a removed SEO plugin left behind, and one of those
			// made a description be dropped instead of moved.
			if ( '' === SMSEO_Content_Source::stored_value( $post_id, 'description' ) ) {
				SMSEO_Content_Source::set_meta_description( $post_id, (string) $row->meta_value );
			}
			delete_post_meta( $post_id, $key );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- as above.
		$terms = $wpdb->get_results( $wpdb->prepare( "SELECT tm.term_id, tm.meta_value, tt.taxonomy FROM {$wpdb->termmeta} tm JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = tm.term_id WHERE tm.meta_key = %s LIMIT %d", $key, self::MOVE_BATCH ) );
		foreach ( $terms as $row ) {
			$term_id = (int) $row->term_id;
			$current = SMSEO_Content_Source::get_term_meta_description( $term_id, (string) $row->taxonomy );
			// null: an SEO plugin whose storage is unknown. Ours is kept, unprinted.
			if ( null === $current ) {
				continue;
			}
			if ( '' === $current ) {
				SMSEO_Content_Source::set_term_meta_description( $term_id, (string) $row->taxonomy, (string) $row->meta_value );
			}
			delete_term_meta( $term_id, $key );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- as above.
		$titles = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s LIMIT %d", SMSEO_Content_Source::OWN_TITLE_KEY, self::MOVE_BATCH ) );
		$field  = SMSEO_Content_Source::TITLE_KEYS[ $plugin ] ?? '';
		foreach ( '' === $field ? array() : $titles as $row ) {
			$post_id = (int) $row->post_id;
			if ( '' === SMSEO_Content_Source::stored_value( $post_id, 'title' ) ) {
				SMSEO_Content_Source::set_seo_title( $post_id, (string) $row->meta_value );
			}
			delete_post_meta( $post_id, SMSEO_Content_Source::OWN_TITLE_KEY );
		}

		if ( count( $posts ) < self::MOVE_BATCH && count( $terms ) < self::MOVE_BATCH && count( $titles ) < self::MOVE_BATCH ) {
			update_option( self::MOVED_OPTION, $plugin, false );
		}
	}
}
