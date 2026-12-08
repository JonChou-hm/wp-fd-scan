<?php


namespace Builderius\Bundle\GraphQLBundle\Config;

use Builderius\Swoop\Bundle\KernelBundle\ParameterBag\ParameterBag;

class GraphQLEnumValueConfig extends ParameterBag implements GraphQLEnumValueConfigInterface
{
    const NAME_FIELD = 'name';
    const DESCRIPTION_FIELD = 'description';
    const VALUE_FIELD = 'value';

    public function getName(): string
    {
        return $this->get(self::NAME_FIELD);
    }

    public function setName(string $name): static
    {
        $this->set(self::NAME_FIELD, $name);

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

    public function getValue(): mixed
    {
        return $this->get(self::VALUE_FIELD);
    }

    public function setValue(mixed $value): static
    {
        $this->set(self::VALUE_FIELD, $value);

        return $this;
    }
}