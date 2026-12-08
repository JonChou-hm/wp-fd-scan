<?php

namespace Builderius\Bundle\GraphQLBundle\Type;

use Builderius\Bundle\GraphQLBundle\Config\GraphQLObjectRootTypeConfig;
use Builderius\Bundle\GraphQLBundle\Provider\RootData\BuilderiusGraphQLRootDataProviderInterface;
use Builderius\GraphQL\Type\Definition\ObjectType;

class ObjectRootType extends ObjectType implements RootTypeInterface
{
    public function getRootDataProvider(): ?BuilderiusGraphQLRootDataProviderInterface
    {
        return $this->config[GraphQLObjectRootTypeConfig::ROOT_DATA_PROVIDER] ?? null;
    }

    public function setRootDataProvider(BuilderiusGraphQLRootDataProviderInterface $rootDataProvider): RootTypeInterface
    {
        $this->config[GraphQLObjectRootTypeConfig::ROOT_DATA_PROVIDER] = $rootDataProvider;

        return $this;
    }
}