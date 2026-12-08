<?php

namespace Builderius\Bundle\BuilderBundle\Registration;

use Builderius\Swoop\Bundle\PostBundle\Url\UrlGeneratorInterface;

class BuilderiusEditUrlScriptLocalization extends AbstractBuilderiusBuilderScriptLocalization
{
    const PROPERTY_NAME = 'editUrl';

    public function __construct(private UrlGeneratorInterface $urlGenerator)
    {
    }
    
    /**
     * @inheritDoc
     */
    public function getPropertyData()
    {
        return $this->urlGenerator->generate();
    }
}
