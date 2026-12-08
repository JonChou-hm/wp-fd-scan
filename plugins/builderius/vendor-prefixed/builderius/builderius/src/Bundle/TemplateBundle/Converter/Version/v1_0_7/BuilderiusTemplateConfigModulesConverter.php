<?php

namespace Builderius\Bundle\TemplateBundle\Converter\Version\v1_0_7;

use Builderius\Bundle\ModuleBundle\Model\BuilderiusModule;
use Builderius\Bundle\TemplateBundle\Converter\ConfigToHierarchicalConfigConverter;
use Builderius\Bundle\TemplateBundle\Converter\Version\BuilderiusTemplateConfigVersionConverterInterface;
use Builderius\Bundle\TemplateBundle\Converter\Version\BuilderiusTemplateConfigVersionOrderedConverterInterface;

/**
 * Migrates is_empty_post_content, is_empty_post_excerpt, post_word_count, has_featured_image and post_comments_allowed conditions to unified conditions
 */
class BuilderiusTemplateConfigModulesConverter implements BuilderiusTemplateConfigVersionConverterInterface,
    BuilderiusTemplateConfigVersionOrderedConverterInterface
{
    public function getVersion(): ?string
    {
        return '1.0.7';
    }

    public function getOrder(): int
    {
        return 10;
    }

    public function convert(array $config, ?string $ownerPostType = null): array
    {
        if (isset($config[ConfigToHierarchicalConfigConverter::CONFIG_MODULES_KEY])
            && is_array($config[ConfigToHierarchicalConfigConverter::CONFIG_MODULES_KEY])) {
            foreach ($config[ConfigToHierarchicalConfigConverter::CONFIG_MODULES_KEY] as $moduleId => $moduleConfig) {
                if (isset($moduleConfig[BuilderiusModule::SETTINGS_FIELD]) && 
                    is_array($moduleConfig[BuilderiusModule::SETTINGS_FIELD])) {
                    foreach ($moduleConfig[BuilderiusModule::SETTINGS_FIELD] as $i => $settConfig) {
                        if ($settConfig['name'] === 'visibilityCondition' && 
                            isset($settConfig['value']) && 
                            is_array($settConfig['value'])) {
                            // Process the visibility condition
                            $updatedValue = $this->processVisibilityCondition($settConfig['value']);
                            if ($updatedValue !== $settConfig['value']) {
                                $config[ConfigToHierarchicalConfigConverter::CONFIG_MODULES_KEY][$moduleId][BuilderiusModule::SETTINGS_FIELD][$i]['value'] = $updatedValue;
                            }
                        }
                    }
                }
            }
        }

        return $config;
    }

    private function processVisibilityCondition(array $condition): array
    {
        // Process rules recursively
        if (isset($condition['rules']) && is_array($condition['rules'])) {
            foreach ($condition['rules'] as $key => $rule) {
                if (isset($rule['type']) && $rule['type'] === 'group' && isset($rule['rules'])) {
                    // Recursive processing for nested groups
                    $condition['rules'][$key] = $this->processVisibilityCondition($rule);
                } else if (isset($rule['name'])) {
                    // Process individual conditions
                    $condition['rules'][$key] = $this->migrateCondition($rule);
                }
            }
        }

        // Handle single condition format (i1 wrapper)
        if (isset($condition['i1']) && is_array($condition['i1'])) {
            $condition['i1'] = $this->processVisibilityCondition($condition['i1']);
        }

        return $condition;
    }

    private function migrateCondition(array $rule): array
    {
        // Migrate is_empty_post_content to post_content
        if ($rule['name'] === 'is_empty_post_content') {
            $rule['name'] = 'post_content';
            
            // Convert operator and value
            if (isset($rule['operator']) && isset($rule['value'])) {
                if ($rule['operator'] === '==' && $rule['value'] === 'true') {
                    $rule['operator'] = 'is_empty';
                    $rule['value'] = '';
                } else if ($rule['operator'] === '==' && $rule['value'] === 'false') {
                    $rule['operator'] = 'is_not_empty';
                    $rule['value'] = '';
                }
            }
        }
        
        // Migrate is_empty_post_excerpt to post_excerpt
        else if ($rule['name'] === 'is_empty_post_excerpt') {
            $rule['name'] = 'post_excerpt';
            
            // Convert operator and value
            if (isset($rule['operator']) && isset($rule['value'])) {
                if ($rule['operator'] === 'select_equals' && $rule['value'] === 'true') {
                    $rule['operator'] = 'is_empty';
                    $rule['value'] = 'true';
                } else if ($rule['operator'] === 'select_equals' && $rule['value'] === 'false') {
                    $rule['operator'] = 'is_empty';
                    $rule['value'] = 'false';
                }
            }
        }
        
        // Migrate post_word_count to post_content
        else if ($rule['name'] === 'post_word_count') {
            $rule['name'] = 'post_content';
            
            // Convert operator
            if (isset($rule['operator'])) {
                switch ($rule['operator']) {
                    case '==':
                        $rule['operator'] = 'word_count_equals';
                        break;
                    case '<':
                        $rule['operator'] = 'word_count_less';
                        break;
                    case '>':
                        $rule['operator'] = 'word_count_greater';
                        break;
                }
            }
        }
        
        // Migrate post_has_category to post_category
        else if ($rule['name'] === 'post_has_category') {
            $rule['name'] = 'post_category';
        }
        
        // Migrate post_has_tag to post_tag
        else if ($rule['name'] === 'post_has_tag') {
            $rule['name'] = 'post_tag';
        }
        
        // Migrate has_featured_image to featured_image
        else if ($rule['name'] === 'has_featured_image') {
            $rule['name'] = 'featured_image';
            
            // Convert operator and value
            if (isset($rule['operator']) && isset($rule['value'])) {
                // Handle both boolean and string values
                $value = $rule['value'];
                if (is_bool($value)) {
                    $value = $value ? 'true' : 'false';
                }
                
                if ($rule['operator'] === 'equal' && $value === 'true') {
                    $rule['operator'] = 'is_empty';
                    $rule['value'] = 'false';
                } else if ($rule['operator'] === 'equal' && $value === 'false') {
                    $rule['operator'] = 'is_empty';
                    $rule['value'] = 'true';
                }
            }
        }
        
        // Migrate post_comments_allowed to post_comments
        else if ($rule['name'] === 'post_comments_allowed') {
            $rule['name'] = 'post_comments';
            
            // Convert operator from == or equal to allowed
            if (isset($rule['operator']) && ($rule['operator'] === '==' || $rule['operator'] === 'equal')) {
                $rule['operator'] = 'allowed';
            }
            
            // Convert boolean values to strings
            if (isset($rule['value']) && is_bool($rule['value'])) {
                $rule['value'] = $rule['value'] ? 'true' : 'false';
            }
        }
        
        // Convert select_* operators to standard operators
        if (isset($rule['operator'])) {
            switch ($rule['operator']) {
                case 'select_equals':
                    $rule['operator'] = 'equal';
                    break;
                case 'select_not_equals':
                    $rule['operator'] = 'not_equal';
                    break;
                case 'select_in':
                    $rule['operator'] = 'in';
                    break;
                case 'select_not_in':
                    $rule['operator'] = 'not_in';
                    break;
            }
        }

        return $rule;
    }
}