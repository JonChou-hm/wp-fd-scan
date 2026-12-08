<?php

namespace Builderius\Bundle\GraphQLBundle\Factory\TypeFromConfig\Chain\Element;

use Builderius\Bundle\GraphQLBundle\Config\GraphQLTypeConfigInterface;
use Builderius\GraphQL\Type\Definition\Type;

interface GraphQLTypeFromConfigFactoryChainElementInterface
{
    public function getSuccessor(): ?GraphQLTypeFromConfigFactoryChainElementInterface;

    public function setSuccessor(GraphQLTypeFromConfigFactoryChainElementInterface $successor): static;

    public function isApplicable(GraphQLTypeConfigInterface $config): bool;

    /**
     * @param GraphQLTypeConfigInterface $config
     * @param Type[] $dependsOnTypes
     * @return ?Type
     */
    public function create(GraphQLTypeConfigInterface $config, array $dependsOnTypes = []): ?Type;
}