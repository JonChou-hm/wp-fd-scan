<?php

/**
 * Row actions, bulk translate, meta boxes, and single-translation modal
 *
 * @package Fluentor
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- All superglobal reads in this file are read-only request-parameter access (display/routing) with no state change; nonce verification does not apply.
/**
 * Add a Translate row action to supported post list tables.
 *
 * @param array   $actions Existing actions.
 * @param WP_Post $post Post object.
 * @return array
 */
function fluentor_add_single_translation_row_action(  $actions, $post  ) {
    if ( !$post instanceof WP_Post || !current_user_can( 'edit_post', $post->ID ) || !fluentor_post_type_supports_on_the_go_translation( $post->post_type ) ) {
        return $actions;
    }
    $trigger_data = fluentor_get_single_translation_trigger_data( $post );
    $actions['fluentor_translate'] = sprintf(
        '<a href="%1$s" class="fluentor-open-translation-modal" data-post-id="%2$d" data-translation="%3$s">%4$s</a>',
        esc_url( '#' ),
        (int) $post->ID,
        esc_attr( wp_json_encode( $trigger_data ) ),
        esc_html__( 'Translate', 'fluentor' )
    );
    return $actions;
}

add_filter(
    'post_row_actions',
    'fluentor_add_single_translation_row_action',
    20,
    2
);
add_filter(
    'page_row_actions',
    'fluentor_add_single_translation_row_action',
    20,
    2
);
/**
 * Register the post edit screen translation meta box.
 *
 * @return void
 */
function fluentor_register_post_translation_meta_boxes() {
    foreach ( fluentor_get_multilingual_post_types() as $post_type ) {
        add_meta_box(
            'fluentor-post-translations',
            __( 'Translations', 'fluentor' ),
            'fluentor_render_post_translation_meta_box',
            $post_type,
            'side',
            'high'
        );
    }
}

add_action( 'add_meta_boxes', 'fluentor_register_post_translation_meta_boxes' );
/**
 * Render the post edit screen translation meta box.
 *
 * @param WP_Post $post Post object.
 * @return void
 */
function fluentor_render_post_translation_meta_box(  $post  ) {
    if ( !$post instanceof WP_Post || !current_user_can( 'edit_post', $post->ID ) ) {
        return;
    }
    if ( function_exists( 'fluentor_add_debug_log' ) ) {
        fluentor_add_debug_log( 'Rendered translation meta box on classic post screen.', 'DEBUG', [
            'post_id'   => (int) $post->ID,
            'post_type' => (string) $post->post_type,
            'language'  => fluentor_get_post_language( $post->ID ),
        ] );
    }
    $source_language = fluentor_get_post_language( $post->ID );
    $source_language_meta = fluentor_get_explicit_post_language_code( $post->ID );
    $source_language_row = fluentor_get_language( $source_language );
    $source_is_explicit = $source_language_meta !== '' && fluentor_language_exists( $source_language_meta );
    $source_label = ( $source_language_row ? trim( fluentor_get_flag_emoji( $source_language_row['flag'] ) . ' ' . (( function_exists( 'fluentor_get_language_display_name' ) ? fluentor_get_language_display_name( $source_language_row ) : $source_language_row['name'] )) . ' (' . $source_language_row['code'] . ')' ) : strtoupper( $source_language ) );
    if ( !$source_is_explicit ) {
        $source_label .= ' (' . __( 'default', 'fluentor' ) . ')';
    }
    $statuses = fluentor_get_post_translation_status_map( $post->ID );
    $trigger_data = fluentor_get_single_translation_trigger_data( $post );
    $provider = fluentor_get_translation_provider_config();
    $last_provider_error = fluentor_get_last_translation_provider_error();
    ?>
    <div class="fluentor-post-translation-panel">
        <p class="fluentor-post-translation-source">
            <strong><?php 
    esc_html_e( 'Source language:', 'fluentor' );
    ?></strong>
            <?php 
    if ( function_exists( 'fluentor_render_inline_language_control' ) ) {
        // The inline control renders and escapes its own output; changing
        // it saves the post's language immediately via AJAX.
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo fluentor_render_inline_language_control(
            'post',
            $post->ID,
            $source_language,
            $source_label,
            $source_is_explicit
        );
    } else {
        echo esc_html( $source_label );
    }
    ?>
        </p>

        <?php 
    if ( $source_language_meta === '' ) {
        ?>
            <div class="notice notice-warning inline fluentor-notice-explicit-language">
                <p><?php 
        esc_html_e( 'Assign an explicit language to this post before creating translations.', 'fluentor' );
        ?></p>
            </div>
        <?php 
    } elseif ( empty( $provider['api_key'] ) ) {
        ?>
            <div class="notice notice-warning inline">
                <p><?php 
        esc_html_e( 'Add an API key in Multilingual Settings before translating posts.', 'fluentor' );
        ?></p>
            </div>
        <?php 
    } elseif ( $last_provider_error ) {
        ?>
            <div class="notice notice-warning inline">
                <p><?php 
        echo esc_html( $last_provider_error['message'] );
        ?></p>
            </div>
        <?php 
    }
    ?>

        <?php 
    if ( !empty( $statuses ) ) {
        ?>
            <ul class="fluentor-post-translation-status-list">
                <?php 
        foreach ( $statuses as $status ) {
            ?>
                    <?php 
            $status_language_label = trim( ($status['flag_emoji'] ?? '') . ' ' . (( function_exists( 'fluentor_get_language_display_name' ) ? fluentor_get_language_display_name( $status['language'] ) : $status['language']['name'] )) . ' (' . $status['language']['code'] . ')' );
            $status_view_url = ( !empty( $status['view_link'] ) ? $status['view_link'] : (( !empty( $status['preview_link'] ) ? $status['preview_link'] : '' )) );
            ?>
                    <li class="fluentor-post-translation-status-item" data-language="<?php 
            echo esc_attr( $status['language']['code'] );
            ?>">
                        <div class="fluentor-post-translation-status-head">
                            <span class="fluentor-post-translation-language"><?php 
            echo esc_html( $status_language_label );
            ?></span>
                            <span class="fluentor-post-status fluentor-post-status-<?php 
            echo esc_attr( sanitize_html_class( $status['status'] ) );
            ?>"><?php 
            echo esc_html( $status['status_label'] );
            ?></span>
                        </div>
                        <?php 
            if ( !empty( $status['outdated'] ) ) {
                ?>
                            <p class="description"><?php 
                esc_html_e( 'Outdated: the source content changed after this translation was created.', 'fluentor' );
                ?></p>
                        <?php 
            }
            ?>
                        <?php 
            // Full rows (existing translation: plus + duplicate + edit + view + unlink)
            // spread across the entire width; partial rows stay compact.
            $status_icon_count = 2;
            if ( $status['status'] !== 'missing' ) {
                if ( !empty( $status['edit_link'] ) ) {
                    $status_icon_count++;
                }
                if ( $status_view_url !== '' ) {
                    $status_icon_count++;
                }
                $status_icon_count++;
            }
            ?>
                        <p class="fluentor-post-translation-inline-actions<?php 
            echo ( $status_icon_count >= 5 ? ' is-full' : '' );
            ?>">
                            <button
                                type="button"
                                class="fluentor-icon-button fluentor-open-translation-modal"
                                title="<?php 
            esc_attr_e( 'Translate', 'fluentor' );
            ?>"
                                aria-label="<?php 
            esc_attr_e( 'Translate', 'fluentor' );
            ?>"
                                data-post-id="<?php 
            echo esc_attr( (string) $post->ID );
            ?>"
                                data-target-language="<?php 
            echo esc_attr( $status['language']['code'] );
            ?>"
                                data-translation="<?php 
            echo esc_attr( wp_json_encode( $trigger_data ) );
            ?>"><?php 
            echo wp_kses( fluentor_get_svg_icon( 'plus' ), fluentor_get_svg_icon_allowed_html() );
            ?></button>
                            <button
                                type="button"
                                class="fluentor-icon-button fluentor-duplicate-translation"
                                title="<?php 
            esc_attr_e( 'Duplicate (translate later)', 'fluentor' );
            ?>"
                                aria-label="<?php 
            esc_attr_e( 'Duplicate (translate later)', 'fluentor' );
            ?>"
                                data-post-id="<?php 
            echo esc_attr( (string) $post->ID );
            ?>"
                                data-target-language="<?php 
            echo esc_attr( $status['language']['code'] );
            ?>"><?php 
            echo wp_kses( fluentor_get_svg_icon( 'duplicate' ), fluentor_get_svg_icon_allowed_html() );
            ?></button>
                            <?php 
            if ( $status['status'] !== 'missing' ) {
                ?>
                                <?php 
                if ( !empty( $status['edit_link'] ) ) {
                    ?>
                                    <a class="fluentor-icon-button" href="<?php 
                    echo esc_url( $status['edit_link'] );
                    ?>" title="<?php 
                    esc_attr_e( 'Edit translation', 'fluentor' );
                    ?>" aria-label="<?php 
                    esc_attr_e( 'Edit translation', 'fluentor' );
                    ?>"><?php 
                    echo wp_kses( fluentor_get_svg_icon( 'edit' ), fluentor_get_svg_icon_allowed_html() );
                    ?></a>
                                <?php 
                }
                ?>
                                <?php 
                if ( $status_view_url !== '' ) {
                    ?>
                                    <a class="fluentor-icon-button" href="<?php 
                    echo esc_url( $status_view_url );
                    ?>" target="_blank" rel="noopener noreferrer" title="<?php 
                    esc_attr_e( 'View translation', 'fluentor' );
                    ?>" aria-label="<?php 
                    esc_attr_e( 'View translation', 'fluentor' );
                    ?>"><?php 
                    echo wp_kses( fluentor_get_svg_icon( 'view' ), fluentor_get_svg_icon_allowed_html() );
                    ?></a>
                                <?php 
                }
                ?>
                                <button
                                    type="button"
                                    class="fluentor-icon-button fluentor-unlink-translation"
                                    title="<?php 
                esc_attr_e( 'Unlink translation', 'fluentor' );
                ?>"
                                    aria-label="<?php 
                esc_attr_e( 'Unlink translation', 'fluentor' );
                ?>"
                                    data-post-id="<?php 
                echo esc_attr( (string) $post->ID );
                ?>"
                                    data-target-language="<?php 
                echo esc_attr( $status['language']['code'] );
                ?>"><?php 
                echo wp_kses( fluentor_get_svg_icon( 'unlink' ), fluentor_get_svg_icon_allowed_html() );
                ?></button>
                            <?php 
            }
            ?>
                        </p>
                        <?php 
            fluentor_render_post_translation_status_links( $status );
            ?>
                    </li>
                <?php 
        }
        ?>
            </ul>
        <?php 
    } else {
        ?>
            <p class="description"><?php 
        esc_html_e( 'No target languages are available yet.', 'fluentor' );
        ?></p>
        <?php 
    }
    ?>

        <p>
            <button
                type="button"
                class="button button-primary fluentor-open-translation-modal"
                data-post-id="<?php 
    echo esc_attr( (string) $post->ID );
    ?>"
                data-translation="<?php 
    echo esc_attr( wp_json_encode( $trigger_data ) );
    ?>"><?php 
    esc_html_e( 'Translate This Post', 'fluentor' );
    ?></button>
        </p>
        <p class="description"><?php 
    esc_html_e( 'This creates or updates a translated draft sibling using the current AI provider.', 'fluentor' );
    ?></p>
    </div>
<?php 
}

/**
 * Render contextual translation notices on post list and edit screens.
 *
 * @return void
 */
function fluentor_render_single_translation_admin_notices() {
    if ( !is_admin() ) {
        return;
    }
    $notice = ( isset( $_GET['fluentor_notice'] ) ? sanitize_key( wp_unslash( $_GET['fluentor_notice'] ) ) : '' );
    if ( $notice === '' ) {
        return;
    }
    $screen = get_current_screen();
    if ( !$screen || !in_array( $screen->base, ['edit', 'post', 'upload'], true ) ) {
        return;
    }
    if ( function_exists( 'fluentor_is_elementor_runtime_request' ) && fluentor_is_elementor_runtime_request( $screen ) ) {
        return;
    }
    // Media-related notices surface on the Media Library (upload) and on the
    // attachment edit screen the translate flow redirects to after success.
    $fluentor_notice_target_id = ( isset( $_GET['target_post_id'] ) ? absint( wp_unslash( $_GET['target_post_id'] ) ) : 0 );
    $is_media_notice = $screen->base === 'upload' || $fluentor_notice_target_id > 0 && get_post_type( $fluentor_notice_target_id ) === 'attachment';
    if ( $screen->base === 'upload' && (!function_exists( 'fluentor_media_translation_ui_active' ) || !fluentor_media_translation_ui_active()) ) {
        return;
    }
    $messages = [];
    if ( $is_media_notice && $notice === 'media_translation_disabled' ) {
        $messages[] = [
            'type' => 'warning',
            'text' => __( 'Multilingual media is disabled — enable “Media translations” in Multilingual Settings.', 'fluentor' ),
        ];
    } elseif ( $is_media_notice && $notice === 'media_translation_missing_source_language' ) {
        $messages[] = [
            'type' => 'warning',
            'text' => __( 'Assign a language to this media item first (use the Language selector), then translate it.', 'fluentor' ),
        ];
    } elseif ( $is_media_notice && $notice === 'media_translation_success' ) {
        $target_language = ( isset( $_GET['target_language'] ) ? sanitize_key( wp_unslash( $_GET['target_language'] ) ) : '' );
        /* translators: %s: target language code */
        $text = sprintf( __( 'Translated media record created or updated for %s.', 'fluentor' ), strtoupper( $target_language ) );
        if ( $fluentor_notice_target_id ) {
            $edit_link = get_edit_post_link( $fluentor_notice_target_id );
            if ( $edit_link ) {
                $text .= ' <a href="' . esc_url( $edit_link ) . '">' . esc_html__( 'Open translated media', 'fluentor' ) . '</a>';
            }
        }
        $messages[] = [
            'type' => 'success',
            'text' => $text,
        ];
    } elseif ( $is_media_notice && $notice === 'media_translation_duplicate_success' ) {
        $target_language = ( isset( $_GET['target_language'] ) ? sanitize_key( wp_unslash( $_GET['target_language'] ) ) : '' );
        /* translators: %s: target language code */
        $text = sprintf( __( 'Media duplicated for %s — translate its title, caption, description, and alt text by hand when ready.', 'fluentor' ), strtoupper( $target_language ) );
        if ( $fluentor_notice_target_id ) {
            $edit_link = get_edit_post_link( $fluentor_notice_target_id );
            if ( $edit_link ) {
                $text .= ' <a href="' . esc_url( $edit_link ) . '">' . esc_html__( 'Open the media record', 'fluentor' ) . '</a>';
            }
        }
        $messages[] = [
            'type' => 'success',
            'text' => $text,
        ];
    } elseif ( $notice === 'single_translation_missing_source_language' ) {
        $messages[] = [
            'type' => 'warning',
            'text' => __( 'This post needs an explicit source language before it can be translated. Assign a language first, then try again.', 'fluentor' ),
        ];
    } elseif ( $notice === 'bulk_translation_missing_selection' ) {
        $messages[] = [
            'type' => 'warning',
            'text' => __( 'Select at least one post before using the Translate bulk action.', 'fluentor' ),
        ];
    } elseif ( $notice === 'bulk_translation_missing_source_language' ) {
        $messages[] = [
            'type' => 'warning',
            'text' => __( 'Bulk Translate only works when all selected posts already have explicit source languages assigned.', 'fluentor' ),
        ];
    } elseif ( $notice === 'bulk_translation_mixed_languages' ) {
        $messages[] = [
            'type' => 'warning',
            'text' => __( 'Bulk Translate currently supports selections from a single source language only. Split the selection by language and try again.', 'fluentor' ),
        ];
    } elseif ( $notice === 'single_translation_provider_missing' ) {
        $messages[] = [
            'type' => 'warning',
            'text' => __( 'Machine translation is not ready yet. Add an API key in Multilingual Settings and try again.', 'fluentor' ),
        ];
    } elseif ( $notice === 'single_translation_invalid_target' ) {
        $messages[] = [
            'type' => 'error',
            'text' => __( 'Select a valid target language that differs from the source language.', 'fluentor' ),
        ];
    } elseif ( $notice === 'single_translation_invalid_post' ) {
        $messages[] = [
            'type' => 'error',
            'text' => __( 'The requested post could not be found for translation.', 'fluentor' ),
        ];
    } elseif ( $notice === 'single_translation_unsupported' ) {
        $messages[] = [
            'type' => 'warning',
            'text' => __( 'This post type is not enabled for multilingual translation.', 'fluentor' ),
        ];
    } elseif ( $notice === 'single_translation_success' ) {
        $target_post_id = ( isset( $_GET['target_post_id'] ) ? absint( wp_unslash( $_GET['target_post_id'] ) ) : 0 );
        $target_language = ( isset( $_GET['target_language'] ) ? sanitize_key( wp_unslash( $_GET['target_language'] ) ) : '' );
        /* translators: %s: target language code */
        $text = sprintf( __( 'Translated draft created or updated for %s.', 'fluentor' ), strtoupper( $target_language ) );
        if ( $target_post_id ) {
            $edit_link = get_edit_post_link( $target_post_id );
            if ( $edit_link ) {
                $text .= ' <a href="' . esc_url( $edit_link ) . '">' . esc_html__( 'Open translated draft', 'fluentor' ) . '</a>';
            }
        }
        $messages[] = [
            'type' => 'success',
            'text' => $text,
        ];
    } elseif ( $notice === 'single_translation_duplicate_success' ) {
        $target_post_id = ( isset( $_GET['target_post_id'] ) ? absint( wp_unslash( $_GET['target_post_id'] ) ) : 0 );
        $target_language = ( isset( $_GET['target_language'] ) ? sanitize_key( wp_unslash( $_GET['target_language'] ) ) : '' );
        /* translators: %s: target language code */
        $text = sprintf( __( 'Duplicated for %s — translate it by hand and publish when ready.', 'fluentor' ), strtoupper( $target_language ) );
        if ( $target_post_id ) {
            $edit_link = get_edit_post_link( $target_post_id );
            if ( $edit_link ) {
                $text .= ' <a href="' . esc_url( $edit_link ) . '">' . esc_html__( 'Open the draft', 'fluentor' ) . '</a>';
            }
        }
        $messages[] = [
            'type' => 'success',
            'text' => $text,
        ];
    } elseif ( $notice === 'single_translation_failed' ) {
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Value is unslashed, decoded and sanitized via sanitize_text_field(); the sniff cannot trace rawurldecode().
        $message = ( isset( $_GET['message'] ) ? sanitize_text_field( rawurldecode( (string) wp_unslash( $_GET['message'] ) ) ) : __( 'Unknown translation error.', 'fluentor' ) );
        /* translators: %s: translation error message */
        $fluentor_failed_message = sprintf( __( 'Translation failed: %s', 'fluentor' ), esc_html( $message ) );
        $messages[] = [
            'type' => 'error',
            'text' => $fluentor_failed_message,
        ];
    }
    if ( !empty( $messages ) ) {
        fluentor_render_admin_notices( $messages );
    }
}

add_action( 'admin_notices', 'fluentor_render_single_translation_admin_notices' );
/**
 * Render the shared on-the-go translation modal and form on supported admin screens.
 *
 * @return void
 */
function fluentor_render_single_translation_modal() {
    if ( !is_admin() ) {
        return;
    }
    $screen = get_current_screen();
    if ( !$screen || !in_array( $screen->base, ['edit', 'post', 'upload'], true ) ) {
        return;
    }
    if ( function_exists( 'fluentor_is_elementor_runtime_request' ) && fluentor_is_elementor_runtime_request( $screen ) ) {
        fluentor_log_elementor_template_runtime_event( 'skip_translation_modal_render', null, [] );
        return;
    }
    // Media Library (upload): the modal is opened from the Translate row action
    // (list view) and the language panel inside the Grid details modal. Both
    // live on the same screen, which has no single post_type of its own.
    if ( $screen->base === 'upload' ) {
        if ( !function_exists( 'fluentor_media_translation_ui_active' ) || !fluentor_media_translation_ui_active() ) {
            return;
        }
        $post_type = 'attachment';
    } else {
        $post_type = '';
        if ( !empty( $screen->post_type ) ) {
            $post_type = $screen->post_type;
        } elseif ( !empty( $_GET['post_type'] ) ) {
            $post_type = sanitize_key( wp_unslash( $_GET['post_type'] ) );
        } elseif ( !empty( $_GET['post'] ) ) {
            $post_type = get_post_type( absint( wp_unslash( $_GET['post'] ) ) );
        }
        // Attachments are not enabled post types, but the modal is used from
        // their Translations meta box and edit screen when media is active.
        $media_attachment = $post_type === 'attachment' && function_exists( 'fluentor_media_translation_ui_active' ) && fluentor_media_translation_ui_active();
        if ( !$media_attachment && !fluentor_post_type_supports_on_the_go_translation( $post_type ) ) {
            return;
        }
    }
    if ( function_exists( 'fluentor_add_debug_log' ) ) {
        fluentor_add_debug_log( 'Rendered translation modal on classic post screen.', 'DEBUG', [
            'screen_id'   => (string) $screen->id,
            'screen_base' => (string) $screen->base,
            'post_type'   => (string) $post_type,
        ] );
    }
    ?>
    <div class="fluentor-modal-backdrop" id="fluentor-post-translation-modal" hidden>
        <div class="fluentor-modal" role="dialog" aria-modal="true" aria-labelledby="fluentor-post-translation-modal-title">
            <h2 id="fluentor-post-translation-modal-title"><?php 
    esc_html_e( 'Translations', 'fluentor' );
    ?></h2>
            <p class="fluentor-modal-intro" id="fluentor-post-translation-modal-intro"></p>
            <div class="fluentor-post-translation-modal-details">
                <p class="fluentor-post-translation-source-target">
                    <span class="fluentor-post-translation-direction">
                        <span class="fluentor-post-translation-flag" id="fluentor-translation-source-language-flag" aria-hidden="true"></span>
                        <span id="fluentor-translation-source-language-label"></span>
                    </span>
                    <span class="fluentor-post-translation-arrow" aria-hidden="true">→</span>
                    <label for="fluentor-modal-target-language"><strong><?php 
    esc_html_e( 'Target:', 'fluentor' );
    ?></strong></label>
                    <select id="fluentor-modal-target-language"></select>
                </p>
                <div class="fluentor-post-translation-target-status" id="fluentor-post-translation-target-status"></div>

                <section class="fluentor-post-translation-counterpart-panel" id="fluentor-post-translation-counterpart-panel" hidden>
                    <h3 id="fluentor-post-translation-counterpart-heading"><?php 
    esc_html_e( 'Already translated this post by hand?', 'fluentor' );
    ?></h3>
                    <p class="description" id="fluentor-post-translation-counterpart-intro"></p>
                    <div class="fluentor-post-translation-counterpart-current" id="fluentor-post-translation-counterpart-current" hidden>
                        <p class="description" id="fluentor-post-translation-counterpart-current-label"></p>
                        <p>
                            <button type="button" class="button button-secondary" id="fluentor-post-translation-counterpart-unlink"><?php 
    esc_html_e( 'Unlink Translation', 'fluentor' );
    ?></button>
                        </p>
                    </div>
                    <div class="fluentor-post-translation-counterpart-search-row">
                        <input type="search" id="fluentor-translation-counterpart-search" placeholder="<?php 
    esc_attr_e( 'Search by title…', 'fluentor' );
    ?>">
                        <button type="button" class="button button-secondary" id="fluentor-translation-counterpart-search-button"><?php 
    esc_html_e( 'Search Existing Posts', 'fluentor' );
    ?></button>
                    </div>
                    <div class="fluentor-post-translation-counterpart-results" id="fluentor-post-translation-counterpart-results" hidden>
                        <p class="fluentor-post-translation-counterpart-results-label" id="fluentor-post-translation-counterpart-results-label"></p>
                        <div class="fluentor-post-translation-counterpart-list" id="fluentor-post-translation-counterpart-list" role="radiogroup" aria-label="<?php 
    esc_attr_e( 'Existing posts that match your search', 'fluentor' );
    ?>"></div>
                        <p class="fluentor-post-translation-counterpart-link-row">
                            <button type="button" class="button button-secondary" id="fluentor-translation-counterpart-link-button" disabled><?php 
    esc_html_e( 'Link selected post as this translation', 'fluentor' );
    ?></button>
                        </p>
                    </div>
                    <p class="fluentor-post-translation-counterpart-status" id="fluentor-post-translation-counterpart-status"></p>
                </section>

                <div class="fluentor-post-translation-or-divider" aria-hidden="true"><span><?php 
    esc_html_e( 'or', 'fluentor' );
    ?></span></div>

                <section class="fluentor-post-translation-create" id="fluentor-post-translation-create-section">
                    <h3 id="fluentor-post-translation-create-heading"><?php 
    esc_html_e( 'No existing version, or want a fresh AI translation?', 'fluentor' );
    ?></h3>
                    <p class="description" id="fluentor-post-translation-create-intro"></p>
                </section>

                <div class="notice notice-warning inline fluentor-post-translation-warning" id="fluentor-post-translation-warning" hidden>
                    <p></p>
                </div>
            </div>
            <footer class="fluentor-modal-footer">
                <p class="fluentor-modal-status" id="fluentor-post-translation-status" aria-live="polite" data-loading-label="<?php 
    esc_attr_e( 'Creating or updating the translated draft. Please wait...', 'fluentor' );
    ?>"></p>
                <div class="fluentor-modal-actions">
                    <button type="button" class="button button-secondary" id="fluentor-post-translation-duplicate" data-loading-label="<?php 
    esc_attr_e( 'Duplicating...', 'fluentor' );
    ?>"><?php 
    esc_html_e( 'Duplicate for manual translation', 'fluentor' );
    ?></button>
                    <button type="button" class="button button-secondary" id="fluentor-post-translation-cancel"><?php 
    esc_html_e( 'Cancel', 'fluentor' );
    ?></button>
                    <button type="button" class="button button-primary" id="fluentor-post-translation-confirm" data-loading-label="<?php 
    esc_attr_e( 'Translating...', 'fluentor' );
    ?>"><?php 
    esc_html_e( 'Create draft', 'fluentor' );
    ?></button>
                </div>
                <p class="description"><?php 
    esc_html_e( 'Duplicating copies the page with its layout intact for manual translation — no AI is used.', 'fluentor' );
    ?></p>
            </footer>
        </div>
    </div>

    <form method="post" action="<?php 
    echo esc_url( admin_url( 'admin.php' ) );
    ?>" id="fluentor-single-translation-form" hidden>
        <?php 
    wp_nonce_field( 'fluentor_single_translation', 'fluentor_single_translation_nonce' );
    ?>
        <input type="hidden" name="fluentor_single_translation_action" value="translate_post">
        <input type="hidden" name="fluentor_source_post_id" id="fluentor-single-translation-post-id" value="">
        <input type="hidden" name="fluentor_target_language" id="fluentor-single-translation-target-language" value="">
        <input type="hidden" name="fluentor_redirect_url" id="fluentor-single-translation-redirect-url" value="<?php 
    echo esc_attr( fluentor_get_single_translation_redirect_url( ( isset( $_GET['post'] ) ? absint( wp_unslash( $_GET['post'] ) ) : 0 ) ) );
    ?>">
    </form>
<?php 
}

add_action( 'admin_footer', 'fluentor_render_single_translation_modal' );
// phpcs:enable WordPress.Security.NonceVerification.Recommended