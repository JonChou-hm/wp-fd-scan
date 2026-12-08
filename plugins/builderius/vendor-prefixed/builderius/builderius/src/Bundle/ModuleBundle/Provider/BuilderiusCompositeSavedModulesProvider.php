<?php

namespace Builderius\Bundle\ModuleBundle\Provider;

use Builderius\Bundle\ModuleBundle\Factory\BuilderiusSavedCompositeModuleFromPostFactory;
use Builderius\Bundle\ModuleBundle\Model\BuilderiusModuleInterface;
use Builderius\Bundle\ModuleBundle\Registration\BuilderiusSavedCompositeModulePostType;
use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplateTechnologyTaxonomy;

class BuilderiusCompositeSavedModulesProvider implements BuilderiusModulesProviderInterface
{
    public function __construct(
        private \WP_Query $wpQuery,
        private BuilderiusRuntimeObjectCache $cache
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getModules(string $technology, bool $withSettings = true, array $configVersions = []): array
    {
        $cacheKey = sprintf(
            'builderius_%s_saved_composite_modules_%s_%s',
            $technology,
            $withSettings,
            json_encode($configVersions)
        );
        $modules = $this->cache->get($cacheKey);
        if (false === $modules) {
            $queryArgs = [
                'post_type' => BuilderiusSavedCompositeModulePostType::POST_TYPE,
                'post_status' => get_post_stati(),
                'posts_per_page' => -1,
                'no_found_rows' => true,
            ];
            $queryArgs['tax_query'][] = [
                'taxonomy' => BuilderiusTemplateTechnologyTaxonomy::NAME,
                'field' => 'slug',
                'include_children' => false,
                'terms' => [$technology]
            ];
            $posts = $this->wpQuery->query($queryArgs);
            $modules = [];
            foreach ($posts as $post) {
                $modules[] = BuilderiusSavedCompositeModuleFromPostFactory::createSavedCompositeModule($post);
            }
            $this->cache->set($cacheKey, $modules);
        }

        return $modules;
    }

    public function getModule(
        string $name,
        string $technology,
        bool $withSettings = true,
        array $configVersions = []
    ): ?BuilderiusModuleInterface
    {
        if ($this->hasModule($name, $technology, $withSettings, $configVersions)) {
            return $this->getModules($technology, $withSettings, $configVersions)[$name];
        }

        return null;
    }

    public function hasModule(
        string $name,
        string $technology,
        bool $withSettings = true,
        array $configVersions = []
    ): bool
    {
        return array_key_exists($name, $this->getModules($technology, $withSettings, $configVersions));
    }
}
