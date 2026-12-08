<?php

namespace Builderius\Bundle\SavedFragmentBundle\Registration;

use Builderius\Bundle\BuilderBundle\Registration\AbstractBuilderiusBuilderScriptLocalization;
use Builderius\Bundle\GraphQLBundle\Executor\BuilderiusEntitiesGraphQLQueriesExecutorInterface;
use Builderius\Bundle\TemplateBundle\Provider\Template\BuilderiusTemplateProviderInterface;
use Builderius\Symfony\Component\DependencyInjection\ContainerInterface;

class BuilderiusSavedFragmentsScriptLocalization extends AbstractBuilderiusBuilderScriptLocalization
{
    const PROPERTY_NAME = 'savedFragments';

    public function __construct(
        private BuilderiusTemplateProviderInterface $builderiusTemplateProvider,
        private BuilderiusEntitiesGraphQLQueriesExecutorInterface $graphQLQueriesExecutor
    ) {
    }

    private ?ContainerInterface $container = null;

    public function setContainer(ContainerInterface $container): void
    {
        $this->container = $container;
    }

    /**
     * The placeholder is a built asset, so it lives in the plugin's `assets/builderius`,
     * not in this package.
     */
    private function getNoImageUrl(): string
    {
        $package = $this->container->get('kernel')->getPackages()['builderius'] ?? [];

        return untrailingslashit($package['assets_url'] ?? '') . '/img/no-image-available.jpeg';
    }

    public function getPropertyData(): mixed
    {
        $template = $this->builderiusTemplateProvider->getTemplate();
        if ($template) {
            $queries = [
                [
                    'name' => 'saved_fragments',
                    'query' => 'query {
                                layouts: saved_fragments(type: layout, technology:' . $template->getTechnology() . ') {
                                    id
                                    name
                                    title
                                    description
                                    static_content_config
                                    dynamic_content_config
                                    category
                                    tags
                                    created_at
                                    updated_at
                                    image
                                    author {
                                        nickname
                                    }
                                }
                            }'
                ]
            ];
            $results = $this->graphQLQueriesExecutor->execute($queries);

            $data = $results['saved_fragments']['data'];
            foreach ($data as $type => $groupedItems) {
                foreach ($groupedItems as $i => $item) {
                    if($data[$type][$i]['image'] == null) {
                        $data[$type][$i]['image'] = $this->getNoImageUrl();
                    }
                }
            }

            return $data;
        }

        return [];
    }
}
