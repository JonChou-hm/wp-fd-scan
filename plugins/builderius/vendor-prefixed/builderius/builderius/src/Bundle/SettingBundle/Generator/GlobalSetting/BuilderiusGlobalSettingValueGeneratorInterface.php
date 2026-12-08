<?php

namespace Builderius\Bundle\SettingBundle\Generator\GlobalSetting;

interface BuilderiusGlobalSettingValueGeneratorInterface
{
    public function getSettingName(): string;

    public function getSettingGroup(): string;

    public function generateSettingValue(string $technology, array $valueConfig): mixed;
}