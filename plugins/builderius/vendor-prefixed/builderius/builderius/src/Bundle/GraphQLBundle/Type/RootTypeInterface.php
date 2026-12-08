<?php

namespace Builderius\Bundle\GraphQLBundle\Type;

use Builderius\Bundle\GraphQLBundle\Provider\RootData\BuilderiusGraphQLRootDataProviderInterface;

interface RootTypeInterface
{
    public function getRootDataProvider(): ?BuilderiusGraphQLRootDataProviderInterface;

    public function setRootDataProvider(BuilderiusGraphQLRootDataProviderInterface $rootDataProvider): RootTypeInterface;
}