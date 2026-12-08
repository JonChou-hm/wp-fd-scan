<?php

namespace Builderius\Bundle\BuilderBundle\Registration;

use Builderius\Swoop\Bundle\AssetBundle\Model\ScriptLocalizationInterface;
use Builderius\Swoop\Bundle\ConditionBundle\Model\ConditionAwareInterface;
use Builderius\Swoop\Bundle\ConditionBundle\Model\ConditionAwareTrait;

abstract class AbstractBuilderiusBuilderScriptLocalization implements ScriptLocalizationInterface, ConditionAwareInterface
{
    use ConditionAwareTrait;

    const OBJECT_NAME = 'builderiusBackend';
    const PROPERTY_NAME = null;

    public function getObjectName(): string
    {
        return static::OBJECT_NAME;
    }

    public function getPropertyName(): string
    {
        return static::PROPERTY_NAME;
    }

    public function getSortOrder(): int
    {
        return 10;
    }
}
