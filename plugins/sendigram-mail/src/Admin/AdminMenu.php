<?php
/**
 * @package SendigramMail
 */

declare(strict_types=1);

namespace SendigramMail\Admin;

/**
 * Registers the top-level admin menu. The main (and currently only) page
 * is the connection screen; future sections attach as submenus here.
 */
class AdminMenu
{
    public function register(): void
    {
        add_action('admin_menu', [$this, 'addMenu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueueMenuIconStyle']);
    }

    public function addMenu(): void
    {
        $page = new ConnectionPage();

        // Full-color Sendigram logo mark. enqueueMenuIconStyle() keeps it at
        // full opacity so the brand colors stay vivid in every menu state.
        ConnectionPage::$hookSuffix = (string) add_menu_page(
            __('Sendigram', 'sendigram-mail'),
            __('Sendigram', 'sendigram-mail'),
            'manage_options',
            ConnectionPage::SLUG,
            [$page, 'render'],
            $this->iconUrl(),
            58
        );
    }

    /**
     * Versioned URL to the menu icon SVG, so a plugin update busts any
     * browser cache of the previous icon.
     */
    private function iconUrl(): string
    {
        return SENDIGRAM_MAIL_URL . 'assets/images/menu-icon.svg?ver=' . SENDIGRAM_MAIL_VERSION;
    }

    /**
     * The colored logo is rendered as an <img>. WordPress leaves the <img>
     * unsized (so the SVG's own 40x40 would render oversized) and dims it to
     * 0.6 opacity when idle. We match the 20x20 dashicon box used by every
     * other menu item, center it like a dashicon (7px top in the 34px row),
     * and pin full opacity so the brand colors stay true in every state.
     *
     * Runs on every admin page because the menu is always present.
     */
    public function enqueueMenuIconStyle(): void
    {
        // Menu <li> id is toplevel_page_{slug}; the slug has no unsafe chars.
        $selector = '#adminmenu #toplevel_page_' . ConnectionPage::SLUG . ' .wp-menu-image img';

        $css = $selector . ' { width: 18px; height: 18px; padding: 10px 0 0 4px; opacity: 1; }';

        // 'admin-menu' is enqueued on every admin screen, so this rides along.
        wp_add_inline_style('admin-menu', $css);
    }
}
