<?php
/**
 * @package SendigramMail
 */

declare(strict_types=1);

namespace SendigramMail\Admin;

/**
 * Enqueues the built connection app, but only on the plugin's admin page.
 * Reads the wp-scripts-generated *.asset.php for dependencies and version,
 * and hands the REST root + nonce to the frontend.
 */
class Assets
{
    /** @var string */
    public const HANDLE = 'sendigram-mail-connection';

    public function register(): void
    {
        add_action('admin_enqueue_scripts', [$this, 'enqueue']);
    }

    public function enqueue(string $hookSuffix): void
    {
        if ($hookSuffix !== ConnectionPage::$hookSuffix) {
            return;
        }

        $buildPath = SENDIGRAM_MAIL_PATH . 'assets/build/';
        $buildUrl = SENDIGRAM_MAIL_URL . 'assets/build/';
        $assetFile = $buildPath . 'connection.asset.php';

        if (!file_exists($assetFile)) {
            return;
        }

        $asset = require $assetFile;
        $dependencies = $asset['dependencies'] ?? [];
        $version = $asset['version'] ?? SENDIGRAM_MAIL_VERSION;

        wp_enqueue_script(
            self::HANDLE,
            $buildUrl . 'connection.js',
            $dependencies,
            $version,
            true
        );

        // Component styles from core, plus our build CSS if present.
        // @wordpress/scripts emits styles imported from the JS entry as
        // style-<entry>.css, so the connection app's CSS is style-connection.css.
        wp_enqueue_style('wp-components');
        if (file_exists($buildPath . 'style-connection.css')) {
            wp_enqueue_style(
                self::HANDLE,
                $buildUrl . 'style-connection.css',
                ['wp-components'],
                $version
            );
        }

        wp_localize_script(self::HANDLE, 'sendigramMail', [
            'apiRoot' => esc_url_raw(rest_url()),
            'nonce' => wp_create_nonce('wp_rest'),
            'version' => SENDIGRAM_MAIL_VERSION,
        ]);

        // Translations for the JS bundle are delivered by translate.wordpress.org
        // language packs, so no bundled path is passed here.
        wp_set_script_translations(self::HANDLE, 'sendigram-mail');
    }
}
