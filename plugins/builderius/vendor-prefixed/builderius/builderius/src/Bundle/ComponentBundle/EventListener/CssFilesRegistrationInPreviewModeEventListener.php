<?php

namespace Builderius\Bundle\ComponentBundle\EventListener;

use Builderius\Bundle\ComponentBundle\Helper\ComponentNameHelper;
use Builderius\Bundle\ComponentBundle\Provider\BuilderiusComponentsProviderInterface;
use Builderius\Bundle\TemplateBundle\Event\ConfigContainingEvent;
use Builderius\Bundle\TemplateBundle\Provider\Content\Template\BuilderiusTemplateComponentsContentProvider;
use Builderius\Bundle\TemplateBundle\Provider\Template\BuilderiusTemplateProviderInterface;
use Builderius\Bundle\TemplateBundle\Twig\TemplateDataVarsExtension;
use Builderius\Swoop\Bundle\AssetBundle\Event\AssetsContainingEvent;
use Builderius\Swoop\Bundle\AssetBundle\Model\Style;
use Builderius\Swoop\Bundle\KernelBundle\EventDispatcher\ConditionAwareEventListener;
use Builderius\Symfony\Component\EventDispatcher\EventDispatcherInterface;

class CssFilesRegistrationInPreviewModeEventListener extends ConditionAwareEventListener
{
    private array $processedComponents = [];
    private string $builderiusCssUrl = '';
    private string $builderiusCssPath = '';

    public function __construct(
        private BuilderiusTemplateProviderInterface $builderiusTemplateProvider,
        private BuilderiusComponentsProviderInterface $builderiusComponentsProvider,
        private TemplateDataVarsExtension $twigExtension,
        private EventDispatcherInterface $eventDispatcher,
    ) {
    }

    /**
     * @throws \Exception
     */
    public function beforeAssetsRegistration(AssetsContainingEvent $event): void
    {
        $assets = $event->getAssets();
        $template = $this->builderiusTemplateProvider->getTemplate();
        $uploadDir = wp_upload_dir();
        $this->builderiusCssUrl = $uploadDir['baseurl'] . '/builderius/assets/dev/css';
        $this->builderiusCssPath = $uploadDir['basedir'] . '/builderius/assets/dev/css';
        if ($template) {
            if ($branch = $template->getActiveBranch()) {
                if ($commit = $branch->getActiveCommit()) {
                    if ($componentsContent = $commit->getContent(BuilderiusTemplateComponentsContentProvider::CONTENT_TYPE)) {
                        if (is_array($componentsContent) && !empty($componentsContent)) {
                            foreach ($componentsContent as $componentConfig) {
                                $assets = $this->processComponentCssFile($componentConfig, $assets);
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
    private function processComponentCssFile(array $componentConfig, array $assets): array
    {
        if (isset($componentConfig['name']) && isset($componentConfig['visibilityCondition']) && !in_array($componentConfig['name'], $this->processedComponents)) {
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
                    if ($branch = $component->getActiveBranch()) {
                        if ($commit = $branch->getActiveCommit()) {
                            $ownCssAsset = null;
                            $sanitizedName = str_replace('_', '-', ComponentNameHelper::sanitizeComponentName($component->getName()));
                            $fileName = $sanitizedName . '-component.css';
                            $componentCssUrl = $this->builderiusCssUrl . '/' . $fileName;
                            $componentCssFilePath = $this->builderiusCssPath . '/' . $fileName;
                            if (!file_exists($componentCssFilePath)) {
                                $this->eventDispatcher->dispatch(new ConfigContainingEvent([]), 'builderius_generate_dev_css_assets');
                            }
                            if (filesize($componentCssFilePath) > 0) {
                                $asset = new Style([
                                    Style::HANDLE_FIELD => 'builderius-' . $sanitizedName . '-component',
                                    Style::SOURCE_FIELD => $componentCssUrl,
                                    Style::CATEGORY_FIELD => 'frontend',
                                    Style::VERSION_FIELD => $commit->getName()
                                ]);
                                if (!in_array($asset, $assets)) {
                                    $ownCssAsset = $asset;
                                }
                            }
                            $this->processedComponents[] = $componentConfig['name'];
                            if ($componentsContent = $commit->getContent(BuilderiusTemplateComponentsContentProvider::CONTENT_TYPE)) {
                                if (is_array($componentsContent) && !empty($componentsContent)) {
                                    foreach ($componentsContent as $componentConfig) {
                                        $assets = $this->processComponentCssFile($componentConfig, $assets);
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