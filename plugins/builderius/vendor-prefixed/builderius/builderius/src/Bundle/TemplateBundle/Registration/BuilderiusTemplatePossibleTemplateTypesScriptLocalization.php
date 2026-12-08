<?php

namespace Builderius\Bundle\TemplateBundle\Registration;

use Builderius\Bundle\BuilderBundle\Registration\AbstractBuilderiusBuilderScriptLocalization;
use Builderius\Bundle\TemplateBundle\Model\BuilderiusTemplateTypeInterface;
use Builderius\Bundle\TemplateBundle\Model\BuilderiusTemplateType;
use Builderius\Bundle\TemplateBundle\Provider\TemplateType\BuilderiusTemplateTypesProviderInterface;

class BuilderiusTemplatePossibleTemplateTypesScriptLocalization extends AbstractBuilderiusBuilderScriptLocalization
{
    const PROPERTY_NAME = 'possibleTemplateTypes';

    public function __construct(
        private BuilderiusTemplateTypesProviderInterface $templateTypesProvider
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getPropertyData()
    {
        $result = [];
        foreach ($this->templateTypesProvider->getTypes() as $type) {
            $result[$type->getName()] = $this->convertType($type);
        }
        
        return $result;
    }

    private function convertType(BuilderiusTemplateTypeInterface $type): array
    {
        return [
            BuilderiusTemplateType::NAME_FIELD => $type->getName(),
            BuilderiusTemplateType::LABEL_FIELD => __($type->getLabel(), 'builderius')
        ];
    }
}
