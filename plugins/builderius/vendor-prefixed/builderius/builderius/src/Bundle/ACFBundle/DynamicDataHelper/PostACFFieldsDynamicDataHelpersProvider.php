<?php

namespace Builderius\Bundle\ACFBundle\DynamicDataHelper;

use Builderius\Bundle\TemplateBundle\DynamicDataHelper\DynamicDataHelper;
use BuilderiusPro\Bundle\GraphQLBundle\Resolver\ExpressionResultResolver;

class PostACFFieldsDynamicDataHelpersProvider extends AbstractACFFieldsDynamicDataHelpersProvider
{
    private function getDefaultParams(array $field, int $idx): array
    {
        $sanitizedName = preg_replace('/\W+/', '_', $field['name'], -1);
        if (!isset($field['return_format']) || $field['return_format'] !== 'array') {
            $expression = '"wp.post.acf_field__' . $sanitizedName . '"';
        } else {
            $expression = '"wp.post.acf_field__' . $sanitizedName . '." ~ argument';
        }
        return [
            DynamicDataHelper::NAME_FIELD => 'wp.post.acf_field__' . $sanitizedName,
            DynamicDataHelper::SORT_ORDER_FIELD => 300 + 10 * $idx,
            DynamicDataHelper::GRAPHQL_PATH_FIELD => [
                '"query.post.acf_field__' . $sanitizedName. '.__aliasFor"' => '"acf_value"',
                '"query.post.acf_field__' . $sanitizedName. '.__args.name"' => '"' . $field['name'] . '"',
            ],
            DynamicDataHelper::EXPRESSION_FIELD => $expression,
            DynamicDataHelper::ESCAPED_FIELD => false
        ];
    }

    public function getDynamicDataHelpers(): array
    {
        if (function_exists('acf_get_field_groups')) {
            $acf_field_groups = acf_get_field_groups();
            foreach ($acf_field_groups as $acf_field_group) {
                $applicable = false;
                foreach ($acf_field_group['location'] as $group_locations) {
                    foreach ($group_locations as $rule) {
                        if (
                            str_contains($rule['param'], 'post') ||
                            (str_contains($rule['param'], 'page') && $rule['param'] !== 'options_page')
                        ) {
                            $applicable = true;
                            break;
                        }
                    }
                    if ($applicable === true) {
                        break;
                    }
                }
                if ($applicable === true) {
                    $fields = acf_get_fields($acf_field_group);
                    foreach ($fields as $k => $field) {
                        if ($field['type'] === 'image') {
                            $this->addImageFieldHelper($field, $k);
                        } elseif ($field['type'] === 'file') {
                            $this->addFileFieldHelper($field, $k);
                        } elseif ($field['type'] === 'color_picker') {
                            $this->addColorPickerHelper($field, $k);
                        } elseif ($field['type'] === 'link') {
                            $this->addLinkFieldHelper($field, $k);
                        } elseif ($field['type'] === 'google_map') {
                            $this->addGoogleMapFieldHelper($field, $k);
                        } elseif ($field['type'] === 'checkbox') {
                            $this->addArrayFieldHelper($field, $k);
                        } elseif (in_array($field['type'], self::SCALAR_TYPES))  {
                            $this->addScalarFieldHelper($field, $k);
                        }
                    }
                }
            }
        }

        return $this->ddHelpers;
    }

    private function addScalarFieldHelper(array $field, int $idx): void
    {
        $params = $this->getDefaultParams($field, $idx);
        $sanitizedName = preg_replace('/\W+/', '_', $field['name'], -1);
        $params[DynamicDataHelper::EXPRESSION_FIELD] = '"wp.post.acf_field__' . $sanitizedName . '"';
        $this->ddHelpers[$params[DynamicDataHelper::NAME_FIELD]] = $this->createHelper($params);
    }

    private function addArrayFieldHelper(array $field, int $idx): void
    {
        $params = $this->getDefaultParams($field, $idx);
        $sanitizedName = preg_replace('/\W+/', '_', $field['name'], -1);
        $params[DynamicDataHelper::EXPRESSION_FIELD] = '"wp.post.acf_field__' . $sanitizedName . '"';
        $ddHelper = $this->createHelper($params);
        $ddHelper->setType('array');
        $this->ddHelpers[$params[DynamicDataHelper::NAME_FIELD]] = $ddHelper;
    }

    private function addImageFieldHelper(array $field, int $idx): void
    {
        $params = $this->getDefaultParams($field, $idx);
        $this->ddHelpers[$params[DynamicDataHelper::NAME_FIELD]] = $this->createImageFieldHelper($field, $params);
    }

    private function addFileFieldHelper(array $field, int $idx): void
    {
        $params = $this->getDefaultParams($field, $idx);
        $this->ddHelpers[$params[DynamicDataHelper::NAME_FIELD]] = $this->createFileFieldHelper($field, $params);
    }

    private function addColorPickerHelper(array $field, int $idx): void
    {
        $params = $this->getDefaultParams($field, $idx);
        $this->ddHelpers[$params[DynamicDataHelper::NAME_FIELD]] = $this->createColorPickerFieldHelper($field, $params);
    }

    private function addLinkFieldHelper(array $field, int $idx): void
    {
        $params = $this->getDefaultParams($field, $idx);
        $this->ddHelpers[$params[DynamicDataHelper::NAME_FIELD]] = $this->createLinkFieldHelper($field, $params);
    }

    private function addGoogleMapFieldHelper(array $field, int $idx): void
    {
        $params = $this->getDefaultParams($field, $idx);
        $sanitizedName = preg_replace('/\W+/', '_', $field['name'], -1);
        $params[DynamicDataHelper::EXPRESSION_FIELD] = '"wp.post.acf_field__' . $sanitizedName . '." ~ argument';
        $this->ddHelpers[$params[DynamicDataHelper::NAME_FIELD]] = $this->createGoogleMapFieldHelper($params);
    }

    private function addGroupFieldHelper(array $field, int $idx): void
    {
        $params = $this->getDefaultParams($field, $idx);
        $sanitizedName = preg_replace('/\W+/', '_', $field['name'], -1);
        $params[DynamicDataHelper::EXPRESSION_FIELD] = '"wp.post.acf_field__' . $sanitizedName . '." ~ argument';
        $this->ddHelpers[$params[DynamicDataHelper::NAME_FIELD]] = $this->createGroupFieldHelper($field, $params);
    }

    private function addFlexibleContentFieldHelper(array $field, int $idx): void
    {
        $params = $this->getDefaultParams($field, $idx);
        $sanitizedName = preg_replace('/\W+/', '_', $field['name'], -1);
        $params[DynamicDataHelper::GRAPHQL_PATH_FIELD] = [
            '"query.post.acf_field__' . $sanitizedName. '_private.__aliasFor"' => '"acf_value"',
            '"query.post.acf_field__' . $sanitizedName. '_private.__args.name"' => '"' . $field['name'] . '"',
            '"query.post.acf_field__' . $sanitizedName. '_private.__directives.private"' => true,
            '"query.post.acf_field__' . $sanitizedName. '.__aliasFor"' => '"expression_result"',
            '"query.post.acf_field__' . $sanitizedName. '.__args.expression"' =>
                '"{{{foreach(group_by(acf_field__' . $sanitizedName. '_private, \'acf_fc_layout\'), (value) -> {value[0]}) }}}"',
        ];
        $params[DynamicDataHelper::EXPRESSION_FIELD] = '"wp.post.acf_field__' . $sanitizedName . '." ~ argument';
        $this->ddHelpers[$params[DynamicDataHelper::NAME_FIELD]] =
            $this->createFlexibleContentFieldHelper($field, $params);
    }

    private function addPostObjectFieldHelper(array $field, int $idx): void
    {
        $params = $this->getDefaultParams($field, $idx);
        $sanitizedName = preg_replace('/\W+/', '_', $field['name'], -1);
        $params[DynamicDataHelper::GRAPHQL_PATH_FIELD] = [
            '"query.post.acf_field__' . $sanitizedName. '.__aliasFor"' => '"acf_post_object_value"',
            '"query.post.acf_field__' . $sanitizedName. '.__args.name"' => '"' . $field['name'] . '"',
            '"query.post.acf_field__' . $sanitizedName. '." ~ (isset(config[argument], "parent_alias") ? config[argument].parent_alias : config[argument].alias) ~ ".__aliasFor"' => 'isset(config[argument], "parent_field") ? config[argument].parent_field : config[argument].field',
            '"query.post.acf_field__' . $sanitizedName. '." ~ (isset(config[argument], "parent_alias") ? config[argument].parent_alias ~ "." : "") ~ config[argument].alias ~ ".__aliasFor"' => 'config[argument].field',
        ];
        $params[DynamicDataHelper::EXPRESSION_FIELD] = '"wp.post.acf_field__' . $sanitizedName . '." ~ (isset(config[argument], "parent_alias") ? config[argument].parent_alias ~ "." : "") ~ config[argument].alias';
        $this->ddHelpers[$params[DynamicDataHelper::NAME_FIELD]] = $this->createPostObjectFieldHelper($params);
    }

    private function addUserFieldHelper(array $field, int $idx): void
    {
        $params = $this->getDefaultParams($field, $idx);
        $sanitizedName = preg_replace('/\W+/', '_', $field['name'], -1);
        $params[DynamicDataHelper::GRAPHQL_PATH_FIELD] = [
            '"query.post.acf_field__' . $sanitizedName. '.__aliasFor"' => '"acf_user_value"',
            '"query.post.acf_field__' . $sanitizedName. '.__args.name"' => '"' . $field['name'] . '"',
            '"query.post.acf_field__' . $sanitizedName. '." ~ config[argument].alias ~ ".__aliasFor"' => 'config[argument].field',
        ];
        $params[DynamicDataHelper::EXPRESSION_FIELD] = '"wp.post.acf_field__' . $sanitizedName . '." ~ config[argument].alias';
        $this->ddHelpers[$params[DynamicDataHelper::NAME_FIELD]] = $this->createUserFieldHelper($params);
    }
}