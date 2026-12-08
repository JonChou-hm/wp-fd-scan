<?php
/**
 * Gestion des fonctionnalités admin
 *
 * @package Tricot
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Gère l'interface d'administration du plugin
 */
class Tricot_Admin
{
    /** @var Tricot father class */
    private $tricot;
    
    private $language_switcher;
    
    private $wizard_page;
    private $license_page;
    private $manage_languages_page;
    private $glossary_page;
    
    /**
     * Constructeur
     */
    public function __construct(&$tricot)
    {
        $this->tricot = &$tricot;
        // Ajouter les menus
        add_action('admin_menu', array($this, 'add_menu_pages'));
        
        // Enregistrer les assets
        add_action('admin_enqueue_scripts', array($this, 'enqueue_assets'));
        
        //Ajouté le block de traduction sur la page
        add_action('add_meta_boxes', array($this, 'tricot_post_lang_add_meta_boxes'));
        
        add_action('save_post', array($this, 'tricot_post_lang_save_meta_box'), 10, 1);
        
        add_action('admin_init', array($this, 'tricot_admin_init'), 1);

        add_action('admin_notices', array($this, 'domain_change_notice'));

        // Certains thèmes admin-lourds (Salient, Avada, etc.) appellent
        // `remove_all_actions('admin_notices')` pour nettoyer le haut du
        // tableau de bord. On utilise donc `in_admin_header` qui est
        // déclenché par le noyau WordPress juste avant `#wpbody-content`
        // et que ces thèmes ne touchent pas. On hook aussi `all_admin_notices`
        // en secours (certains thèmes laissent l'un ou l'autre).
        add_action('in_admin_header',   array($this, 'trial_banner_notice'));
        add_action('all_admin_notices', array($this, 'trial_banner_notice'));
    }

    /**
     * Flag mémoire pour garantir qu'on n'affiche le bandeau qu'une seule fois
     * même si plusieurs hooks de fallback sont branchés.
     *
     * @since 3.8.1
     */
    private $trial_banner_rendered = false;

    
    public function tricot_admin_init()
    {
        global $pagenow;
        
        // phpcs:ignore
        if ($pagenow == "admin.php" && isset($_GET['page']) && $_GET['page'] == 'tricot-wizard') {
            require_once TRICOT_PATH . 'includes/admin/wizard.php';
            $this->wizard_page = new Tricot_Wizard_Page();
            // phpcs:ignore
            if (isset($_POST) && $_POST && check_admin_referer('tricot_wizard_nonce', 'tricot_wizard_nonce')) {
                $this->wizard_page->save();
            }
        }
        
        // phpcs:ignore
        if ($pagenow == "admin.php" && isset($_GET['page']) && $_GET['page'] == 'tricot-license') {
            require_once TRICOT_PATH . 'includes/admin/license.php';
            $this->license_page = new Tricot_License_Page();
            // phpcs:ignore
            if (isset($_POST) && $_POST) {
                $this->license_page->save();
            }
        }
        
        // phpcs:ignore
        if ($pagenow == "admin.php" && isset($_GET['page']) && $_GET['page'] == 'tricot-manage-languages') {
            require_once TRICOT_PATH . 'includes/admin/manage-languages.php';
            $this->manage_languages_page = new Tricot_Admin_Manage_Languages();
            // phpcs:ignore
            if (isset($_POST) && $_POST) {
                $this->manage_languages_page->save();
            }
        }

        // phpcs:ignore
        if ($pagenow == "admin.php" && isset($_GET['page']) && $_GET['page'] == 'tricot-glossary') {
            require_once TRICOT_PATH . 'includes/admin/glossary.php';
            $this->glossary_page = new Tricot_Admin_Glossary($this->tricot);
            // phpcs:ignore
            if ($this->tricot->license->can("glossary") && isset($_POST) && $_POST) {
                $this->glossary_page->save();
            }
        }
    }

    private function tricot_admin_string($text, $fr_fallback = '')
    {
        $translated = __($text, 'tricot');
        $locale = function_exists('determine_locale') ? determine_locale() : get_locale();

        if (
            $fr_fallback !== ''
            && is_string($locale)
            && strpos($locale, 'fr_') === 0
            && $translated === $text
        ) {
            return $fr_fallback;
        }

        return $translated;
    }
    
    /**
     * Ajoute les pages au menu admin
     */
    public function add_menu_pages()
    {
        // Page principale (toujours affichée)
        add_menu_page(
            __('Tricot', 'tricot'),
            __('Tricot', 'tricot'),
            'manage_options',
            'tricot',
            array($this, 'render_validation_page'),
            'data:image/svg+xml;base64,PD94bWwgdmVyc2lvbj0iMS4wIiBlbmNvZGluZz0iVVRGLTgiPz48c3ZnIHhtbG5zPSJodHRwOi8vd3d3LnczLm9yZy8yMDAwL3N2ZyIgeG1sbnM6eGxpbms9Imh0dHA6Ly93d3cudzMub3JnLzE5OTkveGxpbmsiIHdpZHRoPSI4MyIgaGVpZ2h0PSI4MyIgdmlld0JveD0iMCAwIDgzIDgzIj48Y2lyY2xlIGN4PSI0MS41IiBjeT0iNDEuNSIgcj0iNDEuNSIgZmlsbD0iI2E3YWFhZCIgbWFzaz0idXJsKCNtYXNrdCkiIC8+PG1hc2sgaWQ9Im1hc2t0Ij48cmVjdCB4PSIwIiB5PSIwIiB3aWR0aD0iODMiIGhlaWdodD0iODMiIGZpbGw9IndoaXRlIi8+PGcgdHJhbnNmb3JtPSJ0cmFuc2xhdGUoMjcuMDIyIDE1LjMyNikiID48cGF0aCBkPSJNMTguMTI4LDI1LjE4N3Y5LjVjMCwzLjEuMjgsNS45LDIuODg5LDcuNDQ5LDMuNTQ5LDIuMSw4LjE1Ny0uNDUzLDguMTU3LS40NTN2OC45NzJjLTcuOTY1LDIuMTIyLTExLjI4OS45LTE0Ljk5LTEuODU0LTQuMTI5LTMuMS00Ljg5My04LjA5LTQuODkzLTE0LjExNHYtOS4zQTMzLjUyMSwzMy41MjEsMCwwLDAsMCwyNi4wMzN2LTkuNjhDMTEuNjgzLDE2LjM1MywxMS42MjgsNC43MzMsMTEuODg1LDBoMTBjLjMsMTAuMjE5LTUuODUyLDE2LjQtNy4zNjEsMTYuMzUzLDYuNDUyLjIxNCwxMC43NzYuNjUzLDE0LjQyNSw0LjQxM1YyOS42Yy00LjQxLTQuMi0xMC44MTYtNC40MTQtMTAuODE2LTQuNDE0IiAgLz48L2c+PC9tYXNrPjwvc3ZnPg==',
            99
        );
        
        // Vérifier si la license permet le fonctionnement
        if ($this->tricot->license->license_valid()) {
            
            // Sous-page Dashboard (identique à la page principale mais avec un nom dans le sous-menu)
            add_submenu_page(
                'tricot',
                __('Validation table', 'tricot'),
                __('Validation table', 'tricot'),
                'manage_options',
                'tricot', // Même slug que la page principale
                array($this, 'render_validation_page')
            );
            
            add_submenu_page(
                'tricot',
                __('Translation links and media', 'tricot'),
                __('Translation links and media', 'tricot'),
                'manage_options',
                'tricot-links-medias',
                array($this, 'render_links_medias_page')
            );
            
            // Sous-page pour l'indexation
            add_submenu_page(
                'tricot',
                __('Language management', 'tricot'),
                __('Language management', 'tricot'),
                'manage_options',
                'tricot-manage-languages',
                array($this, 'render_manage_languages_page')
            );
            
            // Sous-page pour le sélecteur de langue
            add_submenu_page(
                'tricot',
                __('Language selector', 'tricot'),
                __('Language selector', 'tricot'),
                'manage_options',
                'tricot-language-switcher',
                array($this, 'render_language_switcher_page')
            );

            add_submenu_page(
                'tricot',
                __('Glossary', 'tricot'),
                __('Glossary', 'tricot'),
                'manage_options',
                'tricot-glossary',
                array($this, 'render_glossary_page')
            );
            
            // Sous-page pour l'indexation
            /*
            add_submenu_page(
                'tricot',
                __('Content detection', 'tricot'),
                __('Content detection', 'tricot'),
                'manage_options',
                'tricot-indexation',
                array($this, 'render_indexation_page')
            );
            */
            add_submenu_page(
                'tricot',
                __('License', 'tricot'),
                __('License', 'tricot'),
                'manage_options',
                'tricot-license',
                array($this, 'render_license_page')
            );
            add_submenu_page(
                'tricot',
                __('Credits', 'tricot'),
                __('Credits', 'tricot'),
                'manage_options',
                'tricot-credit',
                array($this, 'render_credit_page')
            );
            add_submenu_page(
                'tricot',
                __('Advanced settings', 'tricot'),
                __('Advanced settings', 'tricot'),
                'manage_options',
                'tricot-advanced-settings',
                array($this, 'render_advanced_settings_page')
            );
        }
        
        add_submenu_page(
            'tricot',
            __('Setup wizard', 'tricot'),
            __('Setup wizard', 'tricot'),
            'manage_options',
            'tricot-wizard',
            array($this, 'render_wizard_page')
        );

        add_submenu_page(
            null,
            __('Validation import', 'tricot'),
            __('Validation import', 'tricot'),
            'manage_options',
            'tricot-validation-import',
            array($this, 'render_validation_import_page')
        );
    }
    
    /**
     * Enregistre les assets CSS et JS
     *
     * @param string $hook Hook de la page admin
     */
    public function enqueue_assets($hook)
    {
        // Assurez-vous que $hook est bien une chaîne
        $hook = (string)$hook;
        
        $screen = get_current_screen();
        
        if (is_object($screen)) {
            $posttypes = array('post', 'page');
            $custom_post_types = get_post_types(array(
                'public' => true,
                '_builtin' => false
            ), 'names');
            
            $posttypes = array_merge($posttypes, $custom_post_types);
            if (in_array($screen->post_type, $posttypes)) {
                wp_enqueue_script(
                    'tricot-post-slug',
                    TRICOT_URL . 'assets/js/post-slug.js',
                    array('jquery'),
                    TRICOT_VERSION,
                    true
                );
                wp_localize_script('tricot-post-slug', 'tricotSettings', array(
                    'ajaxurl' => admin_url('admin-ajax.php'),
                    'nonce' => wp_create_nonce('tricot_nonce'),
                ));
                wp_enqueue_style(
                    'tricot-metabox',
                    TRICOT_URL . 'assets/css/main.css',
                    array(),
                    TRICOT_VERSION
                );
            }
        }

        if (in_array($hook, array('nav-menus.php'))) {
            wp_enqueue_script(
                    'tricot-admin-menu',
                    TRICOT_URL . 'assets/js/admin_menu.js',
                    array('jquery'),
                    TRICOT_VERSION,
                    true
            );
        }
        
        if (!in_array($hook, array('toplevel_page_tricot',
            'tricot_page_tricot-manage-languages',
            'tricot_page_tricot-indexation',
            'tricot_page_tricot-language-switcher',
            'tricot_page_tricot-glossary',
            'tricot_page_tricot-advanced-settings',
            'tricot_page_tricot-license',
            'tricot_page_tricot-credit',
            'tricot_page_tricot-validation-import',
            'admin_page_tricot-validation-import',
            'tricot_page_tricot-wizard',
            'tricot_page_tricot-links-medias'))) {
            return;
        }
        
        // Enregistrer Google Material Icons
        wp_enqueue_style('material-icons', 'https://fonts.googleapis.com/icon?family=Material+Icons', array(), TRICOT_VERSION);
        
        // CSS principal
        wp_enqueue_style(
            'tricot-main',
            TRICOT_URL . 'assets/css/main.css',
            array(),
            TRICOT_VERSION
        );
        
        
        // JavaScript commun
        wp_enqueue_script(
            'tricot-common',
            TRICOT_URL . 'assets/js/main.js',
            array('jquery'),
            TRICOT_VERSION,
            true
        );


        
        // Localisation pour JavaScript
        wp_localize_script('tricot-common', 'tricotSettings', array(
            'ajaxurl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('tricot_nonce'),
            'strings' => array(
                'free' => __('free', 'tricot'),
                'premium' => __('premium', 'tricot'),
                'pro' => __('pro', 'tricot'),
                'confirm_bulk_delete' => __('Are you sure you want to remove these translations?', 'tricot'),
                'loading' => __('Loading...', 'tricot'),
                'no_results' => __('No results found.', 'tricot'),
                'success' => __('Successful operation', 'tricot'),
                'error' => __('An error has occurred', 'tricot'),
            )
        ));
        switch ($hook) {
            case 'toplevel_page_tricot':
                if ($this->tricot->license->license_valid()) {
                    wp_enqueue_style(
                        'tricot-validation',
                        TRICOT_URL . 'assets/css/validation.css',
                        array('tricot-main'),
                        TRICOT_VERSION
                    );
                    wp_add_inline_style('tricot-validation', '
                        .tricot-modal .tricot-import-export-modal:is(.tricot-modal-step-validation-select, .tricot-modal-step-validation-summary, .tricot-modal-step-validation-checkout) {
                            display: flex !important;
                            flex-direction: column !important;
                            gap: 0 !important;
                        }
                        .tricot-modal.tricot-modal-step-validation-select .tricot-modal-content,
                        .tricot-modal.tricot-modal-step-validation-summary .tricot-modal-content,
                        .tricot-modal.tricot-modal-step-validation-checkout .tricot-modal-content {
                            width: min(760px, 92vw) !important;
                            max-width: 760px !important;
                            border-radius: 8px !important;
                        }
                        .tricot-modal.tricot-modal-step-validation-select .tricot-modal-body,
                        .tricot-modal.tricot-modal-step-validation-summary .tricot-modal-body,
                        .tricot-modal.tricot-modal-step-validation-checkout .tricot-modal-body {
                            padding: 12px !important;
                            max-height: 86vh !important;
                        }
                        .tricot-modal .tricot-import-export-modal:is(.tricot-modal-step-validation-select, .tricot-modal-step-validation-summary, .tricot-modal-step-validation-checkout) .tricot-modal-hero {
                            padding: 12px 14px !important;
                            background: #C9DEFF !important;
                            border-radius: 8px !important;
                        }
                        .tricot-modal .tricot-import-export-modal:is(.tricot-modal-step-validation-select, .tricot-modal-step-validation-summary, .tricot-modal-step-validation-checkout) .tricot-modal-kicker {
                            margin-bottom: 4px !important;
                            padding: 4px 8px !important;
                            font-size: 10px !important;
                            background: rgba(255,255,255,0.9) !important;
                        }
                        .tricot-modal .tricot-import-export-modal:is(.tricot-modal-step-validation-select, .tricot-modal-step-validation-summary, .tricot-modal-step-validation-checkout) .tricot-modal-title {
                            font-size: 18px !important;
                            line-height: 1.2 !important;
                        }
                        .tricot-modal .tricot-import-export-modal:is(.tricot-modal-step-validation-select, .tricot-modal-step-validation-summary, .tricot-modal-step-validation-checkout) .tricot-panel-card,
                        .tricot-modal .tricot-import-export-modal:is(.tricot-modal-step-validation-select, .tricot-modal-step-validation-summary, .tricot-modal-step-validation-checkout) .tricot-import-export-form .filter-group,
                        .tricot-modal .tricot-import-export-modal:is(.tricot-modal-step-validation-select, .tricot-modal-step-validation-summary, .tricot-modal-step-validation-checkout) .tricot-validation-total-card {
                            border-radius: 8px !important;
                            box-shadow: 0 2px 8px rgba(0,0,0,0.05) !important;
                            background: #fff !important;
                        }
                        .tricot-modal .tricot-import-export-modal:is(.tricot-modal-step-validation-select, .tricot-modal-step-validation-summary, .tricot-modal-step-validation-checkout) .tricot-panel-card {
                            padding: 10px 12px !important;
                        }
                        .tricot-modal .tricot-import-export-modal:is(.tricot-modal-step-validation-select, .tricot-modal-step-validation-summary, .tricot-modal-step-validation-checkout) .tricot-panel-header {
                            gap: 10px !important;
                        }
                        .tricot-modal .tricot-import-export-modal:is(.tricot-modal-step-validation-select, .tricot-modal-step-validation-summary, .tricot-modal-step-validation-checkout) .tricot-panel-header .material-icons {
                            width: 32px !important;
                            height: 32px !important;
                            border-radius: 8px !important;
                            font-size: 18px !important;
                            background: #DDEAFF !important;
                            color: #141443 !important;
                        }
                        .tricot-modal .tricot-import-export-modal:is(.tricot-modal-step-validation-select, .tricot-modal-step-validation-summary, .tricot-modal-step-validation-checkout) .tricot-panel-header strong {
                            font-size: 14px !important;
                            margin-bottom: 2px !important;
                        }
                        .tricot-modal .tricot-import-export-modal:is(.tricot-modal-step-validation-select, .tricot-modal-step-validation-summary, .tricot-modal-step-validation-checkout) .tricot-panel-header p,
                        .tricot-modal .tricot-import-export-modal:is(.tricot-modal-step-validation-select, .tricot-modal-step-validation-summary, .tricot-modal-step-validation-checkout) .tricot-import-help {
                            font-size: 12px !important;
                            line-height: 1.4 !important;
                        }
                        .tricot-modal .tricot-import-export-modal:is(.tricot-modal-step-validation-select, .tricot-modal-step-validation-summary, .tricot-modal-step-validation-checkout) .tricot-import-export-form {
                            grid-template-columns: 1fr !important;
                            gap: 12px !important;
                        }
                        .tricot-modal .tricot-import-export-modal:is(.tricot-modal-step-validation-select, .tricot-modal-step-validation-summary, .tricot-modal-step-validation-checkout) .tricot-import-export-form .filter-group {
                            padding: 10px 12px !important;
                            margin: 0 !important;
                        }
                        .tricot-modal .tricot-import-export-modal:is(.tricot-modal-step-validation-select, .tricot-modal-step-validation-summary, .tricot-modal-step-validation-checkout) .tricot-import-export-form .filter-group > label {
                            font-size: 13px !important;
                            margin-bottom: 6px !important;
                        }
                        .tricot-modal .tricot-import-export-modal:is(.tricot-modal-step-validation-select, .tricot-modal-step-validation-summary, .tricot-modal-step-validation-checkout) .tricot-import-export-form select,
                        .tricot-modal .tricot-import-export-modal:is(.tricot-modal-step-validation-select, .tricot-modal-step-validation-summary, .tricot-modal-step-validation-checkout) .tricot-import-export-form input[type="file"] {
                            height: 38px !important;
                            min-height: 38px !important;
                            padding: 0 10px !important;
                            font-size: 13px !important;
                            line-height: 38px !important;
                            border-radius: 4px !important;
                            box-sizing: border-box !important;
                            overflow: hidden !important;
                        }
                        .tricot-modal .tricot-import-export-modal:is(.tricot-modal-step-validation-select, .tricot-modal-step-validation-summary, .tricot-modal-step-validation-checkout) .tricot-import-export-form select[multiple] {
                            height: auto !important;
                            min-height: 120px !important;
                            max-height: 150px !important;
                            padding: 8px !important;
                            line-height: 1.35 !important;
                            overflow-x: hidden !important;
                            overflow-y: auto !important;
                            overscroll-behavior: contain !important;
                            -webkit-overflow-scrolling: touch !important;
                            touch-action: pan-y !important;
                        }
                        .tricot-modal .tricot-import-export-modal:is(.tricot-modal-step-validation-select, .tricot-modal-step-validation-summary, .tricot-modal-step-validation-checkout) .tricot-import-export-form select[multiple] option {
                            padding: 4px 6px !important;
                            line-height: 1.35 !important;
                        }
                        .tricot-modal .tricot-import-export-modal.tricot-modal-step-validation-select .tricot-validation-language-select {
                            min-height: 132px !important;
                            max-height: 180px !important;
                            padding: 10px !important;
                            border-radius: 12px !important;
                            border-color: rgba(232, 127, 64, 0.28) !important;
                            background: linear-gradient(180deg, rgba(255, 247, 240, 0.95) 0%, rgba(255, 255, 255, 1) 100%) !important;
                            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.9), 0 10px 24px rgba(20, 20, 67, 0.06) !important;
                        }
                        .tricot-modal .tricot-import-export-modal.tricot-modal-step-validation-select .tricot-validation-language-note {
                            margin-top: 10px !important;
                            padding: 8px 10px !important;
                            border-radius: 8px !important;
                            background: rgba(239, 127, 64, 0.08) !important;
                            color: #9b4f1d !important;
                        }
                        .tricot-modal .tricot-import-export-modal.tricot-modal-step-validation-select .tricot-page-mode-card {
                            min-height: 64px !important;
                            padding: 12px 14px !important;
                        }
                        .tricot-modal .tricot-import-export-modal.tricot-modal-step-validation-select .tricot-page-mode-card strong {
                            font-size: 14px !important;
                        }
                        .tricot-modal .tricot-import-export-modal.tricot-modal-step-validation-select .tricot-page-mode-card small {
                            font-size: 11px !important;
                        }
                        .tricot-modal .tricot-import-export-modal.tricot-modal-step-validation-summary .tricot-validation-summary-grid {
                            display: grid !important;
                            grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
                            grid-template-areas:
                                "plan rows"
                                "words rate"
                                "total total" !important;
                            gap: 12px !important;
                        }
                        .tricot-modal .tricot-import-export-modal.tricot-modal-step-validation-summary .tricot-validation-summary-card,
                        .tricot-modal .tricot-import-export-modal.tricot-modal-step-validation-checkout .tricot-validation-summary-card {
                            min-height: 120px !important;
                            padding: 16px 18px !important;
                            justify-content: flex-end !important;
                        }
                        .tricot-modal .tricot-import-export-modal:is(.tricot-modal-step-validation-summary, .tricot-modal-step-validation-checkout) .tricot-validation-summary-label,
                        .tricot-modal .tricot-import-export-modal:is(.tricot-modal-step-validation-summary, .tricot-modal-step-validation-checkout) .tricot-validation-total-label {
                            font-size: 12px !important;
                            color: rgba(20,20,67,0.72) !important;
                        }
                        .tricot-modal .tricot-import-export-modal:is(.tricot-modal-step-validation-summary, .tricot-modal-step-validation-checkout) .tricot-validation-summary-value,
                        .tricot-modal .tricot-import-export-modal:is(.tricot-modal-step-validation-summary, .tricot-modal-step-validation-checkout) .tricot-validation-total-amount {
                            font-size: clamp(20px, 2vw, 28px) !important;
                            line-height: 1.05 !important;
                            color: #97A7FF !important;
                            overflow-wrap: normal !important;
                            word-break: normal !important;
                        }
                        .tricot-modal .tricot-import-export-modal.tricot-modal-step-validation-summary .tricot-validation-total-card,
                        .tricot-modal .tricot-import-export-modal.tricot-modal-step-validation-checkout .tricot-validation-total-card {
                            min-height: 140px !important;
                            padding: 16px 18px !important;
                        }
                        .tricot-modal .tricot-import-export-modal.tricot-modal-step-validation-checkout .tricot-validation-checkout-wrapper {
                            gap: 12px !important;
                        }
                        .tricot-modal .tricot-import-export-modal.tricot-modal-step-validation-checkout .tricot-validation-checkout-summary {
                            display: grid !important;
                            grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
                            grid-template-areas:
                                "plan words"
                                "total total" !important;
                            gap: 12px !important;
                            align-items: start !important;
                        }
                        .tricot-modal .tricot-import-export-modal.tricot-modal-step-validation-checkout .tricot-validation-checkout-summary .tricot-panel-card:nth-child(1) {
                            grid-area: plan !important;
                        }
                        .tricot-modal .tricot-import-export-modal.tricot-modal-step-validation-checkout .tricot-validation-checkout-summary .tricot-panel-card:nth-child(2) {
                            grid-area: words !important;
                        }
                        .tricot-modal .tricot-import-export-modal.tricot-modal-step-validation-checkout .tricot-validation-checkout-summary .tricot-validation-summary-card,
                        .tricot-modal .tricot-import-export-modal.tricot-modal-step-validation-checkout .tricot-validation-checkout-summary .tricot-validation-total-card {
                            min-height: 120px !important;
                            padding: 16px 18px !important;
                            justify-content: flex-end !important;
                            gap: 10px !important;
                        }
                        .tricot-modal .tricot-import-export-modal.tricot-modal-step-validation-checkout .tricot-validation-checkout-summary .tricot-validation-total-card {
                            background: #fff !important;
                            grid-area: total !important;
                        }
                        .tricot-modal .tricot-import-export-modal.tricot-modal-step-validation-checkout .tricot-validation-checkout-summary .tricot-validation-summary-value,
                        .tricot-modal .tricot-import-export-modal.tricot-modal-step-validation-checkout .tricot-validation-checkout-summary .tricot-validation-total-amount {
                            font-size: clamp(22px, 2.2vw, 30px) !important;
                            line-height: 1.08 !important;
                        }
                        .tricot-modal .tricot-import-export-modal.tricot-modal-step-validation-checkout .tricot-validation-checkout-placeholder {
                            gap: 6px !important;
                            padding: 14px 16px !important;
                            min-height: 0 !important;
                        }
                        .tricot-modal .tricot-import-export-modal.tricot-modal-step-validation-checkout .tricot-validation-checkout-placeholder code {
                            max-width: 100% !important;
                            overflow-wrap: anywhere !important;
                        }
                        .tricot-modal .tricot-import-export-modal.tricot-modal-step-validation-checkout .tricot-validation-request-form {
                            grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
                            gap: 12px !important;
                            align-items: start !important;
                        }
                        .tricot-modal .tricot-import-export-modal.tricot-modal-step-validation-checkout .tricot-validation-request-form .filter-group-wide {
                            grid-column: 1 / -1 !important;
                        }
                        .tricot-modal .tricot-import-export-modal.tricot-modal-step-validation-checkout .tricot-validation-request-form .filter-group {
                            padding: 16px 18px !important;
                        }
                        .tricot-modal .tricot-import-export-modal:is(.tricot-modal-step-validation-select, .tricot-modal-step-validation-summary, .tricot-modal-step-validation-checkout) .tricot-modal-footer {
                            padding-top: 12px !important;
                            gap: 10px !important;
                        }
                        .tricot-modal .tricot-import-export-modal.tricot-modal-step-validation-select .tricot-modal-hero {
                            padding: 20px 22px !important;
                            background:
                                radial-gradient(circle at top right, rgba(255, 196, 84, 0.28), transparent 34%),
                                linear-gradient(135deg, #ffffff, #f4f7ff) !important;
                            border: 1px solid rgba(98, 123, 215, 0.14) !important;
                            border-radius: 18px !important;
                            align-items: flex-start !important;
                        }
                        .tricot-modal .tricot-import-export-modal.tricot-modal-step-validation-select .tricot-modal-kicker {
                            margin-bottom: 8px !important;
                            padding: 6px 10px !important;
                            font-size: 12px !important;
                            background: linear-gradient(135deg, #e8f0ff, #fff4dc) !important;
                        }
                        .tricot-modal .tricot-import-export-modal.tricot-modal-step-validation-select .tricot-modal-title {
                            font-size: 24px !important;
                            line-height: 1.1 !important;
                        }
                        .tricot-modal .tricot-import-export-modal.tricot-modal-step-validation-select .tricot-modal-accent {
                            display: block !important;
                            width: 54px !important;
                            height: 54px !important;
                            border-radius: 18px !important;
                            background: linear-gradient(145deg, rgba(255, 183, 77, 0.95), rgba(96, 125, 255, 0.9)) !important;
                            box-shadow: 0 16px 30px rgba(65, 87, 154, 0.18) !important;
                        }
                        .tricot-modal .tricot-import-export-modal.tricot-modal-step-validation-select .tricot-import-export-form {
                            gap: 12px !important;
                        }
                        .tricot-modal .tricot-import-export-modal.tricot-modal-step-validation-select .tricot-panel-card,
                        .tricot-modal .tricot-import-export-modal.tricot-modal-step-validation-select .tricot-import-export-form .filter-group {
                            padding: 16px 18px !important;
                            border-radius: 14px !important;
                            box-shadow: 0 10px 28px rgba(30, 44, 91, 0.05) !important;
                        }
                        .tricot-modal .tricot-import-export-modal.tricot-modal-step-validation-select .tricot-panel-header .material-icons {
                            width: 42px !important;
                            height: 42px !important;
                            border-radius: 14px !important;
                            font-size: 22px !important;
                            background: linear-gradient(135deg, #ebf2ff, #fff5e4) !important;
                            color: #3854b2 !important;
                        }
                        .tricot-modal .tricot-import-export-modal.tricot-modal-step-validation-select .tricot-panel-header strong {
                            font-size: 15px !important;
                        }
                        .tricot-modal .tricot-import-export-modal.tricot-modal-step-validation-select .tricot-panel-header p {
                            font-size: 13px !important;
                        }
                        .tricot-modal .tricot-import-export-modal.tricot-modal-step-validation-select .tricot-import-export-form select,
                        .tricot-modal .tricot-import-export-modal.tricot-modal-step-validation-select .tricot-import-export-form input[type="file"] {
                            height: 44px !important;
                            min-height: 44px !important;
                            line-height: 42px !important;
                            border-radius: 12px !important;
                            font-size: 14px !important;
                        }
                        .tricot-modal .tricot-import-export-modal.tricot-modal-step-validation-select .tricot-import-export-form select[multiple] {
                            min-height: 180px !important;
                            max-height: 220px !important;
                            padding: 12px !important;
                            overflow-x: hidden !important;
                            overflow-y: auto !important;
                            overscroll-behavior: contain !important;
                            -webkit-overflow-scrolling: touch !important;
                            touch-action: pan-y !important;
                        }
                        .tricot-modal .tricot-import-export-modal.tricot-modal-step-validation-select .tricot-import-export-form select[multiple] option {
                            padding: 4px 6px !important;
                            line-height: 1.35 !important;
                        }
                        @media screen and (max-width: 782px) {
                            .tricot-modal .tricot-import-export-modal:is(.tricot-modal-step-validation-select, .tricot-modal-step-validation-summary, .tricot-modal-step-validation-checkout) .tricot-import-export-form,
                            .tricot-modal .tricot-import-export-modal:is(.tricot-modal-step-validation-summary, .tricot-modal-step-validation-checkout) .tricot-validation-summary-grid {
                                grid-template-columns: 1fr !important;
                                grid-template-areas:
                                    "plan"
                                    "rows"
                                    "words"
                                    "rate"
                                    "total" !important;
                            }
                            .tricot-modal .tricot-import-export-modal.tricot-modal-step-validation-checkout .tricot-validation-checkout-summary {
                                grid-template-columns: 1fr !important;
                            }
                            .tricot-modal.tricot-modal-step-validation-select .tricot-modal-content,
                            .tricot-modal.tricot-modal-step-validation-summary .tricot-modal-content,
                            .tricot-modal.tricot-modal-step-validation-checkout .tricot-modal-content {
                                width: 94vw !important;
                                max-width: 94vw !important;
                            }
                            .tricot-modal .tricot-import-export-modal.tricot-modal-step-validation-select .tricot-import-export-form {
                                grid-template-columns: 1fr !important;
                            }
                            .tricot-modal .tricot-import-export-modal.tricot-modal-step-validation-select .tricot-modal-accent {
                                display: none !important;
                            }
                        }
                    ');
                    
                    wp_enqueue_script(
                        'tricot-chartjs',
                        TRICOT_URL . 'assets/js/chart.js',
                        array('jquery'),
                        TRICOT_VERSION,
                        true
                    );
                    
                    // JavaScript commun
                    wp_enqueue_script(
                        'tricot-validation',
                        TRICOT_URL . 'assets/js/validation.js',
                        array('jquery'),
                        TRICOT_VERSION,
                        true
                    );
                    
                    //tricotSettings.strings.error_while_exporting
                    $domain = wp_parse_url(get_home_url(), PHP_URL_HOST);
                    // Localisation pour JavaScript
                    wp_localize_script('tricot-validation', 'tricotValidation', array(
                        'ajaxurl' => admin_url('admin-ajax.php'),
                        'nonce' => wp_create_nonce('tricot_nonce'),
                        'plan' => $this->tricot->license->get_plan(),
                        'can_translation_memory' => $this->tricot->license->can('translation_memory'),
                        'default_language' => $this->tricot->default_language,
                        'current_language' => $this->tricot->current_language,
                        'app_url' => untrailingslashit(sanitize_url(apply_filters('tricot_validation_form_base_url', TRICOT_WP_URL))),
                        'validation_form_path' => apply_filters('tricot_validation_form_path', '/validation-request/'),
                        'app_arg' => array(
                            'license' => $this->tricot->license->get_license(),
                            'license_status' => $this->tricot->license->get_status(),
                            'api_key' => $this->tricot->license->get_api_key(),
                            'lang' => get_locale(),
                            'domain' => $domain,
                            'site_name' => get_bloginfo('name'),
                            'site_url' => get_site_url(),
                            'home_url' => get_home_url(),
                            'admin_email' => sanitize_email(get_option('admin_email')),
                        ),
                        'strings' => array(
                            'all_languages' => __('All languages', 'tricot'),
                            'error_while_exporting' => __('Error while exporting translations', 'tricot'),
                            'browser_no_support' => __('Your browser does not support direct downloads', 'tricot'),
                            'csv_export_success' => __('Export successfully downloaded', 'tricot'),
                            'error_while_deleting' => __('Error while deleting the translation', 'tricot'),
                            'translation_success_deleted' => __('Translation successfully deleted', 'tricot'),
                            'validation_status_updated' => __('Validation status updated', 'tricot'),
                            'error_while_saving_status' => __('Error while saving the status', 'tricot'),
                            'translation_success_updated' => __('Translation successfully updated', 'tricot'),
                            'error_while_updating' => __('Error while updating translation', 'tricot'),
                            'error_while_performing' => __('Error while performing the action', 'tricot'),
                            'translation_success_validated' => __('Translations successfully validated', 'tricot'),
                            'translation_success_invalidated' => __('Translations successfully invalidated', 'tricot'),
                            'translation_success_deleted' => __('Translations successfully deleted', 'tricot'),
                            'unknown' => __('Unknown', 'tricot'),
                            'page' => __('Page', 'tricot'),
                            'article' => __('Article', 'tricot'),
                            'unified_html' => __('Unified HTML', 'tricot'),
                            'not_defined' => __('Not defined', 'tricot'),
                            'no_source' => __('Orphan text', 'tricot'),
                            'no_translations_found' => __('No translations found with these criteria.', 'tricot'),
                            'error_connecting_server' => __('Error connecting to server.', 'tricot'),
                            'error_loading_translations' => __('Error loading translations.', 'tricot'),
                            'column_preferences_reset' => __('Column preferences reset', 'tricot'),
                            'column_preferences_saved' => __('Column preferences saved', 'tricot'),
                            'please_select_on_translation' => __('Please select at least one translation', 'tricot'),
                            'filters_reset' => __('Filters reset', 'tricot'),
                            'filters_applied' => __('Filters applied', 'tricot'),
                            'updated_translations' => __('updated translations.', 'tricot'),
                            'error_import' => __('Error during import', 'tricot'),
                            'confirm_bulk_delete' => __('Are you sure you want to remove these translations?', 'tricot'),
                            'loading' => __('Loading...', 'tricot'),
                            'no_results' => __('No results found.', 'tricot'),
                            'success' => __('Successful operation', 'tricot'),
                            'error' => __('An error has occurred', 'tricot'),
                            'errors' => __('Errors', 'tricot'),
                            'all_urls' => __('All URLs', 'tricot'),
                            'all_types' => __('All types', 'tricot'),
                            'all_statuses' => __('All statuses', 'tricot'),
                            'modal_kicker' => $this->tricot_admin_string('Import / Export', 'Importation / Exportation'),
                            'validated' => __('Validated', 'tricot'),
                            'not_validated' => __('Not validated', 'tricot'),
                            'untranslated' => __('Untranslated', 'tricot'),
                            'migrated' => __('Migrated', 'tricot'),
                            'language' => __('Language', 'tricot'),
                            'status' => __('Status', 'tricot'),
                            'type' => __('Type', 'tricot'),
                            'page_source' => __('Pages to include', 'tricot'),
                            'type_title' => __('Title', 'tricot'),
                            'type_content' => __('Content', 'tricot'),
                            'type_excerpt' => __('Excerpt', 'tricot'),
                            'type_meta' => __('Meta', 'tricot'),
                            'type_woocommerce' => __('WooCommerce', 'tricot'),
                            'translation_memory' => __('Translation memory', 'tricot'),
                            'tm_original' => __('Previous original', 'tricot'),
                            'tm_validated_translation' => __('Previous validated translation', 'tricot'),
                            'tm_copy' => __('Copy translation', 'tricot'),
                            'tm_copied' => __('Copied!', 'tricot'),
                            'cancel' => __('Cancel', 'tricot'),
                            'export_action' => __('Export', 'tricot'),
                            'import_action' => __('Import', 'tricot'),
                            'export_dialog_title' => __('Export translations', 'tricot'),
                            'import_dialog_title' => __('Import translations', 'tricot'),
                            'export_scope' => $this->tricot_admin_string('Export scope', 'Portee de l exportation'),
                            'export_scope_all' => $this->tricot_admin_string('All matching results', 'Tous les resultats correspondants'),
                            'export_scope_current_page' => $this->tricot_admin_string('Current table page only', 'Page actuelle du tableau seulement'),
                            'export_filters_title' => $this->tricot_admin_string('Choose exactly what to export', 'Choisissez exactement ce que vous voulez exporter'),
                            'export_filters_help' => $this->tricot_admin_string('Combine filters, one or more pages, and a target format before downloading.', 'Combinez les filtres, une ou plusieurs pages et un format cible avant le telechargement.'),
                            'export_pages_help' => $this->tricot_admin_string('Use Cmd/Ctrl or Shift to select several pages or CPT entries.', 'Utilisez Cmd/Ctrl ou Shift pour selectionner plusieurs pages ou entrees de CPT.'),
                            'page_selection_mode' => $this->tricot_admin_string('Pages to include', 'Pages a inclure'),
                            'page_selection_toggle' => $this->tricot_admin_string('Export the content of all pages', 'Exporter le contenu de toutes les pages'),
                            'page_selection_all' => __('All site pages', 'tricot'),
                            'page_selection_custom' => $this->tricot_admin_string('Choose specific pages', 'Choisir des pages precises'),
                            'page_selection_mode_all' => $this->tricot_admin_string('All content', 'Tout le contenu'),
                            'page_selection_mode_type' => $this->tricot_admin_string('By content type', 'Par type de contenu'),
                            'page_selection_mode_specific' => $this->tricot_admin_string('Specific pages', 'Pages precises'),
                            'page_selection_all_help' => $this->tricot_admin_string('Every matching page will be included by default.', 'Chaque page correspondante sera incluse par defaut.'),
                            'page_selection_type_help' => $this->tricot_admin_string('Apply the request to all content matching one content type.', 'Appliquez la demande a tout le contenu correspondant a un type de contenu.'),
                            'page_selection_custom_help' => $this->tricot_admin_string('Switch to manual selection if you want a granular choice.', 'Passez a la selection manuelle si vous voulez un choix plus granulaire.'),
                            'export_format' => __('Export format', 'tricot'),
                            'import_file' => __('Import file', 'tricot'),
                            'import_help' => __('Accepted formats: CSV, TSV, TXT, JSON, XML and XLSX. Header mapping can be adjusted before import when headers can be previewed.', 'tricot'),
                            'import_formats_title' => __('Supported import files', 'tricot'),
                            'import_formats_help' => __('Use structured files with recognizable headers like ID, Translation, Validated and Type.', 'tricot'),
                            'import_validation_mode' => __('Validation after import', 'tricot'),
                            'import_validation_file' => __('Use file values when available', 'tricot'),
                            'import_validation_yes' => __('Mark imported rows as validated', 'tricot'),
                            'import_validation_no' => __('Mark imported rows as not validated', 'tricot'),
                            'import_xlsx_note' => __('XLSX preview is limited here. The server will try to auto-detect standard columns like ID and Translation during import.', 'tricot'),
                            'import_select_file' => __('Please select a file to import.', 'tricot'),
                            'import_mapping_required' => __('Please map at least the ID and Translation columns.', 'tricot'),
                            'header_mapping' => __('Header mapping', 'tricot'),
                            'column_id' => __('ID column', 'tricot'),
                            'column_translation' => __('Translation column', 'tricot'),
                            'column_validated' => __('Validated column', 'tricot'),
                            'column_type' => __('Type column', 'tricot'),
                            'not_mapped' => __('Not mapped', 'tricot'),
                            'validation_modal_kicker' => __('Expert validation', 'tricot'),
                            'validation_button' => __('Validate with an expert', 'tricot'),
                            'validation_dialog_title' => __('Review with a Tricot expert', 'tricot'),
                            'validation_step_select_title' => __('Request details', 'tricot'),
                            'validation_step_select_help' => __('Tricot works with translation experts who always work into their native language. To receive a detailed quote, please specify your request:', 'tricot'),
                            'validation_step_review_title' => $this->tricot_admin_string('Review your request', 'Verifier votre demande'),
                            'validation_step_review_help' => $this->tricot_admin_string('Here is the estimated number of words and the price for this validation request.', 'Voici le nombre estime de mots et le prix de cette demande de validation.'),
                            'validation_request_action' => __('Get a quote', 'tricot'),
                            'validation_back' => __('Back', 'tricot'),
                            'validation_word_count' => __('Words to validate', 'tricot'),
                            'validation_rows_count' => __('Selected rows', 'tricot'),
                            'validation_rate' => __('Rate', 'tricot'),
                            'validation_subtotal' => __('Estimated subtotal', 'tricot'),
                            'validation_taxes_notice' => __('Applicable taxes are extra.', 'tricot'),
                            'validation_order' => __('Continue', 'tricot'),
                            'validation_checkout_title' => __('Get a quote', 'tricot'),
                            'validation_checkout_help' => __('Fill out this form and we will send your quote request directly to Tricot.', 'tricot'),
                            'validation_checkout_loading_title' => __('Preparing your request', 'tricot'),
                            'validation_checkout_unavailable' => __('The validation request form is not available right now.', 'tricot'),
                            'validation_checkout_fallback' => __('', 'tricot'),
                            'validation_request_created' => __('Validation request created. Complete the payment to continue.', 'tricot'),
                            'validation_request_sent' => __('Your validation request has been sent to Tricot.', 'tricot'),
                            'validation_request_failed' => __('Unable to create the validation request.', 'tricot'),
                            'validation_email_failed' => __('Unable to send the validation request.', 'tricot'),
                            'validation_free_plan' => __('Free', 'tricot'),
                            'validation_pro_plan' => __('Pro', 'tricot'),
                            'validation_premium_plan' => __('Premium', 'tricot'),
                            'validation_plan' => __('Plan', 'tricot'),
                            'validation_no_words' => __('No words were found for this selection.', 'tricot'),
                            'validation_payment_pending' => __('Preparing your request...', 'tricot'),
                            'validation_open_external' => __('Open in a new tab', 'tricot'),
                            'validation_contact_name' => __('Contact name', 'tricot'),
                            'validation_contact_email' => __('Contact email', 'tricot'),
                            'validation_company_name' => __('Company / site name', 'tricot'),
                            'validation_message' => __('Message', 'tricot'),
                            'validation_message_placeholder' => __('Add any context or special instructions for the Tricot team.', 'tricot'),
                            'validation_send_request' => __('Get a quote', 'tricot'),
                            'validation_contact_required' => __('Please provide a contact name and email address.', 'tricot'),
                            'validation_request_note' => __('A detailed quote will be sent to you after we review your request.', 'tricot'),
                            'validation_supported_languages_note' => __('The Tricot expert validation service is currently available only for French, English, Spanish, and Italian.', 'tricot'),
                            'validation_languages' => __('Languages', 'tricot'),
                            'validation_language_required' => __('Please select at least one language.', 'tricot'),
                            'language_label_it' => __('Italian', 'tricot'),
                            'language_label_es' => __('Spanish', 'tricot'),
                            'language_label_en' => __('English', 'tricot'),
                            'language_label_fr' => __('French', 'tricot'),
                            'validation_iframe_timeout_title' => __('The request form is taking longer than expected', 'tricot'),
                            'validation_iframe_timeout_help' => __('Please verify that the connector is active on tricotwp.com and that the page /validation-request/ is reachable.', 'tricot'),
                        )
                    ));
                }
                break;
            case 'tricot_page_tricot-validation-import':
            case 'admin_page_tricot-validation-import':
                wp_add_inline_style('tricot-main', '
                    .tricot-validation-import-card {
                        width: 97% !important;
                        max-width: none !important;
                    }
                    .tricot-validation-import-page {
                        width: 100% !important;
                    }
                    .tricot-validation-import-page .tricot-validation-import-form.tricot-import-export-form {
                        display: grid !important;
                        grid-template-columns: minmax(260px, 1fr) minmax(260px, 1fr) minmax(320px, 1.15fr) !important;
                        gap: 16px !important;
                        width: 100% !important;
                        align-items: stretch !important;
                    }
                    .tricot-validation-import-page .tricot-validation-import-form.tricot-import-export-form > .filter-group {
                        display: flex !important;
                        flex-direction: column !important;
                        justify-content: space-between !important;
                        gap: 14px !important;
                        min-width: 0 !important;
                        min-height: fit-content !important;
                        width: 100% !important;
                        margin: 0 !important;
                        padding: 18px !important;
                        border: 1px solid var(--border-color) !important;
                        border-radius: 12px !important;
                        background: #fff !important;
                        box-sizing: border-box !important;
                    }
                    .tricot-validation-import-page .tricot-validation-import-form.tricot-import-export-form input[type=\"file\"],
                    .tricot-validation-import-page .tricot-validation-import-form.tricot-import-export-form select,
                    .tricot-validation-import-page #tricot-special-import-submit {
                        width: 100% !important;
                        max-width: none !important;
                        min-width: 0 !important;
                        box-sizing: border-box !important;
                    }
                    .tricot-validation-import-page .tricot-validation-import-form.tricot-import-export-form input[type=\"file\"] {
                        min-height: 52px !important;
                        padding: 10px 12px !important;
                        border-radius: 8px !important;
                    }
                    .tricot-validation-import-page .tricot-validation-import-form.tricot-import-export-form select {
                        min-height: 52px !important;
                        padding: 12px 14px !important;
                        border-radius: 8px !important;
                    }
                    .tricot-validation-import-page .tricot-validation-import-actions {
                        display: flex !important;
                        align-items: stretch !important;
                        justify-content: stretch !important;
                    }
                    .tricot-validation-import-page #tricot-special-import-submit {
                        display: inline-flex !important;
                        align-items: center !important;
                        justify-content: center !important;
                        min-height: 52px !important;
                        height: 100% !important;
                        padding: 0 18px !important;
                        border-radius: 24px !important;
                        font-size: 15px !important;
                        line-height: 1.25 !important;
                        text-align: center !important;
                        white-space: normal !important;
                        word-break: break-word !important;
                    }
                    @media screen and (max-width: 960px) {
                        .tricot-validation-import-page .tricot-validation-import-form.tricot-import-export-form {
                            grid-template-columns: 1fr !important;
                        }
                    }
                ');
                break;
            case 'tricot_page_tricot-manage-languages':

                wp_enqueue_style(
                    'tricot-manage-languages',
                    TRICOT_URL . 'assets/css/manage-languages.css',
                    array('tricot-main'),
                    TRICOT_VERSION
                );

                wp_enqueue_script(
                    'tricot-manage-languages',
                    TRICOT_URL . 'assets/js/manage-languages.js',
                    array('jquery', 'tricot-common'),
                    TRICOT_VERSION,
                    true
                );
                
                wp_localize_script('tricot-manage-languages', 'tricotManage', array(
                    'tricot_langues_supported' => $this->tricot->languages_supported(),
                    'tricot_langues_actives' => $this->tricot->langues_actives(),
                    // phpcs:ignore
                    'show_modal_indexafterchange' => isset($_GET["new"]),
                    'strings' => array(
                        'lang_other' => __('Customized language', 'tricot'),
                        'select_lang' => __('Select a language', 'tricot'),
                        'confirm_delete_lang' => __('Are you sure you want to do away with this language?', 'tricot'),
                        'code_manquant' => __('The language code is missing.', 'tricot'),
                        'code_already_active' => __('The language code is already in use.', 'tricot'),
                        'select_one_content_type' => __('Please select at least one content type', 'tricot'),
                        'select_one_language' => __('Please select at least one language', 'tricot'),
                        'error_connecting_server' => __('Error connecting to server.', 'tricot'),
                        'starting_analysis' => __('Starting analysis...', 'tricot'),
                        'analysis_complete' => __('Analysis complete', 'tricot'),
                        'analysis_stopped_manually' => __('Analysis stopped manually', 'tricot'),
                        'page_successfully_reanalyzed' => __('Page successfully reanalyzed', 'tricot'),
                        'error' => __('Error', 'tricot'),
                        'error_loading_statuses' => __('Error loading statuses', 'tricot'),
                        'no_data_available' => __('No data available. Run an analysis to see the status of translations.', 'tricot'),
                        'unknown' => __('Unknown', 'tricot'),
                        'complete' => __('Complete', 'tricot'),
                        'incomplete' => __('Incomplete', 'tricot'),
                        'article' => __('Article', 'tricot'),
                        'page' => __('Page', 'tricot'),
                        'home' => __('Home', 'tricot'),
                    )
                ));
                
                wp_enqueue_style(
                    'tricot-indexation',
                    TRICOT_URL . 'assets/css/indexation.css',
                    array('tricot-main'),
                    TRICOT_VERSION
                );
                
                /*
                wp_enqueue_script(
                    'tricot-indexation',
                    TRICOT_URL . 'assets/js/indexation.js',
                    array('jquery', 'tricot-common'),
                    TRICOT_VERSION,
                    true
                );
                
                
                // Localisation pour JavaScript
                //  tricotIndexation.strings.home
                wp_localize_script('tricot-indexation', 'tricotIndexation', array(
                    'strings' => array(
                        'select_one_content_type' => __('Please select at least one content type', 'tricot'),
                        'select_one_language' => __('Please select at least one language', 'tricot'),
                        'error_connecting_server' => __('Error connecting to server.', 'tricot'),
                        'starting_analysis' => __('Starting analysis...', 'tricot'),
                        'analysis_complete' => __('Analysis complete', 'tricot'),
                        'analysis_stopped_manually' => __('Analysis stopped manually', 'tricot'),
                        'page_successfully_reanalyzed' => __('Page successfully reanalyzed', 'tricot'),
                        'error' => __('Error', 'tricot'),
                        'error_loading_statuses' => __('Error loading statuses', 'tricot'),
                        'no_data_available' => __('No data available. Run an analysis to see the status of translations.', 'tricot'),
                        'unknown' => __('Unknown', 'tricot'),
                        'complete' => __('Complete', 'tricot'),
                        'incomplete' => __('Incomplete', 'tricot'),
                        'article' => __('Article', 'tricot'),
                        'page' => __('Page', 'tricot'),
                        'home' => __('Home', 'tricot'),
                    )
                ));
                */
                
                break;
            case 'tricot_page_tricot-language-switcher':
                wp_enqueue_style(
                    'tricot-language-switcher',
                    TRICOT_URL . 'assets/css/language-switcher.css',
                    array('tricot-main'),
                    TRICOT_VERSION
                );
                
                wp_enqueue_script(
                    'tricot-language-switcher',
                    TRICOT_URL . 'assets/js/language-switcher.js',
                    array('jquery', 'tricot-common'),
                    TRICOT_VERSION,
                    true
                );
                
                break;
            case 'tricot_page_tricot-glossary':
                wp_enqueue_style(
                    'tricot-glossary',
                    TRICOT_URL . 'assets/css/glossary.css',
                    array('tricot-main'),
                    TRICOT_VERSION
                );

                wp_enqueue_script(
                    'tricot-glossary',
                    TRICOT_URL . 'assets/js/glossary.js',
                    array('jquery', 'tricot-common'),
                    TRICOT_VERSION,
                    true
                );

                wp_localize_script('tricot-glossary', 'tricotGlossary', array(
                    'strings' => array(
                        'applying' => __('Applying the glossary…', 'tricot'),
                        'done'     => __('Done. %d translations updated from the glossary.', 'tricot'),
                        'error'    => __('An error occurred. Please try again.', 'tricot'),
                    ),
                ));

                break;
            case 'tricot_page_tricot-indexation':
                wp_enqueue_style(
                    'tricot-indexation',
                    TRICOT_URL . 'assets/css/indexation.css',
                    array('tricot-main'),
                    TRICOT_VERSION
                );
                
                wp_enqueue_script(
                    'tricot-indexation',
                    TRICOT_URL . 'assets/js/indexation.js',
                    array('jquery', 'tricot-common'),
                    TRICOT_VERSION,
                    true
                );
                
                
                // Localisation pour JavaScript
                //  tricotIndexation.strings.home
                wp_localize_script('tricot-indexation', 'tricotIndexation', array(
                    'strings' => array(
                        'select_one_content_type' => __('Please select at least one content type', 'tricot'),
                        'select_one_language' => __('Please select at least one language', 'tricot'),
                        'error_connecting_server' => __('Error connecting to server.', 'tricot'),
                        'starting_analysis' => __('Starting analysis...', 'tricot'),
                        'analysis_complete' => __('Analysis complete', 'tricot'),
                        'analysis_stopped_manually' => __('Analysis stopped manually', 'tricot'),
                        'page_successfully_reanalyzed' => __('Page successfully reanalyzed', 'tricot'),
                        'error' => __('Error', 'tricot'),
                        'error_loading_statuses' => __('Error loading statuses', 'tricot'),
                        'no_data_available' => __('No data available. Run an analysis to see the status of translations.', 'tricot'),
                        'unknown' => __('Unknown', 'tricot'),
                        'complete' => __('Complete', 'tricot'),
                        'incomplete' => __('Incomplete', 'tricot'),
                        'article' => __('Article', 'tricot'),
                        'page' => __('Page', 'tricot'),
                        'home' => __('Home', 'tricot'),
                    )
                ));
                
                
                break;
            
            
            case 'tricot_page_tricot-advanced-settings':
                wp_enqueue_style(
                    'tricot-advanced-settings',
                    TRICOT_URL . 'assets/css/advanced-settings.css',
                    array('tricot-main'),
                    TRICOT_VERSION
                );
                
                wp_enqueue_script(
                    'tricot-advanced-settings',
                    TRICOT_URL . 'assets/js/advanced-settings.js',
                    array('jquery', 'tricot-common'),
                    TRICOT_VERSION,
                    true
                );
                
                
                break;
            
            case 'tricot_page_tricot-license':
                wp_enqueue_style(
                    'tricot-license',
                    TRICOT_URL . 'assets/css/license-page.css',
                    array('tricot-main'),
                    TRICOT_VERSION
                );
                
                // JavaScript modals
                /*
                    wp_enqueue_script(
                        'tricot-license',
                        TRICOT_URL . 'assets/js/license-page.js',
                        array('jquery'),
                        TRICOT_VERSION,
                        true
                    );
                    
                    $domain = wp_parse_url(get_home_url(), PHP_URL_HOST);
                    
                    wp_localize_script('tricot-license', 'tricotLicense', array(
                        'ajaxurl' => admin_url('admin-ajax.php'),
                        'nonce' => wp_create_nonce('tricot_nonce'),
                        'app_url' => sanitize_url(TRICOT_API_URL),
                        'license_status' => $this->tricot->license->get_status(),
                        'app_arg' => array(
                            'action' => 'init',
                            'lang' => get_locale(),
                            'domain' => $domain,
                        ),
                        'strings' => array()
                    ));
                    */
                break;
            case 'tricot_page_tricot-credit':
                wp_enqueue_style(
                    'tricot-credit',
                    TRICOT_URL . 'assets/css/credit.css',
                    array('tricot-main'),
                    TRICOT_VERSION
                );
                
                break;
            
            case 'tricot_page_tricot-wizard':
                wp_enqueue_style(
                    'tricot-wizard',
                    TRICOT_URL . 'assets/css/wizard.css',
                    array('tricot-main'),
                    TRICOT_VERSION
                );
                
                wp_enqueue_style('tricot-select2_css', TRICOT_URL . 'assets/css/select2.min.css', array('tricot-main'), TRICOT_VERSION);
                wp_enqueue_script('tricot-select2_js', TRICOT_URL . 'assets/js/select2.min.js', array('jquery'), TRICOT_VERSION, true);
                
                wp_enqueue_script(
                    'tricot-chartjs',
                    TRICOT_URL . 'assets/js/chart.js',
                    array('jquery'),
                    TRICOT_VERSION,
                    true
                );
                
                // JavaScript modals
                wp_enqueue_script(
                    'tricot-wizard',
                    TRICOT_URL . 'assets/js/wizard.js',
                    array('jquery', 'tricot-select2_js', 'tricot-chartjs'),
                    TRICOT_VERSION,
                    true
                );
                
                wp_localize_script('tricot-wizard', 'tricotWizard', array(
                    'ajaxurl' => admin_url('admin-ajax.php'),
                    'nonce' => wp_create_nonce('tricot_nonce'),
                    // URL du wizard pour redirection interne (achat direct)
                    'wizardUrl' => admin_url('admin.php?page=tricot-wizard'),
                    // URLs externes historiques, conservées comme fallback
                    // pour les sites qui n'ont pas encore la version app
                    // avec le nouveau flow Stripe direct.
                    'plan_premium_url' => esc_url(TRICOT_APP_URL . "/confirmation-premium/"),
                    'plan_pro_url' => esc_url(TRICOT_APP_URL . "/confirmation-pro/"),
                    'strings' => array()
                ));
                break;
            case 'tricot_page_tricot-links-medias':
                wp_enqueue_media();
                wp_enqueue_style(
                    'tricot-links-medias',
                    TRICOT_URL . 'assets/css/links-medias.css',
                    array('tricot-main'),
                    TRICOT_VERSION
                );
                
                
                // JavaScript commun
                wp_enqueue_script(
                    'tricot-links-medias',
                    TRICOT_URL . 'assets/js/links-medias.js',
                    array('jquery'),
                    TRICOT_VERSION,
                    true
                );
                
                // Localisation pour JavaScript
                //  tricotMedias.strings.all_languages
                wp_localize_script('tricot-links-medias', 'tricotMedias', array(
                    'ajaxurl' => admin_url('admin-ajax.php'),
                    'nonce' => wp_create_nonce('tricot_nonce'),
                    'strings' => array(
                        'confirm_bulk_delete' => __('Are you sure you want to remove these translations?', 'tricot'),
                        'loading' => __('Loading...', 'tricot'),
                        'no_results' => __('No results found.', 'tricot'),
                        'success' => __('Successful operation', 'tricot'),
                        'error' => __('An error has occurred', 'tricot'),
                        'error_connecting_server' => __('Error connecting to server.', 'tricot'),
                        'please_select_on_translation' => __('Please select at least one translation', 'tricot'),
                        'confirm_delete_translation' => __('Are you sure you want to delete this translation?', 'tricot'),
                        'translation_success_deleted' => __('Translation successfully deleted', 'tricot'),
                        'error_loading_translations' => __('Error loading translations.', 'tricot'),
                        'filters_reset' => __('Filters reset', 'tricot'),
                        'filters_applied' => __('Filters applied', 'tricot'),
                        'error_while_deleting' => __('Error while deleting the translation', 'tricot'),
                        'all_urls' => __('All URLs', 'tricot'),
                        'no_translations_found' => __('No translations found with these criteria.', 'tricot'),
                        'no_source' => __('Orphan text', 'tricot'),
                        'all_languages' => __('All languages', 'tricot'),
                        'error_while_performing' => __('Error while performing the action', 'tricot'),
                        'translation_success_validated' => __('Translations successfully validated', 'tricot'),
                        'translation_success_invalidated' => __('Translations successfully invalidated', 'tricot'),
                        'translation_success_deleted' => __('Translations successfully deleted', 'tricot'),
                        'validation_status_updated' => __('Validation status updated', 'tricot'),
                        'error_while_saving_status' => __('Error while saving the status', 'tricot'),
                        'media_meta_complete' => __('Media metadata detection complete', 'tricot'),
                    )
                ));
                break;
        }
        /*
        if (in_array($hook, array('toplevel_page_tricot',
            'tricot_page_tricot-credit',))) {
            
            // JavaScript modals
            wp_enqueue_script(
                'tricot-modals',
                TRICOT_URL . 'assets/js/modals.js',
                array('jquery'),
                TRICOT_VERSION,
                true
            );
            
            $domain = wp_parse_url(get_home_url(), PHP_URL_HOST);
            
            wp_localize_script('tricot-modals', 'tricotModals', array(
                'ajaxurl' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('tricot_nonce'),
                'app_url' => sanitize_url(TRICOT_API_URL),
                'credits' => $this->tricot->license->get_credits(),
                'plan' => $this->tricot->license->get_plan(),
                'app_arg' => array(
                    'action' => 'init',
                    'api_key' => $this->tricot->license->get_api_key(),
                    'license' => $this->tricot->license->get_license(),
                    'lang' => get_locale(),
                    'domain' => $domain,
                ),
                'strings' => array()
            ));
        }
        */
        
    }
    
    /**
     * Affiche la page du tableau de bord
     */
    public function render_validation_page()
    {
        if (!$this->tricot->license->license_valid()) {
            $this->tricot->license->license_invalid_message();
            return;
        }
        
        // Afficher le tableau de bord normal si la license est valide
        
        require_once TRICOT_PATH . 'includes/admin/validation.php';
        $validation = new Tricot_Admin_Validation();
        $validation->render();
    }
    
    /**
     * Affiche la page du sélecteur de langue
     */
    public function render_language_switcher_page()
    {
        if (!$this->tricot->license->license_valid()) {
            $this->tricot->license->license_invalid_message();
            return;
        }
        
        require_once TRICOT_PATH . 'includes/admin/language-switcher.php';
        $page = new Tricot_Admin_Language_Switcher();
        $page->render();
    }
    
    
    /**
     * Affiche la page du tableau de bord
     */
    public function render_manage_languages_page()
    {
        if (!$this->tricot->license->license_valid()) {
            $this->tricot->license->license_invalid_message();
            return;
        }
        
        // Afficher le tableau de bord normal si la license est valide
        $this->manage_languages_page->render();
    }

    public function render_glossary_page()
    {
        if (!$this->tricot->license->license_valid()) {
            $this->tricot->license->license_invalid_message();
            return;
        }

        if (!$this->tricot->license->can("glossary")) {
            $this->render_premium_only_message();
            return;
        }

        if (!$this->glossary_page) {
            require_once TRICOT_PATH . 'includes/admin/glossary.php';
            $this->glossary_page = new Tricot_Admin_Glossary($this->tricot);
        }

        $this->glossary_page->render();
    }

    private function render_premium_only_message()
    {
        ?>
        <div class="wrap tricot-wrap tricot-glossary-page">
            <div class="tricot-header-admin">
                <img src="<?php echo esc_url(TRICOT_URL); ?>assets/images/tricot-logo.svg" class="trico-logo"/>
                <h1><?php esc_html_e('Glossary', 'tricot'); ?></h1>
            </div>

            <div class="tricot-glossary-locked section-disabled">
                <div class="pro_only">
                    <svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink"
                         width="27.627" height="33.767" viewBox="0 0 27.627 33.767">
                        <g>
                            <path d="M21.488,12.432V7.674a7.674,7.674,0,0,0-15.349,0v4.758A7.674,7.674,0,0,0,0,19.953v6.139a7.675,7.675,0,0,0,7.674,7.674H19.953a7.675,7.675,0,0,0,7.674-7.674V19.953a7.674,7.674,0,0,0-6.139-7.521M9.209,7.674a4.6,4.6,0,0,1,9.209,0v4.6H9.209Zm9.51,14.341q-.027.029-.056.056l-4.174,4.1a1.559,1.559,0,0,1-2.149,0l-1.98-1.95a1.536,1.536,0,1,1,2.164-2.179l.89.875,3.07-3.07a1.535,1.535,0,0,1,2.171-.009l.009.009a1.535,1.535,0,0,1,.056,2.17"
                                  transform="translate(0)" fill="#141443"/>
                            <path d="M146.507,272.156q-.027.029-.056.056l-4.174,4.1a1.559,1.559,0,0,1-2.149,0l-1.98-1.95a1.536,1.536,0,1,1,2.164-2.179l.89.875,3.07-3.07a1.535,1.535,0,0,1,2.171-.009l.009.009a1.535,1.535,0,0,1,.056,2.17"
                                  transform="translate(-127.787 -250.141)" fill="#cbe2fe"/>
                        </g>
                    </svg>
                    <p><?php esc_html_e('Enjoy all the features with the Premium plan, including importing and exporting your content in CSV format.', 'tricot'); ?></p>
                    <a href="<?php echo esc_url(TRICOT_WP_URL . '/changementdelicence/'); ?>" target="_blank">
                        <?php esc_html_e('Upgrade to a PREMIUM subscription', 'tricot'); ?>
                    </a>
                </div>

                <div class="tricot-glossary-grid">
                    <div class="tricot-card">
                        <div class="card-content">
                            <h2><?php esc_html_e('Add a glossary term', 'tricot'); ?></h2>
                            <p class="description"><?php esc_html_e('Use this glossary to impose preferred translations and feed suggestions in the validation table.', 'tricot'); ?></p>
                            <div class="tricot-glossary-fields">
                                <label>
                                    <span><?php esc_html_e('Source language', 'tricot'); ?></span>
                                    <input type="text" value="<?php echo esc_attr($this->tricot->langue_nom($this->tricot->default_language) . ' (' . $this->tricot->default_language . ')'); ?>" disabled>
                                </label>
                                <label>
                                    <span><?php esc_html_e('Target language', 'tricot'); ?></span>
                                    <input type="text" value="English (en)" disabled>
                                </label>
                                <label>
                                    <span><?php esc_html_e('Source term', 'tricot'); ?></span>
                                    <input type="text" disabled>
                                </label>
                                <label>
                                    <span><?php esc_html_e('Preferred translation', 'tricot'); ?></span>
                                    <input type="text" disabled>
                                </label>
                                <label class="full">
                                    <span><?php esc_html_e('Notes', 'tricot'); ?></span>
                                    <textarea rows="3" disabled></textarea>
                                </label>
                            </div>
                            <button type="button" class="tricot-button primary disabled">
                                <?php esc_html_e('Add term', 'tricot'); ?>
                            </button>
                        </div>
                    </div>

                    <div class="tricot-card">
                        <div class="card-content">
                            <h2><?php esc_html_e('How it works', 'tricot'); ?></h2>
                            <ul class="tricot-glossary-help">
                                <li><?php esc_html_e('Exact glossary matches are proposed automatically and can be used even before a machine translation is available.', 'tricot'); ?></li>
                                <li><?php esc_html_e('Validated translations with the exact same source string are reused as translation memory suggestions.', 'tricot'); ?></li>
                                <li><?php esc_html_e('Suggestions appear in the validation table so your team can keep terminology consistent.', 'tricot'); ?></li>
                            </ul>

                            <div class="tricot-glossary-actions">
                                <button type="button" class="tricot-button secondary disabled">
                                    <?php esc_html_e('Force replace existing translations', 'tricot'); ?>
                                </button>
                                <p class="description">
                                    <?php esc_html_e('Apply the glossary terms again on already translated strings in the validation table.', 'tricot'); ?>
                                </p>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="tricot-card tricot-glossary-table-card">
                    <div class="card-content">
                        <h2><?php esc_html_e('Glossary entries', 'tricot'); ?></h2>
                        <table class="wp-list-table widefat fixed striped">
                            <thead>
                            <tr>
                                <th><?php esc_html_e('Source', 'tricot'); ?></th>
                                <th><?php esc_html_e('Target', 'tricot'); ?></th>
                                <th><?php esc_html_e('Languages', 'tricot'); ?></th>
                                <th><?php esc_html_e('Notes', 'tricot'); ?></th>
                                <th><?php esc_html_e('Actions', 'tricot'); ?></th>
                            </tr>
                            </thead>
                            <tbody>
                            <tr>
                                <td colspan="5"><?php esc_html_e('No glossary terms yet.', 'tricot'); ?></td>
                            </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }
    
    
    /**
     * Affiche la page des réglages avancés
     */
    public function render_advanced_settings_page()
    {
        if (!$this->tricot->license->license_valid()) {
            $this->tricot->license->license_invalid_message();
            return;
        }
        // Inclure la page simplifiée
        require_once TRICOT_PATH . 'includes/admin/advanced-settings-page.php';
        tricot_render_advanced_settings_page($this->tricot);
    }

    public function render_validation_import_page()
    {
        if (!$this->tricot->license->license_valid()) {
            $this->tricot->license->license_invalid_message();
            return;
        }

        $request_id = isset($_GET['request_id']) ? sanitize_text_field(wp_unslash($_GET['request_id'])) : '';
        $token = isset($_GET['token']) ? sanitize_text_field(wp_unslash($_GET['token'])) : '';
        $access = $this->tricot->ajax->get_validation_import_access($request_id, $token);
        $status_key = isset($access['status']) ? sanitize_key($access['status']) : 'pending';
        $status_label = __('Pending', 'tricot');
        $status_description = '';

        if ($status_key === 'completed') {
            $status_label = $this->tricot_admin_string('Awaiting import', 'En attente d importation');
            $status_description = $this->tricot_admin_string('The file has been delivered and is ready to be imported.', 'Le fichier a ete envoye et est pret a etre importe.');
        } elseif ($status_key === 'imported') {
            $status_label = $this->tricot_admin_string('Imported', 'Importe');
            $status_description = $this->tricot_admin_string('The validated file has already been pushed to this site.', 'Le fichier valide a deja ete pousse dans ce site.');
        } elseif ($status_key === 'pending') {
            $status_label = $this->tricot_admin_string('Pending', 'En attente');
            $status_description = $this->tricot_admin_string('The request has been created, but has not been finalized yet.', 'La demande a ete creee, mais n a pas encore ete finalisee.');
        }
        ?>
        <div class="wrap tricot-wrap">
            <div class="tricot-header-admin">
                <img src="<?php echo esc_url(TRICOT_URL); ?>assets/images/tricot-logo.svg" class="trico-logo"/>
                <h1><?php esc_html_e('Validation import', 'tricot'); ?></h1>
            </div>
            <div class="tricot-card tricot-validation-import-card">
                <?php if (!$access) : ?>
                    <p><?php esc_html_e('This validation import link is invalid.', 'tricot'); ?></p>
                <?php else : ?>
                    <div class="tricot-validation-import-page">
                        <div class="tricot-validation-import-hero">
                            <div class="tricot-validation-import-hero-copy">
                                <span class="tricot-validation-import-kicker"><?php echo esc_html($this->tricot_admin_string('Validation by Tricot', 'Validation par Tricot')); ?></span>
                                <h2><?php echo esc_html($this->tricot_admin_string('Import the validated file', 'Importer le fichier valide')); ?></h2>
                                <p class="tricot-validation-import-intro"><?php echo esc_html($this->tricot_admin_string('Use this page to import the validated file returned by Tricot for this request.', 'Utilisez cette page pour importer le fichier valide retourne par Tricot pour cette demande.')); ?></p>
                            </div>
                            <div class="tricot-validation-import-hero-accent" aria-hidden="true"></div>
                        </div>
                        <div class="tricot-validation-import-meta-card">
                            <div class="tricot-validation-import-meta">
                                <p>
                                    <strong><?php esc_html_e('Request ID', 'tricot'); ?>:</strong>
                                    <code><?php echo esc_html($request_id); ?></code>
                                </p>
                                <p>
                                    <strong><?php echo esc_html($this->tricot_admin_string('Current status', 'Statut actuel')); ?>:</strong>
                                    <span class="tricot-validation-import-status tricot-status-<?php echo esc_attr($status_key); ?>">
                                        <?php echo esc_html($status_label); ?>
                                    </span>
                                </p>
                                <?php if ($status_description) : ?>
                                    <p class="tricot-validation-import-status-help"><?php echo esc_html($status_description); ?></p>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="tricot-validation-import-form tricot-import-export-form">
                            <div class="filter-group">
                                <label for="tricot-special-import-file"><?php esc_html_e('Import file', 'tricot'); ?></label>
                                <input type="file" id="tricot-special-import-file" accept=".csv,.tsv,.txt,.json,.xml,.xlsx">
                            </div>
                            <div class="filter-group">
                                <label for="tricot-special-import-validated-mode"><?php echo esc_html($this->tricot_admin_string('Validation mode', 'Mode de validation')); ?></label>
                                <select id="tricot-special-import-validated-mode">
                                    <option value="file"><?php echo esc_html($this->tricot_admin_string('Use the file values', 'Utiliser les valeurs du fichier')); ?></option>
                                    <option value="yes"><?php echo esc_html($this->tricot_admin_string('Mark imported rows as validated', 'Marquer les lignes importees comme validees')); ?></option>
                                    <option value="no"><?php echo esc_html($this->tricot_admin_string('Mark imported rows as not validated', 'Marquer les lignes importees comme non validees')); ?></option>
                                </select>
                            </div>
                            <div class="filter-group tricot-validation-import-actions">
                                <button type="button" class="tricot-button primary" id="tricot-special-import-submit"><?php echo esc_html($this->tricot_admin_string('Import validation file', 'Importer le fichier de validation')); ?></button>
                            </div>
                        </div>
                        <div id="tricot-special-import-result" class="tricot-validation-import-result"></div>
                    </div>
                    <script>
                        jQuery(function ($) {
                            $('#tricot-special-import-submit').on('click', function () {
                                var fileInput = $('#tricot-special-import-file')[0];
                                if (!fileInput || !fileInput.files || !fileInput.files[0]) {
                                    $('#tricot-special-import-result').html('<p><?php echo esc_js($this->tricot_admin_string('Please select a file to import.', 'Veuillez selectionner un fichier a importer.')); ?></p>');
                                    return;
                                }

                                var file = fileInput.files[0];
                                var extension = (file.name.split('.').pop() || '').toLowerCase();
                                var format = ['json', 'xml', 'xlsx', 'tsv'].indexOf(extension) !== -1 ? extension : 'csv';
                                var formData = new FormData();
                                formData.append('action', 'tricot_import_translations');
                                formData.append('security', '<?php echo esc_js(wp_create_nonce('tricot_nonce')); ?>');
                                formData.append('import_file', file);
                                formData.append('import_format', format);
                                formData.append('validated_mode', $('#tricot-special-import-validated-mode').val());
                                formData.append('request_id', '<?php echo esc_js($request_id); ?>');
                                formData.append('token', '<?php echo esc_js($token); ?>');

                                $('#tricot-special-import-result').html('<p><?php echo esc_js($this->tricot_admin_string('Importing...', 'Importation en cours...')); ?></p>');

                                $.ajax({
                                    url: '<?php echo esc_js(admin_url('admin-ajax.php')); ?>',
                                    type: 'POST',
                                    data: formData,
                                    processData: false,
                                    contentType: false
                                }).done(function (response) {
                                    if (response && response.success) {
                                        $('#tricot-special-import-result').html('<p><?php echo esc_js(__('Import completed successfully.', 'tricot')); ?></p>');
                                    } else {
                                        var message = response && response.data ? response.data : '<?php echo esc_js(__('Import failed.', 'tricot')); ?>';
                                        $('#tricot-special-import-result').html('<p>' + $('<div>').text(message).html() + '</p>');
                                    }
                                }).fail(function () {
                                    $('#tricot-special-import-result').html('<p><?php echo esc_js(__('Import failed.', 'tricot')); ?></p>');
                                });
                            });
                        });
                    </script>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }
    
    
    /**
     * Affiche la page d'indexation
     */
    /*
    public function render_indexation_page()
    {
        if (!$this->tricot->license->license_valid()) {
            $this->tricot->license->license_invalid_message();
            return;
        }
        
        require_once TRICOT_PATH . 'includes/admin/indexation.php';
        $indexation = new Tricot_Admin_Indexation();
        $indexation->render($this->tricot->langues_actives());
    }*/
    
    public function render_license_page()
    {
        if (!$this->tricot->license->license_valid()) {
            $this->tricot->license->license_invalid_message();
            return;
        }
        $this->license_page->render();
    }
    
    public function render_wizard_page()
    {
        $this->wizard_page->render();
    }
    
    public function render_credit_page()
    {
        if (!$this->tricot->license->license_valid()) {
            $this->tricot->license->license_invalid_message();
            return;
        }
        
        require_once TRICOT_PATH . 'includes/admin/credit.php';
        $credit = new Tricot_Credit();
        $credit->render();
    }
    
    public function render_links_medias_page()
    {
        if (!$this->tricot->license->license_valid()) {
            $this->tricot->license->license_invalid_message();
            return;
        }
        
        require_once TRICOT_PATH . 'includes/admin/links-medias.php';
        $linksmedias = new Tricot_Links_Medias();
        $active_langs = $this->tricot->langues_actives();
        unset($active_langs[$this->tricot->default_language]);
        
        $linksmedias->render($active_langs);
    }
    
    
    public function tricot_post_lang_add_meta_boxes()
    {
        
        $posttypes = array('post', 'page');
        $custom_post_types = get_post_types(array(
            'public' => true,
            '_builtin' => false
        ), 'names');
        
        $posttypes = array_merge($posttypes, $custom_post_types);
        
        add_meta_box(
            'tricot_post_lang_meta_box',
            
            '<span><img style="height:20px" src="' . TRICOT_URL . 'assets/images/tricot-logo.svg" /> Tricot</span>',
            array($this, 'tricot_post_lang_meta_box_callback'),
            $posttypes, // ou 'page', ou un custom post type
            'side', // 'normal', 'advanced', ou 'side'
            'high'
        );
    }
    
    
    function tricot_post_lang_meta_box_callback($post)
    {
        global $post;

        $active_langs = $this->tricot->langues_actives();
        unset($active_langs[$this->tricot->default_language]);

        if (!$active_langs) {
            echo '<p class="tricot-metabox-empty">' . esc_html__('No target language configured.', 'tricot') . '</p>';
            return;
        }

        wp_nonce_field('tricot_slug_nonce_action', 'tricot_nonce');
        $can_frontend_edit = $this->tricot->license->can("frontend_editor");

        $excluded_languages = get_post_meta($post->ID, '_tricot_excluded_languages', true);
        if (!is_array($excluded_languages)) {
            // No explicit setting yet: use global defaults
            $hidden_by_default = get_option('tricot_hidden_by_default_languages', array());
            $excluded_languages = is_array($hidden_by_default) ? $hidden_by_default : array();
        }

        $i = 0;

        foreach ($active_langs as $lang => $langue) {
            $i++;
            $source_id = $this->tricot->urls->get_source_id($post->ID, "post", $post->post_type, $lang);
            $source_url = $this->tricot->urls->get_source_url($source_id);
            $source_slug = $this->tricot->urls->get_source_slug($source_id);
            $is_excluded = in_array($lang, $excluded_languages, true);
            if ($i > 1) { echo '<div class="tricot-metabox-separator"></div>'; }
            ?>
            <div class="tricot-metabox-lang">
                <div class="tricot-metabox-label"><?php echo esc_html($langue["native_name"]) ?></div>

                <div class="tricot-metabox-section-title"><?php esc_html_e('URL management', 'tricot') ?></div>
                <div class="tricot-metabox-url-group">
                    <span class="tricot-metabox-url-prefix">/<?php echo esc_html($lang); ?>/</span>
                    <input type="text"
                           id="tricot_lang_<?php echo esc_attr($lang) ?>"
                           class="tricot_lang_slug tricot-metabox-input"
                           name="tricot_slug[<?php echo esc_attr($source_id) ?>]"
                           data-source_id="<?php echo esc_attr($source_id) ?>"
                           value="<?php echo esc_attr($source_slug["slug"]); ?>"
                           placeholder="<?php echo esc_attr($source_slug["post_name"]); ?>"/>
                </div>
                <div class="tricot-metabox-actions">
                    <a href="<?php echo esc_url($source_url); ?>"
                       id="tricot_url_<?php echo esc_attr($source_id) ?>"
                       class="tricot-metabox-btn"
                       target="_blank"><?php esc_html_e('View translated page', 'tricot') ?></a>
                    <?php if ($can_frontend_edit) { ?>
                        <a href="<?php echo esc_url($source_url . "?tricot_translate") ?>"
                           class="tricot-metabox-btn tricot-metabox-btn--primary"
                           target="_blank"><?php esc_html_e('Translate in frontend', 'tricot') ?></a>
                    <?php } ?>
                </div>

                <div class="tricot-metabox-inner-separator"></div>

                <div class="tricot-metabox-section-title"><?php esc_html_e('Hide this translation', 'tricot') ?></div>
                <label class="tricot-metabox-hide-toggle">
                    <input type="checkbox"
                           name="tricot_lang_excluded[<?php echo esc_attr($lang) ?>]"
                           value="1"
                           class="tricot-metabox-hide-input"
                           <?php checked($is_excluded); ?> />
                    <span><?php esc_html_e('Hide this page in this language', 'tricot') ?></span>
                </label>
            </div>
            <?php
        }
        // Hidden field to confirm the visibility section was submitted
        echo '<input type="hidden" name="tricot_lang_visibility_submitted" value="1" />';
    }
    
    
    function tricot_post_lang_save_meta_box($post_id)
    {


        // Check if user has permissions to save data.
        if (!current_user_can('edit_post', $post_id)) {
            return;
        }
        if (isset($_POST["tricot_slug"]) && $tricot_slug = sanitize_text_field(wp_unslash($_POST["tricot_slug"]))) {
            check_ajax_referer('tricot_nonce', 'tricot_slug_nonce_action');
            global $wpdb;
            foreach ($tricot_slug as $source_id => $slug) {
                $slug = sanitize_title($slug);
                if (empty($slug)) {
                    $slug = null;
                }
                // phpcs:ignore
                $success = $wpdb->update($this->tricot->db->table_sources, array("slug" => $slug), array("source_id" => $source_id), array("%s"), array("%d"));
            }

        }

        // Save language visibility settings (outside the slug block to ensure it always saves)
        if (!empty($_POST['tricot_lang_visibility_submitted'])
            && isset($_POST['tricot_nonce'])
            && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['tricot_nonce'])), 'tricot_slug_nonce_action')) {
            $active_langs = $this->tricot->langues_actives();
            unset($active_langs[$this->tricot->default_language]);
            $excluded = array();
            $excluded_post = isset($_POST['tricot_lang_excluded']) ? (array) $_POST['tricot_lang_excluded'] : array();
            foreach (array_keys($active_langs) as $lang) {
                if (!empty($excluded_post[$lang])) {
                    $excluded[] = sanitize_text_field($lang);
                }
            }
            update_post_meta($post_id, '_tricot_excluded_languages', $excluded);
        }
    }
    
    function get_mamie_texte($context)
    {
        switch ($context) {
            case "validation":
                $this->get_mamie_texte_validation();
                break;
            case "credit":
                $this->get_mamie_texte_credit();
                break;
        }
    }
    
    function get_mamie_texte_validation()
    {
        $cta = false;

        // Période d'essai — prend le dessus sur les messages plan-based
        // ci-dessous. Affiche le compte à rebours + deux CTAs qui déclenchent
        // Stripe Checkout directement (via l'AJAX handler injecté par le
        // bandeau — la bulle hérite du même event listener global).
        if ($this->tricot->license->is_in_trial()) {
            $credits    = (int)$this->tricot->license->get_credits();
            $time_label = $this->tricot->license->get_trial_time_remaining_label();

            echo '<strong>' . esc_html__('Période d\'essai en cours', 'tricot') . '</strong><br/>';
            echo esc_html(sprintf(
                /* translators: 1: time remaining (e.g. "3 jours" or "5 heures"), 2: credits left */
                __('Il vous reste %1$s et %2$s crédits pour tester Tricot.', 'tricot'),
                $time_label,
                number_format_i18n($credits)
            ));
            echo '<br/>';
            esc_html_e('Passez à un plan payant avant la fin pour conserver vos traductions.', 'tricot');
            ?>
            <br/><br/>
            <button type="button" class="tricot-button tricot-trial-upgrade-btn" data-plan="pro">
                <?php esc_html_e('Passer à Pro', 'tricot'); ?>
            </button>
            <button type="button" class="tricot-button primary tricot-trial-upgrade-btn" data-plan="premium" style="margin-left:8px;">
                <?php esc_html_e('Passer à Premium', 'tricot'); ?>
            </button>
            <div class="tricot-trial-upgrade-status" style="font-size:12px;margin-top:8px;display:none;opacity:.8;">
                <?php esc_html_e('Redirection vers Stripe…', 'tricot'); ?>
            </div>
            <?php
            return;
        }

        // Fenêtre de rétention post-expiration : plan free + trial_ends_at
        // passé (< 30 jours). Message de récupération avec CTA paiement.
        if ($this->tricot->license->get_plan() === 'free' && ($raw_ends = get_option('tricot_trial_ends_at'))) {
            $retention_ts = $this->tricot->license->parse_trial_date($raw_ends);
            if ($retention_ts && $retention_ts < time() && (time() - $retention_ts) < 30 * DAY_IN_SECONDS) {
                echo '<strong>' . esc_html__('Votre période d\'essai est terminée', 'tricot') . '</strong><br/>';
                esc_html_e('Veuillez activer votre abonnement afin de pouvoir profiter pleinement de l\'application et des traductions automatiques.', 'tricot');
                ?>
                <br/><br/>
                <button type="button" class="tricot-button tricot-trial-upgrade-btn" data-plan="pro">
                    <?php esc_html_e('Passer à Pro', 'tricot'); ?>
                </button>
                <button type="button" class="tricot-button primary tricot-trial-upgrade-btn" data-plan="premium" style="margin-left:8px;">
                    <?php esc_html_e('Passer à Premium', 'tricot'); ?>
                </button>
                <div class="tricot-trial-upgrade-status" style="font-size:12px;margin-top:8px;display:none;opacity:.8;">
                    <?php esc_html_e('Redirection vers Stripe…', 'tricot'); ?>
                </div>
                <?php
                return;
            }
        }

        if ($this->tricot->license->get_plan() != "free" && $this->tricot->license->get_credits() < 1000) {
            esc_html_e("Your credit balance is almost empty! Remember to top up and continue automating the translation of your content!", "tricot");
            $cta = TRICOT_APP_URL;
            $cta_text = __("Buy credits", "tricot");
        } elseif ($this->tricot->license->get_plan() != "free" && false) { // TODO Après 3 mois, lorsque le % du site validé descend sous les 85 %
            esc_html_e("Much of the content displayed on your website has been automated by AI. Don't forget to validate it in the dashboard or consult a professional!", "tricot");

            // $cta = "tricot-credits-modal";
            // $cta_text = __("Get a quote", "tricot");
        } else {
            switch ($this->tricot->license->get_plan()) {
                case "free":
                    switch (wp_rand(1, 3)) {
                        case 1:
                            esc_html_e("Welcome to the Tricot dashboard, the easiest way to manage your multilingual website!", "tricot");
                            echo "<br/>";
                            esc_html_e("Need a little help? Automate the translation of your content!", "tricot");
                            break;
                        case 2:
                            esc_html_e("Welcome to the Tricot dashboard, the easiest way to manage your multilingual website!", "tricot");
                            echo "<br/>";
                            esc_html_e("The free version displays our logo on the translated pages of your website. Thank you for the visibility!", "tricot");
                            break;
                        case 3:
                            esc_html_e("Welcome to the Tricot dashboard, the easiest way to manage your multilingual website!", "tricot");
                            echo "<br/>";
                            esc_html_e("Tricot can automatically detect new content and generate translations with AI to keep your site up to date!", "tricot");
                            break;
                    }
                    $cta = TRICOT_WP_URL . "/changementdelicence/";
                    $cta_text = __("Moving on to the next level", "tricot");
                    break;
                case "pro":
                    switch (wp_rand(1, 2)) {
                        case 1:
                            esc_html_e("In my day, managing a multilingual website was a real headache. Thank goodness for Tricot!", "tricot");
                            echo "<br/>";
                            esc_html_e("Would you like to export and import your content to simplify management? It's possible!", "tricot");
                            break;
                        case 2:
                            esc_html_e("In my day, managing a multilingual website was a real headache. Thank goodness for Tricot!", "tricot");
                            echo "<br/>";
                            esc_html_e("Enjoy 70,000 credits and preferential pricing on professional translation and additional credits with the Premium plan!", "tricot");
                            break;

                    }
                    $cta = TRICOT_WP_URL . "/changementdelicence/";
                    $cta_text = __("Moving on to the next level", "tricot");
                    break;
                case "premium":
                    switch (wp_rand(1, 2)) {
                        case 1:
                            esc_html_e("In my day, managing a multilingual website was a real headache. Thank goodness for Tricot!", "tricot");
                            echo "<br/>";
                            esc_html_e("Did you know that with the Premium plan, you get access to substantial discounts on additional credits and professional translation?", "tricot");
                            break;
                        case 2:
                            esc_html_e("In my day, managing a multilingual website was a real headache. Thank goodness for Tricot!", "tricot");
                            echo "<br/>";
                            esc_html_e("Enjoy all the features with the Premium plan, including importing and exporting your content in CSV format.", "tricot");
                            break;
                    }

                    $cta = false;
                    break;
            }
        }
        if ($cta) {
            ?>
            <br/><br/>
            <a class="tricot-button primary " href="<?php echo esc_url($cta); ?>" target="_blank">
                <?php echo esc_html($cta_text); ?>
            </a>
        <?php }
    }

    function get_mamie_texte_credit()
    {
        $cta = false;

        // Fenêtre de rétention post-expiration : plan free avec
        // trial_ends_at passé (< 30 jours). Même message que la bulle
        // validation pour rester cohérent.
        if ($this->tricot->license->get_plan() === 'free' && ($raw_ends_c = get_option('tricot_trial_ends_at'))) {
            $retention_ts_c = $this->tricot->license->parse_trial_date($raw_ends_c);
            if ($retention_ts_c && $retention_ts_c < time() && (time() - $retention_ts_c) < 30 * DAY_IN_SECONDS) {
                echo '<strong>' . esc_html__('Votre période d\'essai est terminée', 'tricot') . '</strong><br/>';
                esc_html_e('Veuillez activer votre abonnement afin de pouvoir profiter pleinement de l\'application et des traductions automatiques.', 'tricot');
                ?>
                <br/><br/>
                <button type="button" class="tricot-button tricot-trial-upgrade-btn" data-plan="pro">
                    <?php esc_html_e('Passer à Pro', 'tricot'); ?>
                </button>
                <button type="button" class="tricot-button primary tricot-trial-upgrade-btn" data-plan="premium" style="margin-left:8px;">
                    <?php esc_html_e('Passer à Premium', 'tricot'); ?>
                </button>
                <div class="tricot-trial-upgrade-status" style="font-size:12px;margin-top:8px;display:none;opacity:.8;">
                    <?php esc_html_e('Redirection vers Stripe…', 'tricot'); ?>
                </div>
                <?php
                return;
            }
        }

        // Période d'essai — compte à rebours + deux CTAs Stripe direct.
        if ($this->tricot->license->is_in_trial()) {
            $credits    = (int)$this->tricot->license->get_credits();
            $time_label = $this->tricot->license->get_trial_time_remaining_label();

            echo '<strong>' . esc_html__('Période d\'essai en cours', 'tricot') . '</strong><br/>';
            echo esc_html(sprintf(
                /* translators: 1: time remaining (e.g. "3 jours" or "5 heures"), 2: credits left */
                __('Il vous reste %1$s et %2$s crédits.', 'tricot'),
                $time_label,
                number_format_i18n($credits)
            ));
            echo '<br/>';
            esc_html_e('Passez à un plan payant avant la fin pour conserver vos traductions.', 'tricot');
            ?>
            <br/><br/>
            <button type="button" class="tricot-button tricot-trial-upgrade-btn" data-plan="pro">
                <?php esc_html_e('Passer à Pro', 'tricot'); ?>
            </button>
            <button type="button" class="tricot-button primary tricot-trial-upgrade-btn" data-plan="premium" style="margin-left:8px;">
                <?php esc_html_e('Passer à Premium', 'tricot'); ?>
            </button>
            <div class="tricot-trial-upgrade-status" style="font-size:12px;margin-top:8px;display:none;opacity:.8;">
                <?php esc_html_e('Redirection vers Stripe…', 'tricot'); ?>
            </div>
            <?php
            return;
        }

        switch ($this->tricot->license->get_plan()) {
            case "free":
                esc_html_e("To harness the power of AI and automate the translation of your content, upgrade to the next level!", "tricot");
                $cta = TRICOT_WP_URL . "/changementdelicence/";
                $cta_text = __("Moving on to the next level", "tricot");
                break;
            case "pro":
                esc_html_e("With the Premium plan, get 70,000 credits per year and discounts on additional credit purchases!", "tricot");
                $cta = TRICOT_WP_URL . "/changementdelicence/";
                $cta_text = __("Moving on to the next level", "tricot");
                break;
            case "premium":
                esc_html_e("When you purchase a block of 500,000 credits, enjoy a 70% discount and let Tricot work for you!", "tricot");
                $cta = false;
                break;
        }

        if ($cta) {
            ?>
            <br/><br/>
            <a class="tricot-button primary" href="<?php echo esc_url($cta); ?>" target="_blank">
                <?php echo esc_html($cta_text); ?>
            </a>
        <?php }
    }


    function install_language_and_load_textdomain()
    {

        require_once ABSPATH . 'wp-admin/includes/translation-install.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
        $active_languages = $this->tricot->langues_actives();
        $langues_installees = get_available_languages();
        $langues_disponibles = wp_get_available_translations();
        foreach ($active_languages as $lang => $langue) {
            if (isset($langue["code_type"]) && isset($langues_disponibles[$langue["code_type"]]) && !in_array($langue["code_type"], $langues_installees)) {
               wp_download_language_pack($langue["code_type"]);
            }
        }
        $upgrader = new Language_Pack_Upgrader(new Automatic_Upgrader_Skin());
        $upgrader->upgrade();
    }


    function domain_change_notice() {
        global $tricot;

        if ($tricot->license->status !== 'invalid_domain_url' &&
            !$tricot->license->has_domain_changed()) {
            return;
        }

        // Ne pas afficher sur la page de licence (déjà géré)
        if (isset($_GET['page']) && $_GET['page'] === 'tricot-license') {
            return;
        }

        ?>
        <div class="notice notice-warning is-dismissible">
            <p>
                <strong>Tricot:</strong>
                <?php esc_html_e('A domain change has been detected. Please update your license.', 'tricot'); ?>
                <a href="<?php echo esc_url(admin_url('admin.php?page=tricot-license')); ?>">
                    <?php esc_html_e('Update now', 'tricot'); ?>
                </a>
            </p>
        </div>
        <?php
    }

    /**
     * Preview mode banner: rendered across admin pages while the license is in
     * trial, and for one "trial expired" follow-up after expiration.
     *
     * Provides two distinct CTAs (Pro and Premium) linking to the Tricot app
     * portal where the actual purchase happens — the plugin itself never
     * handles payment, only license activation.
     *
     * @since 3.7.0
     */
    function trial_banner_notice() {
        global $tricot;

        // Garde anti-doublon : le bandeau est hooké sur `in_admin_header`
        // et en fallback sur `all_admin_notices` pour survivre aux thèmes
        // qui font `remove_all_actions('admin_notices')`. On ne veut pas
        // qu'il s'affiche deux fois quand les deux hooks fonctionnent.
        if ($this->trial_banner_rendered) return;

        // Only show to managers of the site (admins).
        if (!current_user_can('manage_options')) return;

        // Respect du dismissal utilisateur : une fois qu'il a cliqué sur
        // le X, on stocke le `trial_ends_at` actuel comme clé ; le bandeau
        // ne réapparaît que si `trial_ends_at` change (nouvel essai,
        // prolongation, etc.) ou qu'il entre en fenêtre de rétention.
        $dismissed_for = (string) get_user_meta(get_current_user_id(), 'tricot_trial_banner_dismissed_for', true);

        $plan = $tricot->license->get_plan();

        $is_in_trial = $tricot->license->is_in_trial();

        // Rétention post-expiration : on continue d'afficher le bandeau
        // pendant ~30 jours après la fin de l'essai, pour laisser la chance
        // au client de payer et de récupérer ses traductions.
        $is_in_retention = false;
        $ends_ts = 0;
        if (!$is_in_trial && $plan === 'free' && ($raw_ends = get_option('tricot_trial_ends_at'))) {
            $ends_ts = $tricot->license->parse_trial_date($raw_ends);
            if ($ends_ts && $ends_ts < time() && (time() - $ends_ts) < 30 * DAY_IN_SECONDS) {
                $is_in_retention = true;
            }
        }

        // Période de grâce post-paiement :
        // - Pour Pro : bandeau avec countdown + rappel « Profitez de
        //   l'ensemble des fonctionnalités jusqu'à la fin de votre période
        //   d'essai » (les features trial-only vont se fermer à J+7).
        // - Pour Premium : bandeau simple « Merci pour votre achat » + date
        //   de début du cycle de facturation (pas de countdown feature,
        //   toutes les features sont permanentes).
        $is_in_grace = false;
        $grace_ends_at = '';
        if (!$is_in_trial && !$is_in_retention && in_array($plan, array('pro', 'premium'), true)) {
            $grace_ends_at = $tricot->license->get_trial_ends_at();
            if ($grace_ends_at) {
                $grace_ts = $tricot->license->parse_trial_date($grace_ends_at);
                if ($grace_ts && $grace_ts > time()) {
                    $is_in_grace = true;
                    $ends_ts = $grace_ts;
                }
            }
        }

        if (!$is_in_trial && !$is_in_retention && !$is_in_grace) return;

        // Respect du dismissal : la clé combine l'état (trial|retention|grace)
        // et la date de fin, pour que le bandeau réapparaisse automatiquement
        // quand l'état change (nouvel essai, entrée en rétention, etc.).
        if ($is_in_trial) {
            $current_ends_at_key = 'trial:' . (string)$tricot->license->get_trial_ends_at();
        } elseif ($is_in_grace) {
            $current_ends_at_key = 'grace:' . (string)$grace_ends_at;
        } else {
            $current_ends_at_key = 'retention:' . (string)get_option('tricot_trial_ends_at');
        }
        if ($dismissed_for && $dismissed_for === $current_ends_at_key) return;

        $this->trial_banner_rendered = true;

        // --- Styles ---
        // Classes namespacées + styles inline critiques pour survivre aux
        // resets CSS de thèmes admin (Salient, Avada, Dashboard Pro, etc.).
        // Le `!important` n'est pas souhaitable ici ; on compte sur la
        // spécificité du sélecteur (inline style > theme CSS).
        if ($is_in_grace) {
            $tone = 'calm';
        } elseif ($is_in_retention) {
            $tone = 'warn';
        } else {
            // On se base sur le nombre d'HEURES pour éviter que le banner
            // passe en « danger » dès qu'il reste moins de 48 h. Danger
            // uniquement quand on est vraiment à la dernière journée.
            $ends_ts_for_tone = $tricot->license->parse_trial_date($tricot->license->get_trial_ends_at());
            $hours_left = $ends_ts_for_tone ? max(0, (int)floor(($ends_ts_for_tone - time()) / HOUR_IN_SECONDS)) : 0;
            $tone = $hours_left <= 24 ? 'danger' : 'info';
        }
        $palette = array(
            'info'   => array('bg' => 'linear-gradient(135deg,#dbeafe,#eff6ff)', 'border' => '#93c5fd', 'accent' => '#2563eb', 'text' => '#1e3a8a'),
            'warn'   => array('bg' => 'linear-gradient(135deg,#fef3c7,#fffbeb)', 'border' => '#fcd34d', 'accent' => '#d97706', 'text' => '#78350f'),
            'danger' => array('bg' => 'linear-gradient(135deg,#fee2e2,#fef2f2)', 'border' => '#fca5a5', 'accent' => '#dc2626', 'text' => '#7f1d1d'),
            // Période de grâce : discret, vert doux — on confirme le
            // bon statut du compte sans stresser le client.
            'calm'   => array('bg' => 'linear-gradient(135deg,#ecfdf5,#f0fdf4)', 'border' => '#a7f3d0', 'accent' => '#059669', 'text' => '#064e3b'),
        );
        $p = $palette[$tone];

        $wrap_style = "display:flex;align-items:center;gap:16px;flex-wrap:wrap;"
            . "padding:14px 18px;margin:16px 20px 16px 2px;border-radius:10px;"
            . "background:{$p['bg']};border:1px solid {$p['border']};"
            . "box-shadow:0 2px 8px -3px rgba(15,23,42,.12);font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',sans-serif;";

        $btn_primary = "appearance:none;border:0;padding:9px 18px;border-radius:8px;"
            . "background:{$p['accent']};color:#fff;font-weight:600;font-size:13px;"
            . "cursor:pointer;text-decoration:none;display:inline-block;letter-spacing:.2px;"
            . "box-shadow:0 6px 16px -6px {$p['accent']}aa;transition:transform .1s ease,filter .15s ease;";
        $btn_outline = "appearance:none;border:1.5px solid {$p['accent']};padding:7.5px 16px;border-radius:8px;"
            . "background:transparent;color:{$p['accent']};font-weight:600;font-size:13px;"
            . "cursor:pointer;text-decoration:none;display:inline-block;letter-spacing:.2px;"
            . "transition:background .15s ease;";

        // Assets AJAX injectés directement dans le bandeau pour déclencher
        // la redirection Stripe au clic, sans dépendre d'un enqueue global.
        $ajax_url = esc_url_raw(admin_url('admin-ajax.php'));
        $nonce    = wp_create_nonce('tricot_nonce');
        $dismiss_key = esc_attr($current_ends_at_key);
        ?>
        <div class="tricot-trial-banner tricot-trial-banner--<?php echo esc_attr($tone); ?>" style="<?php echo esc_attr($wrap_style); ?>;position:relative;">
            <button type="button"
                    class="tricot-trial-banner__dismiss"
                    data-dismiss-key="<?php echo $dismiss_key; ?>"
                    aria-label="<?php echo esc_attr__('Masquer ce bandeau', 'tricot'); ?>"
                    title="<?php echo esc_attr__('Masquer ce bandeau', 'tricot'); ?>"
                    style="position:absolute;top:8px;right:10px;background:transparent;border:0;color:<?php echo esc_attr($p['text']); ?>;opacity:.55;cursor:pointer;padding:4px 8px;font-size:16px;line-height:1;border-radius:4px;">
                ×
            </button>
            <div style="flex:1;min-width:240px;">
                <?php if ($is_in_grace): ?>
                    <?php if ($plan === 'pro') :
                        $grace_time_label = $tricot->license->get_trial_time_remaining_label($ends_ts);
                        ?>
                        <div style="font-weight:700;font-size:14px;margin-bottom:4px;color:<?php echo esc_attr($p['text']); ?>;">
                            <?php
                            echo esc_html(sprintf(
                                /* translators: %s: time remaining until trial ends (e.g. "3 jours" or "5 heures") */
                                __('Profitez de l\'ensemble des fonctionnalités jusqu\'à la fin de votre période d\'essai — %s', 'tricot'),
                                $grace_time_label
                            ));
                            ?>
                        </div>
                        <div style="font-size:12px;color:<?php echo esc_attr($p['text']); ?>;opacity:.85;line-height:1.5;">
                            <?php echo esc_html(sprintf(
                                /* translators: %s: billing start date */
                                __('Merci de votre achat ! Votre cycle de facturation démarre le %s.', 'tricot'),
                                date_i18n(get_option('date_format'), $ends_ts)
                            )); ?>
                        </div>
                    <?php else : /* premium */ ?>
                        <div style="font-weight:700;font-size:14px;margin-bottom:4px;color:<?php echo esc_attr($p['text']); ?>;">
                            <?php esc_html_e('Merci pour votre achat', 'tricot'); ?>
                        </div>
                        <div style="font-size:12px;color:<?php echo esc_attr($p['text']); ?>;opacity:.85;line-height:1.5;">
                            <?php echo esc_html(sprintf(
                                /* translators: %s: billing start date */
                                __('Votre cycle de facturation démarre le %s.', 'tricot'),
                                date_i18n(get_option('date_format'), $ends_ts)
                            )); ?>
                        </div>
                    <?php endif; ?>
                <?php elseif ($is_in_trial): ?>
                    <?php
                    $credits    = (int)$tricot->license->get_credits();
                    $ends_at    = $tricot->license->get_trial_ends_at();
                    $time_label = $tricot->license->get_trial_time_remaining_label();
                    ?>
                    <div style="font-weight:700;font-size:14px;margin-bottom:4px;color:<?php echo esc_attr($p['text']); ?>;">
                        <?php
                        echo esc_html(sprintf(
                            /* translators: 1: time remaining (e.g. "3 jours" or "5 heures"), 2: credits remaining */
                            __('Période d\'essai Tricot — %1$s / %2$s crédits restants', 'tricot'),
                            $time_label,
                            number_format_i18n($credits)
                        ));
                        ?>
                    </div>
                    <div style="font-size:12px;color:<?php echo esc_attr($p['text']); ?>;opacity:.85;line-height:1.5;">
                        <?php if ($ends_at) :
                            $ends_display_ts = $tricot->license->parse_trial_date($ends_at);
                            if ($ends_display_ts) : ?>
                                <?php echo esc_html(sprintf(
                                    /* translators: 1: expiration date */
                                    __('Votre essai expire le %s.', 'tricot'),
                                    date_i18n(get_option('date_format'), $ends_display_ts)
                                )); ?>
                            <?php endif; ?>
                        <?php endif; ?>
                        <?php esc_html_e('Passez à un plan payant avant la fin pour conserver vos traductions.', 'tricot'); ?>
                    </div>
                <?php else: /* retention window */ ?>
                    <div style="font-weight:700;font-size:14px;margin-bottom:4px;color:<?php echo esc_attr($p['text']); ?>;">
                        <?php esc_html_e('Votre période d\'essai est terminée', 'tricot'); ?>
                    </div>
                    <div style="font-size:12px;color:<?php echo esc_attr($p['text']); ?>;opacity:.85;line-height:1.5;">
                        <?php esc_html_e('Veuillez activer votre abonnement afin de pouvoir profiter pleinement de l\'application et des traductions automatiques.', 'tricot'); ?>
                    </div>
                <?php endif; ?>
            </div>
            <?php if (!$is_in_grace): ?>
            <div style="display:flex;gap:10px;align-items:center;" class="tricot-trial-banner__actions">
                <button type="button" class="tricot-trial-upgrade-btn" data-plan="pro" style="<?php echo esc_attr($btn_outline); ?>">
                    <?php esc_html_e('Passer à Pro', 'tricot'); ?>
                </button>
                <button type="button" class="tricot-trial-upgrade-btn" data-plan="premium" style="<?php echo esc_attr($btn_primary); ?>">
                    <?php esc_html_e('Passer à Premium', 'tricot'); ?>
                </button>
                <span class="tricot-trial-upgrade-status" style="font-size:12px;color:<?php echo esc_attr($p['text']); ?>;opacity:.8;display:none;">
                    <?php esc_html_e('Redirection vers Stripe…', 'tricot'); ?>
                </span>
            </div>
            <?php endif; ?>
        </div>
        <script>
        (function(){
            if (window.tricotTrialUpgradeWired) return;
            window.tricotTrialUpgradeWired = true;
            var AJAX_URL = <?php echo wp_json_encode($ajax_url); ?>;
            var NONCE    = <?php echo wp_json_encode($nonce); ?>;
            // Dismiss : masque le bandeau immédiatement et enregistre le
            // choix côté serveur pour la même instance (mêmes trial_ends_at).
            document.addEventListener('click', function(ev){
                var x = ev.target.closest('.tricot-trial-banner__dismiss');
                if (!x) return;
                ev.preventDefault();
                var banner = x.closest('.tricot-trial-banner');
                if (banner) banner.style.display = 'none';
                var body = new FormData();
                body.append('action', 'tricot_trial_dismiss_banner');
                body.append('security', NONCE);
                body.append('dismiss_key', x.getAttribute('data-dismiss-key') || '');
                fetch(AJAX_URL, { method: 'POST', body: body, credentials: 'same-origin' }).catch(function(){});
            });
            document.addEventListener('click', function(ev){
                var btn = ev.target.closest('.tricot-trial-upgrade-btn');
                if (!btn) return;
                ev.preventDefault();
                var plan = btn.getAttribute('data-plan');
                var wrap = btn.closest('.tricot-trial-banner__actions')
                    || btn.closest('.card-bulle') || btn.parentElement;
                var status = wrap && wrap.querySelector('.tricot-trial-upgrade-status');
                var siblings = wrap ? wrap.querySelectorAll('.tricot-trial-upgrade-btn') : [btn];
                siblings.forEach(function(b){ b.disabled = true; b.style.opacity = '.6'; });
                if (status) status.style.display = 'inline';
                var body = new FormData();
                body.append('action', 'tricot_trial_upgrade');
                body.append('security', NONCE);
                body.append('plan', plan);
                fetch(AJAX_URL, { method: 'POST', body: body, credentials: 'same-origin' })
                    .then(function(r){ return r.json(); })
                    .then(function(j){
                        if (j && j.success && j.data && j.data.checkout_url) {
                            window.location.href = j.data.checkout_url;
                        } else {
                            var msg = (j && j.data && j.data.message) || <?php echo wp_json_encode(__('Erreur lors de la création de la session de paiement.', 'tricot')); ?>;
                            if (status) { status.textContent = msg; }
                            siblings.forEach(function(b){ b.disabled = false; b.style.opacity = '1'; });
                        }
                    })
                    .catch(function(){
                        if (status) status.textContent = <?php echo wp_json_encode(__('Erreur réseau. Veuillez réessayer.', 'tricot')); ?>;
                        siblings.forEach(function(b){ b.disabled = false; b.style.opacity = '1'; });
                    });
            });
        })();
        </script>
        <?php
    }


}
