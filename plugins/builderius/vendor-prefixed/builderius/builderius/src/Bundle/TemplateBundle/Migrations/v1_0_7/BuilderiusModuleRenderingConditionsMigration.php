<?php

namespace Builderius\Bundle\TemplateBundle\Migrations\v1_0_7;

use Builderius\Bundle\SavedFragmentBundle\Model\BuilderiusSavedFragment;
use Builderius\Bundle\SavedFragmentBundle\Registration\BuilderiusSavedFragmentPostType;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplatePostType;
use Builderius\Bundle\VCSBundle\Model\BuilderiusBranch;
use Builderius\Bundle\VCSBundle\Model\BuilderiusCommit;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusBranchHeadCommitPostType;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusBranchPostType;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusCommitPostType;
use Builderius\Swoop\Bundle\MigrationBundle\Migration\Migration;

/**
 * Migration to convert is_empty_post_content and post_word_count conditions
 * to the unified post_content condition
 */
class BuilderiusModuleRenderingConditionsMigration implements Migration
{
    const VERSION = '1.0.7';

    public function up(\wpdb $wpdb)
    {
        // Process commits
        $commitPosts = $wpdb->get_results(
            "SELECT ID FROM {$wpdb->posts} WHERE post_type = '" . BuilderiusCommitPostType::POST_TYPE . "' AND post_content != 'null' AND post_content IS NOT NULL"
        );

        foreach ($commitPosts as $post) {
            $this->updateCommitConfig($post->ID);
        }

        // Process head commits (not committed config)
        $headCommitPosts = $wpdb->get_results(
            "SELECT ID FROM {$wpdb->posts} WHERE post_type = '" . BuilderiusBranchHeadCommitPostType::POST_TYPE . "'"
        );

        foreach ($headCommitPosts as $post) {
            $this->updateHeadCommitConfig($post->ID);
        }

        // Process saved fragments
        $savedFragmentPosts = $wpdb->get_results(
            "SELECT ID FROM {$wpdb->posts} WHERE post_type = '" . BuilderiusSavedFragmentPostType::POST_TYPE . "'"
        );

        foreach ($savedFragmentPosts as $post) {
            $this->updateSavedFragmentConfig($post->ID);
        }
    }

    private function updateCommitConfig(int $postId): void
    {
        // Get the commit config
        $rawConfig = get_post_meta($postId, BuilderiusCommit::CONTENT_CONFIG_FIELD, true);
        $config = json_decode($rawConfig, true);
        
        if (!is_array($config)) {
            return;
        }

        $updated = false;
        
        // Process modules in the config
        if (isset($config['modules']) && is_array($config['modules'])) {
            $config['modules'] = $this->processModules($config['modules'], $updated);
        }
        
        // Update post meta if changes were made
        if ($updated) {
            update_post_meta(
                $postId,
                BuilderiusCommit::CONTENT_CONFIG_FIELD,
                wp_slash(json_encode($config))
            );
        }
    }

    private function updateHeadCommitConfig(int $postId): void
    {
        // Get the not committed config
        $rawConfig = get_post_meta($postId, BuilderiusBranch::NOT_COMMITTED_CONFIG_FIELD, true);
        $config = json_decode($rawConfig, true);
        
        if (!is_array($config)) {
            return;
        }

        $updated = false;
        
        // Process modules in the config
        if (isset($config['modules']) && is_array($config['modules'])) {
            $config['modules'] = $this->processModules($config['modules'], $updated);
        }
        
        // Update post meta if changes were made
        if ($updated) {
            update_post_meta(
                $postId,
                BuilderiusBranch::NOT_COMMITTED_CONFIG_FIELD,
                wp_slash(json_encode($config))
            );
        }
    }

    private function updateSavedFragmentConfig(int $postId): void
    {
        // Get the saved fragment static config
        $rawConfig = get_post_meta($postId, BuilderiusSavedFragment::STATIC_CONTENT_CONFIG_FIELD, true);
        $config = json_decode($rawConfig, true);
        
        if (!is_array($config)) {
            return;
        }

        $updated = false;
        
        // Process modules in the config
        if (isset($config['modules']) && is_array($config['modules'])) {
            $config['modules'] = $this->processModules($config['modules'], $updated);
        }
        
        // Update post meta if changes were made
        if ($updated) {
            update_post_meta(
                $postId,
                BuilderiusSavedFragment::STATIC_CONTENT_CONFIG_FIELD,
                wp_slash(json_encode($config))
            );
        }
        
        // Also process dynamic config
        $rawDynamicConfig = get_post_meta($postId, BuilderiusSavedFragment::DYNAMIC_CONTENT_CONFIG_FIELD, true);
        $dynamicConfig = json_decode($rawDynamicConfig, true);
        
        if (!is_array($dynamicConfig)) {
            return;
        }
        
        $dynamicUpdated = false;
        
        // Process modules in the dynamic config
        if (isset($dynamicConfig['modules']) && is_array($dynamicConfig['modules'])) {
            $dynamicConfig['modules'] = $this->processModules($dynamicConfig['modules'], $dynamicUpdated);
        }
        
        // Update post meta if changes were made
        if ($dynamicUpdated) {
            update_post_meta(
                $postId,
                BuilderiusSavedFragment::DYNAMIC_CONTENT_CONFIG_FIELD,
                wp_slash(json_encode($dynamicConfig))
            );
        }
    }

    private function processModules(array $modules, &$updated): array
    {
        foreach ($modules as $moduleId => &$module) {
            if (isset($module['settings']) && is_array($module['settings'])) {
                foreach ($module['settings'] as &$setting) {
                    if ($setting['name'] === 'visibilityCondition' && 
                        isset($setting['value']) && 
                        is_array($setting['value'])) {
                        // Process the visibility condition
                        $newValue = $this->processVisibilityCondition($setting['value'], $updated);
                        if ($newValue !== $setting['value']) {
                            $setting['value'] = $newValue;
                        }
                    }
                }
            }
        }
        
        return $modules;
    }

    private function processVisibilityCondition(array $condition, &$updated): array
    {
        // Process rules recursively
        if (isset($condition['rules']) && is_array($condition['rules'])) {
            foreach ($condition['rules'] as $key => &$rule) {
                if (isset($rule['type']) && $rule['type'] === 'group' && isset($rule['rules'])) {
                    // Recursive processing for nested groups
                    $rule = $this->processVisibilityCondition($rule, $updated);
                } else if (isset($rule['name'])) {
                    // Process individual conditions
                    $newRule = $this->migrateCondition($rule);
                    if ($newRule !== $rule) {
                        $rule = $newRule;
                        $updated = true;
                    }
                }
            }
        }

        // Handle single condition format (i1 wrapper)
        if (isset($condition['i1']) && is_array($condition['i1'])) {
            $condition['i1'] = $this->processVisibilityCondition($condition['i1'], $updated);
        }

        return $condition;
    }

    private function migrateCondition(array $rule): array
    {
        // Migrate is_empty_post_content to post_content
        if ($rule['name'] === 'is_empty_post_content') {
            $rule['name'] = 'post_content';
            
            // Convert operator and value - now using is_empty operator with true/false values
            if (isset($rule['operator']) && isset($rule['value'])) {
                $rule['operator'] = 'is_empty';
                // Keep the original true/false value
                // $rule['value'] stays as 'true' or 'false'
            }
        }
        
        // Migrate post_word_count to post_content
        else if ($rule['name'] === 'post_word_count') {
            $rule['name'] = 'post_content';
            
            // Convert operator - handle both named operators and symbols
            if (isset($rule['operator'])) {
                switch ($rule['operator']) {
                    case '==':
                    case 'equal':
                        $rule['operator'] = 'word_count_equals';
                        break;
                    case '<':
                    case 'less':
                        $rule['operator'] = 'word_count_less';
                        break;
                    case '>':
                    case 'greater':
                        $rule['operator'] = 'word_count_greater';
                        break;
                }
            }
        }

        return $rule;
    }
}