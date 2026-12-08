<?php
/** Threads publisher. @package IaraNativeAISocialMediaAutoPoster */
namespace IaraNativeAISocialMediaAutoPoster\Publish;

use RuntimeException;
use IaraNativeAISocialMediaAutoPoster\Auth\AccessTokens;
use IaraNativeAISocialMediaAutoPoster\Content\PostContext;
use IaraNativeAISocialMediaAutoPoster\Content\ShareUrl;
use IaraNativeAISocialMediaAutoPoster\Support\Http;
use IaraNativeAISocialMediaAutoPoster\Support\RemoteException;

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class ThreadsPublisher extends AbstractPublisher {
	/**
	 * Publish a Threads post.
	 *
	 * Threads creation endpoints return a container before attached media is
	 * necessarily ready. Poll the container status before threads_publish to avoid
	 * intermittent readiness failures, especially on image posts.
	 *
	 * @param PostContext $context Post context.
	 * @param array       $copy    Prepared copy.
	 * @return Result
	 */
	public function publish( PostContext $context, $copy ) {
		$user_id = $this->require_setting( 'threads_user_id' );
		$token   = AccessTokens::get( 'threads' );
		$base    = sprintf( 'https://graph.threads.net/v1.0/%s', rawurlencode( $user_id ) );
		$has_image = '' !== $context->social_image_url;
		$body = array(
			'media_type'   => $has_image ? 'IMAGE' : 'TEXT',
			'text'         => (string) $copy['text'],
			'access_token' => $token,
		);
		if ( $has_image ) {
			$body['image_url'] = $context->social_image_url;
		} else {
			$body['link_attachment'] = ShareUrl::for_network( $context, 'threads' );
		}

		$created = Http::request( 'POST', $base . '/threads', array( 'body' => $body ) );
		if ( empty( $created['body']['id'] ) ) {
			throw new RuntimeException( __( 'Threads did not return a creation ID.', 'iara-native-ai-social-media-auto-poster' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is data; escape only when rendering in HTML.
		}

		$creation_id = (string) $created['body']['id'];
		$this->wait_for_container( $creation_id, $token );

		try {
			$published = $this->publish_container( $base, $creation_id, $token );
		} catch ( RemoteException $error ) {
			if ( ! $this->is_media_readiness_error( $error ) ) {
				throw $error;
			}
			usleep( 1500000 );
			$this->wait_for_container( $creation_id, $token, 3 );
			try {
				$published = $this->publish_container( $base, $creation_id, $token );
			} catch ( RemoteException $retry_error ) {
				if ( $this->is_media_readiness_error( $retry_error ) ) {
					throw new RemoteException( $retry_error->getMessage(), $retry_error->getCode(), true, $retry_error->retry_after() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is data; escape only when rendering in HTML.
				}
				throw $retry_error;
			}
		}

		if ( empty( $published['body']['id'] ) ) {
			throw new RemoteException( __( 'Threads did not return a published post ID.', 'iara-native-ai-social-media-auto-poster' ), 0, false, 0, true ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is data; escape only when rendering in HTML.
		}
		return new Result( $published['body']['id'] );
	}

	/**
	 * Wait briefly until a Threads container is ready for publishing.
	 *
	 * @param string $creation_id Container ID.
	 * @param string $token       Access token.
	 * @param int    $checks      Maximum status checks.
	 * @return void
	 */
	private function wait_for_container( $creation_id, $token, $checks = 5 ) {
		$checks = max( 1, min( 6, (int) $checks ) );
		$url    = add_query_arg(
			array(
				'fields'       => 'id,status,error_message',
				'access_token' => $token,
			),
			'https://graph.threads.net/v1.0/' . rawurlencode( $creation_id )
		);

		for ( $attempt = 0; $attempt < $checks; ++$attempt ) {
			if ( $attempt > 0 ) {
				usleep( min( 2000000, 500000 * $attempt ) );
			}

			$status_response = Http::request( 'GET', $url );
			$status          = isset( $status_response['body']['status'] ) ? strtoupper( sanitize_key( (string) $status_response['body']['status'] ) ) : '';
			$error_message   = isset( $status_response['body']['error_message'] ) ? sanitize_text_field( (string) $status_response['body']['error_message'] ) : '';

			if ( 'FINISHED' === $status ) {
				return;
			}
			if ( 'ERROR' === $status || 'EXPIRED' === $status ) {
				$message = '' !== $error_message
					? sprintf(
						/* translators: %s: status message returned by Threads while processing media. */
						__( 'Threads media processing failed: %s', 'iara-native-ai-social-media-auto-poster' ),
						$error_message
					)
					: __( 'Threads could not finish processing the media container.', 'iara-native-ai-social-media-auto-poster' );
				throw new RemoteException( $message, 0, false ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is data; escape only when rendering in HTML.
			}
			if ( 'PUBLISHED' === $status ) {
				throw new RemoteException( 'Threads already reports this container as published; remote post ID not confirmed.', 0, false, 0, true );
			}
			if ( '' === $status ) {
				
				return;
			}
		}

		throw new RemoteException( __( 'Threads is still processing the media. The publishing queue will retry automatically.', 'iara-native-ai-social-media-auto-poster' ), 0, true ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is data; escape only when rendering in HTML.
	}

	/**
	 * Publish a ready Threads container.
	 *
	 * @param string $base        Threads user API base.
	 * @param string $creation_id Container ID.
	 * @param string $token       Access token.
	 * @return array
	 */
	private function publish_container( $base, $creation_id, $token ) {
		return Http::request(
			'POST',
			$base . '/threads_publish',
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
	 * Match temporary Threads media readiness errors only.
	 *
	 * @param RemoteException $error Remote error.
	 * @return bool
	 */
	private function is_media_readiness_error( RemoteException $error ) {
		$message = strtolower( $error->getMessage() );
		return false !== strpos( $message, 'media id is not available' )
			|| false !== strpos( $message, 'media is not ready' )
			|| false !== strpos( $message, 'media not found' )
			|| false !== strpos( $message, 'not ready for publishing' );
	}
}
