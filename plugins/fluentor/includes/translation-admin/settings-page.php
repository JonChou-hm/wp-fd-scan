<?php

/**
 * Multilingual settings page renderer
 *
 * @package Fluentor
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- All superglobal reads in this file are read-only request-parameter access (display/routing) with no state change; nonce verification does not apply.
/**
 * Render the multilingual settings page.
 *
 * @return void
 */
function fluentor_render_multilingual_settings_page() {
    if ( !current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'fluentor' ) );
    }
    $settings = fluentor_get_multilingual_settings();
    $language_manager = fluentor_handle_language_manager_actions( $settings );
    $settings = $language_manager['settings'];
    $available_post_types = fluentor_get_multilingual_post_type_objects();
    $public_taxonomies = get_taxonomies( [
        'public' => true,
    ], 'objects' );
    $messages = $language_manager['messages'];
    $editing_language = $language_manager['editing_language'];
    $flags = fluentor_get_available_flags();
    $provider_definitions = fluentor_get_registered_translation_providers();
    $provider_labels = [];
    foreach ( $provider_definitions as $provider_id => $provider_definition ) {
        $provider_labels[$provider_id] = ( isset( $provider_definition['label'] ) ? (string) $provider_definition['label'] : ucfirst( $provider_id ) );
    }
    $provider_links = fluentor_get_translation_provider_links();
    $last_provider_error = fluentor_get_last_translation_provider_error();
    if ( function_exists( 'fluentor_is_polylang_bridge_mode' ) && fluentor_is_polylang_bridge_mode() ) {
        $bridge_page_slug = ( function_exists( 'fluentor_get_polylang_bridge_page_slug' ) ? fluentor_get_polylang_bridge_page_slug() : 'fluentor-polylang-bridge' );
        $messages[] = [
            'type' => 'info',
            'text' => sprintf( 
                /* translators: %s: Polylang Bridge settings page URL */
                __( 'Bridge mode is active. Languages, post types, and translation relationships are currently read from Polylang. Use the <a href="%s">Polylang Bridge</a> page to audit or migrate.', 'fluentor' ),
                esc_url( admin_url( 'admin.php?page=' . $bridge_page_slug ) )
             ),
        ];
    }
    if ( isset( $_GET['fluentor_notice'] ) && sanitize_key( wp_unslash( $_GET['fluentor_notice'] ) ) === 'wizard_complete' ) {
        $messages[] = [
            'type' => 'success',
            'text' => __( 'Multilingual setup wizard completed. You can fine-tune the settings below at any time.', 'fluentor' ),
        ];
    } elseif ( isset( $_GET['fluentor_notice'] ) && sanitize_key( wp_unslash( $_GET['fluentor_notice'] ) ) === 'settings_saved' ) {
        $messages[] = [
            'type' => 'success',
            'text' => __( 'Multilingual settings saved.', 'fluentor' ),
        ];
    } elseif ( isset( $_GET['fluentor_notice'] ) && sanitize_key( wp_unslash( $_GET['fluentor_notice'] ) ) === 'language_saved' ) {
        $messages[] = [
            'type' => 'success',
            'text' => __( 'Language saved.', 'fluentor' ),
        ];
    } elseif ( isset( $_GET['fluentor_notice'] ) && sanitize_key( wp_unslash( $_GET['fluentor_notice'] ) ) === 'language_invalid' ) {
        $messages[] = [
            'type' => 'error',
            'text' => __( 'Language name, locale, and code are required.', 'fluentor' ),
        ];
    } elseif ( isset( $_GET['fluentor_notice'] ) && sanitize_key( wp_unslash( $_GET['fluentor_notice'] ) ) === 'language_deleted' ) {
        $messages[] = [
            'type' => 'success',
            'text' => __( 'Language deleted.', 'fluentor' ),
        ];
    } elseif ( isset( $_GET['fluentor_notice'] ) && sanitize_key( wp_unslash( $_GET['fluentor_notice'] ) ) === 'language_default_updated' ) {
        $messages[] = [
            'type' => 'success',
            'text' => __( 'Default language updated.', 'fluentor' ),
        ];
    } elseif ( isset( $_GET['fluentor_notice'] ) && sanitize_key( wp_unslash( $_GET['fluentor_notice'] ) ) === 'default_language_change_requires_confirmation' ) {
        $messages[] = [
            'type' => 'warning',
            'text' => __( 'Changing the default language requires confirmation because existing default-language content will be reassigned.', 'fluentor' ),
        ];
    } elseif ( isset( $_GET['fluentor_notice'] ) && sanitize_key( wp_unslash( $_GET['fluentor_notice'] ) ) === 'default_language_changed' ) {
        /* translators: %d: number of reassigned posts */
        $fluentor_reassigned_message = sprintf( __( 'Default language changed and %d existing posts were reassigned to the new default language.', 'fluentor' ), ( isset( $_GET['updated_count'] ) ? absint( wp_unslash( $_GET['updated_count'] ) ) : 0 ) );
        $messages[] = [
            'type' => 'success',
            'text' => $fluentor_reassigned_message,
        ];
    } elseif ( isset( $_GET['fluentor_notice'] ) && sanitize_key( wp_unslash( $_GET['fluentor_notice'] ) ) === 'existing_content_assigned' ) {
        /* translators: 1: number of posts, 2: language name */
        $fluentor_assigned_message = sprintf( __( 'Assigned %1$d existing posts to language %2$s.', 'fluentor' ), ( isset( $_GET['updated_count'] ) ? absint( wp_unslash( $_GET['updated_count'] ) ) : 0 ), ( isset( $_GET['assigned_language'] ) ? strtoupper( sanitize_key( wp_unslash( $_GET['assigned_language'] ) ) ) : '' ) );
        $messages[] = [
            'type' => 'success',
            'text' => $fluentor_assigned_message,
        ];
    }
    ?>
    <div class="wrap fluentor-wrap">
        <h1><?php 
    esc_html_e( 'Multilingual Settings', 'fluentor' );
    ?></h1>
        <?php 
    fluentor_render_admin_notices( $messages );
    ?>
        <div class="postbox fluentor-section">
            <h2 class="hndle"><span><?php 
    esc_html_e( 'Languages', 'fluentor' );
    ?></span></h2>
            <div class="inside">
                <div class="fluentor-language-admin-layout">
                    <div class="fluentor-language-form-column">
                        <h3><?php 
    echo ( $editing_language['original_code'] !== '' ? esc_html__( 'Edit language', 'fluentor' ) : esc_html__( 'Add new language', 'fluentor' ) );
    ?></h3>
                        <form method="post" action="<?php 
    echo esc_url( admin_url( 'admin.php?page=fluentor-multilingual-settings' ) );
    ?>">
                            <?php 
    wp_nonce_field( 'fluentor_language_manager', 'fluentor_language_manager_nonce' );
    ?>
                            <input type="hidden" name="fluentor_language_manager_action" value="save_language">
                            <input type="hidden" name="fluentor_language_original_code" value="<?php 
    echo esc_attr( $editing_language['original_code'] );
    ?>">
                            <table class="form-table">
                                <tr>
                                    <th><label for="fluentor-language-locale"><?php 
    esc_html_e( 'Locale', 'fluentor' );
    ?></label></th>
                                    <td>
                                        <select id="fluentor-language-locale" name="fluentor_language_locale" style="width:100%;max-width:25em;">
                                            <option value=""><?php 
    esc_html_e( '— Select a locale —', 'fluentor' );
    ?></option>
                                            <?php 
    $catalog = fluentor_get_setup_wizard_language_catalog();
    $has_selected = false;
    foreach ( $catalog as $entry ) {
        $selected = $editing_language['locale'] === $entry['locale'];
        if ( $selected ) {
            $has_selected = true;
        }
        ?>
                                                <option value="<?php 
        echo esc_attr( $entry['locale'] );
        ?>"
                                                    data-name="<?php 
        echo esc_attr( $entry['name'] );
        ?>"
                                                    data-code="<?php 
        echo esc_attr( $entry['code'] );
        ?>"
                                                    data-flag="<?php 
        echo esc_attr( $entry['flag'] );
        ?>"
                                                    <?php 
        selected( $editing_language['locale'], $entry['locale'] );
        ?>>
                                                    <?php 
        echo esc_html( trim( fluentor_get_flag_emoji( $entry['flag'] ) . ' ' . $entry['name'] . ' (' . $entry['locale'] . ')' ) );
        ?>
                                                </option>
                                            <?php 
    }
    ?>
                                            <?php 
    if ( !$has_selected && $editing_language['locale'] !== '' ) {
        ?>
                                                <option value="<?php 
        echo esc_attr( $editing_language['locale'] );
        ?>" selected><?php 
        echo esc_html( $editing_language['locale'] . ' (' . __( 'Custom', 'fluentor' ) . ')' );
        ?></option>
                                            <?php 
    }
    ?>
                                        </select>
                                        <p class="description"><?php 
    esc_html_e( 'Select from the list or type a custom locale below.', 'fluentor' );
    ?></p>
                                        <input type="text" id="fluentor-language-locale-custom" class="regular-text" value="<?php 
    echo esc_attr( $editing_language['locale'] );
    ?>" placeholder="<?php 
    esc_attr_e( 'Or type a custom locale, e.g. en_US', 'fluentor' );
    ?>" style="margin-top:6px;display:<?php 
    echo ( $has_selected || $editing_language['locale'] === '' ? 'none' : 'block' );
    ?>;">
                                    </td>
                                </tr>
                                <tr>
                                    <th><label for="fluentor-language-name"><?php 
    esc_html_e( 'Full name', 'fluentor' );
    ?></label></th>
                                    <td><input id="fluentor-language-name" type="text" class="regular-text" name="fluentor_language_name" value="<?php 
    echo esc_attr( $editing_language['name'] );
    ?>"></td>
                                </tr>
                                <tr>
                                    <th><label for="fluentor-language-code"><?php 
    esc_html_e( 'Language code', 'fluentor' );
    ?></label></th>
                                    <td><input id="fluentor-language-code" type="text" class="regular-text" name="fluentor_language_code" value="<?php 
    echo esc_attr( $editing_language['code'] );
    ?>" placeholder="en"></td>
                                </tr>
                                <tr>
                                    <th><label for="fluentor-language-domain"><?php 
    esc_html_e( 'Domain', 'fluentor' );
    ?></label></th>
                                    <td><input id="fluentor-language-domain" type="text" class="regular-text" name="fluentor_language_domain" value="<?php 
    echo esc_attr( $editing_language['domain'] );
    ?>" placeholder="en.example.com"></td>
                                </tr>
                                <tr>
                                    <th><label for="fluentor-language-flag"><?php 
    esc_html_e( 'Built-in flag', 'fluentor' );
    ?></label></th>
                                    <td>
                                        <select id="fluentor-language-flag" name="fluentor_language_flag">
                                            <?php 
    foreach ( $flags as $flag_code => $flag_label ) {
        ?>
                                                <option value="<?php 
        echo esc_attr( $flag_code );
        ?>" <?php 
        selected( $editing_language['flag'], $flag_code );
        ?>>
                                                    <?php 
        echo esc_html( (( $flag_code !== '' ? fluentor_get_flag_emoji( $flag_code ) . ' ' : '' )) . $flag_label );
        ?>
                                                </option>
                                            <?php 
    }
    ?>
                                        </select>
                                        <p class="description"><?php 
    esc_html_e( 'Used when no custom flag image is set for this language.', 'fluentor' );
    ?></p>
                                    </td>
                                </tr>
                                <tr>
                                    <th><label for="fluentor-language-flag-image"><?php 
    esc_html_e( 'Custom flag image', 'fluentor' );
    ?></label></th>
                                    <td>
                                        <div class="fluentor-flag-image-field">
                                            <input id="fluentor-language-flag-image" type="url" class="regular-text" name="fluentor_language_flag_image" value="<?php 
    echo esc_attr( $editing_language['flag_image'] );
    ?>" placeholder="https://example.com/flag.svg">
                                            <button type="button" class="button fluentor-flag-image-picker"><?php 
    esc_html_e( 'Choose image', 'fluentor' );
    ?></button>
                                            <button type="button" class="button-link-delete fluentor-flag-image-clear"><?php 
    esc_html_e( 'Remove', 'fluentor' );
    ?></button>
                                            <div class="fluentor-flag-image-preview">
                                                <?php 
    if ( !empty( $editing_language['flag_image'] ) ) {
        ?>
                                                    <img src="<?php 
        echo esc_url( $editing_language['flag_image'] );
        ?>" alt="" loading="lazy">
                                                <?php 
    }
    ?>
                                            </div>
                                        </div>
                                        <p class="description"><?php 
    esc_html_e( 'Optional. Upload or pick an SVG/image URL to override the built-in flag for this language.', 'fluentor' );
    ?></p>
                                    </td>
                                </tr>
                                <tr>
                                    <th><label for="fluentor-language-order"><?php 
    esc_html_e( 'Order', 'fluentor' );
    ?></label></th>
                                    <td><input id="fluentor-language-order" type="number" name="fluentor_language_order" value="<?php 
    echo esc_attr( $editing_language['order'] );
    ?>"></td>
                                </tr>
                            </table>
                            <div class="fluentor-language-form-actions">
                                <button type="submit" class="button button-primary"><?php 
    echo ( $editing_language['original_code'] !== '' ? esc_html__( 'Update language', 'fluentor' ) : esc_html__( 'Add language', 'fluentor' ) );
    ?></button>
                                <?php 
    if ( $editing_language['original_code'] !== '' ) {
        ?>
                                    <a class="button button-secondary" href="<?php 
        echo esc_url( admin_url( 'admin.php?page=fluentor-multilingual-settings' ) );
        ?>"><?php 
        esc_html_e( 'Cancel', 'fluentor' );
        ?></a>
                                <?php 
    }
    ?>
                            </div>
                        </form>
                    </div>
                    <div class="fluentor-language-table-column">
                        <table class="widefat striped">
                            <thead>
                                <tr>
                                    <th><?php 
    esc_html_e( 'Name', 'fluentor' );
    ?></th>
                                    <th><?php 
    esc_html_e( 'Locale', 'fluentor' );
    ?></th>
                                    <th><?php 
    esc_html_e( 'Code', 'fluentor' );
    ?></th>
                                    <th><?php 
    esc_html_e( 'Order', 'fluentor' );
    ?></th>
                                    <th><?php 
    esc_html_e( 'Flag', 'fluentor' );
    ?></th>
                                    <th><?php 
    esc_html_e( 'Posts', 'fluentor' );
    ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php 
    foreach ( $settings['languages'] as $language ) {
        ?>
                                    <tr>
                                        <td>
                                            <strong><?php 
        echo esc_html( $language['name'] );
        ?></strong>
                                            <?php 
        if ( $settings['default_language'] === $language['code'] ) {
            ?>
                                                <span class="fluentor-default-badge"><?php 
            esc_html_e( 'Default', 'fluentor' );
            ?></span>
                                            <?php 
        }
        ?>
                                            <div class="row-actions">
                                                <span><a href="<?php 
        echo esc_url( admin_url( 'admin.php?page=fluentor-multilingual-settings&fluentor_edit_language=' . rawurlencode( $language['code'] ) ) );
        ?>"><?php 
        esc_html_e( 'Edit', 'fluentor' );
        ?></a></span>
                                                <?php 
        if ( $settings['default_language'] !== $language['code'] ) {
            ?>
                                                    <span> | <a href="<?php 
            echo esc_url( admin_url( 'admin.php?page=fluentor-multilingual-settings' ) );
            ?>" class="fluentor-set-default-language-link" data-language="<?php 
            echo esc_attr( $language['code'] );
            ?>"><?php 
            esc_html_e( 'Set default', 'fluentor' );
            ?></a></span>
                                                <?php 
        }
        ?>
                                                <?php 
        if ( count( $settings['languages'] ) > 1 ) {
            ?>
                                                    <span> | <a href="<?php 
            echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=fluentor-multilingual-settings&fluentor_language_action=delete&language_code=' . rawurlencode( $language['code'] ) ), 'fluentor_language_action_delete_' . $language['code'] ) );
            ?>" class="submitdelete"><?php 
            esc_html_e( 'Delete', 'fluentor' );
            ?></a></span>
                                                <?php 
        }
        ?>
                                            </div>
                                        </td>
                                        <td><?php 
        echo esc_html( $language['locale'] );
        ?></td>
                                        <td><?php 
        echo esc_html( $language['code'] );
        ?></td>
                                        <td><?php 
        echo esc_html( (string) $language['order'] );
        ?></td>
                                        <td>
                                            <?php 
        if ( !empty( $language['flag_image'] ) ) {
            ?>
                                                <span class="fluentor-flag-preview"><img src="<?php 
            echo esc_url( $language['flag_image'] );
            ?>" alt="" loading="lazy"></span>
                                            <?php 
        } else {
            ?>
                                                <?php 
            echo esc_html( fluentor_get_flag_emoji( $language['flag'] ) );
            ?>
                                            <?php 
        }
        ?>
                                        </td>
                                        <td><?php 
        echo esc_html( number_format_i18n( fluentor_get_language_post_count( $language['code'] ) ) );
        ?></td>
                                    </tr>
                                <?php 
    }
    ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <form id="fluentor-existing-content-form" method="post" action="<?php 
    echo esc_url( admin_url( 'admin.php?page=fluentor-multilingual-settings' ) );
    ?>">
            <?php 
    wp_nonce_field( 'fluentor_existing_content_assignment', 'fluentor_existing_content_nonce' );
    ?>
            <input type="hidden" name="fluentor_existing_content_action" value="assign">
        </form>

        <form method="post" action="<?php 
    echo esc_url( admin_url( 'admin.php?page=fluentor-multilingual-settings' ) );
    ?>" id="fluentor-multilingual-settings-form">
            <?php 
    wp_nonce_field( 'fluentor_multilingual_settings_save', 'fluentor_multilingual_settings_nonce' );
    ?>
            <input type="hidden" name="fluentor_multilingual_settings_action" value="save_settings">
            <input type="hidden" name="fluentor_confirm_default_language_change" id="fluentor-confirm-default-language-change" value="0">
            <?php 
    fluentor_render_language_hidden_inputs( $settings['languages'] );
    ?>
            <div class="fluentor-layout">
                <div class="fluentor-main-content">
                    <div class="postbox fluentor-section fluentor-settings-collapsible">
                        <h2 class="hndle"><span><?php 
    esc_html_e( 'General', 'fluentor' );
    ?></span></h2>
                        <div class="inside">
                            <p>
                                <label for="fluentor-default-language"><?php 
    esc_html_e( 'Default language', 'fluentor' );
    ?></label>
                                <select id="fluentor-default-language" name="<?php 
    echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
    ?>[default_language]" data-current-default="<?php 
    echo esc_attr( $settings['default_language'] );
    ?>">
                                    <?php 
    foreach ( $settings['languages'] as $language ) {
        ?>
                                        <option value="<?php 
        echo esc_attr( $language['code'] );
        ?>" <?php 
        selected( $settings['default_language'], $language['code'] );
        ?>><?php 
        echo esc_html( trim( fluentor_get_flag_emoji( $language['flag'] ) . ' ' . fluentor_get_language_display_name( $language ) . ' (' . $language['code'] . ')' ) );
        ?></option>
                                    <?php 
    }
    ?>
                                </select>
                            </p>
                            <p class="description"><?php 
    esc_html_e( 'Changing the default language will also reassign posts currently using the old default language.', 'fluentor' );
    ?></p>
                        </div>
                    </div>

                    <div class="postbox fluentor-section fluentor-settings-collapsible">
                        <h2 class="hndle"><span><?php 
    esc_html_e( 'Existing Content Assignment', 'fluentor' );
    ?></span></h2>
                        <div class="inside">
                            <p class="description"><?php 
    esc_html_e( 'Use this tool to assign enabled posts, pages, and other enabled post types to a language.', 'fluentor' );
    ?></p>
                            <div class="fluentor-existing-content-form">
                                <table class="form-table">
                                    <tr>
                                        <th><label for="fluentor-existing-content-language"><?php 
    esc_html_e( 'Assign language', 'fluentor' );
    ?></label></th>
                                        <td>
                                            <select id="fluentor-existing-content-language" name="fluentor_existing_content_language" form="fluentor-existing-content-form">
                                                <?php 
    foreach ( $settings['languages'] as $language ) {
        ?>
                                                    <option value="<?php 
        echo esc_attr( $language['code'] );
        ?>" <?php 
        selected( $settings['default_language'], $language['code'] );
        ?>><?php 
        echo esc_html( trim( fluentor_get_flag_emoji( $language['flag'] ) . ' ' . fluentor_get_language_display_name( $language ) . ' (' . $language['code'] . ')' ) );
        ?></option>
                                                <?php 
    }
    ?>
                                            </select>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th><label for="fluentor-existing-content-mode"><?php 
    esc_html_e( 'Scope', 'fluentor' );
    ?></label></th>
                                        <td>
                                            <select id="fluentor-existing-content-mode" name="fluentor_existing_content_mode" form="fluentor-existing-content-form">
                                                <option value="missing"><?php 
    esc_html_e( 'Only content without language information', 'fluentor' );
    ?></option>
                                                <option value="default"><?php 
    esc_html_e( 'Content currently using the default language', 'fluentor' );
    ?></option>
                                                <option value="all"><?php 
    esc_html_e( 'All enabled content types', 'fluentor' );
    ?></option>
                                            </select>
                                            <p class="description"><?php 
    esc_html_e( 'This affects enabled post types only. Use “All enabled content types” carefully.', 'fluentor' );
    ?></p>
                                        </td>
                                    </tr>
                                </table>
                                <p><button type="submit" class="button button-secondary" form="fluentor-existing-content-form"><?php 
    esc_html_e( 'Assign Existing Content', 'fluentor' );
    ?></button></p>
                            </div>
                        </div>
                    </div>

                    <div class="postbox fluentor-section fluentor-settings-collapsible">
                        <h2 class="hndle"><span><?php 
    esc_html_e( 'URL Modifications', 'fluentor' );
    ?></span></h2>
                        <div class="inside">
                            <div class="fluentor-wizard-note">
                                <strong><?php 
    esc_html_e( 'How this affects your site', 'fluentor' );
    ?></strong>
                                <p><?php 
    esc_html_e( 'These settings control how language-specific URLs are built and how the plugin detects which language version a visitor is requesting.', 'fluentor' );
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
    esc_html_e( 'Language from directory name', 'fluentor' );
    ?></label><br>
                                    <label title="<?php 
    esc_attr_e( 'Useful when each language uses its own subdomain. Example: en.yoursite.com/about/', 'fluentor' );
    ?>"><input type="radio" name="<?php 
    echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
    ?>[url_mode]" value="subdomain" <?php 
    checked( $settings['url_mode'], 'subdomain' );
    ?>> <?php 
    esc_html_e( 'Language from subdomain', 'fluentor' );
    ?></label><br>
                                    <?php 
    ?>
                                </fieldset>
                            </div>
                            <?php 
    $fluentor_routing_mode = ( function_exists( 'fluentor_get_translation_tools_only_mode' ) ? fluentor_get_translation_tools_only_mode() : 'auto' );
    $fluentor_language_count = ( function_exists( 'fluentor_get_languages' ) ? count( fluentor_get_languages() ) : 1 );
    if ( $fluentor_routing_mode === 'tools_only' ) {
        $fluentor_routing_note = __( 'URL routing is off. Translation Files, language entries and AI translation keep working; language-specific URLs, redirects and hreflang do not run.', 'fluentor' );
    } elseif ( $fluentor_routing_mode === 'routing' ) {
        $fluentor_routing_note = __( 'Language-specific URLs, redirects and hreflang are active for every request, including a single-language site.', 'fluentor' );
    } elseif ( $fluentor_language_count < 2 ) {
        $fluentor_routing_note = __( 'Only one language is active, so URLs are left untouched. Routing turns on automatically as soon as you add a second language.', 'fluentor' );
    } else {
        $fluentor_routing_note = __( 'More than one language is active, so language-specific URLs, redirects and hreflang are on.', 'fluentor' );
    }
    ?>
                            <div class="fluentor-wizard-option-list">
                                <p><label><span class="fluentor-option-label-text"><?php 
    esc_html_e( 'Language routing', 'fluentor' );
    ?></span><br>
                                        <select name="<?php 
    echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
    ?>[translation_tools_only]">
                                            <option value="auto" <?php 
    selected( $fluentor_routing_mode, 'auto' );
    ?>><?php 
    esc_html_e( 'Automatic: route only when more than one language is active', 'fluentor' );
    ?></option>
                                            <option value="routing" <?php 
    selected( $fluentor_routing_mode, 'routing' );
    ?>><?php 
    esc_html_e( 'Always route languages in URLs', 'fluentor' );
    ?></option>
                                            <option value="tools_only" <?php 
    selected( $fluentor_routing_mode, 'tools_only' );
    ?>><?php 
    esc_html_e( 'Translation tools only: never change site URLs', 'fluentor' );
    ?></option>
                                        </select>
                                        <span class="dashicons dashicons-editor-help fluentor-tooltip-icon" title="<?php 
    esc_attr_e( 'Translation tools only is useful when you only translate existing strings, or when another plugin already handles multilingual URLs. It is also the safe choice on a single-language site.', 'fluentor' );
    ?>" aria-label="<?php 
    esc_attr_e( 'Help', 'fluentor' );
    ?>" tabindex="0"></span></label></p>
                                <p class="description"><?php 
    echo esc_html( $fluentor_routing_note );
    ?></p>
                            </div>
                            <?php 
    ?>
                            <div class="fluentor-wizard-example-grid">
                                <div class="fluentor-wizard-example-card">
                                    <strong><?php 
    esc_html_e( 'Directory example', 'fluentor' );
    ?></strong>
                                    <code>https://example.com/en/about/</code>
                                </div>
                                <div class="fluentor-wizard-example-card">
                                    <strong><?php 
    esc_html_e( 'Subdomain example', 'fluentor' );
    ?></strong>
                                    <code>https://en.example.com/about/</code>
                                </div>
                                <?php 
    ?>
                            </div>
                            <div class="fluentor-wizard-option-list">
                                <p><label><input type="checkbox" name="<?php 
    echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
    ?>[hide_default_language]" value="1" <?php 
    checked( $settings['hide_default_language'], 1 );
    ?>> <span class="fluentor-option-label-text"><?php 
    esc_html_e( 'Hide URL language information for default language', 'fluentor' );
    ?></span> <span class="dashicons dashicons-editor-help fluentor-tooltip-icon" title="<?php 
    esc_attr_e( 'Keeps the default language at the root URL instead of adding a language prefix, subdomain, or mapped domain variation where applicable.', 'fluentor' );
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
    esc_attr_e( 'Without this option, directory-mode URLs become /language/en/... instead of /en/...', 'fluentor' );
    ?>" aria-label="<?php 
    esc_attr_e( 'Help', 'fluentor' );
    ?>" tabindex="0"></span></label></p>
                                <p><label><input type="checkbox" name="<?php 
    echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
    ?>[front_page_uses_language_code]" value="1" <?php 
    checked( $settings['front_page_uses_language_code'], 1 );
    ?>> <span class="fluentor-option-label-text"><?php 
    esc_html_e( 'Front page URL contains the language code instead of the page slug or ID', 'fluentor' );
    ?></span> <span class="dashicons dashicons-editor-help fluentor-tooltip-icon" title="<?php 
    esc_attr_e( 'Useful when the localized homepage should live at /en/ or the language host root instead of using a translated page slug.', 'fluentor' );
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
    esc_attr_e( 'On first visit, the plugin can redirect users to the browser-preferred language version of the front page. Full-page cache may affect this behavior.', 'fluentor' );
    ?>" aria-label="<?php 
    esc_attr_e( 'Help', 'fluentor' );
    ?>" tabindex="0"></span></label></p>
                            </div>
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
                            <p class="description"><?php 
    esc_html_e( 'Directory mode now duplicates rewrite rules and request redirects. Subdomain mode localizes generated URLs, detects the active language from the host, and redirects requests into the configured structure, but still depends on your DNS and web server setup.', 'fluentor' );
    ?></p>
                        </div>
                    </div>

                    <div class="postbox fluentor-section fluentor-settings-collapsible">
                        <h2 class="hndle"><span><?php 
    esc_html_e( 'Media, Post Types, and Taxonomies', 'fluentor' );
    ?></span></h2>
                        <div class="inside">
                            <div class="fluentor-wizard-note">
                                <strong><?php 
    esc_html_e( 'What the plugin will do', 'fluentor' );
    ?></strong>
                                <p><?php 
    esc_html_e( 'Only the content types you enable here will get language assignment, translation relationships, admin language columns, and multilingual permalink handling.', 'fluentor' );
    ?></p>
                            </div>
                            <p><label><input type="checkbox" name="<?php 
    echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
    ?>[enable_media_translations]" value="1" <?php 
    checked( $settings['enable_media_translations'], 1 );
    ?>> <?php 
    esc_html_e( 'Activate languages and translations for media', 'fluentor' );
    ?></label></p>
                            <p><label><input type="checkbox" name="<?php 
    echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
    ?>[duplicate_media_on_upload]" value="1" <?php 
    checked( $settings['duplicate_media_on_upload'], 1 );
    ?>> <?php 
    esc_html_e( 'Automatically duplicate media in all languages on upload', 'fluentor' );
    ?></label></p>
                            <table class="form-table">
                                <tr>
                                    <th><?php 
    esc_html_e( 'Custom post types', 'fluentor' );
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
    esc_html_e( 'Taxonomies', 'fluentor' );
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
                        </div>
                    </div>

                    <div class="postbox fluentor-section fluentor-settings-collapsible">
                        <h2 class="hndle"><span><?php 
    esc_html_e( 'Slug Settings', 'fluentor' );
    ?></span></h2>
                        <div class="inside">
                            <p><label><input type="checkbox" name="<?php 
    echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
    ?>[share_slugs]" value="1" <?php 
    checked( $settings['share_slugs'], 1 );
    ?>> <?php 
    esc_html_e( 'Share slugs across languages', 'fluentor' );
    ?></label></p>
                            <p><label><input type="checkbox" name="<?php 
    echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
    ?>[translate_slugs]" value="1" <?php 
    checked( $settings['translate_slugs'], 1 );
    ?>> <?php 
    esc_html_e( 'Translate custom post type and taxonomy slugs', 'fluentor' );
    ?></label></p>
                        </div>
                    </div>

                    <div class="postbox fluentor-section fluentor-settings-collapsible">
                        <h2 class="hndle"><span><?php 
    esc_html_e( 'Machine Translation', 'fluentor' );
    ?></span></h2>
                        <div class="inside">
                            <div class="fluentor-ai-config-card">
                                <p class="fluentor-ai-config-intro"><?php 
    esc_html_e( 'You can connect an AI provider to use machine translation models. Choose a provider to get started.', 'fluentor' );
    ?></p>
                                <?php 
    if ( $last_provider_error ) {
        ?>
                                    <div class="notice notice-warning inline fluentor-ai-provider-notice">
                                        <p>
                                            <strong><?php 
        echo esc_html( $provider_labels[$last_provider_error['provider']] ?? ucfirst( (string) $last_provider_error['provider'] ) );
        ?>:</strong>
                                            <?php 
        echo esc_html( $last_provider_error['message'] );
        ?>
                                            <?php 
        if ( !empty( $provider_links[$last_provider_error['provider']] ) ) {
            ?>
                                                <a href="<?php 
            echo esc_url( $provider_links[$last_provider_error['provider']] );
            ?>" target="_blank" rel="noopener noreferrer"><?php 
            esc_html_e( 'Open provider settings ↗', 'fluentor' );
            ?></a>
                                            <?php 
        }
        ?>
                                        </p>
                                    </div>
                                <?php 
    }
    ?>
                                <p>
                                    <label for="fluentor-ai-provider-select" class="fluentor-ai-config-label"><?php 
    esc_html_e( 'AI provider', 'fluentor' );
    ?></label>
                                    <select id="fluentor-ai-provider-select" name="<?php 
    echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
    ?>[provider]">
                                        <?php 
    foreach ( $provider_labels as $provider_key => $provider_label ) {
        ?>
                                            <option value="<?php 
        echo esc_attr( $provider_key );
        ?>" <?php 
        selected( $settings['provider'], $provider_key );
        ?>><?php 
        echo esc_html( $provider_label );
        ?></option>
                                        <?php 
    }
    ?>
                                    </select>
                                </p>
                                <p class="fluentor-ai-provider-link-row">
                                    <a
                                        href="<?php 
    echo esc_url( $provider_links[$settings['provider']] );
    ?>"
                                        class="fluentor-ai-provider-link"
                                        id="fluentor-ai-provider-link"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        <?php 
    foreach ( $provider_links as $provider_id => $provider_link ) {
        ?>
                                        data-<?php 
        echo esc_attr( $provider_id );
        ?>="<?php 
        echo esc_url( $provider_link );
        ?>"
                                        <?php 
    }
    ?>><?php 
    esc_html_e( 'Generate your API key ↗', 'fluentor' );
    ?></a>
                                </p>
                                <div class="fluentor-ai-provider-panels">
                                    <?php 
    foreach ( $provider_definitions as $provider_id => $provider_definition ) {
        ?>
                                        <div class="fluentor-ai-provider-panel<?php 
        echo ( $settings['provider'] === $provider_id ? ' is-active' : '' );
        ?>" data-provider="<?php 
        echo esc_attr( $provider_id );
        ?>">
                                            <label for="fluentor-<?php 
        echo esc_attr( $provider_id );
        ?>-api-key" class="fluentor-ai-config-label"><?php 
        esc_html_e( 'API key', 'fluentor' );
        ?></label>
                                            <?php 
        $fluentor_provider_masked = fluentor_get_masked_secret( ( isset( $settings['provider_keys'][$provider_id] ) ? $settings['provider_keys'][$provider_id] : '' ) );
        ?>
                                            <input id="fluentor-<?php 
        echo esc_attr( $provider_id );
        ?>-api-key" type="password" class="regular-text" name="<?php 
        echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
        ?>[provider_keys][<?php 
        echo esc_attr( $provider_id );
        ?>]" value="" autocomplete="off" placeholder="<?php 
        /* translators: %s: translation provider name */
        echo ( $fluentor_provider_masked !== '' ? esc_attr__( 'Saved key — enter a new key to replace', 'fluentor' ) : esc_attr( sprintf( __( 'Paste your %s API key', 'fluentor' ), $provider_definition['label'] ) ) );
        ?>">
                                            <?php 
        if ( $fluentor_provider_masked !== '' ) {
            ?>
                                                <p class="description"><?php 
            /* translators: %s: masked saved API key */
            echo esc_html( sprintf( __( 'Saved: %s', 'fluentor' ), $fluentor_provider_masked ) );
            ?> <label style="display:inline"><input type="checkbox" name="<?php 
            echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
            ?>[remove_provider_key][<?php 
            echo esc_attr( $provider_id );
            ?>]" value="1"> <?php 
            esc_html_e( 'Remove key', 'fluentor' );
            ?></label></p>
                                            <?php 
        }
        ?>
                                            <?php 
        if ( !empty( $provider_definition['key_note'] ) ) {
            ?>
                                                <p class="description"><?php 
            echo esc_html( $provider_definition['key_note'] );
            ?></p>
                                            <?php 
        }
        ?>
                                            <?php 
        if ( !empty( $provider_definition['models'] ) ) {
            ?>
                                                <p>
                                                    <label for="fluentor-<?php 
            echo esc_attr( $provider_id );
            ?>-model" class="fluentor-ai-config-label"><?php 
            esc_html_e( 'Model', 'fluentor' );
            ?></label>
                                                    <select id="fluentor-<?php 
            echo esc_attr( $provider_id );
            ?>-model" class="fluentor-ai-model-select" name="<?php 
            echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
            ?>[provider_model][<?php 
            echo esc_attr( $provider_id );
            ?>]">
                                                        <?php 
            foreach ( $provider_definition['models'] as $fluentor_model_value => $fluentor_model_meta ) {
                ?>
                                                            <?php 
                $fluentor_model_label = ( is_array( $fluentor_model_meta ) ? ( isset( $fluentor_model_meta['label'] ) ? $fluentor_model_meta['label'] : $fluentor_model_value ) : $fluentor_model_meta );
                ?>
                                                            <?php 
                $fluentor_model_description = ( is_array( $fluentor_model_meta ) && !empty( $fluentor_model_meta['description'] ) ? (string) $fluentor_model_meta['description'] : '' );
                ?>
                                                            <option value="<?php 
                echo esc_attr( $fluentor_model_value );
                ?>" <?php 
                selected( $settings['provider_model'][$provider_id], $fluentor_model_value );
                echo ( $fluentor_model_description !== '' ? ' data-description="' . esc_attr( $fluentor_model_description ) . '"' : '' );
                ?>><?php 
                echo esc_html( $fluentor_model_label );
                ?></option>
                                                        <?php 
            }
            ?>
                                                    </select>
                                                </p>
                                                <p class="description fluentor-ai-model-description" id="fluentor-<?php 
            echo esc_attr( $provider_id );
            ?>-model-description"></p>
                                            <?php 
        }
        ?>
                                        </div>
                                    <?php 
    }
    ?>
                                </div>
                                <div class="fluentor-ai-provider-test-row">
                                    <button type="button" class="button button-secondary" id="fluentor-settings-test-key">
                                        <span class="dashicons dashicons-plugins-checked" aria-hidden="true"></span>
                                        <?php 
    esc_html_e( 'Test connection', 'fluentor' );
    ?>
                                    </button>
                                    <p id="fluentor-settings-key-test-status" class="description" aria-live="polite"></p>
                                </div>
                                <p class="description"><?php 
    esc_html_e( 'AI-generated translations may occasionally be inaccurate or misleading. Always review and verify the output.', 'fluentor' );
    ?></p>
                            </div>
                            <table class="form-table">
                                <tr>
                                    <th><?php 
    esc_html_e( 'Protected terms', 'fluentor' );
    ?></th>
                                    <td><textarea rows="5" style="width:100%;" name="<?php 
    echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
    ?>[no_translate_terms]"><?php 
    echo esc_textarea( $settings['no_translate_terms'] );
    ?></textarea>
                                        <p class="description"><?php 
    esc_html_e( 'One term per line. These values stay unchanged in translations.', 'fluentor' );
    ?></p>
                                    </td>
                                </tr>
                                <tr>
                                    <th><?php 
    esc_html_e( 'Glossary', 'fluentor' );
    ?></th>
                                    <td><textarea rows="5" style="width:100%;" name="<?php 
    echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
    ?>[glossary_entries]"><?php 
    echo esc_textarea( $settings['glossary_entries'] );
    ?></textarea>
                                        <p class="description"><?php 
    esc_html_e( 'One rule per line using source=target.', 'fluentor' );
    ?></p>
                                    </td>
                                </tr>
                                <tr>
                                    <th><?php 
    esc_html_e( 'Custom instructions', 'fluentor' );
    ?></th>
                                    <td><textarea rows="5" style="width:100%;" name="<?php 
    echo esc_attr( FLUENTOR_MULTILINGUAL_OPTION );
    ?>[custom_system_prompt]"><?php 
    echo esc_textarea( $settings['custom_system_prompt'] );
    ?></textarea></td>
                                </tr>
                            </table>
                        </div>
                    </div>

                    <?php 
    if ( function_exists( 'fluentor_get_acf_options_page_ids' ) && function_exists( 'get_field_objects' ) ) {
        ?>
                        <?php 
        $fluentor_acf_options_ids = fluentor_get_acf_options_page_ids();
        $fluentor_acf_options_languages = array_values( array_filter( fluentor_get_languages(), static function ( $fluentor_acf_language ) use($settings) {
            return $fluentor_acf_language['code'] !== $settings['default_language'];
        } ) );
        ?>
                        <?php 
        if ( !empty( $fluentor_acf_options_ids ) && !empty( $fluentor_acf_options_languages ) ) {
            ?>
                            <div class="postbox fluentor-section fluentor-settings-collapsible">
                                <h2 class="hndle"><span><?php 
            esc_html_e( 'ACF Options Pages', 'fluentor' );
            ?></span></h2>
                                <div class="inside">
                                    <p class="description"><?php 
            esc_html_e( 'Translate your ACF options pages into each target language. Translated values are stored per language and swapped in automatically on the front end.', 'fluentor' );
            ?></p>
                                    <table class="widefat striped">
                                        <thead>
                                            <tr>
                                                <th><?php 
            esc_html_e( 'Options page', 'fluentor' );
            ?></th>
                                                <th><?php 
            esc_html_e( 'Language', 'fluentor' );
            ?></th>
                                                <th><?php 
            esc_html_e( 'Status', 'fluentor' );
            ?></th>
                                                <th><?php 
            esc_html_e( 'Actions', 'fluentor' );
            ?></th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php 
            foreach ( $fluentor_acf_options_ids as $fluentor_acf_options_id ) {
                ?>
                                                <?php 
                foreach ( $fluentor_acf_options_languages as $fluentor_acf_language ) {
                    ?>
                                                    <?php 
                    $fluentor_acf_snapshot = ( function_exists( 'fluentor_get_acf_options_translation' ) ? fluentor_get_acf_options_translation( $fluentor_acf_options_id, $fluentor_acf_language['code'] ) : null );
                    ?>
                                                    <tr>
                                                        <td><code><?php 
                    echo esc_html( $fluentor_acf_options_id );
                    ?></code></td>
                                                        <td><?php 
                    echo esc_html( $fluentor_acf_language['name'] . ' (' . $fluentor_acf_language['code'] . ')' );
                    ?></td>
                                                        <?php 
                    $fluentor_acf_options_status = ( is_array( $fluentor_acf_snapshot ) && function_exists( 'fluentor_get_acf_options_translation_status' ) ? fluentor_get_acf_options_translation_status( $fluentor_acf_options_id, $fluentor_acf_language['code'] ) : (( is_array( $fluentor_acf_snapshot ) ? 'translated' : 'missing' )) );
                    ?>
                                                        <td class="fluentor-acf-options-status">
                                                            <?php 
                    if ( $fluentor_acf_options_status === 'outdated' ) {
                        ?>
                                                                <span class="fluentor-acf-options-status-outdated"><?php 
                        esc_html_e( 'Outdated — source changed, re-translate to refresh', 'fluentor' );
                        ?></span>
                                                            <?php 
                    } elseif ( is_array( $fluentor_acf_snapshot ) ) {
                        ?>
                                                                <?php 
                        /* translators: %d: number of translated option fields */
                        echo esc_html( sprintf( __( 'Translated (%d fields)', 'fluentor' ), count( $fluentor_acf_snapshot ) ) );
                        ?>
                                                            <?php 
                    } else {
                        ?>
                                                                <?php 
                        esc_html_e( 'Not translated', 'fluentor' );
                        ?>
                                                            <?php 
                    }
                    ?>
                                                        </td>
                                                        <td>
                                                            <button type="button" class="button button-secondary button-small fluentor-acf-options-translate" data-options-id="<?php 
                    echo esc_attr( $fluentor_acf_options_id );
                    ?>" data-language="<?php 
                    echo esc_attr( $fluentor_acf_language['code'] );
                    ?>"><?php 
                    esc_html_e( 'Translate', 'fluentor' );
                    ?></button>
                                                            <?php 
                    if ( is_array( $fluentor_acf_snapshot ) ) {
                        ?>
                                                                <button type="button" class="button button-link-delete button-small fluentor-acf-options-clear" data-options-id="<?php 
                        echo esc_attr( $fluentor_acf_options_id );
                        ?>" data-language="<?php 
                        echo esc_attr( $fluentor_acf_language['code'] );
                        ?>"><?php 
                        esc_html_e( 'Clear', 'fluentor' );
                        ?></button>
                                                            <?php 
                    }
                    ?>
                                                        </td>
                                                    </tr>
                                                <?php 
                }
                ?>
                                            <?php 
            }
            ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        <?php 
        }
        ?>
                    <?php 
    }
    ?>

                    <div class="postbox fluentor-section fluentor-settings-collapsible">
                        <h2 class="hndle"><span><?php 
    esc_html_e( 'Language Switcher', 'fluentor' );
    ?></span></h2>
                        <div class="inside">
                            <p><?php 
    esc_html_e( 'Shortcode for themes, blocks, and Elementor shortcode widgets:', 'fluentor' );
    ?> <code>[fluentor_language_switcher]</code></p>
                            <p><?php 
    esc_html_e( 'Elementor widget name:', 'fluentor' );
    ?> <strong><?php 
    esc_html_e( 'Language Switcher', 'fluentor' );
    ?></strong></p>
                            <p class="description"><?php 
    esc_html_e( 'Shortcode attributes: show_flags, show_names, hide_current, layout_mode, class. Layout mode supports inline, stacked, and dropdown.', 'fluentor' );
    ?></p>
                        </div>
                    </div>
                </div>
                <div class="fluentor-sidebar">
                    <div class="postbox" id="fluentor-actions-panel">
                        <h2 class="hndle"><span><?php 
    esc_html_e( 'Save Settings', 'fluentor' );
    ?></span></h2>
                        <div class="inside">
                            <?php 
    submit_button(
        __( 'Save Multilingual Settings', 'fluentor' ),
        'primary',
        'submit',
        false
    );
    ?>
                            <p><a class="button button-secondary" href="<?php 
    echo esc_url( admin_url( 'admin.php?page=fluentor-setup-wizard' ) );
    ?>"><?php 
    esc_html_e( 'Run Setup Wizard Again', 'fluentor' );
    ?></a></p>
                            <p class="description"><?php 
    esc_html_e( 'Changing URL mode or language structure flushes rewrite rules on save.', 'fluentor' );
    ?></p>
                        </div>
                    </div>
                </div>
            </div>
        </form>

        <div class="fluentor-modal-backdrop" id="fluentor-default-language-modal" hidden>
            <div class="fluentor-modal" role="dialog" aria-modal="true" aria-labelledby="fluentor-default-language-modal-title">
                <h2 id="fluentor-default-language-modal-title"><?php 
    esc_html_e( 'Confirm Default Language Change', 'fluentor' );
    ?></h2>
                <p><?php 
    esc_html_e( 'Changing the default language will reassign posts currently using the old default language to the newly selected default language.', 'fluentor' );
    ?></p>
                <p class="description"><?php 
    esc_html_e( 'This affects enabled post types only. Existing content already assigned to other languages will not be changed.', 'fluentor' );
    ?></p>
                <p class="fluentor-modal-status" id="fluentor-default-language-status" data-loading-label="<?php 
    esc_attr_e( 'Applying the default language change. Please wait...', 'fluentor' );
    ?>"></p>
                <div class="fluentor-modal-actions">
                    <button type="button" class="button button-secondary" id="fluentor-default-language-cancel"><?php 
    esc_html_e( 'Cancel', 'fluentor' );
    ?></button>
                    <button type="button" class="button button-primary" id="fluentor-default-language-confirm" data-default-label="<?php 
    esc_attr_e( 'Change Default Language', 'fluentor' );
    ?>" data-loading-label="<?php 
    esc_attr_e( 'Changing Default Language...', 'fluentor' );
    ?>"><?php 
    esc_html_e( 'Change Default Language', 'fluentor' );
    ?></button>
                </div>
            </div>
        </div>
    </div>
<?php 
    // Language-editor JS — registered as an inline script on the enqueued admin
    // script so no raw <script> tag is printed (see wp.org plugin guidelines).
    $fluentor_language_editor_js = <<<'JS'
jQuery(document).ready(function($) {
    // Locale dropdown → auto-fill Full name, Language code, Flag
    var $localeSelect = $('#fluentor-language-locale');
    var $localeCustom = $('#fluentor-language-locale-custom');
    var $nameField = $('#fluentor-language-name');
    var $codeField = $('#fluentor-language-code');
    var $flagField = $('#fluentor-language-flag');

    function applyLocaleSelection() {
        var $opt = $localeSelect.find('option:selected');
        var locale = $opt.val();
        if (locale === '' || locale === null) {
            $localeCustom.show().focus();
            return;
        }
        var prevName = $nameField.data('prev') || '';
        if ($nameField.val() === '' || $nameField.val() === prevName) {
            var autoName = $opt.data('name') || '';
            if (autoName) {
                $nameField.val(autoName).data('prev', autoName);
            }
        }
        if ($codeField.val() === '') {
            var autoCode = $opt.data('code') || '';
            if (autoCode) {
                $codeField.val(autoCode);
            }
        }
        if ($flagField.val() === '') {
            var autoFlag = $opt.data('flag') || '';
            if (autoFlag && $flagField.find('option[value="' + autoFlag + '"]').length) {
                $flagField.val(autoFlag);
            }
        }
        $localeCustom.hide();
    }

    $localeSelect.on('change', applyLocaleSelection);

    $localeCustom.on('input', function() {
        var val = $(this).val();
        var $customOpt = $localeSelect.find('option[value="' + val + '"]');
        if (!$customOpt.length && val !== '') {
            $localeSelect.append('<option value="' + val + '" selected>' + val + ' (Custom)</option>');
        } else if ($customOpt.length) {
            $localeSelect.val(val);
        }
    });

    if ($localeSelect.val()) {
        applyLocaleSelection();
    }
});
JS;
    if ( wp_script_is( 'fluentor-admin-script', 'enqueued' ) ) {
        wp_add_inline_script( 'fluentor-admin-script', $fluentor_language_editor_js, 'after' );
    }
}

// phpcs:enable WordPress.Security.NonceVerification.Recommended