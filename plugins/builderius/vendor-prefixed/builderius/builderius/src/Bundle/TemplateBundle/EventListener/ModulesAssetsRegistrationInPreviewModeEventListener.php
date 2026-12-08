<?php

namespace Builderius\Bundle\TemplateBundle\EventListener;

use Builderius\Bundle\ExpressionLanguageBundle\ExpressionLanguage;
use Builderius\Bundle\ModuleBundle\Provider\BuilderiusModulesProviderInterface;
use Builderius\Bundle\TemplateBundle\Factory\BuilderiusTemplateFromPostFactory;
use Builderius\Bundle\TemplateBundle\Provider\Content\Template\BuilderiusTemplateModulesWithAssetsContentProvider;
use Builderius\Bundle\TemplateBundle\Provider\Template\BuilderiusTemplateProviderInterface;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplatePostType;
use Builderius\Bundle\TemplateBundle\Twig\TemplateDataVarsExtension;
use Builderius\Swoop\Bundle\AssetBundle\Event\AssetsContainingEvent;

class ModulesAssetsRegistrationInPreviewModeEventListener extends AbstractModulesAssetsRegistrationEventListener
{
    public function __construct(
        private BuilderiusTemplateProviderInterface $builderiusTemplateProvider,
        private BuilderiusTemplateFromPostFactory $builderiusTemplateFromPostFactory,
        BuilderiusModulesProviderInterface $modulesProvider,
        TemplateDataVarsExtension $twigExtension,
        ExpressionLanguage $expressionLanguage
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
        }
        $event->setAssets($this->processSsr($assets));
    }
}