<?php

namespace Builderius\Bundle\GraphQLBundle\Factory\TypeFromConfig\Chain\Element;

use Builderius\Bundle\GraphQLBundle\Config\AbstractGraphQLTypeConfig;
use Builderius\Bundle\GraphQLBundle\Config\GraphQLEnumTypeConfig;
use Builderius\Bundle\GraphQLBundle\Config\GraphQLEnumTypeConfigInterface;
use Builderius\Bundle\GraphQLBundle\Config\GraphQLEnumValueConfig;
use Builderius\Bundle\GraphQLBundle\Config\GraphQLEnumValueConfigInterface;
use Builderius\Bundle\GraphQLBundle\Config\GraphQLTypeConfigInterface;
use Builderius\GraphQL\Type\Definition\EnumType;
use Builderius\GraphQL\Type\Definition\Type;

class GraphQLEnumTypeFromConfigFactoryChainElement extends AbstractGraphQLTypeFromConfigFactoryChainElement
{
    public function isApplicable(GraphQLTypeConfigInterface $config): bool
    {
        return $config instanceof GraphQLEnumTypeConfigInterface;
    }

    /**
     * @inheritDoc
     */
    public function create(GraphQLTypeConfigInterface $config, array $dependsOnTypes = []): ?Type
    {
        /** @var GraphQLEnumTypeConfigInterface $config */
        $params = [
            AbstractGraphQLTypeConfig::NAME_FIELD => $config->getName(),
            AbstractGraphQLTypeConfig::DESCRIPTION_FIELD => $config->getDescription(),
            GraphQLEnumTypeConfig::VALUES_FIELD => $this->generateValues($config->getValues())
        ];

        return new EnumType($params);
    }

    /**
     * @param GraphQLEnumValueConfigInterface[] $values
     */
    protected function generateValues(array $values): array
    {
        $params = [];
        foreach ($values as $value) {
            $params[$value->getName()] = [
                GraphQLEnumValueConfig::DESCRIPTION_FIELD => $value->getDescription(),
                GraphQLEnumValueConfig::VALUE_FIELD => $value->getValue()
            ];
        }

        return $params;
    }
}