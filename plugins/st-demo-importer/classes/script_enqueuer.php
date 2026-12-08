<?php

class StScript_Enqueuer {

    private $whizzie_instance;

    public function __construct($whizzie_instance) {
        $this->whizzie_instance = $whizzie_instance;
    }

    private static $plugin_page_hooks = array(
        'toplevel_page_stdi_main_welcome_page',
        'st-importer_page_stdemoimporter-wizard',
        'st-importer_page_stdi_premium_templates_submenu',
        'st-importer_page_stdi_free_templates_submenu',
    );

    public function enqueue_scripts($hook) {

        if (in_array($hook, self::$plugin_page_hooks)) {
            add_action('admin_footer', array($this, 'render_support_button'));
        }

        $page_slug = $this->whizzie_instance->get_page_slug();

        if ($hook == 'st-importer_page_stdi_premium_templates_submenu' || $hook == 'toplevel_page_stdi_main_welcome_page' || $hook == 'st-importer_page_stdi_free_templates_submenu') {
            wp_enqueue_style('templates-admin-style', STDI_URL . 'theme-wizard/assets/css/templates.css', array(), STDI_VER);
            wp_register_script('stdi-theme-installation-script', STDI_URL . 'theme-wizard/assets/js/admin-script.js', array('jquery'), time(), true);
            wp_localize_script('stdi-theme-installation-script', 'stdi_admin_params', array(
                'ajaxurl' => esc_url(admin_url('admin-ajax.php')), 
                'wpnonce' => wp_create_nonce('stdi_install_free_theme_nonce'),
                'verify_text' => esc_html('verifying', 'st-demo-importer')
            ));
            wp_enqueue_script('stdi-theme-installation-script');
        }

        if ($hook == 'toplevel_page_stdi_main_welcome_page' || $hook == 'st-importer_page_stdi_premium_templates_submenu' || $hook == 'st-importer_page_stdemoimporter-wizard' || $hook == 'st-importer_page_stdi_free_templates_submenu') {
            wp_enqueue_style('bootstrap-min-css', STDI_URL . 'theme-wizard/assets/css/bootstrap.min.css', array(), STDI_VER);

            remove_all_actions('admin_notices');
            remove_all_actions('all_admin_notices');
        }    

        if ( $hook == 'st-importer_page_stdemoimporter-wizard' ) {
            wp_enqueue_style('theme-wizard-style', STDI_URL . 'theme-wizard/assets/css/theme-wizard-style.css', array(), STDI_VER);
            wp_register_script('theme-wizard-script', STDI_URL . 'theme-wizard/assets/js/theme-wizard-script.js', array('jquery'), time(), true);
            wp_localize_script('theme-wizard-script', 'st_demo_importer_pro_whizzie_params', array(
                'ajaxurl' => esc_url(admin_url('admin-ajax.php')), 
                'wpnonce' => wp_create_nonce('whizzie_nonce'),
                'verify_text' => esc_html('verifying', 'st-demo-importer')
            ));
            wp_enqueue_script('theme-wizard-script');
            wp_enqueue_script('tabs', STDI_URL . 'theme-wizard/assets/js/tab.js', array('jquery'), STDI_VER, true);
            wp_enqueue_script('wp-notify-popup', STDI_URL . 'theme-wizard/assets/js/notify.min.js', array('jquery'), STDI_VER, true);
        }
        
        wp_enqueue_style('st-demo-importer-font', $this->st_demo_importer_pro_admin_font_url(), array(), STDI_VER);
        wp_enqueue_style('custom-admin-style', STDI_URL . 'theme-wizard/assets/css/getstart.css', array(), STDI_VER);
    }

    public function render_support_button() { ?>
        <style>
            .stdi-support-fab {
                position: fixed;
                bottom: 28px;
                right: 24px;
                z-index: 99999;
                display: flex;
                align-items: center;
                gap: 0;
                background: #3B3664;
                color: #fff;
                text-decoration: none;
                border-radius: 50px;
                box-shadow: 0 4px 18px rgba(59,54,100,.35);
                overflow: hidden;
                transition: box-shadow .25s, transform .2s;
            }
            .stdi-support-fab:focus {
                color: #fff
            }
            .stdi-support-fab:hover {
                box-shadow: 0 8px 28px rgba(59,54,100,.45);
                transform: translateY(-2px);
                color: #fff;
                text-decoration: none;
            }
            .stdi-support-fab-icon {
                width: 46px;
                height: 46px;
                flex-shrink: 0;
                display: flex;
                align-items: center;
                justify-content: center;
                background: #FF8534;
                font-size: 20px;
                line-height: 1;
            }
            .stdi-support-fab-label {
                white-space: nowrap;
                font-size: 13px;
                font-weight: 700;
                padding: 0 16px 0 12px;
                font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
                letter-spacing: .01em;
            }
        </style>
        <a class="stdi-support-fab" href="https://striviothemes.com/frequently-asked-questions/" target="_blank" rel="noopener noreferrer" title="<?php esc_attr_e('Support & FAQ', 'st-demo-importer'); ?>">
            <span class="stdi-support-fab-label"><?php esc_html_e('Support & FAQ', 'st-demo-importer'); ?></span>
            <span class="stdi-support-fab-icon">💬</span>
        </a>
        <?php
    }

    public function st_demo_importer_pro_admin_font_url() {
        
        $font_url = '';
        $font_family = array();
        $font_family[] = 'Muli:300,400,600,700,800,900';
        $query_args = array('family' => urlencode(implode('|', $font_family)),);
        $font_url = add_query_arg($query_args, '//fonts.googleapis.com/css');
        return $font_url;
    }
}
