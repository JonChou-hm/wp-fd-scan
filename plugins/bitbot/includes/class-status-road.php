<?php
/**
 * The entry points of the status-only road, with everything WordPress's own REST controller would have enforced.
 *
 * A status or date change of a post made through the general roads (a wp_rest write to /wp/v2/posts|pages/<id>, and
 * the `status` edit kind) is written by BitBot_Draft_Send::write_status_only, not by core REST. Going round the
 * controller must not go round what it checks, so before anything is written this class keeps all of it:
 *
 * - the route policy (a dependency: the caller's own route check);
 * - the read of the target, as the scoped agent user, must succeed (core answers 403 rest_forbidden_context or 404
 *   there); any error is returned as it is and nothing is written;
 * - the id must be a post of the type the route names (core's get_post(): rest_post_invalid_id, 404);
 * - the scoped agent user must hold edit_post for it (core's update_item_permissions_check: rest_cannot_edit, 403)
 *   and, for a status that publishes or schedules (publish, future, private), the type's publish_posts capability
 *   (core's handle_status_param: rest_cannot_publish, 403).
 *
 * Everything the caller supplies from the plugin (the route policy, the REST read, running as the agent user) comes
 * in as a callable, so the same code runs in the plugin and in the test harness.
 *
 * @package BitBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class BitBot_Status_Road {

    /**
     * A wp_rest write: { method, route, params }.
     *
     * @param string $method
     * @param string $route  As the agent sent it (a query string may be on it).
     * @param array  $params The request body.
     * @param array  $deps   route_allowed( $method, $path, $params ): bool;
     *                       read( $path ): array|WP_Error (REST GET, context edit, as the agent user);
     *                       scoped( $post_id, $fn ): mixed (runs $fn as the agent user, embeds protected).
     * @return array|WP_Error|null null = not this road (carry on with core REST as before). Otherwise
     *                            array( post_id, before, result ) where result is the write_status_only result.
     */
    public static function apply_route( $method, $route, array $params, array $deps ) {
        $method = strtoupper( (string) $method );
        $path   = (string) strtok( '/' . ltrim( (string) $route, '/' ), '?' );
        if ( ! in_array( $method, array( 'PUT', 'PATCH', 'POST' ), true )
            || ! preg_match( '#^/wp/v2/(posts|pages)/(\d+)/?$#i', $path, $m ) ) {
            return null;
        }
        $type    = 'posts' === strtolower( $m[1] ) ? 'post' : 'page';
        $post_id = (int) $m[2];
        if ( $post_id <= 0 || ! get_post( $post_id ) ) {
            return null; // core answers a missing post itself
        }
        $query = array();
        $qpos  = strpos( (string) $route, '?' );
        if ( false !== $qpos ) {
            parse_str( substr( (string) $route, $qpos + 1 ), $query );
        }
        // Query keys that shape the REPLY, not the write, are not part of what is written.
        $all = array_diff_key( array_merge( $query, $params ), array_flip( array( 'context', '_fields', '_embed', '_envelope', '_locale', '_method', '_wpnonce' ) ) );
        if ( ! call_user_func( $deps['route_allowed'], $method, $path, $all ) ) {
            return new WP_Error( 'bitbot_route_denied', 'That WordPress route is not permitted for the agent: ' . $method . ' ' . $path, array( 'status' => 403 ) );
        }
        $res = self::run( $post_id, $type, $all, $deps, $path );
        return $res;
    }

    /**
     * The `status` edit kind: a plain status for a post (draft, publish or private).
     *
     * @return true|WP_Error
     */
    public static function apply_status( $post_id, $status, array $deps ) {
        $res = self::run( (int) $post_id, null, array( 'status' => (string) $status ), $deps, '' );
        if ( is_wp_error( $res ) ) {
            return $res;
        }
        return null === $res ? new WP_Error( 'bitbot_bad_status', 'Unsupported status.' ) : true;
    }

    private static function run( $post_id, $type, array $params, array $deps, $path ) {
        $post = get_post( $post_id );
        if ( ! $post ) {
            return null;
        }
        $plan = BitBot_Draft_Send::status_road_plan( $params, (string) $post->post_status, (string) $post->post_date_gmt, wp_timezone(), time() );
        if ( 'refuse' === $plan['kind'] ) {
            return new WP_Error( 'bitbot_status_road_refused', $plan['error'] );
        }
        if ( 'route' !== $plan['kind'] ) {
            return null;
        }
        // What core's controller enforces before it writes. The post must be of the route's type.
        if ( null !== $type && (string) $post->post_type !== $type ) {
            return new WP_Error( 'rest_post_invalid_id', 'Invalid post ID.', array( 'status' => 404 ) );
        }
        // The read must succeed: it is core's own check of the target and of the agent's right to see it for editing.
        $before = null;
        if ( '' !== $path && isset( $deps['read'] ) ) {
            $before = call_user_func( $deps['read'], $path );
            if ( is_wp_error( $before ) ) {
                return $before;
            }
        }
        $target = (string) $plan['status'];
        $res    = call_user_func( $deps['scoped'], $post_id, function () use ( $post_id, $post, $plan, $target ) {
            if ( ! current_user_can( 'edit_post', $post_id ) ) {
                return new WP_Error( 'rest_cannot_edit', 'Sorry, you are not allowed to edit this post.', array( 'status' => 403 ) );
            }
            if ( in_array( $target, array( 'publish', 'future', 'private' ), true ) ) {
                $object = function_exists( 'get_post_type_object' ) ? get_post_type_object( $post->post_type ) : null;
                $cap    = ( $object && isset( $object->cap->publish_posts ) ) ? $object->cap->publish_posts : 'publish_posts';
                if ( ! current_user_can( $cap ) ) {
                    return new WP_Error( 'rest_cannot_publish', 'Sorry, you are not allowed to publish this post.', array( 'status' => 403 ) );
                }
            }
            return BitBot_Draft_Send::write_status_only( $post_id, $target, $plan['when'] );
        } );
        if ( is_wp_error( $res ) ) {
            return $res;
        }
        if ( ! is_array( $res ) || empty( $res['ok'] ) ) {
            $outcome = is_array( $res ) ? (string) ( $res['outcome'] ?? 'not_applied' ) : 'not_applied';
            return new WP_Error( 'bitbot_status_' . $outcome, is_array( $res ) ? (string) ( $res['error'] ?? 'The status change was not applied.' ) : 'The status change was not applied.' );
        }
        return array( 'post_id' => $post_id, 'before' => $before, 'result' => $res );
    }
}
