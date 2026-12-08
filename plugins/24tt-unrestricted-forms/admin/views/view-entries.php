<?php
/**
 * Admin View: Form Entries Dashboard & Single Entry Viewer
 *
 * This file acts as a smart router. By default, it displays the WP_List_Table of all entries.
 * If a user clicks "View Details", it seamlessly transforms into a single entry view screen.
 * UPDATED: Added the Advanced CSV Export Filter Panel (v1.1.0).
 *
 * @package    24TT_Unrestricted_Forms
 * @subpackage 24TT_Unrestricted_Forms/admin/views
 * @since      1.1.0
 * Contributors: 24techtime, johniouspatriot
 */

// SECURITY FIRST: Prevent Direct Access
if ( ! defined( 'ABSPATH' ) ) {
    exit( 'Direct script access denied.' );
}

// Ensure the user actually has permission to view data
if ( ! current_user_can( 'view_tt24_entries' ) ) {
    wp_die( esc_html__( 'You do not have permission to view this page.', '24tt-unrestricted-forms' ) );
}

// 1. Check our routing parameters
// FIX: Ignoring false-positive nonce checks on read-only URL parameters
// phpcs:ignore WordPress.Security.NonceVerification.Recommended
$tt24_action   = isset( $_GET['action'] ) ? sanitize_text_field( wp_unslash( $_GET['action'] ) ) : '';
// phpcs:ignore WordPress.Security.NonceVerification.Recommended
$tt24_entry_id = isset( $_GET['entry_id'] ) ? absint( $_GET['entry_id'] ) : 0;

/* ==========================================================================
   ROUTING BRANCH A: SINGLE ENTRY VIEW
   ========================================================================== */
if ( $tt24_action === 'view' && $tt24_entry_id > 0 ) {
    global $wpdb;

    $tt24_table_entries = $wpdb->prefix . 'tt24_entries';
    $tt24_table_fields  = $wpdb->prefix . 'tt24_entry_fields';
    $tt24_table_forms   = $wpdb->prefix . 'tt24_forms';

    // Fetch the Parent Entry and join the Form Title
    // FIX: Silencing false-positive DB warnings
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
    // phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching
    $tt24_entry = $wpdb->get_row( $wpdb->prepare( "
        SELECT e.*, f.title as form_name, f.form_settings 
        FROM {$tt24_table_entries} e 
        LEFT JOIN {$tt24_table_forms} f ON e.form_id = f.id 
        WHERE e.id = %d
    ", $tt24_entry_id ) );
    // phpcs:enable

    if ( ! $tt24_entry ) {
        echo '<div class="wrap"><p>' . esc_html__( 'Error: Entry not found or has been deleted.', '24tt-unrestricted-forms' ) . '</p></div>';
        return;
    }

    // Fetch the submitted fields for this specific entry
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
    // phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching
    $tt24_submitted_data = $wpdb->get_results( $wpdb->prepare( "
        SELECT field_name, field_value 
        FROM {$tt24_table_fields} 
        WHERE entry_id = %d 
        ORDER BY id ASC
    ", $tt24_entry_id ) );
    // phpcs:enable

    // BUG FIX v1.1.0: Smart Label Mapping that understands the new JSON format
    $parsed_data = json_decode( $tt24_entry->form_settings, true );
    $tt24_layout_settings = array();
    $tt24_field_labels = array();

    if ( is_array( $parsed_data ) ) {
        if ( isset( $parsed_data['layout'] ) ) {
            $tt24_layout_settings = is_array( $parsed_data['layout'] ) ? $parsed_data['layout'] : array();
        } else {
            $tt24_layout_settings = $parsed_data; // Legacy v1.0.0 format
        }
    }
    
    // Build the translation dictionary
    if ( is_array( $tt24_layout_settings ) ) {
        foreach ( $tt24_layout_settings as $tt24_field ) {
            if ( isset( $tt24_field['name'] ) && isset( $tt24_field['label'] ) ) {
                $tt24_field_labels[ $tt24_field['name'] ] = $tt24_field['label'];
            }
        }
    }
    ?>
    <div class="wrap tt24-entries-wrap">
        <h1 class="wp-heading-inline">
            <?php 
            /* translators: %d: Entry ID */
            echo esc_html( sprintf( __( 'Entry #%d Details', '24tt-unrestricted-forms' ), $tt24_entry_id ) ); 
            ?>
        </h1>
        
        <a href="<?php echo esc_url( admin_url( 'admin.php?page=tt24-forms-entries' ) ); ?>" class="page-title-action">
            &larr; <?php esc_html_e( 'Back to All Entries', '24tt-unrestricted-forms' ); ?>
        </a>
        <hr class="wp-header-end">

        <div id="poststuff">
            <div id="post-body" class="metabox-holder columns-2">
                
                <div id="post-body-content">
                    <div class="postbox">
                        <h2 class="hndle"><span><?php echo esc_html( $tt24_entry->form_name ?: __( 'Unknown Form', '24tt-unrestricted-forms' ) ); ?></span></h2>
                        <div class="inside" style="padding: 10px 20px;">
                            <?php if ( empty( $tt24_submitted_data ) ) : ?>
                                <p><?php esc_html_e( 'No field data found for this entry.', '24tt-unrestricted-forms' ); ?></p>
                            <?php else : ?>
                                <table class="form-table" role="presentation">
                                    <tbody>
                                        <?php foreach ( $tt24_submitted_data as $tt24_data ) : 
                                            // Look up the human label. 
                                            if ( isset( $tt24_field_labels[ $tt24_data->field_name ] ) ) {
                                                $tt24_display_label = $tt24_field_labels[ $tt24_data->field_name ];
                                            } else {
                                                // SMART FALLBACK: If label is missing, clean up the ugly key slightly
                                                $tt24_display_label = ucwords( str_replace( array( '_', '-' ), ' ', sanitize_text_field( $tt24_data->field_name ) ) );
                                            }
                                        ?>
                                            <tr>
                                                <th scope="row" style="width: 25%; font-weight: 600; vertical-align: top;">
                                                    <?php echo esc_html( $tt24_display_label ); ?>
                                                </th>
                                                <td style="background: #f6f7f7; padding: 15px; border-radius: 4px; border: 1px solid #dcdcdc;">
                                                    <?php echo nl2br( esc_html( $tt24_data->field_value ) ); ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div id="postbox-container-1" class="postbox-container">
                    <div class="postbox">
                        <h2 class="hndle"><span><?php esc_html_e( 'Entry Metadata', '24tt-unrestricted-forms' ); ?></span></h2>
                        <div class="inside">
                            <p>
                                <strong><?php esc_html_e( 'Submitted On:', '24tt-unrestricted-forms' ); ?></strong><br>
                                <?php echo esc_html( date_i18n( get_option( 'date_format' ) . ' @ ' . get_option( 'time_format' ), strtotime( $tt24_entry->created_at ) ) ); ?>
                            </p>
                            <p>
                                <strong><?php esc_html_e( 'IP Address:', '24tt-unrestricted-forms' ); ?></strong><br>
                                <a href="https://whatismyipaddress.com/ip/<?php echo esc_attr( $tt24_entry->ip_address ); ?>" target="_blank" rel="noopener noreferrer">
                                    <?php echo esc_html( $tt24_entry->ip_address ); ?>
                                </a>
                            </p>
                            <p>
                                <strong><?php esc_html_e( 'User Agent (Browser):', '24tt-unrestricted-forms' ); ?></strong><br>
                                <span style="font-size: 12px; color: #666; word-wrap: break-word;">
                                    <?php echo esc_html( $tt24_entry->user_agent ); ?>
                                </span>
                            </p>
                            
                            <hr style="border: 0; border-top: 1px solid #ddd; margin: 15px 0;">
                            
                            <?php
                            // Secure Delete Button 
                            $tt24_delete_url = wp_nonce_url( 
                                add_query_arg( array( 'page' => 'tt24-forms-entries', 'action' => 'delete', 'entry_id' => $tt24_entry_id ), admin_url( 'admin.php' ) ),
                                'tt24_delete_entry_' . $tt24_entry_id
                            );
                            ?>
                            <a href="<?php echo esc_url( $tt24_delete_url ); ?>" class="button button-link-delete" onclick="return confirm('<?php echo esc_js( __( 'Are you sure you want to permanently delete this entry?', '24tt-unrestricted-forms' ) ); ?>');">
                                <?php esc_html_e( 'Delete Permanently', '24tt-unrestricted-forms' ); ?>
                            </a>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </div>
    <?php

} 
/* ==========================================================================
   ROUTING BRANCH B: THE ALL ENTRIES TABLE
   ========================================================================== */
else {

    // Ensure the custom list table class exists before we try to instantiate it.
    if ( ! class_exists( 'TT24_Entries_List_Table' ) ) {
        echo '<div class="wrap"><p>' . esc_html__( 'Error: The entries table class could not be loaded.', '24tt-unrestricted-forms' ) . '</p></div>';
        return;
    }

    $tt24_entries_table = new TT24_Entries_List_Table();
    $tt24_entries_table->prepare_items();
    ?>

    <div class="wrap tt24-entries-wrap">
        
        <h1 class="wp-heading-inline">
            <?php esc_html_e( 'Form Entries', '24tt-unrestricted-forms' ); ?>
        </h1>
        
        <hr class="wp-header-end">

        <div class="tt24-export-panel" style="background: #fff; padding: 15px 20px; margin: 15px 0 25px 0; border: 1px solid #ccd0d4; border-left: 4px solid #007cba; box-shadow: 0 1px 1px rgba(0,0,0,.04); display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 15px;">
            <div>
                <h3 style="margin: 0 0 5px 0; font-size: 14px;"><?php esc_html_e( 'Export Data to CSV', '24tt-unrestricted-forms' ); ?></h3>
                <p style="margin: 0; color: #646970; font-size: 13px;"><?php esc_html_e( 'Filter submissions by form or date range before downloading.', '24tt-unrestricted-forms' ); ?></p>
            </div>
            
            <form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
                <input type="hidden" name="page" value="tt24-forms-entries">
                <input type="hidden" name="tt24_action" value="export_csv">
                <?php wp_nonce_field( 'tt24_export_secure', '_wpnonce' ); ?>
                
                <select name="filter_form_id" style="max-width: 250px;">
                    <option value="0"><?php esc_html_e( 'All Forms', '24tt-unrestricted-forms' ); ?></option>
                    <?php
                    global $wpdb;
                    $tt24_table_forms_filter = $wpdb->prefix . 'tt24_forms';
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                    $tt24_all_forms = $wpdb->get_results( "SELECT id, title FROM {$tt24_table_forms_filter} ORDER BY title ASC" );
                    if ( $tt24_all_forms ) {
                        foreach ( $tt24_all_forms as $f ) {
                            echo '<option value="' . esc_attr( $f->id ) . '">' . esc_html( $f->title ) . '</option>';
                        }
                    }
                    ?>
                </select>
                
                <input type="date" name="start_date" style="padding: 0 8px;">
                <span style="color: #646970;">&mdash;</span>
                <input type="date" name="end_date" style="padding: 0 8px;">
                
                <button type="submit" class="button button-primary">
                    <?php esc_html_e( 'Download CSV', '24tt-unrestricted-forms' ); ?>
                </button>
            </form>
        </div>
        <?php
        // FIX: Added phpcs:ignores for read-only GET parameters
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ( isset( $_GET['deleted'] ) && absint( $_GET['deleted'] ) > 0 ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $tt24_deleted_count = absint( $_GET['deleted'] );
            /* translators: %s: number of deleted entries */
            $tt24_del_msg = sprintf( _n( '%s entry permanently deleted.', '%s entries permanently deleted.', $tt24_deleted_count, '24tt-unrestricted-forms' ), number_format_i18n( $tt24_deleted_count ) );
            printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html( $tt24_del_msg ) );
        }
        ?>

        <form id="tt24-entries-filter" method="get">
            <?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
            <input type="hidden" name="page" value="<?php echo isset( $_REQUEST['page'] ) ? esc_attr( sanitize_text_field( wp_unslash( $_REQUEST['page'] ) ) ) : 'tt24-forms-entries'; ?>" />
            <?php $tt24_entries_table->display(); ?>
        </form>

    </div>
    <?php
}
?>