<?php
/** Facebook Page publisher. @package IaraNativeAISocialMediaAutoPoster */
namespace IaraNativeAISocialMediaAutoPoster\Publish;
use IaraNativeAISocialMediaAutoPoster\Auth\ConnectionStore;
use IaraNativeAISocialMediaAutoPoster\Content\PostContext;
use IaraNativeAISocialMediaAutoPoster\Content\ShareUrl;
use IaraNativeAISocialMediaAutoPoster\Support\Http;
use IaraNativeAISocialMediaAutoPoster\Support\RemoteException;
use RuntimeException;
if ( ! defined( 'ABSPATH' ) ) { exit; }
final class FacebookPublisher extends AbstractPublisher {
	public function publish( PostContext $context, $copy ) {
		$version = $this->require_setting( 'meta_graph_version' );
		$page_id = $this->require_setting( 'meta_page_id' );
		$token   = ConnectionStore::resource_token( 'meta', $page_id );
		if ( '' === $token ) { throw new RuntimeException( __( 'The selected Facebook Page is no longer available. Reconnect Meta and select the Page again.', 'iara-native-ai-social-media-auto-poster' ) ); } // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is data; escape only when rendering in HTML.
		$base = sprintf( 'https://graph.facebook.com/%s/%s', rawurlencode( $version ), rawurlencode( $page_id ) );
		$image_url = esc_url_raw( (string) $context->social_image_url );
		if ( '' !== $image_url ) {
			$result = Http::request( 'POST', $base . '/photos', array( 'inaismap_publication_request' => true, 'body' => array( 'url' => $image_url, 'caption' => (string) $copy['text'], 'access_token' => $token ) ) );
		} else {
			$result = Http::request( 'POST', $base . '/feed', array( 'inaismap_publication_request' => true, 'body' => array( 'message' => (string) $copy['text'], 'link' => ShareUrl::for_network( $context, 'facebook' ), 'access_token' => $token ) ) );
		}
		if ( empty( $result['body']['id'] ) && empty( $result['body']['post_id'] ) ) { throw new RemoteException( __( 'Facebook accepted the request without returning a post ID.', 'iara-native-ai-social-media-auto-poster' ), 0, false, 0, true ); } // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is data; escape only when rendering in HTML.
		return new Result( ! empty( $result['body']['post_id'] ) ? $result['body']['post_id'] : $result['body']['id'] );
	}
}
