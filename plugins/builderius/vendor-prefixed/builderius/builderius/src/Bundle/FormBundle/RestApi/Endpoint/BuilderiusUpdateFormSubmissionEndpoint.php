<?php

namespace Builderius\Bundle\FormBundle\RestApi\Endpoint;

use Builderius\Bundle\FormBundle\Registration\BulderiusFormSubmissionPostType;
use Builderius\Swoop\Bundle\RestApiBundle\Endpoint\RestApiEndpointInterface;


class BuilderiusUpdateFormSubmissionEndpoint implements RestApiEndpointInterface
{
    const NAMESPACE = 'wp/v2';

    public function registerRoutes(): void
    {
        register_rest_route(self::NAMESPACE, '/form-submission/(?P<id>\d+)', [
            [
                'methods'             => 'PATCH',
                'callback'            => [$this, 'process'],
                'permission_callback' => [$this, 'permissionCheck'],
                'args'                => [
                    'id' => [
                        'required'          => true,
                        'validate_callback' => function ($param) {
                            return is_numeric($param) && $param > 0;
                        }
                    ],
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
        $new_status = $request->get_param('status');

        if (get_post_type($post_id) !== BulderiusFormSubmissionPostType::POST_TYPE) {
            return new \WP_Error('invalid_submission', 'Invalid form submission ID', ['status' => 400]);
        }

        if ($new_status !== null) {
            $new_status = sanitize_text_field($new_status);
            if (!in_array($new_status, ['read', 'unread'], true)) {
                return new \WP_Error('invalid_status', 'Invalid status value', ['status' => 400]);
            }

            $updated = wp_update_post([
                'ID'          => $post_id,
                'post_status' => $new_status,
            ], true);

            if (is_wp_error($updated)) {
                return new \WP_Error('update_failed', 'Failed to update form submission status', ['status' => 500]);
            }
        }

        return rest_ensure_response([
            'success' => true,
            'message' => 'Form submission updated successfully.'
        ]);
    }
}
