<?php

namespace Builderius\Bundle\FormBundle\GraphQL\Resolver;

use Builderius\Bundle\FormBundle\Provider\BuilderiusFormsProviderInterface;
use Builderius\Bundle\FormBundle\RestApi\Endpoint\BuilderiusFormSubmitEndpoint;
use Builderius\Bundle\GraphQLBundle\Resolver\AbstractGraphQLFieldResolver;
use Builderius\GraphQL\Type\Definition\ResolveInfo;

class FormSubmissionUrlResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName = 'form_submission_url';

    public function __construct(
        private BuilderiusFormsProviderInterface $formsProvider
    ) {
    }

    /**
     * @throws \Exception
     */
    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): string
    {
        $formName = $args['form'] ?? '';
        if (!$this->formsProvider->hasForm($formName)) {
            return '';
        }

        return esc_url_raw(get_rest_url()) . BuilderiusFormSubmitEndpoint::NAMESPACE . '/builderius-' . $formName . '-form';
    }
}