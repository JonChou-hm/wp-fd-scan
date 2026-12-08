<?php

namespace Builderius\Bundle\TemplateBundle\GraphQL\TypeConfig;

use Builderius\Bundle\GraphQLBundle\Config\GraphQLEnumTypeConfig;
use Builderius\Bundle\GraphQLBundle\Config\GraphQLEnumValueConfig;
use Builderius\Bundle\TemplateBundle\Provider\TemplateType\BuilderiusTemplateTypesProviderInterface;

class TemplateTypeTypeConfig extends GraphQLEnumTypeConfig
{
    const NAME = 'BuilderiusTemplateTypeType';

    private BuilderiusTemplateTypesProviderInterface $templateTypesProvider;

    public function setTemplateTypesProvider(BuilderiusTemplateTypesProviderInterface $templateTypesProvider): static
    {
        $this->templateTypesProvider = $templateTypesProvider;

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function getName(): string
    {
        return self::NAME;
    }

    /**
     * @inheritDoc
     */
    public function getValues(): array
    {
        $values = [];
        foreach ($this->templateTypesProvider->getTypes() as $type) {
            $values[] = new GraphQLEnumValueConfig([
                GraphQLEnumValueConfig::NAME_FIELD => $type->getName(),
                GraphQLEnumValueConfig::VALUE_FIELD => $type->getName()
            ]);
        }

        return $values;
    }
}