<?php

namespace Builderius\Bundle\GraphQLBundle\RestApi\Endpoint;

use Builderius\Bundle\GraphQLBundle\Executor\BuilderiusEntitiesGraphQLQueriesExecutorInterface;
use Builderius\Swoop\Bundle\RestApiBundle\Endpoint\RestApiEndpointInterface;

use Builderius\Bundle\BuilderBundle\RestApi\RestRequestAuthentication;

class BuilderiusGraphQLEndpoint implements RestApiEndpointInterface
{
    const NAMESPACE = 'wp/v2';
    const REST_BASE = 'builderius';

    public function __construct(private BuilderiusEntitiesGraphQLQueriesExecutorInterface $graphQLQueriesExecutor)
    {
    }

    /**
     * @inheritDoc
     */
    public function registerRoutes(): void
    {
        register_rest_route(self::NAMESPACE, '/' . self::REST_BASE, [
            [
                'methods' => \WP_REST_Server::CREATABLE,
                'callback' => [$this, 'process'],
                'permission_callback' => [$this, 'permissionCheck'],
                'args' => [],
            ],
            'schema' => [],
        ]);
    }

    public function permissionCheck(): bool
    {
        // The same guard the UserIsBuilderiusDeveloper condition applies, and for
        // the same reason - this endpoint calls the filter directly and never
        // goes through that condition, which is how it stayed open once before.
        if (!RestRequestAuthentication::isTrustworthy()) {
            return false;
        }

        $user = apply_filters('builderius_get_current_user', wp_get_current_user());

        return user_can($user, 'builderius-development');
    }

    public function process(\WP_REST_Request $request): \WP_Error|\WP_REST_Response
    {
        $data = $request->get_json_params();
        if (!isset($data['queries'])) {
            return rest_ensure_response([]);
        }
        $results = $this->graphQLQueriesExecutor->execute($data['queries']);

        return rest_ensure_response($results);
    }
}