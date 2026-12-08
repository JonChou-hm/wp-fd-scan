<?php
if (!defined('ABSPATH')) exit; // Exit if accessed directly

include_once(plugin_dir_path(__FILE__) . 'reportholder.php'); 
include_once(plugin_dir_path(__FILE__) . '../../functions/getcurrency.php'); 
$currency = wp_kses_post(get_option('digages_direct_payments_currencies')); 
$currencysign = digages_get_currency_sign($currency); // Call a function to return the sign
//echo $currencysign;

?>
<div class="tumaz-direct-container">
<div class="wrap"> 

<div class="container-fluid text-start digage_reportbg">
<div class="rowt">

<!-- report top select part-->
<div class="colt-12 colt-sm-12 colts-md-12 colts-lg-12 digage_head_reportbg"> 
<div class="rowt revenue-report-filters">
<!-- Report select -->
<div class="colt-7 colt-sm-7 colts-md-7 colts-lg-7">
<div class="rowt"> 

<div class="colt-2t colt-sm-2t colts-md-2t colts-lg-2t digages-settings-overviewtext">
Overview
</div>

<div class="colt-5 colt-sm-5 colts-md-5 colts-lg-5">
 <span class="digages_record_date_selectbg">
 <select name="time_range" id="time_range" class="digages_record_date_select"> 
        <option value="today" selected>Today</option>
        <option value="yesterday">Yesterday</option>
        <option value="last_7_days">Last 7 days</option>
        <option value="this_month">This Month</option>
        <option value="this_year">This Year</option>
        <option value="all_time">All Time</option> 
    </select>
</span>
</div>

</div>
</div>


<!-- Report select -->
<div class="colt-5 colt-sm-5 colts-md-5 colts-lg-5 text-end"> 
<select name="currency" id="currency" class="digages_record_date_select2">
        <option value="<?php echo esc_html(get_option('digages_direct_payments_currencies')); ?>" selected><?php echo esc_html(get_option('digages_direct_payments_currencies')); ?></option>
        <!-- Add more currencies as needed -->
    </select>
</div>



</div>
</div>

<!-- report top select part-->


<!-- report details part-->
<div class="colt-12 colt-sm-12 colts-md-12 colts-lg-12 digage_head2_reportbg">
<div class="container text-center revenue-report-results">
<div class="rowt">
<!-- Report fetch -->
<div class="colt-12 colt-sm-4 colts-md-4 colts-lg-4">
    <div class="digages-report_fetchtxt"><i class="bi bi-check-circle-fill Confirmed"></i>  Total Revenue</div>
    <div class="digages-report_fetch"><?php echo wp_kses_post($currencysign); ?><span id="report-confirmed"><?php echo esc_html(number_format($confirmed_data['total_amount'], 2)); ?></span></div>
</div>


<!-- Report fetch -->
<div class="colt-12 colt-sm-4 colts-md-4 colts-lg-4">
    <div class="digages-report_fetchtxt"><span class="digages-report_fetchharsh">#</span> Total Volume</div>
    <div class="digages-report_fetch"><span id="report-records"><?php echo esc_html($total_records); ?></span></div>
</div>


<!-- Report fetch -->
<div class="colt-12 colt-sm-4 colts-md-4 colts-lg-4">
    <div class="digages-report_fetchtxt"><i class="bi bi-clock-fill Pending"></i> Pending Confirmation</div>
    <div class="digages-report_fetch"><?php echo wp_kses_post($currencysign); ?><span id="report-pending"><?php echo esc_html(number_format($pending_data['total_amount'], 2)); ?></span></div>
</div>



</div>
</div>
</div>


</div>
</div>
</div>
</div>