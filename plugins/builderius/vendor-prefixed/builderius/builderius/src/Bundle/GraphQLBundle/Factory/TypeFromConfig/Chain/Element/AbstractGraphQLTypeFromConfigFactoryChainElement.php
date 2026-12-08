<?php

namespace Builderius\Bundle\GraphQLBundle\Factory\TypeFromConfig\Chain\Element;

use Builderius\Bundle\GraphQLBundle\Config\GraphQLTypeConfigInterface;
use Builderius\Bundle\GraphQLBundle\Factory\TypeFromConfig\GraphQLTypeFromConfigFactoryInterface;
use Builderius\GraphQL\Type\Definition\Type;

abstract class AbstractGraphQLTypeFromConfigFactoryChainElement implements
    GraphQLTypeFromConfigFactoryInterface,
    GraphQLTypeFromConfigFactoryChainElementInterface
{
    /**
     * @var GraphQLTypeFromConfigFactoryChainElementInterface|null
     */
    private ?GraphQLTypeFromConfigFactoryChainElementInterface $successor = null;

    public function getSuccessor(): ?GraphQLTypeFromConfigFactoryChainElementInterface
    {
        return $this->successor;
    }

    public function setSuccessor(GraphQLTypeFromConfigFactoryChainElementInterface $successor): static
    {
        $this->successor = $successor;

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function createType(GraphQLTypeConfigInterface $typeConfig, array $dependsOnTypes = []): ?Type
    {
        if ($this->isApplicable($typeConfig)) {
            return $this->create($typeConfig, $dependsOnTypes);
        } elseif ($this->getSuccessor()) {
            return $this->getSuccessor()->createType($typeConfig, $dependsOnTypes);
        }

        return null;
    }
}