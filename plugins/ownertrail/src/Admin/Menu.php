<?php
namespace OwnerTrail\Admin;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Plugin;

final class Menu
{
    const SLUG = 'ownertrail';

    /** @var Plugin */
    private $plugin;

    private function __construct(Plugin $plugin)
    {
        $this->plugin = $plugin;
    }

    /**
     * The page header every OwnerTrail screen opens with: the plugin's own
     * name, one line saying what the screen is for, when the last full scan
     * ran, and tabs across its three screens.
     *
     * Core's own markup throughout — .wrap, .wp-heading-inline,
     * .wp-header-end and .nav-tab-wrapper — so admin notices land where
     * WordPress expects and the tabs behave like core's.
     */
    /**
     * @param array{state:string,label:string}|null $chip the site's current
     *        headline state, shown as a pill beside the title
     */
    public static function renderHeader(
        string $current,
        string $subtitle = '',
        string $actionHtml = '',
        ?array $chip = null
    ): void {
        $lastScan = (int) get_option(\OwnerTrail\Cron\Scheduler::LAST_FULL_SCAN_OPTION, 0);

        echo '<div class="ownertrail-header">';
        echo '<div class="ownertrail-header-top">';

        // The product mark, inline rather than a dashicon: dashicons-shield
        // was generic security iconography and belonged to the old name.
        echo '<span class="ownertrail-header-mark" aria-hidden="true">'
            . '<svg viewBox="0 0 24 24" focusable="false">'
            . '<rect x="1" y="1" width="22" height="22" rx="6" fill="#17181A"/>'
            . '<circle cx="6.4" cy="17.6" r="1.9" fill="#6E747C"/>'
            . '<circle cx="9.2" cy="14.8" r=".75" fill="#6E747C"/>'
            . '<circle cx="12" cy="12" r="1.9" fill="#6E747C"/>'
            . '<circle cx="14.48" cy="9.52" r=".75" fill="#6E747C"/>'
            . '<circle cx="17.6" cy="6.4" r="2.8" fill="#F2B33D"/>'
            . '</svg></span>';

        echo '<div class="ownertrail-header-title">';
        echo '<h1 class="wp-heading-inline">' . esc_html__('OwnerTrail', 'ownertrail') . '</h1>';
        if ($chip !== null) {
            printf(
                '<span class="ownertrail-chip ownertrail-chip-%s">%s</span>',
                esc_attr($chip['state']),
                esc_html($chip['label'])
            );
        }
        if ($subtitle !== '') {
            printf('<p class="ownertrail-subhead">%s</p>', esc_html($subtitle));
        }
        echo '</div>';

        echo '<div class="ownertrail-header-actions">';
        printf(
            '<span class="ownertrail-header-meta">%s %s</span>',
            esc_html__('Last checked:', 'ownertrail'),
            esc_html(Formatter::relativeAge($lastScan > 0 ? $lastScan : null, time()))
        );
        // Pre-built markup from the calling screen — a primary action that
        // needs a nonce and a POST body, so it cannot be a bare link. The
        // caller escapes it; nothing user-supplied reaches here.
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built and escaped by the calling screen, which needs a nonce and a POST body so it cannot be a bare link. Nothing user-supplied reaches here.
        echo $actionHtml;
        echo '</div>';

        echo '</div>';

        $tabs = array(
            self::SLUG => __('Overview', 'ownertrail'),
            'ownertrail-events' => __('Events', 'ownertrail'),
            CodePage::SLUG => __('Code', 'ownertrail'),
            'ownertrail-settings' => __('Settings', 'ownertrail'),
        );

        // An add-on's own screens join the tab bar through ownertrail_admin_tabs
        // (since 1.1.0). ExtensionPoints keeps the built-in three first and
        // unchanged, and drops anything that is not an OwnerTrail screen.
        $tabs = ExtensionPoints::mergeTabs($tabs, apply_filters('ownertrail_admin_tabs', array(), $current));

        echo '<nav class="nav-tab-wrapper ownertrail-tabs">';
        foreach ($tabs as $slug => $label) {
            printf(
                '<a href="%s" class="nav-tab%s">%s</a>',
                esc_url(add_query_arg(array('page' => $slug), admin_url('admin.php'))),
                $slug === $current ? ' nav-tab-active' : '',
                esc_html($label)
            );
        }
        // Muted tabs for Pro and Agency screens that are not installed.
        // Buttons, not links: clicking one only opens a note. PaidFeatures
        // escapes everything it returns.
        foreach (PaidFeatures::tabs(self::lockedFeatures(), $tabs) as $key => $feature) {
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- PaidFeatures::tab() escapes every value it interpolates; pre-escaped by contract.
            echo PaidFeatures::tab($key, $feature);
        }
        echo '</nav>';
        echo '</div>';
    }

    /**
     * Pro and Agency features not provided by an installed add-on. An add-on
     * removes the ones it provides through ownertrail_locked_features (since
     * 1.1.0); PaidFeatures::remaining() lets the filter remove, never add.
     *
     * @return array<string,array>
     */
    public static function lockedFeatures(): array
    {
        return PaidFeatures::remaining(apply_filters('ownertrail_locked_features', array_keys(PaidFeatures::catalogue())));
    }

    /**
     * The admin-menu icon: the OwnerTrail mark as ONE shape, the tile, with
     * the trail of owners cut out as holes (fill-rule evenodd).
     *
     * WordPress repaints menu SVGs in a single colour to match the menu, so
     * dots drawn on top of the tile in another colour simply merge into it
     * and the mark reads as a blob. Cut out instead, the dots show the
     * sidebar through them whatever colour WordPress paints the rest.
     */
    public static function menuIcon(): string
    {
        $tile = 'M7 1h10a6 6 0 0 1 6 6v10a6 6 0 0 1-6 6H7a6 6 0 0 1-6-6V7a6 6 0 0 1 6-6Z';
        $current = 'M17.6 3.6a2.8 2.8 0 1 0 0 5.6a2.8 2.8 0 1 0 0-5.6Z';
        $past = 'M12 10.1a1.9 1.9 0 1 0 0 3.8a1.9 1.9 0 1 0 0-3.8Z'
            . 'M6.4 15.7a1.9 1.9 0 1 0 0 3.8a1.9 1.9 0 1 0 0-3.8Z';
        $links = 'M14.48 8.77a.75.75 0 1 0 0 1.5a.75.75 0 1 0 0-1.5Z'
            . 'M9.2 14.05a.75.75 0 1 0 0 1.5a.75.75 0 1 0 0-1.5Z';

        return 'data:image/svg+xml;base64,' . base64_encode(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">'
            . '<path fill="black" fill-rule="evenodd" d="' . $tile . $current . $past . $links . '"/></svg>'
        );
    }

    public static function register(Plugin $plugin): void
    {
        $menu = new self($plugin);

        add_action('admin_menu', array($menu, 'addPages'));
        add_action('admin_enqueue_scripts', array($menu, 'enqueueAssets'));

        // The detail page is registered with no parent so it stays out of the
        // menu, which also means WordPress has no idea which menu to light up
        // while it is open — the OwnerTrail menu collapses and nothing is
        // marked current. These two filters point it back at the overview.
        add_filter('parent_file', array($menu, 'highlightParent'));
        add_filter('submenu_file', array($menu, 'highlightSubmenu'));

        // The filters alone are not enough: on this core, $parent_file is
        // still empty by the time the menu is drawn, so the OwnerTrail menu
        // collapsed while a detail page was open. current_screen fires well
        // before admin-header.php includes menu-header.php, which is where both
        // globals are read and filtered, so seeding them here makes them stick.
        add_action('current_screen', array($menu, 'seedMenuHighlight'));

        // Belt and braces: whatever core decides $parent_file is, this adds
        // the two classes it would have added itself, so the menu is open and
        // marked current while a detail page is showing.
        add_filter('add_menu_classes', array($menu, 'markMenuCurrent'));
    }

    /**
     * Keeps the OwnerTrail menu open and highlighted while the hidden
     * detail page is showing.
     *
     * @param string $parentFile
     */
    public function highlightParent($parentFile): string
    {
        return $this->onDetailPage() ? self::SLUG : (string) $parentFile;
    }

    /**
     * Marks Overview as the current submenu item while the detail page is
     * showing, since the detail page has no item of its own.
     *
     * @param string|null $submenuFile
     */
    public function highlightSubmenu($submenuFile): ?string
    {
        return $this->onDetailPage() ? self::SLUG : $submenuFile;
    }

    /**
     * Points WordPress's menu globals at the OwnerTrail menu while the
     * hidden detail page is open, so the menu stays expanded and marked
     * current instead of collapsing.
     */
    /**
     * Adds the open-and-current classes to the OwnerTrail top-level item
     * while the hidden detail page is showing.
     *
     * @param array<int, array<int, string>> $menu
     *
     * @return array<int, array<int, string>>
     */
    public function markMenuCurrent($menu): array
    {
        if (!$this->onDetailPage() || !is_array($menu)) {
            return (array) $menu;
        }

        foreach ($menu as $key => $item) {
            if (!isset($item[2]) || $item[2] !== self::SLUG) {
                continue;
            }

            // wp-not-current-submenu must go: core leaves it on the item, and
            // its CSS positions the submenu as an absolute flyout. With both
            // it and wp-menu-open present the submenu renders open AND
            // positioned as a popup, which is the misalignment.
            $classes = isset($item[4]) ? (string) $item[4] : '';
            $classes = str_replace('wp-not-current-submenu', '', $classes);
            $classes .= ' wp-has-current-submenu wp-menu-open current';

            $menu[$key][4] = trim((string) preg_replace('/\s+/', ' ', $classes));
        }

        return $menu;
    }

    public function seedMenuHighlight(): void
    {
        if (!$this->onDetailPage()) {
            return;
        }

        $GLOBALS['parent_file'] = self::SLUG;
        $GLOBALS['submenu_file'] = self::SLUG;
        // With no parent in the menu, core cannot look this page's title
        // up: the browser tab went blank and admin-header.php passed null
        // to strip_tags(), a deprecation on every visit.
        $GLOBALS['title'] = __('Plugin detail', 'ownertrail');
    }

    private function onDetailPage(): bool
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- which admin screen is open, read only to pick the menu item to highlight.
        if (!isset($_GET['page']) || !is_string($_GET['page'])) {
            return false;
        }

        // Compared against a literal, never used to build anything.
        return sanitize_key(wp_unslash($_GET['page'])) === 'ownertrail-detail';
        // phpcs:enable
    }

    public function addPages(): void
    {
        add_menu_page(
            __('OwnerTrail', 'ownertrail'),
            __('OwnerTrail', 'ownertrail'),
            Actions::CAPABILITY_READ,
            self::SLUG,
            array($this, 'renderOverview'),
            self::menuIcon(),
            65
        );

        add_submenu_page(self::SLUG, __('Overview', 'ownertrail'), __('Overview', 'ownertrail'), Actions::CAPABILITY_READ, self::SLUG, array($this, 'renderOverview'));
        // '' (not null): WP_List_Table's normalize_path()/wp_normalize_path()
        // callers on the WordPress 6.2 floor are not guaranteed the explicit
        // (string) cast that null-safely absorbs on later cores, so pass an
        // already-string parent slug to stay floor-safe.
        // Registered as a real child of this menu, then removed from the
        // menu's display list. Registering it with an empty parent instead
        // leaves WordPress with no mapping from the page back to a menu, so
        // the whole OwnerTrail menu collapses and nothing is marked current
        // while a plugin's detail page is open. remove_submenu_page() only
        // drops the visible item; $_parent_pages keeps the mapping, so the
        // page stays reachable and the menu stays highlighted.
        add_submenu_page('', __('Plugin detail', 'ownertrail'), '', Actions::CAPABILITY_READ, 'ownertrail-detail', array($this, 'renderDetail'));

        // The Events and Settings submenus attach themselves in Tasks 21 and
        // 22. Each page owns its own registration, so no task ever references
        // a class that does not exist yet.
        //
        // @since 1.0.0
        do_action('ownertrail_admin_submenus', self::SLUG);
    }

    public function enqueueAssets(string $hook): void
    {
        // 'index.php' (the dashboard) is the one screen outside this
        // plugin's own pages that needs these styles, for the trust-band
        // colours in DashboardWidget::render(). Adding it here keeps the
        // stylesheet off every other admin screen -- it does not loosen
        // the ownertrail- gate itself.
        if (strpos($hook, self::SLUG) === false && strpos($hook, 'ownertrail-') === false && $hook !== 'index.php') {
            return;
        }

        wp_enqueue_style('ownertrail-admin', plugins_url('assets/admin.css', OWNERTRAIL_FILE), array(), OWNERTRAIL_VERSION);
        wp_enqueue_script('ownertrail-admin', plugins_url('assets/admin.js', OWNERTRAIL_FILE), array(), OWNERTRAIL_VERSION, array('in_footer' => true, 'strategy' => 'defer'));
    }

    public function renderOverview(): void
    {
        $this->guard();
        (new OverviewPage($this->plugin))->render();
    }

    public function renderDetail(): void
    {
        $this->guard();
        (new DetailPage($this->plugin))->render();
    }

    /** Checked inside the render callback, not only at registration time. */
    private function guard(): void
    {
        if (!current_user_can(Actions::CAPABILITY_READ)) {
            wp_die(esc_html__('You do not have permission to view this page.', 'ownertrail'), '', array('response' => 403));
        }
    }
}
