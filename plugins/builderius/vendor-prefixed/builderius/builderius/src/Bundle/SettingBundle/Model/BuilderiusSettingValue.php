<?php

namespace Builderius\Bundle\SettingBundle\Model;

use Builderius\Swoop\Bundle\KernelBundle\ParameterBag\ParameterBag;

class BuilderiusSettingValue extends ParameterBag implements BuilderiusSettingValueInterface
{
    const VALUE_FIELD = 'value';
    const DEFAULT_FIELD = 'default';

    public function setValue(mixed $value): static
    {
        $this->set(self::VALUE_FIELD, $value);
        
        return $this;
    }

    public function getValue(): mixed
    {
        return $this->get(self::VALUE_FIELD);
    }

    public function setDefault(bool $default): static
    {
        $this->set(self::DEFAULT_FIELD, $default);

        return $this;
    }

    public function isDefault(): bool
    {
        return (bool)$this->get(self::DEFAULT_FIELD, false);
    }
}
