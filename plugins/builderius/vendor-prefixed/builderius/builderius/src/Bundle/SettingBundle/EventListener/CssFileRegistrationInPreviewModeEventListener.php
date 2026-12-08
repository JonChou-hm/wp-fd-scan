<?php

namespace Builderius\Bundle\SettingBundle\EventListener;

use Builderius\Bundle\SettingBundle\Factory\BuilderiusGlobalSettingsSetFromPostFactory;
use Builderius\Bundle\SettingBundle\Registration\BuilderiusGlobalSettingsSetPostType;
use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;
use Builderius\Bundle\TemplateBundle\Event\ConfigContainingEvent;
use Builderius\Bundle\TemplateBundle\Provider\Template\BuilderiusTemplateProviderInterface;
use Builderius\Bundle\TemplateBundle\Provider\Template\BuilderiusTemplatesProviderInterface;
use Builderius\Swoop\Bundle\AssetBundle\Event\AssetsContainingEvent;
use Builderius\Swoop\Bundle\AssetBundle\Model\Style;
use Builderius\Swoop\Bundle\KernelBundle\EventDispatcher\ConditionAwareEventListener;
use Builderius\Symfony\Component\EventDispatcher\EventDispatcherInterface;

class CssFileRegistrationInPreviewModeEventListener extends ConditionAwareEventListener
{
    private string $builderiusCssUrl = '';

    public function __construct(
        private BuilderiusTemplateProviderInterface $builderiusTemplateProvider,
        private BuilderiusTemplatesProviderInterface $builderiusHookTemplatesProvider,
        private EventDispatcherInterface $eventDispatcher,
        private BuilderiusGlobalSettingsSetFromPostFactory $globalSettingsSetFromPostFactory,
        private \WP_Query $wpQuery,
        private BuilderiusRuntimeObjectCache $builderiusCache,
    ) {
    }

    /**
     * @param AssetsContainingEvent $event
     * @throws \Exception
     */
    public function beforeAssetsRegistration(AssetsContainingEvent $event)
    {
        $assets = $event->getAssets();
        $uploadDir = wp_upload_dir();
        $this->builderiusCssUrl = $uploadDir['baseurl'] . '/builderius/assets/dev/css';
        $builderiusCssFilePath = $uploadDir['basedir'] . '/builderius/assets/dev/css/global.css';
        $template = $this->builderiusTemplateProvider->getTemplate();
        if (!$template) {
            $hookTemplates = $this->builderiusHookTemplatesProvider->getTemplates();
            if (!empty($hookTemplates)) {
                $template = reset($hookTemplates);
            }
        }
        if ($template) {
            if (!file_exists($builderiusCssFilePath)) {
                $this->eventDispatcher->dispatch(new ConfigContainingEvent([]), 'builderius_generate_dev_css_assets');
            }
            if (filesize($builderiusCssFilePath) > 0) {
                $technologyName = $template->getTechnology();
                $posts = $this->builderiusCache->get(sprintf('builderius_gss_posts_%s', $technologyName));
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
                    $this->builderiusCache->set(sprintf('builderius_gss_posts_%s', $technologyName), $posts);
                }
                if (!empty($posts)) {
                    $post = reset($posts);
                    $gss = $this->globalSettingsSetFromPostFactory->createGlobalSettingsSet($post);
                    if (!empty($gss)) {
                        $activeBranch = $gss->getActiveBranch();
                        if ($activeBranch) {
                            $activeCommit = $activeBranch->getActiveCommit();
                            if ($activeCommit) {
                                $cssUrl = $this->builderiusCssUrl . '/global.css';
                                $assets[] = new Style([
                                    Style::HANDLE_FIELD => 'builderius-global',
                                    Style::SOURCE_FIELD => $cssUrl,
                                    Style::CATEGORY_FIELD => 'frontend',
                                    Style::VERSION_FIELD => $activeCommit->getName()
                                ]);
                            }
                        }
                    }
                }
            }
        }

        $event->setAssets($assets);
    }
}