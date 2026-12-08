<?php

namespace Builderius\Bundle\ComponentBundle\EventListener;

use Builderius\Bundle\ComponentBundle\Helper\ComponentNameHelper;
use Builderius\Bundle\DeliverableBundle\Provider\BuilderiusDeliverableProviderInterface;
use Builderius\Bundle\TemplateBundle\Provider\Content\Template\BuilderiusTemplateCssContentProvider;
use Builderius\Bundle\TemplateBundle\Provider\Content\Template\BuilderiusTemplateMediaQueriesContentProvider;
use Builderius\Bundle\TemplateBundle\Sanitizer\CssContentSanitizer;

class ComponentProdCssAssetsCreationListener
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
            $components = $deliverable->getSubModules('component', 'html');
            if (!empty($components)) {
                $uploadDir = wp_upload_dir();
                $builderiusCssPath = $uploadDir['basedir'] . '/builderius/assets/prod/css';
                foreach ($components as $component) {
                    $componentCss = $component->getContent(BuilderiusTemplateCssContentProvider::CONTENT_TYPE);
                    if (is_array($mediaQueries)) {
                        foreach ($mediaQueries as $k => $v) {
                            $componentCss = str_replace($k, $v, $componentCss);
                        }
                    }
                    $componentCss = CssContentSanitizer::sanitize($componentCss ?? '');
                    $componentCss = CssContentSanitizer::minify($componentCss);
                    //if (trim($componentCss) !== '') {
                        $fileName = str_replace('_', '-', ComponentNameHelper::sanitizeComponentName($component->getName())) . '-component.css';

                        $componentCssFile = $builderiusCssPath . '/' . $fileName;
                        if (!file_exists($builderiusCssPath)) {
                            wp_mkdir_p($builderiusCssPath);
                        }

                        file_put_contents($componentCssFile, trim($componentCss));

                        @chmod($componentCssFile, 0644);
                    //}
                }
            }
        }
    }
}
