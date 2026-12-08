<?php

namespace Builderius\Bundle\BuilderBundle\RestApi\Endpoint;

use Builderius\Bundle\BuilderBundle\Condition\UserIsBuilderiusDeveloper;
use Builderius\Bundle\BuilderBundle\Helper\BuilderiusCssSpellingHelper;
use Builderius\Swoop\Bundle\RestApiBundle\Endpoint\RestApiEndpointInterface;

/**
 * GET / POST builderius/v1/css-spelling: how the current user's Styles tab spells new CSS
 * properties (physical | logical).
 */
class CssSpellingEndpoint implements RestApiEndpointInterface
{
    const NAMESPACE = 'builderius/v1';
    const REST_BASE = 'css-spelling';

    public function __construct(
        private UserIsBuilderiusDeveloper $userIsBuilderiusDeveloperCondition
    ) {
    }

    public function registerRoutes(): void
    {
        register_rest_route(self::NAMESPACE, '/' . self::REST_BASE, [
            [
                'methods' => \WP_REST_Server::READABLE,
                'callback' => [$this, 'getSpelling'],
                'permission_callback' => [$this, 'permissionCheck'],
                'args' => [],
            ],
            [
                'methods' => \WP_REST_Server::CREATABLE,
                'callback' => [$this, 'setSpelling'],
                'permission_callback' => [$this, 'permissionCheck'],
                'args' => [
                    'spelling' => [
                        'required' => true,
                        'type' => 'string',
                        'enum' => BuilderiusCssSpellingHelper::SPELLINGS,
                    ],
                ],
            ],
        ]);
    }

    public function permissionCheck(): bool
    {
        return $this->userIsBuilderiusDeveloperCondition->evaluate() === true;
    }

    public function getSpelling(): \WP_REST_Response
    {
        return new \WP_REST_Response(['spelling' => BuilderiusCssSpellingHelper::get()]);
    }

    public function setSpelling(\WP_REST_Request $request): \WP_REST_Response
    {
        $user = apply_filters('builderius_get_current_user', wp_get_current_user());
        $saved = BuilderiusCssSpellingHelper::set((int) $user->ID, (string) $request->get_param('spelling'));

        return new \WP_REST_Response(['spelling' => BuilderiusCssSpellingHelper::get((int) $user->ID)], $saved ? 200 : 400);
    }
}
