<?php
/**
 * Language Builder Action
 *
 * @package JetpackSocialPostCustomizer
 * @since 3.0.0
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Admin\Tools;

use JetpackSocialPostCustomizer\Contracts\HookableInterface;
use JetpackSocialPostCustomizer\Core\Plugin;
use JetpackSocialPostCustomizer\Build\Core\Console;
use JetpackSocialPostCustomizer\Build\Core\FileSystem;
use JetpackSocialPostCustomizer\Build\Services\Scanner;
use JetpackSocialPostCustomizer\Build\Services\TranslationDictionary;
use JetpackSocialPostCustomizer\Build\Services\PotGenerator;
use JetpackSocialPostCustomizer\Build\Services\PoGenerator;
use JetpackSocialPostCustomizer\Build\Services\MoGenerator;
use JetpackSocialPostCustomizer\Build\Tasks\LanguageTask;

defined('ABSPATH') || exit;

/**
 * Handles the language builder admin action.
 */
final class LanguageBuilderAction implements HookableInterface
{
    /**
     * Register the admin action.
     *
     * @return void
     */
    public function register(): void
    {
        add_action(
            'admin_post_jspc_language_builder',
            [$this, 'run']
        );

        add_action(
            'admin_post_jspc_set_language',
            [$this, 'switchLanguage']
        );
    }


    /**
     * Save the selected JSPC UI language for the current administrator.
     *
     * This changes the plugin's UI locale without changing the site's
     * global WordPress language setting.
     *
     * @return void
     */
    public function switchLanguage(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(
                esc_html__(
                    'You do not have permission to perform this action.',
                    'social-post-customizer-for-jetpack-social'
                )
            );
        }

        check_admin_referer('jspc_set_language');

        $locale = isset($_POST['jspc_language'])
            ? sanitize_text_field(wp_unslash($_POST['jspc_language']))
            : 'ja_JP';

        if (!in_array(
            $locale,
            Plugin::supportedLocales(),
            true
        )) {
            wp_die(
                esc_html__(
                    'Invalid language selection.',
                    'social-post-customizer-for-jetpack-social'
                )
            );
        }

        update_user_meta(
            get_current_user_id(),
            'jspc_language',
            $locale
        );

        $redirect = wp_get_referer();
        if (!$redirect) {
            $redirect = add_query_arg(
                ['page' => 'jspc-tools'],
                admin_url('admin.php')
            );
        }

        $redirect = add_query_arg(
            ['jspc_language_changed' => '1'],
            $redirect
        );

        wp_safe_redirect($redirect);
        exit;
    }

    /**
     * Run the language builder.
     *
     * Generates the POT, PO, and MO translation files for the selected locale.
     *
     * The MO file is generated from the PO catalog by LanguageTask.
     *
     * @return void
     */
    public function run(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(
                esc_html__(
                    'You do not have permission to perform this action.',
                    'social-post-customizer-for-jetpack-social'
                )
            );
        }

        check_admin_referer('jspc_language_builder');

        $locale = isset($_POST['jspc_language'])
            ? sanitize_text_field(wp_unslash($_POST['jspc_language']))
            : 'ja_JP';

        $supportedLocales = Plugin::supportedLocales();

        if (!in_array($locale, $supportedLocales, true)) {
            wp_die(
                esc_html__(
                    'Invalid language selection.',
                    'social-post-customizer-for-jetpack-social'
                )
            );
        }

        // Persist the selected locale and generate files for that same locale
        // in this single submission, without requiring a separate Apply step.
        update_user_meta(
            get_current_user_id(),
            'jspc_language',
            $locale
        );

        try {
            $rootPath = untrailingslashit(JSPC_PLUGIN_DIR);

            /*
             * The LanguageTask reads and writes the bundled plugin catalogs
             * under the project root. Keep every generated artifact on the
             * same path so POT, PO, and MO cannot drift into WP_LANG_DIR.
             */
            $languageDir = untrailingslashit(JSPC_PLUGIN_DIR) . '/languages';

            $console = new Console();
            $filesystem = new FileSystem();

            $scanner = new Scanner($filesystem);

            $dictionary = new TranslationDictionary();

            $potGenerator = new PotGenerator(
                $filesystem,
                $languageDir . '/social-post-customizer-for-jetpack-social.pot'
            );

            $poGenerator = new PoGenerator(
                $filesystem,
                $dictionary,
                $languageDir . '/social-post-customizer-for-jetpack-social-' . $locale . '.po'
            );

            $moGenerator = new MoGenerator(
                $filesystem,
                $languageDir . '/social-post-customizer-for-jetpack-social-' . $locale . '.mo'
            );

            /*
             * The MO generator is supplied to LanguageTask for the current
             * PO -> MO build path. The task remains backward-compatible with
             * the legacy constructor argument order.
             */
            $task = new LanguageTask(
                $console,
                $filesystem,
                $scanner,
                $potGenerator,
                $poGenerator,
                $moGenerator,
                $rootPath,
                $locale
            );

            $task->run();

            $redirect = add_query_arg(
                [
                    'page' => 'jspc-tools',
                    'jspc_language_builder' => 'success',
                ],
                admin_url('admin.php')
            );
        } catch (\Throwable $exception) {
            wp_die(
                '<h2>Language Builder Error</h2>'
                . '<pre>'
                . esc_html($exception->getMessage())
                . '</pre>'
            );
        }

        wp_safe_redirect($redirect);
        exit;
    }
}
