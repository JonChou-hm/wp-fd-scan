<?php

namespace Builderius\Bundle\BuilderBundle\RestApi\Endpoint;

use Builderius\Bundle\BuilderBundle\Condition\UserIsBuilderiusDeveloper;
use Builderius\Bundle\BuilderBundle\Helper\BuilderiusBuilderThemeHelper;
use Builderius\Swoop\Bundle\RestApiBundle\Endpoint\RestApiEndpointInterface;

/**
 * GET / POST builderius/v1/builder-theme: the current user's builder theme (system | light | dark).
 */
class BuilderThemeEndpoint implements RestApiEndpointInterface
{
    const NAMESPACE = 'builderius/v1';
    const REST_BASE = 'builder-theme';

    public function __construct(
        private UserIsBuilderiusDeveloper $userIsBuilderiusDeveloperCondition
    ) {
    }

    public function registerRoutes(): void
    {
        register_rest_route(self::NAMESPACE, '/' . self::REST_BASE, [
            [
                'methods' => \WP_REST_Server::READABLE,
                'callback' => [$this, 'getTheme'],
                'permission_callback' => [$this, 'permissionCheck'],
                'args' => [],
            ],
            [
                'methods' => \WP_REST_Server::CREATABLE,
                'callback' => [$this, 'setTheme'],
                'permission_callback' => [$this, 'permissionCheck'],
                'args' => [
                    'theme' => [
                        'required' => true,
                        'type' => 'string',
                        'enum' => BuilderiusBuilderThemeHelper::THEMES,
                    ],
                ],
            ],
        ]);
    }

    public function permissionCheck(): bool
    {
        return $this->userIsBuilderiusDeveloperCondition->evaluate() === true;
    }

    public function getTheme(): \WP_REST_Response
    {
        return new \WP_REST_Response(['theme' => BuilderiusBuilderThemeHelper::get()]);
    }

    public function setTheme(\WP_REST_Request $request): \WP_REST_Response
    {
        $user = apply_filters('builderius_get_current_user', wp_get_current_user());
        $saved = BuilderiusBuilderThemeHelper::set((int) $user->ID, (string) $request->get_param('theme'));

        return new \WP_REST_Response(['theme' => BuilderiusBuilderThemeHelper::get((int) $user->ID)], $saved ? 200 : 400);
    }
}
