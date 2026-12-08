<?php
/**
 * Plugin Bootstrap
 *
 * @package JetpackSocialPostCustomizer
 * @since 3.0.0
 */
declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Core;

use JetpackSocialPostCustomizer\Core\Migration;

defined('ABSPATH') || exit;

final class Plugin
{
    private static ?self $instance = null;

    public static function init(): self
    {
        return self::$instance ??= new self();
    }

    /**
     * Return the supported JSPC UI locales.
     *
     * @return array<int,string>
     */
    public static function supportedLocales(): array
    {
        return [
            'ja_JP',
            'en_US',
            'zh_CN',
            'ko_KR',
            'es_ES',
            'de_DE',
            'fr_FR',
        ];
    }

    private function __construct()
    {
        /*
         * Language Builder selection is a per-user plugin UI locale.
         * The selected JSPC locale is resolved internally by selectedLocale()
         * and applied only at explicit JSPC locale boundaries.
         */
        add_action('plugins_loaded', [$this, 'boot'], 20);
        add_action('enqueue_block_editor_assets', [self::class, 'enqueueBlockEditorAssets']);
        $this->loadTextdomain();
    }

    /**
     * Return the validated JSPC UI locale selected by the current user.
     *
     * @return string
     */
    public static function selectedLocale(): string
    {
        // JSPC language is selected per administrator and must remain
        // independent from the site's WordPress locale.
        $wordpressLocale = determine_locale();

        if ( is_user_logged_in() ) {
            $selected = get_user_meta(
                get_current_user_id(),
                'jspc_language',
                true
            );

            $legacy = [
                'ja_jp' => 'ja_JP',
                'en_us' => 'en_US',
                'zh_cn' => 'zh_CN',
                'ko_kr' => 'ko_KR',
                'es_es' => 'es_ES',
                'de_de' => 'de_DE',
                'fr_fr' => 'fr_FR',
            ];

            if ( is_string( $selected ) && isset( $legacy[ $selected ] ) ) {
                $selected = $legacy[ $selected ];
                update_user_meta(
                    get_current_user_id(),
                    'jspc_language',
                    $selected
                );
            }

            if ( is_string( $selected ) && in_array( $selected, self::supportedLocales(), true ) ) {
                return $selected;
            }
        }

        return self::filterLocale($wordpressLocale);
    }

    /**
     * Enter the selected JSPC locale for a plugin UI request.
     *
     * The WordPress locale filter controls the requested locale, while this
     * method also refreshes the JSPC text domain explicitly. This is needed
     * when the domain was already loaded earlier in the request (for example
     * with ja_JP) and the Language Builder selection changes it to another
     * locale.
     *
     * @return string Previous locale.
     */
    public static function beginSelectedLocale(): string
    {
        return self::beginLocale(self::selectedLocale());
    }

    /**
     * Enter an explicitly validated JSPC locale.
     *
     * This is the single locale boundary used by Preview rendering and
     * Preview AJAX. It always reloads the JSPC text domain after switching,
     * preventing a previously loaded locale from leaking into the current
     * Preview request.
     *
     * @param string $locale Locale to enter.
     * @return string Previous locale.
     */
    public static function beginLocale(string $locale): string
    {
        $supported = [
            'ja_JP',
            'en_US',
            'zh_CN',
            'ko_KR',
            'es_ES',
            'de_DE',
            'fr_FR',
        ];

        if (!in_array($locale, $supported, true)) {
            $locale = self::selectedLocale();
        }

        $previousLocale = determine_locale();

        if ($previousLocale !== $locale) {
            switch_to_locale($locale);
        }

        self::reloadTextdomainForLocale($locale);

        return $previousLocale;
    }

    /**
     * Restore the locale that was active before a JSPC UI request.
     *
     * @param string $previousLocale Previous locale.
     * @return void
     */
    public static function endSelectedLocale(string $previousLocale): void
    {
        $currentLocale = determine_locale();

        if ($currentLocale !== $previousLocale && function_exists('restore_current_locale')) {
            restore_current_locale();
        }

        // Re-load the JSPC domain for the restored WordPress locale.
        self::reloadTextdomainForLocale(determine_locale());
    }

    /**
     * Apply the JSPC per-user locale to plugin/admin requests.
     *
     * @param string $locale Current WordPress locale.
     * @return string
     */
    public static function filterLocale(string $locale): string
    {
        if (!is_user_logged_in()) {
            return $locale;
        }

        $selected = get_user_meta(
            get_current_user_id(),
            'jspc_language',
            true
        );

        $supported = [
            'ja_JP',
            'en_US',
            'zh_CN',
            'ko_KR',
            'es_ES',
            'de_DE',
            'fr_FR',
        ];

        /*
         * Locale codes are case-sensitive. A previous implementation used
         * sanitize_key(), which converted en_US to en_us and caused
         * "Invalid language selection." to be returned. Normalize only known
         * lowercase legacy values; never lowercase valid locale codes.
         */
        $legacy = [
            'ja_jp' => 'ja_JP',
            'en_us' => 'en_US',
            'zh_cn' => 'zh_CN',
            'ko_kr' => 'ko_KR',
            'es_es' => 'es_ES',
            'de_de' => 'de_DE',
            'fr_fr' => 'fr_FR',
        ];

        if (is_string($selected) && isset($legacy[$selected])) {
            $selected = $legacy[$selected];
            update_user_meta(
                get_current_user_id(),
                'jspc_language',
                $selected
            );
        }

        return in_array($selected, $supported, true)
            ? (string) $selected
            : $locale;
    }

    public function boot(): void
    {

		Migration::migrate();
        if (class_exists(Application::class)) {
            Application::instance()->boot();
        } elseif (class_exists(Bootstrap::class)) {
            Bootstrap::instance()->init();
        }
    }

    /**
     * Load the plugin translations.
     *
     * @return void
     */
    private function loadTextdomain(): void
    {
        self::reloadTextdomainForLocale(self::selectedLocale());
    }

    /**
     * Explicitly load the bundled JSPC catalog for a locale.
     *
     * @param string $locale Locale to load.
     * @return void
     */
    private static function reloadTextdomainForLocale(string $locale): void
    {
        if (!defined('JSPC_PLUGIN_BASENAME') || !defined('JSPC_PLUGIN_DIR')) {
            return;
        }

        $domain = 'social-post-customizer-for-jetpack-social';
        $moFile = JSPC_PLUGIN_DIR . 'languages/' . $domain . '-' . $locale . '.mo';

        // A domain can already be loaded earlier in the request. Unload it
        // before loading the selected locale so gettext cannot keep serving
        // stale translations from the previous locale.
        if (is_textdomain_loaded($domain)) {
            unload_textdomain($domain);
        }

        if (is_readable($moFile)) {
            load_textdomain($domain, $moFile);
        }
    }

    /**
     * Enqueue the Gutenberg editor entry point for JSPC Preview.
     *
     * @return void
     */
    public static function enqueueBlockEditorAssets(): void
    {
        if ( ! defined('JSPC_PLUGIN_URL') ) {
            return;
        }

        if ( ! is_admin() || ! current_user_can('manage_options') ) {
            return;
        }

        $screen = function_exists('get_current_screen')
            ? get_current_screen()
            : null;

        if ( ! $screen || 'post' !== $screen->base ) {
            return;
        }

        wp_enqueue_script(
            'jetpack-social-editor-preview',
            JSPC_PLUGIN_URL . 'assets/editor-preview.js',
            [
                'wp-components',
                'wp-data',
                'wp-element',
                'wp-editor',
                'wp-plugins',
            ],
            JSPC_VERSION,
            true
        );

        wp_localize_script(
            'jetpack-social-editor-preview',
            'jspcEditorPreview',
            [
                'adminUrl' => admin_url('admin.php'),
                'page'     => 'jspc-preview',
                'label'       => __('Social Message Preview', 'social-post-customizer-for-jetpack-social'),
                'buttonLabel' => __('Generate Preview', 'social-post-customizer-for-jetpack-social'),
            ]
        );
    }

    private function __clone() {}

    public function __wakeup(): void
    {
        throw new \RuntimeException('Cannot unserialize singleton.');
    }
}
