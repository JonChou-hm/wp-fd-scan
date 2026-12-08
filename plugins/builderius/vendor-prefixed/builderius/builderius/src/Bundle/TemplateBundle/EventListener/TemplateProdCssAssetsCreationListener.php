<?php

namespace Builderius\Bundle\TemplateBundle\EventListener;

use Builderius\Bundle\DeliverableBundle\Provider\BuilderiusDeliverableProviderInterface;
use Builderius\Bundle\TemplateBundle\Provider\Content\Template\BuilderiusTemplateCssContentProvider;
use Builderius\Bundle\TemplateBundle\Provider\Content\Template\BuilderiusTemplateMediaQueriesContentProvider;
use Builderius\Bundle\TemplateBundle\Sanitizer\CssContentSanitizer;

class TemplateProdCssAssetsCreationListener
{

    public function __construct(
        private BuilderiusDeliverableProviderInterface $deliverableProvider
    ) {
    }

    public function create(): void
    {
        $deliverable = $this->deliverableProvider->getDeliverable();
        if ($deliverable) {
            $gssAll = $deliverable->getSubModules('global_settings_set', 'html');
            // No settings sub-module means no media queries to substitute — it used to
            // mean a fatal instead, because $gssAll was left as the empty array.
            $gssAll = empty($gssAll) ? null : reset($gssAll);
            $mediaQueries = $gssAll
                ? $gssAll->getContent(BuilderiusTemplateMediaQueriesContentProvider::CONTENT_TYPE)
                : null;
            $templates = [];
            foreach ($deliverable->getSubModules(null, 'html') as $dsm) {
                if ($dsm->getEntityType() !== 'component' && $dsm->getEntityType() !== 'global_settings_set') {
                    $templates[] = $dsm;
                }
            }
            if (!empty($templates)) {
                $uploadDir = wp_upload_dir();
                $builderiusCssPath = $uploadDir['basedir'] . '/builderius/assets/prod/css';
                foreach ($templates as $template) {
                    $templateCss = $template->getContent(BuilderiusTemplateCssContentProvider::CONTENT_TYPE);
                    if (is_array($mediaQueries)) {
                        $templateCss = CssContentSanitizer::compileMediaQueries($templateCss ?? '', $mediaQueries);
                    }
                    $templateCss = CssContentSanitizer::sanitize($templateCss ?? '');
                    $templateCss = CssContentSanitizer::minify($templateCss);
                    //if (trim($templateCss) !== '') {
                        $fileName = sanitize_title($template->getName()) . '-' . $template->getEntityType() . '.css';

                        $templateCssFile = $builderiusCssPath . '/' . $fileName;
                        if (!file_exists($builderiusCssPath)) {
                            wp_mkdir_p($builderiusCssPath);
                        }

                        file_put_contents($templateCssFile, trim($templateCss));

                        @chmod($templateCssFile, 0644);
                    //}
                }
            }
        }
    }
}
