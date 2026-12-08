<?php

namespace Builderius\Bundle\GraphQLBundle\Provider\TypeConfig;

use Builderius\Bundle\GraphQLBundle\Config\GraphQLTypeConfigInterface;

interface GraphQLTypeConfigsProviderInterface
{
    /**
     * @return GraphQLTypeConfigInterface[]
     */
    public function getTypeConfigs(): array;

    public function getTypeConfig(string $name): ?GraphQLTypeConfigInterface;

    public function hasTypeConfig(string $name): bool;
}