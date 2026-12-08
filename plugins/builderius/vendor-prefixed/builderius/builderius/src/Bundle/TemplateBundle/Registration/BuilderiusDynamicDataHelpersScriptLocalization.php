<?php

namespace Builderius\Bundle\TemplateBundle\Registration;

use Builderius\Bundle\BuilderBundle\Registration\AbstractBuilderiusBuilderScriptLocalization;
use Builderius\Bundle\TemplateBundle\DynamicDataHelper\DynamicDataHelper;
use Builderius\Bundle\TemplateBundle\DynamicDataHelper\DynamicDataHelperArgument;
use Builderius\Bundle\TemplateBundle\DynamicDataHelper\DynamicDataHelperInterface;
use Builderius\Bundle\TemplateBundle\DynamicDataHelper\DynamicDataHelpersProviderInterface;
use Builderius\Swoop\Bundle\ConditionBundle\Model\ConditionAwareInterface;

class BuilderiusDynamicDataHelpersScriptLocalization extends AbstractBuilderiusBuilderScriptLocalization
{
    const PROPERTY_NAME = 'dynamicDataHelpers';

    public function __construct(
        private DynamicDataHelpersProviderInterface $dynamicDataHelpersProvider
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getPropertyData()
    {
        $data = [];
        foreach ($this->dynamicDataHelpersProvider->getDynamicDataHelpers() as $helper) {
            if ($helper instanceof ConditionAwareInterface && $helper->hasConditions()) {
                $evaluated = true;
                foreach ($helper->getConditions() as $condition) {
                    if ($condition->evaluate() === false) {
                        $evaluated = false;
                        break;
                    }
                }
                if (!$evaluated) {
                    continue;
                }
            }
            $data[$helper->getGroup()][$helper->getName()] = $this->transformHelper($helper);
        }

        return $data;
    }

    private function transformHelper(DynamicDataHelperInterface $helper): array
    {
        $data = [
            DynamicDataHelper::SORT_ORDER_FIELD => $helper->getSortOrder(),
            DynamicDataHelper::GRAPHQL_PATH_FIELD => $helper->getGraphQLPath(),
            DynamicDataHelper::EXPRESSION_FIELD => $helper->getExpression(),
            DynamicDataHelper::ESCAPED_FIELD => $helper->isEscaped(),
            DynamicDataHelper::TYPE_FIELD => $helper->getType(),
        ];
        if (!empty($helper->getArguments())) {
            $args = [];
            foreach ($helper->getArguments() as $argument) {
                $args[$argument->getName()] = [
                    DynamicDataHelperArgument::TYPE_FIELD => $argument->getType(),
                    DynamicDataHelperArgument::VALUE_LIST_FIELD => $argument->getValueList(),
                    DynamicDataHelperArgument::VALUE_FIELD => $argument->getValue(),
                    DynamicDataHelperArgument::PLACEHOLDER_FIELD => $argument->getPlaceholder(),
                    DynamicDataHelperArgument::ENUM_FIELD => $argument->isEnum(),
                ];
            }
            $data[DynamicDataHelper::ARGUMENTS_FIELD] = $args;
        }

        return $data;
    }
}
