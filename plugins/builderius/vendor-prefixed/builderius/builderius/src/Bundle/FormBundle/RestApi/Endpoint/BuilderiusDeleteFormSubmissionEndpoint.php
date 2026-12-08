<?php

namespace Builderius\Bundle\FormBundle\RestApi\Endpoint;

use Builderius\Bundle\FormBundle\Registration\BulderiusFormSubmissionPostType;
use Builderius\Swoop\Bundle\RestApiBundle\Endpoint\RestApiEndpointInterface;

class BuilderiusDeleteFormSubmissionEndpoint implements RestApiEndpointInterface
{
    const NAMESPACE = 'wp/v2';

    public function registerRoutes(): void
    {
        register_rest_route(self::NAMESPACE, '/form-submission/(?P<id>\d+)', [
            [
                'methods'             => \WP_REST_Server::DELETABLE,
                'callback'            => [$this, 'process'],
                'permission_callback' => [$this, 'permissionCheck'],
                'args'                => [
                    'id' => [
                        'required'          => true,
                        'validate_callback' => function ($param) {
                            return is_numeric($param) && $param > 0;
                        }
                    ]
                ],
            ],
        ]);
    }

    public function permissionCheck(\WP_REST_Request $request): bool
    {
        return current_user_can('administrator');
    }

    public function process(\WP_REST_Request $request): \WP_Error|\WP_REST_Response
    {
        $post_id = (int) $request['id'];

        if (get_post_type($post_id) !== BulderiusFormSubmissionPostType::POST_TYPE) {
            return new \WP_Error('invalid_submission', 'Invalid form submission ID', ['status' => 400]);
        }

        $deleted = wp_delete_post($post_id, true);

        if (!$deleted) {
            return new \WP_Error('delete_failed', 'Failed to delete form submission', ['status' => 500]);
        }

        return rest_ensure_response([
            'success' => true,
            'message' => 'Form submission deleted successfully.',
        ]);
    }
}
