<?php

namespace Builderius\Bundle\SettingBundle\Model;

interface BuilderiusSettingValueInterface
{
    public function setValue(mixed $value): BuilderiusSettingValueInterface;

    public function getValue(): mixed;

    public function setDefault(bool $default): BuilderiusSettingValueInterface;

    public function isDefault(): bool;
}
