<?php

namespace Builderius\Bundle\ComponentBundle\EventListener;

use Builderius\Bundle\ComponentBundle\Helper\ComponentNameHelper;
use Builderius\Bundle\ComponentBundle\Provider\DeliverableComponentSubModule\DeliverableComponentSubModuleProviderInterface;
use Builderius\Bundle\DeliverableBundle\Provider\BuilderiusDeliverableProviderInterface;
use Builderius\Bundle\TemplateBundle\Event\ConfigContainingEvent;
use Builderius\Bundle\TemplateBundle\Provider\Content\Template\BuilderiusTemplateComponentsContentProvider;
use Builderius\Bundle\TemplateBundle\Provider\DeliverableTemplateSubModule\DeliverableTemplateSubModuleProviderInterface;
use Builderius\Bundle\TemplateBundle\Twig\TemplateDataVarsExtension;
use Builderius\Swoop\Bundle\AssetBundle\Event\AssetsContainingEvent;
use Builderius\Swoop\Bundle\AssetBundle\Model\Style;
use Builderius\Swoop\Bundle\KernelBundle\EventDispatcher\ConditionAwareEventListener;
use Builderius\Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Builderius\Bundle\DeliverableBundle\Helper\DeliverableAssetVersion;

class CssFilesRegistrationInFrontendModeEventListener extends ConditionAwareEventListener
{
    private array $processedComponents = [];

    private string $builderiusCssUrl = '';
    private string $builderiusCssPath = '';

    public function __construct(
        private BuilderiusDeliverableProviderInterface $deliverableProvider,
        private DeliverableTemplateSubModuleProviderInterface $dtsmProvider,
        private DeliverableComponentSubModuleProviderInterface $dcsmProvider,
        private TemplateDataVarsExtension $twigTemplateExtension,
        private EventDispatcherInterface $eventDispatcher,
    ) {
    }

    /**
     * @param AssetsContainingEvent $event
     * @throws \Exception
     */
    public function beforeAssetsRegistration(AssetsContainingEvent $event)
    {
        $assets = $event->getAssets();
        $templateSubModule = $this->dtsmProvider->getTemplateSubModule();
        $release = $this->deliverableProvider->getDeliverable();
        $uploadDir = wp_upload_dir();
        $this->builderiusCssUrl = $uploadDir['baseurl'] . '/builderius/assets/prod/css';
        $this->builderiusCssPath = $uploadDir['basedir'] . '/builderius/assets/prod/css';
        if ($templateSubModule) {
            if ($componentsContent = $templateSubModule->getContent(
                BuilderiusTemplateComponentsContentProvider::CONTENT_TYPE
            )) {
                if (is_array($componentsContent) && !empty($componentsContent)) {
                    foreach ($componentsContent as $componentConfig) {
                        // The release rather than a version string: each
                        // component's file is hashed on its own, one floor down.
                        $assets = $this->processComponentCssFile(
                            $componentConfig,
                            $assets,
                            $release
                        );
                    }
                }
            }
        }
        $event->setAssets($assets);
    }

    private function processComponentCssFile(array $componentConfig, array $assets, $release): array
    {
        if (isset($componentConfig['name']) && isset($componentConfig['visibilityCondition']) && !in_array($componentConfig['name'], $this->processedComponents)) {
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
            $condResult = $this->twigTemplateExtension->evaluateVisibilityCondition($componentConfig['visibilityCondition']);
            if (true === $condResult) {
                $componentSubModule = $this->dcsmProvider->getComponentSubModule($componentConfig['name']);
                if ($componentSubModule) {
                    $ownCssAsset = null;
                    $sanitizedName = str_replace('_', '-', ComponentNameHelper::sanitizeComponentName($componentSubModule->getName()));
                    $fileName = $sanitizedName . '-component.css';
                    $componentCssUrl = $this->builderiusCssUrl . '/' . $fileName;
                    $componentCssFilePath = $this->builderiusCssPath . '/' . $fileName;
                    if (!file_exists($componentCssFilePath)) {
                        $this->eventDispatcher->dispatch(new ConfigContainingEvent([]), 'builderius_generate_prod_css_assets');
                    }
                    if (filesize($componentCssFilePath) > 0) {
                        $asset = new Style([
                            Style::HANDLE_FIELD => 'builderius-' . $sanitizedName . '-component',
                            Style::SOURCE_FIELD => $componentCssUrl,
                            Style::CATEGORY_FIELD => 'frontend',
                            Style::VERSION_FIELD => DeliverableAssetVersion::forFile($release, $componentCssFilePath)
                        ]);
                        if (!in_array($asset, $assets)) {
                            $ownCssAsset = $asset;
                        }
                    }
                    $this->processedComponents[] = $componentConfig['name'];
                    if ($componentsContent = $componentSubModule->getContent(
                        BuilderiusTemplateComponentsContentProvider::CONTENT_TYPE
                    )) {
                        if (is_array($componentsContent) && !empty($componentsContent)) {
                            foreach ($componentsContent as $componentConfig) {
                                $assets = $this->processComponentCssFile($componentConfig, $assets, $release);
                            }
                        }
                    }
                    if ($ownCssAsset) {
                        $assets[] = $ownCssAsset;
                    }
                }
            }
        }

        return $assets;
    }
}