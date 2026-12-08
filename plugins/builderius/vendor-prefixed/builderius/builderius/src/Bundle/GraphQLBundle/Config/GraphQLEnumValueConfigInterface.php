<?php

namespace Builderius\Bundle\GraphQLBundle\Config;

interface GraphQLEnumValueConfigInterface
{
    public function getName(): string;

    public function setName(string $name): GraphQLEnumValueConfigInterface;

    public function getDescription(): string;

    public function setDescription(string $description): GraphQLEnumValueConfigInterface;

    public function getValue(): mixed;

    public function setValue(mixed $value): GraphQLEnumValueConfigInterface;
}