<?php
/**
 * Notice: What's new in 1.3.1
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$manfiet_title_callback = function() {
    /* translators: %s: Plugin version number. */
    return sprintf( esc_html__( "What's New in Manfi Expense Tracker v%s", 'manfi-expense-tracker' ), MANFIET_EXPENSE_TRACKER_VERSION );
};

$manfiet_message_callback = function() {
    /* translators: %s: Plugin version number. */
    $whats_new_title = sprintf( esc_html__( "What's new in v%s", 'manfi-expense-tracker' ), MANFIET_EXPENSE_TRACKER_VERSION );

    return wp_kses_post(
        '<div style="line-height: 1.6; max-width: 900px; padding: 5px 0;">' .
            '<p><strong style="color: #2563eb; font-size: 16px;">' . $whats_new_title . '</strong></p>' .
            '<p>' . esc_html__( "This release introduces complete separation of Expense Tags and Income Tags, as well as dynamic multi-currency display across all dashboards, reports, and transaction screens.", 'manfi-expense-tracker' ) . '</p>' .

            '<h4 style="margin: 14px 0 6px; color: #0f172a;">⚡ Release Highlights</h4>' .
            '<ul style="margin: 6px 0 12px 20px; list-style-type: disc;">' .
                '<li>' . esc_html__( "Independent Income Tags: Income tags now live in their own database table with independent REST API endpoints, a dedicated 'Income Tags' admin submenu, and an interactive management dashboard.", 'manfi-expense-tracker' ) . '</li>' .
                '<li>' . esc_html__( "Global Dynamic Currency Display: All currency values across the Admin Dashboard, Income Dashboard, Financial Reports (Profit & Loss), Invoices, and Clients Manager now dynamically display your configured currency (BDT ৳, EUR €, GBP £, etc.).", 'manfi-expense-tracker' ) . '</li>' .
                '<li>' . esc_html__( "Automatic Tag Syncing: Invoices, single income entries, and batch income additions now automatically index and save tags directly to the new Income Tags registry.", 'manfi-expense-tracker' ) . '</li>' .
            '</ul>' .

            '<p style="margin-top: 16px; padding-top: 12px; border-top: 1px solid #e2e8f0;">' .
                '<strong>' . esc_html__( "Thank you for choosing Manfi Expense Tracker!", 'manfi-expense-tracker' ) . '</strong> ' .
                esc_html__( "Enjoy the seamless expense management and bookkeeping experience.", 'manfi-expense-tracker' ) .
            '</p>' .
        '</div>'
    );
};

return [
    'id'       => 'whats-new',
    'type'     => 'info',
    'title'    => $manfiet_title_callback,
    'message'  => $manfiet_message_callback,
    'version'  => MANFIET_EXPENSE_TRACKER_VERSION,
    'priority' => 10,
];
