<?php
namespace GrowthAIWPGallery\Frontend;

use GrowthAIWPGallery\CPT\Gallery;

defined('ABSPATH') || exit;

final class Rest_Endpoint {

    public function __construct() {
        add_action('rest_api_init', [$this, 'register']);
    }

    public function register(): void {
        register_rest_route('global-ai-gallery/v1', '/render/(?P<id>\d+)', [
            'methods'             => 'GET',
            'callback'            => [$this, 'render_gallery'],
            'permission_callback' => '__return_true',
            'args'                => [
                'id' => [
                    'sanitize_callback' => 'absint',
                    'validate_callback' => static fn($v) => is_numeric($v) && (int) $v > 0,
                ],
            ],
        ]);
    }

    public function render_gallery(\WP_REST_Request $req) {
        $id   = absint($req['id']);
        $post = $id ? get_post($id) : null;

        // Must be an existing gallery of this plugin's custom post type.
        if (!$post || $post->post_type !== Gallery::POST_TYPE) {
            return new \WP_Error('not_found', 'Gallery not found', ['status' => 404]);
        }

        // Real read-permission check (mirrors WP core's
        // WP_REST_Posts_Controller::check_read_permission()): a published
        // gallery is public content readable by anyone, but any other status
        // (draft, pending, private, future, trash) is only readable when the
        // current user actually holds read access to that specific post.
        if ('publish' !== $post->post_status && !current_user_can('read_post', $post->ID)) {
            return new \WP_Error('not_found', 'Gallery not found', ['status' => 404]);
        }

        // Never expose a password-protected gallery's contents without the
        // password. post_password_required() honours the wp-postpass cookie,
        // so a visitor who already unlocked the gallery still gets it.
        if (post_password_required($post)) {
            return new \WP_Error(
                'rest_forbidden',
                'This gallery is password protected.',
                ['status' => rest_authorization_required_code()]
            );
        }

        $html = Renderer_Gallery::render($post->ID, []);
        return ['html' => $html];
    }
}
