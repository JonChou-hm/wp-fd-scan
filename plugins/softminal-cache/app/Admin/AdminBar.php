<?php

namespace SoftminalCache\App\Admin;

use SoftminalCache\App\Cache\PageCache;
use SoftminalCache\App\Cache\Purger;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Admin bar menu: Purge all, and Purge this page on the front end. Administrators see it, plus the
 * roles chosen in Tools (see AdminBarRoles).
 */
class AdminBar
{
    const ACTION = 'softminal_cache_purge';

    public function init(): void
    {
        add_action('admin_bar_menu', [$this, 'addMenu'], 100);
        add_action('admin_post_' . self::ACTION, [$this, 'handlePurge']);
    }

    public function addMenu(\WP_Admin_Bar $bar): void
    {
        if (!AdminBarRoles::canPurge() || !PageCache::isActive()) {
            return;
        }

        $parent = ['id' => 'softminal-cache', 'title' => esc_html__('Softminal Cache', 'softminal-cache')];
        // Only administrators can open the plugin's screen; other roles get the menu without a link.
        if (current_user_can('manage_options')) {
            $parent['href'] = admin_url('admin.php?page=' . AdminPage::SLUG);
        }
        $bar->add_node($parent);
        $bar->add_node([
            'id'     => 'softminal-cache-purge-all',
            'parent' => 'softminal-cache',
            'title'  => esc_html__('Purge all', 'softminal-cache'),
            'href'   => $this->purgeUrl('all'),
        ]);

        if (!is_admin()) {
            $bar->add_node([
                'id'     => 'softminal-cache-purge-page',
                'parent' => 'softminal-cache',
                'title'  => esc_html__('Purge this page', 'softminal-cache'),
                'href'   => $this->purgeUrl('page', home_url(add_query_arg([]))),
            ]);
        }
    }

    public function handlePurge(): void
    {
        if (!AdminBarRoles::canPurge()) {
            wp_die(esc_html__('You are not allowed to do that.', 'softminal-cache'), '', ['response' => 403]);
        }
        check_admin_referer(self::ACTION);

        $scope = isset($_GET['scope']) ? sanitize_key(wp_unslash($_GET['scope'])) : 'all';
        $url = isset($_GET['url']) ? esc_url_raw(wp_unslash($_GET['url'])) : '';

        if ($scope === 'page' && $url !== '' && wp_validate_redirect($url, '') !== '') {
            Purger::url($url);
        } else {
            Purger::all();
        }

        $back = current_user_can('manage_options') ? admin_url('admin.php?page=' . AdminPage::SLUG) : admin_url();
        wp_safe_redirect(wp_get_referer() ?: $back);
        exit;
    }

    private function purgeUrl(string $scope, string $url = ''): string
    {
        $args = ['action' => self::ACTION, 'scope' => $scope];
        if ($url !== '') {
            $args['url'] = rawurlencode($url);
        }

        return wp_nonce_url(add_query_arg($args, admin_url('admin-post.php')), self::ACTION);
    }
}
