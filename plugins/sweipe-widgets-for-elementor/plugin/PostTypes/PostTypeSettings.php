<?php
/**
 * Post type enable/disable settings.
 *
 * @package MobiusStudio\SweipeWidgets\PostTypes
 */

namespace MobiusStudio\SweipeWidgets\PostTypes;

/**
 * Reads and writes the per-CPT on/off switches.
 *
 * Two flags per post type:
 *   `enabled` — register the post type and its taxonomy at all. Off means no admin
 *               menu, no single URLs, no REST route.
 *   `archive` — register the post type's archive (`/portfolio/`). Off leaves singles
 *               working but makes the archive URL 404, which is what a demo that
 *               ships no portfolio items wants.
 *
 * Round 5 (#135) adds three presentation keys, all optional and all "empty = the
 * historical default" (the same shape as the 404 options):
 *   `archive_title`       — the archive H1. Empty = the post type's plural label
 *                           ("Portfolios"), which is what every demo was stuck with.
 *   `archive_description` — a sentence under the H1. Empty = nothing (the plugin
 *                           deliberately suppresses the registration description).
 *   `slug`                — the rewrite base, i.e. the archive/single URL segment.
 *                           Empty = the post type key. Changing it re-flushes rewrites.
 *
 * Storage: the standalone option `sweipe_post_types`, shaped
 *
 *     array(
 *         'portfolio'    => array( 'enabled' => true,  'archive' => false ),
 *         'testimonials' => array( 'enabled' => false, 'archive' => false ),
 *     )
 *
 * A demo spec can therefore just write it:
 *
 *     update_option( 'sweipe_post_types', array(
 *         'portfolio'    => array( 'enabled' => false ),
 *         'testimonials' => array( 'enabled' => false ),
 *     ) );
 *
 * Anything absent falls back to the historical default (everything on), so an
 * untouched site — and every bundle exported before this option existed — behaves
 * exactly as it did before.
 *
 * The legacy `sweipe_plugin_settings['post_types'][n]['is_active']` list that the admin
 * Post Types screen has always written is still honoured: `is_enabled()` treats an
 * explicit `false` there as a disable. `sweipe_post_types` wins when it names the type.
 */
class PostTypeSettings {

	/**
	 * Option key holding the per-post-type switches.
	 */
	const OPTION = 'sweipe_post_types';

	/**
	 * Transient-ish flag: "re-flush rewrite rules on the next request".
	 */
	const FLUSH_FLAG = 'sweipe_post_types_flush';

	/**
	 * Default flags applied to any post type the option does not mention.
	 *
	 * @return array{enabled: bool, archive: bool, archive_title: string, archive_description: string, slug: string}
	 */
	public static function defaults(): array {
		return array(
			'enabled'             => true,
			'archive'             => true,
			'archive_title'       => '',
			'archive_description' => '',
			'slug'                => '',
			// #547: the words the post type and its taxonomy are CALLED. A site using
			// `portfolio` as its destinations, its recipes or its case studies renamed the
			// URL already; the page still said "Portfolio Category" over every term
			// archive, which is the plugin describing its own schema to a visitor.
			'label'               => '',
			'label_plural'        => '',
			'taxonomy_label'      => '',
			'taxonomy_label_plural' => '',
			// #560: the term archive's URL segment. #547 renamed the taxonomy and left it routed
			// at `/portfolio-category/`, so a course site's "Beginner" collection lived at
			// /portfolio-category/beginner/. Empty = the class's historical segment.
			'taxonomy_slug'       => '',
		);
	}

	/**
	 * The presentation keys: strings, empty means "use the default".
	 *
	 * @return array<int, string>
	 */
	private static function string_keys(): array {
		return array( 'archive_title', 'archive_description', 'slug', 'label', 'label_plural', 'taxonomy_label', 'taxonomy_label_plural', 'taxonomy_slug' );
	}

	/**
	 * Read the whole option, normalised.
	 *
	 * @return array<string, array<string, bool|string>>
	 */
	public static function all(): array {
		$raw = get_option( self::OPTION, array() );

		if ( ! is_array( $raw ) ) {
			return array();
		}

		$out = array();

		foreach ( $raw as $post_type => $flags ) {
			if ( ! is_string( $post_type ) ) {
				continue;
			}

			// Allow the terse `'portfolio' => false` shorthand.
			if ( is_bool( $flags ) ) {
				$flags = array( 'enabled' => $flags );
			}

			if ( ! is_array( $flags ) ) {
				continue;
			}

			$entry = array(
				'enabled' => isset( $flags['enabled'] ) ? (bool) $flags['enabled'] : self::defaults()['enabled'],
				// A disabled post type has no archive either, whatever the flag says.
				'archive' => isset( $flags['archive'] ) ? (bool) $flags['archive'] : self::defaults()['archive'],
			);

			foreach ( self::string_keys() as $key ) {
				$entry[ $key ] = isset( $flags[ $key ] ) && is_scalar( $flags[ $key ] )
					? trim( (string) $flags[ $key ] )
					: self::defaults()[ $key ];
			}

			$out[ $post_type ] = $entry;
		}

		return $out;
	}

	/**
	 * Flags for one post type, with defaults filled in.
	 *
	 * @param string $post_type Post type key (matches AbstractPostType::get_id()).
	 * @return array<string, bool|string>
	 */
	public static function get( string $post_type ): array {
		$all = self::all();

		return isset( $all[ $post_type ] )
			? array_merge( self::defaults(), $all[ $post_type ] )
			: self::defaults();
	}

	/**
	 * The archive H1 for a post type, or '' to keep the post type's plural label.
	 *
	 * @param string $post_type Post type key.
	 * @return string
	 */
	public static function archive_title( string $post_type ): string {
		/**
		 * Filter the CPT archive title. Runs last, so a child theme keeps the final word.
		 *
		 * @since 5.2
		 * @param string $title     Configured title ('' = the post type's plural label).
		 * @param string $post_type Post type key.
		 */
		return (string) apply_filters( 'sweipe_cpt_archive_title', (string) self::get( $post_type )['archive_title'], $post_type );
	}

	/**
	 * The archive description for a post type, or '' for none.
	 *
	 * @param string $post_type Post type key.
	 * @return string
	 */
	public static function archive_description( string $post_type ): string {
		return (string) self::get( $post_type )['archive_description'];
	}

	/**
	 * A configured name, or the caller's own default (#547).
	 *
	 * @param string $post_type Post type key.
	 * @param string $key       One of label, label_plural, taxonomy_label, taxonomy_label_plural.
	 * @param string $fallback  The class's own word.
	 * @return string
	 */
	public static function name( string $post_type, string $key, string $fallback ): string {
		$value = trim( (string) ( self::get( $post_type )[ $key ] ?? '' ) );

		return '' !== $value ? $value : $fallback;
	}

	/**
	 * The rewrite slug for a post type, falling back to the post type key.
	 *
	 * @param string $post_type Post type key.
	 * @return string
	 */
	public static function slug( string $post_type ): string {
		$slug = sanitize_title( (string) self::get( $post_type )['slug'] );

		return '' !== $slug ? $slug : $post_type;
	}

	/**
	 * The rewrite slug for a post type's taxonomy, or the class's own segment (#560).
	 *
	 * @param string $post_type Post type key.
	 * @param string $fallback  The historical segment, e.g. `portfolio-category`.
	 * @return string
	 */
	/**
	 * #566: the words and the segment a post type falls back to when its name fields are
	 * empty: the Post Types screen's placeholders. The registration code passes the same
	 * strings to name() and taxonomy_slug().
	 *
	 * @param string $post_type Post type key.
	 * @return array{label: string, label_plural: string, taxonomy_label: string, taxonomy_label_plural: string, taxonomy_slug: string}
	 */
	public static function name_defaults( string $post_type ): array {
		$defaults = array(
			'portfolio'    => array( 'Portfolio', 'Portfolios', 'Portfolio Category', 'Portfolio Categories', 'portfolio-category' ),
			'testimonials' => array( 'Testimonial', 'Testimonials', 'Testimonial Category', 'Testimonial Categories', 'testimonial-category' ),
		);
		$row = $defaults[ $post_type ] ?? array( $post_type, $post_type, '', '', '' );

		return array(
			'label'                 => $row[0],
			'label_plural'          => $row[1],
			'taxonomy_label'        => $row[2],
			'taxonomy_label_plural' => $row[3],
			'taxonomy_slug'         => $row[4],
		);
	}

	public static function taxonomy_slug( string $post_type, string $fallback ): string {
		$slug = sanitize_title( (string) ( self::get( $post_type )['taxonomy_slug'] ?? '' ) );

		return '' !== $slug ? $slug : $fallback;
	}

	/**
	 * Whether a post type should be registered at all.
	 *
	 * @param string $post_type Post type key.
	 * @return bool
	 */
	public static function is_enabled( string $post_type ): bool {
		$all = self::all();

		if ( isset( $all[ $post_type ] ) ) {
			return $all[ $post_type ]['enabled'];
		}

		/**
		 * The default for a post type the option does not name.
		 *
		 * RS-1: the restaurant post types (menu_item, modifier_group, location) answer
		 * false here on a general build and true on the restaurant vertical, so a
		 * general site does not grow a Menu screen it never asked for — and can still
		 * switch it on in Post Types, which writes the option and ends the question.
		 *
		 * @since 5.3
		 * @param bool   $enabled   The legacy admin-toggle answer.
		 * @param string $post_type Post type key.
		 */
		return (bool) apply_filters( 'sweipe_post_type_default_enabled', self::legacy_is_active( $post_type ), $post_type );
	}

	/**
	 * Whether a post type should get a public archive.
	 *
	 * Always false for a disabled post type.
	 *
	 * @param string $post_type Post type key.
	 * @return bool
	 */
	public static function has_archive( string $post_type ): bool {
		if ( ! self::is_enabled( $post_type ) ) {
			return false;
		}

		return self::get( $post_type )['archive'];
	}

	/**
	 * Write the flags for one post type and flush rewrite rules.
	 *
	 * Rewrites must be flushed because both switches change the rule set: `enabled`
	 * adds/removes the whole `portfolio` rule group, `archive` adds/removes the
	 * `/portfolio/` (and paged) rules. Without a flush the old rules keep resolving
	 * until someone happens to re-save permalinks.
	 *
	 * @param string $post_type Post type key.
	 * @param array  $flags     Any subset of { enabled, archive, archive_title, archive_description, slug }.
	 * @return void
	 */
	public static function set( string $post_type, array $flags ): void {
		$all = self::all();

		$current = $all[ $post_type ] ?? self::defaults();

		if ( isset( $flags['enabled'] ) ) {
			$current['enabled'] = (bool) $flags['enabled'];
		}

		if ( isset( $flags['archive'] ) ) {
			$current['archive'] = (bool) $flags['archive'];
		}

		foreach ( self::string_keys() as $key ) {
			if ( isset( $flags[ $key ] ) && is_scalar( $flags[ $key ] ) ) {
				$current[ $key ] = trim( (string) $flags[ $key ] );
			}
		}

		$all[ $post_type ] = array_merge( self::defaults(), $current );

		update_option( self::OPTION, $all );

		self::flush();
	}

	/**
	 * Re-register the post types, then rebuild the rewrite rules.
	 *
	 * A plain `flush_rewrite_rules()` is not enough here. The rules are generated from
	 * the post type objects registered on `init` — which happened *before* the option
	 * was written, using the old flags. Flushing at that point just rewrites the same
	 * rules back. So re-register first (register_post_type() overwrites the existing
	 * object) and only then flush, so the new `has_archive`/enabled values are what the
	 * rule set is built from.
	 *
	 * Deferred to `shutdown` so several writes in one request collapse into one flush.
	 *
	 * @return void
	 */
	public static function flush(): void {
		if ( did_action( 'shutdown' ) ) {
			self::rebuild();
			return;
		}

		// Guard against queueing the flush more than once per request.
		static $queued = false;

		if ( $queued ) {
			return;
		}

		$queued = true;

		add_action( 'shutdown', array( __CLASS__, 'rebuild' ) );
	}

	/**
	 * Re-register every post type against the current flags and flush the rules.
	 *
	 * A post type that is now disabled is unregistered outright, so its rules go away
	 * instead of lingering until the next `init`.
	 *
	 * @return void
	 */
	public static function rebuild(): void {
		foreach ( self::post_type_classes() as $id => $class ) {
			/** @var AbstractPostType $instance */
			$instance = new $class();

			// Always tear down first. register_post_type() on its own would replace the
			// post type *object*, but the archive rewrite rules and the permastruct the
			// first registration pushed into $wp_rewrite stay behind — so turning
			// `archive` off would leave /portfolio/ resolving until someone re-saved
			// permalinks. unregister_post_type() removes those too.
			if ( post_type_exists( $instance->get_post_type() ) ) {
				unregister_post_type( $instance->get_post_type() );
			}

			if ( taxonomy_exists( $instance->get_taxonomy() ) ) {
				unregister_taxonomy( $instance->get_taxonomy() );
			}

			if ( self::is_enabled( $id ) ) {
				// Re-register against the new flags (AbstractPostType reads them via
				// PostTypeSettings::has_archive() in get_default_post_type_args()).
				$instance->register();
			}
		}

		// $wp_rewrite has already built and cached its rule array for this request.
		// flush_rewrite_rules() would happily write that stale array straight back to
		// the option, so reset the object first and let it regenerate from the post
		// types we just re-registered.
		global $wp_rewrite;

		if ( $wp_rewrite instanceof \WP_Rewrite ) {
			$wp_rewrite->init();
		}

		flush_rewrite_rules();

		// Safety net: if anything above ran too early/late to produce correct rules,
		// this flag makes the next request re-flush once, after `init` has registered
		// every post type from scratch. See Plugin::maybe_flush_post_type_rewrites().
		update_option( self::FLUSH_FLAG, 1, false );
	}

	/**
	 * Map of post type id => concrete AbstractPostType class in this directory.
	 *
	 * @return array<string, class-string<AbstractPostType>>
	 */
	private static function post_type_classes(): array {
		$classes = array();
		$files   = glob( __DIR__ . '/*.php' );

		foreach ( (array) $files as $file ) {
			$class = __NAMESPACE__ . '\\' . basename( $file, '.php' );

			if ( ! class_exists( $class ) || ! is_subclass_of( $class, AbstractPostType::class ) ) {
				continue;
			}

			/** @var AbstractPostType $instance */
			$instance                          = new $class();
			$classes[ $instance->get_id() ] = $class;
		}

		return $classes;
	}

	/**
	 * The historical `sweipe_plugin_settings['post_types']` on/off list.
	 *
	 * @param string $post_type Post type key.
	 * @return bool
	 */
	private static function legacy_is_active( string $post_type ): bool {
		$settings = get_option( 'sweipe_plugin_settings', array() );

		if ( ! is_array( $settings ) || empty( $settings['post_types'] ) || ! is_array( $settings['post_types'] ) ) {
			return true;
		}

		foreach ( $settings['post_types'] as $entry ) {
			if ( is_array( $entry ) && isset( $entry['id'] ) && $entry['id'] === $post_type ) {
				return ! isset( $entry['is_active'] ) || (bool) $entry['is_active'];
			}
		}

		return true;
	}
}
