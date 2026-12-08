<?php

namespace Builderius\Bundle\TemplateBundle\EventListener;

use Builderius\Bundle\ExpressionLanguageBundle\ExpressionLanguage;
use Builderius\Bundle\ModuleBundle\Provider\BuilderiusModulesProviderInterface;
use Builderius\Bundle\TemplateBundle\Factory\BuilderiusTemplateFromPostFactory;
use Builderius\Bundle\TemplateBundle\Provider\Content\Template\BuilderiusTemplateModulesWithInlineAssetsContentProvider;
use Builderius\Bundle\TemplateBundle\Provider\Template\BuilderiusTemplateProviderInterface;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplatePostType;
use Builderius\Bundle\TemplateBundle\Twig\TemplateDataVarsExtension;
use Builderius\Swoop\Bundle\AssetBundle\Event\InlineAssetsContainingEvent;
use Builderius\Symfony\Component\Templating\EngineInterface;

class ModulesInlineAssetsRegistrationInPreviewModeEventListener extends AbstractModulesInlineAssetsRegistrationEventListener
{
    public function __construct(
        private string $assetType,
        private BuilderiusTemplateProviderInterface $builderiusTemplateProvider,
        private BuilderiusTemplateFromPostFactory $builderiusTemplateFromPostFactory,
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
        /** @var \WP_Post $post */
        $post = get_post();
        if ($post && $post->post_type === BuilderiusTemplatePostType::POST_TYPE) {
            $template = $this->builderiusTemplateFromPostFactory->createTemplate($post);
        } else {
            $template = $this->builderiusTemplateProvider->getTemplate();
        }
        if ($template) {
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
        }
        $event->setAssets($assets);
    }
}