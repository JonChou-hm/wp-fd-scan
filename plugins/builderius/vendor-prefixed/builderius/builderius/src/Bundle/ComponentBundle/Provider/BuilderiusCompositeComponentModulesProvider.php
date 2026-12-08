<?php

namespace Builderius\Bundle\ComponentBundle\Provider;

use Builderius\Bundle\GraphQLBundle\Executor\BuilderiusEntitiesGraphQLQueriesExecutorInterface;
use Builderius\Bundle\ModuleBundle\Model\BuilderiusCompositeModule;
use Builderius\Bundle\ModuleBundle\Model\BuilderiusModuleInterface;
use Builderius\Bundle\ModuleBundle\Provider\BuilderiusModulesProviderInterface;
use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;

class BuilderiusCompositeComponentModulesProvider implements BuilderiusModulesProviderInterface
{
    public function __construct(
        private BuilderiusEntitiesGraphQLQueriesExecutorInterface $graphQLQueriesExecutor,
        private BuilderiusRuntimeObjectCache $cache
    ) {
    }

    /**
     * {@inheritdoc}
     */
    public function getModules(string $technology, bool $withSettings = true, array $configVersions = []): array
    {
        $cacheKey = sprintf(
            'builderius_%s_component_composite_modules_%s_%s',
            $technology,
            $withSettings,
            json_encode($configVersions)
        );
        $modules = $this->cache->get($cacheKey);
        if (false === $modules) {
            $queries = [
                [
                    'name' => 'components',
                    'query' => 'query {
                            components(technology: ' . $technology .') {
                                id
                                name
                                title
                            }
                        }'
                ]
            ];
            $results = $this->graphQLQueriesExecutor->execute($queries);
            try {
                $data = $results['components']['data']['components'];
                if (null === $data) {
                    return [];
                }
                $modules = [];
                foreach ($data as $item) {
                    $modules[] = new BuilderiusCompositeModule([
                        'name' => trim(str_replace(' ', '', $item['title'])) . 'ComponentComposite',
                        'label' => $item['title'],
                        'tags' => [
                            'component',
                            $item['name']
                        ],
                        'category' => 'components',
                        'config' => [
                            'modules' => [
                                'uc4f46724f' => [
                                    'id' => 'uc4f46724f',
                                    'name' => 'Component',
                                    'label' => $item['title'],
                                    'parent' => '',
                                    'settings' => [
                                        [
                                            'name' => 'componentName',
                                            'value' => $item['name']
                                        ]
                                    ]
                                ]
                            ],
                            'indexes' => [
                                'root' => ['uc4f46724f']
                            ],
                            'version' => [
                                'builderius' => '1.0.0'
                            ]
                        ]
                    ]);
                }
                $this->cache->set($cacheKey, $modules);
            } catch (\Exception) {
                return [];
            }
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
