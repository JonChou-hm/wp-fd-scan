<?php

namespace Builderius\Bundle\TemplateBundle\EventListener;

use Builderius\Bundle\ExpressionLanguageBundle\ExpressionLanguage;
use Builderius\Bundle\ModuleBundle\Provider\BuilderiusModulesProviderInterface;
use Builderius\Bundle\TemplateBundle\Provider\Content\Template\BuilderiusTemplateModulesWithInlineAssetsContentProvider;
use Builderius\Bundle\TemplateBundle\Provider\DeliverableTemplateSubModule\DeliverableTemplateSubModuleProviderInterface;
use Builderius\Bundle\TemplateBundle\Twig\TemplateDataVarsExtension;
use Builderius\Swoop\Bundle\AssetBundle\Event\InlineAssetsContainingEvent;
use Builderius\Symfony\Component\Templating\EngineInterface;

class ModulesInlineAssetsRegistrationInFrontendModeEventListener extends AbstractModulesInlineAssetsRegistrationEventListener
{
    public function __construct(
        private string $assetType,
        private DeliverableTemplateSubModuleProviderInterface $dtsmProvider,
        BuilderiusModulesProviderInterface $modulesProvider,
        TemplateDataVarsExtension $twigExtension,
        ExpressionLanguage $expressionLanguage,
        EngineInterface $templatingEngine
    ) {
        $this->modulesProvider = $modulesProvider;
        $this->twigExtension = $twigExtension;
        $this->expressionLanguage = $expressionLanguage;
        $this->templatingEngine = $templatingEngine;
    }

    /**
     * @throws \Exception
     */
    public function beforeAssetsRegistration(InlineAssetsContainingEvent $event): void
    {
        $assets = $event->getAssets();
        $templateSubModule = $this->dtsmProvider->getTemplateSubModule();
        if ($templateSubModule) {
            if ($modulesAssetsContent = $templateSubModule->getContent(BuilderiusTemplateModulesWithInlineAssetsContentProvider::CONTENT_TYPE)) {
                if (is_array($modulesAssetsContent) && !empty($modulesAssetsContent)) {
                    $config = $templateSubModule->getContentConfig();
                    $this->setConfigVersion($config['version']);
                    $technologyName = $templateSubModule->getTechnology();
                    foreach ($modulesAssetsContent as $moduleName) {
                        $assets = $this->processModuleAssets($moduleName, $technologyName, $this->assetType, $assets);
                    }
                }
            }
        }
        $event->setAssets($assets);
    }
}