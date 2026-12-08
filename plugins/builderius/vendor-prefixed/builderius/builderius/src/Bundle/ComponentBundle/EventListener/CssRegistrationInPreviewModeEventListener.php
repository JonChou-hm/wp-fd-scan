<?php

namespace Builderius\Bundle\ComponentBundle\EventListener;

use Builderius\Bundle\ComponentBundle\Provider\BuilderiusComponentsProviderInterface;
use Builderius\Bundle\SettingBundle\Factory\BuilderiusGlobalSettingsSetFromPostFactory;
use Builderius\Bundle\SettingBundle\Registration\BuilderiusGlobalSettingsSetPostType;
use Builderius\Bundle\TemplateBundle\Provider\Content\Template\BuilderiusTemplateComponentsContentProvider;
use Builderius\Bundle\TemplateBundle\Provider\Content\Template\BuilderiusTemplateCssContentProvider;
use Builderius\Bundle\TemplateBundle\Provider\Content\Template\BuilderiusTemplateMediaQueriesContentProvider;
use Builderius\Bundle\TemplateBundle\Provider\Template\BuilderiusTemplateProviderInterface;
use Builderius\Bundle\TemplateBundle\Sanitizer\CssContentSanitizer;
use Builderius\Bundle\TemplateBundle\Twig\TemplateDataVarsExtension;
use Builderius\Swoop\Bundle\AssetBundle\Event\InlineAssetsContainingEvent;
use Builderius\Swoop\Bundle\AssetBundle\Model\AssetDataItem;
use Builderius\Swoop\Bundle\AssetBundle\Model\InlineAsset;
use Builderius\Swoop\Bundle\KernelBundle\EventDispatcher\ConditionAwareEventListener;
use Builderius\Symfony\Component\Templating\EngineInterface;

class CssRegistrationInPreviewModeEventListener extends ConditionAwareEventListener
{
    private array $processedComponents = [];

    public function __construct(
        private BuilderiusTemplateProviderInterface $builderiusTemplateProvider,
        private BuilderiusComponentsProviderInterface $builderiusComponentsProvider,
        private TemplateDataVarsExtension $twigExtension,
        private EngineInterface $templatingEngine,
        private BuilderiusGlobalSettingsSetFromPostFactory $globalSettingsSetFromPostFactory,
        private \WP_Query $wpQuery
    ) {
    }

    /**
     * @throws \Exception
     */
    public function beforeAssetsRegistration(InlineAssetsContainingEvent $event): void
    {
        $assets = $event->getAssets();
        $template = $this->builderiusTemplateProvider->getTemplate();
        if ($template) {
            if ($branch = $template->getActiveBranch()) {
                if ($componentsContent = $branch->getContent(BuilderiusTemplateComponentsContentProvider::CONTENT_TYPE)) {
                    if (is_array($componentsContent) && !empty($componentsContent)) {
                        foreach ($componentsContent as $componentConfig) {
                            $assets = $this->processComponentAssets($componentConfig, $assets);
                        }
                    }
                } elseif ($commit = $branch->getActiveCommit()) {
                    if ($componentsContent = $commit->getContent(BuilderiusTemplateComponentsContentProvider::CONTENT_TYPE)) {
                        if (is_array($componentsContent) && !empty($componentsContent)) {
                            foreach ($componentsContent as $componentConfig) {
                                $assets = $this->processComponentAssets($componentConfig, $assets);
                            }
                        }
                    }
                }
            }
        }
        $event->setAssets($assets);
    }

    /**
     * @throws \Exception
     */
    private function processComponentAssets(array $componentConfig, array $assets): array
    {
        if (isset($componentConfig['name']) && isset($componentConfig['visibilityCondition'])) {
            $condResult = $this->twigExtension->evaluateVisibilityCondition($componentConfig['visibilityCondition']);
            if (true === $condResult) {
                if (in_array($componentConfig['name'], $this->processedComponents)) {
                    return $assets;
                }

                // Marked HERE, on entry, not after the assets are found (BLDR-328).
                //
                // This set is what stops a component that contains itself. The append used to live
                // several branches in, reached only when this component actually HAD content of the
                // kind this listener collects - so a component with none was never marked, and the
                // descent into its children, itself among them, had nothing to stop it. The page
                // exhausted memory and died, which is the reported infinite page load.
                //
                // A visited set has to be written when the node is VISITED, not when it turns out
                // to be interesting.
                $this->processedComponents[] = $componentConfig['name'];
                $component = $this->builderiusComponentsProvider->getComponent($componentConfig['name']);
                if ($component) {
                    $serializedProperties = isset($componentConfig['properties']) ? json_encode($componentConfig['properties']) : json_encode([]);
                    if ($branch = $component->getActiveBranch()) {
                        if ($cssContent = $branch->getContent(BuilderiusTemplateCssContentProvider::CONTENT_TYPE)) {
                            $cssContent = str_replace('builderius_data_var(', sprintf('builderius_component_data_var(\'%s\', \'%s\', ', $componentConfig['name'], $serializedProperties), $cssContent);
                            $cssContent = str_replace('builderius_data_var_escaped(', sprintf('builderius_component_data_var_escaped(\'%s\', \'%s\', ', $componentConfig['name'], $serializedProperties), $cssContent);
                            $cssContent = str_replace('builderius_visibility_condition(', sprintf('builderius_component_visibility_condition(\'%s\', \'%s\', ', $componentConfig['name'], $serializedProperties), $cssContent);
                            $cssContent = $this->templatingEngine->render(
                                'BuilderiusTemplateBundle:templateDynamicContent.twig',
                                [
                                    'dynamicContent' => $cssContent
                                ]
                            );
                            $cssContent = CssContentSanitizer::sanitize($cssContent);
                            if (trim($cssContent) !== '') {
                                $asset = new InlineAsset([
                                    InlineAsset::TYPE_FIELD => 'style',
                                    InlineAsset::CONTENT_FIELD => $cssContent
                                ]);
                                $assetDataItem = new AssetDataItem([
                                    AssetDataItem::GROUP_FIELD => 'htmlAttributes',
                                    AssetDataItem::KEY_FIELD => 'class',
                                    AssetDataItem::VALUE_FIELD => 'builderius-css'
                                ]);
                                $asset->addAssetDataItem($assetDataItem);
                                if (!in_array($asset, $assets)) {
                                    $assets[] = $asset;
                                }
                            }
                            if ($componentsContent = $branch->getContent(BuilderiusTemplateComponentsContentProvider::CONTENT_TYPE)) {
                                if (is_array($componentsContent) && !empty($componentsContent)) {
                                    foreach ($componentsContent as $componentConfig) {
                                        $assets = $this->processComponentAssets($componentConfig, $assets);
                                    }
                                }
                            }
                        } elseif ($commit = $branch->getActiveCommit()) {
                            $ownCssAsset = null;
                            if ($cssContent = $commit->getContent(BuilderiusTemplateCssContentProvider::CONTENT_TYPE)) {
                                $cssContent = str_replace('builderius_data_var(', sprintf('builderius_component_data_var(\'%s\', \'%s\', ', $componentConfig['name'], $serializedProperties), $cssContent);
                                $cssContent = str_replace('builderius_data_var_escaped(', sprintf('builderius_component_data_var_escaped(\'%s\', \'%s\', ', $componentConfig['name'], $serializedProperties), $cssContent);
                                $cssContent = str_replace('builderius_visibility_condition(', sprintf('builderius_component_visibility_condition(\'%s\', \'%s\', ', $componentConfig['name'], $serializedProperties), $cssContent);
                                $cssContent = $this->templatingEngine->render(
                                    'BuilderiusTemplateBundle:templateDynamicContent.twig',
                                    [
                                        'dynamicContent' => $cssContent
                                    ]
                                );
                                $posts = $this->wpQuery->query([
                                    'post_type' => BuilderiusGlobalSettingsSetPostType::POST_TYPE,
                                    'post_status' => get_post_stati(),
                                    'name' => $component->getTechnology(),
                                    'posts_per_page' => -1,
                                    'no_found_rows' => true,
                                    'orderby' => 'name',
                                    'order' => 'ASC'
                                ]);
                                $post = reset($posts);
                                $globalSettingsSet = $this->globalSettingsSetFromPostFactory->createGlobalSettingsSet($post);
                                $branch = $globalSettingsSet->getActiveBranch();
                                $commit = $branch->getActiveCommit();
                                if ($commit) {
                                    $mediaQueries = $commit->getContent(BuilderiusTemplateMediaQueriesContentProvider::CONTENT_TYPE);
                                    if (is_array($mediaQueries)) {
                                        foreach ($mediaQueries as $k => $v) {
                                            $cssContent = str_replace($k, $v, $cssContent);
                                        }
                                    }
                                }
                                $cssContent = CssContentSanitizer::sanitize($cssContent);
                                if (trim($cssContent) !== '') {
                                    $asset = new InlineAsset([
                                        InlineAsset::TYPE_FIELD => 'style',
                                        InlineAsset::CONTENT_FIELD => $cssContent
                                    ]);
                                    $assetDataItem = new AssetDataItem([
                                        AssetDataItem::GROUP_FIELD => 'htmlAttributes',
                                        AssetDataItem::KEY_FIELD => 'class',
                                        AssetDataItem::VALUE_FIELD => 'builderius-css'
                                    ]);
                                    $asset->addAssetDataItem($assetDataItem);
                                    if (!in_array($asset, $assets)) {
                                        $ownCssAsset = $asset;
                                    }
                                    $this->processedComponents[] = $componentConfig['name'];
                                }
                            }
                            if ($componentsContent = $commit->getContent(BuilderiusTemplateComponentsContentProvider::CONTENT_TYPE)) {
                                if (is_array($componentsContent) && !empty($componentsContent)) {
                                    foreach ($componentsContent as $componentConfig) {
                                        $assets = $this->processComponentAssets($componentConfig, $assets);
                                    }
                                }
                            }
                            if ($ownCssAsset) {
                                $assets[] = $ownCssAsset;
                            }
                        }
                    }
                }
            }
        }

        return $assets;
    }
}