<?php

namespace Builderius\Bundle\GraphQLBundle\Config;

use Builderius\Bundle\GraphQLBundle\Resolver\GraphQLFieldResolverInterface;

interface GraphQLFieldConfigInterface
{
    public function getName(): string;

    public function setName(string $name): GraphQLFieldConfigInterface;

    public function getDescription(): string;

    public function setDescription(string $description): GraphQLFieldConfigInterface;

    public function getType(): string;

    public function setType(string $type): GraphQLFieldConfigInterface;

    /**
     * @return GraphQLFieldArgumentConfigInterface[]
     */
    public function getArguments(): array;

    /**
     * @param GraphQLFieldArgumentConfigInterface[] $arguments
     */
    public function setArguments(array $arguments): GraphQLFieldConfigInterface;

    public function addArgument(GraphQLFieldArgumentConfigInterface $argument): GraphQLFieldConfigInterface;

    public function getResolver(): GraphQLFieldResolverInterface;

    public function setResolver(GraphQLFieldResolverInterface $resolver): GraphQLFieldConfigInterface;
}