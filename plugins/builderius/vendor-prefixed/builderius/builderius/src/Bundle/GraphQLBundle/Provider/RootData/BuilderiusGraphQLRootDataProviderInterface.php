<?php

namespace Builderius\Bundle\GraphQLBundle\Provider\RootData;

interface BuilderiusGraphQLRootDataProviderInterface
{
    public function getRootData(array $args = []): mixed;
}