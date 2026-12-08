<?php
/**
 * Explicit reference rewrites. Reading a format does not imply writing support.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Pure, conservative rewrites with no database or filesystem operations. */
final class Reference_Writer {
	/** Bricks element-tree meta keys read by the typed builder adapter. */
	const BRICKS_KEYS = array( '_bricks_page_content_2', '_bricks_page_header_2', '_bricks_page_footer_2' );

	/** Journaled Bricks writer contract version. */
	const BRICKS_VERSION = 1;

	/** Keys of a Bricks image control value; anything else is unknown to this writer. */
	const BRICKS_MEDIA_KEYS = array( 'id', 'filename', 'size', 'full', 'url', 'external' );

	/** Beaver Builder layout meta keys read by the typed builder adapter. */
	const BEAVER_KEYS = array( '_fl_builder_data', '_fl_builder_draft' );

	/** Journaled Beaver writer contract version. */
	const BEAVER_VERSION = 2;

	/**
	 * Rewrite exact URLs and WordPress image classes in editorial HTML.
	 *
	 * @param string $value Source content.
	 * @param array  $ids Retired to canonical IDs.
	 * @param array  $urls Exact old to canonical URLs.
	 */
	public static function content( string $value, array $ids, array $urls ): string {
		return Core_Content_Writer::rewrite( $value, $ids, $urls );
	}

	/**
	 * Rewrite known media controls; unrelated layout/relationship IDs are untouched.
	 *
	 * @param mixed $value Data already decoded by its supported format reader.
	 * @param array $ids Retired to canonical IDs.
	 * @param array $urls Exact URL map.
	 * @param bool  $media Whether the root is a known media value.
	 * @param int   $depth Work guard.
	 * @throws \RuntimeException Unsupported value or bounded-work limit.
	 */
	public static function media_value( $value, array $ids, array $urls, bool $media = false, int $depth = 0 ) {
		if ( $depth > 24 || is_object( $value ) || is_resource( $value ) ) {
			throw new \RuntimeException( 'Unsupported reference value.' );
		}
		if ( is_array( $value ) ) {
			if ( count( $value ) > 1000 ) {
				throw new \RuntimeException( 'Reference value exceeds the writer limit.' );
			}
			foreach ( $value as $key => $item ) {
				$known         = (bool) preg_match( '/^(?:image|images|image_id|imageId|mediaId|attachment_id|gallery|gallery_ids|background_image|background_image_id|backgroundMediaId|thumbnail_id|photo|photo_id|bg_image)$/D', (string) $key );
				$id_key        = $media && ( is_int( $key ) || in_array( (string) $key, array( 'id', 'ID', 'ids' ), true ) );
				$value[ $key ] = self::media_value( $item, $ids, $urls, $known || $id_key, $depth + 1 );
			}
			return $value;
		}
		if ( $media && ( is_int( $value ) || ( is_string( $value ) && ctype_digit( $value ) ) ) && isset( $ids[ (int) $value ] ) ) {
			return is_int( $value ) ? $ids[ $value ] : (string) $ids[ (int) $value ];
		}
		return is_string( $value ) ? strtr( $value, $urls ) : $value;
	}

	/**
	 * Rewrite typed Bricks image, background and image-gallery slots of an element tree.
	 *
	 * Only `settings.image`, `settings._background[:variant].image` and image-gallery
	 * `settings.items.images[]` are written, and only by exact whole-value mapping.
	 * Element/parent/children IDs, relationships, non-media numbers and URLs are kept.
	 * Any selected reference left elsewhere (custom/dynamic controls, CSS, rich text,
	 * global elements, components) fails the whole source closed.
	 *
	 * @param mixed $value Unserialized Bricks element list.
	 * @param array $ids Retired to canonical IDs.
	 * @param array $urls Exact retired to canonical URLs (original and identical sizes).
	 * @param array $names Exact retired to canonical original basenames.
	 * @throws \RuntimeException Machine reason code; nothing may be written.
	 */
	public static function bricks( $value, array $ids, array $urls, array $names ): array {
		if ( ! is_array( $value ) || array_values( $value ) !== $value || count( $value ) > 2000 ) {
			throw new \RuntimeException( 'bricks_unsupported_format' );
		}
		foreach ( $value as $index => $element ) {
			if ( ! is_array( $element ) || ! is_string( $element['id'] ?? null ) || ! preg_match( '/^[A-Za-z0-9_-]{1,64}$/D', $element['id'] ) || ! is_string( $element['name'] ?? null ) || ! preg_match( '/^[A-Za-z0-9_-]{1,100}$/D', $element['name'] ) ) {
				throw new \RuntimeException( 'bricks_unsupported_element' );
			}
			if ( ! array_key_exists( 'settings', $element ) ) {
				continue;
			}
			if ( ! is_array( $element['settings'] ) ) {
				throw new \RuntimeException( 'bricks_unsupported_element' );
			}
			$settings = $element['settings'];
			foreach ( $settings as $key => $control ) {
				$key = (string) $key;
				if ( 'image' === $key ) {
					$settings[ $key ] = self::bricks_media( $control, $ids, $urls, $names );
				} elseif ( is_array( $control ) && array_key_exists( 'image', $control ) && preg_match( '/^_background(?::[a-z0-9_-]{1,64})*$/D', $key ) ) {
					$settings[ $key ]['image'] = self::bricks_media( $control['image'], $ids, $urls, $names );
				} elseif ( 'items' === $key && 'image-gallery' === $element['name'] && is_array( $control ) && array_key_exists( 'images', $control ) ) {
					if ( ! is_array( $control['images'] ) || array_values( $control['images'] ) !== $control['images'] || count( $control['images'] ) > 500 ) {
						throw new \RuntimeException( 'bricks_unsupported_gallery' );
					}
					foreach ( $control['images'] as $position => $image ) {
						$settings[ $key ]['images'][ $position ] = self::bricks_media( $image, $ids, $urls, $names );
					}
				}
			}
			if ( $settings !== $element['settings'] ) {
				// Global elements and components render shared settings stored elsewhere.
				if ( isset( $element['global'] ) || isset( $element['cid'] ) ) {
					throw new \RuntimeException( 'bricks_shared_element' );
				}
				$value[ $index ]['settings'] = $settings;
			}
		}
		self::bricks_verify( $value, $ids, $urls );
		return $value;
	}

	/**
	 * Rewrite one Bricks image control value as a unit, or refuse.
	 *
	 * @param mixed $media Control value.
	 * @param array $ids Retired to canonical IDs.
	 * @param array $urls Exact URL map.
	 * @param array $names Exact basename map.
	 * @throws \RuntimeException Unsupported, dynamic or inconsistent selected media.
	 */
	private static function bricks_media( $media, array $ids, array $urls, array $names ) {
		if ( ! is_array( $media ) ) {
			// Non-object values are not a known image schema; verification decides.
			return $media;
		}
		$id      = $media['id'] ?? null;
		$retired = ( is_int( $id ) || ( is_string( $id ) && preg_match( '/^[1-9][0-9]{0,19}$/D', $id ) ) ) && isset( $ids[ (int) $id ] );
		$mapped  = false;
		foreach ( array( 'full', 'url' ) as $slot ) {
			$mapped = $mapped || ( isset( $media[ $slot ] ) && is_string( $media[ $slot ] ) && isset( $urls[ $media[ $slot ] ] ) );
		}
		if ( ! $retired && ! $mapped ) {
			return $media;
		}
		if ( array_diff( array_map( 'strval', array_keys( $media ) ), self::BRICKS_MEDIA_KEYS ) ) {
			// Dynamic data or an unknown sub-control: the stored value is not the rendered value.
			throw new \RuntimeException( 'bricks_unknown_media_control' );
		}
		if ( null !== $id && '' !== $id && ! $retired ) {
			throw new \RuntimeException( 'bricks_id_url_conflict' );
		}
		if ( $retired ) {
			$media['id'] = is_int( $id ) ? (int) $ids[ (int) $id ] : (string) $ids[ (int) $id ];
		}
		foreach ( array( 'full', 'url' ) as $slot ) {
			if ( ! isset( $media[ $slot ] ) || '' === $media[ $slot ] ) {
				continue;
			}
			if ( ! is_string( $media[ $slot ] ) || ! isset( $urls[ $media[ $slot ] ] ) ) {
				// A size whose bytes are not identical cannot be swapped safely.
				throw new \RuntimeException( 'bricks_unmapped_media_url' );
			}
			$media[ $slot ] = $urls[ $media[ $slot ] ];
		}
		if ( isset( $media['filename'] ) && '' !== $media['filename'] ) {
			if ( ! is_string( $media['filename'] ) || ! isset( $names[ $media['filename'] ] ) ) {
				throw new \RuntimeException( 'bricks_unmapped_filename' );
			}
			$media['filename'] = $names[ $media['filename'] ];
		}
		return $media;
	}

	/**
	 * Refuse a rewritten tree in which the Bricks reader or exact text still finds a selected item.
	 *
	 * @param array $tree Rewritten element list.
	 * @param array $ids Retired to canonical IDs.
	 * @param array $urls Exact URL map.
	 * @throws \RuntimeException Remaining or unreadable reference.
	 */
	private static function bricks_verify( array $tree, array $ids, array $urls ): void {
		$read = Scan\Builder_Adapter::extract( $tree, 'Bricks' );
		if ( array_diff( $read['issues'], array( 'builder_custom_controls_not_resolved' ) ) ) {
			throw new \RuntimeException( 'bricks_reader_incomplete' );
		}
		foreach ( $read['refs'] as $ref ) {
			if ( ( 'id' === $ref['match_type'] && isset( $ids[ (int) $ref['value'] ] ) ) || ( 'url' === $ref['match_type'] && isset( $urls[ $ref['value'] ] ) ) ) {
				throw new \RuntimeException( 'bricks_unsupported_reference' );
			}
		}
		$needles = array_keys( $urls );
		$stack   = array( array( $tree, 0 ) );
		$nodes   = 0;
		while ( $stack ) {
			list( $item, $depth ) = array_pop( $stack );
			if ( ++$nodes > 20000 || $depth > 24 || is_object( $item ) || is_resource( $item ) ) {
				throw new \RuntimeException( 'bricks_reader_incomplete' );
			}
			if ( is_string( $item ) ) {
				foreach ( $needles as $needle ) {
					if ( '' !== $needle && false !== strpos( $item, $needle ) ) {
						throw new \RuntimeException( 'bricks_unsupported_reference' );
					}
				}
			} elseif ( is_array( $item ) ) {
				// A media-shaped value (ID beside a URL/filename) outside a supported slot.
				$id = $item['id'] ?? null;
				if ( ( is_int( $id ) || ( is_string( $id ) && ctype_digit( $id ) ) ) && isset( $ids[ (int) $id ] ) && ( isset( $item['url'] ) || isset( $item['full'] ) || isset( $item['filename'] ) ) ) {
					throw new \RuntimeException( 'bricks_unsupported_reference' );
				}
				foreach ( $item as $key => $child ) {
					$stack[] = array( (string) $key, $depth + 1 );
					$stack[] = array( $child, $depth + 1 );
				}
			}
		}
	}
	/**
	 * Rewrite typed Beaver Builder photo, background and gallery slots of a node map.
	 *
	 * Array and validated public stdClass node maps retain their exact container types.
	 * Writes are limited to `photo`/`photo_src`
	 * on `photo` modules, `bg_image`/`bg_image_src` on any node and `photos[]` on
	 * `gallery` modules, by exact whole-value mapping. Any selected reference left
	 * elsewhere fails the whole source closed.
	 *
	 * @param mixed $value Unserialized Beaver node map.
	 * @param array $ids Retired to canonical IDs.
	 * @param array $urls Exact retired to canonical URLs (original and identical sizes).
	 * @param array $photo_caches Approved canonical API photo caches.
	 * @throws \RuntimeException Machine reason code; nothing may be written.
	 */
	public static function beaver( $value, array $ids, array $urls, array $photo_caches = array() ): array {
		$original     = $value;
		$cache_writes = array();
		$value        = Beaver_Codec::arrays( $value );
		if ( ! is_array( $value ) || ( $value && array_values( $value ) === $value ) || count( $value ) > 2000 ) {
			throw new \RuntimeException( 'beaver_unsupported_format' );
		}
		foreach ( $value as $node_id => $node ) {
			if ( ! is_string( $node_id ) || ! preg_match( '/^[A-Za-z0-9_-]{1,64}$/D', $node_id ) || ! is_array( $node ) || ( $node['node'] ?? null ) !== $node_id || ! is_string( $node['type'] ?? null ) || ! preg_match( '/^[a-z0-9_-]{1,64}$/D', $node['type'] ) ) {
				throw new \RuntimeException( 'beaver_unsupported_node' );
			}
			if ( ! array_key_exists( 'settings', $node ) ) {
				continue;
			}
			if ( ! is_array( $node['settings'] ) ) {
				throw new \RuntimeException( 'beaver_unsupported_node' );
			}
			$settings = $node['settings'];
			$module   = 'module' === $node['type'] ? (string) ( $settings['type'] ?? '' ) : '';
			if ( array_key_exists( 'bg_image', $settings ) ) {
				$settings = self::beaver_pair( $settings, 'bg_image', 'bg_image_src', $ids, $urls );
			}
			if ( 'photo' === $module && array_key_exists( 'photo', $settings ) ) {
				$changed = self::beaver_pair( $settings, 'photo', 'photo_src', $ids, $urls );
				if ( $changed !== $settings && ! in_array( $settings['photo_source'] ?? 'library', array( '', 'library' ), true ) ) {
					// URL-sourced photos render `photo_url`, not the library attachment.
					throw new \RuntimeException( 'beaver_unknown_media_source' );
				}
				$settings = $changed;
			}
			if ( 'gallery' === $module && array_key_exists( 'photos', $settings ) ) {
				$source_node     = (array) $original[ $node_id ];
				$source_settings = (array) $source_node['settings'];
				$photos          = $source_settings['photos'];
				if ( ! is_array( $photos ) || array_values( $photos ) !== $photos || count( $photos ) > 500 ) {
					throw new \RuntimeException( 'beaver_unsupported_gallery' );
				}
				foreach ( $photos as $position => $photo ) {
					if ( self::beaver_id( $photo, $ids ) ) {
						$settings['photos'][ $position ] = is_int( $photo ) ? (int) $ids[ $photo ] : (string) $ids[ (int) $photo ];
					}
				}
			}
			if ( $settings !== $node['settings'] ) {
				// Global nodes render settings stored in a saved template; Themer connections render other data.
				foreach ( array( 'template_id', 'template_node_id', 'template_root_node', 'global' ) as $shared ) {
					if ( ! empty( $node[ $shared ] ) ) {
						throw new \RuntimeException( 'beaver_shared_node' );
					}
				}
				if ( ! empty( $settings['connections'] ) && array_filter( (array) $settings['connections'] ) ) {
					throw new \RuntimeException( 'beaver_dynamic_connection' );
				}
				if ( ! empty( $settings['photo_data'] ) ) {
					throw new \RuntimeException( 'beaver_cached_media_data' );
				}
				if ( ! empty( $settings['data'] ) ) {
					$old_photo = $node['settings']['photo'] ?? null;
					$target    = $ids[ (int) $old_photo ] ?? 0;
					$cache     = $photo_caches[ $target ] ?? null;
					if ( ! is_object( $cache ) || 'stdClass' !== get_class( $cache ) ) {
						throw new \RuntimeException( 'beaver_cached_media_data' );
					}
					Beaver_Codec::arrays( array( 'cache' => $cache ) );
					$cached_id     = (int) ( $settings['data']['id'] ?? 0 );
					$old_id        = (int) $old_photo;
					$canonical_id  = (int) ( $cache->id ?? 0 );
					$canonical_url = $cache->url ?? null;
					$mapped_url    = $urls[ $settings['data']['url'] ?? '' ] ?? null;
					if ( 'photo' !== $module || ! self::beaver_id( $old_photo, $ids ) || ! is_array( $settings['data'] ) || $cached_id !== $old_id || ! is_object( $cache ) || 'stdClass' !== get_class( $cache ) || $target !== $canonical_id || ! isset( $urls[ $settings['data']['url'] ?? '' ] ) || $mapped_url !== $canonical_url || ! empty( $settings['crop'] ) ) {
						throw new \RuntimeException( 'beaver_cached_media_data' );
					}
					// Validate the API result independently, then retain its full object shape.
					$cache       = Beaver_Codec::decode( serialize( array( 'cache' => $cache ) ) )['cache']; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Strict inert codec immediately checks the supplied API tree.
					$plain_cache = Beaver_Codec::arrays( array( 'cache' => $cache ) )['cache'];
					$old_sizes   = $settings['data']['sizes'] ?? array();
					$new_sizes   = $plain_cache['sizes'] ?? array();
					if ( ! is_array( $old_sizes ) || ! is_array( $new_sizes ) || array_keys( $old_sizes ) !== array_keys( $new_sizes ) ) {
						throw new \RuntimeException( 'beaver_cached_sizes_differ' );
					}
					foreach ( $old_sizes as $size => $old_size ) {
						$new_size = $new_sizes[ $size ];
						$mapped   = $urls[ $old_size['url'] ?? '' ] ?? null;
						$new_url  = $new_size['url'] ?? null;
						if ( ! is_array( $old_size ) || ! is_array( $new_size ) || ! is_string( $mapped ) || $mapped !== $new_url ) {
							throw new \RuntimeException( 'beaver_cached_sizes_differ' );
						}
						foreach ( array( 'width', 'height', 'orientation' ) as $dimension ) {
							if ( ( $old_size[ $dimension ] ?? null ) !== ( $new_size[ $dimension ] ?? null ) ) {
								throw new \RuntimeException( 'beaver_cached_sizes_differ' );
							}
						}
					}
					$cache_writes[ $node_id ] = $cache;
					$settings['data']         = Beaver_Codec::arrays( array( 'cache' => $cache ) )['cache'];
				}
				$value[ $node_id ]['settings'] = $settings;
			}
		}
		self::beaver_verify( $value, $ids, $urls );
		foreach ( $cache_writes as $node_id => $cache ) {
			// Restore unchanged containers before installing the independently validated replacement.
			$node                                  = (array) $original[ $node_id ];
			$settings                              = (array) $node['settings'];
			$value[ $node_id ]['settings']['data'] = Beaver_Codec::arrays( array( 'cache' => $settings['data'] ) )['cache'];
		}
		$result = Beaver_Codec::restore( $original, $value );
		foreach ( $cache_writes as $node_id => $cache ) {
			$node     = $result[ $node_id ];
			$settings = is_object( $node ) ? $node->settings : $node['settings'];
			if ( is_object( $settings ) ) {
				$settings->data = $cache; } else {
				$settings['data'] = $cache; }
				if ( is_object( $node ) ) {
					$node->settings = $settings; } else {
								$node['settings'] = $settings; }
					$result[ $node_id ] = $node;
		}
		return $result;
	}

	/**
	 * Whether a stored scalar is a selected attachment ID.
	 *
	 * @param mixed $value Stored scalar.
	 * @param array $ids Retired to canonical IDs.
	 */
	private static function beaver_id( $value, array $ids ): bool {
		return ( is_int( $value ) || ( is_string( $value ) && preg_match( '/^[1-9][0-9]{0,19}$/D', $value ) ) ) && isset( $ids[ (int) $value ] );
	}

	/**
	 * Rewrite one Beaver ID/URL setting pair as a unit, or refuse.
	 *
	 * @param array  $settings Node settings.
	 * @param string $id_key Attachment ID setting.
	 * @param string $src_key Companion URL setting.
	 * @param array  $ids Retired to canonical IDs.
	 * @param array  $urls Exact URL map.
	 * @throws \RuntimeException Inconsistent or unmapped selected media.
	 */
	private static function beaver_pair( array $settings, string $id_key, string $src_key, array $ids, array $urls ): array {
		$id      = $settings[ $id_key ];
		$src     = $settings[ $src_key ] ?? null;
		$retired = self::beaver_id( $id, $ids );
		$mapped  = is_string( $src ) && isset( $urls[ $src ] );
		if ( ! $retired && ! $mapped ) {
			return $settings;
		}
		if ( null !== $id && '' !== $id && ! $retired ) {
			throw new \RuntimeException( 'beaver_id_url_conflict' );
		}
		if ( $retired ) {
			$settings[ $id_key ] = is_int( $id ) ? (int) $ids[ $id ] : (string) $ids[ (int) $id ];
		}
		if ( null !== $src && '' !== $src ) {
			if ( ! $mapped ) {
				// A size whose bytes are not identical cannot be swapped safely.
				throw new \RuntimeException( 'beaver_unmapped_media_url' );
			}
			$settings[ $src_key ] = $urls[ $src ];
		}
		return $settings;
	}

	/**
	 * Refuse a rewritten node map in which the reader, exact text or a media-named setting still finds a selected item.
	 *
	 * @param array $tree Rewritten node map.
	 * @param array $ids Retired to canonical IDs.
	 * @param array $urls Exact URL map.
	 * @throws \RuntimeException Remaining or unreadable reference.
	 */
	private static function beaver_verify( array $tree, array $ids, array $urls ): void {
		$read = Scan\Builder_Adapter::extract( $tree, 'Beaver Builder' );
		if ( array_diff( $read['issues'], array( 'builder_custom_controls_not_resolved' ) ) ) {
			throw new \RuntimeException( 'beaver_reader_incomplete' );
		}
		foreach ( $read['refs'] as $ref ) {
			if ( ( 'id' === $ref['match_type'] && isset( $ids[ (int) $ref['value'] ] ) ) || ( 'url' === $ref['match_type'] && isset( $urls[ $ref['value'] ] ) ) ) {
				throw new \RuntimeException( 'beaver_unsupported_reference' );
			}
		}
		$needles = array_keys( $urls );
		$stack   = array( array( $tree, 0, '' ) );
		$nodes   = 0;
		while ( $stack ) {
			list( $item, $depth, $key ) = array_pop( $stack );
			if ( ++$nodes > 20000 || $depth > 24 || is_object( $item ) || is_resource( $item ) ) {
				throw new \RuntimeException( 'beaver_reader_incomplete' );
			}
			// Unparsed media-named settings (responsive backgrounds, video, custom modules) holding a selected ID.
			$media_key = preg_match( '/photo|image|gallery|video|poster|logo|thumb|attachment|media|avatar/i', $key ) && ! preg_match( '/width|height|size|position|opacity|align|radius|spacing|margin|padding|border|color|columns|count|speed|delay|duration/i', $key );
			if ( is_string( $item ) ) {
				foreach ( $needles as $needle ) {
					if ( '' !== $needle && false !== strpos( $item, $needle ) ) {
						throw new \RuntimeException( 'beaver_unsupported_reference' );
					}
				}
				if ( $media_key && preg_match( '/^[0-9]+(?:\s*,\s*[0-9]+)*$/D', $item ) ) {
					foreach ( preg_split( '/\s*,\s*/', $item ) as $part ) {
						if ( self::beaver_id( $part, $ids ) ) {
							throw new \RuntimeException( 'beaver_unsupported_reference' );
						}
					}
				}
			} elseif ( is_int( $item ) ) {
				if ( $media_key && self::beaver_id( $item, $ids ) ) {
					throw new \RuntimeException( 'beaver_unsupported_reference' );
				}
			} elseif ( is_array( $item ) ) {
				// A media-shaped value (ID beside a URL/filename) outside a supported slot.
				$id = $item['id'] ?? null;
				if ( self::beaver_id( $id, $ids ) && ( isset( $item['url'] ) || isset( $item['src'] ) || isset( $item['full'] ) || isset( $item['filename'] ) ) ) {
					throw new \RuntimeException( 'beaver_unsupported_reference' );
				}
				foreach ( $item as $child_key => $child ) {
					// Lists inherit their parent's setting name (for example `photos`).
					$stack[] = array( (string) $child_key, $depth + 1, '' );
					$stack[] = array( $child, $depth + 1, is_int( $child_key ) ? $key : (string) $child_key );
				}
			}
		}
	}
}
