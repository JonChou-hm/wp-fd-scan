<?php
/**
 * Pure helpers for walking and transforming decoded Elementor data.
 *
 * Nothing in here touches the database, so every method works the same
 * whether or not Elementor is active.
 *
 * @package Content_Transfer_For_Elementor
 */

defined( 'ABSPATH' ) || exit;

/**
 * Elementor element tree helpers.
 */
final class SynWP_CT_Tree {

	/**
	 * Whether a node looks like an Elementor media object: `{ "id": N, "url": "..." }`.
	 *
	 * @param mixed $node Any decoded value.
	 * @return bool
	 */
	public static function is_media_object( $node ) {
		if ( ! is_array( $node ) || ! isset( $node['id'], $node['url'] ) || ! is_string( $node['url'] ) ) {
			return false;
		}

		$id = $node['id'];
		if ( is_string( $id ) && ctype_digit( $id ) ) {
			$id = (int) $id;
		}

		return is_int( $id ) && $id > 0 && preg_match( '#^https?://#i', $node['url'] );
	}

	/**
	 * Collects every media object anywhere in a decoded value.
	 *
	 * This covers single images, gallery arrays, background images and all of
	 * their responsive variants (`background_image_tablet`, ...), because it
	 * simply looks at every array in the tree.
	 *
	 * @param mixed $node Decoded Elementor data (or page settings).
	 * @return array<int, array{id:int, url:string, alt:string}> Unique by URL.
	 */
	public static function collect_media( $node ) {
		$found = array();
		self::walk_media( $node, $found );
		return array_values( $found );
	}

	/**
	 * Recursive worker for collect_media().
	 *
	 * @param mixed $node  Current node.
	 * @param array $found Collected items keyed by URL.
	 */
	private static function walk_media( $node, array &$found ) {
		if ( ! is_array( $node ) ) {
			return;
		}

		if ( self::is_media_object( $node ) && ! isset( $found[ $node['url'] ] ) ) {
			$found[ $node['url'] ] = array(
				'id'  => (int) $node['id'],
				'url' => $node['url'],
				'alt' => isset( $node['alt'] ) && is_string( $node['alt'] ) ? $node['alt'] : '',
			);
		}

		foreach ( $node as $child ) {
			if ( is_array( $child ) ) {
				self::walk_media( $child, $found );
			}
		}
	}

	/**
	 * Finds image URLs under a base URL inside any string (for example an
	 * `<img src>` in a Text Editor widget or in block content).
	 *
	 * @param mixed  $node     Decoded value.
	 * @param string $base_url Base URL, usually the uploads URL. Scheme is ignored.
	 * @return string[] Unique URLs.
	 */
	public static function collect_image_urls( $node, $base_url ) {
		$rest = preg_replace( '#^https?:#i', '', untrailingslashit( (string) $base_url ) );
		if ( 0 !== strpos( $rest, '//' ) ) {
			return array();
		}

		$pattern = '#https?:' . preg_quote( $rest, '#' ) . '/[^\s"\'<>()\\\\]+?\.(?:jpe?g|png|gif|webp|avif|svg)(?![\w.\-])#i';
		$urls    = array();
		$scan    = function ( $value ) use ( $pattern, &$urls ) {
			if ( is_string( $value ) && preg_match_all( $pattern, $value, $matches ) ) {
				foreach ( $matches[0] as $url ) {
					$urls[ $url ] = $url;
				}
			}
		};

		$scan( $node );
		self::walk_values(
			$node,
			function ( $key, $value ) use ( $scan ) {
				$scan( $value );
			}
		);

		return array_values( $urls );
	}

	/**
	 * Rewrites media objects whose URL is in the map to the new ID and URL.
	 *
	 * @param mixed $node Decoded value.
	 * @param array $map  Old URL => array( 'id' => int, 'url' => string ).
	 * @return mixed
	 */
	public static function rewrite_media( $node, array $map ) {
		if ( ! is_array( $node ) || empty( $map ) ) {
			return $node;
		}

		if ( self::is_media_object( $node ) && isset( $map[ $node['url'] ] ) ) {
			$node['id']  = (int) $map[ $node['url'] ]['id'];
			$node['url'] = $map[ $node['url'] ]['url'];
		}

		foreach ( $node as $key => $child ) {
			if ( is_array( $child ) ) {
				$node[ $key ] = self::rewrite_media( $child, $map );
			}
		}

		return $node;
	}

	/**
	 * Attachment IDs referenced by Elementor v4 (atomic) props, which store
	 * images as `{ "$$type": "image-attachment-id", "value": N }` without a URL.
	 *
	 * @param mixed $node Decoded value.
	 * @return int[] Unique IDs.
	 */
	public static function collect_attachment_ids( $node ) {
		$ids = array();

		self::walk_values(
			array( $node ),
			function ( $key, $value ) use ( &$ids ) {
				$id = self::atomic_attachment_id( $value );
				if ( $id ) {
					$ids[ $id ] = $id;
				}
			}
		);

		return array_values( $ids );
	}

	/**
	 * Rewrites atomic attachment ID props using an old ID => new ID map.
	 *
	 * @param mixed $node Decoded value.
	 * @param array $map  Old attachment ID => new attachment ID.
	 * @return mixed
	 */
	public static function rewrite_attachment_ids( $node, array $map ) {
		if ( ! is_array( $node ) || empty( $map ) ) {
			return $node;
		}

		$id = self::atomic_attachment_id( $node );
		if ( $id && isset( $map[ $id ] ) ) {
			$node['value'] = (int) $map[ $id ];
			return $node;
		}

		foreach ( $node as $key => $child ) {
			if ( is_array( $child ) ) {
				$node[ $key ] = self::rewrite_attachment_ids( $child, $map );
			}
		}

		return $node;
	}

	/**
	 * The ID held by an atomic `image-attachment-id` prop, or 0.
	 *
	 * @param mixed $node Any decoded value.
	 * @return int
	 */
	private static function atomic_attachment_id( $node ) {
		if ( ! is_array( $node ) || ! isset( $node['$$type'], $node['value'] ) || 'image-attachment-id' !== $node['$$type'] ) {
			return 0;
		}

		$id = $node['value'];

		return ( is_int( $id ) || ( is_string( $id ) && ctype_digit( $id ) ) ) ? max( 0, (int) $id ) : 0;
	}

	/**
	 * Builds a single-pass URL replacer.
	 *
	 * For every source URL it matches both the http and https form, each in
	 * plain and JSON-escaped (`https:\/\/`) spelling. A match must end at a URL
	 * boundary, so `https://example.com` never rewrites `https://example.com.au`.
	 *
	 * @param array $map Source URL => destination URL.
	 * @return array|null Replacer for replace_urls(), or null if there is nothing to replace.
	 */
	public static function build_url_replacer( array $map ) {
		$lookup = array();

		foreach ( $map as $from => $to ) {
			$from = untrailingslashit( (string) $from );
			$to   = untrailingslashit( (string) $to );

			if ( '' === $from || '' === $to || strtolower( $from ) === strtolower( $to ) ) {
				continue;
			}

			$rest = preg_replace( '#^https?:#i', '', $from );
			if ( 0 !== strpos( $rest, '//' ) ) {
				continue;
			}

			foreach ( array( 'https:', 'http:' ) as $scheme ) {
				$plain = $scheme . $rest;

				if ( ! isset( $lookup[ strtolower( $plain ) ] ) ) {
					$lookup[ strtolower( $plain ) ] = $to;
				}

				$escaped = str_replace( '/', '\/', $plain );
				if ( ! isset( $lookup[ strtolower( $escaped ) ] ) ) {
					$lookup[ strtolower( $escaped ) ] = str_replace( '/', '\/', $to );
				}
			}
		}

		if ( empty( $lookup ) ) {
			return null;
		}

		$needles = array_keys( $lookup );
		usort(
			$needles,
			function ( $a, $b ) {
				return strlen( $b ) - strlen( $a );
			}
		);

		$quoted = array();
		foreach ( $needles as $needle ) {
			$quoted[] = preg_quote( $needle, '#' );
		}

		return array(
			'pattern' => '#(?:' . implode( '|', $quoted ) . ')(?![\w.\-]|:\d)#i',
			'lookup'  => $lookup,
		);
	}

	/**
	 * Applies a replacer to every string value (not key) in a decoded value.
	 *
	 * @param mixed      $value    Decoded value.
	 * @param array|null $replacer From build_url_replacer().
	 * @return mixed
	 */
	public static function replace_urls( $value, $replacer ) {
		if ( empty( $replacer ) ) {
			return $value;
		}

		if ( is_string( $value ) ) {
			$lookup = $replacer['lookup'];
			$result = preg_replace_callback(
				$replacer['pattern'],
				function ( $matches ) use ( $lookup ) {
					$key = strtolower( $matches[0] );
					return isset( $lookup[ $key ] ) ? $lookup[ $key ] : $matches[0];
				},
				$value
			);

			// preg_* returns null on failure (for example invalid UTF-8): keep the original.
			return null === $result ? $value : $result;
		}

		if ( is_array( $value ) ) {
			foreach ( $value as $key => $child ) {
				$value[ $key ] = self::replace_urls( $child, $replacer );
			}
		}

		return $value;
	}

	/**
	 * Gives every element in the tree a fresh, unique 8-character hex ID.
	 *
	 * @param array $elements Elementor elements (top-level list).
	 * @param array $used     IDs already handed out, keyed by ID.
	 * @return array
	 */
	public static function regenerate_ids( array $elements, array &$used = array() ) {
		foreach ( $elements as $index => $element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}

			if ( isset( $element['id'] ) || isset( $element['elType'] ) ) {
				$element['id'] = self::new_id( $used );
			}

			if ( isset( $element['elements'] ) && is_array( $element['elements'] ) ) {
				$element['elements'] = self::regenerate_ids( $element['elements'], $used );
			}

			$elements[ $index ] = $element;
		}

		return $elements;
	}

	/**
	 * Returns an 8-character hex ID not yet in $used.
	 *
	 * @param array $used IDs already handed out, keyed by ID.
	 * @return string
	 */
	private static function new_id( array &$used ) {
		do {
			$id = bin2hex( random_bytes( 4 ) );
		} while ( isset( $used[ $id ] ) || ctype_digit( $id ) );

		$used[ $id ] = true;

		return $id;
	}

	/**
	 * Calls $callback for every element node (sections, columns, containers, widgets).
	 *
	 * @param array    $elements Elementor elements.
	 * @param callable $callback Receives the element array.
	 */
	public static function walk_elements( array $elements, callable $callback ) {
		foreach ( $elements as $element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}

			$callback( $element );

			if ( isset( $element['elements'] ) && is_array( $element['elements'] ) ) {
				self::walk_elements( $element['elements'], $callback );
			}
		}
	}

	/**
	 * Calls $callback( $key, $value ) for every key/value pair at any depth.
	 *
	 * @param mixed    $node     Decoded value.
	 * @param callable $callback Receives the key and the value.
	 */
	public static function walk_values( $node, callable $callback ) {
		if ( ! is_array( $node ) ) {
			return;
		}

		foreach ( $node as $key => $value ) {
			$callback( $key, $value );

			if ( is_array( $value ) ) {
				self::walk_values( $value, $callback );
			}
		}
	}

	/**
	 * Whether an array is a list (sequential 0..n-1 keys). Polyfill for PHP < 8.1.
	 *
	 * @param array $value Array to test.
	 * @return bool
	 */
	public static function is_list( array $value ) {
		return array() === $value || array_keys( $value ) === range( 0, count( $value ) - 1 );
	}
}
