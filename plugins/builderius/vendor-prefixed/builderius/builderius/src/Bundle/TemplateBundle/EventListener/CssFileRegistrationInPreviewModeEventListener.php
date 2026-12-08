<?php

namespace Builderius\Bundle\TemplateBundle\EventListener;

use Builderius\Bundle\TemplateBundle\Event\ConfigContainingEvent;
use Builderius\Bundle\TemplateBundle\Provider\Template\BuilderiusTemplateProviderInterface;
use Builderius\Swoop\Bundle\AssetBundle\Event\AssetsContainingEvent;
use Builderius\Swoop\Bundle\AssetBundle\Model\Style;
use Builderius\Swoop\Bundle\KernelBundle\EventDispatcher\ConditionAwareEventListener;
use Builderius\Symfony\Component\EventDispatcher\EventDispatcherInterface;

class CssFileRegistrationInPreviewModeEventListener extends ConditionAwareEventListener
{
    private string $builderiusCssUrl = '';
    private string $builderiusCssPath = '';

    public function __construct(
        private BuilderiusTemplateProviderInterface $builderiusTemplateProvider,
        private EventDispatcherInterface $eventDispatcher,
    ) {
    }

    /**
     * @throws \Exception
     */
    public function beforeAssetsRegistration(AssetsContainingEvent $event): void
    {
        $assets = $event->getAssets();
        $uploadDir = wp_upload_dir();
        $this->builderiusCssUrl = $uploadDir['baseurl'] . '/builderius/assets/dev/css';
        $this->builderiusCssPath = $uploadDir['basedir'] . '/builderius/assets/dev/css';
        $template = $this->builderiusTemplateProvider->getTemplate();
        if ($template) {
            if ($branch = $template->getActiveBranch()) {
                if ($commit = $branch->getActiveCommit()) {
                    $sanitizedName = sanitize_title($template->getName());
                    $cssUrl = $this->builderiusCssUrl . '/' . $sanitizedName . '-' . $template->getEntityType() . '.css';
                    $cssPath = $this->builderiusCssPath . '/' . $sanitizedName . '-' . $template->getEntityType() . '.css';
                    if (!file_exists($cssPath)) {
                        $this->eventDispatcher->dispatch(new ConfigContainingEvent([]), 'builderius_generate_prod_css_assets');
                    }
                    if (filesize($cssPath) > 0) {
                        $assets[] = new Style([
                            Style::HANDLE_FIELD => 'builderius-' . $sanitizedName . '-' . $template->getEntityType(),
                            Style::SOURCE_FIELD => $cssUrl,
                            Style::CATEGORY_FIELD => 'frontend',
                            Style::VERSION_FIELD => $commit->getName()
                        ]);
                    }
                }
            }
        }
        $event->setAssets($assets);
    }
}