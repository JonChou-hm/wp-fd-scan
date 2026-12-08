<?php
/**
 * Payload validation and normalisation.
 *
 * @package WPNewsSync\Receiver
 */

namespace WPNewsSync\Receiver;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Turns the decoded JSON body into a normalised structure, or a WP_Error with a predictable error code.
 *
 * Hard failures (HTTP 400) are limited to the identity and the core content of the post. Optional blocks
 * (category, featured image, SEO) that are malformed are dropped with a warning instead, because a bad
 * image must not stop an article (SPEC §43). Unknown fields are ignored (SPEC §119).
 */
final class Payload {

	/**
	 * Operations understood by protocol 1.x.
	 */
	public const OPERATIONS = array( 'publish', 'update', 'delete' );

	/**
	 * Validates and normalises a decoded payload.
	 *
	 * @param mixed  $data              Decoded JSON.
	 * @param string $header_request_id Request ID from the signed header; must match the payload.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function validate( $data, string $header_request_id ) {
		if ( ! is_array( $data ) ) {
			return self::invalid( 'INVALID_PAYLOAD', __( 'The request body must be a JSON object.', 'kloos-newsroom-sync-receiver' ) );
		}

		$protocol = $data['protocol_version'] ?? null;

		if ( ! is_string( $protocol ) || 1 !== preg_match( '/^\d+\.\d+$/', $protocol ) ) {
			return self::invalid( 'INVALID_PAYLOAD', __( 'Missing or malformed protocol_version.', 'kloos-newsroom-sync-receiver' ) );
		}

		if ( (int) strtok( $protocol, '.' ) !== (int) strtok( KNSRCV_PROTOCOL_VERSION, '.' ) ) {
			return self::invalid( 'INCOMPATIBLE_PROTOCOL', __( 'Unsupported protocol version.', 'kloos-newsroom-sync-receiver' ) );
		}

		$request_id = $data['request_id'] ?? null;

		if ( ! is_string( $request_id ) || ! hash_equals( strtolower( $header_request_id ), strtolower( $request_id ) ) ) {
			return self::invalid( 'INVALID_PAYLOAD', __( 'request_id does not match the signed X-WNS-Request-ID header.', 'kloos-newsroom-sync-receiver' ) );
		}

		$operation = $data['operation'] ?? null;

		if ( ! is_string( $operation ) || ! in_array( $operation, self::OPERATIONS, true ) ) {
			return self::invalid( 'INVALID_PAYLOAD', __( 'Unknown operation.', 'kloos-newsroom-sync-receiver' ) );
		}

		$source = self::source( $data['source'] ?? null );

		if ( is_wp_error( $source ) ) {
			return $source;
		}

		$post = self::post( $data['post'] ?? null, $operation );

		if ( is_wp_error( $post ) ) {
			return $post;
		}

		$warnings = array();

		return array(
			'protocol_version' => $protocol,
			'request_id'       => $request_id,
			'operation'        => $operation,
			'source'           => $source,
			'post'             => $post,
			'category'         => self::category( $data['category'] ?? null, $warnings ),
			'featured_image'   => self::featured_image( $data['featured_image'] ?? null, $warnings ),
			'seo'              => self::seo( $data['seo'] ?? null ),
			'warnings'         => $warnings,
		);
	}

	/**
	 * Builds a 400 error.
	 *
	 * @param string $code    Error code.
	 * @param string $message Message.
	 * @return WP_Error
	 */
	private static function invalid( string $code, string $message ): WP_Error {
		return new WP_Error( $code, $message, array( 'status' => 400 ) );
	}

	/**
	 * Validates the "source" block.
	 *
	 * @param mixed $source Raw block.
	 * @return array{site_id: string, site_url: string}|WP_Error
	 */
	private static function source( $source ) {
		if ( ! is_array( $source ) || ! isset( $source['site_id'] ) || ! is_string( $source['site_id'] ) || 1 !== preg_match( '/^[A-Za-z0-9._-]{1,64}$/', $source['site_id'] ) ) {
			return self::invalid( 'INVALID_PAYLOAD', __( 'Missing or invalid source.site_id.', 'kloos-newsroom-sync-receiver' ) );
		}

		$url = isset( $source['site_url'] ) && is_string( $source['site_url'] ) ? esc_url_raw( $source['site_url'], array( 'https', 'http' ) ) : '';

		return array(
			'site_id'  => $source['site_id'],
			'site_url' => $url,
		);
	}

	/**
	 * Validates the "post" block.
	 *
	 * @param mixed  $post      Raw block.
	 * @param string $operation Operation.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function post( $post, string $operation ) {
		if ( ! is_array( $post ) ) {
			return self::invalid( 'INVALID_PAYLOAD', __( 'Missing post object.', 'kloos-newsroom-sync-receiver' ) );
		}

		$id = $post['central_post_id'] ?? null;

		if ( is_string( $id ) && ctype_digit( $id ) ) {
			$id = (int) $id;
		}

		if ( ! is_int( $id ) || $id <= 0 ) {
			return self::invalid( 'MISSING_POST_ID', __( 'post.central_post_id is required and must be a positive integer.', 'kloos-newsroom-sync-receiver' ) );
		}

		$out = array(
			'central_post_id' => $id,
		);

		if ( 'delete' === $operation ) {
			return $out;
		}

		$type = $post['post_type'] ?? 'post';

		if ( 'post' !== $type ) {
			return self::invalid( 'INVALID_PAYLOAD', __( 'Only post_type "post" is supported by protocol 1.0.', 'kloos-newsroom-sync-receiver' ) );
		}

		$title = $post['title'] ?? null;

		if ( ! is_string( $title ) || '' === trim( $title ) || strlen( $title ) > 1000 ) {
			return self::invalid( 'INVALID_PAYLOAD', __( 'post.title is required (1-1000 characters).', 'kloos-newsroom-sync-receiver' ) );
		}

		if ( ! isset( $post['content'] ) || ! is_string( $post['content'] ) ) {
			return self::invalid( 'INVALID_PAYLOAD', __( 'post.content is required and must be a string.', 'kloos-newsroom-sync-receiver' ) );
		}

		$out['post_type'] = 'post';
		$out['title']     = $title;
		$out['content']   = $post['content'];

		// Optional fields: a missing key means "not controlled by this request", an empty string means "empty".
		if ( array_key_exists( 'excerpt', $post ) ) {
			if ( ! is_string( $post['excerpt'] ) ) {
				return self::invalid( 'INVALID_PAYLOAD', __( 'post.excerpt must be a string.', 'kloos-newsroom-sync-receiver' ) );
			}
			$out['excerpt'] = $post['excerpt'];
		}

		if ( isset( $post['slug'] ) && is_string( $post['slug'] ) && '' !== $post['slug'] ) {
			$out['slug'] = sanitize_title( $post['slug'] );
		}

		if ( isset( $post['date'] ) && is_string( $post['date'] ) && '' !== $post['date'] ) {
			$date = Utils::parse_date( $post['date'] );
			if ( null === $date ) {
				return self::invalid( 'INVALID_PAYLOAD', __( 'post.date is not a valid ISO 8601 date.', 'kloos-newsroom-sync-receiver' ) );
			}
			$out['date'] = $date;
		}

		if ( isset( $post['url'] ) && is_string( $post['url'] ) ) {
			$url = esc_url_raw( $post['url'], array( 'https', 'http' ) );
			if ( '' !== $url ) {
				$out['source_url'] = $url;
			}
		}

		if ( isset( $post['author_name'] ) && is_string( $post['author_name'] ) ) {
			$out['author_name'] = sanitize_text_field( $post['author_name'] );
		}

		return $out;
	}

	/**
	 * Normalises the optional category block.
	 *
	 * @param mixed    $category Raw block.
	 * @param string[] $warnings Warnings, appended to.
	 * @return array{id: int, name: string, slug: string, target: array{name: string, slug: string}|null}|null
	 */
	private static function category( $category, array &$warnings ): ?array {
		if ( null === $category ) {
			return null;
		}

		$name = is_array( $category ) && isset( $category['name'] ) && is_string( $category['name'] ) ? sanitize_text_field( $category['name'] ) : '';
		$slug = is_array( $category ) && isset( $category['slug'] ) && is_string( $category['slug'] ) ? sanitize_title( $category['slug'] ) : '';

		if ( '' === $name && '' === $slug ) {
			$warnings[] = __( 'Category block was malformed and ignored.', 'kloos-newsroom-sync-receiver' );
			return null;
		}

		return array(
			'id'     => isset( $category['id'] ) ? absint( $category['id'] ) : 0,
			'name'   => $name,
			'slug'   => $slug,
			'target' => self::category_target( $category['target'] ?? null ),
		);
	}

	/**
	 * Normalises the optional per-site mapping the Publisher attaches to the category.
	 *
	 * @param mixed $target Raw "target" block.
	 * @return array{name: string, slug: string}|null
	 */
	private static function category_target( $target ): ?array {
		if ( ! is_array( $target ) ) {
			return null;
		}

		$name = isset( $target['name'] ) && is_string( $target['name'] ) ? sanitize_text_field( $target['name'] ) : '';
		$slug = isset( $target['slug'] ) && is_string( $target['slug'] ) ? sanitize_title( $target['slug'] ) : sanitize_title( $name );

		return '' === $name && '' === $slug ? null : array(
			'name' => $name,
			'slug' => '' !== $slug ? $slug : sanitize_title( $name ),
		);
	}

	/**
	 * Normalises the optional featured image block.
	 *
	 * @param mixed    $image    Raw block.
	 * @param string[] $warnings Warnings, appended to.
	 * @return array<string, mixed>|null
	 */
	private static function featured_image( $image, array &$warnings ): ?array {
		if ( null === $image ) {
			return null;
		}

		$url = is_array( $image ) && isset( $image['url'] ) && is_string( $image['url'] ) ? esc_url_raw( $image['url'], array( 'https', 'http' ) ) : '';

		if ( '' === $url ) {
			$warnings[] = __( 'Featured image block was malformed and ignored.', 'kloos-newsroom-sync-receiver' );
			return null;
		}

		$text = static function ( string $key ) use ( $image ): string {
			return isset( $image[ $key ] ) && is_string( $image[ $key ] ) ? sanitize_text_field( $image[ $key ] ) : '';
		};

		return array(
			'id'          => isset( $image['id'] ) ? absint( $image['id'] ) : 0,
			'url'         => $url,
			'filename'    => isset( $image['filename'] ) && is_string( $image['filename'] ) ? sanitize_file_name( $image['filename'] ) : '',
			'alt'         => $text( 'alt' ),
			'caption'     => $text( 'caption' ),
			'description' => isset( $image['description'] ) && is_string( $image['description'] ) ? wp_kses_post( $image['description'] ) : '',
		);
	}

	/**
	 * Normalises the optional SEO block. A missing key stays null ("not sent").
	 *
	 * @param mixed $seo Raw block.
	 * @return array{focus_keyword: ?string, meta_description: ?string}
	 */
	private static function seo( $seo ): array {
		$read = static function ( string $key ) use ( $seo ): ?string {
			if ( ! is_array( $seo ) || ! array_key_exists( $key, $seo ) || ! is_string( $seo[ $key ] ) ) {
				return null;
			}
			return sanitize_text_field( $seo[ $key ] );
		};

		return array(
			'focus_keyword'    => $read( 'focus_keyword' ),
			'meta_description' => $read( 'meta_description' ),
		);
	}
}
