<?php
declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Admin;

use JetpackSocialPostCustomizer\Admin\Preview\PreviewPage;

defined('ABSPATH') || exit;

/**
 * Administration Menu.
 *
 * Post Customizer for Jetpack Social 3.0 LTS
 */
final class Menu
{
    /**
     * Top menu slug.
     */
    public const MENU_SLUG = 'social-post-customizer-for-jetpack';
    
    /**
     * Required capability.
     */
    private const CAPABILITY = 'manage_options';
    
    public function __construct(
    private Dashboard $dashboard,
    private SettingsPage $settingsPage,
    private PreviewPage $previewPage,
    private LogsPage $logsPage,
    private ToolsPage $toolsPage,
    ) {
    }
    
    /**
     * Register WordPress hooks.
     */
    public function register(): void
    {
        add_action(
        'admin_menu',
        [$this, 'registerMenus']
        );
    }
    
    /**
     * Register admin menus.
     */
    public function registerMenus(): void
    {
        $hookSuffix = add_menu_page(
        esc_html__(
        'Post Customizer for Jetpack Social',
        'social-post-customizer-for-jetpack-social'
        ),
        
        esc_html__(
        'Post Customizer for Jetpack Social',
        'social-post-customizer-for-jetpack-social'
        ),
        
        self::CAPABILITY,
        
        self::MENU_SLUG,
        
        [$this, 'renderDashboard'],
        
        'dashicons-share',
        
        58
        );
        
        /**
         * Dashboard
         */
        add_submenu_page(
        self::MENU_SLUG,
        __('Dashboard', 'social-post-customizer-for-jetpack-social'),
        __('Dashboard', 'social-post-customizer-for-jetpack-social'),
        self::CAPABILITY,
        self::MENU_SLUG,
        [$this, 'renderDashboard']
        );
        
        /**
         * Settings
         */
        add_submenu_page(
        self::MENU_SLUG,
        __('Settings', 'social-post-customizer-for-jetpack-social'),
        __('Settings', 'social-post-customizer-for-jetpack-social'),
        self::CAPABILITY,
        $this->settingsPage->getPageSlug(),
        [$this, 'renderSettings']
        );
        
        /**
         * Preview
         */
        add_submenu_page(
        self::MENU_SLUG,
        __('Preview', 'social-post-customizer-for-jetpack-social'),
        __('Preview', 'social-post-customizer-for-jetpack-social'),
        self::CAPABILITY,
        $this->previewPage->getPageSlug(),
        [$this, 'renderPreview']
        );
        
        /**
         * Logs
         */
        add_submenu_page(
        self::MENU_SLUG,
        __('Logs', 'social-post-customizer-for-jetpack-social'),
        __('Logs', 'social-post-customizer-for-jetpack-social'),
        self::CAPABILITY,
        $this->logsPage->getPageSlug(),
        [$this, 'renderLogs']
        );
        
        /**
         * Tools
         */
        add_submenu_page(
        self::MENU_SLUG,
        __('Language Builder', 'social-post-customizer-for-jetpack-social'),
        __('Language Builder', 'social-post-customizer-for-jetpack-social'),
        self::CAPABILITY,
        $this->toolsPage->getPageSlug(),
        [$this, 'renderTools']
        );
        /**
         * Premium purchase link.
         *
         * Add an external Premium sales link to the plugin's WordPress
         * admin submenu. The link opens in a new tab so the current
         * management screen remains available.
         */
        if (!$this->isPremiumActive()) {
            global $submenu;
            $submenu[self::MENU_SLUG][] = [
            esc_html__(
            'Premium版を購入 ↗',
            'social-post-customizer-for-jetpack-social'
            ),
            self::CAPABILITY,
            'https://kusuworks.com/product/social-post-customizer-for-jetpack-premium/'
            ];

            add_action(
            'admin_footer',
            [$this, 'renderPremiumMenuTargetScript']
            );
        }

        /**
         * Dashboard load hook.
         */
        add_action(
        "load-{$hookSuffix}",
        [$this, 'loadDashboard']
        );
    }
    
    /**
     * Make the Premium submenu link open in a new tab.
     */
    public function renderPremiumMenuTargetScript(): void
    {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if ( ! $screen ) {
            return;
        }

        $url = 'https://kusuworks.com/product/social-post-customizer-for-jetpack-premium/';
        ?>
        <style id="jspc-premium-menu-link-styles">
            #adminmenu .wp-submenu a[href="<?php echo esc_attr($url); ?>"] {
                background: #1e88e5 !important;
                color: #fff !important;
                font-weight: 600;
                border-radius: 3px;
                margin: 3px 8px;
                padding-left: 12px;
                padding-right: 12px;
                border-left: 0 !important;
                outline: none !important;
                box-shadow: none !important;
            }
            #adminmenu .wp-submenu a[href="<?php echo esc_attr($url); ?>"]:hover,
            #adminmenu .wp-submenu a[href="<?php echo esc_attr($url); ?>"]:focus {
                background: #1565c0 !important;
                color: #fff !important;
                border-left: 0 !important;
                outline: none !important;
                box-shadow: none !important;
            }
        </style>
        <script>
        document.addEventListener('DOMContentLoaded', function () {
            var link = document.querySelector(
                'a[href="<?php echo esc_js($url); ?>"]'
            );
            if (link) {
                link.target = '_blank';
                link.rel = 'noopener noreferrer';
            }
        });
        </script>
        <?php
    }

    /**
     * Determine whether the Premium plugin is installed and active.
     */
    private function isPremiumActive(): bool
    {
        if (defined('JSPC_PREMIUM_VERSION')) {
            return true;
        }

        if (!function_exists('is_plugin_active')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        return is_plugin_active('social-post-customizer-for-jetpack-premium/social-post-customizer-for-jetpack-premium.php');
    }

    /**
     * Dashboard load callback.
     */
    public function loadDashboard(): void
    {
        do_action('jspc_admin_dashboard_load');
    }
    
    /**
     * Render dashboard.
     */
    public function renderDashboard(): void
    {
        $this->dashboard->render();
    }
    
    /**
     * Render settings.
     */
    public function renderSettings(): void
    {
        $this->settingsPage->render();
    }
    
    /**
     * Render preview.
     */
    public function renderPreview(): void
    {
        $this->previewPage->render();
    }
    
    /**
     * Render logs.
     */
    public function renderLogs(): void
    {
        $this->logsPage->render();
    }
    
    /**
     * Render tools.
     */
    public function renderTools(): void
    {
        $this->toolsPage->render();
    }
    
}
