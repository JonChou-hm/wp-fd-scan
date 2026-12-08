<?php

namespace Builderius\Bundle\GraphQLBundle\Config;

use Builderius\Swoop\Bundle\KernelBundle\ParameterBag\ParameterBag;

abstract class AbstractGraphQLTypeConfig extends ParameterBag implements GraphQLTypeConfigInterface
{
    const NAME_FIELD = 'name';
    const DESCRIPTION_FIELD = 'description';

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
}