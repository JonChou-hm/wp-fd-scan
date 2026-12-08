<?php
/**
 * REST routes that serve the Design Library from its remote JSON files.
 *
 * @package DesignOrbitalStarterBlocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Where the library JSON files are read from. `npm run release` stops unless this is the Cloudflare URL.
define( 'DOSB_LIBRARY_URL', 'https://designorbital-files.pages.dev/library-starter-v1/' );

define( 'DOSB_LIBRARY_CACHE_TTL', 7 * DAY_IN_SECONDS );

/**
 * Registers the library routes.
 */
function dosb_register_library_route() {
	$can_edit = function () {
		return current_user_can( 'edit_posts' );
	};
	$type     = array(
		'required' => true,
		'type'     => 'string',
		'enum'     => array( 'patterns', 'pages' ),
	);

	register_rest_route(
		DOSB_REST_NAMESPACE,
		'/library',
		array(
			'methods'             => 'GET',
			'callback'            => 'dosb_library_callback',
			'permission_callback' => $can_edit,
			'args'                => array( 'type' => $type ),
		)
	);

	register_rest_route(
		DOSB_REST_NAMESPACE,
		'/library/content',
		array(
			'methods'             => 'GET',
			'callback'            => 'dosb_library_content_callback',
			'permission_callback' => $can_edit,
			'args'                => array(
				'type'  => $type,
				'slugs' => array(
					'required' => true,
					'type'     => 'array',
					'items'    => array( 'type' => 'string' ),
					'maxItems' => 50,
				),
			),
		)
	);
}
add_action( 'rest_api_init', 'dosb_register_library_route' );

/**
 * Returns the locations pattern images may be copied from.
 *
 * @return string[] URL prefixes.
 */
function dosb_get_image_sources() {
	return (array) apply_filters(
		'dosb_library_image_sources',
		array( 'https://designorbital-files.pages.dev/library-starter-v1/assets/images/' )
	);
}

/**
 * Returns the names of the JSON files a library type is read from.
 *
 * @param string $type Either `patterns` or `pages`.
 * @return string[] File names inside DOSB_LIBRARY_URL.
 */
function dosb_get_library_files( $type ) {
	/**
	 * Filters the names of the JSON files a library type is read from.
	 *
	 * @param string[] $files File names inside DOSB_LIBRARY_URL.
	 * @param string   $type  Either `patterns` or `pages`.
	 */
	return (array) apply_filters( 'dosb_library_files', array( "{$type}.json" ), $type );
}

/**
 * Returns a filesystem object for the cache folder.
 *
 * The folder is inside uploads, which PHP can always write to directly, so no
 * FTP credentials are involved.
 *
 * @return WP_Filesystem_Direct Filesystem.
 */
function dosb_library_filesystem() {
	require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
	require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';

	return new WP_Filesystem_Direct( null );
}

/**
 * Returns the cache folder.
 *
 * @return string Absolute path with a trailing slash.
 */
function dosb_library_cache_dir() {
	return trailingslashit( wp_upload_dir( null, false )['basedir'] ) . 'dosb-library/';
}

/**
 * Clears the cached library.
 *
 * The copies are marked as expired instead of deleted, so the next read
 * downloads fresh files but can still fall back on them if that fails.
 */
function dosb_clear_library_cache() {
	$filesystem = dosb_library_filesystem();
	$directory  = dosb_library_cache_dir();

	$files = $filesystem->dirlist( $directory );

	if ( ! is_array( $files ) ) {
		return;
	}

	foreach ( array_keys( $files ) as $name ) {
		$filesystem->touch( $directory . $name, 1 );
	}
}

/**
 * Checks downloaded block markup for anything that could run code.
 *
 * The library is written into the editor by people who may be allowed to save
 * unfiltered HTML, so a tampered file must never reach them. An item that fails
 * is left out whole, because changing its markup could make its blocks invalid.
 *
 * @param string $markup Block markup.
 * @return bool Whether the markup is safe to offer.
 */
function dosb_is_safe_library_markup( $markup ) {
	$blocked_tags = array( 'SCRIPT', 'STYLE', 'IFRAME', 'OBJECT', 'EMBED', 'BASE', 'LINK', 'META' );
	$url_names    = array( 'href', 'action', 'formaction', 'xlink:href' );
	$tags         = new WP_HTML_Tag_Processor( $markup );

	while ( $tags->next_tag() ) {
		if ( in_array( $tags->get_tag(), $blocked_tags, true ) || $tags->get_attribute_names_with_prefix( 'on' ) ) {
			return false;
		}

		foreach ( $url_names as $url_name ) {
			$url = $tags->get_attribute( $url_name );

			if ( is_string( $url ) && wp_kses_bad_protocol( $url, wp_allowed_protocols() ) !== $url ) {
				return false;
			}
		}
	}

	return true;
}

/**
 * Checks that a screenshot URL points to one of the library's image sources.
 *
 * Only the host is compared, so http and https copies of the same source both pass.
 *
 * @param string $url Screenshot URL.
 * @return bool Whether the URL may be shown.
 */
function dosb_is_library_screenshot( $url ) {
	$host = wp_parse_url( $url, PHP_URL_HOST );

	if ( ! $host || esc_url_raw( $url, array( 'http', 'https' ) ) !== $url ) {
		return false;
	}

	foreach ( dosb_get_image_sources() as $source ) {
		if ( wp_parse_url( $source, PHP_URL_HOST ) === $host ) {
			return true;
		}
	}

	return false;
}

/**
 * Turns the decoded contents of a library file into clean items.
 *
 * An item needs block markup, a screenshot, or both. An item with only a
 * screenshot is a preview: the library shows its picture and cannot insert it.
 *
 * @param mixed $data Decoded JSON.
 * @return array[] Library items.
 */
function dosb_normalize_library_items( $data ) {
	$items = array();

	foreach ( is_array( $data ) ? $data : array() as $item ) {
		if ( ! is_array( $item ) || empty( $item['slug'] ) ) {
			continue;
		}

		$content    = isset( $item['content'] ) && is_string( $item['content'] ) ? $item['content'] : '';
		$screenshot = isset( $item['screenshot'] ) && is_string( $item['screenshot'] ) ? $item['screenshot'] : '';

		if ( '' !== $content && ! dosb_is_safe_library_markup( $content ) ) {
			continue;
		}

		if ( '' !== $screenshot && ! dosb_is_library_screenshot( $screenshot ) ) {
			$screenshot = '';
		}

		if ( '' === $content && '' === $screenshot ) {
			continue;
		}

		// Plain text only: a tampered file cannot pass markup or odd types through.
		$text = static function ( $value ) {
			return is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
		};

		$slug = $text( $item['slug'] );

		if ( '' === $slug ) {
			continue;
		}

		$items[] = array(
			'slug'        => $slug,
			'title'       => isset( $item['title'] ) ? $text( $item['title'] ) : '',
			'description' => isset( $item['description'] ) ? $text( $item['description'] ) : '',
			'categories'  => isset( $item['categories'] ) ? array_values( array_filter( array_map( $text, (array) $item['categories'] ) ) ) : array(),
			'tier'        => isset( $item['tier'] ) && is_string( $item['tier'] ) ? sanitize_key( $item['tier'] ) : 'free',
			'screenshot'  => $screenshot,
			'content'     => $content,
		);
	}

	return $items;
}

/**
 * Downloads one library file.
 *
 * @param string $url File URL.
 * @return array[]|null Library items (an empty file gives an empty array), or null if the download failed.
 */
function dosb_download_library_file( $url ) {
	$response = wp_safe_remote_get(
		$url,
		array(
			'timeout'             => 30,
			'limit_response_size' => 32 * MB_IN_BYTES,
		)
	);

	if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
		return null;
	}

	$data = json_decode( wp_remote_retrieve_body( $response ), true );

	return is_array( $data ) ? dosb_normalize_library_items( $data ) : null;
}

/**
 * Returns the items of one library file, from its cached copy when possible.
 *
 * The copy is named after the full URL, so changing DOSB_LIBRARY_URL reads
 * the right files straight away. An empty file is cached like any other.
 *
 * @param string $name File name inside DOSB_LIBRARY_URL.
 * @return array[]|null Library items, or null if the file could not be read and there is no copy.
 */
function dosb_get_library_file_items( $name ) {
	$filesystem = dosb_library_filesystem();
	$url        = DOSB_LIBRARY_URL . $name;
	$directory  = dosb_library_cache_dir();
	$path       = $directory . md5( $url ) . '.json';
	$copy       = $filesystem->exists( $path ) ? json_decode( (string) $filesystem->get_contents( $path ), true ) : null;
	$has_copy   = is_array( $copy );

	if ( $has_copy && time() - (int) $filesystem->mtime( $path ) < DOSB_LIBRARY_CACHE_TTL ) {
		return $copy;
	}

	$items = dosb_download_library_file( $url );

	if ( null !== $items ) {
		wp_mkdir_p( $directory );
		$filesystem->put_contents( $path, (string) wp_json_encode( $items ), 0644 );

		return $items;
	}

	if ( $has_copy ) {
		// Keep using the last good copy, and do not try the download again for an hour.
		$filesystem->touch( $path, time() - DOSB_LIBRARY_CACHE_TTL + HOUR_IN_SECONDS );

		return $copy;
	}

	return null;
}

/**
 * Returns the library items of one type.
 *
 * Each file is read on its own, so a file that fails does not hide the items
 * of the others. When two files hold the same slug, an item with block markup
 * takes the place of one without, so a preview is replaced by the full item
 * where both are available.
 *
 * @param string $type Either `patterns` or `pages`.
 * @return array[]|null Library items, or null if no file could be read.
 */
function dosb_get_library_items( $type ) {
	$items  = array();
	$loaded = false;

	foreach ( dosb_get_library_files( $type ) as $name ) {
		$file_items = dosb_get_library_file_items( $name );

		if ( null === $file_items ) {
			continue;
		}

		$loaded = true;

		foreach ( $file_items as $item ) {
			$slug = $item['slug'];

			if ( ! isset( $items[ $slug ] ) || ( '' === $items[ $slug ]['content'] && '' !== $item['content'] ) ) {
				$items[ $slug ] = $item;
			}
		}
	}

	return $loaded ? array_values( $items ) : null;
}

/**
 * REST callback: returns one type of library item, without its block markup.
 *
 * An empty list is a normal answer: the library has no items of that type yet.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error Response.
 */
function dosb_library_callback( WP_REST_Request $request ) {
	$items = dosb_get_library_items( $request->get_param( 'type' ) );

	if ( null === $items ) {
		return new WP_Error(
			'dosb_library_unavailable',
			__( 'The library could not be loaded. Please try again.', 'designorbital-starter-blocks' ),
			array( 'status' => 502 )
		);
	}

	foreach ( $items as $index => $item ) {
		// Items without block markup are shown as a picture and cannot be inserted.
		$items[ $index ]['preview'] = '' === $item['content'];
		unset( $items[ $index ]['content'] );
	}

	return rest_ensure_response(
		array(
			'items'        => $items,
			'imageSources' => dosb_get_image_sources(),
			'upgradeUrl'   => DOSB_UPGRADE_URL,
		)
	);
}

/**
 * REST callback: returns the block markup of the requested library items.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response Response, as slug => markup.
 */
function dosb_library_content_callback( WP_REST_Request $request ) {
	$slugs   = array_flip( (array) $request->get_param( 'slugs' ) );
	$content = array();

	foreach ( (array) dosb_get_library_items( $request->get_param( 'type' ) ) as $item ) {
		if ( isset( $slugs[ $item['slug'] ] ) && '' !== $item['content'] ) {
			$content[ $item['slug'] ] = $item['content'];
		}
	}

	return rest_ensure_response( (object) $content );
}
