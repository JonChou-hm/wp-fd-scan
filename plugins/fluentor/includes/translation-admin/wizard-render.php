<?php

/**
 * Setup wizard step rendering helpers
 *
 * @package Fluentor
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
/**
 * Render wizard step pills.
 *
 * @param int $current_step Current step.
 * @return void
 */
function fluentor_render_setup_wizard_steps(  $current_step  ) {
    ?>
    <ol class="fluentor-wizard-steps">
        <?php 
    foreach ( fluentor_get_setup_wizard_steps() as $step => $label ) {
        ?>
            <li class="<?php 
        echo esc_attr( ( $step === $current_step ? 'is-current' : (( $step < $current_step ? 'is-complete' : '' )) ) );
        ?>">
                <span class="fluentor-wizard-step-index"><?php 
        echo esc_html( $step );
        ?></span>
                <span><?php 
        echo esc_html( $label );
        ?></span>
            </li>
        <?php 
    }
    ?>
    </ol>
<?php 
}

/**
 * Render hidden fields so wizard state persists across steps.
 *
 * @param array $settings Settings.
 * @param int   $current_step Current step.
 * @return void
 */
function fluentor_render_setup_wizard_hidden_fields(  array $settings, $current_step  ) {
    $default_language = fluentor_get_wizard_default_language( $settings );
    $default_language = ( $default_language ?: [
        'code'   => $settings['default_language'],
        'name'   => strtoupper( $settings['default_language'] ),
        'locale' => $settings['default_language'],
        'domain' => '',
    ] );
    ?>
    <?php 
    if ( (int) $current_step !== 1 ) {
        ?>
        <input type="hidden" name="<?php 
        echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
        ?>[wizard_default_language_code]" value="<?php 
        echo esc_attr( $default_language['code'] );
        ?>">
        <?php 
        foreach ( $settings['languages'] as $index => $language ) {
            ?>
            <input type="hidden" name="<?php 
            echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
            ?>[wizard_languages][<?php 
            echo esc_attr( $index );
            ?>][code]" value="<?php 
            echo esc_attr( $language['code'] );
            ?>">
            <input type="hidden" name="<?php 
            echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
            ?>[wizard_languages][<?php 
            echo esc_attr( $index );
            ?>][name]" value="<?php 
            echo esc_attr( $language['name'] );
            ?>">
            <input type="hidden" name="<?php 
            echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
            ?>[wizard_languages][<?php 
            echo esc_attr( $index );
            ?>][locale]" value="<?php 
            echo esc_attr( $language['locale'] );
            ?>">
            <input type="hidden" name="<?php 
            echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
            ?>[wizard_languages][<?php 
            echo esc_attr( $index );
            ?>][domain]" value="<?php 
            echo esc_attr( $language['domain'] );
            ?>">
            <input type="hidden" name="<?php 
            echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
            ?>[wizard_languages][<?php 
            echo esc_attr( $index );
            ?>][flag]" value="<?php 
            echo esc_attr( ( isset( $language['flag'] ) ? $language['flag'] : '' ) );
            ?>">
            <input type="hidden" name="<?php 
            echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
            ?>[wizard_languages][<?php 
            echo esc_attr( $index );
            ?>][flag_image]" value="<?php 
            echo esc_attr( ( isset( $language['flag_image'] ) ? $language['flag_image'] : '' ) );
            ?>">
        <?php 
        }
        ?>
    <?php 
    }
    ?>
    <?php 
    if ( (int) $current_step !== 2 ) {
        ?>
        <input type="hidden" name="<?php 
        echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
        ?>[url_mode]" value="<?php 
        echo esc_attr( $settings['url_mode'] );
        ?>">
        <input type="hidden" name="<?php 
        echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
        ?>[hide_default_language]" value="<?php 
        echo esc_attr( $settings['hide_default_language'] );
        ?>">
        <input type="hidden" name="<?php 
        echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
        ?>[remove_language_base]" value="<?php 
        echo esc_attr( $settings['remove_language_base'] );
        ?>">
        <input type="hidden" name="<?php 
        echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
        ?>[front_page_uses_language_code]" value="<?php 
        echo esc_attr( $settings['front_page_uses_language_code'] );
        ?>">
        <input type="hidden" name="<?php 
        echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
        ?>[detect_browser_language]" value="<?php 
        echo esc_attr( $settings['detect_browser_language'] );
        ?>">
        <input type="hidden" name="<?php 
        echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
        ?>[hreflang_x_default_url]" value="<?php 
        echo esc_attr( ( isset( $settings['hreflang_x_default_url'] ) ? $settings['hreflang_x_default_url'] : '' ) );
        ?>">
        <input type="hidden" name="<?php 
        echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
        ?>[language_switcher_browser_debug]" value="<?php 
        echo esc_attr( $settings['language_switcher_browser_debug'] );
        ?>">
        <input type="hidden" name="<?php 
        echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
        ?>[share_slugs]" value="<?php 
        echo esc_attr( $settings['share_slugs'] );
        ?>">
        <input type="hidden" name="<?php 
        echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
        ?>[translate_slugs]" value="<?php 
        echo esc_attr( $settings['translate_slugs'] );
        ?>">
    <?php 
    }
    ?>
    <?php 
    if ( (int) $current_step !== 3 ) {
        ?>
        <input type="hidden" name="<?php 
        echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
        ?>[enable_media_translations]" value="<?php 
        echo esc_attr( $settings['enable_media_translations'] );
        ?>">
        <input type="hidden" name="<?php 
        echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
        ?>[duplicate_media_on_upload]" value="<?php 
        echo esc_attr( $settings['duplicate_media_on_upload'] );
        ?>">
    <?php 
    }
    ?>
    <?php 
    if ( (int) $current_step !== 4 ) {
        ?>
        <?php 
        foreach ( $settings['enabled_post_types'] as $post_type ) {
            ?>
            <input type="hidden" name="<?php 
            echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
            ?>[enabled_post_types][]" value="<?php 
            echo esc_attr( $post_type );
            ?>">
        <?php 
        }
        ?>
        <?php 
        foreach ( $settings['enabled_taxonomies'] as $taxonomy ) {
            ?>
            <input type="hidden" name="<?php 
            echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
            ?>[enabled_taxonomies][]" value="<?php 
            echo esc_attr( $taxonomy );
            ?>">
        <?php 
        }
        ?>
    <?php 
    }
    ?>
    <?php 
    if ( (int) $current_step !== 5 ) {
        ?>
        <input type="hidden" name="<?php 
        echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
        ?>[assign_existing_posts_to_default]" value="<?php 
        echo ( fluentor_should_assign_existing_posts_from_wizard() ? '1' : '0' );
        ?>">
    <?php 
    }
    ?>
    <?php 
}

/**
 * Render wizard selected language rows.
 *
 * @param array $settings Settings.
 * @return void
 */
function fluentor_render_wizard_language_rows(  array $settings  ) {
    foreach ( array_values( $settings['languages'] ) as $index => $row ) {
        ?>
        <div class="fluentor-language-row" data-code="<?php 
        echo esc_attr( $row['code'] );
        ?>">
            <div class="fluentor-language-row-grid">
                <div class="fluentor-language-row-main">
                    <span class="fluentor-language-row-flag" aria-hidden="true"><?php 
        echo esc_html( fluentor_get_flag_emoji( ( isset( $row['flag'] ) ? $row['flag'] : fluentor_guess_language_flag( $row['code'], $row['locale'] ) ) ) );
        ?></span>
                    <div>
                        <strong><?php 
        echo esc_html( $row['name'] );
        ?></strong>
                        <div class="fluentor-language-row-meta"><?php 
        echo esc_html( $row['code'] . ' · ' . $row['locale'] );
        ?></div>
                    </div>
                </div>
                <input type="text" name="<?php 
        echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
        ?>[wizard_languages][<?php 
        echo esc_attr( $index );
        ?>][domain]" value="<?php 
        echo esc_attr( $row['domain'] );
        ?>" placeholder="<?php 
        esc_attr_e( 'Domain (optional)', 'fluentor' );
        ?>">
                <label class="fluentor-language-row-default">
                    <input type="radio" name="<?php 
        echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
        ?>[wizard_default_language_code]" value="<?php 
        echo esc_attr( $row['code'] );
        ?>" <?php 
        checked( $settings['default_language'], $row['code'] );
        ?>>
                    <span><?php 
        esc_html_e( 'Default', 'fluentor' );
        ?></span>
                </label>
            </div>
            <input type="hidden" name="<?php 
        echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
        ?>[wizard_languages][<?php 
        echo esc_attr( $index );
        ?>][code]" value="<?php 
        echo esc_attr( $row['code'] );
        ?>">
            <input type="hidden" name="<?php 
        echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
        ?>[wizard_languages][<?php 
        echo esc_attr( $index );
        ?>][name]" value="<?php 
        echo esc_attr( $row['name'] );
        ?>">
            <input type="hidden" name="<?php 
        echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
        ?>[wizard_languages][<?php 
        echo esc_attr( $index );
        ?>][locale]" value="<?php 
        echo esc_attr( $row['locale'] );
        ?>">
            <input type="hidden" name="<?php 
        echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
        ?>[wizard_languages][<?php 
        echo esc_attr( $index );
        ?>][flag]" value="<?php 
        echo esc_attr( ( isset( $row['flag'] ) ? $row['flag'] : fluentor_guess_language_flag( $row['code'], $row['locale'] ) ) );
        ?>">
            <input type="hidden" name="<?php 
        echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
        ?>[wizard_languages][<?php 
        echo esc_attr( $index );
        ?>][flag_image]" value="<?php 
        echo esc_attr( ( isset( $row['flag_image'] ) ? $row['flag_image'] : '' ) );
        ?>">
            <button type="button" class="button-link-delete fluentor-remove-language-row"><?php 
        esc_html_e( 'Remove', 'fluentor' );
        ?></button>
        </div>
    <?php 
    }
}

/**
 * Render hidden language rows for the settings form.
 *
 * @param array $languages Languages.
 * @return void
 */
function fluentor_render_language_hidden_inputs(  array $languages  ) {
    foreach ( $languages as $index => $language ) {
        foreach ( [
            'code',
            'name',
            'locale',
            'domain',
            'flag',
            'flag_image',
            'order',
            'is_rtl',
            'locale_fallback'
        ] as $key ) {
            $value = ( isset( $language[$key] ) ? $language[$key] : '' );
            printf(
                '<input type="hidden" name="%1$s[languages][%2$d][%3$s]" value="%4$s">',
                esc_attr( FLUENTOR_MULTILINGUAL_OPTION ),
                (int) $index,
                esc_attr( $key ),
                esc_attr( (string) $value )
            );
        }
    }
}

/**
 * Render the setup wizard page.
 *
 * @return void
 */
function fluentor_render_setup_wizard_page() {
    if ( !current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'fluentor' ) );
    }
    $messages = [];
    $steps = fluentor_get_setup_wizard_steps();
    $wizard_subtitles = [
        1 => __( 'Choose your languages, then we’ll help set up URLs and content.', 'fluentor' ),
        2 => __( 'How language shows up in your site’s URLs.', 'fluentor' ),
        3 => __( 'How images and files work across languages.', 'fluentor' ),
        4 => __( 'Choose what gets translated.', 'fluentor' ),
        5 => __( 'Assign languages to your existing posts and pages.', 'fluentor' ),
        6 => __( 'Connect a translation service (optional).', 'fluentor' ),
    ];
    $current_step = ( isset( $_GET['step'] ) ? max( 1, min( count( $steps ), absint( wp_unslash( $_GET['step'] ) ) ) ) : (( isset( $_POST['step'] ) ? max( 1, min( count( $steps ), absint( wp_unslash( $_POST['step'] ) ) ) ) : 1 )) );
    $requested_action = ( isset( $_POST['fluentor_wizard_action'] ) ? sanitize_key( wp_unslash( $_POST['fluentor_wizard_action'] ) ) : '' );
    $settings = fluentor_get_setup_wizard_state();
    if ( $requested_action !== '' && (!isset( $_POST['fluentor_setup_wizard_nonce'] ) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['fluentor_setup_wizard_nonce'] ) ), 'fluentor_setup_wizard' )) ) {
        $messages[] = [
            'type' => 'error',
            'text' => __( 'Security check failed.', 'fluentor' ),
        ];
        $requested_action = '';
    }
    $available_post_types = fluentor_get_multilingual_post_type_objects();
    $public_taxonomies = get_taxonomies( [
        'public' => true,
    ], 'objects' );
    $default_language = fluentor_get_wizard_default_language( $settings );
    $language_catalog = fluentor_get_setup_wizard_language_catalog();
    $unassigned_posts_count = fluentor_count_posts_missing_language( $settings['enabled_post_types'] );
    ?>
    <div class="wrap fluentor-wrap fluentor-wizard-wrap">
        <h1><?php 
    esc_html_e( 'Multilingual setup', 'fluentor' );
    ?></h1>
        <p class="description"><?php 
    echo esc_html( ( isset( $wizard_subtitles[$current_step] ) ? $wizard_subtitles[$current_step] : '' ) );
    ?></p>
        <?php 
    fluentor_render_admin_notices( $messages );
    ?>
        <?php 
    fluentor_render_setup_wizard_steps( $current_step );
    ?>

        <form method="post" action="<?php 
    echo esc_url( admin_url( 'admin.php?page=fluentor-setup-wizard&step=' . $current_step ) );
    ?>">
            <?php 
    wp_nonce_field( 'fluentor_setup_wizard', 'fluentor_setup_wizard_nonce' );
    ?>
            <?php 
    fluentor_render_setup_wizard_hidden_fields( $settings, $current_step );
    ?>

            <div class="postbox fluentor-section">
                <h2 class="hndle"><span><?php 
    echo esc_html( $steps[$current_step] );
    ?></span></h2>
                <div class="inside">
                    <?php 
    if ( $current_step === 1 ) {
        ?>
                        <div class="fluentor-wizard-intro-copy">
                            <p><?php 
        esc_html_e( 'Choose the languages your site will use. Add them below, then pick one as default.', 'fluentor' );
        ?></p>
                            <p><?php 
        esc_html_e( 'This wizard doesn’t translate your content — once finished, translate posts yourself with the Translate link next to each post in Pages/Posts, or use Duplicate (Translate Later) for a manual copy.', 'fluentor' );
        ?></p>
                        </div>
                        <div class="fluentor-language-picker">
                            <div class="fluentor-language-picker-select">
                                <label for="fluentor-wizard-language-catalog"><?php 
        esc_html_e( 'Choose a language to add', 'fluentor' );
        ?></label>
                                <select id="fluentor-wizard-language-catalog">
                                    <option value=""><?php 
        esc_html_e( 'Select a language', 'fluentor' );
        ?></option>
                                    <?php 
        foreach ( $language_catalog as $language ) {
            ?>
                                        <option
                                            value="<?php 
            echo esc_attr( $language['code'] );
            ?>"
                                            data-name="<?php 
            echo esc_attr( $language['name'] );
            ?>"
                                            data-locale="<?php 
            echo esc_attr( $language['locale'] );
            ?>"
                                            data-flag="<?php 
            echo esc_attr( $language['flag'] );
            ?>"
                                            data-emoji="<?php 
            echo esc_attr( fluentor_get_flag_emoji( $language['flag'] ) );
            ?>">
                                            <?php 
            echo esc_html( fluentor_get_flag_emoji( $language['flag'] ) . ' ' . $language['name'] . ' - ' . $language['code'] );
            ?>
                                        </option>
                                    <?php 
        }
        ?>
                                </select>
                            </div>
                            <button type="button" class="button button-primary" id="fluentor-add-language-row"><?php 
        esc_html_e( 'Add Language', 'fluentor' );
        ?></button>
                        </div>
                        <div id="fluentor-wizard-language-rows" class="fluentor-language-rows">
                            <?php 
        fluentor_render_wizard_language_rows( $settings );
        ?>
                        </div>
                        <p class="description"><?php 
        esc_html_e( 'You need at least one language, with one marked as default, before continuing.', 'fluentor' );
        ?></p>
                    <?php 
    } elseif ( $current_step === 2 ) {
        ?>
                        <div class="fluentor-wizard-note">
                            <strong><?php 
        esc_html_e( 'How this affects your site', 'fluentor' );
        ?></strong>
                            <p><?php 
        esc_html_e( 'These settings decide how your URLs look per language, and how visitors’ browsers get shown the right one.', 'fluentor' );
        ?></p>
                        </div>
                        <div class="fluentor-wizard-option-group">
                            <fieldset>
                                <label title="<?php 
        esc_attr_e( 'Best default for most WordPress installs. Example: yoursite.com/en/about/', 'fluentor' );
        ?>"><input type="radio" name="<?php 
        echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
        ?>[url_mode]" value="directory" <?php 
        checked( $settings['url_mode'], 'directory' );
        ?>> <?php 
        esc_html_e( 'Language in the folder name — example.com/en/about/', 'fluentor' );
        ?></label><br>
                                <label title="<?php 
        esc_attr_e( 'Useful when each language uses its own subdomain. Example: en.yoursite.com/about/', 'fluentor' );
        ?>"><input type="radio" name="<?php 
        echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
        ?>[url_mode]" value="subdomain" <?php 
        checked( $settings['url_mode'], 'subdomain' );
        ?>> <?php 
        esc_html_e( 'Language in the subdomain — en.example.com/about/', 'fluentor' );
        ?></label><br>
                                <?php 
        ?>
                            </fieldset>
                        </div>
                        <?php 
        ?>
                        <div class="fluentor-wizard-option-list">
                            <p><label><input type="checkbox" name="<?php 
        echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
        ?>[hide_default_language]" value="1" <?php 
        checked( $settings['hide_default_language'], 1 );
        ?>> <span class="fluentor-option-label-text"><?php 
        esc_html_e( 'Don’t show a language code for your default language', 'fluentor' );
        ?></span> <span class="dashicons dashicons-editor-help fluentor-tooltip-icon" title="<?php 
        esc_attr_e( 'Keeps the default language at the root URL instead of adding a language prefix.', 'fluentor' );
        ?>" aria-label="<?php 
        esc_attr_e( 'Help', 'fluentor' );
        ?>" tabindex="0"></span></label></p>
                            <p><label><input type="checkbox" name="<?php 
        echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
        ?>[remove_language_base]" value="1" <?php 
        checked( $settings['remove_language_base'], 1 );
        ?>> <span class="fluentor-option-label-text"><?php 
        esc_html_e( 'Remove /language/ in pretty permalinks', 'fluentor' );
        ?></span> <span class="dashicons dashicons-editor-help fluentor-tooltip-icon" title="<?php 
        esc_attr_e( 'Without this option, the URL becomes /language/en/... instead of /en/...', 'fluentor' );
        ?>" aria-label="<?php 
        esc_attr_e( 'Help', 'fluentor' );
        ?>" tabindex="0"></span></label></p>
                            <p><label><input type="checkbox" name="<?php 
        echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
        ?>[front_page_uses_language_code]" value="1" <?php 
        checked( $settings['front_page_uses_language_code'], 1 );
        ?>> <span class="fluentor-option-label-text"><?php 
        esc_html_e( 'Use language code as homepage URL instead of page name', 'fluentor' );
        ?></span> <span class="dashicons dashicons-editor-help fluentor-tooltip-icon" title="<?php 
        esc_attr_e( 'Useful when your homepage should be available at /en/ instead of using a translated page slug.', 'fluentor' );
        ?>" aria-label="<?php 
        esc_attr_e( 'Help', 'fluentor' );
        ?>" tabindex="0"></span></label></p>
                            <p><label><input type="checkbox" name="<?php 
        echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
        ?>[detect_browser_language]" value="1" <?php 
        checked( $settings['detect_browser_language'], 1 );
        ?>> <span class="fluentor-option-label-text"><?php 
        esc_html_e( 'Detect browser language on front page', 'fluentor' );
        ?></span> <span class="dashicons dashicons-editor-help fluentor-tooltip-icon" title="<?php 
        esc_attr_e( 'On first visit, the plugin can redirect users to the browser-preferred language version of the front page.', 'fluentor' );
        ?>" aria-label="<?php 
        esc_attr_e( 'Help', 'fluentor' );
        ?>" tabindex="0"></span></label></p>
                            <p><label><input type="checkbox" name="<?php 
        echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
        ?>[share_slugs]" value="1" <?php 
        checked( $settings['share_slugs'], 1 );
        ?>> <span class="fluentor-option-label-text"><?php 
        esc_html_e( 'Share slugs across languages for posts and terms', 'fluentor' );
        ?></span> <span class="dashicons dashicons-editor-help fluentor-tooltip-icon" title="<?php 
        esc_attr_e( 'Keeps the same URL slug for every language of a post or term, so translated content keeps stable, shareable URLs.', 'fluentor' );
        ?>" aria-label="<?php 
        esc_attr_e( 'Help', 'fluentor' );
        ?>" tabindex="0"></span></label></p>
                            <p><label><input type="checkbox" name="<?php 
        echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
        ?>[translate_slugs]" value="1" <?php 
        checked( $settings['translate_slugs'], 1 );
        ?>> <span class="fluentor-option-label-text"><?php 
        esc_html_e( 'Translate custom content type and taxonomy slugs in URLs', 'fluentor' );
        ?></span> <span class="dashicons dashicons-editor-help fluentor-tooltip-icon" title="<?php 
        esc_attr_e( 'Localizes the post type and taxonomy slug segments of URLs, for example /products/ becomes /produkti/.', 'fluentor' );
        ?>" aria-label="<?php 
        esc_attr_e( 'Help', 'fluentor' );
        ?>" tabindex="0"></span></label></p>
                        </div>
                        <p class="description"><?php 
        esc_html_e( 'If you share slugs across languages, translated slugs are disabled automatically.', 'fluentor' );
        ?></p>
                        <details class="fluentor-wizard-advanced">
                            <summary><?php 
        esc_html_e( 'Advanced settings', 'fluentor' );
        ?></summary>
                            <div class="fluentor-wizard-option-list">
                                <p><label><span class="fluentor-option-label-text"><?php 
        esc_html_e( 'Optional x-default hreflang fallback URL', 'fluentor' );
        ?></span> <span class="dashicons dashicons-editor-help fluentor-tooltip-icon" title="<?php 
        esc_attr_e( 'Leave empty to disable x-default output. Set this only to a neutral fallback or language selector URL, not to a normal language page.', 'fluentor' );
        ?>" aria-label="<?php 
        esc_attr_e( 'Help', 'fluentor' );
        ?>" tabindex="0"></span><br><input type="url" class="regular-text code" name="<?php 
        echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
        ?>[hreflang_x_default_url]" value="<?php 
        echo esc_attr( ( isset( $settings['hreflang_x_default_url'] ) ? $settings['hreflang_x_default_url'] : '' ) );
        ?>" placeholder="https://example.com/language-selector/" inputmode="url"></label></p>
                                <p><label><input type="checkbox" name="<?php 
        echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
        ?>[language_switcher_browser_debug]" value="1" <?php 
        checked( $settings['language_switcher_browser_debug'], 1 );
        ?>> <span class="fluentor-option-label-text"><?php 
        esc_html_e( 'Enable temporary browser console diagnostics for the language switcher', 'fluentor' );
        ?></span> <span class="dashicons dashicons-editor-help fluentor-tooltip-icon" title="<?php 
        esc_attr_e( 'Outputs structured switcher diagnostics to the frontend browser console for debugging only.', 'fluentor' );
        ?>" aria-label="<?php 
        esc_attr_e( 'Help', 'fluentor' );
        ?>" tabindex="0"></span></label></p>
                            </div>
                        </details>
                    <?php 
    } elseif ( $current_step === 3 ) {
        ?>
                        <div class="fluentor-wizard-note">
                            <strong><?php 
        esc_html_e( 'What the plugin will do', 'fluentor' );
        ?></strong>
                            <p><?php 
        esc_html_e( 'Turning this on lets each language have its own version of an image or file, if needed.', 'fluentor' );
        ?></p>
                        </div>
                        <div class="fluentor-wizard-checklist">
                            <p><label title="<?php 
        esc_attr_e( 'Enables language assignment and translation linking for attachments in the media library.', 'fluentor' );
        ?>"><input type="checkbox" name="<?php 
        echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
        ?>[enable_media_translations]" value="1" <?php 
        checked( $settings['enable_media_translations'], 1 );
        ?>> <?php 
        esc_html_e( 'Turn on multilingual media', 'fluentor' );
        ?></label></p>
                            <p><label title="<?php 
        esc_attr_e( 'When enabled, new uploads will be mirrored into the configured languages so each language can own its translated attachment record.', 'fluentor' );
        ?>"><input type="checkbox" name="<?php 
        echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
        ?>[duplicate_media_on_upload]" value="1" <?php 
        checked( $settings['duplicate_media_on_upload'], 1 );
        ?>> <?php 
        esc_html_e( 'Automatically copy each new upload to every language', 'fluentor' );
        ?></label></p>
                        </div>
                    <?php 
    } elseif ( $current_step === 4 ) {
        ?>
                        <div class="fluentor-wizard-note">
                            <strong><?php 
        esc_html_e( 'What the plugin will do', 'fluentor' );
        ?></strong>
                            <p><?php 
        esc_html_e( 'Only the content types you check below will support languages, translations, and multilingual URLs.', 'fluentor' );
        ?></p>
                        </div>
                        <table class="form-table">
                            <tr>
                                <th><?php 
        esc_html_e( 'Custom content', 'fluentor' );
        ?></th>
                                <td>
                                    <?php 
        foreach ( $available_post_types as $post_type ) {
            ?>
                                        <label style="display:block;margin-bottom:4px;">
                                            <input type="checkbox" name="<?php 
            echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
            ?>[enabled_post_types][]" value="<?php 
            echo esc_attr( $post_type->name );
            ?>" <?php 
            checked( in_array( $post_type->name, $settings['enabled_post_types'], true ) );
            ?>>
                                            <?php 
            echo esc_html( $post_type->label . ' (' . $post_type->name . ')' );
            ?>
                                        </label>
                                    <?php 
        }
        ?>
                                </td>
                            </tr>
                            <tr>
                                <th><?php 
        esc_html_e( 'Categories & tags', 'fluentor' );
        ?></th>
                                <td>
                                    <?php 
        foreach ( $public_taxonomies as $taxonomy ) {
            ?>
                                        <label style="display:block;margin-bottom:4px;">
                                            <input type="checkbox" name="<?php 
            echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
            ?>[enabled_taxonomies][]" value="<?php 
            echo esc_attr( $taxonomy->name );
            ?>" <?php 
            checked( in_array( $taxonomy->name, $settings['enabled_taxonomies'], true ) );
            ?>>
                                            <?php 
            echo esc_html( $taxonomy->label . ' (' . $taxonomy->name . ')' );
            ?>
                                        </label>
                                    <?php 
        }
        ?>
                                </td>
                            </tr>
                        </table>
                    <?php 
    } elseif ( $current_step === 5 ) {
        ?>
                        <div class="fluentor-wizard-note">
                            <strong><?php 
        esc_html_e( 'What this step does', 'fluentor' );
        ?></strong>
                            <p><?php 
        esc_html_e( 'If your site already has posts and pages, this step assigns your default language to any that don’t have one yet — so every piece of content is ready for translation.', 'fluentor' );
        ?></p>
                        </div>
                        <?php 
        if ( $unassigned_posts_count > 0 ) {
            ?>
                            <div class="fluentor-wizard-checklist">
                                <p>
                                    <label>
                                        <input type="checkbox" name="<?php 
            echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
            ?>[assign_existing_posts_to_default]" value="1" <?php 
            checked( fluentor_should_assign_existing_posts_from_wizard(), true );
            ?>>
                                        <span class="fluentor-option-label-text">
                                            <?php 
            printf( 
                /* translators: %d: number of existing posts */
                esc_html__( 'Set default language for %d posts that don’t have one yet', 'fluentor' ),
                (int) $unassigned_posts_count
             );
            ?>
                                        </span>
                                    </label>
                                </p>
                            </div>
                        <?php 
        } else {
            ?>
                            <div class="fluentor-wizard-note">
                                <strong><?php 
            esc_html_e( 'Nothing to assign', 'fluentor' );
            ?></strong>
                                <p><?php 
            esc_html_e( 'All currently supported posts already have language information, so no backfill action is needed.', 'fluentor' );
            ?></p>
                            </div>
                        <?php 
        }
        ?>
                        <p class="description">
                            <?php 
        if ( $default_language ) {
            printf( 
                /* translators: 1: language name, 2: language code */
                esc_html__( 'Selected default language: %1$s (%2$s). This affects only enabled post types and only posts that do not already have a language assigned.', 'fluentor' ),
                esc_html( $default_language['name'] ),
                esc_html( $default_language['code'] )
             );
        } else {
            esc_html_e( 'This affects only enabled post types and only posts that do not already have a language assigned.', 'fluentor' );
        }
        ?>
                        </p>
                    <?php 
    } elseif ( $current_step === 6 ) {
        ?>
                        <div class="fluentor-wizard-note">
                            <strong><?php 
        esc_html_e( 'Machine translation provider', 'fluentor' );
        ?></strong>
                            <p><?php 
        esc_html_e( 'Fluentor uses AI to translate your content for you. Add your API key and test the connection below — change it anytime later in Fluentor → Multilingual Settings.', 'fluentor' );
        ?></p>
                        </div>
                        <?php 
        $fluentor_wizard_providers = fluentor_get_registered_translation_providers();
        $fluentor_wizard_provider_links = fluentor_get_translation_provider_links();
        ?>
                        <div class="fluentor-wizard-option-group fluentor-wizard-provider-card">
                            <div class="fluentor-wizard-field">
                                <label for="fluentor-wizard-provider"><?php 
        esc_html_e( 'AI provider', 'fluentor' );
        ?></label>
                                <select id="fluentor-wizard-provider" name="<?php 
        echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
        ?>[provider]">
                                    <?php 
        foreach ( $fluentor_wizard_providers as $fluentor_wizard_provider_key => $fluentor_wizard_provider ) {
            ?>
                                        <option value="<?php 
            echo esc_attr( $fluentor_wizard_provider_key );
            ?>" <?php 
            selected( $settings['provider'], $fluentor_wizard_provider_key );
            ?>><?php 
            echo esc_html( $fluentor_wizard_provider['label'] );
            ?></option>
                                    <?php 
        }
        ?>
                                </select>
                                <p id="fluentor-wizard-provider-description" class="fluentor-wizard-field-hint" aria-live="polite"></p>
                            </div>

                            <?php 
        foreach ( $fluentor_wizard_providers as $fluentor_wizard_provider_key => $fluentor_wizard_provider ) {
            ?>
                                <?php 
            $fluentor_wizard_masked = '';
            if ( function_exists( 'fluentor_get_masked_secret' ) && !empty( $settings['provider_keys'][$fluentor_wizard_provider_key] ) ) {
                $fluentor_wizard_masked = fluentor_get_masked_secret( $settings['provider_keys'][$fluentor_wizard_provider_key] );
            }
            ?>
                                <div class="fluentor-wizard-field fluentor-wizard-provider-key-row" data-provider="<?php 
            echo esc_attr( $fluentor_wizard_provider_key );
            ?>">
                                    <label for="fluentor-wizard-<?php 
            echo esc_attr( $fluentor_wizard_provider_key );
            ?>-api-key"><?php 
            echo esc_html( $fluentor_wizard_provider['label'] . ' ' . __( 'API key', 'fluentor' ) );
            ?></label>
                                    <input
                                        id="fluentor-wizard-<?php 
            echo esc_attr( $fluentor_wizard_provider_key );
            ?>-api-key"
                                        type="password"
                                        class="code"
                                        name="<?php 
            echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
            ?>[provider_keys][<?php 
            echo esc_attr( $fluentor_wizard_provider_key );
            ?>]"
                                        value=""
                                        autocomplete="off"
                                        placeholder="<?php 
            echo ( $fluentor_wizard_masked !== '' ? esc_attr__( 'Saved key — enter a new one to replace it', 'fluentor' ) : esc_attr__( 'Paste your API key', 'fluentor' ) );
            ?>">
                                    <?php 
            if ( $fluentor_wizard_masked !== '' ) {
                ?>
                                        <p class="fluentor-wizard-field-hint fluentor-wizard-key-saved">
                                            <?php 
                /* translators: %s: masked saved API key */
                echo esc_html( sprintf( __( 'A key is saved (%s) — enter a new one to replace it.', 'fluentor' ), $fluentor_wizard_masked ) );
                ?>
                                            <label class="fluentor-wizard-remove-key">
                                                <input type="checkbox" name="<?php 
                echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
                ?>[remove_provider_key][<?php 
                echo esc_attr( $fluentor_wizard_provider_key );
                ?>]" value="1">
                                                <?php 
                esc_html_e( 'Remove saved key', 'fluentor' );
                ?>
                                            </label>
                                        </p>
                                    <?php 
            }
            ?>
                                    <?php 
            if ( !empty( $fluentor_wizard_provider_links[$fluentor_wizard_provider_key] ) ) {
                ?>
                                        <div class="fluentor-wizard-provider-link">
                                            <a href="<?php 
                echo esc_url( $fluentor_wizard_provider_links[$fluentor_wizard_provider_key] );
                ?>" target="_blank" rel="noopener noreferrer">
                                                <span class="dashicons dashicons-external" aria-hidden="true"></span>
                                                <?php 
                /* translators: %s: translation provider name */
                echo esc_html( sprintf( __( 'Get a %s API key', 'fluentor' ), $fluentor_wizard_provider['label'] ) );
                ?>
                                            </a>
                                        </div>
                                    <?php 
            }
            ?>
                                </div>
                            <?php 
        }
        ?>

                            <?php 
        foreach ( $fluentor_wizard_providers as $fluentor_wizard_provider_key => $fluentor_wizard_provider ) {
            ?>
                                <?php 
            if ( empty( $fluentor_wizard_provider['models'] ) ) {
                ?>
                                    <?php 
                continue;
                ?>
                                <?php 
            }
            ?>
                                <div class="fluentor-wizard-field fluentor-wizard-model-row" data-provider="<?php 
            echo esc_attr( $fluentor_wizard_provider_key );
            ?>">
                                    <label for="fluentor-wizard-<?php 
            echo esc_attr( $fluentor_wizard_provider_key );
            ?>-model"><?php 
            echo esc_html( $fluentor_wizard_provider['label'] . ' ' . __( 'model', 'fluentor' ) );
            ?></label>
                                    <select id="fluentor-wizard-<?php 
            echo esc_attr( $fluentor_wizard_provider_key );
            ?>-model" name="<?php 
            echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
            ?>[provider_model][<?php 
            echo esc_attr( $fluentor_wizard_provider_key );
            ?>]">
                                        <?php 
            foreach ( $fluentor_wizard_provider['models'] as $fluentor_wizard_model_value => $fluentor_wizard_model_meta ) {
                ?>
                                            <?php 
                $fluentor_wizard_model_label = ( is_array( $fluentor_wizard_model_meta ) ? ( isset( $fluentor_wizard_model_meta['label'] ) ? $fluentor_wizard_model_meta['label'] : $fluentor_wizard_model_value ) : $fluentor_wizard_model_meta );
                ?>
                                            <option value="<?php 
                echo esc_attr( $fluentor_wizard_model_value );
                ?>" <?php 
                selected( $settings['provider_model'][$fluentor_wizard_provider_key], $fluentor_wizard_model_value );
                ?>><?php 
                echo esc_html( $fluentor_wizard_model_label );
                ?></option>
                                        <?php 
            }
            ?>
                                    </select>
                                </div>
                            <?php 
        }
        ?>

                            <div class="fluentor-wizard-provider-test">
                                <button type="button" class="button button-secondary" id="fluentor-wizard-test-key">
                                    <span class="dashicons dashicons-plugins-checked" aria-hidden="true"></span>
                                    <?php 
        esc_html_e( 'Test connection', 'fluentor' );
        ?>
                                </button>
                                <p id="fluentor-wizard-key-test-status" class="description" aria-live="polite"></p>
                            </div>
                        </div>
                        <div class="fluentor-wizard-note fluentor-wizard-next-note">
                            <strong><?php 
        esc_html_e( 'What this wizard does — and what it doesn’t', 'fluentor' );
        ?></strong>
                            <p><?php 
        esc_html_e( 'This wizard only sets up the multilingual foundation: your languages, URLs, and which content types are translated. It doesn’t translate your content for you.', 'fluentor' );
        ?></p>
                            <p><?php 
        esc_html_e( 'After you finish, translate any post directly from its edit screen, or use the Translate link in Pages/Posts — a quick action that duplicates the page and translates it in one step. To copy a page with its layout intact for manual translation, use Duplicate (Translate Later). You can also edit your theme, plugin, and WordPress core translations in the Translation Files editor.', 'fluentor' );
        ?></p>
                            <?php 
        ?>
                        </div>
                        <p class="description"><?php 
        esc_html_e( 'You can also configure or change the provider later under Fluentor → Multilingual Settings.', 'fluentor' );
        ?></p>
                    <?php 
    }
    ?>
                </div>
            </div>

            <div class="fluentor-wizard-actions">
                <?php 
    if ( $current_step > 1 ) {
        ?>
                    <button type="submit" class="button button-secondary" formaction="<?php 
        echo esc_url( admin_url( 'admin.php?page=fluentor-setup-wizard&step=' . ($current_step - 1) ) );
        ?>" name="fluentor_wizard_action" value="previous"><?php 
        esc_html_e( 'Back', 'fluentor' );
        ?></button>
                <?php 
    }
    ?>

                <button type="submit" class="button" name="fluentor_wizard_action" value="skip"><?php 
    esc_html_e( 'Skip Wizard', 'fluentor' );
    ?></button>

                <?php 
    if ( $current_step < count( $steps ) ) {
        ?>
                    <button type="submit" class="button button-primary" formaction="<?php 
        echo esc_url( admin_url( 'admin.php?page=fluentor-setup-wizard&step=' . ($current_step + 1) ) );
        ?>" name="fluentor_wizard_action" value="next"><?php 
        esc_html_e( 'Continue', 'fluentor' );
        ?></button>
                <?php 
    } else {
        ?>
                    <button type="submit" class="button button-primary" name="fluentor_wizard_action" value="finish"><?php 
        esc_html_e( 'Finish Setup', 'fluentor' );
        ?></button>
                <?php 
    }
    ?>
            </div>
        </form>
    </div>
<?php 
}
