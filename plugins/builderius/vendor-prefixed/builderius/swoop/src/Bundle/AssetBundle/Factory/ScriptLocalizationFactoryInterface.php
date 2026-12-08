<?php

namespace Builderius\Swoop\Bundle\AssetBundle\Factory;

use Builderius\Swoop\Bundle\AssetBundle\Model\ScriptLocalizationInterface;
interface ScriptLocalizationFactoryInterface
{
    public static function create(string $object, string $property, array $data): ScriptLocalizationInterface;
}
