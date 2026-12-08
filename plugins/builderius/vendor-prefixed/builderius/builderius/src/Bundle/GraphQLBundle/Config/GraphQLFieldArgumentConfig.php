<?php

namespace Builderius\Bundle\GraphQLBundle\Config;

use Builderius\Swoop\Bundle\KernelBundle\ParameterBag\ParameterBag;

class GraphQLFieldArgumentConfig extends ParameterBag implements GraphQLFieldArgumentConfigInterface
{
    const NAME_FIELD = 'name';
    const TYPE_FIELD = 'type';
    const DESCRIPTION_FIELD = 'description';
    const DEFAULT_VALUE_FIELD = 'defaultValue';

    public function getName(): string
    {
        return $this->get(self::NAME_FIELD);
    }

    public function setName(string $name): static
    {
        $this->set(self::NAME_FIELD, $name);

        return $this;
    }

    public function getType(): string
    {
        return $this->get(self::TYPE_FIELD);
    }

    public function setType(string $type): static
    {
        $this->set(self::TYPE_FIELD, $type);

        return $this;
    }

    public function getDescription(): string
    {
        return $this->get(self::DESCRIPTION_FIELD, '');
    }

    public function setDescription(string $description): static
    {
        $this->set(self::DESCRIPTION_FIELD, $description);

        return $this;
    }

    public function getDefaultValue(): mixed
    {
        return $this->get(self::DEFAULT_VALUE_FIELD);
    }

    public function setDefaultValue(mixed $defaultValue): static
    {
        $this->set(self::DEFAULT_VALUE_FIELD, $defaultValue);

        return $this;
    }
}