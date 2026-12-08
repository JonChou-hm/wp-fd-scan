<?php
/**
 * Post Repository
 *
 * Provides a thin repository layer for WordPress posts.
 *
 * @package JetpackSocialPostCustomizer
 * @since   3.0.0
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Repositories;

defined( 'ABSPATH' ) || exit;

final class PostRepository {

    public function find( int $post_id ): ?\WP_Post {
        $post = get_post( $post_id );
        return ( $post instanceof \WP_Post ) ? $post : null;
    }

    public function exists( int $post_id ): bool {
        return null !== $this->find( $post_id );
    }

    public function title( int $post_id ): string {
        $post = $this->find( $post_id );
        return $post ? get_the_title( $post ) : '';
    }

    public function excerpt( int $post_id ): string {
        $post = $this->find( $post_id );
        return $post ? get_the_excerpt( $post ) : '';
    }

    public function permalink( int $post_id ): string {
        $url = get_permalink( $post_id );
        return is_string( $url ) ? $url : '';
    }

    public function categories( int $post_id ): array {
        $terms = get_the_category( $post_id );
        return is_array( $terms ) ? $terms : array();
    }

    public function tags( int $post_id ): array {
        $terms = get_the_tags( $post_id );
        return is_array( $terms ) ? $terms : array();
    }

    public function isPublished( int $post_id ): bool {
        return 'publish' === get_post_status( $post_id );
    }
}
