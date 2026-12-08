<?php

namespace Builderius\Bundle\GraphQLBundle\Config;

use Builderius\Bundle\GraphQLBundle\Provider\RootData\BuilderiusGraphQLRootDataProviderInterface;

class GraphQLObjectRootTypeConfigDecorator implements GraphQLObjectRootTypeConfigInterface
{
    public function __construct(private GraphQLObjectRootTypeConfigInterface $decoratedRootTypeConfig)
    {
    }

    /**
     * @inheritDoc
     */
    public function getInterfaces(): array
    {
        return $this->decoratedRootTypeConfig->getInterfaces();
    }

    /**
     * @inheritDoc
     */
    public function setInterfaces(array $interfaces): GraphQLObjectRootTypeConfigInterface
    {
        $this->decoratedRootTypeConfig->setInterfaces($interfaces);

        return $this;
    }

    public function addInterface(GraphQLInterfaceTypeConfigInterface $interface): GraphQLObjectRootTypeConfigInterface
    {
        $this->decoratedRootTypeConfig->addInterface($interface);

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function getFields(): array
    {
        return $this->decoratedRootTypeConfig->getFields();
    }

    /**
     * @inheritDoc
     */
    public function setFields(array $fields): static
    {
        $this->decoratedRootTypeConfig->setFields($fields);

        return $this;
    }

    public function addField(GraphQLFieldConfigInterface $field): GraphQLObjectRootTypeConfigInterface
    {
        $this->decoratedRootTypeConfig->addField($field);

        return $this;
    }

    public function getName(): string
    {
        return $this->decoratedRootTypeConfig->getName();
    }

    public function setName(string $name): GraphQLObjectRootTypeConfigInterface
    {
        $this->decoratedRootTypeConfig->setName($name);

        return $this;
    }

    public function getDescription(): string
    {
        return $this->decoratedRootTypeConfig->getDescription();
    }

    public function setDescription(string $description): GraphQLObjectRootTypeConfigInterface
    {
        $this->decoratedRootTypeConfig->setDescription($description);

        return $this;
    }

    public function getRootDataProvider(): ?BuilderiusGraphQLRootDataProviderInterface
    {
        return $this->decoratedRootTypeConfig->getRootDataProvider();
    }

    public function setRootDataProvider(
        BuilderiusGraphQLRootDataProviderInterface $rootDataProvider
    ): GraphQLObjectRootTypeConfigInterface {
        $this->decoratedRootTypeConfig->setRootDataProvider($rootDataProvider);

        return $this;
    }
}