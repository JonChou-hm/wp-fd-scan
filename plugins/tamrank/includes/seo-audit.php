<?php
/**
 * Tam Rank™ SEO Audit
 */

if (!defined('ABSPATH')) {
    exit;
}

class TamRank_SEO_Audit
{

    /**
     * Audit a specific post
     * Uses same algorithm as meta box live score for consistency
     */
    /**
     * Audit a specific post
     * Uses centralized TamRank_Meta_Calculator for consistency
     */
    public function audit_post($post)
    {
        // Collect data
        $focus_keyword = (string) get_post_meta($post->ID, '_tam_rank_focus_keyword', true);
        $meta_title = (string) get_post_meta($post->ID, '_tam_rank_meta_title', true);
        $meta_description = (string) get_post_meta($post->ID, '_tam_rank_meta_description', true);
        $custom_slug = (string) get_post_meta($post->ID, '_tam_rank_custom_slug', true);

        // Fallbacks
        if (empty($meta_title)) {
            $meta_title = isset($post->post_title) ? (string) $post->post_title : '';
        }
        $slug = $custom_slug !== '' ? $custom_slug : (isset($post->post_name) ? (string) $post->post_name : '');

        // Perform analysis
        $data = [
            'title' => $meta_title,
            'description' => $meta_description,
            'focus_keyword' => $focus_keyword,
            'slug' => $slug
        ];

        // Use the centralized calculator
        if (class_exists('TamRank_Meta_Calculator')) {
            $analysis = TamRank_Meta_Calculator::analyze($data);
            $overall_score = $analysis['total_score'];
            $details = $analysis['details'];
        } else {
            // Should not happen, but safe fallback
            $overall_score = 0;
            $details = [];
        }

        // Generate recommendations
        $recommendations = $this->generate_recommendations($details);

        return array(
            'score' => $overall_score,
            'overall_score' => $overall_score, // For backward compatibility
            'details' => $details,
            'recommendations' => $recommendations
        );
    }


    /**
     * Generate recommendations based on audit results
     */
    private function generate_recommendations($details)
    {
        $recommendations = array();

        // Check each detail for issues
        foreach ($details as $check => $result) {
            // Ensure result has required keys
            if (!isset($result['passed']) || !isset($result['issues'])) {
                continue;
            }

            if (!$result['passed'] && !empty($result['issues'])) {
                $check_name = isset($result['name']) ? $result['name'] : ucfirst(str_replace('_', ' ', $check));
                foreach ($result['issues'] as $issue) {
                    $recommendations[] = $check_name . ': ' . $issue;
                }
            }
        }

        // Add general recommendations
        if (empty($recommendations)) {
            $recommendations[] = __('Great! Your page scores well on all SEO aspects.', 'tam-rank');
        } else {
            $recommendations[] = __('Improve the points above for a better SEO score.', 'tam-rank');
        }

        return $recommendations;
    }
}
