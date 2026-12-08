<?php
/**
 * Gutenberg Block Registration.
 *
 * Registers dynamic blocks that reuse existing shortcode rendering.
 * No build step required — editor scripts use wp.* globals.
 */

namespace JobMonetizer\Modules\Blocks;

use JobMonetizer\Modules\Shortcodes\JobFeedShortcode;
use JobMonetizer\Modules\Widgets\WidgetShortcodes;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class BlockRegistrar {

    private JobFeedShortcode $feed_shortcode;
    private WidgetShortcodes $widget_shortcodes;

    public function __construct( JobFeedShortcode $feed_shortcode, WidgetShortcodes $widget_shortcodes ) {
        $this->feed_shortcode    = $feed_shortcode;
        $this->widget_shortcodes = $widget_shortcodes;
    }

    public function init(): void {
        add_action( 'init', [ $this, 'register_blocks' ] );
        add_action( 'enqueue_block_assets', [ $this, 'enqueue_editor_assets' ] );
    }

    /**
     * Load frontend CSS + color variables in the block editor (inside iframe).
     * Fires via enqueue_block_assets which runs in both frontend and editor iframe.
     */
    public function enqueue_editor_assets(): void {
        // Only inject color variables in admin/editor context.
        if ( ! is_admin() ) {
            return;
        }

        wp_enqueue_style( 'jobmo-frontend' );
        wp_enqueue_style( 'jobmo-widget' );

        // Inject custom color variables for editor preview.
        $settings    = get_option( 'jobmo_settings', [] );
        $primary     = $settings['primary_color'] ?? '#2563eb';
        $secondary   = $settings['secondary_color'] ?? '#1e40af';
        $custom_css  = sprintf(
            ':root { --jobmo-primary: %s; --jobmo-secondary: %s; }',
            esc_attr( $primary ),
            esc_attr( $secondary )
        );
        wp_add_inline_style( 'jobmo-frontend', $custom_css );
    }

    /**
     * Register all Gutenberg blocks.
     */
    public function register_blocks(): void {
        // Shared editor stylesheet.
        wp_register_style(
            'jobmo-block-editor',
            JOBMO_PLUGIN_URL . 'assets/blocks/editor.css',
            [ 'wp-edit-blocks' ],
            JOBMO_VERSION . '.' . filemtime( JOBMO_PLUGIN_DIR . 'assets/blocks/editor.css' )
        );

        $blocks = [ 'job-feed', 'job-banner', 'job-widget', 'job-inline' ];

        foreach ( $blocks as $block ) {
            $block_dir = JOBMO_PLUGIN_DIR . 'assets/blocks/' . $block;

            // Register editor script for this block.
            wp_register_script(
                "jobmo-block-{$block}",
                JOBMO_PLUGIN_URL . "assets/blocks/{$block}/editor.js",
                [ 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render', 'wp-i18n' ],
                JOBMO_VERSION . '.' . filemtime( $block_dir . '/editor.js' ),
                true
            );

            // Register block type from block.json.
            register_block_type( $block_dir, [
                'render_callback' => [ $this, "render_{$block}" ],
            ] );
        }
    }

    /**
     * Render: Job Feed block.
     */
    public function render_job_feed( array $attributes ): string {
        // Map block attributes to shortcode attributes.
        $atts = [
            'keyword'    => $attributes['keyword'] ?? '',
            'niche_keywords' => $attributes['niche_keywords'] ?? '',
            'location'   => $attributes['location'] ?? '',
            'job_type'   => $attributes['jobType'] ?? 'all',
            'layout'     => $attributes['layout'] ?? 'list',
            'columns'    => $attributes['columns'] ?? 3,
            'limit'      => $attributes['limit'] ?? 12,
        ];

        return $this->feed_shortcode->render( $atts );
    }

    /**
     * Render: Job Banner block.
     */
    public function render_job_banner( array $attributes ): string {
        $atts = [
            'niche_keywords' => $attributes['niche_keywords'] ?? '',
            'location'   => $attributes['location'] ?? '',
            'keyword'    => $attributes['keyword'] ?? '',
            'job_type'   => $attributes['jobType'] ?? 'all',
            'theme'      => $attributes['theme'] ?? 'accent',
            'label'      => $attributes['label'] ?? __( 'Featured Job', 'job-monetizer' ),
        ];

        return $this->widget_shortcodes->render_banner( $atts );
    }

    /**
     * Render: Job Widget block.
     */
    public function render_job_widget( array $attributes ): string {
        $atts = [
            'title'      => $attributes['title'] ?? __( 'Latest Jobs', 'job-monetizer' ),
            'count'      => $attributes['count'] ?? 5,
            'niche_keywords' => $attributes['niche_keywords'] ?? '',
            'location'   => $attributes['location'] ?? '',
            'keyword'    => $attributes['keyword'] ?? '',
            'job_type'   => $attributes['jobType'] ?? 'all',
            'theme'      => $attributes['theme'] ?? 'light',
        ];

        return $this->widget_shortcodes->render_widget( $atts );
    }

    /**
     * Render: Job Inline block.
     */
    public function render_job_inline( array $attributes ): string {
        $atts = [
            'count'      => $attributes['count'] ?? 2,
            'niche_keywords' => $attributes['niche_keywords'] ?? '',
            'location'   => $attributes['location'] ?? '',
            'keyword'    => $attributes['keyword'] ?? '',
            'job_type'   => $attributes['jobType'] ?? 'all',
            'theme'      => $attributes['theme'] ?? 'light',
        ];

        return $this->widget_shortcodes->render_inline( $atts );
    }

    /**
     * Handle render_{$block} dynamic method calls (slug uses hyphens).
     */
    public function __call( string $name, array $arguments ) {
        $normalized = str_replace( '-', '_', $name );
        if ( method_exists( $this, $normalized ) ) {
            return $this->$normalized( ...$arguments );
        }
        return '';
    }
}
