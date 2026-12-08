<?php
/**
 * X API v2 publisher using OAuth 2.0 user context.
 *
 * @package IaraNativeAISocialMediaAutoPoster
 */

namespace IaraNativeAISocialMediaAutoPoster\Publish;

use IaraNativeAISocialMediaAutoPoster\Auth\AccessTokens;
use IaraNativeAISocialMediaAutoPoster\Content\PostContext;
use IaraNativeAISocialMediaAutoPoster\Support\Http;
use IaraNativeAISocialMediaAutoPoster\Support\Media;
use IaraNativeAISocialMediaAutoPoster\Support\RemoteException;
use IaraNativeAISocialMediaAutoPoster\Support\XText;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class XPublisher extends AbstractPublisher {
	/**
	 * Publish the text and optional article illustration to the authorized profile.
	 *
	 * @param PostContext $context Source post.
	 * @param array       $copy    Prepared X copy.
	 * @return Result
	 */
	public function publish( PostContext $context, $copy ) {
		$this->require_setting( 'x_user_id' );
		$token = AccessTokens::get( 'x' );
		$text  = trim( isset( $copy['text'] ) ? (string) $copy['text'] : '' );
		if ( '' === $text || XText::weighted_length( $text ) > XText::STANDARD_LIMIT ) {
			throw new RemoteException( __( 'X copy must fit the weighted 280-character budget, including URL and hashtags.', 'iara-native-ai-social-media-auto-poster' ), 0, false ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception message is data and must be escaped only when rendered.
		}
		$payload = array( 'text' => $text );
		$media_id = $this->upload_image( $context, $token );
		if ( '' !== $media_id ) {
			$payload['media'] = array( 'media_ids' => array( $media_id ) );
			
			$generated_id = ! empty( $context->post_id ) ? absint( get_post_meta( $context->post_id, '_inaismap_ai_image_attachment_id', true ) ) : 0;
			if ( $generated_id && (string) wp_get_attachment_url( $generated_id ) === (string) $context->social_image_url ) {
				$payload['made_with_ai'] = true;
			}
		}
		$response = Http::request(
			'POST',
			'https://api.x.com/2/tweets',
			array(
				'headers' => array( 'Authorization' => 'Bearer ' . $token, 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( $payload ),
				'inaismap_publication_request' => true,
			)
		);
		$id = isset( $response['body']['data']['id'] ) ? (string) $response['body']['data']['id'] : '';
		if ( ! preg_match( '/^[0-9]{1,25}$/', $id ) ) {
			throw new RemoteException( __( 'X did not confirm creation of the post with a valid post ID.', 'iara-native-ai-social-media-auto-poster' ), 0, false, 0, true ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception message is data and must be escaped only when rendered.
		}
		return new Result( $id );
	}

	/**
	 * Optional image upload. Skip missing/inaccessible/unsupported media rather than
	 * blocking a valid editorial text post. Never silently ignore an X API upload
	 * failure: leave the job retryable without accidentally publishing text-only.
	 *
	 * @param PostContext $context Post context containing the image URL.
	 * @param string $token OAuth 2.0 user token with media.write.
	 * @return string Media ID or empty string.
	 */
	private function upload_image( PostContext $context, $token ) {
		$source = Media::read( $context, 5 * MB_IN_BYTES );
		if ( ! is_array( $source ) ) {
			return '';
		}
		$bytes = (string) $source['bytes'];

		$image = function_exists( 'getimagesizefromstring' ) ? @getimagesizefromstring( $bytes ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Malformed remote image must not log binary parser warnings.
		if ( ! is_array( $image ) || ! in_array( isset( $image['mime'] ) ? $image['mime'] : '', array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) {
			return '';
		}
		$response = Http::request(
			'POST',
			'https://api.x.com/2/media/upload',
			array(
				'headers' => array( 'Authorization' => 'Bearer ' . $token, 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( array( 'media' => base64_encode( $bytes ), 'media_category' => 'tweet_image' ) ),
			)
		);
		$media_id = isset( $response['body']['data']['id'] ) ? (string) $response['body']['data']['id'] : '';
		if ( ! preg_match( '/^[0-9]{1,25}$/', $media_id ) ) {
			throw new RemoteException( __( 'X accepted the image upload but returned no usable media ID.', 'iara-native-ai-social-media-auto-poster' ), 0, true ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception message is data and must be escaped only when rendered.
		}
		return $media_id;
	}
}
