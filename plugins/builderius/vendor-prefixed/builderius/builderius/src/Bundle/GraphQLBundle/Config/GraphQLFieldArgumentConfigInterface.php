<?php

namespace Builderius\Bundle\GraphQLBundle\Config;

interface GraphQLFieldArgumentConfigInterface
{
    public function getName(): string;

    public function setName(string $name): GraphQLFieldArgumentConfigInterface;

    public function getType(): string;

    public function setType(string $type): GraphQLFieldArgumentConfigInterface;

    public function getDescription(): string;

    public function setDescription(string $description): GraphQLFieldArgumentConfigInterface;

    public function getDefaultValue(): mixed;

    public function setDefaultValue(mixed $defaultValue): GraphQLFieldArgumentConfigInterface;
}