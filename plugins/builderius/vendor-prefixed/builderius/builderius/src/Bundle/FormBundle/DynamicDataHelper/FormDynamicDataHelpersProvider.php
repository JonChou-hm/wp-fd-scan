<?php

namespace Builderius\Bundle\FormBundle\DynamicDataHelper;

use Builderius\Bundle\FormBundle\Provider\BuilderiusFormsProviderInterface;
use Builderius\Bundle\TemplateBundle\DynamicDataHelper\DynamicDataHelper;
use Builderius\Bundle\TemplateBundle\DynamicDataHelper\DynamicDataHelperArgument;
use Builderius\Bundle\TemplateBundle\DynamicDataHelper\DynamicDataHelperInterface;
use Builderius\Bundle\TemplateBundle\DynamicDataHelper\DynamicDataHelpersProviderInterface;

class FormDynamicDataHelpersProvider implements DynamicDataHelpersProviderInterface
{
    /**
     * @var DynamicDataHelperInterface[]
     */
    private array $ddHelpers = [];

    public function __construct(private BuilderiusFormsProviderInterface $formsProvider)
    {
    }

    /**
     * @inheritDoc
     */
    public function getDynamicDataHelpers(): array
    {
        if (empty($this->ddHelpers)) {
            $argsValueList = [];
            foreach ($this->formsProvider->getForms() as $form) {
                $argsValueList[] = ['value' => $form->getName(), 'title' => $form->getTitle()];
            }

            $this->ddHelpers['wp.form_submission_url'] = new DynamicDataHelper([
                DynamicDataHelper::NAME_FIELD => 'wp.form_submission_url',
                DynamicDataHelper::SORT_ORDER_FIELD => 40,
                DynamicDataHelper::GRAPHQL_PATH_FIELD => [
                    "'query.' ~ sanitize_graphql_alias(argument) ~ '_form_url.__aliasFor'" => "'form_submission_url'",
                    "'query.' ~ sanitize_graphql_alias(argument) ~ '_form_url.__args.form'" => 'argument'
                ],
                DynamicDataHelper::EXPRESSION_FIELD => "'wp.' ~ sanitize_graphql_alias(argument) ~ '_form_url'",
                DynamicDataHelper::ESCAPED_FIELD => false,
                DynamicDataHelper::ARGUMENTS_FIELD => [
                    'argument' => new DynamicDataHelperArgument([
                        DynamicDataHelperArgument::NAME_FIELD => 'argument',
                        DynamicDataHelperArgument::TYPE_FIELD => 'list',
                        DynamicDataHelperArgument::PLACEHOLDER_FIELD => __('Form name', 'builderius'),
                        DynamicDataHelperArgument::VALUE_LIST_FIELD => $argsValueList,
                        DynamicDataHelperArgument::ENUM_FIELD => false
                    ])
                ]
            ]);
            $this->ddHelpers['wp.form_nonce'] = new DynamicDataHelper([
                DynamicDataHelper::NAME_FIELD => 'wp.form_nonce',
                DynamicDataHelper::SORT_ORDER_FIELD => 50,
                DynamicDataHelper::GRAPHQL_PATH_FIELD => [
                    "'query.' ~ sanitize_graphql_alias(argument) ~ '_form_nonce.__aliasFor'" => "'form_nonce'",
                    "'query.' ~ sanitize_graphql_alias(argument) ~ '_form_nonce.__args.form'" => "argument"
                ],
                DynamicDataHelper::EXPRESSION_FIELD => "'wp.' ~ sanitize_graphql_alias(argument) ~ '_form_nonce'",
                DynamicDataHelper::ESCAPED_FIELD => false,
                DynamicDataHelper::ARGUMENTS_FIELD => [
                    'argument' => new DynamicDataHelperArgument([
                        DynamicDataHelperArgument::NAME_FIELD => 'argument',
                        DynamicDataHelperArgument::TYPE_FIELD => 'list',
                        DynamicDataHelperArgument::PLACEHOLDER_FIELD => __('Form name', 'builderius'),
                        DynamicDataHelperArgument::VALUE_LIST_FIELD => $argsValueList,
                        DynamicDataHelperArgument::ENUM_FIELD => false
                    ])
                ]
            ]);
        }

        return $this->ddHelpers;
    }

    public function getDynamicDataHelper($name): ?DynamicDataHelperInterface
    {
        if ($this->hasDynamicDataHelper($name)) {
            return $this->ddHelpers[$name];
        }

        return null;
    }

    public function hasDynamicDataHelper($name): bool
    {
        return array_key_exists($name, $this->ddHelpers);
    }
}