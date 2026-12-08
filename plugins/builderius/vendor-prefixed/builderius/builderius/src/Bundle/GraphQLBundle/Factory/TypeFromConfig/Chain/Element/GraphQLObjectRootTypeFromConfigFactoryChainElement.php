<?php

namespace Builderius\Bundle\GraphQLBundle\Factory\TypeFromConfig\Chain\Element;

use Builderius\Bundle\GraphQLBundle\Config\AbstractGraphQLTypeConfig;
use Builderius\Bundle\GraphQLBundle\Config\GraphQLObjectRootTypeConfig;
use Builderius\Bundle\GraphQLBundle\Config\GraphQLObjectRootTypeConfigInterface;
use Builderius\Bundle\GraphQLBundle\Config\GraphQLObjectTypeConfig;
use Builderius\Bundle\GraphQLBundle\Config\GraphQLObjectTypeConfigInterface;
use Builderius\Bundle\GraphQLBundle\Config\GraphQLTypeConfigInterface;
use Builderius\Bundle\GraphQLBundle\Provider\Type\GraphQLTypesProviderInterface;
use Builderius\Bundle\GraphQLBundle\Type\ObjectRootType;
use Builderius\Bundle\GraphQLBundle\Type\RootTypeInterface;
use Builderius\GraphQL\Type\Definition\Type;

class GraphQLObjectRootTypeFromConfigFactoryChainElement extends AbstractGraphQLObjectTypeFromConfigFactoryChainElement
{
    private GraphQLTypesProviderInterface $typesProvider;

    public function setTypesProvider(GraphQLTypesProviderInterface $typesProvider): static
    {
        $this->typesProvider = $typesProvider;

        return $this;
    }

    public function isApplicable(GraphQLTypeConfigInterface $config): bool
    {
        return $config instanceof GraphQLObjectTypeConfigInterface && $config instanceof RootTypeInterface;
    }

    /**
     * @inheritDoc
     */
    public function create(GraphQLTypeConfigInterface $config, array $dependsOnTypes = []): ?Type
    {
        /** @var GraphQLObjectRootTypeConfigInterface $config */
        $interfaceConfigs = $config->getInterfaces();
        $typesProvider = $this->typesProvider;
        $fields = $config->getFields();
        foreach ($interfaceConfigs as $interfaceConfig) {
            $interfaceFields = $interfaceConfig->getFields();
            foreach ($interfaceFields as $interfaceField) {
                if (!in_array($interfaceField, $fields)) {
                    $fields[$interfaceField->getName()] = $interfaceField;
                }
            }
        }
        $params = [
            AbstractGraphQLTypeConfig::NAME_FIELD => $config->getName(),
            AbstractGraphQLTypeConfig::DESCRIPTION_FIELD => $config->getDescription(),
            GraphQLObjectTypeConfig::INTERFACES_FIELD => function() use ($interfaceConfigs, $typesProvider) {
                $interfaceTypes = [];
                foreach ($interfaceConfigs as $interfaceConfig) {
                    $interfaceTypes[] = $typesProvider->getType($interfaceConfig->getName());
                }

                return $interfaceTypes;
            },
            GraphQLObjectTypeConfig::FIELDS_FIELD =>
                function() use ($config, $fields, $interfaceConfigs, $dependsOnTypes) {
                return $this->generateFields(
                    $config->getName(),
                    $fields,
                    $interfaceConfigs,
                    $dependsOnTypes
                );
            },
            GraphQLObjectRootTypeConfig::ROOT_DATA_PROVIDER => $config->getRootDataProvider()

        ];

        return new ObjectRootType($params);
    }
}