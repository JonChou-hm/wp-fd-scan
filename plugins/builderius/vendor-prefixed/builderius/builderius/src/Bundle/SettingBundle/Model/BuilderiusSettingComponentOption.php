<?php

namespace Builderius\Bundle\SettingBundle\Model;

use Builderius\Swoop\Bundle\KernelBundle\ParameterBag\ParameterBag;

class BuilderiusSettingComponentOption extends ParameterBag
{
    const NAME_FIELD = 'name';
    const TYPE_FIELD = 'type';
    const REQUIRED_FIELD = 'required';
    const DEFAULT_FIELD = 'default';

    public function getName(): string
    {
        return $this->get(self::NAME_FIELD);
    }

    public function getType(): string
    {
        return $this->get(self::TYPE_FIELD);
    }

    public function isRequired(): bool
    {
        return $this->get(self::REQUIRED_FIELD, false);
    }

    public function getDefaultValue(): mixed
    {
        return $this->get(self::DEFAULT_FIELD);
    }
}
