<?php
if (!defined('ABSPATH')) exit; // Exit if accessed directly

function digages_direct_payments_records() {
        global $wpdb;
    
        // Table name
        $table_name = $wpdb->prefix . 'digages_direct_payment';
    
        // Fetch data
// phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $results = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM %i ORDER BY created_at DESC",$table_name
        ),
          ARRAY_A
         );
    ?>

        <div class="wrap">
        <h1>Direct Payment</h1>
        <table class="widefat fixed striped">
        <thead>
        <tr>
        <th>ID</th>
        <th>Status</th>
        <th>Full Name</th>
        <th>Email</th>
        <th>Phone</th>
        <th>Amount</th>
        <th>Account Number</th>
        <th>Created At</th>
        </tr>
        </thead>
        <tbody>
    <?php
        // Check if results exist
        if ( $results ) {
            foreach ( $results as $row ) {
                ?>
                <tr>
                <td><?php echo esc_html( $row['id'] ); ?></td>
                <td><?php echo esc_html( $row['status'] ); ?></td>
                <td><?php echo esc_html( $row['full_name'] ); ?></td>
                <td><?php echo esc_html( $row['email'] ); ?></td>
                <td><?php echo esc_html( $row['phone'] ); ?></td>
                <td><?php echo esc_html( $row['amount'] ); ?></td>
                <td><?php echo esc_html( $row['account_number'] ); ?></td>
                <td><?php echo esc_html( $row['created_at'] ); ?></td>
                </tr>
                <?php
            }
        } else {
            ?>
            <tr><td colspan="8">No data found.</td></tr>
        <?php
        }
    ?>
        </tbody>
        </table>
        </div>
    <?php
    }
?>