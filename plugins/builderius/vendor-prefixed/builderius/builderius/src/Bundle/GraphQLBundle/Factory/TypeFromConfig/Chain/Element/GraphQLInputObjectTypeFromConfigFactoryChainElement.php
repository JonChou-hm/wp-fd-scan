<?php

namespace Builderius\Bundle\GraphQLBundle\Factory\TypeFromConfig\Chain\Element;

use Builderius\Bundle\GraphQLBundle\Config\AbstractGraphQLTypeConfig;
use Builderius\Bundle\GraphQLBundle\Config\GraphQLInputObjectTypeConfig;
use Builderius\Bundle\GraphQLBundle\Config\GraphQLInputObjectTypeConfigInterface;
use Builderius\Bundle\GraphQLBundle\Config\GraphQLTypeConfigInterface;
use Builderius\Bundle\GraphQLBundle\Provider\Type\GraphQLTypesProviderInterface;
use Builderius\Bundle\GraphQLBundle\Type\RootTypeInterface;
use Builderius\GraphQL\Type\Definition\InputObjectType;
use Builderius\GraphQL\Type\Definition\Type;

class GraphQLInputObjectTypeFromConfigFactoryChainElement extends AbstractGraphQLObjectTypeFromConfigFactoryChainElement
{
    private GraphQLTypesProviderInterface $typesProvider;

    public function setTypesProvider(GraphQLTypesProviderInterface $typesProvider): static
    {
        $this->typesProvider = $typesProvider;

        return $this;
    }

    public function isApplicable(GraphQLTypeConfigInterface $config): bool
    {
        return $config instanceof GraphQLInputObjectTypeConfigInterface && !$config instanceof RootTypeInterface;
    }

    /**
     * @inheritDoc
     */
    public function create(GraphQLTypeConfigInterface $config, array $dependsOnTypes = []): ?Type
    {
        /** @var GraphQLInputObjectTypeConfigInterface $config */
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
            GraphQLInputObjectTypeConfig::INTERFACES_FIELD => function() use ($interfaceConfigs, $typesProvider) {
                $interfaceTypes = [];
                foreach ($interfaceConfigs as $interfaceConfig) {
                    $interfaceTypes[] = $typesProvider->getType($interfaceConfig->getName());
                }

                return $interfaceTypes;
            },
            GraphQLInputObjectTypeConfig::FIELDS_FIELD =>  function() use ($config, $fields, $interfaceConfigs, $dependsOnTypes){
                return $this->generateFields(
                    $config->getName(),
                    $fields,
                    $interfaceConfigs,
                    $dependsOnTypes
                );
            }
        ];

        return new InputObjectType($params);
    }
}