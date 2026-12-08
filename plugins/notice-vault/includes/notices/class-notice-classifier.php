<?php
/**
 * Notice Classifier Class
 *
 * Classifies admin notices by type.
 *
 * @package Notice_Vault
 * @subpackage Notices
 */

namespace Notice_Vault\Notices;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Notice Classifier Class
 *
 * Detects notice types from HTML content.
 *
 * @since 1.0.0
 */
class Notice_Classifier {

	/**
	 * Get the canonical list of notice categories, filtered.
	 *
	 * Third-party code can register additional categories via the
	 * `notice_vault_notice_types` filter. The returned array maps a type key
	 * (e.g. `success`) to a human label used by the settings UI.
	 *
	 * @since 1.0.0
	 * @return array<string,string>
	 */
	public static function get_types() {
		$types = array(
			'success' => __( 'Success Notices', 'notice-vault' ),
			'error'   => __( 'Error Notices', 'notice-vault' ),
			'warning' => __( 'Warning Notices', 'notice-vault' ),
			'info'    => __( 'Info Notices', 'notice-vault' ),
			'other'   => __( 'Non-standard Notices', 'notice-vault' ),
			'system'  => __( 'WordPress System Notices', 'notice-vault' ),
		);

		/**
		 * Filter the canonical list of notice categories.
		 *
		 * Use this to add custom buckets so that the settings UI exposes
		 * a configurable rule for them. classify() files a notice under a
		 * custom bucket when the notice's root element carries the bucket
		 * key as a CSS class and no built-in severity matched first. Keys
		 * must be lowercase a-z, 0-9, `-` or `_`, at most 20 characters
		 * (the width of the `notice_type` column).
		 *
		 * @since 1.0.0
		 * @param array<string,string> $types Type-key => translated label.
		 */
		return (array) apply_filters( 'notice_vault_notice_types', $types );
	}

	/**
	 * Classify notice type from HTML content.
	 *
	 * @since 1.0.0
	 * @param string $html Notice HTML content.
	 * @return string Notice type (success, error, warning, info, system, other).
	 */
	public static function classify( $html ) {
		// System markers (update-nag, update-message, …) win over the generic
		// notice-* severity classes: WP core often emits an update nag as
		// `<div class="notice notice-warning update-nag">`, and we want that
		// routed to the `system` bucket — not classified as a plain warning.
		if ( self::is_system_notice( $html ) ) {
			return 'system';
		}

		// Modern `notice-*` severity classes are checked before the legacy
		// `updated` / `error` aliases. Real notices carry both — the usage-tracker
		// shared by several plugins emits `notice notice-info updated` — and taking
		// `updated` first filed those as success, so a user's Info rule never
		// applied to them. When a notice states its severity explicitly, that wins.
		if ( self::contains_class( $html, 'notice-success' ) ) {
			return 'success';
		}

		if ( self::contains_class( $html, 'notice-error' ) ) {
			return 'error';
		}

		if ( self::contains_class( $html, 'notice-warning' ) ) {
			return 'warning';
		}

		if ( self::contains_class( $html, 'notice-info' ) ) {
			return 'info';
		}

		// Legacy pre-4.2 aliases, still emitted on their own by plenty of plugins.
		if ( self::contains_class( $html, 'updated' ) ) {
			return 'success';
		}

		if ( self::contains_class( $html, 'error' ) ) {
			return 'error';
		}

		// Custom buckets registered through the filter. Checked after the
		// built-in severities so a registered key can never shadow them, and
		// against the root element only, like everything else.
		foreach ( self::custom_type_keys() as $key ) {
			if ( self::contains_class( $html, $key ) ) {
				return $key;
			}
		}

		// Default to 'other' for non-standard notices.
		return 'other';
	}

	/**
	 * Built-in bucket keys, which the filter cannot redefine.
	 *
	 * @since 1.0.7
	 * @var string[]
	 */
	const BUILTIN_TYPES = array( 'success', 'error', 'warning', 'info', 'other', 'system' );

	/**
	 * Keys added through `notice_vault_notice_types`, validated for storage.
	 *
	 * @since 1.0.7
	 * @return string[]
	 */
	private static function custom_type_keys() {
		$keys = array();

		foreach ( array_keys( self::get_types() ) as $key ) {
			$key = (string) $key;
			if ( ! in_array( $key, self::BUILTIN_TYPES, true ) && preg_match( '/^[a-z0-9_-]{1,20}$/', $key ) ) {
				$keys[] = $key;
			}
		}

		return $keys;
	}

	/**
	 * Check whether the notice's own root element carries a CSS class.
	 *
	 * Only the top-level element's `class` attribute is inspected. Scanning the
	 * whole blob would let a nested element hijack classification — an info
	 * notice containing `<span class="error">` would be filed as an error and
	 * the user's per-type rule for that bucket would be inverted.
	 *
	 * @since 1.0.0
	 * @param string $html  HTML content.
	 * @param string $token Class name to check.
	 * @return bool
	 */
	private static function contains_class( $html, $token ) {
		return in_array( strtolower( $token ), self::root_classes( $html ), true );
	}

	/**
	 * Extract the class tokens of the notice's first top-level element.
	 *
	 * Returns lowercase tokens. An empty array means the notice has no root
	 * element or no class attribute, which routes it to the `other` bucket.
	 *
	 * @since 1.0.5
	 * @param string $html HTML content.
	 * @return string[] Lowercased class tokens of the root element.
	 */
	private static function root_classes( $html ) {
		$html = (string) $html;

		// Drop HTML comments and any XML/doctype prolog so the first match below
		// lands on a real element rather than a comment or processing instruction.
		$html = preg_replace( '/<!--.*?-->/s', '', $html );
		$html = preg_replace( '/<\?.*?\?>/s', '', $html );
		$html = preg_replace( '/<!DOCTYPE[^>]*>/i', '', (string) $html );

		if ( class_exists( '\DOMDocument' ) ) {
			$tokens = self::root_classes_dom( $html );
			if ( null !== $tokens ) {
				return $tokens;
			}
		}

		return self::root_classes_regex( $html );
	}

	/**
	 * Maximum wrapper levels to unwrap before giving up.
	 *
	 * @since 1.0.6
	 * @var int
	 */
	const MAX_WRAPPER_DEPTH = 3;

	/**
	 * Class tokens that mark an element as a notice root in its own right.
	 *
	 * If the outermost element carries any of these it IS the notice, so
	 * classification stops there and never looks at descendants — this is what
	 * keeps a nested `<span class="error">` from hijacking an info notice. Bare
	 * `notice` is included deliberately: `<div class="notice">` is a real notice
	 * root even without a severity suffix, and descending into it would let a
	 * decorative child class decide the bucket.
	 *
	 * @since 1.0.6
	 * @return string[]
	 */
	private static function stop_tokens() {
		return array(
			'notice',
			'notice-success',
			'updated',
			'notice-error',
			'error',
			'notice-warning',
			'notice-info',
			'update-nag',
			'update-message',
			'update-core-notice',
			'plugin-update-tr',
			'theme-update-message',
		);
	}

	/**
	 * Read root classes with DOMDocument, unwrapping plain containers.
	 *
	 * Two problems the previous regex could not solve:
	 *
	 * 1. A `>` inside a quoted attribute value terminated the tag match early, so
	 *    `<div data-tip="a>b" class="notice notice-error">` lost its class entirely
	 *    and the notice was filed as `other`. A parser has no such ambiguity.
	 * 2. A notice wrapped in a plain container — `<div class="wrap"><div
	 *    class="notice notice-error">` — put the wrapper at the root, so the
	 *    severity was invisible and the user's per-type rule was applied to the
	 *    wrong bucket. When the root carries no notice-defining token AND has
	 *    exactly one element child, that child is the real notice, so we unwrap.
	 *
	 * The single-child condition is what keeps this safe: an element with several
	 * children is content, not a wrapper, so nothing can promote a sibling's class.
	 *
	 * The tokens of every element on the unwrap chain are returned together, not
	 * just the innermost: `<div class="promo"><p>…</p></div>` is a custom-bucket
	 * notice whose only child happens to be a paragraph, and returning the
	 * paragraph's (empty) classes alone lost the bucket. Built-in severities are
	 * matched before custom keys, so a wrapper class can never outrank them.
	 *
	 * @since 1.0.6
	 * @param string $html HTML content.
	 * @return string[]|null Tokens, or null if the document could not be parsed.
	 */
	private static function root_classes_dom( $html ) {
		if ( '' === trim( $html ) ) {
			return array();
		}

		$doc             = new \DOMDocument();
		$internal_errors = libxml_use_internal_errors( true );
		// Explicit UTF-8 prolog so libxml doesn't fall back to ISO-8859-1. Written
		// in pieces because a literal PHP close-tag inside this file would end PHP mode.
		$xml_prolog = '<' . '?xml encoding="UTF-8"?' . '>';
		$loaded     = $doc->loadHTML(
			$xml_prolog . '<div id="notice-vault-root">' . $html . '</div>',
			LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
		);
		libxml_clear_errors();
		libxml_use_internal_errors( $internal_errors );

		if ( ! $loaded ) {
			return null;
		}

		$wrapper = $doc->getElementById( 'notice-vault-root' );
		if ( ! $wrapper instanceof \DOMElement ) {
			return null;
		}

		$element = self::first_element_child( $wrapper );
		if ( ! $element instanceof \DOMElement ) {
			return array();
		}

		$stop = self::stop_tokens();
		$seen = array();

		for ( $depth = 0; $depth <= self::MAX_WRAPPER_DEPTH; $depth++ ) {
			$tokens = self::class_tokens( $element->getAttribute( 'class' ) );
			$seen   = array_values( array_unique( array_merge( $seen, $tokens ) ) );

			// This element defines the notice — stop, never look deeper.
			if ( array_intersect( $tokens, $stop ) ) {
				return $seen;
			}

			$child = self::sole_element_child( $element );
			if ( ! $child instanceof \DOMElement ) {
				return $seen;
			}

			$element = $child;
		}

		return $seen;
	}

	/**
	 * First element child of a node, skipping text and comment nodes.
	 *
	 * @since 1.0.6
	 * @param \DOMNode $node Parent node.
	 * @return \DOMElement|null
	 */
	private static function first_element_child( $node ) {
		foreach ( $node->childNodes as $child ) {  // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API property name.
			if ( $child instanceof \DOMElement ) {
				return $child;
			}
		}

		return null;
	}

	/**
	 * The element child of a node, but only when there is exactly one.
	 *
	 * Returns null as soon as a second element child is found, which is what
	 * stops the unwrap from promoting one sibling's class over another's.
	 *
	 * @since 1.0.6
	 * @param \DOMElement $node Parent element.
	 * @return \DOMElement|null
	 */
	private static function sole_element_child( $node ) {
		$found = null;

		foreach ( $node->childNodes as $child ) {  // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API property name.
			if ( ! $child instanceof \DOMElement ) {
				continue;
			}
			if ( null !== $found ) {
				return null;
			}
			$found = $child;
		}

		return $found;
	}

	/**
	 * Split a class attribute into lowercase tokens.
	 *
	 * @since 1.0.6
	 * @param string $value Raw class attribute value.
	 * @return string[]
	 */
	private static function class_tokens( $value ) {
		$tokens = preg_split( '/\s+/', strtolower( trim( (string) $value ) ), -1, PREG_SPLIT_NO_EMPTY );

		return is_array( $tokens ) ? $tokens : array();
	}

	/**
	 * Regex fallback for hosts without ext-dom.
	 *
	 * The tag matcher consumes quoted attribute values whole, so a `>` inside one
	 * no longer terminates the match early. Wrapper unwrapping is not attempted
	 * here — without a parser there is no reliable way to count element children.
	 *
	 * @since 1.0.6
	 * @param string $html HTML content.
	 * @return string[]
	 */
	private static function root_classes_regex( $html ) {
		// Attributes may contain `>` inside quotes; alternate over quoted runs.
		if ( ! preg_match( '/<([a-z][a-z0-9]*)((?:"[^"]*"|\'[^\']*\'|[^>"\'])*)>/i', (string) $html, $tag ) ) {
			return array();
		}

		if ( ! preg_match( '/(?<=\s)class\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', ' ' . $tag[2], $attr ) ) {
			return array();
		}

		// Whichever quoting style matched.
		$value = '';
		foreach ( array( 2, 3, 4 ) as $group ) {
			if ( isset( $attr[ $group ] ) && '' !== $attr[ $group ] ) {
				$value = $attr[ $group ];
				break;
			}
		}

		return self::class_tokens( $value );
	}

	/**
	 * Whether a captured chunk is actually a notice, as opposed to admin chrome.
	 *
	 * Only consulted for hooks that are NOT dedicated notice hooks. `in_admin_header`
	 * in particular is a general "render at the top of wp-admin" hook — WooCommerce
	 * builds its admin navigation there — so capturing everything it emits would
	 * swallow legitimate interface, not just promos. A chunk qualifies when it either
	 * carries a WordPress notice class on its root, or renders its own dismiss
	 * control (the marker promotional banners reliably keep).
	 *
	 * @since 1.0.6
	 * @param string $html Captured chunk.
	 * @return bool
	 */
	public static function is_notice_shaped( $html ) {
		if ( array_intersect( self::root_classes( $html ), self::stop_tokens() ) ) {
			return true;
		}

		// Whitespace lookbehind so a URL carrying `class=notice-dismiss` in its
		// query string cannot masquerade as an attribute (see harden_links()).
		return (bool) preg_match(
			'/(?<=\s)class\s*=\s*["\'][^"\']*(?<![\w-])notice-dismiss(?![\w-])/i',
			(string) $html
		);
	}

	/**
	 * Check if notice is a WordPress system notice.
	 *
	 * Matches only against known core CSS classes so that any third-party
	 * notice text that happens to contain the word "WordPress" is not
	 * mis-classified as a system notice (which would deny the user the
	 * "Do nothing" fallback that other notice buckets get).
	 *
	 * @since 1.0.0
	 * @param string $html HTML content.
	 * @return bool
	 */
	private static function is_system_notice( $html ) {
		$system_classes = array(
			'update-nag',
			'update-message',
			'update-core-notice',
			'plugin-update-tr',
			'theme-update-message',
		);

		foreach ( $system_classes as $class ) {
			if ( self::contains_class( $html, $class ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Extract notice content (text only).
	 *
	 * @since 1.0.0
	 * @param string $html HTML content.
	 * @return string Plain text content.
	 */
	public static function extract_content( $html ) {
		// wp_strip_all_tags() already drops <script>/<style> bodies before stripping tags.
		$text = wp_strip_all_tags( $html );

		// Decode entities so the stored plain text holds real characters. Notice
		// markup often arrives entity-encoded (`&#127881;`, `caf&#xe9;`, `&amp;`);
		// storing it raw meant the display layer escaped it a second time and the
		// preview rendered the entity source instead of the character.
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

		return trim( preg_replace( '/\s+/', ' ', $text ) );
	}

	/**
	 * Get notice icon based on type.
	 *
	 * @since 1.0.0
	 * @param string $type Notice type.
	 * @return string Dashicon class.
	 */
	public static function get_icon( $type ) {
		$icons = array(
			'success' => 'dashicons-yes-alt',
			'error'   => 'dashicons-dismiss',
			'warning' => 'dashicons-warning',
			'info'    => 'dashicons-info',
			'system'  => 'dashicons-wordpress',
			'other'   => 'dashicons-bell',
		);

		return isset( $icons[ $type ] ) ? $icons[ $type ] : $icons['other'];
	}

	/**
	 * Get notice color based on type.
	 *
	 * @since 1.0.0
	 * @param string $type Notice type.
	 * @return string Color hex code.
	 */
	public static function get_color( $type ) {
		$colors = array(
			'success' => '#46b450',
			'error'   => '#dc3232',
			'warning' => '#ffb900',
			'info'    => '#00a0d2',
			'system'  => '#0073aa',
			'other'   => '#72777c',
		);

		return isset( $colors[ $type ] ) ? $colors[ $type ] : $colors['other'];
	}
}
