<?php

namespace Builderius\Bundle\GraphQLBundle\Config;

use Builderius\Bundle\GraphQLBundle\Resolver\GraphQLTypeResolverInterface;

interface GraphQLInterfaceTypeConfigInterface extends GraphQLTypeConfigInterface
{
    /**
     * @return GraphQLFieldConfigInterface[]
     */
    public function getFields(): array;

    /**
     * @param GraphQLFieldConfigInterface[] $fields
     */
    public function setFields(array $fields): GraphQLInterfaceTypeConfigInterface;

    public function addField(GraphQLFieldConfigInterface $field): GraphQLInterfaceTypeConfigInterface;

    public function getTypeResolver(): GraphQLTypeResolverInterface;

    public function setTypeResolver(GraphQLTypeResolverInterface $resolver): GraphQLInterfaceTypeConfigInterface;
}