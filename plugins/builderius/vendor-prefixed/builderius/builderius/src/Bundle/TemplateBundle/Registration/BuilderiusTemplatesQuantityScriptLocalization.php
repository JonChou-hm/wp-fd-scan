<?php

namespace Builderius\Bundle\TemplateBundle\Registration;

use Builderius\Bundle\BuilderBundle\Registration\AbstractBuilderiusBuilderScriptLocalization;
use Builderius\Bundle\TemplateBundle\Provider\TemplatePosts\BuilderiusTemplatePostsProviderInterface;

class BuilderiusTemplatesQuantityScriptLocalization extends AbstractBuilderiusBuilderScriptLocalization
{
    const PROPERTY_NAME = 'templatesQuantity';

    public function __construct(
        private BuilderiusTemplatePostsProviderInterface $templatePostsProvider
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getPropertyData()
    {
        return count($this->templatePostsProvider->getTemplatePosts());
    }
}
