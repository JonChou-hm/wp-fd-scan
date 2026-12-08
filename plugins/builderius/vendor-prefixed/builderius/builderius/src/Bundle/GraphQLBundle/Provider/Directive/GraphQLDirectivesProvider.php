<?php

namespace Builderius\Bundle\GraphQLBundle\Provider\Directive;

use Builderius\Bundle\GraphQLBundle\Provider\Type\GraphQLTypesProviderInterface;
use Builderius\GraphQL\Type\Definition\Directive;
use Builderius\GraphQL\Type\Definition\FieldArgument;

class GraphQLDirectivesProvider implements GraphQLDirectivesProviderInterface
{
    /**
     * @var Directive[]
     */
    private array $directives = [];

    public function __construct(private GraphQLTypesProviderInterface $graphqlTypesProvider)
    {
    }

    public function addDirective(Directive $directive): static
    {
        $this->directives[$directive->name] = $directive;

        return $this;
    }

    public function getDirective($name): ?Directive
    {
        return $this->hasDirective($name) ? $this->getDirectives()[$name] : null;
    }

    public function hasDirective(string $name): bool
    {
        return isset($this->getDirectives()[$name]);
    }

    /**
     * @inheritDoc
     */
    public function getDirectives(): array
    {
        $directives = [];
        foreach ($this->directives as $directive) {
            $directives[] = $this->preprocessDirective($directive);
        }

        return $directives;
    }

    private function preprocessDirective(Directive $directive): Directive
    {
        if (!empty($directive->args)) {
            $args = [];
            /** @var FieldArgument $arg */
            foreach ($directive->args as $arg) {
                $config = $arg->config;
                if (isset($config['type']) && is_string($config['type'])) {
                    $realType = $this->graphqlTypesProvider->getType($config['type']);
                    if ($realType) {
                        $config['type'] = $realType;
                        $arg->config = $config;
                    }
                }
                $args[] = $arg;
            }
            $directive->args = $args;
        }
        return $directive;
    }
}