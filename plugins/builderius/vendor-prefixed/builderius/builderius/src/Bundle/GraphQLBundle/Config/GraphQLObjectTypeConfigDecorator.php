<?php

namespace Builderius\Bundle\GraphQLBundle\Config;

class GraphQLObjectTypeConfigDecorator implements GraphQLObjectTypeConfigInterface
{
    public function __construct(private GraphQLObjectTypeConfigInterface $decoratedTypeConfig)
    {
    }

    /**
     * @inheritDoc
     */
    public function getFields(): array
    {
        return $this->decoratedTypeConfig->getFields();
    }

    /**
     * @inheritDoc
     */
    public function setFields(array $fields): static
    {
        $this->decoratedTypeConfig->setFields($fields);

        return $this;
    }

    public function addField(GraphQLFieldConfigInterface $field): static
    {
        $this->decoratedTypeConfig->addField($field);

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function getInterfaces(): array
    {
        return $this->decoratedTypeConfig->getInterfaces();
    }

    /**
     * @inheritDoc
     */
    public function setInterfaces(array $interfaces): static
    {
        $this->decoratedTypeConfig->setInterfaces($interfaces);

        return $this;
    }

    public function addInterface(GraphQLInterfaceTypeConfigInterface $interface): static
    {
        $this->decoratedTypeConfig->addInterface($interface);

        return $this;
    }

    public function getName(): string
    {
        return $this->decoratedTypeConfig->getName();
    }

    public function setName(string $name): static
    {
        $this->decoratedTypeConfig->setName($name);

        return $this;
    }

    public function getDescription(): string
    {
        return $this->decoratedTypeConfig->getDescription();
    }

    public function setDescription(string $description): static
    {
        $this->decoratedTypeConfig->setDescription($description);

        return $this;
    }
}