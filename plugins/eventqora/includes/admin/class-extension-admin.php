<?php
/**
 * EventQora Extensions admin management/discovery screen.
 */
if (!defined('ABSPATH')) {
    exit;
}

final class EVQRA_Extensions_Admin {
    const PAGE_SLUG = 'eventqora-extensions';

    public function __construct() {
        add_action('admin_menu', [$this, 'register_menu'], 30);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
    }

    public function register_menu() {
        add_submenu_page(
            'edit.php?post_type=evqra_event',
            __('Extensions', 'eventqora'),
            __('Extensions', 'eventqora'),
            'manage_options',
            self::PAGE_SLUG,
            [$this, 'render']
        );
    }

    public function enqueue_assets($hook) {
        if ($hook !== 'evqra_event_page_' . self::PAGE_SLUG) {
            return;
        }
        wp_enqueue_style('evqra-extensions-admin', EVQRA_PLUGIN_URL . 'assets/css/evqra-extensions-admin.css', ['dashicons'], EVQRA_PLUGIN_VERSION);
        wp_enqueue_script('evqra-extensions-admin', EVQRA_PLUGIN_URL . 'assets/js/evqra-extensions-admin.js', [], EVQRA_PLUGIN_VERSION, true);
    }

    private function get_registry() {
        if (!class_exists('EVQRA_Extension_Manager')) {
            return [[], []];
        }
        $manager = EVQRA_Extension_Manager::instance();
        return [$manager->get_extensions(), $manager->statuses()];
    }

    private function extension_type($extension) {
        $type = method_exists($extension, 'get_type') ? strtolower((string) $extension->get_type()) : 'free';
        return $type === 'pro' ? 'pro' : 'free';
    }

    private function extension_category($extension) {
        $category = method_exists($extension, 'get_category') ? (string) $extension->get_category() : 'other';
        return sanitize_key($category ?: 'other');
    }

    private function extension_description($extension) {
        if (!method_exists($extension, 'get_description')) {
            return __('Extension registered with EventQora Core.', 'eventqora');
        }
        $description = trim(wp_strip_all_tags((string) $extension->get_description()));
        return $description ?: __('Extension registered with EventQora Core.', 'eventqora');
    }

    private function extension_settings_url($extension) {
        if (!method_exists($extension, 'get_settings_url')) {
            return '';
        }
        $value = trim((string) $extension->get_settings_url());
        if ($value === '') {
            return '';
        }
        if (filter_var($value, FILTER_VALIDATE_URL)) {
            return esc_url($value);
        }
        return esc_url(admin_url('admin.php?page=' . sanitize_key($value)));
    }

    private function render_card($extension, $status) {
        $id = sanitize_key((string) $extension->get_id());
        $name = trim((string) $extension->get_name());
        $version = trim((string) $extension->get_version());
        $type = $this->extension_type($extension);
        $category = $this->extension_category($extension);
        $description = $this->extension_description($extension);
        $settings_url = $this->extension_settings_url($extension);
        $status_class = sanitize_html_class($status ?: 'registered');
        ?>
        <article class="evqra-extension-card" data-extension-type="<?php echo esc_attr($type); ?>" data-extension-category="<?php echo esc_attr($category); ?>" data-extension-search="<?php echo esc_attr(strtolower($id . ' ' . $name . ' ' . $description . ' ' . $category)); ?>">
            <div class="evqra-extension-card-top">
                <div class="evqra-extension-icon" aria-hidden="true"><span class="dashicons dashicons-admin-plugins"></span></div>
                <div class="evqra-extension-card-badges">
                    <span class="evqra-extension-badge evqra-extension-badge--<?php echo esc_attr($type); ?>"><?php echo esc_html(strtoupper($type)); ?></span>
                    <span class="evqra-extension-status evqra-extension-status--<?php echo esc_attr($status_class); ?>"><?php echo esc_html(ucwords(str_replace('_', ' ', $status ?: 'registered'))); ?></span>
                </div>
            </div>
            <div class="evqra-extension-card-content">
                <h2><?php echo esc_html($name); ?></h2>
                <p><?php echo esc_html($description); ?></p>
                <div class="evqra-extension-meta">
                    <span><?php esc_html_e('Version', 'eventqora'); ?> <strong><?php echo esc_html($version); ?></strong></span>
                    <span><?php esc_html_e('ID', 'eventqora'); ?> <code><?php echo esc_html($id); ?></code></span>
                    <span><?php esc_html_e('Category', 'eventqora'); ?> <strong><?php echo esc_html(ucwords(str_replace(['-', '_'], ' ', $category))); ?></strong></span>
                </div>
            </div>
            <div class="evqra-extension-card-actions">
                <?php if ($settings_url) : ?><a class="button button-primary" href="<?php echo esc_url($settings_url); ?>"><?php esc_html_e('Settings', 'eventqora'); ?></a><?php endif; ?>
                <?php if (!$settings_url && $status === 'booted') : ?><span class="evqra-extension-ready"><span class="dashicons dashicons-yes-alt"></span><?php esc_html_e('Active and ready', 'eventqora'); ?></span><?php endif; ?>
            </div>
        </article>
        <?php
    }

    public function render() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to manage EventQora extensions.', 'eventqora'));
        }

        [$extensions, $statuses] = $this->get_registry();
        $all = count($extensions);
        $installed = 0;
        $free = 0;
        $pro = 0;
        foreach ($extensions as $extension) {
            $type = $this->extension_type($extension);
            $type === 'pro' ? $pro++ : $free++;
            $id = (string) $extension->get_id();
            if (isset($statuses[$id]) && in_array($statuses[$id], ['booted', 'booted_legacy'], true)) {
                $installed++;
            }
        }
        $diagnostics = [];
        if (class_exists('EVQRA_Extension_Manager')) {
            $diagnostics = EVQRA_Extension_Manager::instance()->diagnostics();
        }
        ?>
        <div class="wrap evqra-extensions-wrap">
            <header class="evqra-extensions-hero">
                <div>
                    <div class="evqra-extensions-eyebrow"><?php esc_html_e('EventQora', 'eventqora'); ?></div>
                    <h1><?php esc_html_e('Extensions', 'eventqora'); ?></h1>
                    <p><?php esc_html_e('Extend EventQora without changing Core. Discover registered extensions, review their status, and open extension-specific settings from one place.', 'eventqora'); ?></p>
                </div>
                <div class="evqra-extensions-hero-stats">
                    <div><strong><?php echo esc_html($all); ?></strong><span><?php esc_html_e('Registered', 'eventqora'); ?></span></div>
                    <div><strong><?php echo esc_html($installed); ?></strong><span><?php esc_html_e('Active', 'eventqora'); ?></span></div>
                </div>
            </header>

            <nav class="evqra-extensions-tabs" aria-label="<?php esc_attr_e('Extension filters', 'eventqora'); ?>">
                <button type="button" class="is-active" data-extension-filter="all"><?php esc_html_e('All', 'eventqora'); ?><span><?php echo esc_html($all); ?></span></button>
                <button type="button" data-extension-filter="installed"><?php esc_html_e('Installed', 'eventqora'); ?><span><?php echo esc_html($installed); ?></span></button>
                <button type="button" data-extension-filter="free"><?php esc_html_e('Free', 'eventqora'); ?><span><?php echo esc_html($free); ?></span></button>
                <button type="button" data-extension-filter="pro"><?php esc_html_e('Pro', 'eventqora'); ?><span><?php echo esc_html($pro); ?></span></button>
            </nav>

            <div class="evqra-extensions-toolbar">
                <label class="evqra-extensions-search"><span class="dashicons dashicons-search" aria-hidden="true"></span><span class="screen-reader-text"><?php esc_html_e('Search extensions', 'eventqora'); ?></span><input id="evqra-extensions-search" type="search" placeholder="<?php esc_attr_e('Search extensions, categories or descriptions…', 'eventqora'); ?>"></label>
                <div class="evqra-extensions-toolbar-note"><span class="dashicons dashicons-info-outline" aria-hidden="true"></span><?php esc_html_e('Extensions are registered through the EventQora Core extension API and validated before boot.', 'eventqora'); ?></div>
            </div>

            <?php if ($diagnostics) : ?>
                <section class="evqra-extension-diagnostics" aria-label="<?php esc_attr_e('Extension diagnostics', 'eventqora'); ?>">
                    <div class="evqra-extension-diagnostics-heading"><span class="dashicons dashicons-warning"></span><strong><?php esc_html_e('Extension diagnostics', 'eventqora'); ?></strong><span><?php echo esc_html(count($diagnostics)); ?></span></div>
                    <div class="evqra-extension-diagnostics-list">
                        <?php foreach ($diagnostics as $diagnostic) : ?>
                            <div><code><?php echo esc_html($diagnostic['extension'] ?? 'unknown'); ?></code><strong><?php echo esc_html($diagnostic['status'] ?? 'failed'); ?></strong><span><?php echo esc_html($diagnostic['message'] ?? ''); ?></span></div>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>

            <main class="evqra-extension-library" id="evqra-extension-library">
                <?php if (!$extensions) : ?>
                    <section class="evqra-extension-empty">
                        <div class="evqra-extension-empty-icon"><span class="dashicons dashicons-admin-plugins"></span></div>
                        <h2><?php esc_html_e('No extensions are installed yet', 'eventqora'); ?></h2>
                        <p><?php esc_html_e('The EventQora extension manager is ready. Extensions that register with EventQora Core will appear here with their type, status, requirements and settings.', 'eventqora'); ?></p>
                        <div class="evqra-extension-empty-points"><span><span class="dashicons dashicons-yes"></span><?php esc_html_e('Free and Pro classification', 'eventqora'); ?></span><span><span class="dashicons dashicons-yes"></span><?php esc_html_e('Compatibility validation', 'eventqora'); ?></span><span><span class="dashicons dashicons-yes"></span><?php esc_html_e('Extension-specific settings', 'eventqora'); ?></span></div>
                    </section>
                <?php else : ?>
                    <?php foreach ($extensions as $extension) : $id = (string) $extension->get_id(); $this->render_card($extension, $statuses[$id] ?? 'registered'); endforeach; ?>
                <?php endif; ?>
                <div class="evqra-extension-no-results" hidden><span class="dashicons dashicons-search"></span><h2><?php esc_html_e('No matching extensions', 'eventqora'); ?></h2><p><?php esc_html_e('Try another search or choose a different filter.', 'eventqora'); ?></p></div>
            </main>

            <section class="evqra-extensions-architecture">
                <div><span class="dashicons dashicons-admin-generic"></span></div>
                <div><h2><?php esc_html_e('Built for a modular EventQora ecosystem', 'eventqora'); ?></h2><p><?php esc_html_e('Core owns Core tables and settings. Extensions integrate through the public extension contract, dependency checks, Settings API, REST API and admin-page registration instead of modifying EventQora Core directly.', 'eventqora'); ?></p></div>
            </section>
        </div>
        <?php
    }
}

new EVQRA_Extensions_Admin();
