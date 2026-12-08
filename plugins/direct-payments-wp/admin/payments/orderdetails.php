<?php
if (!defined('ABSPATH')) exit; // Exit if accessed directly

add_action('wp_ajax_fetch_record_details', 'digages_dp_fetch_record_details_callback');

function digages_dp_fetch_record_details_callback() {
    global $wpdb;
    
    
// Verify the nonce before processing form data
if (isset($_GET['_ajax_nonce']) && !wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_ajax_nonce'])), 'digages_modal_nonce')) {
    wp_die('Nonce verification failed');
}

    // Get the record ID from the AJAX request
    $record_id = isset($_POST['id']) ? intval($_POST['id']) : 0;
    $table_name = $wpdb->prefix . 'digages_direct_payment';

    // Fetch the record details from the database
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
    $record = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id = %d",$table_name, $record_id), ARRAY_A);
    if ($record) {
$form_id = esc_html($record['digages_form_id']);
$forms = get_option('digages_dp_saved_forms', []);
// Retrieve the form's name
$form_data = $forms[$form_id];
$form_name = isset($form_data['name']) ? $form_data['name'] : '';
// Return or display the redirect URL securely
        ?>

<div class="text-start">
                <div class="rowt rowt-colts-1 rowt-colts-sm-2 rowt-colts-md-2">
                    <div class="colt tuma_desttp"> 
                <div class="rowt rowt-colts-1 rowt-colts-sm-1 rowt-colts-md-1">
                <div class="colt tuma_desttp2">Full name</div><div class="colt tuma_desttp3"><?php echo esc_html($record['first_name']).' '.esc_html($record['last_name']); ?></div></div></div>
 
                    <div class="colt tuma_desttp"> 
                <div class="rowt rowt-colts-1 rowt-colts-sm-1 rowt-colts-md-1">
                <div class="colt tuma_desttp2">Amount</div><div class="colt tuma_desttp3">
                    <?php echo esc_html(get_option('digages_direct_payments_currencies')).esc_html(number_format((float) $record['amount'], 2)); ?> | <span class="links"><?php echo esc_html($form_name); ?></span></div></div></div>
 
                    <div class="colt tuma_desttp"> 
                <div class="rowt rowt-colts-1 rowt-colts-sm-1 rowt-colts-md-1">
                <div class="colt tuma_desttp2">Date</div><div class="colt tuma_desttp3"><?php echo esc_html($record['created_at']); ?></div></div></div>
 
                    <div class="colt tuma_desttp"> 
                <div class="colt"><p><div class="colt tuma_desttp2">Payment status</div>
                <span class="status-text text-capitalize piip status-text<?php echo esc_html($record['status']); ?>">
                    <?php
                    $paystatus = esc_html($record['status']);
                            ?>
                    <?php 
                    if($paystatus == 'Confirmed')
                    {
                    ?>
                    <i class="bi bi-check-circle-fill Confirmed"></i> Confirmed 
                    <?php
                    }
                    elseif($paystatus == 'Cancelled')
                    {
                    ?>
                    <i class="bi bi-x-circle-fill Cancelled"></i> Cancelled
                    <?php
                    }
                    else
                    {
                    ?>
                    <i class="bi bi-clock-fill Pending"></i> Pending

                    <?php
                    } 
                    ?>     </span></div></div>
                    
                <div class="colt tuma_desttp"> 
                <div class="rowt rowt-colts-1 rowt-colts-sm-1 rowt-colts-md-1">
                <div class="colt tuma_desttp2">Email address</div><div class="colt tuma_desttp3"><?php echo esc_html($record['email']); ?></div></div></div>

  
                    <div class="colt tuma_desttp"> 
                <div class="rowt rowt-colts-1 rowt-colts-sm-1 rowt-colts-md-1">
                <div class="colt tuma_desttp2">Phone</div>
                <div class="colt tuma_desttp3">
                    <?php 
                    if($record['phone'] != '') {
                    echo esc_html($record['phone']);
                    }
                    else {
                        echo '-';
                        }
                    ?>

                </div></div></div>

 
                </div>
            </div>

            
            <div class="text-start">
                <div class="rowt rowt-colts-1 rowt-colts-sm-1 rowt-colts-md-1">
                <div class="colt tuma_desttp"> 
                <div class="rowt rowt-colts-1 rowt-colts-sm-1 rowt-colts-md-1">

                <div class="colt tuma_desttp2">Payment method</div>
                <div class="colt tuma_desttp3">
                <?php echo esc_html($record['account_provider']). ' | '.esc_html($record['account_number'])
                     .' | ' .esc_html($record['account_name']); ?>
                </div>

                </div>
                </div>
                </div>

<div class="rowt rowt-colts-1 rowt-colts-sm-2 rowt-colts-md-2">
                    <div class="colt tuma_desttp"> 
                <div class="rowt rowt-colts-1 rowt-colts-sm-1 rowt-colts-md-1">
                <div class="colt tuma_desttp2">Payment proof</div>
                <div class="colt tuma_desttp3">
                    <?php 
                        $order_id = esc_html($record['transaction_id']);
                        $digages_screenshots = $wpdb->prefix . 'digages_screenshots';
                        // Fetch the record details from the database    
                        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
                        $trnsid = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE order_id = %s",$digages_screenshots, $order_id), ARRAY_A);
                        if ($trnsid) {
                            $screenshots = $trnsid['screenshot_url'];
                            ?>
                            <a href="<?php echo esc_url($screenshots); ?>" target="_blank" class="digageslinka" >View Payment Proof</a>
                            <?php
                        }
                        else
                        {
                            echo 'No payment proof available.';
                        }  
                        ?><p>
                </div></div></div>
 
                    <div class="colt tuma_desttp"> 
                <div class="rowt rowt-colts-1 rowt-colts-sm-1 rowt-colts-md-1">
                <div class="colt tuma_desttp2">Payment description</div><div class="colt tuma_desttp3">
                    <?php 
                    if($record['description'] != '') {
                    echo esc_html($record['description']);
                    }
                    else {
                        echo '-';
                        }
                    ?>
                </div></div></div>
 
                </div>

                
            </div>
            </div>

<?php
  } else {
        echo '<p>No details found for this record.</p>';
    }

    // Always exit to avoid a 0 response
    wp_die();
}

// Status admin popup show

add_action('wp_ajax_digages_fetch_record_admin_status', 'digages_fetch_record_admin_status_callback');

function digages_fetch_record_admin_status_callback() {
    global $wpdb;

    
// Verify the nonce before processing form data
if (isset($_GET['_ajax_nonce']) && !wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_ajax_nonce'])), 'digages_modal_nonce')) {
    wp_die('Nonce verification failed');
}
    // Get the record ID from the AJAX request
$record_id = isset($_POST['id']) ? intval($_POST['id']) : 0;
    $table_name = $wpdb->prefix . 'digages_direct_payment';

    // Fetch the record details from the database
    
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
    $record = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id = %d",$table_name, $record_id), ARRAY_A);
    if ($record) {
        $paystatus = esc_html($record['status']);
        ?>
<div class="<?php echo esc_html($record['status']); ?>">
<span class="status-text<?php echo esc_html($record['status']); ?>">
<?php 
if($paystatus == 'Confirmed')
{
?>
  <i class="bi bi-check-circle-fill Confirmed"></i> Confirmed 
<?php
}
elseif($paystatus == 'Cancelled')
{
?>
  <i class="bi bi-x-circle-fill Cancelled"></i> Cancelled
<?php
}
else
{
?>
<i class="bi bi-clock-fill Pending"></i> Pending

<?php
} 
?>
</span>
</div>
<?php
  } else {
        echo '<p>Pending</p>';
    }

    // Always exit to avoid a 0 response
    wp_die();
}


add_action('wp_ajax_update_record_status', 'digages_dp_update_record_status_callback');

function digages_dp_update_record_status_callback() {
    global $wpdb;

    
// Verify the nonce before processing form data
if (isset($_GET['_ajax_nonce']) && !wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_ajax_nonce'])), 'digages_modal_nonce')) {
    wp_die('Nonce verification failed');
}
    // Get the record ID and new status from the AJAX request
    $record_id = isset($_POST['id']) ? intval($_POST['id']) : 0;
    $new_status = isset($_POST['status']) ? sanitize_text_field(wp_unslash($_POST['status'])) : '';
    $table_name = $wpdb->prefix . 'digages_direct_payment';
 
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
    $updated = $wpdb->update(
        $table_name,
        array('status' => $new_status),
        array('id' => $record_id),
        array('%s'),
        array('%d')
    );

    // Fetch the record details from the database
    
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
    $record = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id = %d",$table_name, $record_id), ARRAY_A);
 

        if ($updated) {
            if($new_status =='Confirmed')
                {
                    include_once(plugin_dir_path(__FILE__) . 'emailsend.php');
                }

            echo 'Status updated successfully.';
        } else {
            echo 'Failed to update status.';
        }



    // Always exit to avoid a 0 response
    wp_die();
}
?>