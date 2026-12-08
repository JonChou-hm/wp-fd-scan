<?php
/**
 * Plugin settings: generation defaults and how articles become posts.
 *
 * @package CormakBlog
 */

defined( 'ABSPATH' ) || exit;

/**
 * Stored in one option, always read through settings() so missing keys get defaults.
 */
class Cormak_Blog_Settings {

	const OPTION   = 'cormak_blog_settings';
	const WORDS    = array( 500, 1000, 1500, 2000, 3000 );
	const STYLES   = array( 'informational', 'expert', 'conversational', 'sales' );
	const MODES    = array( 'topic', 'keywords', 'business' );
	const STATUSES = array( 'draft', 'pending', 'publish', 'schedule' );

	/** Languages offered in the form; Cormak accepts any BCP 47 code. */
	public static function languages() {
		return array(
			'en' => 'English',
			'ru' => 'Русский',
			'uk' => 'Українська',
			'kk' => 'Қазақша',
			'de' => 'Deutsch',
			'fr' => 'Français',
			'es' => 'Español',
			'it' => 'Italiano',
			'pt' => 'Português',
			'nl' => 'Nederlands',
			'pl' => 'Polski',
			'cs' => 'Čeština',
			'ro' => 'Română',
			'sv' => 'Svenska',
			'fi' => 'Suomi',
			'da' => 'Dansk',
			'no' => 'Norsk',
			'el' => 'Ελληνικά',
			'tr' => 'Türkçe',
			'he' => 'עברית',
			'ar' => 'العربية',
			'fa' => 'فارسی',
			'hi' => 'हिन्दी',
			'id' => 'Bahasa Indonesia',
			'ms' => 'Bahasa Melayu',
			'th' => 'ไทย',
			'vi' => 'Tiếng Việt',
			'zh' => '中文（简体）',
			'ja' => '日本語',
			'ko' => '한국어',
			'uz' => 'Oʻzbekcha',
			'ky' => 'Кыргызча',
			'az' => 'Azərbaycan',
			'hy' => 'Հայերեն',
			'ka' => 'ქართული',
			'be' => 'Беларуская',
		);
	}

	/** The site language as a Cormak language code (en_US → en, pt_BR → pt). */
	public static function site_language() {
		$code = strtolower( substr( (string) get_locale(), 0, 2 ) );
		if ( 'nb' === $code || 'nn' === $code ) {
			$code = 'no';
		}
		return isset( self::languages()[ $code ] ) ? $code : 'en';
	}

	public static function defaults() {
		return array(
			'language'         => self::site_language(),
			'words'            => 1000,
			'style'            => 'informational',
			'audience'         => '',
			'about'            => (string) get_bloginfo( 'description' ),
			'with_images'      => true,
			'post_type'        => 'post',
			'status'           => 'draft',
			'interval_hours'   => 24,
			'publish_time'     => '09:00',
			'author'           => 0,
			'category'         => (int) get_option( 'default_category' ),
			'create_categories' => true,
			'add_tags'         => true,
			'blocks'           => true,
			'cover_in_content' => false,
			'internal_links'   => true,
			'seo_meta'         => true,
			'faq_schema'       => true,
			'meta_fallback'    => true,
			'auto_import'      => true,
		);
	}

	public static function get() {
		$stored = get_option( self::OPTION );
		return array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
	}

	/** Post types that can hold an article: public and with an editor. */
	public static function post_types() {
		$out = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			if ( 'attachment' === $type->name || ! post_type_supports( $type->name, 'editor' ) ) {
				continue;
			}
			$out[ $type->name ] = $type->labels->singular_name;
		}
		return $out;
	}

	/**
	 * Whether a user holds every capability an import with these options uses:
	 * create posts of the type, publish or schedule them, set another author,
	 * assign categories and tags, and create missing ones.
	 *
	 * The REST permission callbacks call it for the current user. WP-Cron rechecks
	 * it for the user who started the batch, so a revoked role stops queued imports.
	 */
	public static function can_import( array $options, $user_id ) {
		$user_id = (int) $user_id;
		$type    = get_post_type_object( (string) ( $options['post_type'] ?? '' ) );
		if ( ! $user_id || ! $type || ! $type->public || ! post_type_supports( $type->name, 'editor' ) || ! user_can( $user_id, Cormak_Blog_Rest::capability() ) || ! user_can( $user_id, $type->cap->create_posts ) ) {
			return false;
		}
		if ( in_array( $options['status'] ?? 'draft', array( 'publish', 'schedule' ), true ) && ! user_can( $user_id, $type->cap->publish_posts ) ) {
			return false;
		}
		if ( ! empty( $options['author'] ) && (int) $options['author'] !== $user_id && ! user_can( $user_id, $type->cap->edit_others_posts ) ) {
			return false;
		}
		foreach ( self::term_actions( $options ) as $name => $creates_terms ) {
			$taxonomy = get_taxonomy( $name );
			if ( ! $taxonomy || ! user_can( $user_id, $taxonomy->cap->assign_terms ) ) {
				return false;
			}
			if ( $creates_terms && ! user_can( $user_id, $taxonomy->cap->edit_terms ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Taxonomies an import with these options writes to, mapped to whether it may
	 * create missing terms there (the AI-suggested category, new tags).
	 */
	public static function term_actions( array $options ) {
		$type    = (string) ( $options['post_type'] ?? '' );
		$actions = array();
		if ( is_object_in_taxonomy( $type, 'category' ) && ( ! empty( $options['category'] ) || ! empty( $options['create_categories'] ) ) ) {
			$actions['category'] = ! empty( $options['create_categories'] );
		}
		if ( ! empty( $options['add_tags'] ) && is_object_in_taxonomy( $type, 'post_tag' ) ) {
			$actions['post_tag'] = true;
		}
		return $actions;
	}

	/** Form defaults for a user: switch off category and tag options their role cannot use. */
	public static function options_for_user( array $options, $user_id ) {
		$category = get_taxonomy( 'category' );
		$tag      = get_taxonomy( 'post_tag' );
		if ( ! $category || ! user_can( $user_id, $category->cap->assign_terms ) ) {
			$options['category']          = 0;
			$options['create_categories'] = false;
		} elseif ( ! user_can( $user_id, $category->cap->edit_terms ) ) {
			$options['create_categories'] = false;
		}
		if ( ! $tag || ! user_can( $user_id, $tag->cap->assign_terms ) || ! user_can( $user_id, $tag->cap->edit_terms ) ) {
			$options['add_tags'] = false;
		}
		return $options;
	}

	/** Validate one set of import options (from the settings form or a generation request). */
	public static function import_options( array $input, $base = null ) {
		$base  = is_array( $base ) ? $base : self::get();
		$types = self::post_types();
		$type  = isset( $input['post_type'] ) ? sanitize_key( $input['post_type'] ) : $base['post_type'];
		$type  = isset( $types[ $type ] ) ? $type : ( isset( $types['post'] ) ? 'post' : (string) key( $types ) );
		$status = isset( $input['status'] ) ? sanitize_key( $input['status'] ) : $base['status'];
		$time   = isset( $input['publish_time'] ) ? sanitize_text_field( (string) $input['publish_time'] ) : $base['publish_time'];
		$author = isset( $input['author'] ) ? absint( $input['author'] ) : (int) $base['author'];
		$bool   = static function ( $key ) use ( $input, $base ) {
			if ( ! array_key_exists( $key, $input ) ) {
				return (bool) $base[ $key ];
			}
			$value = $input[ $key ];
			return true === $value || 1 === $value || '1' === $value || 'true' === $value || 'on' === $value;
		};
		// Options grant nothing: can_import() checks the user's capabilities for each of them.
		return array(
			'post_type'         => $type,
			'status'            => in_array( $status, self::STATUSES, true ) ? $status : 'draft',
			'interval_hours'    => max( 1, min( 24 * 30, absint( $input['interval_hours'] ?? $base['interval_hours'] ) ) ),
			'publish_time'      => preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $time ) ? $time : '09:00',
			'author'            => $author && get_userdata( $author ) ? $author : 0,
			'category'          => absint( $input['category'] ?? $base['category'] ),
			'create_categories' => $bool( 'create_categories' ),
			'add_tags'          => $bool( 'add_tags' ),
			'blocks'            => $bool( 'blocks' ),
			'cover_in_content'  => $bool( 'cover_in_content' ),
			'internal_links'    => $bool( 'internal_links' ),
			'seo_meta'          => $bool( 'seo_meta' ),
			'auto_import'       => $bool( 'auto_import' ),
		);
	}

	/** Save the settings form. */
	public static function save( array $input ) {
		$current  = self::get();
		$words    = absint( $input['words'] ?? 0 );
		$style    = sanitize_key( $input['style'] ?? '' );
		$language = sanitize_text_field( (string) ( $input['language'] ?? '' ) );
		$import   = self::import_options( $input, array_merge( $current, array_fill_keys( array( 'create_categories', 'add_tags', 'blocks', 'cover_in_content', 'internal_links', 'seo_meta', 'auto_import' ), false ) ) );
		$values   = array_merge(
			$current,
			$import,
			array(
				'language'      => preg_match( '/^[a-z]{2,3}(?:-[A-Za-z0-9]{2,8})?$/', $language ) ? $language : $current['language'],
				'words'         => in_array( $words, self::WORDS, true ) ? $words : $current['words'],
				'style'         => in_array( $style, self::STYLES, true ) ? $style : $current['style'],
				'audience'      => substr( sanitize_text_field( (string) ( $input['audience'] ?? '' ) ), 0, 300 ),
				'about'         => substr( sanitize_textarea_field( (string) ( $input['about'] ?? '' ) ), 0, 2000 ),
				'with_images'   => ! empty( $input['with_images'] ),
				'faq_schema'    => ! empty( $input['faq_schema'] ),
				'meta_fallback' => ! empty( $input['meta_fallback'] ),
			)
		);
		update_option( self::OPTION, $values, false );
	}

	public static function style_labels() {
		return array(
			'informational'  => __( 'Informational — clear and useful', 'cormak-ai-blog-generator' ),
			'expert'         => __( 'Expert — deep and precise', 'cormak-ai-blog-generator' ),
			'conversational' => __( 'Conversational — friendly, like a talk', 'cormak-ai-blog-generator' ),
			'sales'          => __( 'Sales — benefits and a call to action', 'cormak-ai-blog-generator' ),
		);
	}

	public static function status_labels() {
		return array(
			'draft'    => __( 'Save as drafts', 'cormak-ai-blog-generator' ),
			'pending'  => __( 'Send for review (Pending)', 'cormak-ai-blog-generator' ),
			'publish'  => __( 'Publish right away', 'cormak-ai-blog-generator' ),
			'schedule' => __( 'Schedule: one post at a time', 'cormak-ai-blog-generator' ),
		);
	}

	/** Active SEO plugin whose title/description fields the importer fills, or ''. */
	public static function seo_plugin() {
		if ( defined( 'WPSEO_VERSION' ) ) {
			return 'yoast';
		}
		if ( class_exists( 'RankMath' ) || defined( 'RANK_MATH_VERSION' ) ) {
			return 'rankmath';
		}
		if ( defined( 'SEOPRESS_VERSION' ) ) {
			return 'seopress';
		}
		if ( defined( 'AIOSEO_VERSION' ) ) {
			return 'aioseo';
		}
		if ( defined( 'THE_SEO_FRAMEWORK_VERSION' ) ) {
			return 'tsf';
		}
		return '';
	}

	public static function seo_plugin_name() {
		$names = array(
			'yoast'    => 'Yoast SEO',
			'rankmath' => 'Rank Math',
			'seopress' => 'SEOPress',
			'aioseo'   => 'All in One SEO',
			'tsf'      => 'The SEO Framework',
		);
		return $names[ self::seo_plugin() ] ?? '';
	}
}
