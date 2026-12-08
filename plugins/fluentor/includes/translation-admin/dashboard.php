<?php

/**
 * Fluentor dashboard page (plugin home).
 *
 * Answers "what now?" after the setup wizard: shows the site's multilingual
 * status at a glance, an ordered set of next steps, and the tools the user has
 * at their disposal.
 *
 * @package Fluentor
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only request-parameter access for notice display; no state change.
/**
 * Compute lightweight, page-load dashboard stats.
 *
 * @param array $settings Multilingual settings.
 * @return array
 */
function fluentor_get_dashboard_stats(  array $settings  ) {
    $default_language = ( isset( $settings['default_language'] ) ? sanitize_key( (string) $settings['default_language'] ) : '' );
    $default_language_name = '';
    if ( isset( $settings['languages'] ) && is_array( $settings['languages'] ) ) {
        foreach ( $settings['languages'] as $language ) {
            if ( isset( $language['code'] ) && $language['code'] === $default_language ) {
                $default_language_name = ( isset( $language['name'] ) ? (string) $language['name'] : $default_language_name );
                break;
            }
        }
    }
    $candidates = ( function_exists( 'fluentor_get_translation_candidates' ) ? fluentor_get_translation_candidates( $default_language ) : [] );
    $candidates = ( is_array( $candidates ) ? array_values( array_filter( $candidates, static function ( $item ) {
        return $item instanceof WP_Post || is_scalar( $item ) && (int) $item > 0;
    } ) ) : [] );
    $translated_count = 0;
    if ( function_exists( 'fluentor_get_post_translations' ) ) {
        foreach ( $candidates as $candidate ) {
            $post_id = ( $candidate instanceof WP_Post ? (int) $candidate->ID : (int) $candidate );
            if ( $post_id <= 0 ) {
                continue;
            }
            if ( count( fluentor_get_post_translations( $post_id, true ) ) > 1 ) {
                $translated_count++;
            }
        }
    }
    $source_count = count( $candidates );
    $coverage = ( $source_count > 0 ? (int) round( $translated_count / $source_count * 100 ) : 0 );
    return [
        'languages'             => count( ( isset( $settings['languages'] ) && is_array( $settings['languages'] ) ? $settings['languages'] : [] ) ),
        'default_language'      => $default_language,
        'default_language_name' => $default_language_name,
        'post_types'            => count( ( function_exists( 'fluentor_get_multilingual_post_types' ) ? (array) fluentor_get_multilingual_post_types() : [] ) ),
        'source_posts'          => $source_count,
        'translated_posts'      => $translated_count,
        'untranslated_posts'    => max( 0, $source_count - $translated_count ),
        'coverage_percent'      => $coverage,
    ];
}

/**
 * Return a readable label for a language code, with its flag when available.
 *
 * @param string $language_code Language code.
 * @return string
 */
function fluentor_get_language_label_for_activity(  $language_code  ) {
    $language_code = sanitize_key( (string) $language_code );
    if ( $language_code === '' ) {
        return '';
    }
    if ( !function_exists( 'fluentor_get_language' ) ) {
        return strtoupper( $language_code );
    }
    $language = fluentor_get_language( $language_code );
    if ( !is_array( $language ) ) {
        return strtoupper( $language_code );
    }
    $name = ( function_exists( 'fluentor_get_language_display_name' ) ? (string) fluentor_get_language_display_name( $language ) : (( isset( $language['name'] ) ? (string) $language['name'] : '' )) );
    $flag = ( !empty( $language['flag'] ) && function_exists( 'fluentor_get_flag_emoji' ) ? fluentor_get_flag_emoji( (string) $language['flag'] ) : '' );
    $label = trim( $flag . ' ' . $name . ' (' . $language_code . ')' );
    return ( $label !== '' ? $label : strtoupper( $language_code ) );
}

/**
 * Build view rows for the dashboard's recent translation activity table.
 *
 * The job table stores post IDs, so each row is resolved into the content that
 * was translated (title, edit link, translated sibling), the language pair and
 * the outcome, which is what makes the list readable at a glance.
 *
 * @param array $jobs Job rows.
 * @return array
 */
function fluentor_get_recent_translation_activity_rows(  array $jobs  ) {
    $rows = [];
    foreach ( $jobs as $job ) {
        if ( !is_array( $job ) ) {
            continue;
        }
        $source_post_id = ( isset( $job['source_post_id'] ) ? (int) $job['source_post_id'] : 0 );
        $target_post_id = ( isset( $job['target_post_id'] ) ? (int) $job['target_post_id'] : 0 );
        $source_post = ( $source_post_id > 0 ? get_post( $source_post_id ) : null );
        $target_post = ( $target_post_id > 0 ? get_post( $target_post_id ) : null );
        $diff_summary = [];
        if ( !empty( $job['diff_summary'] ) ) {
            $decoded_summary = json_decode( (string) $job['diff_summary'], true );
            if ( is_array( $decoded_summary ) ) {
                $diff_summary = $decoded_summary;
            }
        }
        $source_language = ( isset( $job['source_language'] ) ? sanitize_key( (string) $job['source_language'] ) : '' );
        $target_language = ( isset( $job['target_language'] ) ? sanitize_key( (string) $job['target_language'] ) : '' );
        $rows[] = [
            'source_post_id'        => $source_post_id,
            'source_title'          => ( $source_post instanceof WP_Post ? (string) get_the_title( $source_post ) : '' ),
            'source_edit_link'      => ( $source_post instanceof WP_Post ? (string) get_edit_post_link( $source_post->ID, 'raw' ) : '' ),
            'source_missing'        => $source_post_id > 0 && !$source_post instanceof WP_Post,
            'source_language_label' => fluentor_get_language_label_for_activity( $source_language ),
            'target_post_id'        => $target_post_id,
            'target_title'          => ( $target_post instanceof WP_Post ? (string) get_the_title( $target_post ) : '' ),
            'target_edit_link'      => ( $target_post instanceof WP_Post ? (string) get_edit_post_link( $target_post->ID, 'raw' ) : '' ),
            'target_missing'        => $target_post_id > 0 && !$target_post instanceof WP_Post,
            'target_language_label' => fluentor_get_language_label_for_activity( $target_language ),
            'target_status'         => ( $target_post instanceof WP_Post ? (string) $target_post->post_status : '' ),
            'provider'              => ( isset( $job['provider'] ) ? sanitize_key( (string) $job['provider'] ) : '' ),
            'status'                => ( isset( $job['status'] ) ? sanitize_key( (string) $job['status'] ) : '' ),
            'changes'               => ( isset( $diff_summary['total_diff_count'] ) ? (int) $diff_summary['total_diff_count'] : 0 ),
            'error_message'         => ( isset( $job['error_message'] ) ? (string) $job['error_message'] : '' ),
            'created_at'            => ( isset( $job['created_at'] ) ? (string) $job['created_at'] : '' ),
        ];
    }
    return $rows;
}

/**
 * Render the Fluentor dashboard page.
 *
 * @return void
 */
function fluentor_render_dashboard_page() {
    if ( !current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'fluentor' ) );
    }
    $settings = fluentor_get_multilingual_settings();
    $stats = fluentor_get_dashboard_stats( $settings );
    $provider_ready = ( function_exists( 'fluentor_is_translation_provider_ready' ) ? fluentor_is_translation_provider_ready() : false );
    $provider_config = ( function_exists( 'fluentor_get_translation_provider_config' ) ? fluentor_get_translation_provider_config() : [] );
    $provider_config = ( is_array( $provider_config ) ? $provider_config : [] );
    $provider = ( isset( $provider_config['provider'] ) ? sanitize_key( (string) $provider_config['provider'] ) : 'deepl' );
    $provider_name = ucfirst( $provider );
    if ( function_exists( 'fluentor_get_translation_provider' ) ) {
        $provider_entry = fluentor_get_translation_provider( $provider );
        if ( $provider_entry && !empty( $provider_entry['label'] ) ) {
            $provider_name = (string) $provider_entry['label'];
        }
    }
    $provider_has_key = !empty( $provider_config['api_key'] );
    $recent_jobs = ( function_exists( 'fluentor_get_recent_translation_jobs' ) ? fluentor_get_recent_translation_jobs( 8 ) : [] );
    $recent_jobs = ( is_array( $recent_jobs ) ? $recent_jobs : [] );
    $activity_rows = ( function_exists( 'fluentor_get_recent_translation_activity_rows' ) ? fluentor_get_recent_translation_activity_rows( $recent_jobs ) : [] );
    $activity_rows = ( is_array( $activity_rows ) ? $activity_rows : [] );
    $usage_report = ( function_exists( 'fluentor_get_provider_usage_report' ) ? fluentor_get_provider_usage_report() : [] );
    $usage_report = ( is_array( $usage_report ) ? $usage_report : [] );
    $messages = [];
    $notice = ( isset( $_GET['fluentor_notice'] ) ? sanitize_key( wp_unslash( $_GET['fluentor_notice'] ) ) : '' );
    if ( $notice === 'wizard_complete' ) {
        $messages[] = [
            'type' => 'success',
            'text' => __( 'Your multilingual foundation is ready. Here’s what to do next — start by translating your content.', 'fluentor' ),
        ];
    }
    $translation_page_url = admin_url( 'admin.php?page=' . (( function_exists( 'fluentor_get_translation_page_slug' ) ? fluentor_get_translation_page_slug() : 'fluentor-ai-translation' )) );
    $settings_page_url = admin_url( 'admin.php?page=' . (( function_exists( 'fluentor_get_multilingual_settings_page_slug' ) ? fluentor_get_multilingual_settings_page_slug() : 'fluentor-multilingual-settings' )) );
    $translation_files_url = admin_url( 'admin.php?page=fluentor-translation-files' );
    ?>
    <div class="wrap fluentor-wrap fluentor-dashboard-wrap">
        <h1><?php 
    esc_html_e( 'Fluentor Dashboard', 'fluentor' );
    ?></h1>
        <?php 
    fluentor_render_admin_notices( $messages );
    ?>
        <p class="fluentor-dashboard-intro">
            <?php 
    esc_html_e( 'Your multilingual foundation is set up. This page shows where things stand and what to do next.', 'fluentor' );
    ?>
        </p>

        <?php 
    // Persistent Fluentor Pro upsell card (free build only). Renders the
    // card when an upgrade URL is configured, an admin-only setup note while
    // it isn't, and nothing on paid installs. See fluentor_render_pro_upsell_card().
    fluentor_render_pro_upsell_card( 'dashboard' );
    ?>

        <div class="fluentor-dashboard-metrics">
            <div class="fluentor-dashboard-metric">
                <span class="fluentor-bridge-metric-label"><?php 
    esc_html_e( 'Languages', 'fluentor' );
    ?></span>
                <strong><?php 
    echo esc_html( number_format_i18n( $stats['languages'] ) );
    ?></strong>
                <span class="fluentor-dashboard-metric-note">
                    <?php 
    /* translators: 1: default language name, 2: language code */
    echo esc_html( sprintf( __( 'Default: %1$s (%2$s)', 'fluentor' ), $stats['default_language_name'], strtoupper( $stats['default_language'] ) ) );
    ?>
                </span>
            </div>
            <div class="fluentor-dashboard-metric">
                <span class="fluentor-bridge-metric-label"><?php 
    esc_html_e( 'Translatable posts', 'fluentor' );
    ?></span>
                <strong><?php 
    echo esc_html( number_format_i18n( $stats['source_posts'] ) );
    ?></strong>
                <span class="fluentor-dashboard-metric-note"><?php 
    /* translators: %d: number of content types */
    echo esc_html( sprintf( __( 'Across %d content type(s)', 'fluentor' ), $stats['post_types'] ) );
    ?></span>
            </div>
            <div class="fluentor-dashboard-metric">
                <span class="fluentor-bridge-metric-label"><?php 
    esc_html_e( 'Translated posts', 'fluentor' );
    ?></span>
                <strong><?php 
    echo esc_html( number_format_i18n( $stats['translated_posts'] ) );
    ?> <small><?php 
    echo esc_html( $stats['coverage_percent'] . '%' );
    ?></small></strong>
                <span class="fluentor-dashboard-metric-note"><?php 
    /* translators: %d: number of posts still needing a translation */
    echo esc_html( sprintf( __( '%d still need a translation', 'fluentor' ), $stats['untranslated_posts'] ) );
    ?></span>
            </div>
            <div class="fluentor-dashboard-metric">
                <span class="fluentor-bridge-metric-label"><?php 
    esc_html_e( 'Translation provider', 'fluentor' );
    ?></span>
                <strong><?php 
    echo esc_html( $provider_name );
    ?></strong>
                <span class="fluentor-dashboard-metric-note">
                    <?php 
    echo ( $provider_ready && $provider_has_key ? esc_html__( 'Connected', 'fluentor' ) : esc_html__( 'No API key yet', 'fluentor' ) );
    ?>
                </span>
            </div>
        </div>

        <div class="postbox fluentor-section">
            <h2 class="hndle"><span><?php 
    esc_html_e( 'What should I do next?', 'fluentor' );
    ?></span></h2>
            <div class="inside">
                <ol class="fluentor-dashboard-steps">
                    <?php 
    if ( !$provider_ready || !$provider_has_key ) {
        ?>
                        <li>
                            <strong><?php 
        esc_html_e( 'Connect a translation provider', 'fluentor' );
        ?></strong>
                            <p><?php 
        /* translators: %s: translation provider name */
        echo esc_html( sprintf( __( 'Fluentor uses %s (or another provider) to translate your content. Add an API key to get started.', 'fluentor' ), $provider_name ) );
        ?></p>
                            <p class="fluentor-dashboard-step-actions"><a class="button button-primary" href="<?php 
        echo esc_url( $settings_page_url );
        ?>"><?php 
        esc_html_e( 'Add API key', 'fluentor' );
        ?></a></p>
                        </li>
                    <?php 
    }
    ?>
                    <?php 
    ?>
                    <li>
                        <strong><?php 
    esc_html_e( 'Polish theme and plugin text', 'fluentor' );
    ?></strong>
                        <p><?php 
    esc_html_e( 'Translate the menus, buttons, and labels from your theme, plugins, and WordPress itself.', 'fluentor' );
    ?></p>
                        <p class="fluentor-dashboard-step-actions"><a class="button button-secondary" href="<?php 
    echo esc_url( $translation_files_url );
    ?>"><?php 
    esc_html_e( 'Open Translation Files', 'fluentor' );
    ?></a></p>
                    </li>
                    <li>
                        <strong><?php 
    esc_html_e( 'Fine-tune your setup', 'fluentor' );
    ?></strong>
                        <p><?php 
    esc_html_e( 'Adjust URL behavior, post types, the language switcher, and provider options whenever you like.', 'fluentor' );
    ?></p>
                        <p class="fluentor-dashboard-step-actions"><a class="button button-secondary" href="<?php 
    echo esc_url( $settings_page_url );
    ?>"><?php 
    esc_html_e( 'Multilingual Settings', 'fluentor' );
    ?></a></p>
                    </li>
                </ol>
            </div>
        </div>

        <div class="postbox fluentor-section">
            <h2 class="hndle"><span><?php 
    esc_html_e( 'Your tools', 'fluentor' );
    ?></span></h2>
            <div class="inside">
                <div class="fluentor-dashboard-tools">
                    <?php 
    ?>
                    <div class="fluentor-dashboard-tool">
                        <strong><?php 
    esc_html_e( 'Translation Files', 'fluentor' );
    ?></strong>
                        <p><?php 
    esc_html_e( 'Edit, compile, and import translation files for your theme, plugins, and WordPress core.', 'fluentor' );
    ?></p>
                        <a class="button button-secondary" href="<?php 
    echo esc_url( $translation_files_url );
    ?>"><?php 
    esc_html_e( 'Open Translation Files', 'fluentor' );
    ?></a>
                    </div>
                    <div class="fluentor-dashboard-tool">
                        <strong><?php 
    esc_html_e( 'Multilingual Settings', 'fluentor' );
    ?></strong>
                        <p><?php 
    esc_html_e( 'Manage languages, URL modes, enabled content types, and the language switcher.', 'fluentor' );
    ?></p>
                        <a class="button button-secondary" href="<?php 
    echo esc_url( $settings_page_url );
    ?>"><?php 
    esc_html_e( 'Open Settings', 'fluentor' );
    ?></a>
                    </div>
                    <div class="fluentor-dashboard-tool">
                        <strong><?php 
    esc_html_e( 'Language Switcher', 'fluentor' );
    ?></strong>
                        <p><?php 
    esc_html_e( 'Show a language switcher on the front end.', 'fluentor' );
    ?> <code>[fluentor_language_switcher]</code></p>
                        <p class="description"><?php 
    esc_html_e( 'Or use the dedicated Elementor widget.', 'fluentor' );
    ?></p>
                    </div>
                </div>
            </div>
        </div>

        <?php 
    if ( !empty( $activity_rows ) ) {
        ?>
            <?php 
        $provider_labels = [];
        if ( function_exists( 'fluentor_get_registered_translation_providers' ) ) {
            foreach ( fluentor_get_registered_translation_providers() as $provider_id => $provider_definition ) {
                $provider_labels[$provider_id] = ( isset( $provider_definition['label'] ) ? (string) $provider_definition['label'] : ucfirst( (string) $provider_id ) );
            }
        }
        ?>
            <div class="postbox fluentor-section">
                <h2 class="hndle"><span><?php 
        esc_html_e( 'Recent translation activity', 'fluentor' );
        ?></span></h2>
                <div class="inside">
                    <table class="widefat striped">
                        <thead>
                            <tr>
                                <th><?php 
        esc_html_e( 'Content', 'fluentor' );
        ?></th>
                                <th><?php 
        esc_html_e( 'Languages', 'fluentor' );
        ?></th>
                                <th><?php 
        esc_html_e( 'Provider', 'fluentor' );
        ?></th>
                                <th><?php 
        esc_html_e( 'Result', 'fluentor' );
        ?></th>
                                <th><?php 
        esc_html_e( 'Date', 'fluentor' );
        ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
        foreach ( $activity_rows as $row ) {
            ?>
                                <tr>
                                    <td>
                                        <?php 
            $source_label = ( $row['source_title'] !== '' ? $row['source_title'] : sprintf( 
                /* translators: %d: post ID */
                __( '(no title) #%d', 'fluentor' ),
                (int) $row['source_post_id']
             ) );
            ?>
                                        <?php 
            if ( $row['source_edit_link'] !== '' ) {
                ?>
                                            <strong><a href="<?php 
                echo esc_url( $row['source_edit_link'] );
                ?>"><?php 
                echo esc_html( $source_label );
                ?></a></strong>
                                        <?php 
            } else {
                ?>
                                            <strong><?php 
                echo esc_html( $source_label );
                ?></strong>
                                            <?php 
                if ( $row['source_missing'] ) {
                    ?>
                                                <span class="description"><?php 
                    esc_html_e( '(no longer exists)', 'fluentor' );
                    ?></span>
                                            <?php 
                }
                ?>
                                        <?php 
            }
            ?>

                                        <?php 
            if ( (int) $row['target_post_id'] > 0 ) {
                ?>
                                            <br />
                                            <span class="description">
                                                <?php 
                echo esc_html__( 'into', 'fluentor' );
                ?>
                                                <?php 
                $target_label = ( $row['target_title'] !== '' ? $row['target_title'] : sprintf( 
                    /* translators: %d: post ID */
                    __( '(no title) #%d', 'fluentor' ),
                    (int) $row['target_post_id']
                 ) );
                ?>
                                                <?php 
                if ( $row['target_edit_link'] !== '' ) {
                    ?>
                                                    <a href="<?php 
                    echo esc_url( $row['target_edit_link'] );
                    ?>"><?php 
                    echo esc_html( $target_label );
                    ?></a>
                                                <?php 
                } else {
                    ?>
                                                    <?php 
                    echo esc_html( $target_label );
                    ?>
                                                    <?php 
                    if ( $row['target_missing'] ) {
                        ?>
                                                        <?php 
                        esc_html_e( '(no longer exists)', 'fluentor' );
                        ?>
                                                    <?php 
                    }
                    ?>
                                                <?php 
                }
                ?>
                                                <?php 
                if ( $row['target_status'] !== '' && function_exists( 'fluentor_get_post_status_label' ) ) {
                    ?>
                                                    · <?php 
                    echo esc_html( fluentor_get_post_status_label( $row['target_status'] ) );
                    ?>
                                                <?php 
                }
                ?>
                                            </span>
                                        <?php 
            }
            ?>
                                    </td>
                                    <td>
                                        <?php 
            echo esc_html( $row['source_language_label'] );
            ?>
                                        <?php 
            if ( $row['target_language_label'] !== '' ) {
                ?>
                                            <br /><span class="description"><?php 
                echo esc_html__( 'to', 'fluentor' );
                ?> <?php 
                echo esc_html( $row['target_language_label'] );
                ?></span>
                                        <?php 
            }
            ?>
                                    </td>
                                    <td>
                                        <?php 
            $row_provider = (string) $row['provider'];
            echo esc_html( ( $row_provider !== '' && isset( $provider_labels[$row_provider] ) ? $provider_labels[$row_provider] : ucfirst( $row_provider ) ) );
            ?>
                                    </td>
                                    <td>
                                        <span class="fluentor-job-status is-<?php 
            echo esc_attr( $row['status'] );
            ?>">
                                            <?php 
            echo esc_html( ucfirst( $row['status'] ) );
            ?>
                                        </span>
                                        <?php 
            if ( $row['status'] === 'completed' && (int) $row['changes'] > 0 ) {
                ?>
                                            <br /><span class="description">
                                                <?php 
                echo esc_html( sprintf( 
                    /* translators: %s: number of changed fields */
                    _n(
                        '%s change',
                        '%s changes',
                        (int) $row['changes'],
                        'fluentor'
                    ),
                    number_format_i18n( (int) $row['changes'] )
                 ) );
                ?>
                                            </span>
                                        <?php 
            } elseif ( $row['error_message'] !== '' ) {
                ?>
                                            <br /><span class="description"><?php 
                echo esc_html( wp_trim_words( $row['error_message'], 14 ) );
                ?></span>
                                        <?php 
            }
            ?>
                                    </td>
                                    <td>
                                        <?php 
            if ( $row['created_at'] !== '' ) {
                echo esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $row['created_at'] ) );
            }
            ?>
                                    </td>
                                </tr>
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
    if ( !empty( $usage_report ) ) {
        ?>
            <div class="postbox fluentor-section">
                <h2 class="hndle"><span><?php 
        esc_html_e( 'Provider usage', 'fluentor' );
        ?></span></h2>
                <div class="inside">
                    <p class="description fluentor-usage-intro"><?php 
        esc_html_e( 'Reported figures come from the provider’s own API. Providers that do not expose usage are only listed with what Fluentor has tracked for this site.', 'fluentor' );
        ?></p>
                    <?php 
        foreach ( $usage_report as $usage_row ) {
            ?>
                        <?php 
            $usage_row = ( is_array( $usage_row ) ? $usage_row : [] );
            $tracked = ( isset( $usage_row['tracked'] ) && is_array( $usage_row['tracked'] ) ? $usage_row['tracked'] : [] );
            $cost = ( isset( $usage_row['cost'] ) && is_array( $usage_row['cost'] ) ? $usage_row['cost'] : null );
            $metric_label = ( isset( $usage_row['metric_label'] ) ? (string) $usage_row['metric_label'] : '' );
            $used = ( isset( $usage_row['used'] ) ? (float) $usage_row['used'] : 0.0 );
            $limit = ( isset( $usage_row['limit'] ) ? (float) $usage_row['limit'] : 0.0 );
            $percent = ( $limit > 0 ? min( 100, (int) round( $used / $limit * 100 ) ) : 0 );
            ?>
                        <div class="fluentor-usage-provider">
                            <p class="fluentor-usage-head">
                                <strong><?php 
            echo esc_html( ( isset( $usage_row['label'] ) ? (string) $usage_row['label'] : '' ) );
            ?></strong>
                                <?php 
            if ( !empty( $usage_row['is_active'] ) ) {
                ?>
                                    <span class="fluentor-usage-badge"><?php 
                esc_html_e( 'Active provider', 'fluentor' );
                ?></span>
                                <?php 
            }
            ?>
                                <?php 
            if ( !empty( $usage_row['message'] ) ) {
                ?>
                                    <span class="description"><?php 
                echo esc_html( (string) $usage_row['message'] );
                ?></span>
                                <?php 
            }
            ?>
                            </p>

                            <?php 
            if ( !empty( $usage_row['available'] ) ) {
                ?>
                                <?php 
                if ( $limit > 0 ) {
                    ?>
                                    <div class="fluentor-progress" style="height:8px;">
                                        <div class="fluentor-progress-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php 
                    echo esc_attr( $percent );
                    ?>" style="width:<?php 
                    echo esc_attr( $percent );
                    ?>%"></div>
                                    </div>
                                <?php 
                }
                ?>
                                <p class="fluentor-usage-metric">
                                    <?php 
                if ( $limit > 0 ) {
                    printf(
                        /* translators: 1: used amount, 2: limit amount, 3: metric label */
                        esc_html__( '%1$s of %2$s %3$s used', 'fluentor' ),
                        esc_html( number_format_i18n( $used ) ),
                        esc_html( number_format_i18n( $limit ) ),
                        esc_html( $metric_label )
                    );
                } else {
                    printf( 
                        /* translators: 1: used amount, 2: metric label */
                        esc_html__( '%1$s %2$s used', 'fluentor' ),
                        esc_html( number_format_i18n( $used ) ),
                        esc_html( $metric_label )
                     );
                }
                if ( $limit > 0 && isset( $usage_row['remaining'] ) && $usage_row['remaining'] !== null ) {
                    echo ' · ' . esc_html( sprintf( 
                        /* translators: %s: remaining amount */
                        __( '%s remaining', 'fluentor' ),
                        number_format_i18n( (float) $usage_row['remaining'] )
                     ) );
                }
                if ( !empty( $usage_row['period'] ) ) {
                    echo ' ' . esc_html( sprintf( 
                        /* translators: %s: period description */
                        __( '(%s)', 'fluentor' ),
                        (string) $usage_row['period']
                     ) );
                }
                ?>
                                </p>
                                <?php 
                if ( !empty( $usage_row['details'] ) && is_array( $usage_row['details'] ) ) {
                    ?>
                                    <?php 
                    foreach ( $usage_row['details'] as $usage_detail ) {
                        ?>
                                        <p class="description fluentor-usage-detail"><?php 
                        echo esc_html( (string) $usage_detail );
                        ?></p>
                                    <?php 
                    }
                    ?>
                                <?php 
                }
                ?>
                                <?php 
                if ( !empty( $usage_row['usage_url'] ) ) {
                    ?>
                                    <p class="fluentor-usage-links">
                                        <a href="<?php 
                    echo esc_url( (string) $usage_row['usage_url'] );
                    ?>" target="_blank" rel="noopener noreferrer"><?php 
                    esc_html_e( 'Open the provider usage page', 'fluentor' );
                    ?></a>
                                    </p>
                                <?php 
                }
                ?>
                            <?php 
            }
            ?>

                            <?php 
            if ( !empty( $tracked['requests'] ) ) {
                ?>
                                <p class="fluentor-usage-tracked">
                                    <?php 
                $tracked_parts = [sprintf( 
                    /* translators: %s: number of translation requests */
                    _n(
                        '%s request',
                        '%s requests',
                        (int) $tracked['requests'],
                        'fluentor'
                    ),
                    number_format_i18n( (int) $tracked['requests'] )
                 ), sprintf( 
                    /* translators: %s: number of characters */
                    __( '%s characters sent', 'fluentor' ),
                    number_format_i18n( (int) $tracked['characters'] )
                 )];
                if ( (int) $tracked['total_tokens'] > 0 ) {
                    $tracked_parts[] = sprintf( 
                        /* translators: %s: number of tokens */
                        __( '%s tokens', 'fluentor' ),
                        number_format_i18n( (int) $tracked['total_tokens'] )
                     );
                }
                echo esc_html( sprintf( 
                    /* translators: 1: comma separated usage totals, 2: period such as 2026-10 */
                    __( 'Fluentor-tracked for %2$s: %1$s', 'fluentor' ),
                    implode( ', ', $tracked_parts ),
                    (string) $tracked['period']
                 ) );
                ?>
                                    <?php 
                if ( is_array( $cost ) && !empty( $cost['formatted'] ) ) {
                    ?>
                                        <br />
                                        <?php 
                    echo esc_html( sprintf( 
                        /* translators: %s: estimated cost with currency */
                        __( 'Estimated cost from your configured rates: %s', 'fluentor' ),
                        (string) $cost['formatted']
                     ) );
                    ?>
                                    <?php 
                }
                ?>
                                </p>
                            <?php 
            }
            ?>
                        </div>
                    <?php 
        }
        ?>
                    <p class="fluentor-usage-refresh">
                        <a class="button button-secondary" href="<?php 
        echo esc_url( wp_nonce_url( add_query_arg( 'fluentor_refresh_usage', '1' ), 'fluentor_refresh_provider_usage' ) );
        ?>"><?php 
        esc_html_e( 'Refresh usage', 'fluentor' );
        ?></a>
                    </p>
                </div>
            </div>
        <?php 
    }
    ?>
    </div>
<?php 
}

// phpcs:enable WordPress.Security.NonceVerification.Recommended