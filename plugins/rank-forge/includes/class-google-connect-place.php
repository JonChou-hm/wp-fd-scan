<?php
/**
 * Where an administrator connects Google in this build.
 *
 * Every hint that sends someone to "connect Google" asks here, so that none of
 * them names a button the build does not have. The connection itself belongs to
 * the Rank Forge Pro add-on. The Avakode build prints the add-on's Connect Google
 * button on Settings → Integrations; the wordpress.org build does not print it
 * there (see RANKFORGE_Admin::render_gsc_connect_prompt), and the add-on's own
 * Analytics & Traffic screen carries the button instead.
 *
 * The answer only makes sense with the add-on loaded. Without it no screen has
 * the button, and callers show no "connect" hint at all.
 *
 * @package RankForge
 */

if (!defined('ABSPATH')) {
    exit;
}

class RANKFORGE_Google_Connect_Place {

    /**
 * @return array{url:string, hint:string, button:string, on_integrations_tab:bool, integrations_tab_desc:string}
 * url: the screen with the button; hint: one sentence that sends there;
 * button: the label of a link to it; on_integrations_tab: whether that
 * screen is Settings → Integrations; integrations_tab_desc: what the
 * Integrations tab says about itself in this build.
 */
    public static function get(): array {
        $place = [
            'url'                   => admin_url('admin.php?page=rankforge-analytics'),
            'hint'                  => __('Connect Google on the Analytics & Traffic screen to get started.', 'rank-forge'),
            'button'                => __('Open Analytics & Traffic', 'rank-forge'),
            'on_integrations_tab'   => false,
            'integrations_tab_desc' => __('Google Search Console and other external services.', 'rank-forge'),
        ];
        return $place;
    }
}
