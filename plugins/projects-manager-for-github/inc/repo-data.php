<?php
if (!defined('ABSPATH')) {
    exit;
}

class PROJMAFO_Repo_Meta_Box
{
    public function __construct()
    {
        add_action('add_meta_boxes', [$this, 'add_meta_boxes']);
    }

    public function add_meta_boxes()
    {
        add_meta_box(
            'projmafo_repo_details',
            __('GitHub Repository Details', 'projects-manager-for-github'),
            [$this, 'render_repo_details_metabox'],
            'projmafo_projects',
            'normal',
            'high'
        );
    }

    public function render_repo_details_metabox($post)
    {
        $fields = [
            'repo_url'           => __('Repository URL', 'projects-manager-for-github'),
            'repo_owner'         => __('Owner', 'projects-manager-for-github'),
            'repo_name'          => __('Repo Name', 'projects-manager-for-github'),
            'repo_full_name'     => __('Full Name', 'projects-manager-for-github'),
            'repo_description'   => __('Description', 'projects-manager-for-github'),
            'repo_language'      => __('Primary Language', 'projects-manager-for-github'),
            'repo_stars'         => __('Stars', 'projects-manager-for-github'),
            'repo_forks'         => __('Forks', 'projects-manager-for-github'),
            'repo_watchers'      => __('Watchers', 'projects-manager-for-github'),
            'repo_created_at'    => __('Created At', 'projects-manager-for-github'),
            'repo_updated_at'    => __('Updated At', 'projects-manager-for-github'),
            'repo_pushed_at'     => __('Last Push', 'projects-manager-for-github'),
            'repo_default_branch'=> __('Default Branch', 'projects-manager-for-github'),
            'repo_topics'        => __('Topics', 'projects-manager-for-github'),
            'sync_status'        => __('Last Sync', 'projects-manager-for-github')
        ];

        echo '<table class="form-table"><tbody>';

        foreach ($fields as $key => $label) {
            $value = get_post_meta($post->ID, $key, true);

            // Format JSON topics
            if ($key === 'repo_topics' && $value) {
                $topics = json_decode($value, true);
                if (is_array($topics)) {
                    $value = implode(', ', $topics);
                }
            }

            echo "<tr>
                    <th><label>" . esc_html($label) . "</label></th>
                    <td><input type='text' value='" . esc_attr($value) . "' readonly style='width:100%; background:#f0f0f0;'></td>
                  </tr>";
        }

        echo '</tbody></table>';

        // Display README
        $readme = get_post_meta($post->ID, 'repo_readme', true);

        if ($readme) {
            echo "<h3>" . esc_html__('README Content', 'projects-manager-for-github') . "</h3>";
            echo "<div style='padding:10px; background:#fff; border:1px solid #ddd; max-height:300px; overflow:auto;'>
                    <pre>" . esc_html($readme) . "</pre>
                  </div>";
        }
    }
}

new PROJMAFO_Repo_Meta_Box();
