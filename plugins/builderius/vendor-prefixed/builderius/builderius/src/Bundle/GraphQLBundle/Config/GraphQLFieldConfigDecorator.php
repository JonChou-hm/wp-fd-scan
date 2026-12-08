<?php

namespace Builderius\Bundle\GraphQLBundle\Config;

use Builderius\Bundle\GraphQLBundle\Resolver\GraphQLFieldResolverInterface;
use Builderius\Swoop\Bundle\ConditionBundle\Model\ConditionAwareInterface;

class GraphQLFieldConfigDecorator implements GraphQLFieldConfigInterface, ConditionAwareInterface
{
    public function __construct(private GraphQLFieldConfigInterface $decoratedFieldConfig)
    {
    }

    /**
     * @inheritDoc
     */
    public function hasConditions()
    {
        return $this->decoratedFieldConfig->hasConditions();
    }

    /**
     * @inheritDoc
     */
    public function getConditions()
    {
        return $this->decoratedFieldConfig->getConditions();
    }

    /**
     * @inheritDoc
     */
    public function getLazyConditions()
    {
        return $this->decoratedFieldConfig->getLazyConditions();
    }

    /**
     * @inheritDoc
     */
    public function getNotLazyConditions()
    {
        return $this->decoratedFieldConfig->getNotLazyConditions();
    }

    public function getName(): string
    {
        return $this->decoratedFieldConfig->getName();
    }

    public function setName(string $name): static
    {
        $this->decoratedFieldConfig->setName($name);

        return $this;
    }

    public function getDescription(): string
    {
        return $this->decoratedFieldConfig->getDescription();
    }

    public function setDescription(string $description): static
    {
        $this->decoratedFieldConfig->setDescription($description);

        return $this;
    }

    public function getType(): string
    {
        return $this->decoratedFieldConfig->getType();
    }

    public function setType(string $type): static
    {
        $this->decoratedFieldConfig->setType($type);

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function getArguments(): array
    {
        return $this->decoratedFieldConfig->getArguments();
    }

    /**
     * @inheritDoc
     */
    public function setArguments(array $arguments): static
    {
        $this->decoratedFieldConfig->setArguments($arguments);

        return $this;
    }

    public function addArgument(GraphQLFieldArgumentConfigInterface $argument): static
    {
        $this->decoratedFieldConfig->addArgument($argument);

        return $this;
    }

    public function getResolver(): GraphQLFieldResolverInterface
    {
        return $this->decoratedFieldConfig->getResolver();
    }

    public function setResolver(GraphQLFieldResolverInterface $resolver): static
    {
        $this->decoratedFieldConfig->setResolver($resolver);

        return $this;
    }
}