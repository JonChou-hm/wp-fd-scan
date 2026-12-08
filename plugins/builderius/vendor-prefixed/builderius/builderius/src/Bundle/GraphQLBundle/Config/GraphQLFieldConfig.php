<?php

namespace Builderius\Bundle\GraphQLBundle\Config;

use Builderius\Bundle\GraphQLBundle\Resolver\GraphQLFieldResolverInterface;
use Builderius\Swoop\Bundle\ConditionBundle\Model\ConditionAwareInterface;
use Builderius\Swoop\Bundle\ConditionBundle\Model\ConditionAwareTrait;
use Builderius\Swoop\Bundle\KernelBundle\ParameterBag\ParameterBag;

class GraphQLFieldConfig extends ParameterBag implements GraphQLFieldConfigInterface, ConditionAwareInterface
{
    const NAME_FIELD = 'name';
    const DESCRIPTION_FIELD = 'description';
    const TYPE_FIELD = 'type';
    const ARGUMENTS_FIELD = 'args';
    const RESOLVER_FIELD = 'resolve';

    use ConditionAwareTrait;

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

    public function getType(): string
    {
        return $this->get(self::TYPE_FIELD);
    }

    public function setType(string $type): static
    {
        $this->set(self::TYPE_FIELD, $type);

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function getArguments(): array
    {
        return $this->get(self::ARGUMENTS_FIELD, []);
    }

    /**
     * @inheritDoc
     */
    public function setArguments(array $arguments): static
    {
        foreach ($arguments as $argument) {
            $this->addArgument($argument);
        }

        return $this;
    }

    public function addArgument(GraphQLFieldArgumentConfigInterface $argument): static
    {
        $arguments = $this->getArguments();
        $arguments[$argument->getName()] = $argument;
        $this->set(self::ARGUMENTS_FIELD, $arguments);

        return $this;
    }

    public function getResolver(): GraphQLFieldResolverInterface
    {
        return $this->get(self::RESOLVER_FIELD);
    }

    public function setResolver(GraphQLFieldResolverInterface $resolver): static
    {
        $this->set(self::RESOLVER_FIELD, $resolver);

        return $this;
    }
}