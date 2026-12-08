<?php
/**
 * Template for displaying single GitHub repository posts
 * This template follows WordPress standards for better theme compatibility
 */

if (!defined('ABSPATH')) {
    exit;
}

get_header(); ?>

<div id="primary" class="content-area">
    <main id="main" class="site-main">

        <?php
        while (have_posts()) :
            the_post();
        ?>

            <article id="post-<?php the_ID(); ?>" <?php post_class('projmafo-repo-container'); ?>>
                
                <header class="entry-header">
                    <h1 class="entry-title"><?php the_title(); ?></h1>
                </header>

                <div class="entry-content">
                    <?php the_content(); ?>

                    <div class="repo-box">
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
                                $value = get_post_meta(get_the_ID(), $key, true);

                                if (!$value) continue;

                                if ($key === "repo_topics") {
                                    $topics = json_decode($value, true);
                                    if (is_array($topics)) {
                                        $value = implode(', ', $topics);
                                    }
                                }

                                if ($key === 'repo_url') {
                                    $value = "<a href='" . esc_url($value) . "' target='_blank' rel='noopener'>" . esc_html($value) . "</a>";
                                }

                                echo "
                                <div class='repo-meta-item'>
                                    <strong>" . esc_html($label) . ":</strong> " . wp_kses_post($value) . "
                                </div>";
                            }
                        ?>
                    </div>

                    <?php 
                        $readme = get_post_meta(get_the_ID(), 'repo_readme', true);
                        if ($readme):
                    ?>
                        <div class="readme-box">
                            <h3><?php esc_html_e('README', 'projects-manager-for-github'); ?></h3>
                            <pre style="white-space: pre-wrap;"><?php echo esc_html($readme); ?></pre>
                        </div>
                    <?php endif; ?>
                </div>

            </article>

        <?php
        endwhile;
        ?>

    </main>
</div>

<?php get_footer(); ?>
