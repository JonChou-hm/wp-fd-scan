<?php
/**
 * REST Controller
 *
 * Registers and handles REST API endpoints for JSPC.
 *
 * @package JetpackSocialPostCustomizer
 * @since   3.0.0
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\REST;

use WP_Error;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use JetpackSocialPostCustomizer\Repositories\PostRepository;
use JetpackSocialPostCustomizer\Services\MessageBuilder;

final class RestController extends WP_REST_Controller
{
  public const NAMESPACE = 'jspc/v1';
  public const REST_BASE = 'message';
  
  private PostRepository $posts;
  private MessageBuilder $messageBuilder;

  public function __construct(
    PostRepository $posts,
    MessageBuilder $messageBuilder
  )
  {
    $this->namespace = self::NAMESPACE;
    $this->rest_base = self::REST_BASE;
    $this->posts = $posts;
    $this->messageBuilder = $messageBuilder;
  }
  
  public function permissionsCheck(WP_REST_Request $request): bool
  {
    $postId = absint( (int) $request['id'] );

    if ( $postId < 1 ) {
      return false;
    }

    return current_user_can( 'edit_post', $postId );
  }
  
  public function getMessage(WP_REST_Request $request)
  {
    $postId = absint( (int) $request['id'] );

    if ( $postId < 1 ) {
      return new WP_Error(
        'invalid_post',
        'Invalid post ID',
        array( 'status' => 400 )
      );
    }

    $post = $this->posts->find( $postId );

    if ( ! $post instanceof \WP_Post ) {
      return new WP_Error(
        'post_not_found',
        'Post not found',
        array( 'status' => 404 )
      );
    }

    $message = $this->messageBuilder->build( $postId );

    if ( '' === $message ) {
      return new WP_Error(
        'message_unavailable',
        'Message could not be generated',
        array( 'status' => 422 )
      );
    }

    return new WP_REST_Response(
      array(
        'id' => $postId,
        'title' => get_the_title( $post ),
        'permalink' => get_permalink( $post ),
        'message' => $message,
      ),
      200
    );
  }

}