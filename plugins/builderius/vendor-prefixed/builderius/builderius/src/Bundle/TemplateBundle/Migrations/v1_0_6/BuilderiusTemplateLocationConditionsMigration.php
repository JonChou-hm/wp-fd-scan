<?php

namespace Builderius\Bundle\TemplateBundle\Migrations\v1_0_6;

use Builderius\Bundle\TemplateBundle\Model\BuilderiusTemplate;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplatePostType;
use Builderius\Swoop\Bundle\MigrationBundle\Migration\Migration;

class BuilderiusTemplateLocationConditionsMigration implements Migration
{
    const VERSION = '1.0.6';

    public function up(\wpdb $wpdb)
    {
        // Get all template posts
        $templatePosts = $wpdb->get_results(
            "SELECT ID FROM {$wpdb->posts} WHERE post_type = '" . BuilderiusTemplatePostType::POST_TYPE . "'"
        );

        foreach ($templatePosts as $post) {
            $this->updateTemplateApplyRulesConfig($post->ID);
        }
    }

    private function updateTemplateApplyRulesConfig(int $postId): void
    {
        // Get the apply rules config
        $rawConfig = get_post_meta($postId, BuilderiusTemplate::APPLY_RULES_CONFIG_FIELD, true);
        $config = json_decode($rawConfig, true);
        
        if (!is_array($config)) {
            return;
        }

        $updated = false;
        
        // Process the config recursively
        $config = $this->processRulesConfig($config, $updated);
        
        // Update post meta if changes were made
        if ($updated) {
            update_post_meta(
                $postId,
                BuilderiusTemplate::APPLY_RULES_CONFIG_FIELD,
                wp_slash(json_encode($config))
            );
        }
    }

    private function processRulesConfig($config, &$updated)
    {
        if (!is_array($config)) {
            return $config;
        }

        // If this is a rule object with name and operator
        if (isset($config['name']) && isset($config['operator'])) {
            // Update blog_post_with_id to post_id
            if ($config['name'] === 'blog_post_with_id') {
                $config['name'] = 'post_id';
                $updated = true;
            }
            // Update page_with_id to post_id
            elseif ($config['name'] === 'page_with_id') {
                $config['name'] = 'post_id';
                $updated = true;
            }
            
            // Update operator 'is' to 'equals'
            if ($config['operator'] === 'is') {
                $config['operator'] = 'equals';
                $updated = true;
            }
        }

        // Process nested rules
        if (isset($config['conditions']) && is_array($config['conditions'])) {
            $config['conditions'] = $this->processRulesConfig($config['conditions'], $updated);
        }
        
        // Process rules array
        if (isset($config['rules']) && is_array($config['rules'])) {
            foreach ($config['rules'] as $key => $rule) {
                $config['rules'][$key] = $this->processRulesConfig($rule, $updated);
            }
        }

        return $config;
    }
}