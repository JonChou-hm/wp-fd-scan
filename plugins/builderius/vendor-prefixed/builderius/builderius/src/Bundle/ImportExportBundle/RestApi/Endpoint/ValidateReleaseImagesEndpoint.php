<?php

namespace Builderius\Bundle\ImportExportBundle\RestApi\Endpoint;

use Builderius\Bundle\BuilderBundle\Condition\UserIsBuilderiusDeveloper;
use Builderius\Bundle\GraphQLBundle\Executor\BuilderiusEntitiesGraphQLQueriesExecutorInterface;
use Builderius\Bundle\ImportExportBundle\Validation\ImageReferenceValidator;
use Builderius\Swoop\Bundle\RestApiBundle\Endpoint\RestApiEndpointInterface;

class ValidateReleaseImagesEndpoint implements RestApiEndpointInterface
{
    const NAMESPACE = 'builderius/v1';
    const REST_BASE = 'validate-release-images';

    public function __construct(
        private UserIsBuilderiusDeveloper $userIsBuilderiusDeveloperCondition,
        private BuilderiusEntitiesGraphQLQueriesExecutorInterface $graphQLQueriesExecutor,
        private ImageReferenceValidator $imageValidator
    ) {
    }

    public function registerRoutes(): void
    {
        register_rest_route(self::NAMESPACE, '/' . self::REST_BASE, [
            [
                'methods' => \WP_REST_Server::READABLE,
                'callback' => [$this, 'validate'],
                'permission_callback' => [$this, 'permissionCheck'],
                'args' => [
                    'release_id' => [
                        'required' => true,
                        'type' => 'integer',
                        'sanitize_callback' => 'absint',
                    ],
                ],
            ],
        ]);
    }

    public function permissionCheck(): bool
    {
        return $this->userIsBuilderiusDeveloperCondition->evaluate() === true;
    }

    public function validate(\WP_REST_Request $request): \WP_REST_Response
    {
        $releaseId = (int) $request->get_param('release_id');

        $queries = [
            [
                'name' => 'release',
                'query' => 'query {
                    release(id: ' . $releaseId . ') {
                        sub_modules {
                            name
                            type
                            entity_type
                            content_config
                        }
                    }
                }'
            ]
        ];

        $results = $this->graphQLQueriesExecutor->execute($queries);
        $subModules = $results['release']['data']['release']['sub_modules'] ?? [];

        if (empty($subModules)) {
            return new \WP_REST_Response(['warnings' => []]);
        }

        $warnings = $this->imageValidator->validateRelease($subModules);

        return new \WP_REST_Response(['warnings' => $warnings]);
    }
}
