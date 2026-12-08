<?php

namespace Builderius\Bundle\TemplateBundle\Provider\DataVar;

use Builderius\Bundle\DeliverableBundle\Provider\BuilderiusDeliverableProviderInterface;
use Builderius\Bundle\SettingBundle\Factory\BuilderiusGlobalSettingsSetFromPostFactory;
use Builderius\Bundle\SettingBundle\Registration\BuilderiusGlobalSettingsSetPostType;
use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;
use Builderius\Bundle\TemplateBundle\Provider\Content\Template\BuilderiusTemplateDataVarsContentProvider;
use Builderius\Bundle\TemplateBundle\Provider\DeliverableTemplateSubModule\DeliverableTemplateSubModuleProviderInterface;
use Builderius\Bundle\TemplateBundle\Provider\Template\BuilderiusTemplateProviderInterface;

class DataVarsFinalValuesProvider implements DataVarsFinalValuesProviderInterface
{
    public function __construct(
        private DataVarValueGeneratorInterface $dataVarValueGenerator,
        private BuilderiusTemplateProviderInterface $templateProvider,
        private BuilderiusDeliverableProviderInterface $deliverableProvider,
        private DeliverableTemplateSubModuleProviderInterface $dtsmProvider,
        private array $previewConditions,
        private array $frontendConditions,
        private BuilderiusRuntimeObjectCache $cache,
        private \WP_Query $wpQuery,
        private BuilderiusGlobalSettingsSetFromPostFactory $globalSettingsSetFromPostFactory
    ) {
    }

    private function isPreview(): bool
    {
        foreach ($this->previewConditions as $previewCondition) {
            if (!$previewCondition->evaluate()) {
                return false;
            }
        }

        return true;
    }

    private function isFrontend(): bool
    {
        foreach ($this->frontendConditions as $frontendCondition) {
            if (!$frontendCondition->evaluate()) {
                return false;
            }
        }

        return true;
    }

    public function getDataVarsFinalConfigs(): bool|array
    {
        $dataVarsConfigs = [];
        if ($this->isPreview()) {
            $template = $this->cache->get('builderius_hook_template');
            if (!$template) {
                $template = $this->templateProvider->getTemplate();
            }
            if ($template) {
                $dataVarsConfigs = $this->cache->get(sprintf('builderius_data_vars_final_configs_%s', $template->getId()));
                if (false === $dataVarsConfigs) {
                    $technologyName = $template->getTechnology();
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
                                $dataVarsContent = $branch->getContent(BuilderiusTemplateDataVarsContentProvider::CONTENT_TYPE);
                            } else {
                                $commit = $branch->getActiveCommit();
                                if ($commit) {
                                    if ($commit->getContent(BuilderiusTemplateDataVarsContentProvider::CONTENT_TYPE)) {
                                        $dataVarsContent = $commit->getContent(BuilderiusTemplateDataVarsContentProvider::CONTENT_TYPE);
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
                    $branch = $template->getActiveBranch();
                    if ($branch) {
                        $commit = $branch->getActiveCommit();
                        if ($commit) {
                            $templateDataVars = $commit->getContent(BuilderiusTemplateDataVarsContentProvider::CONTENT_TYPE);
                        } else {
                            $templateDataVars = $branch->getContent(BuilderiusTemplateDataVarsContentProvider::CONTENT_TYPE);
                        }
                    }
                    if (is_array($templateDataVars)) {
                        foreach ($templateDataVars as $templateDataVarsItem) {
                            $dataVarsConfigs[$templateDataVarsItem['name']] = $templateDataVarsItem;
                        }
                    }
                }
                $this->cache->set(sprintf('builderius_data_vars_final_configs_%s', $template->getId()), $dataVarsConfigs);
            }
        } elseif ($this->isFrontend()) {
            $templateSubModule = $this->cache->get('builderius_dtsm_hook_template');
            if (!$templateSubModule) {
                $templateSubModule = $this->dtsmProvider->getTemplateSubModule();
            }
            if ($templateSubModule) {
                $dataVarsConfigs = $this->cache->get('builderius_data_vars_final_configs');
                if (false === $dataVarsConfigs) {
                    $dataVarsConfigs = [];
                    $technology = $templateSubModule->getTechnology();
                    $deliverable = $this->deliverableProvider->getDeliverable();
                    $gssAll = $deliverable->getSubModules('global_settings_set', $technology);
                    if (!empty($gssAll)) {
                        $gssAll = reset($gssAll);
                        $gssAllDataVars = $gssAll->getContent(BuilderiusTemplateDataVarsContentProvider::CONTENT_TYPE) ?: [];
                        foreach ($gssAllDataVars as $gssAllDataVarsItem) {
                            $dataVarsConfigs[$gssAllDataVarsItem['name']] = $gssAllDataVarsItem;
                        }
                    }
                    $templateDataVars = $templateSubModule->getContent(BuilderiusTemplateDataVarsContentProvider::CONTENT_TYPE) ?: [];
                    foreach ($templateDataVars as $templateDataVarsItem) {
                        $dataVarsConfigs[$templateDataVarsItem['name']] = $templateDataVarsItem;
                    }
                }
            }
        }

        return $dataVarsConfigs;
    }

    public function getDataVarsFinalValues(): array
    {
        $dataVarsValues = [];
        if ($this->isPreview()) {
            $template = $this->cache->get('builderius_hook_template');
            if (!$template) {
                $template = $this->templateProvider->getTemplate();
            }
            if ($template) {
                $gettingHookArgsBeforeHook = $this->cache->get('getting_hook_args_before_hook');
                if (false === $gettingHookArgsBeforeHook) {
                    $hookTemplateResolving = $this->cache->get('hook_template_resolving');
                    if (false === $hookTemplateResolving) {
                        $dataVarsValues = $this->cache->get(sprintf('builderius_data_vars_values_%s', $template->getId()));
                    } else {
                        $index = $this->cache->get(sprintf('hook_template_%d_index', $template->getId()));
                        if (false === $index) {
                            $index = 0;
                        }
                        $dataVarsValues = $this->cache->get(sprintf('builderius_data_vars_values_with_hook_args_%s_%s', $template->getId(), $index));
                    }
                } else {
                    $dataVarsValues = $this->cache->get(sprintf('builderius_data_vars_values_with_hook_args_before_hook_%s', $template->getId()));
                }
                $dataVarsConfigs = $this->getDataVarsFinalConfigs();
                if (false === $dataVarsValues || (is_array($dataVarsValues) && count($dataVarsValues) !== count($dataVarsConfigs))) {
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
                            $this->cache->set(sprintf('builderius_data_vars_values_%s', $template->getId()), $dataVarsValues);
                        } else {
                            $index = $this->cache->get(sprintf('hook_template_%d_index', $template->getId()));
                            if (false === $index) {
                                $index = 0;
                            }
                            $this->cache->set(sprintf('builderius_data_vars_values_with_hook_args_%s_%s', $template->getId(), $index), $dataVarsValues);
                        }
                    } else {
                        $this->cache->set(sprintf('builderius_data_vars_values_with_hook_args_before_hook_%s', $template->getId()), $dataVarsValues);
                    }
                }
            }
        } elseif ($this->isFrontend()) {
            $templateSubModule = $this->cache->get('builderius_dtsm_hook_template');
            if (!$templateSubModule) {
                $templateSubModule = $this->dtsmProvider->getTemplateSubModule();
            }
            if ($templateSubModule) {
                $gettingHookArgsBeforeHook = $this->cache->get('getting_hook_args_before_hook');
                if (false === $gettingHookArgsBeforeHook) {
                    $hookTemplateResolving = $this->cache->get('hook_template_resolving');
                    if (false === $hookTemplateResolving) {
                        $dataVarsValues = $this->cache->get(sprintf('builderius_data_vars_values_%s', $templateSubModule->getId()));
                    } else {
                        $index = $this->cache->get(sprintf('dtsm_hook_template_%d_index', $templateSubModule->getId()));
                        if (false === $index) {
                            $index = 0;
                        }
                        $dataVarsValues = $this->cache->get(sprintf('builderius_data_vars_values_with_hook_args_%s_%s', $templateSubModule->getId(), $index));
                    }
                } else {
                    $dataVarsValues = $this->cache->get(sprintf('builderius_data_vars_values_with_hook_args_before_hook_%s', $templateSubModule->getId()));
                }
                $dataVarsConfigs = $this->getDataVarsFinalConfigs();
                if (false === $dataVarsValues || (is_array($dataVarsValues) && count($dataVarsValues) !== count($dataVarsConfigs))) {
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
                            $this->cache->set(sprintf('builderius_data_vars_values_%s', $templateSubModule->getId()), $dataVarsValues);
                        } else {
                            $index = $this->cache->get(sprintf('dtsm_hook_template_%d_index', $templateSubModule->getId()));
                            if (false === $index) {
                                $index = 0;
                            }
                            $this->cache->set(sprintf('builderius_data_vars_values_with_hook_args_%s_%s', $templateSubModule->getId(), $index), $dataVarsValues);
                        }
                    } else {
                        $this->cache->set(sprintf('builderius_data_vars_values_with_hook_args_before_hook_%s', $templateSubModule->getId()), $dataVarsValues);
                    }
                }
            }
        }

        return $dataVarsValues;
    }

    public function getDataVarFinalValue(string $dataVarName): mixed
    {
        $dataVarsValues = $this->getDataVarsFinalValues();

        return array_key_exists($dataVarName, $dataVarsValues) ? $dataVarsValues[$dataVarName] : null;
    }
}