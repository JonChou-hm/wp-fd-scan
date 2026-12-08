<?php
/**
 * Admin View: All Forms Dashboard
 *
 * Renders the native WP_List_Table containing all created forms.
 * This file allows the website owner to view, edit, delete, and copy 
 * shortcodes for their forms.
 *
 * @package    24TT_Unrestricted_Forms
 * @subpackage 24TT_Unrestricted_Forms/admin/views
 * @since      1.0.0
 * Contributors: 24techtime, johniouspatriot
 */

// SECURITY FIRST: Prevent Direct Access
if ( ! defined( 'ABSPATH' ) ) {
    exit( 'Direct script access denied.' );
}

// Ensure the custom list table class exists before we try to instantiate it.
if ( ! class_exists( 'TT24_Forms_List_Table' ) ) {
    echo '<div class="wrap"><p>' . esc_html__( 'Error: The forms table class could not be loaded.', '24tt-unrestricted-forms' ) . '</p></div>';
    return;
}

// 1. Instantiate the custom WP_List_Table object
// FIX: Prefixed variable to satisfy global naming conventions
$tt24_forms_table = new TT24_Forms_List_Table();

// 2. Prepare the items 
$tt24_forms_table->prepare_items();
?>

<div class="wrap tt24-forms-wrap">
    
    <h1 class="wp-heading-inline">
        <?php esc_html_e( '24TT Unrestricted Forms', '24tt-unrestricted-forms' ); ?>
    </h1>
    
    <?php // FIX: Updated slug prefix from 24tt- to tt24- ?>
    <a href="<?php echo esc_url( admin_url( 'admin.php?page=tt24-forms-builder' ) ); ?>" class="page-title-action">
        <?php esc_html_e( 'Add New', '24tt-unrestricted-forms' ); ?>
    </a>
    
    <hr class="wp-header-end">

    <div class="tt24-slogan-banner" style="background: #fff; border-left: 4px solid #007cba; padding: 12px 15px; margin-bottom: 20px; box-shadow: 0 1px 1px rgba(0,0,0,.04);">
        <p style="margin: 0; font-size: 14px; color: #50575e; font-style: italic;">
            "Your Data is Your Data, and Your Data is There&mdash;Securely Stored on Your Secure Database!" <strong style="color: #007cba; margin-left: 5px;">&mdash; The 24TT Data Respect Promise</strong>
        </p>
    </div>

    <?php
    // Display a success notice if forms were just deleted via single or bulk action.
    // FIX: Ignored false-positive nonce checks for read-only GET parameters
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    if ( isset( $_GET['deleted'] ) && absint( $_GET['deleted'] ) > 0 ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $tt24_deleted_count = absint( $_GET['deleted'] );
        printf(
            '<div class="notice notice-success is-dismissible"><p>%s</p></div>',
            /* translators: %s: number of forms */
            esc_html( sprintf( _n( '%s form and its entries permanently deleted.', '%s forms and their entries permanently deleted.', $tt24_deleted_count, '24tt-unrestricted-forms' ), $tt24_deleted_count ) )
        );
    }
    ?>

    <form id="tt24-forms-filter" method="get">
        <?php 
        // FIX: Added sanitize_text_field() before esc_attr() and updated default prefix to tt24-forms 
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        ?>
        <input type="hidden" name="page" value="<?php echo isset( $_REQUEST['page'] ) ? esc_attr( sanitize_text_field( wp_unslash( $_REQUEST['page'] ) ) ) : 'tt24-forms'; ?>" />
        
        <?php
        // 4. Render the Table
        $tt24_forms_table->display();
        ?>
    </form>

</div>