<?php
/**
 * Settings Page & Admin Controller
 *
 * @package GlowWrite_AI
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class GlowWrite_Settings {
    /**
     * Initialize settings hooks.
     */
    public static function init() {
        add_action( 'admin_menu', [ __CLASS__, 'add_settings_page' ] );
        add_action( 'admin_init', [ __CLASS__, 'register_settings' ] );
        add_action( 'admin_enqueue_scripts', [ __CLASS__, 'enqueue_admin_assets' ] );
        add_action( 'admin_notices', [ __CLASS__, 'render_admin_notices' ] );
    }

    /**
     * Register admin menus.
     */
    public static function add_settings_page() {
        $icon_svg = 'data:image/svg+xml;base64,' . base64_encode(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="20" height="20">' .
            '<defs>' .
            '<linearGradient id="gwMenuGrad" x1="0%" y1="0%" x2="100%" y2="100%">' .
            '<stop offset="0%" stop-color="#818cf8"/>' .
            '<stop offset="50%" stop-color="#a855f7"/>' .
            '<stop offset="100%" stop-color="#ec4899"/>' .
            '</linearGradient>' .
            '</defs>' .
            '<path fill="url(#gwMenuGrad)" d="M12 2L14.4 8.6L21 11L14.4 13.4L12 20L9.6 13.4L3 11L9.6 8.6L12 2Z"/>' .
            '<path fill="#f43f5e" d="M19 16L20 18.5L22.5 19.5L20 20.5L19 23L18 20.5L15.5 19.5L18 18.5L19 16Z"/>' .
            '</svg>'
        );

        // Main GlowWrite AI Top-Level Menu
        add_menu_page(
            __( 'GlowWrite AI', 'glowwrite-ai' ),
            __( 'GlowWrite AI', 'glowwrite-ai' ),
            'edit_posts',
            'glowwrite-ai-settings',
            [ __CLASS__, 'render_settings_page' ],
            $icon_svg,
            26
        );

        // 1. Direct 1-Click Post Creator in Left Admin Menu
        add_submenu_page(
            'glowwrite-ai-settings',
            __( '✨ Create Post with AI', 'glowwrite-ai' ),
            '<span style="color: #6366f1; font-weight: 700;">✨ ' . esc_html__( 'Create with AI', 'glowwrite-ai' ) . '</span>',
            'edit_posts',
            'post-new.php?glowwrite_open=1'
        );

        // 2. Settings Submenu
        add_submenu_page(
            'glowwrite-ai-settings',
            __( 'Settings', 'glowwrite-ai' ),
            __( 'Settings', 'glowwrite-ai' ),
            'manage_options',
            'glowwrite-ai-settings',
            [ __CLASS__, 'render_settings_page' ]
        );

        // 3. Documentation Submenu
        add_submenu_page(
            'glowwrite-ai-settings',
            __( 'Documentation', 'glowwrite-ai' ),
            __( 'Documentation', 'glowwrite-ai' ),
            'manage_options',
            'glowwrite-ai-docs',
            [ __CLASS__, 'render_documentation_page' ]
        );

        // 4. Also add directly under WordPress "Posts" menu for effortless discovery!
        add_submenu_page(
            'edit.php',
            __( '✨ Create Post with AI', 'glowwrite-ai' ),
            '<span style="color: #6366f1; font-weight: 700;">✨ ' . esc_html__( 'Add New with AI', 'glowwrite-ai' ) . '</span>',
            'edit_posts',
            'post-new.php?glowwrite_open=1'
        );

        // 5. Also add directly under WordPress "Pages" menu!
        add_submenu_page(
            'edit.php?post_type=page',
            __( '✨ Create Page with AI', 'glowwrite-ai' ),
            '<span style="color: #6366f1; font-weight: 700;">✨ ' . esc_html__( 'Add New with AI', 'glowwrite-ai' ) . '</span>',
            'edit_pages',
            'post-new.php?post_type=page&glowwrite_open=1'
        );
    }

    /**
     * Register settings and sections.
     */
    public static function register_settings() {
        register_setting( 'glowwrite_ai_options_group', 'glowwrite_ai_settings', [ __CLASS__, 'sanitize_settings' ] );

        // Section 1: Provider & Core Settings
        add_settings_section(
            'glowwrite_ai_main_section',
            __( 'AI Provider & Model Settings', 'glowwrite-ai' ),
            [ __CLASS__, 'render_main_section_intro' ],
            'glowwrite-ai-settings'
        );

        add_settings_field(
            'provider',
            __( 'Active AI Provider', 'glowwrite-ai' ),
            [ __CLASS__, 'render_provider_field' ],
            'glowwrite-ai-settings',
            'glowwrite_ai_main_section'
        );

        add_settings_field(
            'gemini_api_key',
            __( 'Google Gemini API Key', 'glowwrite-ai' ),
            [ __CLASS__, 'render_gemini_key_field' ],
            'glowwrite-ai-settings',
            'glowwrite_ai_main_section'
        );

        add_settings_field(
            'openai_api_key',
            __( 'OpenAI API Key', 'glowwrite-ai' ),
            [ __CLASS__, 'render_openai_key_field' ],
            'glowwrite-ai-settings',
            'glowwrite_ai_main_section'
        );

        add_settings_field(
            'anthropic_api_key',
            __( 'Anthropic Claude API Key', 'glowwrite-ai' ),
            [ __CLASS__, 'render_anthropic_key_field' ],
            'glowwrite-ai-settings',
            'glowwrite_ai_main_section'
        );

        // Section 2: Generation Preferences
        add_settings_section(
            'glowwrite_ai_content_section',
            __( 'Content & Image Preferences', 'glowwrite-ai' ),
            '__return_empty_string',
            'glowwrite-ai-settings'
        );

        add_settings_field(
            'default_tone',
            __( 'Default Writing Tone', 'glowwrite-ai' ),
            [ __CLASS__, 'render_tone_field' ],
            'glowwrite-ai-settings',
            'glowwrite_ai_content_section'
        );

        add_settings_field(
            'enable_image_generation',
            __( 'Featured Image Generation', 'glowwrite-ai' ),
            [ __CLASS__, 'render_image_gen_field' ],
            'glowwrite-ai-settings',
            'glowwrite_ai_content_section'
        );

        add_settings_field(
            'image_generation_model',
            __( 'Image Model', 'glowwrite-ai' ),
            [ __CLASS__, 'render_image_model_field' ],
            'glowwrite-ai-settings',
            'glowwrite_ai_content_section'
        );

        add_settings_field(
            'enable_seo_heading',
            __( 'SEO Titles & Headings', 'glowwrite-ai' ),
            [ __CLASS__, 'render_seo_heading_field' ],
            'glowwrite-ai-settings',
            'glowwrite_ai_content_section'
        );

        add_settings_field(
            'enable_table_of_contents',
            __( 'Table of Contents', 'glowwrite-ai' ),
            [ __CLASS__, 'render_toc_field' ],
            'glowwrite-ai-settings',
            'glowwrite_ai_content_section'
        );

        add_settings_field(
            'remove_data_on_uninstall',
            __( 'Data Cleanup', 'glowwrite-ai' ),
            [ __CLASS__, 'render_remove_data_field' ],
            'glowwrite-ai-settings',
            'glowwrite_ai_content_section'
        );
    }

    /**
     * Section intro.
     */
    public static function render_main_section_intro() {
        echo '<p style="color: #64748b; font-size: 14px; margin-top: -6px;">' .
            esc_html__( 'GlowWrite AI works immediately out-of-the-box with Free Instant Mode (no API key required). You can also store your OpenAI, Google Gemini, and Anthropic keys simultaneously to switch between models in the post editor at any time.', 'glowwrite-ai' ) .
            '</p>';
    }

    /**
     * Sanitize settings and encrypt API keys with AES-256.
     *
     * @param array $input Raw user input.
     * @return array
     */
    public static function sanitize_settings( $input ) {
        $sanitized = get_option( 'glowwrite_ai_settings', [] );

        // Active Provider
        if ( isset( $input['provider'] ) ) {
            $allowed_providers = [ 'pollinations', 'gemini', 'openai', 'anthropic' ];
            $provider = sanitize_text_field( $input['provider'] );
            $sanitized['provider'] = in_array( $provider, $allowed_providers, true ) ? $provider : 'pollinations';
        }

        // Helper to securely encrypt key if changed
        $process_key = function( $field_name, $provider_name ) use ( $input, &$sanitized ) {
            if ( isset( $input[ $field_name ] ) ) {
                $raw = trim( sanitize_text_field( $input[ $field_name ] ) );
                if ( $raw === '' ) {
                    $sanitized[ $field_name ] = '';
                } else {
                    $current_decrypted = self::get_api_key( $provider_name );
                    if ( $raw !== $current_decrypted ) {
                        $sanitized[ $field_name ] = self::encrypt( $raw );
                    }
                }
            }
        };

        // Multi-provider key handling
        $process_key( 'openai_api_key', 'openai' );
        $process_key( 'anthropic_api_key', 'anthropic' );
        $process_key( 'gemini_api_key', 'gemini' );

        // Model names
        if ( isset( $input['openai_model'] ) ) {
            $sanitized['openai_model'] = sanitize_text_field( $input['openai_model'] );
        }
        if ( isset( $input['gemini_model'] ) ) {
            $sanitized['gemini_model'] = sanitize_text_field( $input['gemini_model'] );
        }
        if ( isset( $input['anthropic_model'] ) ) {
            $sanitized['anthropic_model'] = sanitize_text_field( $input['anthropic_model'] );
        }

        // Default Tone
        if ( isset( $input['default_tone'] ) ) {
            $sanitized['default_tone'] = sanitize_text_field( $input['default_tone'] );
        }

        // Flags
        $sanitized['enable_image_generation']  = isset( $input['enable_image_generation'] ) ? '1' : '0';
        $sanitized['enable_seo_heading']        = isset( $input['enable_seo_heading'] ) ? '1' : '0';
        $sanitized['enable_table_of_contents']  = isset( $input['enable_table_of_contents'] ) ? '1' : '0';
        $sanitized['remove_data_on_uninstall']  = isset( $input['remove_data_on_uninstall'] ) ? '1' : '0';

        if ( isset( $input['image_generation_model'] ) ) {
            $sanitized['image_generation_model'] = sanitize_text_field( $input['image_generation_model'] );
        }

        return $sanitized;
    }

    /**
     * Provider selector field.
     */
    public static function render_provider_field() {
        $options  = get_option( 'glowwrite_ai_settings', [] );
        $provider = isset( $options['provider'] ) ? $options['provider'] : 'pollinations';

        $gemini_ready    = ! empty( self::get_api_key( 'gemini' ) );
        $openai_ready    = ! empty( self::get_api_key( 'openai' ) );
        $anthropic_ready = ! empty( self::get_api_key( 'anthropic' ) );
        ?>
        <select name="glowwrite_ai_settings[provider]" id="glowwrite_provider_select" style="max-width: 380px; width: 100%;">
            <option value="pollinations" <?php selected( $provider, 'pollinations' ); ?>>
                <?php esc_html_e( '✨ Free Instant AI (No API Key Required)', 'glowwrite-ai' ); ?>
            </option>
            <option value="gemini" <?php selected( $provider, 'gemini' ); ?>>
                <?php esc_html_e( 'Google Gemini (Free/Paid BYOK)', 'glowwrite-ai' ); ?> <?php echo $gemini_ready ? esc_html__( '✓ Configured', 'glowwrite-ai' ) : ''; ?>
            </option>
            <option value="openai" <?php selected( $provider, 'openai' ); ?>>
                <?php esc_html_e( 'OpenAI (GPT-4o / ChatGPT)', 'glowwrite-ai' ); ?> <?php echo $openai_ready ? esc_html__( '✓ Configured', 'glowwrite-ai' ) : ''; ?>
            </option>
            <option value="anthropic" <?php selected( $provider, 'anthropic' ); ?>>
                <?php esc_html_e( 'Anthropic (Claude 3.5 Sonnet / Haiku)', 'glowwrite-ai' ); ?> <?php echo $anthropic_ready ? esc_html__( '✓ Configured', 'glowwrite-ai' ) : ''; ?>
            </option>
        </select>
        <p class="description" style="margin-top: 6px;">
            <?php esc_html_e( 'This sets your default model. You can still switch between models directly inside the post editor with 1 click.', 'glowwrite-ai' ); ?>
        </p>
        <?php
    }

    /**
     * Render Google Gemini Key Field.
     */
    public static function render_gemini_key_field() {
        $key = self::get_api_key( 'gemini' );
        $has_key = ! empty( $key );
        ?>
        <div style="display: flex; align-items: center; gap: 8px; max-width: 580px; flex-wrap: wrap;">
            <input type="password" id="glowwrite_gemini_key" name="glowwrite_ai_settings[gemini_api_key]" value="<?php echo esc_attr( $key ); ?>" class="regular-text" autocomplete="new-password" placeholder="AIzaSy..." />
            <button type="button" class="button glowwrite-toggle-pw" data-target="glowwrite_gemini_key"><?php esc_html_e( 'Show', 'glowwrite-ai' ); ?></button>
            <button type="button" class="button glowwrite-test-conn" data-provider="gemini" data-input="glowwrite_gemini_key">
                ⚡ <?php esc_html_e( 'Test Connection', 'glowwrite-ai' ); ?>
            </button>
            <span class="glowwrite-status-badge <?php echo $has_key ? 'active' : ''; ?>">
                <?php echo $has_key ? esc_html__( '✓ Connected', 'glowwrite-ai' ) : esc_html__( 'Not Configured', 'glowwrite-ai' ); ?>
            </span>
        </div>
        <p class="description" style="margin-top: 4px;">
            <?php esc_html_e( 'Get a free, generous Google Gemini API key at', 'glowwrite-ai' ); ?>
            <a href="https://aistudio.google.com/app/apikey" target="_blank" rel="noopener noreferrer">aistudio.google.com ↗</a>
        </p>
        <div id="glowwrite_gemini_test_result" class="glowwrite-test-result"></div>
        <?php
    }

    /**
     * Render OpenAI Key Field.
     */
    public static function render_openai_key_field() {
        $key = self::get_api_key( 'openai' );
        $has_key = ! empty( $key );
        ?>
        <div style="display: flex; align-items: center; gap: 8px; max-width: 580px; flex-wrap: wrap;">
            <input type="password" id="glowwrite_openai_key" name="glowwrite_ai_settings[openai_api_key]" value="<?php echo esc_attr( $key ); ?>" class="regular-text" autocomplete="new-password" placeholder="sk-..." />
            <button type="button" class="button glowwrite-toggle-pw" data-target="glowwrite_openai_key"><?php esc_html_e( 'Show', 'glowwrite-ai' ); ?></button>
            <button type="button" class="button glowwrite-test-conn" data-provider="openai" data-input="glowwrite_openai_key">
                ⚡ <?php esc_html_e( 'Test Connection', 'glowwrite-ai' ); ?>
            </button>
            <span class="glowwrite-status-badge <?php echo $has_key ? 'active' : ''; ?>">
                <?php echo $has_key ? esc_html__( '✓ Connected', 'glowwrite-ai' ) : esc_html__( 'Not Configured', 'glowwrite-ai' ); ?>
            </span>
        </div>
        <p class="description" style="margin-top: 4px;">
            <?php esc_html_e( 'Get your OpenAI API key from', 'glowwrite-ai' ); ?>
            <a href="https://platform.openai.com/api-keys" target="_blank" rel="noopener noreferrer">platform.openai.com ↗</a>
        </p>
        <div id="glowwrite_openai_test_result" class="glowwrite-test-result"></div>
        <?php
    }

    /**
     * Render Anthropic Key Field.
     */
    public static function render_anthropic_key_field() {
        $key = self::get_api_key( 'anthropic' );
        $has_key = ! empty( $key );
        ?>
        <div style="display: flex; align-items: center; gap: 8px; max-width: 580px; flex-wrap: wrap;">
            <input type="password" id="glowwrite_anthropic_key" name="glowwrite_ai_settings[anthropic_api_key]" value="<?php echo esc_attr( $key ); ?>" class="regular-text" autocomplete="new-password" placeholder="sk-ant-..." />
            <button type="button" class="button glowwrite-toggle-pw" data-target="glowwrite_anthropic_key"><?php esc_html_e( 'Show', 'glowwrite-ai' ); ?></button>
            <button type="button" class="button glowwrite-test-conn" data-provider="anthropic" data-input="glowwrite_anthropic_key">
                ⚡ <?php esc_html_e( 'Test Connection', 'glowwrite-ai' ); ?>
            </button>
            <span class="glowwrite-status-badge <?php echo $has_key ? 'active' : ''; ?>">
                <?php echo $has_key ? esc_html__( '✓ Connected', 'glowwrite-ai' ) : esc_html__( 'Not Configured', 'glowwrite-ai' ); ?>
            </span>
        </div>
        <p class="description" style="margin-top: 4px;">
            <?php esc_html_e( 'Get your Anthropic Claude API key from', 'glowwrite-ai' ); ?>
            <a href="https://console.anthropic.com/" target="_blank" rel="noopener noreferrer">console.anthropic.com ↗</a>
        </p>
        <div id="glowwrite_anthropic_test_result" class="glowwrite-test-result"></div>
        <?php
    }

    /**
     * Render Default Tone Field.
     */
    public static function render_tone_field() {
        $options = get_option( 'glowwrite_ai_settings', [] );
        $tone = isset( $options['default_tone'] ) ? $options['default_tone'] : 'professional';
        ?>
        <select name="glowwrite_ai_settings[default_tone]" style="max-width: 280px;">
            <option value="professional" <?php selected( $tone, 'professional' ); ?>><?php esc_html_e( 'Professional & Authoritative', 'glowwrite-ai' ); ?></option>
            <option value="casual" <?php selected( $tone, 'casual' ); ?>><?php esc_html_e( 'Casual & Conversational', 'glowwrite-ai' ); ?></option>
            <option value="informative" <?php selected( $tone, 'informative' ); ?>><?php esc_html_e( 'Informative & Educational', 'glowwrite-ai' ); ?></option>
            <option value="persuasive" <?php selected( $tone, 'persuasive' ); ?>><?php esc_html_e( 'Persuasive & Engaging', 'glowwrite-ai' ); ?></option>
            <option value="humorous" <?php selected( $tone, 'humorous' ); ?>><?php esc_html_e( 'Humorous & Lighthearted', 'glowwrite-ai' ); ?></option>
        </select>
        <?php
    }

    /**
     * Render Image Generation Field.
     */
    public static function render_image_gen_field() {
        $options = get_option( 'glowwrite_ai_settings', [] );
        $enabled = isset( $options['enable_image_generation'] ) ? $options['enable_image_generation'] === '1' : true;
        ?>
        <label>
            <input type="checkbox" id="glowwrite_enable_image_generation" name="glowwrite_ai_settings[enable_image_generation]" value="1" <?php checked( $enabled, true ); ?> />
            <?php esc_html_e( 'Automatically generate and set a featured image when drafting new posts.', 'glowwrite-ai' ); ?>
        </label>
        <?php
    }

    /**
     * Render Image Model Field.
     */
    public static function render_image_model_field() {
        $options = get_option( 'glowwrite_ai_settings', [] );
        $model = isset( $options['image_generation_model'] ) ? $options['image_generation_model'] : 'flux';
        $enabled = isset( $options['enable_image_generation'] ) ? $options['enable_image_generation'] === '1' : true;
        ?>
        <select id="glowwrite_image_generation_model" name="glowwrite_ai_settings[image_generation_model]" <?php disabled( $enabled, false ); ?> style="max-width: 380px;">
            <optgroup label="<?php esc_attr_e( 'Free Community Models (No API Key Required)', 'glowwrite-ai' ); ?>">
                <option value="flux" <?php selected( $model, 'flux' ); ?>><?php esc_html_e( 'Flux (Default - Fast & Photorealistic)', 'glowwrite-ai' ); ?></option>
                <option value="flux-realism" <?php selected( $model, 'flux-realism' ); ?>><?php esc_html_e( 'Flux Realism (High Detail Photography)', 'glowwrite-ai' ); ?></option>
                <option value="flux-3d" <?php selected( $model, 'flux-3d' ); ?>><?php esc_html_e( 'Flux 3D (3D Digital Illustration)', 'glowwrite-ai' ); ?></option>
                <option value="turbo" <?php selected( $model, 'turbo' ); ?>><?php esc_html_e( 'Turbo (Ultra Fast)', 'glowwrite-ai' ); ?></option>
            </optgroup>
            <optgroup label="<?php esc_attr_e( 'Premium AI (Requires OpenAI API Key)', 'glowwrite-ai' ); ?>">
                <option value="dall-e-3" <?php selected( $model, 'dall-e-3' ); ?>><?php esc_html_e( 'DALL-E 3 (OpenAI - Ultra High Quality)', 'glowwrite-ai' ); ?></option>
                <option value="dall-e-2" <?php selected( $model, 'dall-e-2' ); ?>><?php esc_html_e( 'DALL-E 2 (OpenAI - Fast & Standard)', 'glowwrite-ai' ); ?></option>
            </optgroup>
        </select>
        <p class="description">
            <?php esc_html_e( 'Free community models are powered by Pollinations with zero configuration. DALL-E 3 requires a valid OpenAI API key.', 'glowwrite-ai' ); ?>
        </p>
        <?php
    }

    /**
     * Render SEO Headings Field.
     */
    public static function render_seo_heading_field() {
        $options = get_option( 'glowwrite_ai_settings', [] );
        $enabled = isset( $options['enable_seo_heading'] ) ? $options['enable_seo_heading'] === '1' : true;
        ?>
        <label>
            <input type="checkbox" name="glowwrite_ai_settings[enable_seo_heading]" value="1" <?php checked( $enabled, true ); ?> />
            <?php esc_html_e( 'Enable Automated SEO Titles & H2/H3 Headings generator in the post editor.', 'glowwrite-ai' ); ?>
        </label>
        <?php
    }

    /**
     * Render TOC Field.
     */
    public static function render_toc_field() {
        $options = get_option( 'glowwrite_ai_settings', [] );
        $enabled = isset( $options['enable_table_of_contents'] ) ? $options['enable_table_of_contents'] === '1' : true;
        ?>
        <label>
            <input type="checkbox" name="glowwrite_ai_settings[enable_table_of_contents]" value="1" <?php checked( $enabled, true ); ?> />
            <?php esc_html_e( 'Enable 1-Click Table of Contents generator in the post editor.', 'glowwrite-ai' ); ?>
        </label>
        <?php
    }

    /**
     * Render Remove Data Field.
     */
    public static function render_remove_data_field() {
        $options = get_option( 'glowwrite_ai_settings', [] );
        $remove = isset( $options['remove_data_on_uninstall'] ) && $options['remove_data_on_uninstall'] === '1';
        ?>
        <label>
            <input type="checkbox" name="glowwrite_ai_settings[remove_data_on_uninstall]" value="1" <?php checked( $remove, true ); ?> />
            <?php esc_html_e( 'Permanently delete all encrypted API keys and settings upon uninstalling.', 'glowwrite-ai' ); ?>
        </label>
        <?php
    }

    /**
     * Render Settings Page.
     */
    public static function render_settings_page() {
        ?>
        <div class="wrap glowwrite-settings-wrapper">
            <h1 style="display: flex; align-items: center; gap: 8px; margin-bottom: 16px;">
                <span class="dashicons dashicons-superhero" style="color: #6366f1; font-size: 32px; width: 32px; height: 32px;"></span>
                <?php esc_html_e( 'GlowWrite AI Settings', 'glowwrite-ai' ); ?>
                <span style="font-size: 12px; background: #e0e7ff; color: #4338ca; padding: 2px 8px; border-radius: 12px; font-weight: 600;">v<?php echo esc_html( GLOWWRITE_AI_VERSION ); ?></span>
            </h1>

            <form method="post" action="options.php">
                <?php
                settings_fields( 'glowwrite_ai_options_group' );
                do_settings_sections( 'glowwrite-ai-settings' );
                submit_button( __( 'Save All Changes', 'glowwrite-ai' ) );
                ?>
            </form>
        </div>
        <?php
    }

    /**
     * Render Documentation Page.
     */
    public static function render_documentation_page() {
        ?>
        <div class="wrap glowwrite-doc-wrapper">
            <div class="glowwrite-doc-header">
                <h1>
                    <span class="dashicons dashicons-edit" style="font-size:32px; width:32px; height:32px; color:#ffd700;"></span>
                    <?php esc_html_e( 'GlowWrite AI Documentation', 'glowwrite-ai' ); ?>
                </h1>
                <p><?php esc_html_e( 'Everything you need to know about Free Instant Mode, Multi-Provider Switching, SEO Outlines, and Table of Contents.', 'glowwrite-ai' ); ?></p>
            </div>
            
            <div class="glowwrite-doc-body">
                <h2><?php esc_html_e( 'Zero-Config Free Instant Mode', 'glowwrite-ai' ); ?></h2>
                <p><?php esc_html_e( 'GlowWrite AI requires ZERO API key to get started! Free Instant Mode is powered out-of-the-box by Pollinations AI for both text drafting and high-resolution featured image generation. Start writing immediately from any post editor without paying or signing up anywhere.', 'glowwrite-ai' ); ?></p>

                <hr style="margin: 30px 0; border: 0; border-top: 1px solid #e2e8f0;" />

                <h2><?php esc_html_e( 'Multi-Provider BYOK (Bring Your Own Key)', 'glowwrite-ai' ); ?></h2>
                <p><?php esc_html_e( 'Save your Google Gemini, OpenAI, and Anthropic Claude keys simultaneously in Settings. Inside the Gutenberg or Classic editor, switch between models dynamically at any time.', 'glowwrite-ai' ); ?></p>

                <div class="glowwrite-grid">
                    <div class="glowwrite-box">
                        <h3><span class="dashicons dashicons-admin-site-alt3"></span> Google Gemini</h3>
                        <p><?php esc_html_e( 'Free tier available via Google AI Studio. Excellent speed, creative depth, and up-to-date reasoning.', 'glowwrite-ai' ); ?></p>
                        <a href="https://aistudio.google.com/app/apikey" target="_blank" rel="noopener noreferrer">Get Free Gemini Key ↗</a>
                    </div>
                    <div class="glowwrite-box">
                        <h3><span class="dashicons dashicons-lightbulb"></span> OpenAI (GPT-4o)</h3>
                        <p><?php esc_html_e( 'Industry-standard AI for structured writing, concise phrasing, and DALL-E 3 photorealistic image generation.', 'glowwrite-ai' ); ?></p>
                        <a href="https://platform.openai.com/api-keys" target="_blank" rel="noopener noreferrer">Get OpenAI Key ↗</a>
                    </div>
                    <div class="glowwrite-box">
                        <h3><span class="dashicons dashicons-testimonial"></span> Anthropic Claude</h3>
                        <p><?php esc_html_e( 'Renowned for natural tone, articulate prose, thoughtful nuances, and comprehensive research summaries.', 'glowwrite-ai' ); ?></p>
                        <a href="https://console.anthropic.com/" target="_blank" rel="noopener noreferrer">Get Claude Key ↗</a>
                    </div>
                </div>

                <hr style="margin: 30px 0; border: 0; border-top: 1px solid #e2e8f0;" />

                <h2><?php esc_html_e( 'v1.1.0 New Features', 'glowwrite-ai' ); ?></h2>
                <ul style="list-style: disc; padding-left: 20px; line-height: 1.8;">
                    <li><strong><?php esc_html_e( 'SEO Titles & H2/H3 Outline Optimizer:', 'glowwrite-ai' ); ?></strong> <?php esc_html_e( 'Generate 3 click-worthy H1 title options and complete structured subheadings with 1 click.', 'glowwrite-ai' ); ?></li>
                    <li><strong><?php esc_html_e( '1-Click Table of Contents:', 'glowwrite-ai' ); ?></strong> <?php esc_html_e( 'Scans all existing H2/H3 headings and inserts an anchor-linked semantic TOC block.', 'glowwrite-ai' ); ?></li>
                    <li><strong><?php esc_html_e( 'SEO Meta Description Generator:', 'glowwrite-ai' ); ?></strong> <?php esc_html_e( 'Generates a 150-160 character snippet with 1-click copy and auto-sync to Yoast and Rank Math.', 'glowwrite-ai' ); ?></li>
                    <li><strong><?php esc_html_e( 'In-Editor Model Switcher:', 'glowwrite-ai' ); ?></strong> <?php esc_html_e( 'Switch between Free Instant AI, Gemini, OpenAI, and Claude directly from the sidebar without leaving your draft.', 'glowwrite-ai' ); ?></li>
                </ul>
            </div>
        </div>
        <?php
    }

    /**
     * Render Admin Notices: 3-Step Onboarding Wizard & Smart Review Prompt.
     */
    public static function render_admin_notices() {
        if ( ! current_user_can( 'edit_posts' ) ) {
            return;
        }

        $screen = get_current_screen();
        $screen_id = $screen ? $screen->id : '';

        // 1. Three-Step Guided Onboarding Card
        $onboarding_dismissed = get_option( 'glowwrite_ai_dismissed_onboarding', '0' );
        if ( $onboarding_dismissed !== '1' && ( $screen_id === 'dashboard' || strpos( $screen_id, 'glowwrite' ) !== false || $screen_id === 'edit-post' ) ) {
            self::render_onboarding_notice_card();
        }

        // 2. Smart Review Loop (only after >= 3 successful generations, never on initial activation)
        $generation_count = (int) get_option( 'glowwrite_ai_generation_count', 0 );
        $review_dismissed = get_option( 'glowwrite_ai_dismissed_review', '0' );

        if ( $generation_count >= 3 && $review_dismissed !== '1' ) {
            self::render_review_notice_card( $generation_count );
        }
    }

    /**
     * Render 3-Step Guided Onboarding Card.
     */
    private static function render_onboarding_notice_card() {
        $settings_url = admin_url( 'admin.php?page=glowwrite-ai-settings' );
        $new_post_url = admin_url( 'post-new.php' );
        ?>
        <div class="notice notice-info is-dismissible glowwrite-admin-card" id="glowwrite_onboarding_card" style="border-left-color: #6366f1; padding: 18px 20px; margin: 16px 0; background: #fff; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.06);">
            <div style="display: flex; align-items: flex-start; justify-content: space-between; gap: 14px; flex-wrap: wrap;">
                <div>
                    <h3 style="margin: 0 0 6px 0; font-size: 16px; font-weight: 700; color: #1e293b; display: flex; align-items: center; gap: 8px;">
                        <span>✨</span> <?php esc_html_e( 'Welcome to GlowWrite AI – Quick 3-Step Setup', 'glowwrite-ai' ); ?>
                    </h3>
                    <p style="margin: 0 0 14px 0; font-size: 13.5px; color: #475569; max-width: 800px; line-height: 1.5;">
                        <?php esc_html_e( 'GlowWrite AI is activated and ready! You can draft content immediately with zero configuration, or connect your favorite AI keys.', 'glowwrite-ai' ); ?>
                    </p>
                </div>
                <button type="button" class="button button-small glowwrite-dismiss-btn" data-notice="onboarding" style="cursor: pointer;">
                    ✕ <?php esc_html_e( 'Dismiss Setup', 'glowwrite-ai' ); ?>
                </button>
            </div>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 14px; margin-top: 10px;">
                <!-- Step 1 -->
                <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 14px;">
                    <div style="font-size: 11px; font-weight: 700; text-transform: uppercase; color: #6366f1; margin-bottom: 4px;">Step 1</div>
                    <strong style="font-size: 14px; color: #1e293b; display: block; margin-bottom: 4px;">
                        <?php esc_html_e( 'Choose Your Mode', 'glowwrite-ai' ); ?>
                    </strong>
                    <p style="font-size: 12.5px; color: #64748b; margin: 0 0 10px 0;">
                        <?php esc_html_e( 'Start immediately with Free Instant Mode (no API key required), or connect pro models.', 'glowwrite-ai' ); ?>
                    </p>
                    <span style="font-size: 11.5px; background: #ecfdf5; color: #059669; font-weight: 700; padding: 2px 8px; border-radius: 12px;">
                        ✓ <?php esc_html_e( 'Free Mode Ready Out-of-the-Box', 'glowwrite-ai' ); ?>
                    </span>
                </div>

                <!-- Step 2 -->
                <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 14px;">
                    <div style="font-size: 11px; font-weight: 700; text-transform: uppercase; color: #6366f1; margin-bottom: 4px;">Step 2</div>
                    <strong style="font-size: 14px; color: #1e293b; display: block; margin-bottom: 4px;">
                        <?php esc_html_e( 'Connect Pro Keys (Optional)', 'glowwrite-ai' ); ?>
                    </strong>
                    <p style="font-size: 12.5px; color: #64748b; margin: 0 0 10px 0;">
                        <?php esc_html_e( 'Want GPT-4o, Claude, or Gemini? Add your keys with instant AES-256 encryption.', 'glowwrite-ai' ); ?>
                    </p>
                    <a href="<?php echo esc_url( $settings_url ); ?>" class="button button-small" style="font-weight: 600;">
                        <?php esc_html_e( 'Configure Keys in Settings ↗', 'glowwrite-ai' ); ?>
                    </a>
                </div>

                <!-- Step 3 -->
                <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 14px;">
                    <div style="font-size: 11px; font-weight: 700; text-transform: uppercase; color: #6366f1; margin-bottom: 4px;">Step 3</div>
                    <strong style="font-size: 14px; color: #1e293b; display: block; margin-bottom: 4px;">
                        <?php esc_html_e( 'Create Your First Draft', 'glowwrite-ai' ); ?>
                    </strong>
                    <p style="font-size: 12.5px; color: #64748b; margin: 0 0 10px 0;">
                        <?php esc_html_e( 'Open a new post and click the GlowWrite AI button in the top bar to test it out.', 'glowwrite-ai' ); ?>
                    </p>
                    <a href="<?php echo esc_url( $new_post_url ); ?>" class="button button-primary button-small" style="background: #6366f1; border-color: #6366f1; font-weight: 600;">
                        ✨ <?php esc_html_e( 'Open New Post & Try It →', 'glowwrite-ai' ); ?>
                    </a>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Render Polite Smart Review Notice Card.
     *
     * @param int $count Number of generations.
     */
    private static function render_review_notice_card( $count ) {
        $review_url = 'https://wordpress.org/support/plugin/glowwrite-ai/reviews/#new-post';
        ?>
        <div class="notice notice-success is-dismissible glowwrite-admin-card" id="glowwrite_review_card" style="border-left-color: #10b981; padding: 16px 20px; margin: 16px 0; background: #fff; border-radius: 8px;">
            <div style="display: flex; align-items: center; justify-content: space-between; gap: 14px; flex-wrap: wrap;">
                <div>
                    <h4 style="margin: 0 0 4px 0; font-size: 15px; font-weight: 700; color: #1e293b;">
                        🎉 <?php esc_html_e( 'Loving GlowWrite AI? You\'ve generated multiple articles & outlines!', 'glowwrite-ai' ); ?>
                    </h4>
                    <p style="margin: 0; font-size: 13px; color: #475569; max-width: 820px; line-height: 1.5;">
                        <?php
                        printf(
                            /* translators: %d: number of generations */
                            esc_html__( 'You have completed %d successful AI generations with GlowWrite AI. If it has saved you valuable time, would you mind taking 30 seconds to leave a 5-star review on WordPress.org? Your feedback keeps Free Instant Mode active for everyone!', 'glowwrite-ai' ),
                            (int) $count
                        );
                        ?>
                    </p>
                </div>
                <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                    <a href="<?php echo esc_url( $review_url ); ?>" target="_blank" rel="noopener noreferrer" class="button button-primary glowwrite-review-cta" style="background: #10b981; border-color: #10b981; font-weight: 600;">
                        ★ <?php esc_html_e( 'Leave a 5-Star Review', 'glowwrite-ai' ); ?>
                    </a>
                    <button type="button" class="button glowwrite-dismiss-btn" data-notice="review">
                        <?php esc_html_e( 'Already Reviewed / Dismiss', 'glowwrite-ai' ); ?>
                    </button>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Enqueue Admin Styles & JS for settings and notices.
     *
     * @param string $hook Screen hook.
     */
    public static function enqueue_admin_assets( $hook ) {
        // Enqueue common settings / notice styling
        $css = "
        .glowwrite-status-badge { display: inline-flex; align-items: center; padding: 2px 8px; border-radius: 12px; font-size: 11.5px; font-weight: 600; background: #f1f5f9; color: #64748b; }
        .glowwrite-status-badge.active { background: #ecfdf5; color: #059669; }
        .glowwrite-test-result { margin-top: 6px; font-size: 12.5px; font-weight: 500; display: none; }
        .glowwrite-test-result.success { color: #059669; }
        .glowwrite-test-result.error { color: #dc2626; }
        ";
        wp_register_style( 'glowwrite-admin-ui-css', false, [], GLOWWRITE_AI_VERSION );
        wp_enqueue_style( 'glowwrite-admin-ui-css' );
        wp_add_inline_style( 'glowwrite-admin-ui-css', $css );

        // Admin JS for test connection & dismissible cards
        $js = "
        jQuery(document).ready(function($) {
            // Password toggle
            $('.glowwrite-toggle-pw').on('click', function(e) {
                e.preventDefault();
                var targetId = $(this).data('target');
                var input = document.getElementById(targetId);
                if (input) {
                    if (input.type === 'password') {
                        input.type = 'text';
                        $(this).text('" . esc_js( __( 'Hide', 'glowwrite-ai' ) ) . "');
                    } else {
                        input.type = 'password';
                        $(this).text('" . esc_js( __( 'Show', 'glowwrite-ai' ) ) . "');
                    }
                }
            });

            // Live Test Connection
            $('.glowwrite-test-conn').on('click', function(e) {
                e.preventDefault();
                var btn = $(this);
                var provider = btn.data('provider');
                var inputId = btn.data('input');
                var keyVal = $('#' + inputId).val();
                var resultBox = $('#glowwrite_' + provider + '_test_result');

                btn.prop('disabled', true).text('" . esc_js( __( 'Testing...', 'glowwrite-ai' ) ) . "');
                resultBox.removeClass('success error').hide();

                $.ajax({
                    url: '" . esc_url_raw( rest_url( 'glowwrite-ai/v1/test-connection' ) ) . "',
                    method: 'POST',
                    beforeSend: function(xhr) {
                        xhr.setRequestHeader('X-WP-Nonce', '" . wp_create_nonce( 'wp_rest' ) . "');
                    },
                    data: {
                        provider: provider,
                        api_key: keyVal,
                        save: 1
                    },
                    success: function(res) {
                        btn.prop('disabled', false).text('⚡ " . esc_js( __( 'Test Connection', 'glowwrite-ai' ) ) . "');
                        if (res.success) {
                            resultBox.addClass('success').text('✓ ' + res.message).show();
                            btn.siblings('.glowwrite-status-badge').addClass('active').text('" . esc_js( __( '✓ Connected', 'glowwrite-ai' ) ) . "');
                        } else {
                            resultBox.addClass('error').text('✕ ' + (res.message || 'Verification failed.')).show();
                        }
                    },
                    error: function(xhr) {
                        btn.prop('disabled', false).text('⚡ " . esc_js( __( 'Test Connection', 'glowwrite-ai' ) ) . "');
                        var msg = xhr.responseJSON ? xhr.responseJSON.message : '" . esc_js( __( 'Server verification error.', 'glowwrite-ai' ) ) . "';
                        resultBox.addClass('error').text('✕ ' + msg).show();
                    }
                });
            });

            // Dismiss notices handler
            $('.glowwrite-dismiss-btn, .glowwrite-review-cta').on('click', function() {
                var noticeType = $(this).data('notice') || 'review';
                var card = $(this).closest('.glowwrite-admin-card');
                card.fadeOut(200);

                $.ajax({
                    url: '" . esc_url_raw( rest_url( 'glowwrite-ai/v1/dismiss-notice' ) ) . "',
                    method: 'POST',
                    beforeSend: function(xhr) {
                        xhr.setRequestHeader('X-WP-Nonce', '" . wp_create_nonce( 'wp_rest' ) . "');
                    },
                    data: { notice: noticeType }
                });
            });
        });";
        wp_add_inline_script( 'jquery', $js );

        // Docs page style
        if ( 'glowwrite-ai_page_glowwrite-ai-docs' === $hook ) {
            $doc_css = "
            .glowwrite-doc-wrapper { width: 100%; margin-top: 20px; font-family: -apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Oxygen-Sans,Ubuntu,Cantarell,'Helvetica Neue',sans-serif; }
            .glowwrite-doc-header { background: linear-gradient(135deg, #1e1e2f 0%, #301b3f 100%); color: #fff; padding: 30px; border-radius: 8px 8px 0 0; text-align: center; }
            .glowwrite-doc-header h1 { color: #fff; margin: 0; font-size: 28px; display: flex; align-items: center; justify-content: center; gap: 10px; }
            .glowwrite-doc-header p { font-size: 16px; opacity: 0.9; margin-top: 10px; }
            .glowwrite-doc-body { background: #fff; padding: 30px; border: 1px solid #ccd0d4; border-top: none; box-shadow: 0 1px 1px rgba(0,0,0,.04); border-radius: 0 0 8px 8px; }
            .glowwrite-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px; margin-top: 20px; }
            .glowwrite-box { border: 1px solid #e2e4e7; padding: 20px; border-radius: 6px; background: #fafafa; }
            .glowwrite-box h3 { margin-top: 0; font-size: 18px; color: #1e1e2f; display: flex; align-items: center; gap: 8px; }
            .glowwrite-box a { font-weight: 600; color: #6366f1; text-decoration: none; display: inline-block; margin-top: 6px; }
            ";
            wp_register_style( 'glowwrite-docs-style', false, [], GLOWWRITE_AI_VERSION );
            wp_enqueue_style( 'glowwrite-docs-style' );
            wp_add_inline_style( 'glowwrite-docs-style', $doc_css );
        }
    }

    /**
     * Encrypt string using AES-256-CBC.
     *
     * @param string $plaintext String to encrypt.
     * @return string
     */
    public static function encrypt( $plaintext ) {
        if ( empty( $plaintext ) ) {
            return '';
        }
        $key        = substr( hash( 'sha256', wp_salt() . 'glowwrite_ai_key' ), 0, 32 );
        $iv_length  = openssl_cipher_iv_length( 'AES-256-CBC' );
        $iv         = openssl_random_pseudo_bytes( $iv_length );
        $ciphertext = openssl_encrypt( $plaintext, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv );
        
        if ( $ciphertext === false ) {
            return '';
        }
        
        return base64_encode( $iv . $ciphertext );
    }

    /**
     * Decrypt AES-256-CBC string.
     *
     * @param string $encoded Encrypted string.
     * @return string
     */
    public static function decrypt( $encoded ) {
        if ( empty( $encoded ) ) {
            return '';
        }
        $data      = base64_decode( $encoded );
        $key       = substr( hash( 'sha256', wp_salt() . 'glowwrite_ai_key' ), 0, 32 );
        $iv_length = openssl_cipher_iv_length( 'AES-256-CBC' );
        
        if ( strlen( $data ) <= $iv_length ) {
            return '';
        }
        
        $iv         = substr( $data, 0, $iv_length );
        $ciphertext = substr( $data, $iv_length );
        $plaintext  = openssl_decrypt( $ciphertext, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv );
        
        return $plaintext !== false ? $plaintext : '';
    }

    /**
     * Get API key for a provider with backward compatibility fallback.
     *
     * @param string|null $provider Provider name.
     * @return string
     */
    public static function get_api_key( $provider = null ) {
        if ( empty( $provider ) ) {
            $provider = self::get_provider();
        }

        if ( $provider === 'pollinations' ) {
            return ''; // Zero key required
        }

        $options = get_option( 'glowwrite_ai_settings', [] );

        // 1. Check multi-provider key storage
        $field_name = $provider . '_api_key';
        if ( ! empty( $options[ $field_name ] ) ) {
            return self::decrypt( $options[ $field_name ] );
        }

        // 2. Backward compatibility fallback: if legacy api_key was stored for this provider
        $legacy_provider = isset( $options['provider'] ) ? $options['provider'] : 'openai';
        if ( $legacy_provider === $provider && ! empty( $options['api_key'] ) ) {
            return self::decrypt( $options['api_key'] );
        }

        return '';
    }

    /**
     * Get active provider (defaulting to 'pollinations' if no commercial key configured).
     *
     * @return string
     */
    public static function get_provider() {
        $options = get_option( 'glowwrite_ai_settings', [] );
        if ( ! empty( $options['provider'] ) ) {
            return $options['provider'];
        }
        return 'pollinations';
    }

    /**
     * Check if any commercial/BYOK key is configured.
     *
     * @return bool
     */
    public static function has_any_pro_key() {
        return ! empty( self::get_api_key( 'gemini' ) ) ||
               ! empty( self::get_api_key( 'openai' ) ) ||
               ! empty( self::get_api_key( 'anthropic' ) );
    }

    /**
     * Return configured status of all providers for the editor switcher.
     *
     * @return array
     */
    public static function get_configured_providers() {
        return [
            'pollinations' => [
                'label'      => __( 'Free Instant AI (No Key Required)', 'glowwrite-ai' ),
                'configured' => true,
                'is_free'    => true,
            ],
            'gemini'       => [
                'label'      => __( 'Google Gemini', 'glowwrite-ai' ),
                'configured' => ! empty( self::get_api_key( 'gemini' ) ),
                'is_free'    => false,
            ],
            'openai'       => [
                'label'      => __( 'OpenAI (GPT-4o)', 'glowwrite-ai' ),
                'configured' => ! empty( self::get_api_key( 'openai' ) ),
                'is_free'    => false,
            ],
            'anthropic'    => [
                'label'      => __( 'Anthropic Claude', 'glowwrite-ai' ),
                'configured' => ! empty( self::get_api_key( 'anthropic' ) ),
                'is_free'    => false,
            ],
        ];
    }
}
