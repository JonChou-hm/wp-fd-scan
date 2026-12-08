<?php

namespace Builderius\Bundle\GraphQLBundle\Config;

use Builderius\Bundle\GraphQLBundle\Provider\RootData\BuilderiusGraphQLRootDataProviderInterface;

class GraphQLObjectRootTypeConfig extends GraphQLObjectTypeConfig implements GraphQLObjectRootTypeConfigInterface
{
    const ROOT_DATA_PROVIDER = 'rootDataProvider';

    public function getRootDataProvider(): ?BuilderiusGraphQLRootDataProviderInterface
    {
        return $this->get(self::ROOT_DATA_PROVIDER);
    }

    public function setRootDataProvider(BuilderiusGraphQLRootDataProviderInterface $rootDataProvider): GraphQLObjectRootTypeConfigInterface
    {
        $this->set(self::ROOT_DATA_PROVIDER, $rootDataProvider);

        return $this;
    }
}