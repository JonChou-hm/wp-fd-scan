<?php

namespace Builderius\Bundle\BuilderBundle\Registration;

use Builderius\Bundle\ComponentBundle\Model\BuilderiusComponentInterface;
use Builderius\Bundle\GraphQLBundle\Executor\BuilderiusEntitiesGraphQLQueriesExecutorInterface;
use Builderius\Bundle\SettingBundle\Factory\BuilderiusGlobalSettingsSetFromPostFactory;
use Builderius\Bundle\SettingBundle\Registration\BuilderiusGlobalSettingsSetPostType;
use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;
use Builderius\Bundle\TemplateBundle\Model\BuilderiusTemplateInterface;
use Builderius\Bundle\TemplateBundle\Provider\Content\Template\BuilderiusTemplateDataVarsContentProvider;
use Builderius\Bundle\TemplateBundle\Provider\DataVar\DataVarValueGeneratorInterface;

class BuilderiusInnerFrameEntityScriptLocalization extends AbstractBuilderiusBuilderScriptLocalization
{
    const PROPERTY_NAME = 'entity';

    public function __construct(
        private BuilderiusRuntimeObjectCache $cache,
        private DataVarValueGeneratorInterface $dataVarValueGenerator,
        private \WP_Query $wpQuery,
        private BuilderiusGlobalSettingsSetFromPostFactory $globalSettingsSetFromPostFactory,
        private BuilderiusEntitiesGraphQLQueriesExecutorInterface $graphQLQueriesExecutor
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getPropertyData()
    {
        $entity = $this->cache->get('builderius_builder_inner_preview_entity');
        if ($entity instanceof BuilderiusTemplateInterface && $entity->getId() == $_GET['entity_id']) {
            $queries = [
                [
                    'name' => 'template',
                    'query' => 'query {
                            template(id: ' . $entity->getId() . ') {
                                id
                                type
                                technology
                                name
                                title
                                created_at
                                updated_at
                                builder_mode_link
                                default_content_config
                                active_branch_name
                                branches {
                                    id 
                                    name 
                                    active_commit_name
                                    commits {
                                        id 
                                        name
                                        description
                                        content_config
                                        created_at
                                        autopublished
                                        author {
                                            avatar_url
                                            display_name
                                        }
                                    }
                                }
                                applicants {
                                    name
                                    label
                                    category
                                    url
                                    sortOrder
                                    notices
                                }
                            }
                        }'
                ]
            ];
            $results = $this->graphQLQueriesExecutor->execute($queries);

            return [
                'type' => 'template',
                'data' => $this->getDynamicData(),
                'config' => $results['template']['data']['template']
            ];
        } elseif ($entity instanceof BuilderiusComponentInterface && $entity->getId() == $_GET['entity_id']) {
            $queries = [
                [
                    'name' => 'component',
                    'query' => 'query {
                            component(id: ' . $entity->getId() . ') {
                                id
                                technology
                                name
                                title
                                created_at
                                updated_at
                                builder_mode_link
                                default_content_config
                                active_branch_name
                                branches {
                                    id 
                                    name 
                                    active_commit_name
                                    commits {
                                        id 
                                        name
                                        description
                                        content_config
                                        created_at
                                        autopublished
                                        author {
                                            avatar_url
                                            display_name
                                        }
                                    }
                                }
                                applicants {
                                    name
                                    label
                                    category
                                    url
                                    sortOrder
                                    notices
                                }
                            }
                        }'
                ]
            ];
            $results = $this->graphQLQueriesExecutor->execute($queries);

            return [
                'type' => 'component',
                'data' => $this->getDynamicData(),
                'config' => $results['component']['data']['component']
            ];
        }

        return [];
    }

    private function getDynamicData()
    {
            $entity = $this->cache->get('builderius_builder_inner_preview_entity');
        if ($entity && $entity->getId() == $_GET['entity_id'] && ($entity instanceof BuilderiusTemplateInterface
                || $entity instanceof BuilderiusComponentInterface)) {
            $gettingHookArgsBeforeHook = $this->cache->get('getting_hook_args_before_hook');
            if (false === $gettingHookArgsBeforeHook) {
                $hookTemplateResolving = $this->cache->get('hook_template_resolving');
                if (false === $hookTemplateResolving) {
                    $dataVarsValues = $this->cache->get(
                        sprintf('builderius_data_vars_values_%s', $entity->getId())
                    );
                } else {
                    $index = $this->cache->get(
                        sprintf('builderius_hook_template_%d_data_vars_values_index', $entity->getId())
                    );
                    if (false === $index) {
                        $index = 0;
                    } else {
                        $index = $index + 1;
                    }
                    $dataVarsValues = $this->cache->get(
                        sprintf('builderius_data_vars_values_with_hook_args_%s_%s', $entity->getId(), $index)
                    );
                }
            } else {
                $dataVarsValues = $this->cache->get(
                    sprintf('builderius_data_vars_values_with_hook_args_before_hook_%s', $entity->getId())
                );
            }
            $dataVarsConfigs = $this->getDataVarsFinalConfigs();
            if (false === $dataVarsValues
                || (is_array($dataVarsValues) && count($dataVarsValues) !== count($dataVarsConfigs))) {
                if (false === $dataVarsValues) {
                    $dataVarsValues = [];
                }
                foreach (array_keys($dataVarsConfigs) as $name) {
                    $dataVarsValues = $this->dataVarValueGenerator->generateValue(
                        $name,
                        $dataVarsConfigs,
                        $dataVarsValues
                    );
                }
                $gettingHookArgsBeforeHook = $this->cache->get('getting_hook_args_before_hook');
                if (false === $gettingHookArgsBeforeHook) {
                    $hookTemplateResolving = $this->cache->get('hook_template_resolving');
                    if (false === $hookTemplateResolving) {
                        $this->cache->set(
                            sprintf('builderius_data_vars_values_%s', $entity->getId()),
                            $dataVarsValues
                        );
                    } else {
                        $index = $this->cache->get(
                            sprintf('builderius_hook_template_%d_data_vars_values_index', $entity->getId())
                        );
                        if (false === $index) {
                            $index = 0;
                        } else {
                            $index = $index + 1;
                        }
                        $this->cache->set(
                            sprintf('builderius_data_vars_values_with_hook_args_%s_%s', $entity->getId(), $index),
                            $dataVarsValues
                        );
                    }
                } else {
                    $this->cache->set(
                        sprintf('builderius_data_vars_values_with_hook_args_before_hook_%s', $entity->getId()),
                        $dataVarsValues
                    );
                }

                return $dataVarsValues;
            }
        }

        return [];
    }

    private function getDataVarsFinalConfigs()
    {
        $entity = $this->cache->get('builderius_builder_inner_preview_entity');
        if ($entity && $entity->getId() == $_GET['entity_id'] && ($entity instanceof BuilderiusTemplateInterface
                || $entity instanceof BuilderiusComponentInterface)) {
            $dataVarsConfigs = $this->cache->get(
                sprintf('builderius_data_vars_final_configs_%s', $entity->getId())
            );
            if (false === $dataVarsConfigs) {
                $dataVarsConfigs = [];
                $technologyName = $entity->getTechnology();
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
                            $commit = $branch->getActiveCommit();
                            if ($commit) {
                                if ($commit->getContent(
                                    BuilderiusTemplateDataVarsContentProvider::CONTENT_TYPE
                                )) {
                                    $dataVarsContent = $commit->getContent(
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
                $templateDataVars = [];
                $branch = $entity->getActiveBranch();
                if ($branch) {
                    $commit = $branch->getActiveCommit();
                    if ($commit) {
                        $templateDataVars = $commit->getContent(
                            BuilderiusTemplateDataVarsContentProvider::CONTENT_TYPE
                        );
                    } else {
                        $templateDataVars = $branch->getContent(
                            BuilderiusTemplateDataVarsContentProvider::CONTENT_TYPE
                        );
                    }
                }
                if (is_array($templateDataVars)) {
                    foreach ($templateDataVars as $templateDataVarsItem) {
                        $dataVarsConfigs[$templateDataVarsItem['name']] = $templateDataVarsItem;
                    }
                }
            }
            $this->cache->set(
                sprintf('builderius_data_vars_final_configs_%s', $entity->getId()),
                $dataVarsConfigs
            );

            return $dataVarsConfigs;
        }

        return [];
    }
}
