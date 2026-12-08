<?php
/** Instagram professional account publisher. @package IaraNativeAISocialMediaAutoPoster */
namespace IaraNativeAISocialMediaAutoPoster\Publish;

use RuntimeException;
use IaraNativeAISocialMediaAutoPoster\Auth\ConnectionStore;
use IaraNativeAISocialMediaAutoPoster\Content\PostContext;
use IaraNativeAISocialMediaAutoPoster\Support\Http;
use IaraNativeAISocialMediaAutoPoster\Support\RemoteException;
use IaraNativeAISocialMediaAutoPoster\Support\Settings;

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class InstagramPublisher extends AbstractPublisher {
	/**
	 * Publish one image post.
	 *
	 * Instagram media containers are processed asynchronously. Publishing a newly
	 * created container immediately is the main trigger for intermittent
	 * "Media ID is not available" responses, so wait for FINISHED before calling
	 * media_publish and perform one narrow same-container retry for the known race.
	 *
	 * @param PostContext $context Post context.
	 * @param array       $copy    Prepared copy.
	 * @return Result
	 */
	public function publish( PostContext $context, $copy ) {
		$version = $this->require_setting( 'meta_graph_version' );
		$user_id = $this->require_setting( 'instagram_user_id' );
		$meta    = ConnectionStore::get( 'meta' );
		$page_id = isset( $meta['instagram_parents'][ $user_id ] ) ? (string) $meta['instagram_parents'][ $user_id ] : '';
		$token   = '' !== $page_id ? ConnectionStore::resource_token( 'meta', $page_id ) : '';
		if ( '' === $token ) {
			throw new RuntimeException( __( 'The selected Instagram account is no longer available. Reconnect Meta and select the account again.', 'iara-native-ai-social-media-auto-poster' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is data; escape only when rendering in HTML.
		}

		$image = $context->social_image_url;
		if ( '' === $image ) {
			$settings = Settings::all();
			$image    = isset( $settings['instagram_fallback_image_url'] ) ? esc_url_raw( $settings['instagram_fallback_image_url'] ) : '';
		}
		if ( '' === $image ) {
			throw new RuntimeException( __( 'Instagram requires an AI-generated image, featured image, or fallback image URL.', 'iara-native-ai-social-media-auto-poster' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is data; escape only when rendering in HTML.
		}

		$base      = sprintf( 'https://graph.facebook.com/%s/%s', rawurlencode( $version ), rawurlencode( $user_id ) );
		$container = Http::request(
			'POST',
			$base . '/media',
			array(
				'body' => array(
					'image_url'    => $image,
					'caption'      => (string) $copy['text'],
					'access_token' => $token,
				),
			)
		);
		if ( empty( $container['body']['id'] ) ) {
			throw new RuntimeException( __( 'Instagram did not return a media container ID.', 'iara-native-ai-social-media-auto-poster' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is data; escape only when rendering in HTML.
		}

		$creation_id = (string) $container['body']['id'];
		$this->wait_for_container( $creation_id, $version, $token );

		try {
			$published = $this->publish_container( $base, $creation_id, $token );
		} catch ( RemoteException $error ) {
			
			
			if ( ! $this->is_media_not_ready_error( $error ) ) {
				throw $error;
			}
			usleep( 1500000 );
			$this->wait_for_container( $creation_id, $version, $token, 3 );
			$published = $this->publish_container( $base, $creation_id, $token );
		}

		if ( empty( $published['body']['id'] ) ) {
			throw new RemoteException( __( 'Instagram did not return a published media ID.', 'iara-native-ai-social-media-auto-poster' ), 0, false, 0, true ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is data; escape only when rendering in HTML.
		}
		return new Result( $published['body']['id'] );
	}

	/**
	 * Wait briefly for Meta to finish processing a newly-created container.
	 *
	 * @param string $creation_id Container ID.
	 * @param string $version     Graph API version.
	 * @param string $token       Page access token.
	 * @param int    $checks      Maximum status checks.
	 * @return void
	 */
	private function wait_for_container( $creation_id, $version, $token, $checks = 5 ) {
		$checks = max( 1, min( 6, (int) $checks ) );
		$url    = add_query_arg(
			array(
				'fields'       => 'status_code,status',
				'access_token' => $token,
			),
			sprintf( 'https://graph.facebook.com/%s/%s', rawurlencode( $version ), rawurlencode( $creation_id ) )
		);

		for ( $attempt = 0; $attempt < $checks; ++$attempt ) {
			if ( $attempt > 0 ) {
				usleep( min( 2000000, 500000 * $attempt ) );
			}

			$status_response = Http::request( 'GET', $url );
			$status_code     = isset( $status_response['body']['status_code'] ) ? strtoupper( sanitize_key( (string) $status_response['body']['status_code'] ) ) : '';
			$status_text     = isset( $status_response['body']['status'] ) ? sanitize_text_field( (string) $status_response['body']['status'] ) : '';

			if ( 'FINISHED' === $status_code ) {
				return;
			}
			if ( 'ERROR' === $status_code || 'EXPIRED' === $status_code ) {
				$message = '' !== $status_text
					? sprintf(
						/* translators: %s: status message returned by Instagram while processing media. */
						__( 'Instagram media processing failed: %s', 'iara-native-ai-social-media-auto-poster' ),
						$status_text
					)
					: __( 'Instagram could not finish processing the media container.', 'iara-native-ai-social-media-auto-poster' );
				throw new RemoteException( $message, 0, false ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is data; escape only when rendering in HTML.
			}
			if ( '' === $status_code ) {
				
				return;
			}
		}

		throw new RemoteException( __( 'Instagram is still processing the media. The publishing queue will retry automatically.', 'iara-native-ai-social-media-auto-poster' ), 0, true ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is data; escape only when rendering in HTML.
	}

	/**
	 * Publish a ready Instagram media container.
	 *
	 * @param string $base        IG user Graph base URL.
	 * @param string $creation_id Container ID.
	 * @param string $token       Page access token.
	 * @return array
	 */
	private function publish_container( $base, $creation_id, $token ) {
		return Http::request(
			'POST',
			$base . '/media_publish',
			array(
				'inaismap_publication_request' => true,
				'body' => array(
					'creation_id' => $creation_id,
					'access_token' => $token,
				),
			)
		);
	}

	/**
	 * Match only Meta's temporary media-readiness race.
	 *
	 * @param RemoteException $error Remote error.
	 * @return bool
	 */
	private function is_media_not_ready_error( RemoteException $error ) {
		$message = strtolower( $error->getMessage() );
		return false !== strpos( $message, 'media id is not available' )
			|| false !== strpos( $message, 'media is not ready' )
			|| false !== strpos( $message, 'not ready for publishing' );
	}
}
