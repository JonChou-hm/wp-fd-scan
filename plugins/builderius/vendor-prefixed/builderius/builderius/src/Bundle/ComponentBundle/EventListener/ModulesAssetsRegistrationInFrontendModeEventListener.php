<?php

namespace Builderius\Bundle\ComponentBundle\EventListener;

use Builderius\Bundle\ComponentBundle\Provider\DeliverableComponentSubModule\DeliverableComponentSubModuleProviderInterface;
use Builderius\Bundle\ComponentBundle\Twig\ComponentExtension;
use Builderius\Bundle\ExpressionLanguageBundle\ExpressionLanguage;
use Builderius\Bundle\ModuleBundle\Provider\BuilderiusModulesProviderInterface;
use Builderius\Bundle\TemplateBundle\Provider\Content\Template\BuilderiusTemplateComponentsContentProvider;
use Builderius\Bundle\TemplateBundle\Provider\Content\Template\BuilderiusTemplateModulesWithAssetsContentProvider;
use Builderius\Bundle\TemplateBundle\Provider\DeliverableTemplateSubModule\DeliverableTemplateSubModuleProviderInterface;
use Builderius\Bundle\TemplateBundle\Twig\TemplateDataVarsExtension;
use Builderius\Swoop\Bundle\AssetBundle\Event\AssetsContainingEvent;

class ModulesAssetsRegistrationInFrontendModeEventListener extends AbstractComponentModulesAssetsRegistrationEventListener
{
    private array $processedComponents = [];

    public function __construct(
        private DeliverableTemplateSubModuleProviderInterface $dtsmProvider,
        private DeliverableComponentSubModuleProviderInterface $dcsmProvider,
        private TemplateDataVarsExtension $twigTemplateExtension,
        protected BuilderiusModulesProviderInterface $modulesProvider,
        protected ComponentExtension $twigComponentExtension,
        protected ExpressionLanguage $expressionLanguage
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
        if ($templateSubModule) {
            if ($componentsContent = $templateSubModule->getContent(
                BuilderiusTemplateComponentsContentProvider::CONTENT_TYPE
            )) {
                if (is_array($componentsContent) && !empty($componentsContent)) {
                    foreach ($componentsContent as $componentConfig) {
                        $assets = $this->processComponentModulesAssets($componentConfig, $assets);
                    }
                }
            }
        }
        $event->setAssets($this->processSsr($assets));
    }

    private function processComponentModulesAssets(array $componentConfig, array $assets): array
    {
        if (isset($componentConfig['name']) && isset($componentConfig['visibilityCondition'])) {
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
                    $technologyName = $componentSubModule->getTechnology();
                    if ($modulesAssetsContent = $componentSubModule->getContent(
                        BuilderiusTemplateModulesWithAssetsContentProvider::CONTENT_TYPE
                    )) {
                        if (is_array($modulesAssetsContent) && !empty($modulesAssetsContent)) {
                            $config = $componentSubModule->getContentConfig();
                            $this->setConfigVersion($config['version']);
                            foreach ($modulesAssetsContent as $moduleName) {
                                $assets = $this->processModuleAssets(
                                    $moduleName,
                                    $componentConfig['name'],
                                    $componentConfig['properties'] ?? [],
                                    $technologyName,
                                    $assets
                                );
                            }
                        }
                        $this->processedComponents[] = $componentConfig['name'];
                    }
                    if ($componentsContent = $componentSubModule->getContent(
                        BuilderiusTemplateComponentsContentProvider::CONTENT_TYPE
                    )) {
                        if (is_array($componentsContent) && !empty($componentsContent)) {
                            foreach ($componentsContent as $componentConfig) {
                                $assets = $this->processComponentModulesAssets($componentConfig, $assets);
                            }
                        }
                    }
                }
            }
        }

        return $assets;
    }
}