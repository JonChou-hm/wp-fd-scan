<?php

namespace Builderius\Bundle\MetaBoxBundle\DynamicDataHelper;

use Builderius\Bundle\TemplateBundle\DynamicDataHelper\DynamicDataHelper;
use Builderius\Bundle\TemplateBundle\DynamicDataHelper\DynamicDataHelperArgument;
use Builderius\Bundle\TemplateBundle\DynamicDataHelper\DynamicDataHelperInterface;
use Builderius\Bundle\TemplateBundle\DynamicDataHelper\DynamicDataHelpersProviderInterface;
use Builderius\Swoop\Bundle\ConditionBundle\Model\ConditionInterface;

abstract class AbstractMetaBoxFieldsDynamicDataHelpersProvider implements DynamicDataHelpersProviderInterface
{
    const SCALAR_TYPES = [
        'button_group', 'checkbox', 'color', 'custom_html', 'date', 'datetime', 'time', 'file_input', 'image_select',
        'text', 'textarea', 'video', 'radio', 'select', 'email', 'number', 'range', 'url', 'button', 'input', 'oembed',
        'switch', 'wysiwyg', 'password'
    ];
    const ARRAY_TYPES = [
        'autocomplete', 'checkbox_list'
    ];

    /**
     * @var ConditionInterface[]
     */
    protected array $conditions = [];

    /**
     * @var DynamicDataHelperInterface[]
     */
    protected array $ddHelpers = [];
    public function addCondition(ConditionInterface $condition): DynamicDataHelpersProviderInterface
    {
        $this->conditions[] = $condition;

        return $this;
    }

    protected function createHelper(array $params): DynamicDataHelperInterface
    {
        $ddHelper = new DynamicDataHelper($params);
        foreach ($this->conditions as $condition) {
            $ddHelper->addCondition($condition);
        }

        return $ddHelper;
    }

    protected function createBackgroundFieldHelper(
        array $params
    ): DynamicDataHelperInterface
    {
        $ddHelper = $this->createHelper($params);
        $argument = new DynamicDataHelperArgument([
            DynamicDataHelperArgument::NAME_FIELD => 'argument',
            DynamicDataHelperArgument::TYPE_FIELD => 'list',
            DynamicDataHelperArgument::PLACEHOLDER_FIELD => __('Please select subfield', 'builderius'),
            DynamicDataHelperArgument::VALUE_LIST_FIELD => [
                ['value' => 'color', 'title' => 'color'],
                ['value' => 'image', 'title' => 'image'],
                ['value' => 'position', 'title' => 'position'],
                ['value' => 'attachment', 'title' => 'attachment'],
                ['value' => 'size', 'title' => 'size'],
                ['value' => 'repeat', 'title' => 'repeat']
            ]
        ]);
        $ddHelper->addArgument($argument);

        return $ddHelper;
    }

    protected function createFieldsetTextFieldHelper(
        array $params
    ): DynamicDataHelperInterface
    {
        $ddHelper = $this->createHelper($params);
        $argument = new DynamicDataHelperArgument([
            DynamicDataHelperArgument::NAME_FIELD => 'argument',
            DynamicDataHelperArgument::TYPE_FIELD => 'list',
            DynamicDataHelperArgument::PLACEHOLDER_FIELD => __('Please select subfield', 'builderius'),
            DynamicDataHelperArgument::VALUE_LIST_FIELD => [
                ['value' => 'color', 'title' => 'color'],
                ['value' => 'position', 'title' => 'position'],
                ['value' => 'attachment', 'title' => 'attachment'],
                ['value' => 'size', 'title' => 'size']
            ]
        ]);
        $ddHelper->addArgument($argument);

        return $ddHelper;
    }

    protected function createImageFieldHelper(
        array $params
    ): DynamicDataHelperInterface
    {
        $ddHelper = $this->createHelper($params);
        $argument = new DynamicDataHelperArgument([
            DynamicDataHelperArgument::NAME_FIELD => 'argument',
            DynamicDataHelperArgument::TYPE_FIELD => 'list',
            DynamicDataHelperArgument::PLACEHOLDER_FIELD => __('Please select subfield', 'builderius'),
            DynamicDataHelperArgument::VALUE_LIST_FIELD => [
                ['value' => 'ID', 'title' => 'ID'],
                ['value' => 'name', 'title' => 'name'],
                ['value' => 'path', 'title' => 'path'],
                ['value' => 'url', 'title' => 'url'],
                ['value' => 'width', 'title' => 'width'],
                ['value' => 'height', 'title' => 'height'],
                ['value' => 'full_url', 'title' => 'full_url'],
                ['value' => 'title', 'title' => 'title'],
                ['value' => 'caption', 'title' => 'caption'],
                ['value' => 'description', 'title' => 'description'],
                ['value' => 'alt', 'title' => 'alt'],
                ['value' => 'srcset', 'title' => 'srcset'],
                ['value' => 'sizes', 'title' => 'sizes'],
                ['value' => 'image_meta', 'title' => 'image_meta']
            ]
        ]);
        $ddHelper->addArgument($argument);

        return $ddHelper;
    }

    protected function createFileFieldHelper(
        array $params
    ): DynamicDataHelperInterface
    {
        $ddHelper = $this->createHelper($params);
        $argument = new DynamicDataHelperArgument([
            DynamicDataHelperArgument::NAME_FIELD => 'argument',
            DynamicDataHelperArgument::TYPE_FIELD => 'list',
            DynamicDataHelperArgument::PLACEHOLDER_FIELD => __('Please select subfield', 'builderius'),
            DynamicDataHelperArgument::VALUE_LIST_FIELD => [
                ['value' => 'ID', 'title' => 'ID'],
                ['value' => 'name', 'title' => 'name'],
                ['value' => 'path', 'title' => 'path'],
                ['value' => 'url', 'title' => 'url'],
                ['value' => 'title', 'title' => 'title']
            ]
        ]);
        $ddHelper->addArgument($argument);

        return $ddHelper;
    }

    protected function createKeyValueFieldHelper(
        array $params
    ): DynamicDataHelperInterface
    {
        $ddHelper = $this->createHelper($params);
        $argument = new DynamicDataHelperArgument([
            DynamicDataHelperArgument::NAME_FIELD => 'argument',
            DynamicDataHelperArgument::TYPE_FIELD => 'text',
            DynamicDataHelperArgument::PLACEHOLDER_FIELD => __('Please input key', 'builderius')
        ]);
        $ddHelper->addArgument($argument);

        return $ddHelper;
    }

    protected function createGroupFieldHelper(
        array $field,
        array $params
    ): DynamicDataHelperInterface
    {
        $valueList = [];
        foreach ($field['fields'] as $subField) {
            if (in_array($subField['type'], self::SCALAR_TYPES)) {
                $valueList[] = ['value' => $subField['id'], 'title' => $subField['name']];
            }
        }

        $ddHelper = $this->createHelper($params);
        $argument = new DynamicDataHelperArgument([
            DynamicDataHelperArgument::NAME_FIELD => 'argument',
            DynamicDataHelperArgument::TYPE_FIELD => 'list',
            DynamicDataHelperArgument::PLACEHOLDER_FIELD => __('Please select subfield', 'builderius'),
            DynamicDataHelperArgument::VALUE_LIST_FIELD => $valueList
        ]);
        $ddHelper->addArgument($argument);

        return $ddHelper;
    }

    protected function createPostFieldHelper(
        array $params
    ): DynamicDataHelperInterface
    {
        $ddHelper = $this->createHelper($params);
        $argument = new DynamicDataHelperArgument([
            DynamicDataHelperArgument::NAME_FIELD => 'argument',
            DynamicDataHelperArgument::TYPE_FIELD => 'list',
            DynamicDataHelperArgument::PLACEHOLDER_FIELD => __('Please select subfield', 'builderius'),
            DynamicDataHelperArgument::VALUE_LIST_FIELD => [
                ['value' => 'post_title', 'title' => 'Post title'],
                ['value' => 'ID', 'title' => 'Post ID'],
                ['value' => 'guid', 'title' => 'Post link'],
                ['value' => 'post_date', 'title' => 'Post datetime'],
                ['value' => 'post_modified', 'title' => 'Post modified datetime'],
                ['value' => 'post_content', 'title' => 'Post content'],
                ['value' => 'post_excerpt', 'title' => 'Post excerpt'],
                ['value' => 'post_status', 'title' => 'Post status'],
                ['value' => 'post_type', 'title' => 'Post type'],
                ['value' => 'post_author.user_login', 'title' => 'Author name'],
                ['value' => 'post_author.ID', 'title' => 'Author ID'],
                ['value' => 'post_author.display_name', 'title' => 'Author display name'],
                ['value' => 'post_author.first_name', 'title' => 'Author first name'],
                ['value' => 'post_author.last_name', 'title' => 'Author last name'],
                ['value' => 'post_author.user_email', 'title' => 'Author email'],
                ['value' => 'post_author.avatar_url', 'title' => 'Author avatar'],
            ]
        ]);
        $ddHelper->addArgument($argument);
        $argument = new DynamicDataHelperArgument([
            DynamicDataHelperArgument::NAME_FIELD => 'config',
            DynamicDataHelperArgument::TYPE_FIELD => 'hidden',
            DynamicDataHelperArgument::VALUE_FIELD => [
                'post_title' => ['alias' => 'title', 'field' => 'post_title'],
                'ID' => ['alias' => 'ID', 'field' => 'ID'],
                // The KEY stays `guid`: it is the token already stored in every config whose
                // author picked "Post link", and this map is keyed by that stored token. So
                // changing only the field it resolves to repairs tags that ALREADY exist as well
                // as new ones - which the v1.3.1 migration cannot do, being version-gated.
                'guid' => ['alias' => 'link', 'field' => 'permalink'],
                'post_date' => ['alias' => 'datetime', 'field' => 'post_date'],
                'post_modified' => ['alias' => 'modified_datetime', 'field' => 'post_modified'],
                'post_content' => ['alias' => 'content', 'field' => 'post_content'],
                'post_excerpt' => ['alias' => 'excerpt', 'field' => 'post_excerpt'],
                'post_status' => ['alias' => 'status', 'field' => 'post_status'],
                'post_type' => ['alias' => 'type', 'field' => 'post_type'],
                'post_author.user_login' => ['alias' => 'name', 'field' => 'user_login', 'parent_alias' => 'author', 'parent_field' => 'post_author'],
                'post_author.ID' => ['alias' => 'ID', 'field' => 'ID', 'parent_alias' => 'author', 'parent_field' => 'post_author'],
                'post_author.display_name' => ['alias' => 'display_name', 'field' => 'display_name', 'parent_alias' => 'author', 'parent_field' => 'post_author'],
                'post_author.first_name' => ['alias' => 'first_name', 'field' => 'first_name', 'parent_alias' => 'author', 'parent_field' => 'post_author'],
                'post_author.last_name' => ['alias' => 'last_name', 'field' => 'last_name', 'parent_alias' => 'author', 'parent_field' => 'post_author'],
                'post_author.user_email' => ['alias' => 'email', 'field' => 'user_email', 'parent_alias' => 'author', 'parent_field' => 'post_author'],
                'post_author.avatar_url' => ['alias' => 'avatar', 'field' => 'avatar_url', 'parent_alias' => 'author', 'parent_field' => 'post_author'],
            ]
        ]);
        $ddHelper->addArgument($argument);

        return $ddHelper;
    }

    protected function createUserFieldHelper(
        array $params
    ): DynamicDataHelperInterface
    {
        $ddHelper = $this->createHelper($params);
        $argument = new DynamicDataHelperArgument([
            DynamicDataHelperArgument::NAME_FIELD => 'argument',
            DynamicDataHelperArgument::TYPE_FIELD => 'list',
            DynamicDataHelperArgument::PLACEHOLDER_FIELD => __('Please select subfield', 'builderius'),
            DynamicDataHelperArgument::VALUE_LIST_FIELD => [
                ['value' => 'user_login', 'title' => 'User name'],
                ['value' => 'ID', 'title' => 'User ID'],
                ['value' => 'display_name', 'title' => 'User display name'],
                ['value' => 'first_name', 'title' => 'User first name'],
                ['value' => 'last_name', 'title' => 'User last name'],
                ['value' => 'user_email', 'title' => 'User email'],
                ['value' => 'avatar_url', 'title' => 'User avatar']
            ]
        ]);
        $ddHelper->addArgument($argument);
        $argument = new DynamicDataHelperArgument([
            DynamicDataHelperArgument::NAME_FIELD => 'config',
            DynamicDataHelperArgument::TYPE_FIELD => 'hidden',
            DynamicDataHelperArgument::VALUE_FIELD => [
                'user_login' => ['alias' => 'name', 'field' => 'user_login'],
                'ID' => ['alias' => 'ID', 'field' => 'ID'],
                'display_name' => ['alias' => 'display_name', 'field' => 'display_name'],
                'first_name' => ['alias' => 'first_name', 'field' => 'first_name'],
                'last_name' => ['alias' => 'last_name', 'field' => 'last_name'],
                'user_email' => ['alias' => 'email', 'field' => 'user_email'],
                'avatar_url' => ['alias' => 'avatar', 'field' => 'avatar_url']
            ]
        ]);
        $ddHelper->addArgument($argument);

        return $ddHelper;
    }

    protected function createTaxonomyFieldHelper(
        array $params
    ): DynamicDataHelperInterface
    {
        $ddHelper = $this->createHelper($params);
        $argument = new DynamicDataHelperArgument([
            DynamicDataHelperArgument::NAME_FIELD => 'argument',
            DynamicDataHelperArgument::TYPE_FIELD => 'list',
            DynamicDataHelperArgument::PLACEHOLDER_FIELD => __('Please select subfield', 'builderius'),
            DynamicDataHelperArgument::VALUE_LIST_FIELD => [
                ['value' => 'name', 'title' => 'Name'],
                ['value' => 'slug', 'title' => 'Slug'],
                ['value' => 'term_id', 'title' => 'Term ID'],
                ['value' => 'description', 'title' => 'Description'],
                ['value' => 'taxonomy', 'title' => 'Taxonomy']
            ]
        ]);
        $ddHelper->addArgument($argument);
        $argument = new DynamicDataHelperArgument([
            DynamicDataHelperArgument::NAME_FIELD => 'config',
            DynamicDataHelperArgument::TYPE_FIELD => 'hidden',
            DynamicDataHelperArgument::VALUE_FIELD => [
                'name' => ['alias' => 'name', 'field' => 'name'],
                'slug' => ['alias' => 'slug', 'field' => 'slug'],
                'term_id' => ['alias' => 'term_id', 'field' => 'term_id'],
                'description' => ['alias' => 'description', 'field' => 'description'],
                'taxonomy' => ['alias' => 'taxonomy', 'field' => 'taxonomy']
            ]
        ]);
        $ddHelper->addArgument($argument);

        return $ddHelper;
    }
    abstract protected function getDefaultParams(array $field, int $idx);

    protected function addScalarFieldHelper(array $field, int $idx): static
    {
        $params = $this->getDefaultParams($field, $idx);
        $this->ddHelpers[$params[DynamicDataHelper::NAME_FIELD]] = $this->createHelper($params);

        return $this;
    }

    protected function addArrayFieldHelper(array $field, int $idx): static
    {
        $params = $this->getDefaultParams($field, $idx);
        $ddHelper = $this->createHelper($params);
        $ddHelper->setType('array');
        $this->ddHelpers[$params[DynamicDataHelper::NAME_FIELD]] = $ddHelper;

        return $this;
    }

    protected function addBackgroundFieldHelper(array $field, int $idx): static
    {
        $params = $this->getDefaultParams($field, $idx, true);
        $this->ddHelpers[$params[DynamicDataHelper::NAME_FIELD]] = $this->createBackgroundFieldHelper($params);

        return $this;
    }

    protected function addFieldsetTextFieldHelper(array $field, int $idx): static
    {
        $params = $this->getDefaultParams($field, $idx, true);
        $this->ddHelpers[$params[DynamicDataHelper::NAME_FIELD]] = $this->createFieldsetTextFieldHelper($params);

        return $this;
    }

    protected function addImageFieldHelper(array $field, int $idx): static
    {
        $params = $this->getDefaultParams($field, $idx, true);
        $this->ddHelpers[$params[DynamicDataHelper::NAME_FIELD]] = $this->createImageFieldHelper($params);

        return $this;
    }

    protected function addFileFieldHelper(array $field, int $idx): static
    {
        $params = $this->getDefaultParams($field, $idx, true);
        $this->ddHelpers[$params[DynamicDataHelper::NAME_FIELD]] = $this->createFileFieldHelper($params);

        return $this;
    }

    abstract protected function addKeyValueFieldHelper(array $field, int $idx): static;

    abstract protected function addGroupFieldHelper(array $field, int $idx): static;

    abstract protected function addPostFieldHelper(array $field, int $idx): static;

    abstract protected function addUserFieldHelper(array $field, int $idx): static;

    /**
     * @inheritDoc
     */
    public function getDynamicDataHelpers(): array
    {
        if (function_exists('rwmb_get_registry')) {
            $field_registry = rwmb_get_registry('field');
            $fields = $field_registry->get_by_object_type(static::LOCATION);
            $processed_fields = [];
            foreach ($fields as $group_fields) {
                $k = 0;
                foreach ($group_fields as $field) {
                    if (!empty($field['id']) && !in_array($field['id'], $processed_fields) && !empty($field['name'])) {
                        if ($field['clone'] === false && $field['multiple'] === false) {
                            $k++;
                            if ($field['type'] === 'background') {
                                $this->addBackgroundFieldHelper($field, $k);
                            } elseif ($field['type'] === 'fieldset_text') {
                                $this->addFieldsetTextFieldHelper($field, $k);
                            } elseif (in_array($field['type'], ['file_advanced', 'file_upload'])) {
                                $this->addFileFieldHelper($field, $k);
                            } elseif (in_array($field['type'], ['image_advanced', 'image_upload', 'single_image'])) {
                                $this->addImageFieldHelper($field, $k);
                            } elseif ($field['type'] === 'group') {
                                $this->addGroupFieldHelper($field, $k);
                            } elseif ($field['type'] === 'post') {
                                $this->addPostFieldHelper($field, $k);
                            } elseif ($field['type'] === 'user') {
                                $this->addUserFieldHelper($field, $k);
                            } else {
                                $this->addScalarFieldHelper($field, $k);
                            }
                        } elseif ($field['type'] === 'key_value') {
                            $this->addKeyValueFieldHelper($field, $k);
                        } elseif ($field['type'] === 'image') {
                            $this->addImageArrayFieldHelper($field, $k);
                        } else {
                            $this->addArrayFieldHelper($field, $k);
                        }
                        $processed_fields[] = $field['id'];
                    }
                }
            }
        }

        return $this->ddHelpers;
    }

    public function getDynamicDataHelper(string $name): ?DynamicDataHelperInterface
    {
        if ($this->hasDynamicDataHelper($name)) {
            return $this->ddHelpers[$name];
        }

        return null;
    }

    public function hasDynamicDataHelper(string $name): bool
    {
        return array_key_exists($name, $this->ddHelpers);
    }
}