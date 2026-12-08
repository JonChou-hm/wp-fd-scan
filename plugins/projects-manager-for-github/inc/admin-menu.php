<?php

if (!defined('ABSPATH')) {
    exit;
}

class PROJMAFO_AdminMenu
{

    public function __construct()
    {
        add_action('admin_menu', [$this, 'register_plugin_menu']);
        add_action('init', [$this, 'projmafo_register_cpt_projects'], 20);
        add_action('admin_menu', [$this, 'reorder_projmafo_submenu'], 99);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_styles']);
    }

    public function register_plugin_menu()
    {
        add_menu_page(
            __('GitHub Projects Manager', 'projects-manager-for-github'),
            __('GitHub Projects', 'projects-manager-for-github'),
            'manage_options',
            'projmafo-dashboard',
            [$this, 'render_main_page'],
            'dashicons-buddicons-buddypress-logo',
            30
        );

        // Add New submenu (correct slug)
        add_submenu_page(
            'projmafo-dashboard',
            __('Add New', 'projects-manager-for-github'),
            __('Add New', 'projects-manager-for-github'),
            'manage_options',
            'projmafo-add-new',
            [$this, 'render_main_page']
        );
    }

    public function reorder_projmafo_submenu()
    {
        global $submenu;

        if (!isset($submenu['projmafo-dashboard'])) {
            return;
        }

        $add_new = null;

        foreach ($submenu['projmafo-dashboard'] as $key => $item) {
            if ($item[2] === 'projmafo-add-new') {
                $add_new = $item;
                unset($submenu['projmafo-dashboard'][$key]);
                break;
            }
        }

        if ($add_new) {
            $submenu['projmafo-dashboard'] = array_merge([$add_new], $submenu['projmafo-dashboard']);
        }
    }

    public function projmafo_register_cpt_projects()
    {
        $labels = array(
            'name'               => __('All Projects', 'projects-manager-for-github'),
            'singular_name'      => __('Project', 'projects-manager-for-github'),
            'menu_name'          => __('All Projects', 'projects-manager-for-github'),
            'all_items'          => __('All Projects', 'projects-manager-for-github'),
            'add_new'            => __('Add New', 'projects-manager-for-github'),
            'add_new_item'       => __('Add New Project', 'projects-manager-for-github'),
            'edit_item'          => __('Edit Project', 'projects-manager-for-github'),
            'view_item'          => __('View Project', 'projects-manager-for-github'),
            'view_items'         => __('View Projects', 'projects-manager-for-github'),
            'search_items'       => __('Search Projects', 'projects-manager-for-github'),
            'not_found'          => __('No projects found', 'projects-manager-for-github'),
            'not_found_in_trash' => __('No projects found in Trash', 'projects-manager-for-github'),
        );

        $args = array(
            'labels'             => $labels,
            'public'             => true,
            'publicly_queryable' => true,
            'show_ui'            => true,
            'show_in_menu'       => 'projmafo-dashboard',
            'query_var'          => true,
            'rewrite'            => array('slug' => 'projects'),
            'capability_type'    => 'post',
            'has_archive'        => true,
            'hierarchical'       => false,
            'menu_position'      => null,
            'supports'           => array('title', 'editor', 'excerpt', 'author', 'thumbnail', 'revisions', 'custom-fields'),
            'show_in_rest'       => true,
        );

        register_post_type('projmafo_projects', $args);
    }

    public function enqueue_admin_styles($hook)
    {
        // Only load on our plugin pages
        if ($hook !== 'toplevel_page_projmafo-dashboard' && $hook !== 'github-projects_page_projmafo-add-new') {
            return;
        }

        wp_enqueue_style('projmafo-admin-styles', false);
        wp_add_inline_style('projmafo-admin-styles', '
            .projmafo-header { margin-bottom: 10px; }
            .projmafo-icon { font-size: 32px; width: 32px; height: 32px; }
            .projmafo-description { font-size: 14px; color: #666; margin-bottom: 30px; }
            .projmafo-fetch-box { 
                background: white; 
                padding: 25px; 
                border: 1px solid #ccd0d4; 
                border-radius: 4px; 
                box-shadow: 0 1px 1px rgba(0,0,0,.04); 
                max-width: 800px; 
            }
            .projmafo-fetch-box h2 { margin-top: 0; font-size: 16px; color: #1d2327; }
            .projmafo-fetch-desc { color: #646970; margin-bottom: 15px; }
            .projmafo-input-group { display: flex; gap: 10px; align-items: center; }
            .projmafo-input { flex: 1; max-width: 400px; }
            .projmafo-btn-icon { margin-top: 4px; }
            .projmafo-examples { margin-top: 10px; font-size: 12px; color: #646970; }
            #projmafo-message-box { margin-top: 20px; max-width: 800px; }
            #projmafo-repo-list { margin-top: 30px; max-width: 800px; }
            
            #projmafo-username:focus {
                border-color: #2271b1;
                box-shadow: 0 0 0 1px #2271b1;
            }

            #projmafo-fetch-btn:disabled {
                opacity: 0.6;
                cursor: not-allowed;
            }
        ');
    }

    public function render_main_page()
    {
        ?>
        <div class="wrap projmafo-wrap">
            <h1 class="projmafo-header">
                <span class="dashicons dashicons-cloud projmafo-icon"></span>
                <?php esc_html_e('GitHub Projects Manager', 'projects-manager-for-github'); ?>
            </h1>

            <p class="projmafo-description">
                <?php esc_html_e('Fetch public GitHub repositories and add them to your projects.', 'projects-manager-for-github'); ?>
            </p>

            <div class="projmafo-fetch-box">
                <h2><?php esc_html_e('Fetch Repository', 'projects-manager-for-github'); ?></h2>
                <p class="projmafo-fetch-desc">
                    <?php 
                    /* translators: %s: format example */
                    printf(
                        esc_html__('Enter a GitHub repository in the format: %s', 'projects-manager-for-github'),
                        '<strong>username</strong>'
                    ); 
                    ?>
                </p>

                <div class="projmafo-input-group">
                    <input type="text"
                        id="projmafo-username"
                        class="regular-text projmafo-input"
                        placeholder="<?php esc_attr_e('e.g., facebook/react', 'projects-manager-for-github'); ?>" />

                    <button id="projmafo-fetch-btn"
                        class="button button-primary button-large">
                        <span class="dashicons dashicons-search projmafo-btn-icon"></span>
                        <?php esc_html_e('Fetch Repository', 'projects-manager-for-github'); ?>
                    </button>
                </div>

                <div class="projmafo-examples">
                    <strong><?php esc_html_e('Examples:', 'projects-manager-for-github'); ?></strong> torvalds, microsoft, vercel
                </div>
            </div>

            <div id="projmafo-message-box"></div>

            <div id="projmafo-repo-list"></div>
        </div>
        <?php
    }
}

new PROJMAFO_AdminMenu();
