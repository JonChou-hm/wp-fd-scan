<?php

namespace Builderius\Bundle\SettingBundle\Factory\SettingValueExpression;

use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingValueExpression;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingValueExpressionInterface;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingValueExpressionsCollection;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingValueExpressionsCollectionInterface;

class BuilderiusSettingValueExpressionFactory implements BuilderiusSettingValueExpressionFactoryInterface
{
    public function create(array $arguments): ?BuilderiusSettingValueExpressionInterface
    {
        return new BuilderiusSettingValueExpression($arguments);
    }

    public function createCollection(array $arguments): ?BuilderiusSettingValueExpressionsCollectionInterface
    {
        $expressions = [];
        foreach ($arguments as $data) {
            $expression = $this->create($data);
            $expressions[] = $expression;
        }

        return new BuilderiusSettingValueExpressionsCollection($expressions);
    }
}