<?php

namespace Builderius\Bundle\SettingBundle\EventListener;

use Builderius\Bundle\DeliverableBundle\Model\BuilderiusDeliverableSubModuleInterface;
use Builderius\Bundle\DeliverableBundle\Provider\BuilderiusDeliverableProviderInterface;
use Builderius\Bundle\TemplateBundle\Provider\Content\Template\BuilderiusTemplateCssContentProvider;
use Builderius\Bundle\TemplateBundle\Provider\Content\Template\BuilderiusTemplateMediaQueriesContentProvider;
use Builderius\Bundle\TemplateBundle\Sanitizer\CssContentSanitizer;

class GlobalProdCssAssetCreationListener
{
    public function __construct(
        private BuilderiusDeliverableProviderInterface $deliverableProvider
    ) {
    }

    public function create(): void
    {
        $deliverable = $this->deliverableProvider->getDeliverable();
        if ($deliverable) {
            $gss = $deliverable->getSubModules('global_settings_set', 'html');
            if (!empty($gss)) {
                /** @var BuilderiusDeliverableSubModuleInterface $gss */
                $gss = reset($gss);
                $mediaQueries = $gss->getContent(BuilderiusTemplateMediaQueriesContentProvider::CONTENT_TYPE);
                $globalCss = $gss->getContent(BuilderiusTemplateCssContentProvider::CONTENT_TYPE);
                if (is_array($mediaQueries)) {
                    $globalCss = CssContentSanitizer::compileMediaQueries($globalCss ?? '', $mediaQueries);
                }
                $globalCss = CssContentSanitizer::sanitize($globalCss ?? '');
                $globalCss = CssContentSanitizer::minify($globalCss);
                //if (trim($globalCss) !== '') {
                    $uploadDir = wp_upload_dir();
                    $builderiusCssPath = $uploadDir['basedir'] . '/builderius/assets/prod/css';
                    $globalCssFile = $builderiusCssPath . '/global.css';

                    if (!file_exists($builderiusCssPath)) {
                        wp_mkdir_p($builderiusCssPath);
                    }

                    file_put_contents($globalCssFile, trim($globalCss));

                    @chmod($globalCssFile, 0644);
                //}
            }
        }
    }
}
