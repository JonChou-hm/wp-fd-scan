<?php
/**
 * Pinterest publisher.
 *
 * @package IaraNativeAISocialMediaAutoPoster
 */

namespace IaraNativeAISocialMediaAutoPoster\Publish;

use RuntimeException;
use IaraNativeAISocialMediaAutoPoster\Auth\AccessTokens;
use IaraNativeAISocialMediaAutoPoster\Content\PostContext;
use IaraNativeAISocialMediaAutoPoster\Content\ShareUrl;
use IaraNativeAISocialMediaAutoPoster\Support\Http;
use IaraNativeAISocialMediaAutoPoster\Support\RemoteException;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PinterestPublisher extends AbstractPublisher {
	/**
	 * Create an image Pin pointing to the source post.
	 *
	 * @param PostContext $context Post context.
	 * @param array       $copy    Prepared copy.
	 * @return Result
	 */
	public function publish( PostContext $context, $copy ) {
		$board_id = $this->require_setting( 'pinterest_board_id' );
		$token    = AccessTokens::get( 'pinterest' );
		$image    = esc_url_raw( $context->social_image_url );
		if ( '' === $image ) {
			throw new RuntimeException( __( 'Pinterest requires an AI-generated or featured image.', 'iara-native-ai-social-media-auto-poster' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is data; escape only when rendering in HTML.
		}

		$response = Http::request(
			'POST',
			'https://api.pinterest.com/v5/pins',
			array(
				'headers' => array(
					'Authorization' => 'Bearer ' . $token,
					'Content-Type'  => 'application/json',
				),
				'inaismap_publication_request' => true,
				'body'    => wp_json_encode(
					array(
						'board_id'    => $board_id,
						'title'       => (string) $copy['title'],
						'description' => (string) $copy['text'],
						'link'        => ShareUrl::for_network( $context, 'pinterest' ),
						'alt_text'    => '' !== $context->image_alt ? $context->image_alt : $context->title,
						'media_source'=> array(
							'source_type' => 'image_url',
							'url'         => $image,
						),
					)
				),
			)
		);

		if ( empty( $response['body']['id'] ) ) {
			throw new RemoteException( __( 'Pinterest did not return a Pin ID.', 'iara-native-ai-social-media-auto-poster' ), 0, false, 0, true ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is data; escape only when rendering in HTML.
		}
		return new Result( (string) $response['body']['id'] );
	}
}
