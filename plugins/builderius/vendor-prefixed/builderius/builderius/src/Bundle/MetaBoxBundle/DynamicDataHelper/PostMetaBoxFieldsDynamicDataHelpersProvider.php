<?php

namespace Builderius\Bundle\MetaBoxBundle\DynamicDataHelper;

use Builderius\Bundle\TemplateBundle\DynamicDataHelper\DynamicDataHelper;

class PostMetaBoxFieldsDynamicDataHelpersProvider extends AbstractMetaBoxFieldsDynamicDataHelpersProvider
{
    const LOCATION = 'post';

    protected function getDefaultParams(array $field, int $idx, $withSubFields = false): array
    {
        $sanitizedName = strtolower(preg_replace('/\W+/', '_', $field['name'], -1));
        if (!$withSubFields) {
            $expression = '"wp.post.mb_field__' . $sanitizedName . '"';
        } else {
            $expression = '"wp.post.mb_field__' . $sanitizedName . '." ~ argument';
        }
        return [
            DynamicDataHelper::NAME_FIELD => 'wp.post.mb_field__' . $sanitizedName,
            DynamicDataHelper::SORT_ORDER_FIELD => 400 + 10 * $idx,
            DynamicDataHelper::GRAPHQL_PATH_FIELD => [
                '"query.post.mb_field__' . $sanitizedName. '.__aliasFor"' => '"metabox_value"',
                '"query.post.mb_field__' . $sanitizedName. '.__args.field_id"' => '"' . $field['id'] . '"',
            ],
            DynamicDataHelper::EXPRESSION_FIELD => $expression,
            DynamicDataHelper::ESCAPED_FIELD => false
        ];
    }

    protected function addKeyValueFieldHelper(array $field, int $idx): static
    {
        $params = $this->getDefaultParams($field, $idx);
        $sanitizedName = strtolower(preg_replace('/\W+/', '_', $field['name'], -1));
        $params[DynamicDataHelper::GRAPHQL_PATH_FIELD] = [
            '"query.post.mb_field__' . $sanitizedName. '_private.__aliasFor"' => '"metabox_value"',
            '"query.post.mb_field__' . $sanitizedName. '_private.__args.field_id"' => '"' . $field['id'] . '"',
            '"query.post.mb_field__' . $sanitizedName. '_private.__directives.private"' => true,
            '"query.post.mb_field__' . $sanitizedName. '.__aliasFor"' => '"expression_result"',
            '"query.post.mb_field__' . $sanitizedName. '.__args.expression"' => '"{{{foreach(foreach(group_by(mb_field__' . $sanitizedName. '_private, 0), (value) -> {value[0]}), (val) -> {val[1]}) }}}"',
        ];
        $params[DynamicDataHelper::EXPRESSION_FIELD] = '"wp.post.mb_field__' . $sanitizedName . '." ~ argument';
        $this->ddHelpers[$params[DynamicDataHelper::NAME_FIELD]] = $this->createKeyValueFieldHelper($params);

        return $this;
    }

    protected function addImageArrayFieldHelper(array $field, int $idx): static
    {
        $sanitizedName = strtolower(preg_replace('/\W+/', '_', $field['name'], -1));
        $expression = '"wp.post.mb_field__' . $sanitizedName . '"';
        $params = [
            DynamicDataHelper::NAME_FIELD => 'wp.post.mb_field__' . $sanitizedName,
            DynamicDataHelper::SORT_ORDER_FIELD => 400 + 10 * $idx,
            DynamicDataHelper::GRAPHQL_PATH_FIELD => [
                '"query.post.mb_field__' . $sanitizedName. '_private.__aliasFor"' => '"metabox_value"',
                '"query.post.mb_field__' . $sanitizedName. '_private.__args.field_id"' => '"' . $field['id'] . '"',
                '"query.post.mb_field__' . $sanitizedName. '_private.__directives.private"' => true,
                '"query.post.mb_field__' . $sanitizedName. '.__aliasFor"' => '"expression_result"',
                '"query.post.mb_field__' . $sanitizedName. '.__args.expression"' => '"{{{foreach(mb_field__' . $sanitizedName. '_private, (value) -> {value}, false) }}}"',
            ],
            DynamicDataHelper::EXPRESSION_FIELD => $expression,
            DynamicDataHelper::ESCAPED_FIELD => false
        ];
        $ddHelper = $this->createHelper($params);
        $ddHelper->setType('array');
        $this->ddHelpers[$params[DynamicDataHelper::NAME_FIELD]] = $ddHelper;

        return $this;
    }

    protected function addGroupFieldHelper(array $field, int $idx): static
    {
        $params = $this->getDefaultParams($field, $idx, true);
        $sanitizedName = strtolower(preg_replace('/\W+/', '_', $field['name'], -1));
        $params[DynamicDataHelper::EXPRESSION_FIELD] = '"wp.post.mb_field__' . $sanitizedName . '." ~ argument';
        $this->ddHelpers[$params[DynamicDataHelper::NAME_FIELD]] = $this->createGroupFieldHelper($field, $params);

        return $this;
    }

    protected function addPostFieldHelper(array $field, int $idx): static
    {
        $params = $this->getDefaultParams($field, $idx, true);
        $sanitizedName = strtolower(preg_replace('/\W+/', '_', $field['name'], -1));
        $params[DynamicDataHelper::GRAPHQL_PATH_FIELD] = [
            '"query.post.mb_field__' . $sanitizedName. '.__aliasFor"' => '"metabox_post_value"',
            '"query.post.mb_field__' . $sanitizedName. '.__args.field_id"' => '"' . $field['id'] . '"',
            '"query.post.mb_field__' . $sanitizedName. '." ~ (isset(config[argument], "parent_alias") ? config[argument].parent_alias : config[argument].alias) ~ ".__aliasFor"' => 'isset(config[argument], "parent_field") ? config[argument].parent_field : config[argument].field',
            '"query.post.mb_field__' . $sanitizedName. '." ~ (isset(config[argument], "parent_alias") ? config[argument].parent_alias ~ "." : "") ~ config[argument].alias ~ ".__aliasFor"' => 'config[argument].field',
        ];
        $params[DynamicDataHelper::EXPRESSION_FIELD] = '"wp.post.mb_field__' . $sanitizedName . '." ~ (isset(config[argument], "parent_alias") ? config[argument].parent_alias ~ "." : "") ~ config[argument].alias';
        $this->ddHelpers[$params[DynamicDataHelper::NAME_FIELD]] = $this->createPostFieldHelper($params);

        return $this;
    }

    protected function addUserFieldHelper(array $field, int $idx): static
    {
        $params = $this->getDefaultParams($field, $idx, true);
        $sanitizedName = strtolower(preg_replace('/\W+/', '_', $field['name'], -1));
        $params[DynamicDataHelper::GRAPHQL_PATH_FIELD] = [
            '"query.post.mb_field__' . $sanitizedName. '.__aliasFor"' => '"metabox_user_value"',
            '"query.post.mb_field__' . $sanitizedName. '.__args.field_id"' => '"' . $field['id'] . '"',
            '"query.post.mb_field__' . $sanitizedName. '." ~ config[argument].alias ~ ".__aliasFor"' => 'config[argument].field',
        ];
        $params[DynamicDataHelper::EXPRESSION_FIELD] = '"wp.post.mb_field__' . $sanitizedName . '." ~ config[argument].alias';
        $this->ddHelpers[$params[DynamicDataHelper::NAME_FIELD]] = $this->createUserFieldHelper($params);

        return $this;
    }
}