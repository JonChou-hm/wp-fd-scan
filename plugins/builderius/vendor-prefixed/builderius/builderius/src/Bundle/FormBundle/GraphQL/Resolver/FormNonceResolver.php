<?php

namespace Builderius\Bundle\FormBundle\GraphQL\Resolver;

use Builderius\Bundle\FormBundle\Provider\BuilderiusFormsProviderInterface;
use Builderius\Bundle\FormBundle\RestApi\Endpoint\BuilderiusFormSubmitEndpoint;
use Builderius\Bundle\GraphQLBundle\Resolver\AbstractGraphQLFieldResolver;
use Builderius\GraphQL\Type\Definition\ResolveInfo;

class FormNonceResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName = 'form_nonce';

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

        return static::generateTimeBasedNonce($formName);
    }

    public static function generateTimeBasedNonce(string $formName): string
    {
        $tick = wp_nonce_tick();

        return substr(wp_hash($tick . '|' . $formName .'_builderius_form_nonce' . NONCE_SALT), -12, 10);
    }
}