<?php

namespace Builderius\Bundle\GraphQLBundle\Config;

interface GraphQLTypeConfigInterface
{
    public function getName(): string;
    public function setName(string $name): GraphQLTypeConfigInterface;
    public function getDescription(): string;
    public function setDescription(string $description): GraphQLTypeConfigInterface;
}