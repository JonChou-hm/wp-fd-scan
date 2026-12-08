<?php

namespace Builderius\Bundle\BuilderBundle\Registration;

use Builderius\Bundle\GraphQLBundle\Executor\BuilderiusEntitiesGraphQLQueriesExecutorInterface;
use Builderius\Bundle\SettingBundle\Factory\BuilderiusGlobalSettingsSetFromPostFactory;
use Builderius\Bundle\SettingBundle\Registration\BuilderiusGlobalSettingsSetPostType;
use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;
use Builderius\Bundle\TemplateBundle\Provider\Content\Template\BuilderiusTemplateDataVarsContentProvider;
use Builderius\Bundle\TemplateBundle\Provider\DataVar\DataVarValueGeneratorInterface;
use Builderius\Bundle\VCSBundle\Factory\BuilderiusCommitFromPostFactory;
use Builderius\Bundle\VCSBundle\Model\BuilderiusCommitInterface;

class BuilderiusInnerFrameComponentsScriptLocalization extends AbstractBuilderiusBuilderScriptLocalization
{
    const PROPERTY_NAME = 'componentsData';

    public function __construct(
        private BuilderiusRuntimeObjectCache $cache,
        private DataVarValueGeneratorInterface $dataVarValueGenerator,
        private \WP_Query $wpQuery,
        private BuilderiusGlobalSettingsSetFromPostFactory $globalSettingsSetFromPostFactory,
        private BuilderiusCommitFromPostFactory $commitFromPostFactory,
        private BuilderiusEntitiesGraphQLQueriesExecutorInterface $graphQLQueriesExecutor
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getPropertyData()
    {
        $queries = [
            [
                'name' => 'components',
                'query' => 'query {
                            components(technology: html) {
                                id
                                name
                                title
                                active_branch {
                                    active_commit {
                                        id
                                        content_config
                                    }
                                }
                            }
                        }'
            ]
        ];
        $results = $this->graphQLQueriesExecutor->execute($queries);
        $data = [];
        foreach ($results['components']['data']['components'] as $component) {
            $commitPost = get_post($component['active_branch']['active_commit']['id']);
            $commit = $this->commitFromPostFactory->createCommit($commitPost);
            $data[$component['name']] = [
                'indexes' => $component['active_branch']['active_commit']['content_config']['indexes'] ?? [],
                'modules' => $component['active_branch']['active_commit']['content_config']['modules'] ?? [],
                'settings' => $component['active_branch']['active_commit']['content_config']['template']['settings'] ?? [],
                'dynamic'=> $this->getDynamicData($commit)
            ];
        }

        return $data;
    }

    private function getDynamicData(BuilderiusCommitInterface $commit): array
    {
        $dataVarsValues = [];
        $dataVarsConfigs = $this->getDataVarsFinalConfigs($commit);
        foreach (array_keys($dataVarsConfigs) as $name) {
            $dataVarsValues = $this->dataVarValueGenerator->generateValue(
                $name,
                $dataVarsConfigs,
                $dataVarsValues
            );
        }

        return $dataVarsValues;
    }

    private function getDataVarsFinalConfigs(BuilderiusCommitInterface $commit): mixed
    {
        $dataVarsConfigs = $this->cache->get(sprintf('builderius_data_vars_final_configs_%s', $commit->getId()));
        if (false === $dataVarsConfigs) {
            $technologyName = 'html';
            $posts = $this->cache->get(sprintf('builderius_gss_posts_%s', $technologyName));
            if (!$posts) {
                $queryArgs = [
                    'post_type' => BuilderiusGlobalSettingsSetPostType::POST_TYPE,
                    'post_status' => get_post_stati(),
                    'name' => $technologyName,
                    'posts_per_page' => -1,
                    'no_found_rows' => true,
                    'orderby' => 'name',
                    'order' => 'ASC'
                ];
                $posts = $this->wpQuery->query($queryArgs);
                $this->cache->set(sprintf('builderius_gss_posts_%s', $technologyName), $posts);
            }
            foreach ($posts as $post) {
                $globalSettingsSet = $this->globalSettingsSetFromPostFactory->createGlobalSettingsSet($post);
                $branch = $globalSettingsSet->getActiveBranch();
                $dataVarsContent = [];
                if ($branch) {
                    if ($branch->getContent(BuilderiusTemplateDataVarsContentProvider::CONTENT_TYPE)) {
                        $dataVarsContent = $branch->getContent(
                            BuilderiusTemplateDataVarsContentProvider::CONTENT_TYPE
                        );
                    } else {
                        $gcommit = $branch->getActiveCommit();
                        if ($gcommit) {
                            if ($gcommit->getContent(BuilderiusTemplateDataVarsContentProvider::CONTENT_TYPE)) {
                                $dataVarsContent = $gcommit->getContent(
                                    BuilderiusTemplateDataVarsContentProvider::CONTENT_TYPE
                                );
                            }
                        }
                    }
                }
                if (is_array($dataVarsContent)) {
                    if (!is_array($dataVarsConfigs)) {
                        $dataVarsConfigs = [];
                    }
                    foreach ($dataVarsContent as $dataVarsContentItem) {
                        $dataVarsConfigs[$dataVarsContentItem['name']] = $dataVarsContentItem;
                    }
                }
            }
            $templateDataVars = $commit->getContent(BuilderiusTemplateDataVarsContentProvider::CONTENT_TYPE);
            if (is_array($templateDataVars)) {
                foreach ($templateDataVars as $templateDataVarsItem) {
                    $dataVarsConfigs[$templateDataVarsItem['name']] = $templateDataVarsItem;
                }
            }
        }
        $this->cache->set(sprintf('builderius_data_vars_final_configs_%s', $commit->getId()), $dataVarsConfigs);

        return $dataVarsConfigs;
    }
}
