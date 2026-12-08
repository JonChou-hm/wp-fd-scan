<?php
/**
 * Elementor content adapter (optional; no dependency on Elementor's code).
 *
 * @package Linkastra
 */

namespace Linkastra\BrokenLinkScanner\Content;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads links from Elementor's stored page data (`_elementor_data` post meta).
 *
 * Applies only when Elementor is active and the post is built with it
 * (`_elementor_edit_mode` = builder). Otherwise the post's own content is
 * scanned as usual — which is also what visitors see when Elementor is off.
 *
 * Data shape (Elementor 3.x): a JSON list of elements, each with `elType`
 * (container|section|column|widget), `widgetType`, `settings` and nested
 * `elements`. Link fields are URL controls saved as
 * {"url":…, "is_external":…, "nofollow":…, "custom_attributes":…};
 * rich-text fields (text editor, tabs, accordion, …) hold HTML.
 *
 * Nothing is rendered and no Elementor API is called.
 */
final class ElementorAdapter {

	/** Stored JSON larger than this is not decoded (falls back to post_content). */
	const MAX_BYTES = 5242880;

	/** Element nesting depth limit. */
	const MAX_DEPTH = 64;

	/** Settings nesting depth limit (repeaters inside widgets). */
	const MAX_SETTINGS_DEPTH = 12;

	/** Keys never scanned: dynamic tags are resolved at render time; globals are style references. */
	const SKIP_SETTING_KEYS = array( '__dynamic__', '__globals__' );

	/** Template nesting depth limit (template inside template …). */
	const MAX_TEMPLATE_DEPTH = 5;

	/** Templates expanded per post at most. */
	const MAX_TEMPLATES = 25;

	/** Library template types that are displayed on the site by themselves (Theme Builder, popups). */
	const DISPLAYED_TEMPLATE_TYPES = array( 'header', 'footer', 'single', 'single-post', 'single-page', 'archive', 'search-results', 'error-404', 'popup', 'loop-item', 'product', 'product-archive' );

	/** Sibling settings tried, in order, as anchor text for a URL control. */
	const LABEL_KEYS = array( 'text', 'title', 'title_text', 'tab_title', 'heading', 'button_text', 'link_text', 'label', 'caption', 'testimonial_name', 'description_text' );

	/**
	 * Database object.
	 *
	 * @var \wpdb|object
	 */
	private $wpdb;

	/**
	 * HTML parser for rich-text settings.
	 *
	 * @var HtmlLinkParser
	 */
	private $html;

	/**
	 * Why the last links_for_post() returned null ('' otherwise).
	 *
	 * @var string
	 */
	private $fallback_reason = '';

	/**
	 * Feature switches: templates (bool), dynamic_tags (bool). Null = read from Settings.
	 *
	 * @var array<string, bool>|null
	 */
	private $options;

	/**
	 * Loads a template's elements: callable( int $template_id ): array|null.
	 *
	 * @var callable
	 */
	private $template_loader;

	/**
	 * Per-walk state: post being scanned (for dynamic tags).
	 *
	 * @var int
	 */
	private $post_id = 0;

	/**
	 * Per-walk state: template IDs already expanded.
	 *
	 * @var array<int, true>
	 */
	private $visited = array();

	/**
	 * Per-walk state: templates referenced by shortcodes, waiting to be expanded.
	 *
	 * @var int[]
	 */
	private $pending_templates = array();

	/**
	 * Per-walk diagnostics.
	 *
	 * @var array{templates:int, dynamic_resolved:int, dynamic_unresolved:int}
	 */
	private $stats = array(
		'templates'          => 0,
		'dynamic_resolved'   => 0,
		'dynamic_unresolved' => 0,
	);

	/**
	 * Constructor.
	 *
	 * @param \wpdb|object|null   $wpdb            Database object; defaults to the global $wpdb.
	 * @param HtmlLinkParser|null $html            HTML parser.
	 * @param array|null          $options         Feature switches (tests); null reads Settings.
	 * @param callable|null       $template_loader Template loader (tests); defaults to a DB read.
	 */
	public function __construct( $wpdb = null, $html = null, $options = null, $template_loader = null ) {
		$this->wpdb            = null === $wpdb ? $GLOBALS['wpdb'] : $wpdb;
		$this->html            = $html ? $html : new HtmlLinkParser();
		$this->options         = $options;
		$this->template_loader = $template_loader ? $template_loader : array( $this, 'load_template_elements' );
	}

	/**
	 * Feature switch.
	 *
	 * @param string $name templates|dynamic_tags.
	 * @return bool
	 */
	private function option( $name ) {
		if ( null === $this->options ) {
			$this->options = array(
				'templates'    => (bool) \Linkastra\BrokenLinkScanner\Settings::get( 'elementor_templates' ),
				'dynamic_tags' => (bool) \Linkastra\BrokenLinkScanner\Settings::get( 'elementor_dynamic_tags' ),
			);
		}

		return ! empty( $this->options[ $name ] );
	}

	/**
	 * Diagnostics from the last walk.
	 *
	 * @return array{templates:int, dynamic_resolved:int, dynamic_unresolved:int}
	 */
	public function stats() {
		return $this->stats;
	}

	/**
	 * Whether a library template (Theme Builder part, popup) is displayed on the site
	 * by itself and should therefore be scanned as its own item. Saved page/section/
	 * widget templates are only shown where embedded, so they are not.
	 *
	 * @param int $post_id elementor_library post ID.
	 * @return bool
	 */
	public function is_displayed_template( $post_id ) {
		$wpdb = $this->wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Indexed single-value read.
		$type = (string) $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = '_elementor_template_type' LIMIT 1", $post_id ) );

		/**
		 * Filters which Elementor library template types are scanned as their own items.
		 *
		 * @param string[] $types Template types.
		 */
		$types = (array) apply_filters( 'linkastra_bls_elementor_template_types', self::DISPLAYED_TEMPLATE_TYPES );

		return in_array( $type, $types, true );
	}

	/**
	 * Default template loader: decoded `_elementor_data` of a published library post.
	 *
	 * @param int $template_id Template post ID.
	 * @return array|null
	 */
	public function load_template_elements( $template_id ) {
		$wpdb = $this->wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Indexed read; bypasses meta cache on purpose.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT p.post_status, p.post_type, m.meta_value FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_elementor_data' WHERE p.ID = %d LIMIT 1", $template_id ) );

		if ( ! $row || 'publish' !== $row->post_status || 'elementor_library' !== $row->post_type || strlen( (string) $row->meta_value ) > self::MAX_BYTES ) {
			return null;
		}

		$data = json_decode( (string) $row->meta_value, true );

		return is_array( $data ) ? $data : null;
	}

	/**
	 * Whether Elementor is active on this request.
	 *
	 * @return bool
	 */
	public static function is_active() {
		/**
		 * Filters whether Linkastra reads Elementor data.
		 *
		 * @param bool $active Defaults to whether Elementor is loaded.
		 */
		return (bool) apply_filters( 'linkastra_bls_elementor_enabled', defined( 'ELEMENTOR_VERSION' ) );
	}

	/**
	 * Why the last call fell back to post_content.
	 *
	 * @return string
	 */
	public function fallback_reason() {
		return $this->fallback_reason;
	}

	/**
	 * Links of an Elementor-built post, or null to scan post_content instead.
	 *
	 * @param int $post_id Post ID.
	 * @return ExtractedLink[]|null
	 */
	public function links_for_post( $post_id ) {
		$this->fallback_reason = '';

		if ( ! self::is_active() ) {
			return $this->fallback( 'inactive' );
		}

		$wpdb = $this->wpdb;

		// Direct read: avoids loading every meta value of the post into the object cache.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read-only, indexed on post_id; bypassing the meta cache keeps long scans lean.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key IN ('_elementor_edit_mode', '_elementor_data')", $post_id ) );

		$meta = array();
		foreach ( (array) $rows as $row ) {
			if ( ! isset( $meta[ $row->meta_key ] ) ) {
				$meta[ $row->meta_key ] = (string) $row->meta_value;
			}
		}

		if ( ! isset( $meta['_elementor_edit_mode'] ) || 'builder' !== $meta['_elementor_edit_mode'] ) {
			return $this->fallback( 'not_built_with_elementor' );
		}

		if ( ! isset( $meta['_elementor_data'] ) || '' === $meta['_elementor_data'] ) {
			return $this->fallback( 'no_data' );
		}

		if ( strlen( $meta['_elementor_data'] ) > self::MAX_BYTES ) {
			return $this->fallback( 'data_too_large' );
		}

		$elements = json_decode( $meta['_elementor_data'], true );

		if ( ! is_array( $elements ) ) {
			return $this->fallback( 'invalid_json' );
		}

		return $this->links_from_elements( $elements, $this->is_library_post( $post_id ) ? 0 : (int) $post_id );
	}

	/**
	 * Links from decoded Elementor element data.
	 *
	 * Global widgets, the Template widget and [elementor-template] shortcodes are
	 * expanded in place (their links belong to the page that shows them).
	 *
	 * @param array $elements Decoded `_elementor_data`.
	 * @param int   $post_id  Post being scanned, for dynamic tags (0 = site-wide template).
	 * @return ExtractedLink[]
	 */
	public function links_from_elements( array $elements, $post_id = 0 ) {
		$this->post_id           = (int) $post_id;
		$this->visited           = array();
		$this->pending_templates = array();
		$this->stats             = array(
			'templates'          => 0,
			'dynamic_resolved'   => 0,
			'dynamic_unresolved' => 0,
		);

		$links = array();
		$stack = array();

		$this->push( $stack, $elements, 0, 0 );

		// Iterative depth-first walk, so hostile nesting cannot exhaust the call stack.
		while ( array() !== $stack ) {
			list( $element, $depth, $template_depth ) = array_pop( $stack );

			if ( ! is_array( $element ) || $depth > self::MAX_DEPTH ) {
				continue;
			}

			$this->collect_element( $element, $links );

			if ( count( $links ) >= HtmlLinkParser::DEFAULT_MAX_LINKS ) {
				return array_slice( $links, 0, HtmlLinkParser::DEFAULT_MAX_LINKS );
			}

			// Templates referenced by this element (global widget, Template widget, shortcodes).
			foreach ( $this->referenced_templates( $element ) as $template_id ) {
				$template = $this->expand_template( $template_id, $template_depth );
				if ( null !== $template ) {
					$this->push( $stack, $template, $depth + 1, $template_depth + 1 );
				}
			}

			if ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) ) {
				$this->push( $stack, $element['elements'], $depth + 1, $template_depth );
			}
		}//end while

		return $links;
	}

	/**
	 * Push elements onto the walk stack, preserving document order.
	 *
	 * @param array $stack          Stack (by reference).
	 * @param array $elements       Elements.
	 * @param int   $depth          Element depth.
	 * @param int   $template_depth Template nesting depth.
	 * @return void
	 */
	private function push( array &$stack, array $elements, $depth, $template_depth ) {
		foreach ( array_reverse( $elements ) as $element ) {
			$stack[] = array( $element, $depth, $template_depth );
		}
	}

	/**
	 * Template IDs an element pulls in.
	 *
	 * @param array $element Element.
	 * @return int[]
	 */
	private function referenced_templates( array $element ) {
		$ids = $this->pending_templates;

		$this->pending_templates = array();

		$widget = isset( $element['widgetType'] ) ? (string) $element['widgetType'] : '';

		if ( 'global' === $widget && ! empty( $element['templateID'] ) ) {
			$ids[] = (int) $element['templateID'];
		}

		if ( 'template' === $widget && ! empty( $element['settings']['template_id'] ) ) {
			$ids[] = (int) $element['settings']['template_id'];
		}

		return $this->option( 'templates' ) ? array_values( array_filter( $ids ) ) : array();
	}

	/**
	 * Load a template once per walk, within depth and count limits.
	 *
	 * @param int $template_id    Template ID.
	 * @param int $template_depth Current template depth.
	 * @return array|null
	 */
	private function expand_template( $template_id, $template_depth ) {
		if ( isset( $this->visited[ $template_id ] ) || $template_depth >= self::MAX_TEMPLATE_DEPTH || count( $this->visited ) >= self::MAX_TEMPLATES ) {
			return null;
			// Already expanded (also breaks template loops) or over a limit.
		}

		$this->visited[ $template_id ] = true;

		$elements = call_user_func( $this->template_loader, $template_id );

		if ( ! is_array( $elements ) ) {
			return null;
		}

		++$this->stats['templates'];

		return $elements;
	}

	/**
	 * Whether a post is an Elementor library item.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	private function is_library_post( $post_id ) {
		return 'elementor_library' === get_post_type( (int) $post_id );
	}

	/**
	 * Collect links from one element's settings, honouring per-widget rules.
	 *
	 * @param array           $element Element.
	 * @param ExtractedLink[] $links   Output (by reference).
	 * @return void
	 */
	private function collect_element( array $element, array &$links ) {
		$settings = isset( $element['settings'] ) && is_array( $element['settings'] ) ? $element['settings'] : array();

		if ( array() === $settings ) {
			return;
		}

		$el_type = isset( $element['elType'] ) ? (string) $element['elType'] : '';
		$widget  = isset( $element['widgetType'] ) ? (string) $element['widgetType'] : '';
		$name    = 'widget' === $el_type ? $widget : $el_type;

		// Media widgets: their URL controls are embed sources (YouTube, SoundCloud …), not links.
		if ( in_array( $widget, array( 'video', 'audio' ), true ) ) {
			return;
		}

		// Settings that only apply in a certain mode; stale saved values must not be reported.
		$link_to = isset( $settings['link_to'] ) ? (string) $settings['link_to'] : 'none';

		if ( in_array( $widget, array( 'image', 'image-carousel' ), true ) && 'custom' !== $link_to ) {
			unset( $settings['link'] );
		}

		if ( 'container' === $el_type && ( ! isset( $settings['html_tag'] ) || 'a' !== $settings['html_tag'] ) ) {
			unset( $settings['link'] );
		}

		// Image widget "Link: Media File" links to the image file itself.
		if ( 'image' === $widget && 'file' === $link_to && isset( $settings['image']['url'] ) && is_string( $settings['image']['url'] ) ) {
			$alt     = isset( $settings['image']['alt'] ) && is_string( $settings['image']['alt'] ) ? $settings['image']['alt'] : '';
			$links[] = $this->make_link( $settings['image']['url'], $alt, $name );
		}

		$this->scan_settings( $settings, $name, $links, 0 );
	}

	/**
	 * Recursively scan settings for URL controls and HTML strings.
	 *
	 * @param array           $settings Settings (or a repeater item).
	 * @param string          $name     Widget/element name for context.
	 * @param ExtractedLink[] $links    Output (by reference).
	 * @param int             $depth    Depth.
	 * @return void
	 */
	private function scan_settings( array $settings, $name, array &$links, $depth ) {
		if ( $depth > self::MAX_SETTINGS_DEPTH ) {
			return;
		}

		// A setting driven by a dynamic tag is resolved at render time; Elementor ignores
		// the static value saved beside it, so that value must not be reported.
		$dynamic = isset( $settings['__dynamic__'] ) && is_array( $settings['__dynamic__'] ) ? $settings['__dynamic__'] : array();

		foreach ( $dynamic as $key => $tag_text ) {
			$this->collect_dynamic( (string) $key, $tag_text, $settings, $name, $links );
		}

		foreach ( $settings as $key => $value ) {
			if ( in_array( (string) $key, self::SKIP_SETTING_KEYS, true ) || array_key_exists( $key, $dynamic ) ) {
				continue;
			}

			if ( is_array( $value ) ) {
				if ( self::is_url_control( $value ) ) {
					if ( '' !== trim( $value['url'] ) ) {
						$links[] = $this->make_link( $value['url'], self::label_from( $settings ), $name );
					}
					continue;
				}

				$this->scan_settings( $value, $name, $links, $depth + 1 );
				continue;
			}

			if ( ! is_string( $value ) ) {
				continue;
			}

			if ( false !== stripos( $value, '<a' ) ) {
				foreach ( $this->html->parse( $value ) as $link ) {
					$link->source = ExtractedLink::SOURCE_ELEMENTOR;
					$links[]      = $link;
				}
			}

			if ( false !== strpos( $value, '[elementor-template' ) && preg_match_all( '/\[elementor-template[ \t\r\n]+id=["\']?(\d+)["\']?[^\]]*\]/', $value, $m ) ) {
				foreach ( $m[1] as $template_id ) {
					$this->pending_templates[] = (int) $template_id;
				}
			}
		}//end foreach
	}

	/**
	 * Resolve a dynamic tag on a link setting.
	 *
	 * @param string          $key      Setting key the tag drives.
	 * @param mixed           $tag_text Tag text.
	 * @param array           $settings Sibling settings (for the label).
	 * @param string          $name     Widget/element name.
	 * @param ExtractedLink[] $links    Output (by reference).
	 * @return void
	 */
	private function collect_dynamic( $key, $tag_text, array $settings, $name, array &$links ) {
		$tags = ElementorDynamicTags::parse( $tag_text );

		if ( array() === $tags ) {
			return;
		}

		// Only URL settings matter; dynamic text and images are not links.
		$is_url_setting = ( isset( $settings[ $key ] ) && is_array( $settings[ $key ] ) && self::is_url_control( $settings[ $key ] ) ) || preg_match( '/(^|_)(link|url)$/', $key );

		if ( ! $is_url_setting ) {
			return;
		}

		foreach ( $tags as $tag ) {
			$url = $this->option( 'dynamic_tags' ) ? ElementorDynamicTags::resolve( $tag['name'], $tag['settings'], $this->post_id ) : null;

			if ( null === $url ) {
				++$this->stats['dynamic_unresolved'];
				continue;
			}

			++$this->stats['dynamic_resolved'];

			$link          = $this->make_link( $url, self::label_from( $settings ), $name );
			$link->context = $link->context . ' (dynamic: ' . $tag['name'] . ')';
			$links[]       = $link;
		}
	}

	/**
	 * Whether an array is an Elementor URL control value.
	 *
	 * Media controls ({"url":…, "id":…}) also have "url" but never the
	 * link-only flags, so they are not mistaken for links.
	 *
	 * @param array $value Candidate.
	 * @return bool
	 */
	public static function is_url_control( array $value ) {
		if ( ! isset( $value['url'] ) || ! is_string( $value['url'] ) ) {
			return false;
		}

		return array_key_exists( 'is_external', $value ) || array_key_exists( 'nofollow', $value ) || array_key_exists( 'custom_attributes', $value );
	}

	/**
	 * Best anchor text among sibling settings.
	 *
	 * @param array $settings Settings containing the URL control.
	 * @return string
	 */
	private static function label_from( array $settings ) {
		$candidates = array();

		foreach ( self::LABEL_KEYS as $key ) {
			if ( isset( $settings[ $key ] ) ) {
				$candidates[] = $settings[ $key ];
			}
		}

		// Third-party widgets: any "…_text" setting (e.g. cta_button_text).
		foreach ( $settings as $key => $value ) {
			if ( is_string( $key ) && '_text' === substr( $key, -5 ) ) {
				$candidates[] = $value;
			}
		}

		// Linked images: the image's alt text.
		if ( isset( $settings['image']['alt'] ) ) {
			$candidates[] = $settings['image']['alt'];
		}

		foreach ( $candidates as $candidate ) {
			if ( is_string( $candidate ) ) {
				$label = HtmlLinkParser::squash( wp_strip_all_tags( $candidate ) );
				if ( '' !== $label ) {
					return $label;
				}
			}
		}

		return '';
	}

	/**
	 * Build a link found in a URL control.
	 *
	 * @param string $url    URL as saved.
	 * @param string $anchor Anchor text.
	 * @param string $name   Widget/element name.
	 * @return ExtractedLink
	 */
	private function make_link( $url, $anchor, $name ) {
		$context = 'Elementor ' . ( '' !== $name ? $name : 'element' ) . ( '' !== $anchor ? ': ' . $anchor : '' );

		return new ExtractedLink( $url, $anchor, $context, ExtractedLink::SOURCE_ELEMENTOR );
	}

	/**
	 * Record a fallback reason.
	 *
	 * @param string $reason Reason.
	 * @return null
	 */
	private function fallback( $reason ) {
		$this->fallback_reason = $reason;
		return null;
	}
}
