<?php

namespace Builderius\Bundle\ComponentBundle\Provider;

use Builderius\Bundle\ComponentBundle\Factory\BuilderiusComponentFromPostFactory;
use Builderius\Bundle\ComponentBundle\Model\BuilderiusComponentInterface;
use Builderius\Bundle\ComponentBundle\Registration\BuilderiusComponentPostType;
use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;

class BuilderiusComponentsProvider implements BuilderiusComponentsProviderInterface
{
    public function __construct(
        private BuilderiusComponentFromPostFactory $builderiusComponentFromPostFactory,
        private BuilderiusRuntimeObjectCache $cache,
        private \WP_Query $wpQuery
    ) {
    }

    public function getComponentPost(string $name): ?\WP_Post
    {
        $componentPost = $this->cache->get(sprintf('builderius_component_post_%s', $name));
        if ( false === $componentPost) {
            $componentPost = null;
            $posts = $this->wpQuery->query([
                'name' => $name,
                'post_type' => BuilderiusComponentPostType::POST_TYPE,
                'post_status' => get_post_stati(),
                'posts_per_page' => 1,
                'no_found_rows' => true,
            ]);
            if (empty($posts)) {
                $posts = $this->wpQuery->query([
                    'name' => str_replace("-", "_", $name),
                    'post_type' => BuilderiusComponentPostType::POST_TYPE,
                    'post_status' => get_post_stati(),
                    'posts_per_page' => 1,
                    'no_found_rows' => true,
                ]);
            }

            if (empty($posts)) {
                // a component renamed since: content from before the rename (a History restore,
                // an older release) still refers to it by the name it had
                $posts = $this->wpQuery->query([
                    'post_type' => BuilderiusComponentPostType::POST_TYPE,
                    'post_status' => get_post_stati(),
                    'posts_per_page' => 1,
                    'no_found_rows' => true,
                    'meta_query' => [[
                        'key' => 'builderius_component_former_name',
                        'value' => str_replace('-', '_', $name),
                    ]],
                ]);
            }

            if (!empty($posts)) {
                $componentPost = reset($posts);
                if ($componentPost) {
                    $this->cache->set(sprintf('builderius_component_post_%s', $name), $componentPost);
                }
            }
        }

        return $componentPost;
    }

    public function getComponent(string $name): ?BuilderiusComponentInterface
    {
        $component = $this->cache->get(sprintf('builderius_component_%s', $name));
        if (false === $component) {
            $component = null;
            if ($componentPost = $this->getComponentPost($name)) {
                $component = $this->builderiusComponentFromPostFactory
                    ->createComponent($componentPost);
            }
            if ($component) {
                $this->cache->set(sprintf('builderius_component_%s', $name), $component);
            }
        }

        return $component;
    }

    /**
     * @inheritDoc
     */
    public function getComponentPosts(): array
    {
        $componentPosts = $this->cache->get('builderius_component_posts');
        if ( false === $componentPosts) {
            $queryArgs = [
                'post_type' => BuilderiusComponentPostType::POST_TYPE,
                'post_status' => get_post_stati(),
                'posts_per_page' => -1,
                'no_found_rows' => true,
            ];
            $componentPosts = $this->wpQuery->query($queryArgs);
            if (!empty($componentPosts)) {
                $this->cache->set('builderius_component_posts', $componentPosts);
            }
        }

        return $componentPosts;
    }

    /**
     * @inheritDoc
     */
    public function getComponents(): array
    {
        $components = $this->cache->get('builderius_components');
        if ( false === $components) {
            $components = [];
            foreach ($this->getComponentPosts() as $componentPost) {
                $components[] = $this->builderiusComponentFromPostFactory->createComponent($componentPost);
            }
            if (!empty($components)) {
                $this->cache->set('builderius_components', $components);
            }
        }

        return $components;
    }
}
