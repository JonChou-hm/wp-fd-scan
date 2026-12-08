<?php

namespace Builderius\Bundle\SettingBundle\Factory\SettingValueExpression;

use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingValueExpressionInterface;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingValueExpressionsCollectionInterface;

interface BuilderiusSettingValueExpressionFactoryInterface
{
    public function create(array $arguments): ?BuilderiusSettingValueExpressionInterface;

    public function createCollection(array $arguments): ?BuilderiusSettingValueExpressionsCollectionInterface;
}
