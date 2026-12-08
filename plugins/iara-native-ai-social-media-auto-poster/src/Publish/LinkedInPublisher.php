<?php
/** LinkedIn Posts API publisher. @package IaraNativeAISocialMediaAutoPoster */
namespace IaraNativeAISocialMediaAutoPoster\Publish;
use IaraNativeAISocialMediaAutoPoster\Auth\AccessTokens;
use IaraNativeAISocialMediaAutoPoster\Content\PostContext;
use IaraNativeAISocialMediaAutoPoster\Content\ShareUrl;
use IaraNativeAISocialMediaAutoPoster\Support\Http;
use IaraNativeAISocialMediaAutoPoster\Support\Media;
use IaraNativeAISocialMediaAutoPoster\Support\RemoteException;
use RuntimeException;
if ( ! defined( 'ABSPATH' ) ) { exit; }
final class LinkedInPublisher extends AbstractPublisher {
	public function publish( PostContext $context, $copy ) {
		$author  = $this->require_setting( 'linkedin_author_urn' );
		$version = $this->require_setting( 'linkedin_version' );
		$token   = AccessTokens::get( 'linkedin' );
		$headers = array( 'Authorization' => 'Bearer ' . $token, 'Linkedin-Version' => $version, 'X-Restli-Protocol-Version' => '2.0.0', 'Content-Type' => 'application/json' );
		$article = array( 'source' => ShareUrl::for_network( $context, 'linkedin' ), 'title' => (string) $copy['title'], 'description' => (string) $copy['description'] );
		if ( '' !== $context->social_image_url ) {
			$thumbnail = $this->upload_image( $context, $author, $headers, $token );
			if ( '' !== $thumbnail ) { $article['thumbnail'] = $thumbnail; }
		}
		$body = array(
			'author' => $author,
			'commentary' => (string) $copy['text'],
			'visibility' => 'PUBLIC',
			'distribution' => array( 'feedDistribution' => 'MAIN_FEED', 'targetEntities' => array(), 'thirdPartyDistributionChannels' => array() ),
			'content' => array( 'article' => $article ),
			'lifecycleState' => 'PUBLISHED',
			'isReshareDisabledByAuthor' => false,
		);
		$result = Http::request( 'POST', 'https://api.linkedin.com/rest/posts', array( 'inaismap_publication_request' => true, 'headers' => $headers, 'body' => wp_json_encode( $body ) ) );
		$remote_id = $this->header_value( $result['headers'], 'x-restli-id' );
		if ( '' === $remote_id && isset( $result['body']['id'] ) ) { $remote_id = (string) $result['body']['id']; }
		if ( '' === $remote_id ) { throw new RemoteException( __( 'LinkedIn created the request without returning the post identifier.', 'iara-native-ai-social-media-auto-poster' ), 0, false, 0, true ); } // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is data; escape only when rendering in HTML.
		return new Result( $remote_id );
	}
	private function upload_image( PostContext $context, $owner, $headers, $token ) {
		$source = Media::read( $context, 20 * MB_IN_BYTES );
		if ( ! is_array( $source ) ) { return ''; }
		$bytes = (string) $source['bytes'];
		if ( '' === $bytes ) { return ''; }

		$init = Http::request( 'POST', 'https://api.linkedin.com/rest/images?action=initializeUpload', array( 'headers' => $headers, 'body' => wp_json_encode( array( 'initializeUploadRequest' => array( 'owner' => $owner ) ) ) ) );
		if ( empty( $init['body']['value']['uploadUrl'] ) || empty( $init['body']['value']['image'] ) ) { return ''; }
		$mime = (string) $source['mime'];
		Http::request( 'PUT', $init['body']['value']['uploadUrl'], array( 'headers' => array( 'Authorization' => 'Bearer ' . $token, 'Content-Type' => $mime ? sanitize_mime_type( $mime ) : 'application/octet-stream' ), 'body' => $bytes ) );
		return sanitize_text_field( (string) $init['body']['value']['image'] );
	}
	private function header_value( $headers, $name ) {
		if ( is_array( $headers ) ) { foreach ( $headers as $key => $value ) { if ( 0 === strcasecmp( (string) $key, $name ) ) { return is_scalar( $value ) ? (string) $value : ''; } } }
		if ( is_object( $headers ) && method_exists( $headers, 'offsetGet' ) ) { $value = $headers->offsetGet( $name ); return is_scalar( $value ) ? (string) $value : ''; }
		return '';
	}
}
