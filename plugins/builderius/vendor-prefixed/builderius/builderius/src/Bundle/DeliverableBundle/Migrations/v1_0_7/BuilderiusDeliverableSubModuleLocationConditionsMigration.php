<?php

namespace Builderius\Bundle\DeliverableBundle\Migrations\v1_0_7;

use Builderius\Bundle\DeliverableBundle\Model\BuilderiusDeliverableSubModule;
use Builderius\Bundle\DeliverableBundle\Registration\BulderiusDeliverableSubModulePostType;
use Builderius\Swoop\Bundle\MigrationBundle\Migration\Migration;

class BuilderiusDeliverableSubModuleLocationConditionsMigration implements Migration
{
    const VERSION = '1.0.7';

    public function up(\wpdb $wpdb)
    {
        // Get all deliverable sub module posts
        $dsmPosts = $wpdb->get_results(
            "SELECT ID FROM {$wpdb->posts} WHERE post_type = '" . BulderiusDeliverableSubModulePostType::POST_TYPE . "'"
        );

        foreach ($dsmPosts as $post) {
            $this->updateDeliverableSubModuleApplyRulesConfig($post->ID);
        }
    }

    private function updateDeliverableSubModuleApplyRulesConfig(int $postId): void
    {
        // Get the attributes meta field which contains apply_rules_config
        $rawAttributes = get_post_meta($postId, BuilderiusDeliverableSubModule::ATTRIBUTES_FIELD, true);
        $attributes = json_decode($rawAttributes, true);
        
        if (!is_array($attributes) || !isset($attributes['apply_rules_config'])) {
            return;
        }

        $config = $attributes['apply_rules_config'];
        $updated = false;
        
        // Process the config recursively
        $config = $this->processRulesConfig($config, $updated);
        
        // Update attributes if changes were made
        if ($updated) {
            $attributes['apply_rules_config'] = $config;
            update_post_meta(
                $postId,
                BuilderiusDeliverableSubModule::ATTRIBUTES_FIELD,
                wp_slash(json_encode($attributes))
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