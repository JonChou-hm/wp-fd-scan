<?php

if ( ! defined( 'ABSPATH' ) ) exit;

class UMEF_ExportPage {

    public static function render() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $roles = wp_roles()->roles;
        $mapper = new UMEF_FieldMapper();
        $meta_keys = $mapper->get_all_meta_keys();
        $core_columns = UMEF_FieldMapper::get_core_columns();
        $exportable_columns = $mapper->get_exportable_columns();
        $templates = get_option( 'umef_templates', [] );
        if ( ! is_array( $templates ) ) {
            $templates = [];
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $active_template_key = isset( $_GET['template'] ) ? sanitize_text_field( wp_unslash( $_GET['template'] ) ) : '';
        $active_template = [];
        if ( ! empty( $active_template_key ) && isset( $templates[ $active_template_key ] ) ) {
            $active_template = $templates[ $active_template_key ]['config'] ?? [];
        }

        $raw_selected_columns = isset( $active_template['columns'] ) && is_array( $active_template['columns'] )
            ? array_values( array_unique( array_map( 'sanitize_text_field', $active_template['columns'] ) ) )
            : [];
        // By default select a few basic columns
        $selected_columns = empty( $raw_selected_columns ) ? ['id', 'user_login', 'user_email'] : $raw_selected_columns;

        $selected_role = $active_template['role'] ?? '';
        $selected_status = sanitize_key( (string) ( $active_template['status'] ?? '' ) );
        if ( $selected_status === 'pending' ) {
            $selected_status = 'awaiting_admin_review';
        } elseif ( $selected_status === 'checkmail' ) {
            $selected_status = 'awaiting_email_confirmation';
        }
        $selected_date_range = $active_template['date_range'] ?? 'all';
        $selected_date_from = $active_template['date_from'] ?? '';
        $selected_date_to = $active_template['date_to'] ?? '';

        $dropped_preset_columns = [];
        if ( ! empty( $raw_selected_columns ) && ! empty( $active_template_key ) ) {
            $dropped_preset_columns = array_values( array_diff( $raw_selected_columns, $exportable_columns ) );
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $notice = isset( $_GET['umef_notice'] ) ? sanitize_key( $_GET['umef_notice'] ) : '';
        $initial_column_count = count( array_intersect( $selected_columns, $exportable_columns ) );
        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'Export Users for Ultimate Member', 'userelements-member-export-for-ultimate-member' ); ?></h1>

            <?php if ( $notice === 'error_no_columns' ) : ?>
                <div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'Please select at least one column to export.', 'userelements-member-export-for-ultimate-member' ); ?></p></div>
            <?php endif; ?>
            <?php if ( $notice === 'preset_saved' ) : ?>
                <div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Preset saved.', 'userelements-member-export-for-ultimate-member' ); ?></p></div>
            <?php endif; ?>
            <?php if ( $notice === 'preset_limit' ) : ?>
                <div class="notice notice-warning is-dismissible"><p><?php echo wp_kses_post( sprintf(
                    /* translators: 1: max presets, 2: upgrade URL */
                    __( 'Free saves up to %1$d presets. Delete one, or <a href="%2$s" target="_blank" rel="noopener noreferrer">upgrade to Pro</a> for unlimited presets.', 'userelements-member-export-for-ultimate-member' ),
                    (int) UMEF_MAX_PRESETS,
                    esc_url( UMEF_UPGRADE_URL )
                ) ); ?></p></div>
            <?php endif; ?>
            <?php if ( $notice === 'export_row_limit' ) : ?>
                <div class="notice notice-warning is-dismissible"><p><?php echo wp_kses_post( sprintf(
                    /* translators: 1: max export rows, 2: upgrade URL */
                    __( 'Free exports up to %1$s members per download. Narrow your filters, or <a href="%2$s" target="_blank" rel="noopener noreferrer">upgrade to Pro</a> for unlimited exports, background jobs, and Amazon S3.', 'userelements-member-export-for-ultimate-member' ),
                    number_format_i18n( (int) UMEF_MAX_EXPORT_ROWS ),
                    esc_url( UMEF_UPGRADE_URL )
                ) ); ?></p></div>
            <?php endif; ?>
            <?php if ( UMEF_FieldMapper::meta_keys_limit_reached() ) : ?>
                <div class="notice notice-warning is-dismissible"><p><?php esc_html_e( 'The field list may be incomplete because your site has a very large number of user meta keys. Only the first 2,000 keys are shown.', 'userelements-member-export-for-ultimate-member' ); ?></p></div>
            <?php endif; ?>
            <?php if ( ! empty( $dropped_preset_columns ) ) : ?>
                <div class="notice notice-warning is-dismissible"><p><?php echo esc_html( sprintf(
                    /* translators: %s: comma-separated list of column keys */
                    __( 'Some columns from this preset are no longer available and were not loaded: %s', 'userelements-member-export-for-ultimate-member' ),
                    implode( ', ', $dropped_preset_columns )
                ) ); ?></p></div>
            <?php endif; ?>

            <?php if ( ! empty( $templates ) ) : ?>
                <div class="um-preset-strip">
                    <p class="um-preset-strip-label"><?php esc_html_e( 'Preset', 'userelements-member-export-for-ultimate-member' ); ?>
                        <span class="description" style="font-weight:normal;margin-left:6px;"><?php echo esc_html( sprintf(
                            /* translators: 1: current preset count, 2: max free presets */
                            __( '(%1$d / %2$d free)', 'userelements-member-export-for-ultimate-member' ),
                            count( $templates ),
                            (int) UMEF_MAX_PRESETS
                        ) ); ?></span>
                    </p>
                    <div class="um-preset-strip-controls">
                        <label class="screen-reader-text" for="umef-preset-load-select"><?php esc_html_e( 'Load preset', 'userelements-member-export-for-ultimate-member' ); ?></label>
                        <select id="umef-preset-load-select">
                            <option value="">— <?php esc_html_e( 'Choose a preset to load', 'userelements-member-export-for-ultimate-member' ); ?> —</option>
                            <?php foreach ( $templates as $preset_name => $preset ) : ?>
                                <option value="<?php echo esc_attr( $preset_name ); ?>" <?php selected( $active_template_key, $preset_name ); ?>>
                                    <?php echo esc_html( $preset_name ); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if ( ! empty( $active_template_key ) ) : ?>
                            <span class="um-preset-active-chip"><?php echo esc_html( $active_template_key ); ?></span>
                            <button type="button" class="button button-link-delete umef-delete-preset" data-preset="<?php echo esc_attr( $active_template_key ); ?>"><?php esc_html_e( 'Delete', 'userelements-member-export-for-ultimate-member' ); ?></button>
                        <?php endif; ?>
                    </div>
                </div>
            <?php else : ?>
                <div class="um-preset-strip um-preset-strip-suggested">
                    <strong><?php esc_html_e( 'No saved presets yet', 'userelements-member-export-for-ultimate-member' ); ?></strong>
                    <p class="description"><?php esc_html_e( 'Start from a suggested setup, or configure filters and columns below and save your own.', 'userelements-member-export-for-ultimate-member' ); ?></p>
                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="um-preset-suggested-actions">
                        <?php wp_nonce_field( 'umef_apply_suggested' ); ?>
                        <input type="hidden" name="action" value="umef_apply_suggested">
                        <button type="submit" class="button" name="suggested_key" value="all_members"><?php esc_html_e( 'All members', 'userelements-member-export-for-ultimate-member' ); ?></button>
                        <button type="submit" class="button" name="suggested_key" value="approved_members"><?php esc_html_e( 'Approved members', 'userelements-member-export-for-ultimate-member' ); ?></button>
                    </form>
                </div>
            <?php endif; ?>

            <form id="umef-export-form" method="POST" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="um-export-page">
                <?php wp_nonce_field( 'umef_export_csv' ); ?>
                <input type="hidden" name="action" value="umef_export_csv">

                <nav class="um-export-tab-nav" role="tablist" aria-label="<?php esc_attr_e( 'Export steps', 'userelements-member-export-for-ultimate-member' ); ?>">
                    <button type="button" class="um-export-tab-btn is-active" data-tab="1" role="tab" aria-selected="true" aria-controls="umef-tab-panel-1" id="umef-tab-btn-1"><?php esc_html_e( '1. Target & filters', 'userelements-member-export-for-ultimate-member' ); ?><span id="umef-filter-count-badge"></span><span id="umef-step1-complete-badge" class="um-step-complete-badge" hidden>✓</span></button>
                    <button type="button" class="um-export-tab-btn" data-tab="2" role="tab" aria-selected="false" aria-controls="umef-tab-panel-2" id="umef-tab-btn-2" tabindex="-1"><?php esc_html_e( '2. Columns', 'userelements-member-export-for-ultimate-member' ); ?><span id="umef-step2-complete-badge" class="um-step-complete-badge" hidden>✓</span></button>
                    <button type="button" class="um-export-tab-btn" data-tab="3" role="tab" aria-selected="false" aria-controls="umef-tab-panel-3" id="umef-tab-btn-3" tabindex="-1"><?php esc_html_e( '3. Review & export', 'userelements-member-export-for-ultimate-member' ); ?><span id="umef-step3-complete-badge" class="um-step-complete-badge" hidden>✓</span></button>
                </nav>

                <div id="umef-tab-panel-1" class="um-export-tab-panel is-active" role="tabpanel" aria-labelledby="umef-tab-btn-1">
                    <div class="um-export-section-card">
                        <h3 class="um-export-section-title"><?php esc_html_e( 'Who to export', 'userelements-member-export-for-ultimate-member' ); ?></h3>
                        <table class="form-table">
                            <tr>
                                <th scope="row"><?php esc_html_e( 'User Role', 'userelements-member-export-for-ultimate-member' ); ?></th>
                                <td>
                                    <select name="role">
                                        <option value=""><?php esc_html_e( 'All Roles', 'userelements-member-export-for-ultimate-member' ); ?></option>
                                        <?php foreach ( $roles as $key => $role ) : ?>
                                            <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $selected_role, $key ); ?>>
                                                <?php echo esc_html( $role['name'] ); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php esc_html_e( 'Account Status', 'userelements-member-export-for-ultimate-member' ); ?></th>
                                <td>
                                    <select name="status">
                                        <option value=""><?php esc_html_e( 'All Statuses', 'userelements-member-export-for-ultimate-member' ); ?></option>
                                        <option value="approved" <?php selected( $selected_status, 'approved' ); ?>><?php esc_html_e( 'Approved', 'userelements-member-export-for-ultimate-member' ); ?></option>
                                        <option value="awaiting_admin_review" <?php selected( $selected_status, 'awaiting_admin_review' ); ?>><?php esc_html_e( 'Pending administrator review', 'userelements-member-export-for-ultimate-member' ); ?></option>
                                        <option value="awaiting_email_confirmation" <?php selected( $selected_status, 'awaiting_email_confirmation' ); ?>><?php esc_html_e( 'Waiting email confirmation', 'userelements-member-export-for-ultimate-member' ); ?></option>
                                        <option value="rejected" <?php selected( $selected_status, 'rejected' ); ?>><?php esc_html_e( 'Rejected', 'userelements-member-export-for-ultimate-member' ); ?></option>
                                        <option value="inactive" <?php selected( $selected_status, 'inactive' ); ?>><?php esc_html_e( 'Inactive', 'userelements-member-export-for-ultimate-member' ); ?></option>
                                    </select>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php esc_html_e( 'Registration Date', 'userelements-member-export-for-ultimate-member' ); ?></th>
                                <td>
                                    <select name="date_range">
                                        <option value="all" <?php selected( $selected_date_range, 'all' ); ?>><?php esc_html_e( 'Any Time', 'userelements-member-export-for-ultimate-member' ); ?></option>
                                        <option value="last_7" <?php selected( $selected_date_range, 'last_7' ); ?>><?php esc_html_e( 'Last 7 Days', 'userelements-member-export-for-ultimate-member' ); ?></option>
                                        <option value="last_30" <?php selected( $selected_date_range, 'last_30' ); ?>><?php esc_html_e( 'Last 30 Days', 'userelements-member-export-for-ultimate-member' ); ?></option>
                                        <option value="last_90" <?php selected( $selected_date_range, 'last_90' ); ?>><?php esc_html_e( 'Last 90 Days', 'userelements-member-export-for-ultimate-member' ); ?></option>
                                        <option value="custom" <?php selected( $selected_date_range, 'custom' ); ?>><?php esc_html_e( 'Custom Range', 'userelements-member-export-for-ultimate-member' ); ?></option>
                                    </select>
                                    <div id="umef-date-range-custom"<?php echo $selected_date_range === 'custom' ? ' class="is-visible"' : ''; ?>>
                                        <label><?php esc_html_e( 'From', 'userelements-member-export-for-ultimate-member' ); ?> <input type="date" name="date_from" value="<?php echo esc_attr( $selected_date_from ); ?>"></label>
                                        <label class="umef-date-to-label"><?php esc_html_e( 'To', 'userelements-member-export-for-ultimate-member' ); ?> <input type="date" name="date_to" value="<?php echo esc_attr( $selected_date_to ); ?>"></label>
                                    </div>
                                </td>
                            </tr>
                        </table>

                        <div class="um-pro-teaser">
                            <div>
                                <strong><?php esc_html_e( 'Advanced filters', 'userelements-member-export-for-ultimate-member' ); ?><span class="um-pro-badge"><?php esc_html_e( 'Pro', 'userelements-member-export-for-ultimate-member' ); ?></span></strong>
                                <p><?php esc_html_e( 'Filter by WooCommerce orders, FluentCRM tags, inactive days, missing profile fields, and custom field rules (match all).', 'userelements-member-export-for-ultimate-member' ); ?></p>
                            </div>
                            <a href="<?php echo esc_url( UMEF_UPGRADE_URL ); ?>" target="_blank" rel="noopener noreferrer" class="button button-secondary"><?php esc_html_e( 'Upgrade to Pro', 'userelements-member-export-for-ultimate-member' ); ?></a>
                        </div>
                    </div>
                </div>

                <div id="umef-tab-panel-2" class="um-export-tab-panel" role="tabpanel" aria-labelledby="umef-tab-btn-2">
                    <div class="um-export-section-card">
                        <h3 class="um-export-section-title"><?php esc_html_e( 'Select columns', 'userelements-member-export-for-ultimate-member' ); ?></h3>
                        <p class="description"><?php esc_html_e( 'Pick fields on the left. Drag selected columns on the right to set export order.', 'userelements-member-export-for-ultimate-member' ); ?></p>
                        <?php
                        $meta_partition = $mapper->partition_meta_keys_for_ui( $meta_keys );
                        $primary_meta   = $meta_partition['primary'];
                        $advanced_meta  = $meta_partition['advanced'];
                        $open_advanced  = false;
                        foreach ( $selected_columns as $sel_col ) {
                            if ( in_array( $sel_col, $advanced_meta, true ) ) {
                                $open_advanced = true;
                                break;
                            }
                        }
                        $render_field_toggle = static function ( $key, $mapper, $selected_columns ) {
                            $checked = in_array( $key, $selected_columns, true );
                            $label   = $mapper->get_label( $key );
                            ?>
                            <label class="um-field-item">
                                <input type="checkbox" class="umef-field-toggle" value="<?php echo esc_attr( $key ); ?>" data-label="<?php echo esc_attr( $label ); ?>" <?php checked( $checked ); ?>>
                                <strong><?php echo esc_html( $label ); ?></strong>
                                <span class="um-field-key">(<?php echo esc_html( $key ); ?>)</span>
                            </label>
                            <?php
                        };
                        ?>
                        <div class="um-columns-layout">
                            <div class="um-columns-available">
                                <div class="um-columns-pane-head">
                                    <h4><?php esc_html_e( 'Available fields', 'userelements-member-export-for-ultimate-member' ); ?></h4>
                                    <input type="search" id="umef-field-search" placeholder="<?php esc_attr_e( 'Search fields...', 'userelements-member-export-for-ultimate-member' ); ?>" aria-label="<?php esc_attr_e( 'Search export fields', 'userelements-member-export-for-ultimate-member' ); ?>">
                                </div>

                                <div class="um-columns-group">
                                    <h4 class="um-columns-group-title"><?php esc_html_e( 'Basic details', 'userelements-member-export-for-ultimate-member' ); ?></h4>
                                    <div class="um-fields-container um-fields-container--basic" id="umef-fields-basic">
                                        <?php foreach ( $core_columns as $key ) : ?>
                                            <?php $render_field_toggle( $key, $mapper, $selected_columns ); ?>
                                        <?php endforeach; ?>
                                    </div>
                                </div>

                                <div class="um-columns-group">
                                    <div class="um-columns-group-head">
                                        <h4 class="um-columns-group-title"><?php esc_html_e( 'Ultimate Member fields', 'userelements-member-export-for-ultimate-member' ); ?></h4>
                                        <p class="um-columns-group-actions">
                                            <button type="button" class="button button-small" id="umef-fields-select-all"><?php esc_html_e( 'Select all visible', 'userelements-member-export-for-ultimate-member' ); ?></button>
                                            <button type="button" class="button button-small" id="umef-fields-select-none"><?php esc_html_e( 'Deselect all visible', 'userelements-member-export-for-ultimate-member' ); ?></button>
                                        </p>
                                    </div>
                                    <div class="um-fields-container" id="umef-fields-primary">
                                        <?php if ( empty( $primary_meta ) ) : ?>
                                            <p class="description um-fields-empty"><?php esc_html_e( 'No profile fields found yet. Custom Ultimate Member form fields will appear here.', 'userelements-member-export-for-ultimate-member' ); ?></p>
                                        <?php else : ?>
                                            <?php foreach ( $primary_meta as $key ) : ?>
                                                <?php $render_field_toggle( $key, $mapper, $selected_columns ); ?>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <?php if ( ! empty( $advanced_meta ) ) : ?>
                                    <details class="um-columns-advanced" id="umef-fields-advanced"<?php echo $open_advanced ? ' open' : ''; ?>>
                                        <summary><?php esc_html_e( 'Advanced / technical fields', 'userelements-member-export-for-ultimate-member' ); ?> <span class="um-columns-advanced-count">(<?php echo esc_html( (string) count( $advanced_meta ) ); ?>)</span></summary>
                                        <p class="description"><?php esc_html_e( 'WordPress prefs, plugin internals, and other meta keys without a profile label.', 'userelements-member-export-for-ultimate-member' ); ?></p>
                                        <div class="um-fields-container" id="umef-fields-advanced-list">
                                            <?php foreach ( $advanced_meta as $key ) : ?>
                                                <?php $render_field_toggle( $key, $mapper, $selected_columns ); ?>
                                            <?php endforeach; ?>
                                        </div>
                                    </details>
                                <?php endif; ?>
                            </div>

                            <div class="um-columns-selected" id="umef-column-order-section">
                                <div class="um-columns-pane-head">
                                    <h4><?php esc_html_e( 'Selected columns', 'userelements-member-export-for-ultimate-member' ); ?></h4>
                                    <small class="um-columns-drag-hint"><?php esc_html_e( 'Drag to reorder', 'userelements-member-export-for-ultimate-member' ); ?></small>
                                </div>
                                <div class="um-col-order-list" id="umef-sortable-columns" role="list" aria-label="<?php esc_attr_e( 'Selected columns in export order', 'userelements-member-export-for-ultimate-member' ); ?>">
                                    <?php foreach ( $selected_columns as $col ) : ?>
                                        <?php if ( in_array( $col, $exportable_columns, true ) ) : ?>
                                            <?php $chip_label = $mapper->get_label( $col ); ?>
                                            <div class="um-col-chip" data-key="<?php echo esc_attr( $col ); ?>" role="listitem">
                                                <span class="um-col-chip-handle" aria-hidden="true" title="<?php esc_attr_e( 'Drag to reorder', 'userelements-member-export-for-ultimate-member' ); ?>">&#x22EE;&#x22EE;</span>
                                                <span class="um-col-chip-label"><?php echo esc_html( $chip_label ); ?></span>
                                                <button type="button" class="um-col-chip-remove" title="<?php esc_attr_e( 'Remove', 'userelements-member-export-for-ultimate-member' ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: column label */ __( 'Remove %s', 'userelements-member-export-for-ultimate-member' ), $chip_label ) ); ?>">&times;</button>
                                                <input type="hidden" name="columns[]" value="<?php echo esc_attr( $col ); ?>">
                                            </div>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div id="umef-tab-panel-3" class="um-export-tab-panel" role="tabpanel" aria-labelledby="umef-tab-btn-3">
                    <div class="um-export-section-card um-export-summary-card">
                        <h3 class="um-export-section-title"><?php esc_html_e( 'Review & export', 'userelements-member-export-for-ultimate-member' ); ?></h3>
                        <dl class="um-export-summary">
                            <div class="um-export-summary-row">
                                <dt><?php esc_html_e( 'Who', 'userelements-member-export-for-ultimate-member' ); ?></dt>
                                <dd id="umef-summary-who"><?php esc_html_e( 'All members', 'userelements-member-export-for-ultimate-member' ); ?></dd>
                            </div>
                            <div class="um-export-summary-row">
                                <dt><?php esc_html_e( 'Members', 'userelements-member-export-for-ultimate-member' ); ?></dt>
                                <dd id="umef-summary-members"><?php esc_html_e( 'Calculating…', 'userelements-member-export-for-ultimate-member' ); ?></dd>
                            </div>
                            <div class="um-export-summary-row">
                                <dt><?php esc_html_e( 'Columns', 'userelements-member-export-for-ultimate-member' ); ?></dt>
                                <dd>
                                    <span id="umef-summary-column-count"><?php echo esc_html( sprintf(
                                        _n( '%d column', '%d columns', $initial_column_count, 'userelements-member-export-for-ultimate-member' ),
                                        $initial_column_count
                                    ) ); ?></span>
                                    <ul id="umef-summary-column-list" class="um-export-summary-cols"></ul>
                                </dd>
                            </div>
                            <div class="um-export-summary-row">
                                <dt><?php esc_html_e( 'Format', 'userelements-member-export-for-ultimate-member' ); ?></dt>
                                <dd><span class="um-export-format-badge"><strong>CSV</strong> — <?php esc_html_e( 'Comma Separated Values', 'userelements-member-export-for-ultimate-member' ); ?></span></dd>
                            </div>
                        </dl>
                        <p id="umef-summary-zero-note" class="description um-export-summary-zero" hidden><?php esc_html_e( 'No members match these filters. Adjust Step 1 filters before downloading.', 'userelements-member-export-for-ultimate-member' ); ?></p>
                        <p id="umef-summary-row-limit-note" class="description um-export-summary-zero" hidden><?php echo wp_kses_post( sprintf(
                            /* translators: 1: max export rows, 2: upgrade URL */
                            __( 'Free exports up to %1$s members. Narrow filters or <a href="%2$s" target="_blank" rel="noopener noreferrer">upgrade to Pro</a>.', 'userelements-member-export-for-ultimate-member' ),
                            number_format_i18n( (int) UMEF_MAX_EXPORT_ROWS ),
                            esc_url( UMEF_UPGRADE_URL )
                        ) ); ?></p>
                    </div>

                    <div class="um-export-section-card">
                        <h3 class="um-export-section-title"><?php esc_html_e( 'Delivery', 'userelements-member-export-for-ultimate-member' ); ?></h3>
                        <p class="description um-export-storage-note">
                            <?php esc_html_e( 'Download starts in your browser. Free stores files on the local disk.', 'userelements-member-export-for-ultimate-member' ); ?>
                        </p>

                        <div class="um-export-save-preset">
                            <label class="screen-reader-text" for="umef-preset-name"><?php esc_html_e( 'Preset name', 'userelements-member-export-for-ultimate-member' ); ?></label>
                            <input type="text" id="umef-preset-name" placeholder="<?php esc_attr_e( 'Preset name', 'userelements-member-export-for-ultimate-member' ); ?>">
                            <button type="button" class="button button-secondary" id="umef-btn-save-preset"><?php esc_html_e( 'Save Preset', 'userelements-member-export-for-ultimate-member' ); ?></button>
                            <p class="description" style="margin-top:8px;"><?php echo esc_html( sprintf(
                                /* translators: %d: max free presets */
                                __( 'Free saves up to %d presets. Overwriting an existing name always works.', 'userelements-member-export-for-ultimate-member' ),
                                (int) UMEF_MAX_PRESETS
                            ) ); ?></p>
                        </div>

                        <div class="um-pro-teaser">
                            <div>
                                <strong><?php esc_html_e( 'Send this member list automatically', 'userelements-member-export-for-ultimate-member' ); ?><span class="um-pro-badge"><?php esc_html_e( 'Pro', 'userelements-member-export-for-ultimate-member' ); ?></span></strong>
                                <p><?php esc_html_e( 'In Pro, pick how often to send a saved list (every hour, day, or week) and where it should go — email link or attachment, Dropbox, Google Sheets, or a webhook. Activity shows whether each send succeeded.', 'userelements-member-export-for-ultimate-member' ); ?></p>
                            </div>
                            <a href="<?php echo esc_url( UMEF_UPGRADE_URL ); ?>" target="_blank" rel="noopener noreferrer" class="button button-secondary"><?php esc_html_e( 'See Pro automation', 'userelements-member-export-for-ultimate-member' ); ?></a>
                        </div>
                    </div>

                    <div class="um-export-section-card">
                        <h3 class="um-export-section-title"><?php esc_html_e( 'Activity', 'userelements-member-export-for-ultimate-member' ); ?></h3>
                        <p class="description" style="margin-top:0;"><?php esc_html_e( 'Recent CSV downloads from this site. Pro adds delivery status for automatic email, Dropbox, Google Sheets, and webhook sends.', 'userelements-member-export-for-ultimate-member' ); ?></p>
                        <?php
                        $activity_log = function_exists( 'umef_get_export_activity_log' ) ? umef_get_export_activity_log( 12 ) : array();
                        if ( empty( $activity_log ) ) :
                            ?>
                            <p class="description" style="margin-top:0;"><?php esc_html_e( 'No downloads recorded yet. Export a CSV to see it listed here.', 'userelements-member-export-for-ultimate-member' ); ?></p>
                        <?php else : ?>
                            <table class="umef-activity-table widefat striped">
                                <thead>
                                    <tr>
                                        <th scope="col"><?php esc_html_e( 'When', 'userelements-member-export-for-ultimate-member' ); ?></th>
                                        <th scope="col"><?php esc_html_e( 'Members', 'userelements-member-export-for-ultimate-member' ); ?></th>
                                        <th scope="col"><?php esc_html_e( 'Delivery', 'userelements-member-export-for-ultimate-member' ); ?></th>
                                        <th scope="col"><?php esc_html_e( 'By', 'userelements-member-export-for-ultimate-member' ); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ( $activity_log as $row ) : ?>
                                        <?php
                                        if ( ! is_array( $row ) ) {
                                            continue;
                                        }
                                        $at = (int) ( $row['at'] ?? 0 );
                                        $rows = (int) ( $row['rows'] ?? 0 );
                                        $by = '—';
                                        if ( ! empty( $row['user'] ) ) {
                                            $by = (string) $row['user'];
                                        } elseif ( ! empty( $row['user_id'] ) ) {
                                            $u = get_userdata( (int) $row['user_id'] );
                                            $by = $u ? (string) $u->user_email : '—';
                                        }
                                        ?>
                                        <tr>
                                            <td><?php echo $at > 0 ? esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $at ) ) : '—'; ?></td>
                                            <td><?php echo esc_html( number_format_i18n( $rows ) ); ?></td>
                                            <td><span class="umef-delivery-pill umef-delivery-pill-ok"><?php esc_html_e( 'Browser download', 'userelements-member-export-for-ultimate-member' ); ?></span></td>
                                            <td><?php echo esc_html( $by ); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php endif; ?>

                        <div class="um-pro-teaser umef-activity-pro-teaser">
                            <div>
                                <strong><?php esc_html_e( 'Delivery status for automatic sends', 'userelements-member-export-for-ultimate-member' ); ?><span class="um-pro-badge"><?php esc_html_e( 'Pro', 'userelements-member-export-for-ultimate-member' ); ?></span></strong>
                                <p><?php esc_html_e( 'Pro Activity shows whether each scheduled send reached email, Dropbox, Google Sheets, or your webhook — so you can confirm the list arrived without guessing.', 'userelements-member-export-for-ultimate-member' ); ?></p>
                                <p class="umef-activity-example" aria-hidden="true">
                                    <span class="umef-delivery-pill umef-delivery-pill-ok"><?php esc_html_e( 'Email link sent', 'userelements-member-export-for-ultimate-member' ); ?></span>
                                    <span class="umef-delivery-pill umef-delivery-pill-ok"><?php esc_html_e( 'Dropbox sent', 'userelements-member-export-for-ultimate-member' ); ?></span>
                                    <span class="umef-delivery-pill umef-delivery-pill-fail"><?php esc_html_e( 'Webhook failed', 'userelements-member-export-for-ultimate-member' ); ?></span>
                                </p>
                            </div>
                            <a href="<?php echo esc_url( UMEF_UPGRADE_URL ); ?>" target="_blank" rel="noopener noreferrer" class="button button-secondary"><?php esc_html_e( 'Upgrade to Pro', 'userelements-member-export-for-ultimate-member' ); ?></a>
                        </div>
                    </div>
                </div>

                <div id="umef-preview-container">
                    <table id="umef-preview-table">
                        <thead><tr></tr></thead>
                        <tbody></tbody>
                    </table>
                </div>

                <div class="um-action-bar">
                    <div id="umef-progress-container">
                        <p id="umef-progress-text" class="description">
                            <span class="spinner is-active"></span>
                            <span id="umef-progress-label"><?php esc_html_e( 'Preparing download…', 'userelements-member-export-for-ultimate-member' ); ?></span>
                        </p>
                    </div>

                    <div class="um-action-bar-row">
                        <div class="um-action-bar-nav">
                            <button type="button" class="button" id="umef-btn-back" hidden>&larr; <?php esc_html_e( 'Back', 'userelements-member-export-for-ultimate-member' ); ?></button>
                        </div>
                        <div class="um-action-bar-meta">
                            <span id="umef-user-count"><?php esc_html_e( 'Calculating users...', 'userelements-member-export-for-ultimate-member' ); ?></span>
                            <span class="um-action-bar-meta-sep" aria-hidden="true">·</span>
                            <span id="umef-footer-column-count"><?php echo esc_html( sprintf(
                                /* translators: %d: number of selected columns */
                                _n( '%d column', '%d columns', $initial_column_count, 'userelements-member-export-for-ultimate-member' ),
                                $initial_column_count
                            ) ); ?></span>
                        </div>
                        <div class="um-action-bar-actions">
                            <button type="button" class="button button-secondary" id="umef-btn-preview"><?php esc_html_e( 'Preview first 25 rows', 'userelements-member-export-for-ultimate-member' ); ?></button>
                            <button type="button" class="button button-primary button-large" id="umef-btn-continue"><?php esc_html_e( 'Continue', 'userelements-member-export-for-ultimate-member' ); ?> &rarr;</button>
                            <button type="submit" class="button button-primary button-large" id="umef-btn-download" hidden><?php esc_html_e( 'Download CSV', 'userelements-member-export-for-ultimate-member' ); ?></button>
                        </div>
                    </div>
                </div>

            </form>
            <div id="umef-preview-notice"></div>
        </div>
        <?php
    }
}
