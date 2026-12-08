<?php

namespace Builderius\Bundle\GraphQLBundle\Config;

interface GraphQLEnumTypeConfigInterface extends GraphQLTypeConfigInterface
{
    /**
     * @return GraphQLEnumValueConfigInterface[]
     */
    public function getValues(): array;

    /**
     * @param GraphQLEnumValueConfigInterface[] $values
     */
    public function setValues(array $values): GraphQLEnumTypeConfigInterface;

    /**
     * @param GraphQLEnumValueConfigInterface $value
     */
    public function addValue(GraphQLEnumValueConfigInterface $value): GraphQLEnumTypeConfigInterface;
}