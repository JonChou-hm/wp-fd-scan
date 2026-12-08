<?php
/**
 * WordPress media URL integrations for Bonddesign Staging Media Bridge.
 *
 * @package RemoteMediaBridge
 */

namespace RemoteMediaBridge;

defined( 'ABSPATH' ) || exit;

/**
 * Registers media filters and maps their URL data.
 *
 * @package RemoteMediaBridge
 */
final class MediaHooks {

	/**
	 * URL mapper used by each media filter.
	 *
	 * @var UrlMapper
	 */
	private $mapper;

	/**
	 * Create the media hooks adapter.
	 *
	 * @param UrlMapper $mapper URL mapper.
	 */
	public function __construct( UrlMapper $mapper ) {
		$this->mapper = $mapper;
	}

	/**
	 * Register media URL integrations.
	 *
	 * @return void
	 */
	public function register() {
		add_filter( 'wp_get_attachment_url', array( $this, 'map_url' ), 20 );
		add_filter( 'wp_get_attachment_image_src', array( $this, 'map_image_src' ), 20 );
		add_filter( 'wp_calculate_image_srcset', array( $this, 'map_srcset' ), 20 );
		add_filter( 'wp_prepare_attachment_for_js', array( $this, 'map_attachment_js' ), 20 );
		add_filter( 'wp_get_attachment_image_attributes', array( $this, 'map_image_attributes' ), 20 );
		add_filter( 'the_content', array( $this, 'map_content' ), 20 );
		add_filter( 'widget_text_content', array( $this, 'map_content' ), 20 );
		add_filter( 'render_block', array( $this, 'map_content' ), 20 );
		add_filter( 'rest_prepare_attachment', array( $this, 'map_rest_attachment' ), 20 );
		add_filter( 'wp_resource_hints', array( $this, 'add_preconnect_hint' ), 10, 2 );
	}

	/**
	 * Map one attachment URL.
	 *
	 * @param mixed $url URL.
	 * @return mixed
	 */
	public function map_url( $url ) {
		return $this->mapper->map_url( $url );
	}

	/**
	 * Map the image source URL.
	 *
	 * @param mixed $image Attachment image data.
	 * @return mixed
	 */
	public function map_image_src( $image ) {
		if ( is_array( $image ) && isset( $image[0] ) ) {
			$image[0] = $this->mapper->map_url( $image[0] );
		}

		return $image;
	}

	/**
	 * Map each responsive image source URL.
	 *
	 * @param mixed $sources Srcset sources.
	 * @return mixed
	 */
	public function map_srcset( $sources ) {
		if ( ! is_array( $sources ) ) {
			return $sources;
		}

		foreach ( $sources as &$source ) {
			if ( is_array( $source ) && isset( $source['url'] ) ) {
				$source['url'] = $this->mapper->map_url( $source['url'] );
			}
		}
		unset( $source );

		return $sources;
	}

	/**
	 * Map URLs in media editor attachment data.
	 *
	 * @param mixed $response Attachment data for the media modal.
	 * @return mixed
	 */
	public function map_attachment_js( $response ) {
		if ( ! is_array( $response ) ) {
			return $response;
		}

		foreach ( array( 'url', 'link', 'icon' ) as $key ) {
			if ( isset( $response[ $key ] ) ) {
				$response[ $key ] = $this->mapper->map_url( $response[ $key ] );
			}
		}

		if ( isset( $response['sizes'] ) && is_array( $response['sizes'] ) ) {
			foreach ( $response['sizes'] as &$size ) {
				if ( is_array( $size ) && isset( $size['url'] ) ) {
					$size['url'] = $this->mapper->map_url( $size['url'] );
				}
			}
			unset( $size );
		}

		return $response;
	}

	/**
	 * Map image source attributes.
	 *
	 * @param mixed $attributes Image HTML attributes.
	 * @return mixed
	 */
	public function map_image_attributes( $attributes ) {
		if ( ! is_array( $attributes ) ) {
			return $attributes;
		}

		if ( isset( $attributes['src'] ) ) {
			$attributes['src'] = $this->mapper->map_url( $attributes['src'] );
		}

		if ( isset( $attributes['srcset'] ) ) {
			$attributes['srcset'] = $this->mapper->map_srcset_string( $attributes['srcset'] );
		}

		return $attributes;
	}

	/**
	 * Map uploads URLs in rendered content.
	 *
	 * @param mixed $content Rendered content.
	 * @return mixed
	 */
	public function map_content( $content ) {
		return $this->mapper->map_content( $content );
	}

	/**
	 * Map URLs in a REST attachment response.
	 *
	 * @param mixed $response REST response.
	 * @return mixed
	 */
	public function map_rest_attachment( $response ) {
		if ( ! $response instanceof \WP_REST_Response ) {
			return $response;
		}

		$data = $response->get_data();
		$response->set_data( $this->map_recursive_media_data( $data ) );

		return $response;
	}

	/**
	 * Add the configured remote origin as a preconnect hint.
	 *
	 * @param array  $urls         Resource hints.
	 * @param string $relation_type  Relation type.
	 * @return array
	 */
	public function add_preconnect_hint( $urls, $relation_type ) {
		if ( 'preconnect' !== $relation_type || ! is_array( $urls ) ) {
			return $urls;
		}

		$origin = $this->mapper->remote_origin();

		if ( '' !== $origin && ! in_array( $origin, $urls, true ) ) {
			$urls[] = $origin;
		}

		return $urls;
	}

	/**
	 * Rewrite media URLs in a REST attachment response.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	private function map_recursive_media_data( $value ) {
		if ( is_string( $value ) ) {
			return $this->mapper->map_url( $value );
		}

		if ( ! is_array( $value ) ) {
			return $value;
		}

		foreach ( $value as $key => $item ) {
			$value[ $key ] = $this->map_recursive_media_data( $item );
		}

		return $value;
	}
}
