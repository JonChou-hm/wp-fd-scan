<?php

namespace Builderius\Bundle\GraphQLBundle\Provider\Directive;

use Builderius\GraphQL\Type\Definition\Directive;

interface GraphQLDirectivesProviderInterface
{
    /**
     * @return Directive[]
     */
    public function getDirectives(): array;

    public function getDirective($name): ?Directive;

    public function hasDirective(string $name): bool;
}