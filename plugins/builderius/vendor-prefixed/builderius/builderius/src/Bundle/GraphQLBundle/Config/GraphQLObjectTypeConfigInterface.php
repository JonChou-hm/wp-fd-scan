<?php

namespace Builderius\Bundle\GraphQLBundle\Config;

interface GraphQLObjectTypeConfigInterface extends GraphQLTypeConfigInterface
{
    /**
     * @return GraphQLFieldConfigInterface[]
     */
    public function getFields(): array;

    /**
     * @param GraphQLFieldConfigInterface[] $fields
     */
    public function setFields(array $fields): GraphQLObjectTypeConfigInterface;

    public function addField(GraphQLFieldConfigInterface $field): GraphQLObjectTypeConfigInterface;

    /**
     * @return GraphQLInterfaceTypeConfigInterface[]
     */
    public function getInterfaces(): array;

    /**
     * @param GraphQLInterfaceTypeConfigInterface[] $interfaces
     */
    public function setInterfaces(array $interfaces): GraphQLObjectTypeConfigInterface;

    public function addInterface(GraphQLInterfaceTypeConfigInterface $interface): GraphQLObjectTypeConfigInterface;
}