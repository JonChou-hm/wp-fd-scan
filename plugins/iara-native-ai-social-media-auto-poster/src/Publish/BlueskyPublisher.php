<?php
/**
 * Bluesky AT Protocol publisher.
 *
 * @package IaraNativeAISocialMediaAutoPoster
 */

namespace IaraNativeAISocialMediaAutoPoster\Publish;

use RuntimeException;
use IaraNativeAISocialMediaAutoPoster\Content\PostContext;
use IaraNativeAISocialMediaAutoPoster\Support\Http;
use IaraNativeAISocialMediaAutoPoster\Support\Media;
use IaraNativeAISocialMediaAutoPoster\Support\RemoteException;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BlueskyPublisher extends AbstractPublisher {
	/**
	 * Publish through com.atproto.repo.createRecord.
	 *
	 * @param PostContext $context Post context.
	 * @param array       $copy    Prepared copy.
	 * @return Result
	 */
	public function publish( PostContext $context, $copy ) {
		$handle  = $this->require_setting( 'bluesky_handle' );
		$password= $this->require_secret( 'bluesky_app_password' );
		$service = untrailingslashit( $this->require_setting( 'bluesky_service_url' ) );
		$session = Http::request(
			'POST',
			$service . '/xrpc/com.atproto.server.createSession',
			array(
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( array( 'identifier' => $handle, 'password' => $password ) ),
			)
		);
		$jwt = isset( $session['body']['accessJwt'] ) ? (string) $session['body']['accessJwt'] : '';
		$did = isset( $session['body']['did'] ) ? (string) $session['body']['did'] : '';
		if ( '' === $jwt || '' === $did ) {
			throw new RuntimeException( __( 'Bluesky authentication did not return a session.', 'iara-native-ai-social-media-auto-poster' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is data; escape only when rendering in HTML.
		}

		$text   = (string) $copy['text'];
		$record = array(
			'$type'     => 'app.bsky.feed.post',
			'text'      => $text,
			'createdAt' => gmdate( 'Y-m-d\TH:i:s.000\Z' ),
		);
		$facets = $this->facets( $text );
		if ( ! empty( $facets ) ) {
			$record['facets'] = $facets;
		}
		$blob = $this->upload_image( $context, $service, $jwt );
		if ( is_array( $blob ) ) {
			$record['embed'] = array(
				'$type'  => 'app.bsky.embed.images',
				'images' => array(
					array(
						'alt'   => '' !== $context->image_alt ? $context->image_alt : $context->title,
						'image' => $blob,
					),
				),
			);
		}

		$response = Http::request(
			'POST',
			$service . '/xrpc/com.atproto.repo.createRecord',
			array(
				'headers' => array( 'Authorization' => 'Bearer ' . $jwt, 'Content-Type' => 'application/json' ),
				'inaismap_publication_request' => true,
				'body'    => wp_json_encode( array( 'repo' => $did, 'collection' => 'app.bsky.feed.post', 'record' => $record ) ),
			)
		);
		if ( empty( $response['body']['uri'] ) ) {
			throw new RemoteException( __( 'Bluesky did not return a record URI.', 'iara-native-ai-social-media-auto-poster' ), 0, false, 0, true ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is data; escape only when rendering in HTML.
		}
		return new Result( (string) $response['body']['uri'] );
	}

	/**
	 * Upload a small image blob when available.
	 *
	 * @param PostContext $context Post context containing the image URL.
	 * @param string $service PDS service.
	 * @param string $jwt Access JWT.
	 * @return array|null
	 */
	private function upload_image( PostContext $context, $service, $jwt ) {
		$source = Media::read( $context, MB_IN_BYTES );
		if ( ! is_array( $source ) ) {
			return null;
		}
		$bytes = (string) $source['bytes'];
		$mime  = (string) $source['mime'];
		if ( '' === $bytes || strlen( $bytes ) > MB_IN_BYTES || 0 !== strpos( $mime, 'image/' ) ) {
			return null;
		}

		$uploaded = Http::request(
			'POST',
			$service . '/xrpc/com.atproto.repo.uploadBlob',
			array(
				'headers' => array( 'Authorization' => 'Bearer ' . $jwt, 'Content-Type' => $mime ),
				'body'    => $bytes,
			)
		);
		return isset( $uploaded['body']['blob'] ) && is_array( $uploaded['body']['blob'] ) ? $uploaded['body']['blob'] : null;
	}

	/**
	 * Build rich-text facets using UTF-8 byte offsets, as required by AT Protocol.
	 *
	 * @param string $text Post text.
	 * @return array
	 */
	private function facets( $text ) {
		$matches = array();
		preg_match_all( '~https?://[^\s]+|(?<![\pL\pN])#[\pL\pN_]+~u', $text, $matches, PREG_OFFSET_CAPTURE );
		$facets = array();
		foreach ( isset( $matches[0] ) ? $matches[0] : array() as $match ) {
			$value = (string) $match[0];
			$start = (int) $match[1];
			$end   = $start + strlen( $value );
			$feature = 0 === strpos( $value, '#' )
				? array( '$type' => 'app.bsky.richtext.facet#tag', 'tag' => ltrim( $value, '#' ) )
				: array( '$type' => 'app.bsky.richtext.facet#link', 'uri' => $value );
			$facets[] = array(
				'index'    => array( 'byteStart' => $start, 'byteEnd' => $end ),
				'features' => array( $feature ),
			);
		}
		return $facets;
	}
}
