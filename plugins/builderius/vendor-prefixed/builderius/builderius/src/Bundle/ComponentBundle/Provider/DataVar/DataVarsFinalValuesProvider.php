<?php

namespace Builderius\Bundle\ComponentBundle\Provider\DataVar;

use Builderius\Bundle\ComponentBundle\Provider\BuilderiusComponentsProviderInterface;
use Builderius\Bundle\ComponentBundle\Provider\DeliverableComponentSubModule\DeliverableComponentSubModuleProviderInterface;
use Builderius\Bundle\DeliverableBundle\Provider\BuilderiusDeliverableProviderInterface;
use Builderius\Bundle\SettingBundle\Factory\BuilderiusGlobalSettingsSetFromPostFactory;
use Builderius\Bundle\SettingBundle\Registration\BuilderiusGlobalSettingsSetPostType;
use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;
use Builderius\Bundle\TemplateBundle\Provider\Content\Template\BuilderiusTemplateDataVarsContentProvider;
use Builderius\Bundle\TemplateBundle\Provider\DataVar\DataVarValueGeneratorInterface;
use Builderius\Bundle\TemplateBundle\Provider\DeliverableTemplateSubModule\DeliverableTemplateSubModuleProviderInterface;
use Builderius\Bundle\TemplateBundle\Provider\Template\BuilderiusTemplateProviderInterface;
use WP_Query;

class DataVarsFinalValuesProvider implements DataVarsFinalValuesProviderInterface
{
    public function __construct(
        private DataVarValueGeneratorInterface $dataVarValueGenerator,
        private BuilderiusComponentsProviderInterface $componentsProvider,
        private BuilderiusTemplateProviderInterface $templateProvider,
        private BuilderiusDeliverableProviderInterface $deliverableProvider,
        private DeliverableComponentSubModuleProviderInterface $dcsmProvider,
        private DeliverableTemplateSubModuleProviderInterface $dtsmProvider,
        private array $previewConditions,
        private array $frontendConditions,
        private BuilderiusRuntimeObjectCache $cache,
        private WP_Query $wpQuery,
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

    public function getDataVarsFinalConfigs(string $name): array
    {
        $dataVarsConfigs = [];
        if ($this->isPreview()) {
            $dataVarsConfigs = $this->cache->get(sprintf('builderius_component_%s_data_vars_final_configs', $name));
            if (false === $dataVarsConfigs) {
                $dataVarsConfigs = [];
                $component = $this->componentsProvider->getComponent($name);
                if ($component) {
                    $technologyName = $component->getTechnology();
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
                            foreach ($dataVarsContent as $dataVarsContentItem) {
                                $dataVarsConfigs[$dataVarsContentItem['name']] = $dataVarsContentItem;
                            }
                        }
                    }
                    $componentDataVars = [];
                    $branch = $component->getActiveBranch();
                    if ($branch) {
                        $commit = $branch->getActiveCommit();
                        if ($commit) {
                            $componentDataVars = $commit->getContent(BuilderiusTemplateDataVarsContentProvider::CONTENT_TYPE);
                        } else {
                            $componentDataVars = $branch->getContent(BuilderiusTemplateDataVarsContentProvider::CONTENT_TYPE);
                        }
                    }
                    if (is_array($componentDataVars)) {
                        foreach ($componentDataVars as $componentDataVarsItem) {
                            $dataVarsConfigs[$componentDataVarsItem['name']] = $componentDataVarsItem;
                        }
                    }
                    $template = $this->templateProvider->getTemplate();
                    if (!$template) {
                        $template = $this->cache->get('builderius_hook_template');
                    }
                    if ($template) {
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
                                if (!in_array($templateDataVarsItem['name'], ['wp', 'props'])) {
                                    $dataVarsConfigs[$templateDataVarsItem['name']] = $templateDataVarsItem;
                                }
                            }
                        }
                    }
                }
            }
        }
        if ($this->isFrontend()) {
            $dataVarsConfigs = $this->cache->get(sprintf('builderius_component_%s_data_vars_final_configs', $name));
            if (false === $dataVarsConfigs) {
                $dataVarsConfigs = [];
                $componentSubModule = $this->dcsmProvider->getComponentSubModule($name);
                if ($componentSubModule) {
                    $technology = $componentSubModule->getTechnology();
                    $deliverable = $this->deliverableProvider->getDeliverable();
                    $gssAll = $deliverable->getSubModules('global_settings_set', $technology);
                    if (!empty($gssAll)) {
                        $gssAll = reset($gssAll);
                        $gssAllDataVars = $gssAll->getContent(BuilderiusTemplateDataVarsContentProvider::CONTENT_TYPE) ? : [];
                        foreach ($gssAllDataVars as $gssAllDataVarsItem) {
                            $dataVarsConfigs[$gssAllDataVarsItem['name']] = $gssAllDataVarsItem;
                        }
                    }
                    $componentDataVars = $componentSubModule->getContent(BuilderiusTemplateDataVarsContentProvider::CONTENT_TYPE) ? : [];
                    foreach ($componentDataVars as $componentDataVarsItem) {
                        $dataVarsConfigs[$componentDataVarsItem['name']] = $componentDataVarsItem;
                    }
                    $templateSubModule = $this->dtsmProvider->getTemplateSubModule();
                    if (!$templateSubModule) {
                        $templateSubModule = $this->cache->get('builderius_dtsm_hook_template');
                    }
                    if ($templateSubModule) {
                        $templateDataVars = $templateSubModule->getContent(BuilderiusTemplateDataVarsContentProvider::CONTENT_TYPE) ? : [];
                        foreach ($templateDataVars as $templateDataVarsItem) {
                            if (!in_array($templateDataVarsItem['name'], ['wp', 'props'])) {
                                $dataVarsConfigs[$templateDataVarsItem['name']] = $templateDataVarsItem;
                            }
                        }
                    }
                }
            }
        }
        $this->cache->set(sprintf('builderius_component_%s_data_vars_final_configs', $name), $dataVarsConfigs);

        return is_array($dataVarsConfigs) ? $dataVarsConfigs : [];
    }

    public function getDataVarsFinalValues(string $componentName): array
    {
        $dataVarsValues = false;
        $gettingHookArgsBeforeHook = $this->cache->get('getting_hook_args_before_hook');
        if (false === $gettingHookArgsBeforeHook) {
            $hookTemplateResolving = $this->cache->get('hook_template_resolving');
            if (false === $hookTemplateResolving) {
                $dataVarsValues = $this->cache->get(sprintf('builderius_component_%s_data_vars_values', $componentName));
            } else {
                if ($this->isPreview()) {
                    $template = $this->cache->get('builderius_hook_template');
                } else {
                    $template = $this->cache->get('builderius_dtsm_hook_template');
                }
                if ($template) {
                    if ($this->isPreview()) {
                        $index = $this->cache->get(sprintf('hook_template_%d_index', $template->getId()));
                    } else {
                        $index = $this->cache->get(sprintf('dtsm_hook_template_%d_index', $template->getId()));
                    }
                    if (false === $index) {
                        $index = 0;
                    }
                    $dataVarsValues = $this->cache->get(sprintf('builderius_component_%s_data_vars_values_with_hook_args_%s_%s', $componentName, $template->getId(), $index));

                    $templateDataVarsValues = $this->cache->get(sprintf('builderius_data_vars_values_with_hook_args_%s_%s', $template->getId(), $index));
                    if (is_array($templateDataVarsValues)) {
                        foreach ($templateDataVarsValues as $name => $value) {
                            $dataVarsValues[$name] = $value;
                        }
                    }
                }
            }

        } else {
            $dataVarsValues = $this->cache->get(sprintf('builderius_component_%s_data_vars_values_with_hook_args_before_hook', $componentName));
        }
        $dataVarsConfigs = $this->getDataVarsFinalConfigs($componentName);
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
                    $this->cache->set(sprintf('builderius_component_%s_data_vars_values', $componentName), $dataVarsValues);
                } else {
                    if ($this->isPreview()) {
                        $template = $this->cache->get('builderius_hook_template');
                    } else {
                        $template = $this->cache->get('builderius_dtsm_hook_template');
                    }
                    if ($template) {
                        if ($this->isPreview()) {
                            $index = $this->cache->get(sprintf('hook_template_%d_index', $template->getId()));
                        } else {
                            $index = $this->cache->get(sprintf('dtsm_hook_template_%d_index', $template->getId()));
                        }
                        if (false === $index) {
                            $index = 0;
                        }
                        $this->cache->set(sprintf('builderius_component_%s_data_vars_values_with_hook_args_%s_%s', $componentName, $template->getId(), $index), $dataVarsValues);
                    }
                }

            } else {
                $this->cache->set(sprintf('builderius_component_%s_data_vars_values_with_hook_args_before_hook', $componentName), $dataVarsValues);
            }
        }

        return $dataVarsValues;
    }

    public function getDataVarFinalValue(string $componentName, string $dataVarName): mixed
    {
        $dataVarsValues = $this->getDataVarsFinalValues($componentName);

        return array_key_exists($dataVarName, $dataVarsValues) ? $dataVarsValues[$dataVarName] : null;
    }
}