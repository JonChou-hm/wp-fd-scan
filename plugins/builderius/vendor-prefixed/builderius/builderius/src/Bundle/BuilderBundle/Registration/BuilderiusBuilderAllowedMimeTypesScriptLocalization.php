<?php

namespace Builderius\Bundle\BuilderBundle\Registration;

use Builderius\Swoop\Bundle\MediaBundle\Registry\MimeTypesRegistryInterface;

class BuilderiusBuilderAllowedMimeTypesScriptLocalization extends AbstractBuilderiusBuilderScriptLocalization
{
    const PROPERTY_NAME = 'allowedMimeTypes';

    public function __construct(private MimeTypesRegistryInterface $mimeTypesRegistry)
    {
    }

    /**
     * @inheritDoc
     */
    public function getPropertyData()
    {
        $data = [];
        foreach ($this->mimeTypesRegistry->getMimeTypes() as $mimeType) {
            $data[$mimeType->getExtension()] = $mimeType->getMimeType();
        }
        
        return $data;
    }
}
