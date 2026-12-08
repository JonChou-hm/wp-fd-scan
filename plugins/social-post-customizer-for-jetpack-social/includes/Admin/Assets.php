<?php
/**
 * Admin Assets
 *
 * Registers and enqueues admin CSS and JavaScript.
 *
 * @package JetpackSocialPostCustomizer
 * @since   3.0.0
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Admin;

defined( 'ABSPATH' ) || exit;

final class Assets {

    private string $version;

    public function __construct() {
        $this->version = defined( 'JSPC_VERSION' ) ? JSPC_VERSION : '3.0.0';
    }

    public function enqueue( string $hook_suffix ): void {

        if ( ! $this->shouldLoad( $hook_suffix ) ) {
            return;
        }

        $this->enqueueStyles();
        $this->enqueueScripts();
        $this->localizeScript();
    }

    private function shouldLoad( string $hook_suffix ): bool {

        return str_contains(
            $hook_suffix,
            'social-post-customizer-for-jetpack-social'
        );
    }

    private function enqueueStyles(): void {
        $path = JSPC_PLUGIN_DIR . 'assets/admin.css';
        $version = file_exists( $path )
            ? (string) filemtime( $path )
            : $this->version;

        wp_enqueue_style(
            'jspc-admin',
            JSPC_PLUGIN_URL . 'assets/admin.css',
            array(),
            $version
        );
    }

    private function enqueueScripts(): void {
        $path = JSPC_PLUGIN_DIR . 'assets/admin.js';
        $version = file_exists( $path )
            ? (string) filemtime( $path )
            : $this->version;

        wp_enqueue_script(
            'jspc-admin',
            JSPC_PLUGIN_URL . 'assets/admin.js',
            array( 'jquery' ),
            $version,
            true
        );
    }

    private function localizeScript(): void {
        wp_localize_script(
            'jspc-admin',
            'jspcAdmin',
            array(
                'ajaxUrl' => admin_url( 'admin-ajax.php' ),
                'nonce' => wp_create_nonce( 'jspc_admin' ),
                'version' => $this->version,
                'pluginUrl' => defined('JSPC_PLUGIN_URL') ? JSPC_PLUGIN_URL : '',
                'i18n' => array(
                    'saving' => __( 'Saving...', 'social-post-customizer-for-jetpack-social' ),
                    'saved' => __( 'Settings saved.', 'social-post-customizer-for-jetpack-social' ),
                    'error' => __( 'An unexpected error occurred.', 'social-post-customizer-for-jetpack-social' ),
                    'preview' => __( 'Generating preview...', 'social-post-customizer-for-jetpack-social' ),
                    'messageTooShort' => __( 'Post is too short.', 'social-post-customizer-for-jetpack-social' ),
                    'messageTooLong' => __( 'Post is too long.', 'social-post-customizer-for-jetpack-social' ),
                    'hashtagsTooMany' => __( 'Too many hashtags.', 'social-post-customizer-for-jetpack-social' ),
                    'facebookRecommended' => __( 'Within the Facebook recommended range.', 'social-post-customizer-for-jetpack-social' ),
                    /* translators: %d is the recommended maximum character count. */
                    'charsOver' => __( 'Character count exceeds the recommended value of %d characters.', 'social-post-customizer-for-jetpack-social' ),
                    /* translators: %d is the recommended maximum number of hashtags. */
                    'hashtagsReduce' => __( 'We recommend reducing the number of hashtags to %d or fewer.', 'social-post-customizer-for-jetpack-social' ),
                    'addArticleUrl' => __( 'We recommend adding the article URL.', 'social-post-customizer-for-jetpack-social' ),
                    'messageBalanced' => __( 'This social network message is well balanced.', 'social-post-customizer-for-jetpack-social' ),
                    /* translators: %1$d is the recommended hashtag count; %2$d is the current hashtag count. */
                    'hashtagSummaryRecommended' => __( 'Hashtags: recommended %1$d / current %2$d', 'social-post-customizer-for-jetpack-social' ),
                    /* translators: %d is the current hashtag count. */
                    'hashtagSummaryNoRecommendation' => __( 'Hashtags: no recommendation / current %d', 'social-post-customizer-for-jetpack-social' ),
                    'recommendedLabel' => __( 'Recommended:', 'social-post-customizer-for-jetpack-social' ),
                    'ajaxConfigFailed' => __( 'Could not load AJAX settings.', 'social-post-customizer-for-jetpack-social' ),
                    'generatingPreview' => __( 'Generating preview...', 'social-post-customizer-for-jetpack-social' ),
                    'previewGenerated' => __( 'Preview generated.', 'social-post-customizer-for-jetpack-social' ),
                    'previewGenerationFailed' => __( 'Failed to generate preview.', 'social-post-customizer-for-jetpack-social' ),
                    'maxHashtagsRange' => __( 'Enter a maximum hashtag count from 0 to 30.', 'social-post-customizer-for-jetpack-social' ),
                    'savingSettings' => __( 'Saving settings...', 'social-post-customizer-for-jetpack-social' ),
                    'settingsSaveFailed' => __( 'Failed to save settings.', 'social-post-customizer-for-jetpack-social' ),
                    'settingsSavedRegenerate' => __( 'Settings saved. Regenerating preview.', 'social-post-customizer-for-jetpack-social' ),
                    'informationFetchFailed' => __( 'Failed to retrieve information.', 'social-post-customizer-for-jetpack-social' ),
                    'noPreviewMessageToCopy' => __( 'There is no preview message to copy.', 'social-post-customizer-for-jetpack-social' ),
                    'copied' => __( 'Copied.', 'social-post-customizer-for-jetpack-social' ),
                    'copyFailed' => __( 'Copy failed.', 'social-post-customizer-for-jetpack-social' ),
                    'previewReset' => __( 'Preview reset.', 'social-post-customizer-for-jetpack-social' ),
                    'generatePreviewLabel' => __( 'Generate Preview', 'social-post-customizer-for-jetpack-social' ),
                ),
            )
        );
    }
}
