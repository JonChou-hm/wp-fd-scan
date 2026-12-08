<?php

namespace Builderius\Bundle\TemplateBundle\EventListener;

use Builderius\Bundle\ExpressionLanguageBundle\ExpressionLanguage;
use Builderius\Bundle\ModuleBundle\Provider\BuilderiusModulesProviderInterface;
use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;
use Builderius\Bundle\TemplateBundle\Provider\Content\Template\BuilderiusTemplateModulesWithInlineAssetsContentProvider;
use Builderius\Bundle\TemplateBundle\Provider\Template\BuilderiusTemplatesProviderInterface;
use Builderius\Bundle\TemplateBundle\Twig\TemplateDataVarsExtension;
use Builderius\Swoop\Bundle\AssetBundle\Event\InlineAssetsContainingEvent;
use Builderius\Symfony\Component\Templating\EngineInterface;

class ModulesInlineAssetsRegistrationInHookTemplatesPreviewModeEventListener extends AbstractModulesInlineAssetsRegistrationEventListener
{
    public function __construct(
        private string $assetType,
        private BuilderiusTemplatesProviderInterface $builderiusHookTemplatesProvider,
        private BuilderiusRuntimeObjectCache $cache,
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
        $templates = $this->builderiusHookTemplatesProvider->getTemplates();
        if (!empty($templates)) {
            foreach ($templates as $template) {
                $this->cache->set('builderius_hook_template', $template);
                $index = $this->cache->get(
                    sprintf('hook_modules_inline_assets_registration_%d_index', $template->getId())
                );
                if (false === $index) {
                    $index = 0;
                } else {
                    $index = $index + 1;
                }
                $cachedHookArgs = $this->cache->get(sprintf('hook_template_args_%d_%d', $template->getId(), $index));
                $this->cache->set(sprintf('hook_modules_inline_assets_registration_%d_index', $template->getId()), $index);
                if (false !== $cachedHookArgs) {
                    $this->cache->set('hook_template_args', $cachedHookArgs);
                }
                $technologyName = $template->getTechnology();
                if ($branch = $template->getActiveBranch()) {
                    if ($commit = $branch->getActiveCommit()) {
                        if ($modulesAssetsContent = $commit->getContent(BuilderiusTemplateModulesWithInlineAssetsContentProvider::CONTENT_TYPE)) {
                            $config = $commit->getContentConfig();
                            $this->setConfigVersion($config['version']);
                            if (is_array($modulesAssetsContent) && !empty($modulesAssetsContent)) {
                                foreach ($modulesAssetsContent as $moduleName) {
                                    $assets = $this->processModuleAssets($moduleName, $technologyName, $this->assetType, $assets);
                                }
                            }
                        }
                    }
                }
                $this->cache->delete('builderius_hook_template');
            }
        }
        $event->setAssets($assets);
    }
}