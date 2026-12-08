<?php
namespace Xtra\Addons\Library;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Xtra Library catalog — the bundled (offline) template collection.
 *
 * Layout of `templates/`:
 *   library.json           manifest: categories, kits and one entry per template
 *   sections/<slug>.json   Elementor template JSON (`content` = element tree)
 *   pages/<slug>.json
 *   thumbs/<slug>.webp     card thumbnail
 *   previews/<slug>.webp   full-height preview (pages)
 *   images/<file>          artwork referenced from templates as `xtra-asset://images/<file>`
 *
 * The free plugin never contacts a server for this. Extra (Pro / cloud) items can be added through the
 * `xtra_library_items` filter and their content supplied through `xtra_library_item_content`.
 */
final class Catalog {

	const ASSET_SCHEME = 'xtra-asset://';

	/** @var array|null */
	private static $manifest = null;

	/**
	 * Raw manifest from templates/library.json.
	 *
	 * @return array{version:string,categories:array,kits:array,items:array}
	 */
	public static function manifest(): array {
		if ( null !== self::$manifest ) {
			return self::$manifest;
		}

		$empty = array(
			'version'    => '',
			'categories' => array(),
			'kits'       => array(),
			'items'      => array(),
		);

		$file = XTRA_PATH . 'templates/library.json';
		$raw  = is_readable( $file ) ? file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local plugin file.
		$data = $raw ? json_decode( $raw, true ) : null;

		self::$manifest = is_array( $data ) ? array_merge( $empty, $data ) : $empty;

		return self::$manifest;
	}

	/**
	 * Items ready for the editor UI (absolute asset URLs, normalised fields).
	 *
	 * @return array[]
	 */
	public static function items(): array {
		$items = array();

		foreach ( self::manifest()['items'] as $item ) {
			if ( empty( $item['slug'] ) || empty( $item['type'] ) ) {
				continue;
			}
			$items[] = self::normalise_item( $item );
		}

		/**
		 * Filter the library items. Pro / cloud kits are appended here.
		 *
		 * @param array[] $items Normalised items (see Catalog::normalise_item()).
		 */
		return (array) apply_filters( 'xtra_library_items', $items );
	}

	/**
	 * Find a single item by slug.
	 *
	 * @param string $slug Template slug.
	 * @return array|null
	 */
	public static function find( string $slug ): ?array {
		foreach ( self::items() as $item ) {
			if ( ( $item['slug'] ?? '' ) === $slug ) {
				return $item;
			}
		}
		return null;
	}

	/**
	 * Normalise one manifest entry.
	 *
	 * @param array $item Raw entry.
	 * @return array
	 */
	private static function normalise_item( array $item ): array {
		$thumb   = ! empty( $item['thumb'] ) ? XTRA_URL . 'templates/' . ltrim( $item['thumb'], '/' ) : '';
		$preview = ! empty( $item['preview'] ) ? XTRA_URL . 'templates/' . ltrim( $item['preview'], '/' ) : $thumb;

		return array(
			'slug'     => sanitize_key( $item['slug'] ),
			'type'     => 'page' === $item['type'] ? 'page' : 'section',
			'title'    => (string) ( $item['title'] ?? $item['slug'] ),
			'category' => sanitize_key( $item['category'] ?? '' ),
			'kit'      => sanitize_key( $item['kit'] ?? '' ),
			'tags'     => array_map( 'sanitize_text_field', (array) ( $item['tags'] ?? array() ) ),
			'widgets'  => array_map( 'sanitize_text_field', (array) ( $item['widgets'] ?? array() ) ),
			'thumb'    => $thumb,
			'preview'  => $preview,
			'palette'  => isset( $item['palette'] ) && is_array( $item['palette'] ) ? array_map( 'sanitize_text_field', $item['palette'] ) : null,
			'source'   => (string) ( $item['source'] ?? 'bundled' ),
		);
	}

	/**
	 * Load an item's element tree, ready to insert: fresh element IDs and resolved artwork.
	 *
	 * @param string $slug          Template slug.
	 * @param bool   $import_images Copy artwork into the Media Library (otherwise it is served from the plugin).
	 * @return array|\WP_Error      array{title:string,type:string,content:array}
	 */
	public static function prepare( string $slug, bool $import_images ) {
		$item = self::find( $slug );

		if ( ! $item ) {
			return new \WP_Error( 'xtra_not_found', esc_html__( 'Template not found.', 'talindo-addons-for-elementor' ), array( 'status' => 404 ) );
		}

		$data = self::read_content( $item );

		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$content = $data['content'];
		$content = self::regenerate_ids( $content );
		$content = self::resolve_assets( $content, $import_images && current_user_can( 'upload_files' ) );

		return array(
			'title'   => $item['title'],
			'type'    => $item['type'],
			'content' => $content,
			'page'    => isset( $data['page_settings'] ) && is_array( $data['page_settings'] ) ? $data['page_settings'] : array(),
		);
	}

	/**
	 * Read an item's JSON from disk (or from a Pro/cloud provider through the filter).
	 *
	 * @param array $item Normalised item.
	 * @return array|\WP_Error
	 */
	private static function read_content( array $item ) {
		/**
		 * Supply the content of a non-bundled item (return array{content:array}) or a WP_Error to refuse it
		 * (an add-on may decline to serve one of its own items).
		 *
		 * @param array|\WP_Error|null $data Null = not handled.
		 * @param array                $item The item being requested.
		 */
		$data = apply_filters( 'xtra_library_item_content', null, $item );

		if ( is_wp_error( $data ) ) {
			return $data;
		}

		if ( null === $data ) {
			$dir  = 'page' === $item['type'] ? 'pages' : 'sections';
			$path = XTRA_PATH . 'templates/' . $dir . '/' . $item['slug'] . '.json';

			if ( ! is_readable( $path ) ) {
				return new \WP_Error( 'xtra_not_found', esc_html__( 'Template file is missing.', 'talindo-addons-for-elementor' ), array( 'status' => 404 ) );
			}

			$data = json_decode( (string) file_get_contents( $path ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local plugin file.
		}

		if ( ! is_array( $data ) || empty( $data['content'] ) || ! is_array( $data['content'] ) ) {
			return new \WP_Error( 'xtra_bad_template', esc_html__( 'Template data is invalid.', 'talindo-addons-for-elementor' ), array( 'status' => 500 ) );
		}

		return $data;
	}

	/**
	 * Give every element a new unique ID so the same template can be inserted many times.
	 *
	 * @param array $elements Element tree.
	 * @return array
	 */
	public static function regenerate_ids( array $elements ): array {
		foreach ( $elements as &$element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}
			$element['id'] = substr( bin2hex( random_bytes( 4 ) ), 0, 7 );
			if ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) ) {
				$element['elements'] = self::regenerate_ids( $element['elements'] );
			}
		}
		unset( $element );

		return $elements;
	}

	/**
	 * Folders that can hold `xtra-asset://` files. The free plugin's `templates/` comes first; Xtra Pro adds its own.
	 *
	 * @return array<int, array{path:string,url:string}>
	 */
	public static function asset_roots(): array {
		$roots = array(
			array(
				'path' => XTRA_PATH . 'templates/',
				'url'  => XTRA_URL . 'templates/',
			),
		);

		return (array) apply_filters( 'xtra_library_asset_roots', $roots );
	}

	/**
	 * The root that contains `$rel` (e.g. `images/hero.webp`); the first root when none does.
	 *
	 * @param string $rel Path relative to a templates/ folder.
	 * @return array{path:string,url:string}
	 */
	public static function locate_asset( string $rel ): array {
		$roots = self::asset_roots();

		foreach ( $roots as $root ) {
			if ( is_readable( $root['path'] . $rel ) ) {
				return $root;
			}
		}

		return $roots[0];
	}

	/**
	 * Replace every `xtra-asset://…` reference with a real URL (and attachment ID when imported).
	 *
	 * @param mixed $node          Any part of the tree.
	 * @param bool  $import_images Sideload into the Media Library.
	 * @return mixed
	 */
	private static function resolve_assets( $node, bool $import_images ) {
		if ( is_string( $node ) ) {
			if ( false === strpos( $node, self::ASSET_SCHEME ) ) {
				return $node;
			}
			// Free-form strings (HTML in text editors, CSS): swap each reference for the URL of the file.
			return (string) preg_replace_callback(
				'~' . preg_quote( self::ASSET_SCHEME, '~' ) . '([A-Za-z0-9._/-]+)~',
				static function ( $m ) {
					return self::locate_asset( $m[1] )['url'] . $m[1];
				},
				$node
			);
		}

		if ( ! is_array( $node ) ) {
			return $node;
		}

		// Elementor media value: array( 'url' => …, 'id' => … ).
		if ( isset( $node['url'] ) && is_string( $node['url'] ) && 0 === strpos( $node['url'], self::ASSET_SCHEME ) ) {
			$rel      = substr( $node['url'], strlen( self::ASSET_SCHEME ) );
			$imported = $import_images ? self::import_image( $rel ) : null;

			$node['url'] = $imported ? $imported['url'] : self::locate_asset( $rel )['url'] . $rel;
			$node['id']  = $imported ? $imported['id'] : '';

			if ( isset( $node['source'] ) ) {
				$node['source'] = 'library';
			}
			return $node;
		}

		foreach ( $node as $key => $value ) {
			$node[ $key ] = self::resolve_assets( $value, $import_images );
		}

		return $node;
	}

	/**
	 * Copy a bundled image into the Media Library once; later imports reuse the same attachment.
	 *
	 * @param string $rel Path relative to templates/ (e.g. `images/hero-1.jpg`).
	 * @return array{id:int,url:string}|null
	 */
	private static function import_image( string $rel ): ?array {
		// Writing to the Media Library requires the upload capability, whoever the caller is.
		if ( ! current_user_can( 'upload_files' ) ) {
			return null;
		}

		$rel = ltrim( $rel, '/' );

		// Only files inside templates/images/.
		if ( 0 !== strpos( $rel, 'images/' ) || false !== strpos( $rel, '..' ) ) {
			return null;
		}

		$source = self::locate_asset( $rel )['path'] . $rel;
		if ( ! is_readable( $source ) ) {
			return null;
		}

		$key      = 'xtra-' . XTRA_VERSION . ':' . $rel;
		$existing = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => '_xtra_library_asset', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- tiny lookup, cached by WP.
				'meta_value'     => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);

		if ( $existing ) {
			$url = wp_get_attachment_url( (int) $existing[0] );
			if ( $url ) {
				return array(
					'id'  => (int) $existing[0],
					'url' => $url,
				);
			}
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$tmp = wp_tempnam( basename( $rel ) );
		if ( ! $tmp || ! copy( $source, $tmp ) ) {
			return null;
		}

		$file_array = array(
			'name'     => basename( $rel ),
			'tmp_name' => $tmp,
		);

		$id = media_handle_sideload( $file_array, 0, null, array( 'post_title' => 'Xtra Library – ' . basename( $rel, '.' . pathinfo( $rel, PATHINFO_EXTENSION ) ) ) );

		if ( is_wp_error( $id ) ) {
			wp_delete_file( $tmp );
			return null;
		}

		update_post_meta( $id, '_xtra_library_asset', $key );

		$url = wp_get_attachment_url( $id );

		return $url ? array(
			'id'  => (int) $id,
			'url' => $url,
		) : null;
	}
}
