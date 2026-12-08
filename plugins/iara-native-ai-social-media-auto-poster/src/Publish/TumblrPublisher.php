<?php
/**
 * Tumblr Neue Post Format publisher.
 *
 * @package IaraNativeAISocialMediaAutoPoster
 */

namespace IaraNativeAISocialMediaAutoPoster\Publish;

use RuntimeException;
use IaraNativeAISocialMediaAutoPoster\Auth\AccessTokens;
use IaraNativeAISocialMediaAutoPoster\Content\PostContext;
use IaraNativeAISocialMediaAutoPoster\Support\Http;
use IaraNativeAISocialMediaAutoPoster\Support\RemoteException;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class TumblrPublisher extends AbstractPublisher {
	/**
	 * Publish a Neue Post Format post.
	 *
	 * @param PostContext $context Post context.
	 * @param array       $copy    Prepared copy.
	 * @return Result
	 */
	public function publish( PostContext $context, $copy ) {
		$blog  = $this->require_setting( 'tumblr_blog_identifier' );
		$token = AccessTokens::get( 'tumblr' );
		$blocks = array();
		if ( '' !== $context->social_image_url ) {
			$blocks[] = array(
				'type'     => 'image',
				'media'    => array( array( 'url' => $context->social_image_url ) ),
				'alt_text' => '' !== $context->image_alt ? $context->image_alt : $context->title,
			);
		}
		$blocks[] = array( 'type' => 'text', 'text' => (string) $copy['text'] );

		$response = Http::request(
			'POST',
			'https://api.tumblr.com/v2/blog/' . rawurlencode( $blog ) . '/posts',
			array(
				'headers' => array( 'Authorization' => 'Bearer ' . $token, 'Content-Type' => 'application/json' ),
				'inaismap_publication_request' => true,
				'body'    => wp_json_encode( array( 'content' => $blocks, 'state' => 'published' ) ),
			)
		);
		$body      = isset( $response['body']['response'] ) && is_array( $response['body']['response'] ) ? $response['body']['response'] : $response['body'];
		$remote_id = isset( $body['id_string'] ) ? (string) $body['id_string'] : ( isset( $body['id'] ) ? (string) $body['id'] : '' );
		if ( '' === $remote_id ) {
			throw new RemoteException( __( 'Tumblr did not return a post ID.', 'iara-native-ai-social-media-auto-poster' ), 0, false, 0, true ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is data; escape only when rendering in HTML.
		}
		return new Result( $remote_id );
	}
}
