<?php


namespace Builderius\Bundle\GraphQLBundle\Resolver;

use Builderius\Bundle\GraphQLBundle\Helper\GraphQLLocalVarsAwareHelper;

abstract class AbstractLocalVarsAwareResolver extends AbstractGraphQLFieldResolver
{
    protected ?GraphQLLocalVarsAwareHelper $localVarsHelper = null;

    public function setGraphQLLocalVarsHelper(
        GraphQLLocalVarsAwareHelper $localVarsHelper,
    ): static {
        $this->localVarsHelper = $localVarsHelper;

        return $this;
    }

    protected function processArguments(array $args, array $path): array
    {
        return $this->localVarsHelper ? $this->localVarsHelper->processArguments($args, $path) : $args;
    }

    public function processLocalVars(mixed $value, array $context): mixed
    {
        return $this->localVarsHelper ? $this->localVarsHelper->processLocalVars($value, $context) : $value;
    }
}