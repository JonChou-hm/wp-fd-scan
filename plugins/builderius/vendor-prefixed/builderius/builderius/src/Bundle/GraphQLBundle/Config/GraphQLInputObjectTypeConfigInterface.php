<?php

namespace Builderius\Bundle\GraphQLBundle\Config;

interface GraphQLInputObjectTypeConfigInterface extends GraphQLTypeConfigInterface
{
    /**
     * @return GraphQLFieldConfigInterface[]
     */
    public function getFields(): array;

    /**
     * @param GraphQLFieldConfigInterface[] $fields
     */
    public function setFields(array $fields): GraphQLInputObjectTypeConfigInterface;

    public function addField(GraphQLFieldConfigInterface $field): GraphQLInputObjectTypeConfigInterface;

    /**
     * @return GraphQLInterfaceTypeConfigInterface[]
     */
    public function getInterfaces(): array;

    /**
     * @param GraphQLInterfaceTypeConfigInterface[] $interfaces
     */
    public function setInterfaces(array $interfaces): GraphQLInputObjectTypeConfigInterface;

    public function addInterface(GraphQLInterfaceTypeConfigInterface $interface): GraphQLInputObjectTypeConfigInterface;
}