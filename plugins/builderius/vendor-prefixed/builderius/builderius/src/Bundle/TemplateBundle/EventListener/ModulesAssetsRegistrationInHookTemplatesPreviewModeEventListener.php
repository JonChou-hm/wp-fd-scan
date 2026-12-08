<?php

namespace Builderius\Bundle\TemplateBundle\EventListener;

use Builderius\Bundle\ExpressionLanguageBundle\ExpressionLanguage;
use Builderius\Bundle\ModuleBundle\Provider\BuilderiusModulesProviderInterface;
use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;
use Builderius\Bundle\TemplateBundle\Provider\Content\Template\BuilderiusTemplateModulesWithAssetsContentProvider;
use Builderius\Bundle\TemplateBundle\Provider\Template\BuilderiusTemplatesProviderInterface;
use Builderius\Bundle\TemplateBundle\Twig\TemplateDataVarsExtension;
use Builderius\Swoop\Bundle\AssetBundle\Event\AssetsContainingEvent;

class ModulesAssetsRegistrationInHookTemplatesPreviewModeEventListener extends AbstractModulesAssetsRegistrationEventListener
{
    public function __construct(
        private BuilderiusTemplatesProviderInterface $builderiusHookTemplatesProvider,
        private BuilderiusRuntimeObjectCache $cache,
        BuilderiusModulesProviderInterface $modulesProvider,
        TemplateDataVarsExtension $twigExtension,
        ExpressionLanguage $expressionLanguage,
    ) {
        $this->modulesProvider = $modulesProvider;
        $this->twigExtension = $twigExtension;
        $this->expressionLanguage = $expressionLanguage;
    }

    /**
     * @throws \Exception
     */
    public function beforeAssetsRegistration(AssetsContainingEvent $event): void
    {
        $assets = $event->getAssets();
        $templates = $this->builderiusHookTemplatesProvider->getTemplates();
        if (!empty($templates)) {
            foreach ($templates as $template) {
                $this->cache->set('builderius_hook_template', $template);
                $index = $this->cache->get(sprintf('hook_modules_assets_registration_%d_index', $template->getId()));
                if (false === $index) {
                    $index = 0;
                } else {
                    $index = $index + 1;
                }
                $cachedHookArgs = $this->cache->get(sprintf('hook_template_args_%d_%d', $template->getId(), $index));
                $this->cache->set(sprintf('hook_modules_assets_registration_%d_index', $template->getId()), $index);
                if (false !== $cachedHookArgs) {
                    $this->cache->set('hook_template_args', $cachedHookArgs);
                }
                $technologyName = $template->getTechnology();
                if ($branch = $template->getActiveBranch()) {
                    if ($commit = $branch->getActiveCommit()) {
                        if ($modulesAssetsContent = $commit->getContent(BuilderiusTemplateModulesWithAssetsContentProvider::CONTENT_TYPE)) {
                            $config = $commit->getContentConfig();
                            $this->setConfigVersion($config['version']);
                            if (is_array($modulesAssetsContent) && !empty($modulesAssetsContent)) {
                                foreach ($modulesAssetsContent as $moduleName) {
                                    $assets = $this->processModuleAssets($moduleName, $technologyName, $assets);
                                }
                            }
                        }
                    }
                }
                $this->cache->delete('builderius_hook_template');
            }
        }
        $event->setAssets($this->processSsr($assets));
    }
}