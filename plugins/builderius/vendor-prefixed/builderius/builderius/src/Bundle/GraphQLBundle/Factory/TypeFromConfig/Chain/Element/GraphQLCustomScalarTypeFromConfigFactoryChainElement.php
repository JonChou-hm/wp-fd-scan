<?php

namespace Builderius\Bundle\GraphQLBundle\Factory\TypeFromConfig\Chain\Element;

use Builderius\Bundle\GraphQLBundle\Config\GraphQLCustomScalarTypeConfigInterface;
use Builderius\Bundle\GraphQLBundle\Config\GraphQLTypeConfigInterface;
use Builderius\GraphQL\Type\Definition\Type;

class GraphQLCustomScalarTypeFromConfigFactoryChainElement extends AbstractGraphQLTypeFromConfigFactoryChainElement
{
    public function isApplicable(GraphQLTypeConfigInterface $config): bool
    {
        return $config instanceof GraphQLCustomScalarTypeConfigInterface;
    }

    /**
     * @inheritDoc
     */
    public function create(GraphQLTypeConfigInterface $config, array $dependsOnTypes = []): ?Type
    {
        // TODO: Implement create() method.
        return null;
    }
}