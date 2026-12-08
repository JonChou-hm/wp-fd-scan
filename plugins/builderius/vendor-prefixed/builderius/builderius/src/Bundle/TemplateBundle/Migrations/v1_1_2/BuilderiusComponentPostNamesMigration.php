<?php

namespace Builderius\Bundle\TemplateBundle\Migrations\v1_1_2;

use Builderius\Swoop\Bundle\MigrationBundle\Migration\Migration;

class BuilderiusComponentPostNamesMigration implements Migration
{
    const VERSION = '1.1.2';

    public function up(\wpdb $wpdb)
    {
        // Get all builderius_component posts that have hyphens in post_name
        $componentPosts = $wpdb->get_results(
            "SELECT ID, post_name FROM {$wpdb->posts} 
             WHERE post_type = 'builderius_component' 
             AND post_name LIKE '%-%'"
        );

        $updateCount = 0;
        
        foreach ($componentPosts as $post) {
            $newPostName = str_replace('-', '_', $post->post_name);
            
            // Only update if the name actually changes
            if ($newPostName !== $post->post_name) {
                // Check if a component with the new name already exists
                $existingPost = $wpdb->get_var($wpdb->prepare(
                    "SELECT ID FROM {$wpdb->posts} 
                     WHERE post_type = 'builderius_component' 
                     AND post_name = %s 
                     AND ID != %d",
                    $newPostName,
                    $post->ID
                ));
                
                if (!$existingPost) {
                    // Safe to update
                    $wpdb->update(
                        $wpdb->posts,
                        ['post_name' => $newPostName],
                        ['ID' => $post->ID],
                        ['%s'],
                        ['%d']
                    );
                    $updateCount++;
                } else {
                    error_log("Builderius Migration v1.1.2: Skipped component ID {$post->ID} - name '{$newPostName}' already exists");
                }
            }
        }
        
        error_log("Builderius Migration v1.1.2: Updated post_name for {$updateCount} component posts");
    }
}