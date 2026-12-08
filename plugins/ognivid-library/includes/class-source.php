<?php
/**
 * Remote template source (assets.ognivid.com) for Elementor.
 *
 * @package OgnividLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Elementor\TemplateLibrary\Source_Base;

/**
 * Loads the template list and template content from the OGNIVID server.
 */
class Ognivid_Lib_Source extends Source_Base {

	const CACHE_KEY = 'ognivid_lib_library_cache_v2';

	/**
	 * Source ID.
	 *
	 * @return string
	 */
	public function get_id() {
		return 'ognivid-library';
	}

	/**
	 * Source title.
	 *
	 * @return string
	 */
	public function get_title() {
		return 'OGNIVID Library';
	}

	/**
	 * Nothing to register.
	 */
	public function register_data() {}

	/**
	 * Read-only source.
	 *
	 * @param array $template_data Unused.
	 * @return \WP_Error
	 */
	public function save_item( $template_data ) {
		return new \WP_Error( 'invalid_request', __( 'OGNIVID Library is read-only.', 'ognivid-library' ) );
	}

	/**
	 * Read-only source.
	 *
	 * @param array $new_data Unused.
	 * @return \WP_Error
	 */
	public function update_item( $new_data ) {
		return new \WP_Error( 'invalid_request', __( 'OGNIVID Library is read-only.', 'ognivid-library' ) );
	}

	/**
	 * Read-only source.
	 *
	 * @param int $template_id Unused.
	 * @return \WP_Error
	 */
	public function delete_template( $template_id ) {
		return new \WP_Error( 'invalid_request', __( 'OGNIVID Library is read-only.', 'ognivid-library' ) );
	}

	/**
	 * Read-only source.
	 *
	 * @param int $template_id Unused.
	 * @return \WP_Error
	 */
	public function export_template( $template_id ) {
		return new \WP_Error( 'invalid_request', __( 'OGNIVID Library is read-only.', 'ognivid-library' ) );
	}

	/* ------------------------------------------------------------------ */

	/**
	 * REST endpoint URL on the OGNIVID server.
	 *
	 * @param string $path Endpoint path.
	 * @return string
	 */
	private static function endpoint( $path ) {
		return trailingslashit( OGNIVID_LIB_STORE_URL ) . 'wp-json/ognivid-library/v1/' . ltrim( $path, '/' );
	}

	/**
	 * Public template list and categories, cached for 12 hours.
	 *
	 * @param bool $force Skip the cache.
	 * @return array{categories:array,templates:array}
	 */
	public static function get_library_data( $force = false ) {
		$data = get_transient( self::CACHE_KEY );
		if ( ! $force && is_array( $data ) ) {
			return $data;
		}

		$response = wp_remote_get( self::endpoint( 'info' ), array( 'timeout' => $force ? 25 : 10 ) );
		$body     = is_wp_error( $response ) ? null : json_decode( wp_remote_retrieve_body( $response ), true );

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) || ! is_array( $body ) ) {
			// Cache the empty result briefly so the editor does not stay slow while the server is down.
			$empty = array(
				'categories' => array(),
				'templates'  => array(),
				'error'      => true,
			);
			set_transient( self::CACHE_KEY, $empty, 5 * MINUTE_IN_SECONDS );
			return $empty;
		}

		$data = array(
			'categories' => array(),
			'templates'  => array(),
		);
		foreach ( (array) ( $body['categories'] ?? array() ) as $slug => $name ) {
			$data['categories'][ sanitize_key( $slug ) ] = sanitize_text_field( $name );
		}
		foreach ( (array) ( $body['templates'] ?? array() ) as $t ) {
			if ( empty( $t['id'] ) ) {
				continue;
			}
			$data['templates'][] = array(
				'template_id' => (int) $t['id'],
				'title'       => sanitize_text_field( $t['title'] ?? '' ),
				'type'        => sanitize_key( $t['type'] ?? '' ),
				'tags'        => array_map( 'sanitize_key', (array) ( $t['tags'] ?? array() ) ),
				'thumbnail'   => esc_url_raw( $t['thumbnail'] ?? '' ),
				'url'         => esc_url_raw( $t['url'] ?? '' ),
				'date'        => (int) ( $t['created_at'] ?? 0 ),
				'free'        => ! empty( $t['free'] ),
			);
		}
		set_transient( self::CACHE_KEY, $data, 12 * HOUR_IN_SECONDS );
		return $data;
	}

	/**
	 * All templates.
	 *
	 * @param array $args Unused.
	 * @return array
	 */
	public function get_items( $args = array() ) {
		return self::get_library_data()['templates'];
	}

	/**
	 * One template from the list.
	 *
	 * @param int $template_id Template ID.
	 * @return array|false
	 */
	public function get_item( $template_id ) {
		foreach ( $this->get_items() as $item ) {
			if ( (int) $item['template_id'] === (int) $template_id ) {
				return $item;
			}
		}
		return false;
	}

	/**
	 * Fetch a template's content and prepare it for the editor.
	 * Free templates need no license; Pro templates send the license key.
	 *
	 * @param array  $args    Request data.
	 * @param string $context Unused.
	 * @return array
	 * @throws \Exception When the template cannot be fetched.
	 */
	public function get_data( array $args, $context = 'display' ) {
		$template_id = absint( $args['template_id'] );
		$item        = $this->get_item( $template_id );
		$license     = Ognivid_Lib_License::get_key();

		if ( $item && empty( $item['free'] ) && '' === $license ) {
			throw new \Exception( esc_html__( 'This is a Pro template. Activate a license key to insert it.', 'ognivid-library' ) );
		}

		$body = array();
		if ( '' !== $license ) {
			$body = array(
				'license' => $license,
				'url'     => home_url(),
			);
		}

		$response = wp_remote_post(
			self::endpoint( 'template/' . $template_id ),
			array(
				'timeout' => 40,
				'body'    => $body,
			)
		);
		if ( is_wp_error( $response ) ) {
			throw new \Exception( esc_html__( 'Could not connect to the OGNIVID server.', 'ognivid-library' ) );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 200 !== $code ) {
			if ( 403 === $code && is_array( $data ) && ! empty( $data['data']['license'] ) ) {
				$status = sanitize_key( (string) $data['data']['license'] );
				if ( '' !== $license ) {
					Ognivid_Lib_License::apply_server_status( $status );
				}
				throw new \Exception( esc_html( Ognivid_Lib_License::status_message( $status ) ) );
			}
			if ( 429 === $code ) {
				throw new \Exception( esc_html__( 'Too many requests. Please try again in a minute.', 'ognivid-library' ) );
			}
			if ( 404 === $code ) {
				throw new \Exception( esc_html__( 'Template not found. Reload the library and try again.', 'ognivid-library' ) );
			}
			/* translators: %d: HTTP status code */
			throw new \Exception( esc_html( sprintf( __( 'The OGNIVID server returned an error (HTTP %d).', 'ognivid-library' ), $code ) ) );
		}
		if ( empty( $data['content'] ) || ! is_array( $data['content'] ) ) {
			throw new \Exception( esc_html__( 'This template has no content.', 'ognivid-library' ) );
		}

		$content = $this->replace_elements_ids( $data['content'] );
		$content = $this->process_export_import_content( $content, 'on_import' );

		$document = \Elementor\Plugin::instance()->documents->get( absint( $args['editor_post_id'] ) );
		if ( $document ) {
			$content = $document->get_elements_raw_data( $content, true );
		}

		return array(
			'content'       => $content,
			'page_settings' => array(),
		);
	}
}
