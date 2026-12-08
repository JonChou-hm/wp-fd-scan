<?php
/**
 * Plugin Name:       GlowWrite AI
 * Description:       AI-Powered Content for WordPress. Generate, optimize, and rewrite content for blog posts, product pages, and social media.
 * Version:           1.1.0
 * Requires at least: 6.0
 * Tested up to:      7.1
 * Requires PHP:      8.0
 * Author:            Moti Raj
 * Author URI:        https://motiraj.github.io/motiraj/
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       glowwrite-ai
 * Domain Path:       /languages
 *
 * @package GlowWrite_AI
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

// Check PHP version
if ( version_compare( PHP_VERSION, '8.0', '<' ) ) {
    add_action( 'admin_notices', function() {
        printf(
            '<div class="error"><p>%s</p></div>',
            sprintf(
                /* translators: %s: PHP version */
                esc_html__( 'GlowWrite AI requires PHP 8.0 or higher. Your server is running PHP %s.', 'glowwrite-ai' ),
                esc_html( PHP_VERSION )
            )
        );
    } );
    return;
}

// Check WordPress version
if ( version_compare( get_bloginfo( 'version' ), '6.0', '<' ) ) {
    add_action( 'admin_notices', function() {
        printf(
            '<div class="error"><p>%s</p></div>',
            esc_html__( 'GlowWrite AI requires WordPress 6.0 or higher.', 'glowwrite-ai' )
        );
    } );
    return;
}

// Check for OpenSSL extension
if ( ! extension_loaded( 'openssl' ) ) {
    add_action( 'admin_notices', function() {
        printf(
            '<div class="error"><p>%s</p></div>',
            esc_html__( 'GlowWrite AI requires the OpenSSL PHP extension to be installed.', 'glowwrite-ai' )
        );
    } );
    return;
}

define( 'GLOWWRITE_AI_VERSION', '1.1.0' );
define( 'GLOWWRITE_AI_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'GLOWWRITE_AI_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

// Include Core Classes
require_once GLOWWRITE_AI_PLUGIN_DIR . 'includes/class-glowwrite-settings.php';
require_once GLOWWRITE_AI_PLUGIN_DIR . 'includes/class-glowwrite-api-provider.php';
require_once GLOWWRITE_AI_PLUGIN_DIR . 'includes/class-glowwrite-api-pollinations.php';
require_once GLOWWRITE_AI_PLUGIN_DIR . 'includes/class-glowwrite-api-openai.php';
require_once GLOWWRITE_AI_PLUGIN_DIR . 'includes/class-glowwrite-api-anthropic.php';
require_once GLOWWRITE_AI_PLUGIN_DIR . 'includes/class-glowwrite-api-gemini.php';
require_once GLOWWRITE_AI_PLUGIN_DIR . 'includes/class-glowwrite-prompts.php';
require_once GLOWWRITE_AI_PLUGIN_DIR . 'includes/class-glowwrite-rest.php';
require_once GLOWWRITE_AI_PLUGIN_DIR . 'includes/class-glowwrite-woocommerce.php';

// Activation Hook
register_activation_hook( __FILE__, 'glowwrite_ai_activate' );
function glowwrite_ai_activate() {
    $existing = get_option( 'glowwrite_ai_settings' );
    if ( ! $existing ) {
        update_option( 'glowwrite_ai_settings', [
            'provider'                 => 'pollinations', // Free Instant Mode active out-of-the-box!
            'openai_api_key'           => '',
            'anthropic_api_key'        => '',
            'gemini_api_key'           => '',
            'default_tone'             => 'professional',
            'default_lang'             => 'en',
            'enable_image_generation'  => '1',
            'image_generation_model'   => 'flux',
            'enable_seo_heading'       => '1',
            'enable_table_of_contents' => '1',
            'remove_data_on_uninstall' => '0',
        ] );
    }

    // Flush rewrite rules to ensure REST API routes are registered
    flush_rewrite_rules();
}

// Deactivation Hook
register_deactivation_hook( __FILE__, 'glowwrite_ai_deactivate' );
function glowwrite_ai_deactivate() {
    flush_rewrite_rules();
}

// Initialize Plugin
function glowwrite_ai_init() {
    \GlowWrite_Settings::init();
    \GlowWrite_REST::init();
    \GlowWrite_WooCommerce::init();
}
add_action( 'plugins_loaded', 'glowwrite_ai_init' );

// Register Post Meta for SEO & Social Parameters
function glowwrite_ai_register_post_meta() {
    $meta_keys = [
        '_glowwrite_seo_title',
        '_glowwrite_seo_description',
        '_glowwrite_focus_keyword',
        '_glowwrite_social_title',
        '_glowwrite_social_description',
    ];
    $screens = apply_filters( 'glowwrite_ai_metabox_screens', [ 'post', 'page' ] );
    if ( post_type_exists( 'product' ) ) {
        $screens[] = 'product';
    }

    foreach ( $screens as $screen ) {
        foreach ( $meta_keys as $key ) {
            register_post_meta( $screen, $key, [
                'show_in_rest'  => true,
                'single'        => true,
                'type'          => 'string',
                'auth_callback' => function() {
                    return current_user_can( 'edit_posts' ) || current_user_can( 'edit_pages' );
                }
            ] );
        }
    }
}
add_action( 'init', 'glowwrite_ai_register_post_meta' );

// Frontend OpenGraph & Twitter Meta Tags (if no 3rd-party SEO plugin active)
function glowwrite_ai_frontend_social_meta() {
    if ( ! is_singular() ) {
        return;
    }
    if ( defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'AIOSEO_VERSION' ) ) {
        return;
    }

    $post_id   = get_the_ID();
    $seo_title = get_post_meta( $post_id, '_glowwrite_seo_title', true );
    $seo_desc  = get_post_meta( $post_id, '_glowwrite_seo_description', true );
    $soc_title = get_post_meta( $post_id, '_glowwrite_social_title', true ) ?: ( $seo_title ?: get_the_title() );
    $soc_desc  = get_post_meta( $post_id, '_glowwrite_social_description', true ) ?: ( $seo_desc ?: get_the_excerpt() );

    if ( $soc_title ) {
        echo '<meta property="og:title" content="' . esc_attr( $soc_title ) . '" />' . "\n";
        echo '<meta name="twitter:title" content="' . esc_attr( $soc_title ) . '" />' . "\n";
    }
    if ( $soc_desc ) {
        echo '<meta property="og:description" content="' . esc_attr( $soc_desc ) . '" />' . "\n";
        echo '<meta name="twitter:description" content="' . esc_attr( $soc_desc ) . '" />' . "\n";
    }
    echo '<meta name="twitter:card" content="summary_large_image" />' . "\n";
}
add_action( 'wp_head', 'glowwrite_ai_frontend_social_meta', 5 );

// Common Localized Script Data
function glowwrite_ai_get_localized_data() {
    $options = get_option( 'glowwrite_ai_settings', [] );

    return [
        'apiUrl'      => esc_url_raw( rest_url( 'glowwrite-ai/v1/' ) ),
        'nonce'       => wp_create_nonce( 'wp_rest' ),
        'hasKey'      => '1', // Always ready due to zero-config Instant Mode!
        'hasProKey'   => \GlowWrite_Settings::has_any_pro_key() ? '1' : '0',
        'provider'    => esc_html( \GlowWrite_Settings::get_provider() ),
        'providers'   => \GlowWrite_Settings::get_configured_providers(),
        'settingsUrl' => esc_url( admin_url( 'admin.php?page=glowwrite-ai-settings' ) ),
        'defaultTone' => isset( $options['default_tone'] ) ? esc_html( $options['default_tone'] ) : 'professional',
        'version'     => GLOWWRITE_AI_VERSION,
    ];
}

// Enqueue Block Editor Assets
function glowwrite_ai_enqueue_block_editor_assets() {
    if ( ! current_user_can( 'edit_posts' ) && ! current_user_can( 'edit_pages' ) ) {
        return;
    }

    $asset_file = GLOWWRITE_AI_PLUGIN_DIR . 'build/index.asset.php';

    if ( file_exists( $asset_file ) ) {
        $assets = require $asset_file;
        wp_enqueue_script(
            'glowwrite-ai-editor-script',
            GLOWWRITE_AI_PLUGIN_URL . 'build/index.js',
            $assets['dependencies'],
            $assets['version'],
            true
        );

        if ( file_exists( GLOWWRITE_AI_PLUGIN_DIR . 'assets/glowwrite-editor.css' ) ) {
            wp_enqueue_style(
                'glowwrite-ai-editor-style',
                GLOWWRITE_AI_PLUGIN_URL . 'assets/glowwrite-editor.css',
                [],
                GLOWWRITE_AI_VERSION
            );
        }

        wp_localize_script( 'glowwrite-ai-editor-script', 'glowwriteAiData', glowwrite_ai_get_localized_data() );
    }
}
add_action( 'enqueue_block_editor_assets', 'glowwrite_ai_enqueue_block_editor_assets' );

// Classic Editor & Meta Box Assets
function glowwrite_ai_enqueue_editor_assets( $hook ) {
    if ( ! in_array( $hook, [ 'post.php', 'post-new.php' ], true ) ) {
        return;
    }

    if ( ! current_user_can( 'edit_posts' ) && ! current_user_can( 'edit_pages' ) ) {
        return;
    }

    wp_enqueue_style(
        'glowwrite-ai-editor-css',
        GLOWWRITE_AI_PLUGIN_URL . 'assets/glowwrite-editor.css',
        [],
        GLOWWRITE_AI_VERSION
    );

    wp_enqueue_script(
        'glowwrite-ai-metabox',
        GLOWWRITE_AI_PLUGIN_URL . 'assets/metabox.js',
        [ 'jquery' ],
        GLOWWRITE_AI_VERSION,
        true
    );

    $shared_data = glowwrite_ai_get_localized_data();
    wp_localize_script( 'glowwrite-ai-metabox', 'glowwriteAiData', $shared_data );

    wp_enqueue_script(
        'glowwrite-ai-classic',
        GLOWWRITE_AI_PLUGIN_URL . 'assets/classic-editor.js',
        [ 'jquery' ],
        GLOWWRITE_AI_VERSION,
        true
    );
    wp_localize_script( 'glowwrite-ai-classic', 'glowwriteAiData', $shared_data );
}
add_action( 'admin_enqueue_scripts', 'glowwrite_ai_enqueue_editor_assets' );

// Prominent Button Above Editor Next to "Add Media" (Classic Editor & Textareas)
function glowwrite_ai_add_editor_media_button( $editor_id ) {
    if ( ! current_user_can( 'edit_posts' ) && ! current_user_can( 'edit_pages' ) ) {
        return;
    }
    printf(
        '<button type="button" class="button glowwrite-media-toolbar-btn glowwrite-open-lightbox" style="border-color:#6366f1; color:#ffffff; background: linear-gradient(135deg, #6366f1 0%, #8b5cf6 100%%); font-weight:700; border-radius:4px; box-shadow:0 2px 4px rgba(99,102,241,0.25);" title="%s">
            <span class="dashicons dashicons-superhero" style="font-size:16px; width:16px; height:16px; vertical-align:middle; margin-right:4px; color:#ffffff;"></span>
            %s
        </button>',
        esc_attr__( 'Open GlowWrite AI Creator Lightbox', 'glowwrite-ai' ),
        esc_html__( '✨ Write with GlowWrite AI', 'glowwrite-ai' )
    );
}
add_action( 'media_buttons', 'glowwrite_ai_add_editor_media_button', 11 );

// In-Editor Banner Above TinyMCE in Classic Editor
function glowwrite_ai_classic_editor_banner() {
    if ( ! current_user_can( 'edit_posts' ) && ! current_user_can( 'edit_pages' ) ) {
        return;
    }
    $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
    if ( ! $screen || ! in_array( $screen->base, [ 'post' ], true ) ) {
        return;
    }
    ?>
    <div class="glowwrite-classic-editor-banner">
        <div class="glowwrite-classic-banner-left">
            <span class="glowwrite-classic-banner-badge">✨ Free AI Ready</span>
            <strong><?php esc_html_e( 'GlowWrite AI Assistant:', 'glowwrite-ai' ); ?></strong>
            <span><?php esc_html_e( '1-Click visible AI tools for posts and pages.', 'glowwrite-ai' ); ?></span>
        </div>
        <div class="glowwrite-classic-banner-actions">
            <button type="button" class="button button-primary glowwrite-open-lightbox glowwrite-btn-classic-primary" data-step="parameters" data-type="post" title="<?php esc_attr_e( 'Generate full article', 'glowwrite-ai' ); ?>">
                ✨ <?php esc_html_e( 'Full Article', 'glowwrite-ai' ); ?>
            </button>
            <button type="button" class="button glowwrite-open-lightbox" data-step="parameters" data-type="seo" title="<?php esc_attr_e( 'Keyword-targeted SEO content', 'glowwrite-ai' ); ?>">
                🎯 <?php esc_html_e( 'SEO Post', 'glowwrite-ai' ); ?>
            </button>
            <button type="button" class="button glowwrite-open-lightbox" data-step="parameters" data-type="outline" title="<?php esc_attr_e( 'Titles and H2/H3 outline', 'glowwrite-ai' ); ?>">
                📑 <?php esc_html_e( 'Outline', 'glowwrite-ai' ); ?>
            </button>
            <button type="button" class="button" onclick="jQuery('.glowwrite-card[data-action=\'toc\']').click();" title="<?php esc_attr_e( 'Insert Table of Contents', 'glowwrite-ai' ); ?>">
                📌 <?php esc_html_e( 'Insert TOC', 'glowwrite-ai' ); ?>
            </button>
            <button type="button" class="button" onclick="jQuery('.glowwrite-card[data-action=\'meta\']').click();" title="<?php esc_attr_e( 'Generate SEO Meta Description', 'glowwrite-ai' ); ?>">
                🔍 <?php esc_html_e( 'Meta Desc', 'glowwrite-ai' ); ?>
            </button>
            <button type="button" class="button" onclick="jQuery('.glowwrite-card[data-action=\'rewrite\']').click();" title="<?php esc_attr_e( 'Polish or rewrite text', 'glowwrite-ai' ); ?>">
                ✍️ <?php esc_html_e( 'Polish', 'glowwrite-ai' ); ?>
            </button>
        </div>
    </div>
    <?php
}
add_action( 'edit_form_after_title', 'glowwrite_ai_classic_editor_banner' );

// Top Admin Bar Quick-Action Node (Visible on All Post Edit Screens)
function glowwrite_ai_admin_bar_menu( $wp_admin_bar ) {
    if ( ! is_admin() || ( ! current_user_can( 'edit_posts' ) && ! current_user_can( 'edit_pages' ) ) ) {
        return;
    }
    $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
    if ( ! $screen || ! in_array( $screen->base, [ 'post', 'edit' ], true ) ) {
        return;
    }

    $wp_admin_bar->add_node( [
        'id'    => 'glowwrite-ai-admin-bar',
        'title' => '<span style="display:inline-flex; align-items:center; gap:5px; font-weight:700;"><span style="color:#c084fc; font-size:15px;">✨</span> <span style="color:#ffffff; font-weight:700;">GlowWrite AI</span></span>',
        'href'  => '#',
        'meta'  => [
            'onclick' => 'if(window.glowwriteOpenAssistant){window.glowwriteOpenAssistant();return false;}jQuery(".glowwrite-open-lightbox").first().click();return false;',
            'title'   => __( 'Open GlowWrite AI Creator', 'glowwrite-ai' ),
        ],
    ] );

    $wp_admin_bar->add_node( [
        'id'     => 'glowwrite-ai-bar-write',
        'parent' => 'glowwrite-ai-admin-bar',
        'title'  => __( '✨ Write Post / Page with AI', 'glowwrite-ai' ),
        'href'   => '#',
        'meta'   => [
            'onclick' => 'if(window.glowwriteOpenAssistant){window.glowwriteOpenAssistant();return false;}window.dispatchEvent(new CustomEvent("glowwrite:open-creator-lightbox", {detail: {step: "parameters", type: "post"}}));jQuery(".glowwrite-open-lightbox").first().click();return false;',
        ],
    ] );

    $wp_admin_bar->add_node( [
        'id'     => 'glowwrite-ai-bar-seo',
        'parent' => 'glowwrite-ai-admin-bar',
        'title'  => __( '🎯 Generate Targeted SEO Content', 'glowwrite-ai' ),
        'href'   => '#',
        'meta'   => [
            'onclick' => 'window.dispatchEvent(new CustomEvent("glowwrite:open-creator-lightbox", {detail: {step: "parameters", type: "seo"}}));return false;',
        ],
    ] );

    $wp_admin_bar->add_node( [
        'id'     => 'glowwrite-ai-bar-outline',
        'parent' => 'glowwrite-ai-admin-bar',
        'title'  => __( '📑 Generate SEO Titles & Outline', 'glowwrite-ai' ),
        'href'   => '#',
        'meta'   => [
            'onclick' => 'window.dispatchEvent(new CustomEvent("glowwrite:open-creator-lightbox", {detail: {step: "parameters", type: "outline"}}));return false;',
        ],
    ] );

    $wp_admin_bar->add_node( [
        'id'     => 'glowwrite-ai-bar-toc',
        'parent' => 'glowwrite-ai-admin-bar',
        'title'  => __( '📌 1-Click Table of Contents', 'glowwrite-ai' ),
        'href'   => '#',
        'meta'   => [
            'onclick' => 'jQuery(".glowwrite-card[data-action=\'toc\']").click();return false;',
        ],
    ] );

    $wp_admin_bar->add_node( [
        'id'     => 'glowwrite-ai-bar-settings',
        'parent' => 'glowwrite-ai-admin-bar',
        'title'  => __( '⚙️ GlowWrite AI Settings', 'glowwrite-ai' ),
        'href'   => admin_url( 'admin.php?page=glowwrite-ai-settings' ),
    ] );
}
add_action( 'admin_bar_menu', 'glowwrite_ai_admin_bar_menu', 99 );

// Add "✨ Create with GlowWrite AI" Button Next to "Add New" on All Posts & Pages Screens
function glowwrite_ai_enqueue_all_posts_btn( $hook ) {
    if ( $hook === 'edit.php' ) {
        $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
        $post_type = ( $screen && ! empty( $screen->post_type ) ) ? $screen->post_type : ( isset( $_GET['post_type'] ) ? sanitize_key( $_GET['post_type'] ) : 'post' );
        $btn_label = esc_js( __( '✨ Create with AI', 'glowwrite-ai' ) );
        $btn_url   = esc_url( admin_url( 'post-new.php?post_type=' . $post_type . '&glowwrite_open=1' ) );
        $js = "
        jQuery(document).ready(function($) {
            var addNewBtn = $('.wrap .page-title-action').first();
            if (addNewBtn.length && !$('#glowwrite_page_title_btn').length) {
                var aiBtn = $('<a href=\"{$btn_url}\" id=\"glowwrite_page_title_btn\" class=\"page-title-action glowwrite-page-title-btn\">{$btn_label}</a>');
                addNewBtn.after(aiBtn);
            }
        });";
        wp_add_inline_script( 'jquery', $js );

        // Add small button style
        $css = "
        .glowwrite-page-title-btn {
            background: linear-gradient(135deg, #6366f1 0%, #8b5cf6 100%) !important;
            color: #ffffff !important;
            border: none !important;
            font-weight: 600 !important;
            box-shadow: 0 2px 4px rgba(99, 102, 241, 0.25) !important;
            transition: all 0.2s ease !important;
        }
        .glowwrite-page-title-btn:hover {
            background: linear-gradient(135deg, #4f46e5 0%, #7c3aed 100%) !important;
            color: #ffffff !important;
            transform: translateY(-1px);
            box-shadow: 0 4px 10px rgba(99, 102, 241, 0.35) !important;
        }";
        wp_register_style( 'glowwrite-all-posts-css', false, [], GLOWWRITE_AI_VERSION );
        wp_enqueue_style( 'glowwrite-all-posts-css' );
        wp_add_inline_style( 'glowwrite-all-posts-css', $css );
    }
}
add_action( 'admin_enqueue_scripts', 'glowwrite_ai_enqueue_all_posts_btn' );

// Register Meta Box on all public post types
function glowwrite_ai_register_metabox() {
    $screens = apply_filters( 'glowwrite_ai_metabox_screens', [ 'post', 'page' ] );
    if ( post_type_exists( 'product' ) ) {
        $screens[] = 'product';
    }

    foreach ( $screens as $screen ) {
        add_meta_box(
            'glowwrite_ai_metabox',
            __( '✨ GlowWrite AI Assistant', 'glowwrite-ai' ),
            'glowwrite_ai_render_metabox',
            $screen,
            'normal',
            'high'
        );
    }
}
add_action( 'add_meta_boxes', 'glowwrite_ai_register_metabox' );

// Render the Meta Box Content
function glowwrite_ai_render_metabox( $post ) {
    $settings_url = admin_url( 'admin.php?page=glowwrite-ai-settings' );
    $options      = get_option( 'glowwrite_ai_settings', [] );
    $default_tone = isset( $options['default_tone'] ) ? $options['default_tone'] : 'professional';
    $provider     = \GlowWrite_Settings::get_provider();
    $has_pro_key  = \GlowWrite_Settings::has_any_pro_key();
    $providers    = \GlowWrite_Settings::get_configured_providers();
    ?>
    <div class="glowwrite-metabox-wrapper">
        <!-- Top Status Bar with In-Editor Model Switcher & Mode Badge -->
        <div class="glowwrite-mode-badge-wrap">
            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                <?php if ( ! $has_pro_key && $provider === 'pollinations' ) : ?>
                    <span class="glowwrite-mode-badge">
                        ✨ <?php esc_html_e( 'Mode: Free Instant Mode (No API Key Required)', 'glowwrite-ai' ); ?>
                    </span>
                    <a href="<?php echo esc_url( $settings_url ); ?>" target="_blank" style="font-size: 11.5px; color: #6366f1; text-decoration: none; font-weight: 600;">
                        <?php esc_html_e( 'Want GPT-4o, Claude, or Gemini? Add your free/pro API key →', 'glowwrite-ai' ); ?>
                    </a>
                <?php else : ?>
                    <span class="glowwrite-mode-badge pro">
                        ⚡ <?php printf( esc_html__( 'Active: %s', 'glowwrite-ai' ), esc_html( ucfirst( $provider ) ) ); ?>
                    </span>
                <?php endif; ?>
            </div>

            <!-- In-Editor Model Switcher -->
            <div style="display: flex; align-items: center; gap: 6px;">
                <label for="glowwrite_metabox_provider" style="font-size: 11.5px; font-weight: 700; color: #475569; margin: 0;">
                    <?php esc_html_e( 'Model:', 'glowwrite-ai' ); ?>
                </label>
                <select id="glowwrite_metabox_provider" class="glowwrite-model-select">
                    <option value="pollinations" <?php selected( $provider, 'pollinations' ); ?>>
                        ✨ <?php esc_html_e( 'Free Instant AI', 'glowwrite-ai' ); ?>
                    </option>
                    <option value="gemini" <?php selected( $provider, 'gemini' ); ?>>
                        <?php esc_html_e( 'Google Gemini', 'glowwrite-ai' ); ?> <?php echo $providers['gemini']['configured'] ? '' : esc_html__( '(Not configured)', 'glowwrite-ai' ); ?>
                    </option>
                    <option value="openai" <?php selected( $provider, 'openai' ); ?>>
                        <?php esc_html_e( 'OpenAI GPT-4o', 'glowwrite-ai' ); ?> <?php echo $providers['openai']['configured'] ? '' : esc_html__( '(Not configured)', 'glowwrite-ai' ); ?>
                    </option>
                    <option value="anthropic" <?php selected( $provider, 'anthropic' ); ?>>
                        <?php esc_html_e( 'Anthropic Claude', 'glowwrite-ai' ); ?> <?php echo $providers['anthropic']['configured'] ? '' : esc_html__( '(Not configured)', 'glowwrite-ai' ); ?>
                    </option>
                </select>
                <button type="button" class="glowwrite-btn-secondary glowwrite-open-lightbox" style="padding: 4px 10px; font-size: 12px; cursor: pointer;">
                    ✨ <?php esc_html_e( 'Open Lightbox', 'glowwrite-ai' ); ?>
                </button>
            </div>
        </div>

        <!-- Quick Action Cards Grid (6 High-Value Actions) -->
        <div class="glowwrite-action-grid">
            <div class="glowwrite-card active" data-action="generate-post">
                <div>
                    <div class="glowwrite-card-header">
                        <span class="glowwrite-card-icon">✨</span>
                        <h4><?php esc_html_e( 'Full Article', 'glowwrite-ai' ); ?></h4>
                    </div>
                    <p><?php esc_html_e( 'Draft a complete post with H1/H2 headings, direct-answer hook, and takeaways.', 'glowwrite-ai' ); ?></p>
                </div>
                <span class="glowwrite-card-action"><?php esc_html_e( 'Draft Article →', 'glowwrite-ai' ); ?></span>
            </div>

            <div class="glowwrite-card" data-action="seo">
                <div>
                    <div class="glowwrite-card-header">
                        <span class="glowwrite-card-icon">🎯</span>
                        <h4><?php esc_html_e( 'SEO Targeted', 'glowwrite-ai' ); ?></h4>
                    </div>
                    <p><?php esc_html_e( 'Content optimized for Google search intent around your focus keyword.', 'glowwrite-ai' ); ?></p>
                </div>
                <span class="glowwrite-card-action"><?php esc_html_e( 'SEO Article →', 'glowwrite-ai' ); ?></span>
            </div>

            <div class="glowwrite-card" data-action="outline">
                <div>
                    <div class="glowwrite-card-header">
                        <span class="glowwrite-card-icon">📑</span>
                        <h4><?php esc_html_e( 'SEO Outline & Titles', 'glowwrite-ai' ); ?></h4>
                    </div>
                    <p><?php esc_html_e( 'Generate 3 click-worthy H1 title options and complete structured H2/H3 subheadings.', 'glowwrite-ai' ); ?></p>
                </div>
                <span class="glowwrite-card-action"><?php esc_html_e( 'Generate Outline →', 'glowwrite-ai' ); ?></span>
            </div>

            <div class="glowwrite-card" data-action="toc">
                <div>
                    <div class="glowwrite-card-header">
                        <span class="glowwrite-card-icon">📌</span>
                        <h4><?php esc_html_e( 'Table of Contents', 'glowwrite-ai' ); ?></h4>
                    </div>
                    <p><?php esc_html_e( 'Scan all H2/H3 headings in this post and insert a smooth anchor-linked TOC block.', 'glowwrite-ai' ); ?></p>
                </div>
                <span class="glowwrite-card-action"><?php esc_html_e( 'Insert TOC →', 'glowwrite-ai' ); ?></span>
            </div>

            <div class="glowwrite-card" data-action="meta">
                <div>
                    <div class="glowwrite-card-header">
                        <span class="glowwrite-card-icon">🔍</span>
                        <h4><?php esc_html_e( 'Meta Description', 'glowwrite-ai' ); ?></h4>
                    </div>
                    <p><?php esc_html_e( 'Generate a 150–160 character snippet with 1-click sync to Yoast & Rank Math.', 'glowwrite-ai' ); ?></p>
                </div>
                <span class="glowwrite-card-action"><?php esc_html_e( 'Generate Meta →', 'glowwrite-ai' ); ?></span>
            </div>

            <div class="glowwrite-card" data-action="rewrite">
                <div>
                    <div class="glowwrite-card-header">
                        <span class="glowwrite-card-icon">✍️</span>
                        <h4><?php esc_html_e( 'Improve & Rewrite', 'glowwrite-ai' ); ?></h4>
                    </div>
                    <p><?php esc_html_e( 'Polish tone, fix grammar, simplify, expand, or rewrite any draft content.', 'glowwrite-ai' ); ?></p>
                </div>
                <span class="glowwrite-card-action"><?php esc_html_e( 'Polish Text →', 'glowwrite-ai' ); ?></span>
            </div>
        </div>

        <!-- Inline Interactive Generator Form -->
        <div class="glowwrite-generator-box">
            <div class="glowwrite-generator-header">
                <h4 id="glowwrite_panel_heading"><span class="dashicons dashicons-superhero"></span> <?php esc_html_e( 'Quick AI Content Generator', 'glowwrite-ai' ); ?></h4>
                <span style="font-size: 12px; color: #64748b;" id="glowwrite_active_provider_label">
                    <?php
                    printf( esc_html__( 'Selected: %s', 'glowwrite-ai' ), '<strong>' . esc_html( ucfirst( $provider ) ) . '</strong>' );
                    ?>
                </span>
            </div>

            <div class="glowwrite-form-row" id="glowwrite_topic_row">
                <label id="glowwrite_topic_label" for="glowwrite_inline_topic"><?php esc_html_e( 'Topic / Main Subject:', 'glowwrite-ai' ); ?></label>
                <textarea id="glowwrite_inline_topic" rows="3" placeholder="<?php esc_attr_e( 'e.g. 10 Essential Morning Habits for Productivity', 'glowwrite-ai' ); ?>"></textarea>
            </div>

            <div class="glowwrite-form-row" id="glowwrite_keyword_row" style="display: none;">
                <label for="glowwrite_inline_keyword"><?php esc_html_e( 'Target Focus Keyword:', 'glowwrite-ai' ); ?></label>
                <input type="text" id="glowwrite_inline_keyword" placeholder="<?php esc_attr_e( 'e.g. morning habits', 'glowwrite-ai' ); ?>" />
            </div>

            <div class="glowwrite-form-row" id="glowwrite_mode_row" style="display: none;">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 4px;">
                    <label for="glowwrite_inline_mode" style="margin: 0;"><?php esc_html_e( 'Rewrite Goal:', 'glowwrite-ai' ); ?></label>
                    <button type="button" class="button button-small" id="glowwrite_grab_editor_text">
                        <?php esc_html_e( '↓ Grab text from editor', 'glowwrite-ai' ); ?>
                    </button>
                </div>
                <select id="glowwrite_inline_mode">
                    <option value="improve"><?php esc_html_e( 'Improve Grammar & Readability', 'glowwrite-ai' ); ?></option>
                    <option value="shorten"><?php esc_html_e( 'Simplify & Shorten', 'glowwrite-ai' ); ?></option>
                    <option value="expand"><?php esc_html_e( 'Expand with More Detail', 'glowwrite-ai' ); ?></option>
                    <option value="persuasive"><?php esc_html_e( 'Make More Persuasive', 'glowwrite-ai' ); ?></option>
                    <option value="casual"><?php esc_html_e( 'Make Casual & Friendly', 'glowwrite-ai' ); ?></option>
                    <option value="formal"><?php esc_html_e( 'Make Formal & Professional', 'glowwrite-ai' ); ?></option>
                </select>
            </div>

            <div class="glowwrite-form-flex" id="glowwrite_tone_row">
                <div>
                    <div class="glowwrite-form-row">
                        <label for="glowwrite_action_type"><?php esc_html_e( 'Action:', 'glowwrite-ai' ); ?></label>
                        <select id="glowwrite_action_type">
                            <option value="generate-post"><?php esc_html_e( 'Generate Full Article', 'glowwrite-ai' ); ?></option>
                            <option value="seo"><?php esc_html_e( 'Targeted SEO Article', 'glowwrite-ai' ); ?></option>
                            <option value="outline"><?php esc_html_e( 'SEO Titles & H2/H3 Outline', 'glowwrite-ai' ); ?></option>
                            <option value="toc"><?php esc_html_e( '1-Click Table of Contents', 'glowwrite-ai' ); ?></option>
                            <option value="meta"><?php esc_html_e( 'SEO Meta Description', 'glowwrite-ai' ); ?></option>
                            <option value="rewrite"><?php esc_html_e( 'Rewrite / Polish Draft', 'glowwrite-ai' ); ?></option>
                        </select>
                    </div>
                </div>
                <div id="glowwrite_tone_select_wrap">
                    <div class="glowwrite-form-row">
                        <label for="glowwrite_inline_tone"><?php esc_html_e( 'Tone of Voice:', 'glowwrite-ai' ); ?></label>
                        <select id="glowwrite_inline_tone">
                            <option value="professional" <?php selected( $default_tone, 'professional' ); ?>><?php esc_html_e( 'Professional', 'glowwrite-ai' ); ?></option>
                            <option value="casual" <?php selected( $default_tone, 'casual' ); ?>><?php esc_html_e( 'Casual & Friendly', 'glowwrite-ai' ); ?></option>
                            <option value="informative" <?php selected( $default_tone, 'informative' ); ?>><?php esc_html_e( 'Informative', 'glowwrite-ai' ); ?></option>
                            <option value="persuasive" <?php selected( $default_tone, 'persuasive' ); ?>><?php esc_html_e( 'Persuasive', 'glowwrite-ai' ); ?></option>
                            <option value="humorous" <?php selected( $default_tone, 'humorous' ); ?>><?php esc_html_e( 'Humorous', 'glowwrite-ai' ); ?></option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="glowwrite-form-actions">
                <button type="button" class="glowwrite-btn-primary" id="glowwrite_btn_generate">
                    ✨ <?php esc_html_e( 'Generate with AI', 'glowwrite-ai' ); ?>
                </button>
                <span style="font-size: 12px; color: #64748b;">
                    <?php esc_html_e( 'Safe insertion: You can review and choose how to insert before updating.', 'glowwrite-ai' ); ?>
                </span>
            </div>

            <div id="glowwrite_status_message"></div>

            <!-- Preview Area -->
            <div id="glowwrite_preview_container" class="glowwrite-output-box" style="display: none;">
                <input type="hidden" id="glowwrite_generated_raw" value="" />
                <input type="hidden" id="glowwrite_generated_title" value="" />

                <div class="glowwrite-output-header">
                    <strong id="glowwrite_preview_title" style="font-size: 13px; color: #1e293b;"></strong>
                    <div style="display: flex; gap: 8px;">
                        <button type="button" class="button button-small" id="glowwrite_copy_btn">
                            📋 <?php esc_html_e( 'Copy HTML', 'glowwrite-ai' ); ?>
                        </button>
                        <button type="button" class="button button-small" id="glowwrite_clear_preview">
                            ✕ <?php esc_html_e( 'Close Preview', 'glowwrite-ai' ); ?>
                        </button>
                    </div>
                </div>

                <div class="glowwrite-output-preview" id="glowwrite_preview_body"></div>

                <div class="glowwrite-insert-options" id="glowwrite_insert_options_wrap">
                    <span style="font-size: 12px; font-weight: 600; color: #334155;">
                        <?php esc_html_e( 'Insert into Post:', 'glowwrite-ai' ); ?>
                    </span>
                    <button type="button" class="glowwrite-btn-primary glowwrite-insert-btn" data-mode="replace">
                        ⚡ <?php esc_html_e( 'Replace Entire Post', 'glowwrite-ai' ); ?>
                    </button>
                    <button type="button" class="glowwrite-btn-secondary glowwrite-insert-btn" data-mode="cursor">
                        + <?php esc_html_e( 'Insert at Cursor', 'glowwrite-ai' ); ?>
                    </button>
                    <button type="button" class="glowwrite-btn-secondary glowwrite-insert-btn" data-mode="append">
                        ↓ <?php esc_html_e( 'Append to End', 'glowwrite-ai' ); ?>
                    </button>
                </div>
            </div>
        </div>
    </div>
    <?php
}

function glowwrite_ai_register_tinymce_plugin( $plugin_array ) {
    $plugin_array['glowwrite_ai'] = GLOWWRITE_AI_PLUGIN_URL . 'assets/classic-editor.js';
    return $plugin_array;
}

function glowwrite_ai_add_tinymce_button( $buttons ) {
    array_push( $buttons, 'glowwrite_ai_button' );
    return $buttons;
}

function glowwrite_ai_tinymce_setup() {
    if ( ! current_user_can( 'edit_posts' ) && ! current_user_can( 'edit_pages' ) ) {
        return;
    }
    
    if ( get_user_option( 'rich_editing' ) == 'true' ) {
        add_filter( 'mce_external_plugins', 'glowwrite_ai_register_tinymce_plugin' );
        add_filter( 'mce_buttons', 'glowwrite_ai_add_tinymce_button' );
    }
}
add_action( 'admin_init', 'glowwrite_ai_tinymce_setup' );
