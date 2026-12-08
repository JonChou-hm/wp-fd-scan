<?php

namespace Builderius\Bundle\TemplateBundle\DynamicDataHelper;

use Builderius\Swoop\Bundle\ConditionBundle\Model\ConditionInterface;

class FeaturedImageFieldsDynamicDataHelpersProvider implements DynamicDataHelpersProviderInterface
{
    /**
     * @var DynamicDataHelperInterface[]
     */
    private array $ddHelpers = [];

    public function __construct(private ConditionInterface $condition)
    {
    }

    /**
     * @inheritDoc
     */
    public function getDynamicDataHelpers(): array
    {
        if (empty($this->ddHelpers)) {
            $this->ddHelpers['wp.post.featured_image.alt_text'] = new DynamicDataHelper([
                DynamicDataHelper::NAME_FIELD => 'wp.post.featured_image.alt_text',
                DynamicDataHelper::SORT_ORDER_FIELD => 10,
                DynamicDataHelper::GRAPHQL_PATH_FIELD => [
                    '"query.post.featured_image.alt_text"' => true,
                ],
                DynamicDataHelper::EXPRESSION_FIELD => '"wp.post.featured_image.alt_text"'
            ]);
            $this->ddHelpers['wp.post.featured_image.alt_text']->addCondition($this->condition);

            $this->ddHelpers['wp.post.featured_image.caption'] = new DynamicDataHelper([
                DynamicDataHelper::NAME_FIELD => 'wp.post.featured_image.caption',
                DynamicDataHelper::SORT_ORDER_FIELD => 20,
                DynamicDataHelper::GRAPHQL_PATH_FIELD => [
                    '"query.post.featured_image.caption"' => true,
                ],
                DynamicDataHelper::EXPRESSION_FIELD => '"wp.post.featured_image.caption"'
            ]);
            $this->ddHelpers['wp.post.featured_image.caption']->addCondition($this->condition);

            $argsValueList = [
                ['value' => 'ORIGINAL', 'title' => 'Original']
            ];
            foreach (wp_get_registered_image_subsizes() as $name => $attr) {
                $formattedLabel = ucfirst(str_replace('-', ' ', str_replace('_', ' ', $name)));
                $formattedAttr = strtoupper(str_replace('-', '_', $name));
                if ($name === sprintf('%sx%s', $attr['width'], $attr['height'])) {
                    $formattedAttr = sprintf('SIZE_%s', $formattedAttr);
                    $formattedLabel = sprintf('%spx', $formattedLabel);
                }
                $argsValueList[] = ['value' => $formattedAttr, 'title' => $formattedLabel];
            }
            $this->ddHelpers['wp.post.featured_image.file_url'] = new DynamicDataHelper([
                DynamicDataHelper::NAME_FIELD => 'wp.post.featured_image.file_url',
                DynamicDataHelper::SORT_ORDER_FIELD => 30,
                DynamicDataHelper::ESCAPED_FIELD => false,
                DynamicDataHelper::GRAPHQL_PATH_FIELD => [
                    "'query.post.featured_image.file_url__' ~ lower(argument) ~ '.__aliasFor'" => "'file_url'",
                    "'query.post.featured_image.file_url__' ~ lower(argument) ~ '.__args.size'" => 'argument'
                ],
                DynamicDataHelper::EXPRESSION_FIELD => "'wp.post.featured_image.file_url__' ~ lower(argument)",
                DynamicDataHelper::ARGUMENTS_FIELD => [
                    'argument' => new DynamicDataHelperArgument([
                        DynamicDataHelperArgument::NAME_FIELD => 'argument',
                        DynamicDataHelperArgument::TYPE_FIELD => 'list',
                        DynamicDataHelperArgument::PLACEHOLDER_FIELD => __('Image size', 'builderius'),
                        DynamicDataHelperArgument::VALUE_LIST_FIELD => $argsValueList,
                        DynamicDataHelperArgument::ENUM_FIELD => true
                    ])
                ]
            ]);
            $this->ddHelpers['wp.post.featured_image.file_url']->addCondition($this->condition);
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