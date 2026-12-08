<?php

namespace Builderius\Bundle\ReleaseBundle\RestApi\Endpoint;

use Builderius\Bundle\TemplateBundle\Cache\BuilderiusPersistentObjectCache;
use Builderius\Swoop\Bundle\RestApiBundle\Endpoint\RestApiEndpointInterface;
use Builderius\Bundle\ThemeBundle\Cache\PageCacheKey;

class ReleaseCacheClearEndpoint implements RestApiEndpointInterface
{
    const NAMESPACE = 'wp/v2';
    const REST_BASE = 'builderius-published-cache-clear';

    public function __construct(
        private BuilderiusPersistentObjectCache $persistentCache
    ) {
    }

    /**
     * {@inheritDoc}
     */
    public function registerRoutes(): void
    {
        register_rest_route(self::NAMESPACE, '/' . self::REST_BASE, [
            [
                'methods' => \WP_REST_Server::DELETABLE,
                'callback' => [$this, 'clearCache'],
                'permission_callback' => [$this, 'permissionCheck'],
                'args' => [],
            ],
            'schema' => [],
        ]);
    }

    public function permissionCheck(): bool
    {
        $user = apply_filters('builderius_get_current_user', wp_get_current_user());

        return user_can($user, 'builderius-development');
    }

    public function clearCache(): \WP_Error|\WP_REST_Response
    {
        $this->persistentCache->clear(PageCacheKey::PREFIX);

        return rest_ensure_response([
            'message' => 'Published cache was cleared successfully.'
        ]);
    }
}