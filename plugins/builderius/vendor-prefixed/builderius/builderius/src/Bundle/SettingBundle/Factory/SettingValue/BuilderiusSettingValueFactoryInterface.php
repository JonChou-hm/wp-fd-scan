<?php

namespace Builderius\Bundle\SettingBundle\Factory\SettingValue;

use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingValueInterface;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingValuesCollectionInterface;

interface BuilderiusSettingValueFactoryInterface
{
    public function create(array $arguments): ?BuilderiusSettingValueInterface;

    public function createCollection(array $arguments): ?BuilderiusSettingValuesCollectionInterface;
}
