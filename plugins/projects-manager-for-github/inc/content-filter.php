<?php
/**
 * Content filter to display GitHub repository metadata on single project pages
 */

if (!defined('ABSPATH')) {
    exit;
}

class PROJMAFO_Content_Filter {
    
    public function __construct() {
        add_filter('the_content', [$this, 'add_repo_metadata_to_content']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_frontend_styles']);
    }
    
    /**
     * Add repository metadata to the post content
     */
    public function add_repo_metadata_to_content($content) {
        // Only run on single projmafo_projects posts
        if (!is_singular('projmafo_projects')) {
            return $content;
        }
        
        // Get the post ID
        $post_id = get_the_ID();
        
        // Build the repository information HTML
        $repo_html = $this->build_repo_html($post_id);
        
        // Append repository info after the content
        return $content . $repo_html;
    }
    
    /**
     * Build the HTML for repository metadata
     */
    private function build_repo_html($post_id) {
        ob_start();
        ?>
        
        <div class="projmafo-repo-info-wrapper">
            <div class="projmafo-repo-box">
                <h3><?php esc_html_e('GitHub Repository Information', 'projects-manager-for-github'); ?></h3>
                
                <?php 
                    $meta_fields = [
                        'repo_url' => __('Repository URL', 'projects-manager-for-github'),
                        'repo_owner' => __('Owner', 'projects-manager-for-github'),
                        'repo_name' => __('Repo Name', 'projects-manager-for-github'),
                        'repo_full_name' => __('Full Name', 'projects-manager-for-github'),
                        'repo_language' => __('Language', 'projects-manager-for-github'),
                        'repo_stars' => __('Stars', 'projects-manager-for-github'),
                        'repo_forks' => __('Forks', 'projects-manager-for-github'),
                        'repo_watchers' => __('Watchers', 'projects-manager-for-github'),
                        'repo_created_at' => __('Created At', 'projects-manager-for-github'),
                        'repo_updated_at' => __('Updated At', 'projects-manager-for-github'),
                        'repo_pushed_at' => __('Last Push', 'projects-manager-for-github'),
                        'repo_default_branch' => __('Default Branch', 'projects-manager-for-github'),
                        'repo_topics' => __('Topics', 'projects-manager-for-github'),
                        'sync_status' => __('Last Sync', 'projects-manager-for-github'),
                    ];

                    foreach ($meta_fields as $key => $label) {
                        $value = get_post_meta($post_id, $key, true);

                        if (!$value) continue;

                        // Handle topics (JSON array)
                        if ($key === "repo_topics") {
                            $topics = json_decode($value, true);
                            if (is_array($topics) && !empty($topics)) {
                                $value = implode(', ', $topics);
                            } else {
                                continue;
                            }
                        }

                        // Make URL clickable
                        if ($key === 'repo_url') {
                            $value = '<a href="' . esc_url($value) . '" target="_blank" rel="noopener noreferrer">' . esc_html($value) . '</a>';
                        }

                        echo '
                        <div class="projmafo-repo-meta-item">
                            <strong>' . esc_html($label) . ':</strong> <span>' . wp_kses_post($value) . '</span>
                        </div>';
                    }
                ?>
            </div>

            <?php 
                $readme = get_post_meta($post_id, 'repo_readme', true);
                if ($readme):
            ?>
                <div class="projmafo-readme-box">
                    <h3><?php esc_html_e('README', 'projects-manager-for-github'); ?></h3>
                    <div class="projmafo-readme-content">
                        <?php echo wp_kses_post(wpautop($readme)); ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
        
        <?php
        return ob_get_clean();
    }
    
    /**
     * Enqueue frontend styles for repository display
     */
    public function enqueue_frontend_styles() {
        if (!is_singular('projmafo_projects')) {
            return;
        }
        
        wp_add_inline_style('wp-block-library', '
            .projmafo-repo-info-wrapper {
                margin-top: 30px;
            }
            .projmafo-repo-box {
                background: #f9fafb;
                padding: 25px;
                border: 1px solid #e5e7eb;
                border-radius: 8px;
                margin-bottom: 25px;
                box-shadow: 0 1px 3px rgba(0,0,0,0.1);
            }
            .projmafo-repo-box h3 {
                margin: 0 0 20px;
                font-size: 1.3em;
                color: #1f2937;
                border-bottom: 2px solid #3b82f6;
                padding-bottom: 10px;
            }
            .projmafo-repo-meta-item {
                padding: 12px 0;
                border-bottom: 1px solid #e5e7eb;
                display: flex;
                flex-wrap: wrap;
            }
            .projmafo-repo-meta-item:last-child {
                border-bottom: none;
            }
            .projmafo-repo-meta-item strong {
                min-width: 150px;
                color: #374151;
                font-weight: 600;
            }
            .projmafo-repo-meta-item span {
                flex: 1;
                color: #6b7280;
            }
            .projmafo-repo-meta-item a {
                color: #3b82f6;
                text-decoration: none;
                word-break: break-all;
            }
            .projmafo-repo-meta-item a:hover {
                text-decoration: underline;
            }
            .projmafo-readme-box {
                background: #ffffff;
                padding: 25px;
                border: 1px solid #e5e7eb;
                border-radius: 8px;
                margin-top: 20px;
                box-shadow: 0 1px 3px rgba(0,0,0,0.1);
            }
            .projmafo-readme-box h3 {
                margin: 0 0 20px;
                font-size: 1.3em;
                color: #1f2937;
                border-bottom: 2px solid #10b981;
                padding-bottom: 10px;
            }
            .projmafo-readme-content {
                color: #374151;
                line-height: 1.7;
                font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            }
            .projmafo-readme-content pre {
                background: #f3f4f6;
                padding: 15px;
                border-radius: 5px;
                overflow-x: auto;
                white-space: pre-wrap;
                word-wrap: break-word;
            }
            @media (max-width: 768px) {
                .projmafo-repo-meta-item {
                    flex-direction: column;
                }
                .projmafo-repo-meta-item strong {
                    margin-bottom: 5px;
                }
            }
        ');
    }
}

new PROJMAFO_Content_Filter();
