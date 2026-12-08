<?php
if (!defined('ABSPATH')) exit; // Exit if accessed directly

$headerdetails = '
<!DOCTYPE html>
<html>
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
</head>
<body style="background-color:#f4f4f4; font-family:Arial, sans-serif; margin:0; padding:0" bgcolor="#f4f4f4">
  <div class="email-container" style="background-color:#fff; margin:0 auto; max-width:600px; padding:20px; padding-bottom:129px; padding-top:34px" bgcolor="#ffffff">
    <!-- Header -->
    <div class="header" style="border-bottom:2px solid #222; color:#1D2327; font-size:20px; font-weight:600; line-height:28px; margin-bottom:20px; padding-bottom:16px; text-align:center" align="center">' . esc_html(get_bloginfo('name')) . '</div>

    <!-- Main Content -->
    <div class="content" style="padding-bottom:24px; text-align:center" align="center">
      <div class="pay" style="color:#1D2327; font-size:20px; font-weight:600; line-height:28px; padding-bottom:20px; text-align:center" align="center">Payment Confirmed!</div>
      <div class="deta" style="color:#1D2327; font-size:14px; font-weight:400; line-height:22px; text-align:center" align="center">Hello '.esc_html($record['first_name']) .', your payment has been confirmed. See details below:</div>
      <div class="amount" style="color:#1D2327; font-size:24px; font-weight:700; line-height:29px; padding-bottom:24px; padding-top:12px; text-align:center" align="center">' . esc_html(get_option('digages_direct_payments_currencies')) . ' ' . esc_html(number_format((float) $record['amount'], 2)) . '</div>

      <div>
        <div style="background-color:#fff;width:152px;margin-left:auto;margin-right:auto;font-weight: 500;font-size: 13px;line-height: 20px;text-align: center;color: #1D2327;margin-top:-10px !important;">PAYMENT DETAILS</div>
      </div>

      <!-- Payment Details -->
      <table class="details-table" style="background-color:#F6F7F7; border-collapse:collapse; margin-top:20px; width:100%" bgcolor="#F6F7F7" width="100%">
        <tr>
          <th style="border-top:1px solid #F6F7F7; font-size:14px; padding:16px; text-align:left" align="left">Amount paid</th>
          <td style="border-top:1px solid #F6F7F7; font-size:14px; padding:16px; text-align:right" align="right">' . esc_html(get_option('digages_direct_payments_currencies')).' ' . esc_html(number_format((float) $record['amount'], 2)) . '</td>
        </tr>
        <tr>
          <th style="border-top:1px solid #F6F7F7; font-size:14px; padding:16px; text-align:left" align="left">Payment method</th>
          <td style="border-top:1px solid #F6F7F7; font-size:14px; padding:16px; text-align:right" align="right">' . esc_html($record['account_provider']) . '</td>
        </tr>
        <tr>
          <th style="border-top:1px solid #F6F7F7; font-size:14px; padding:16px; text-align:left" align="left">Date</th>
          <td style="border-top:1px solid #F6F7F7; font-size:14px; padding:16px; text-align:right" align="right">' . esc_html($record['created_at']) . '</td>
        </tr>
      </table>
    </div>

    <div width="100%" style="border-bottom: 1px solid #F0F0F1;"></div>
    <!-- Footer -->
    <div class="support" style="color:#1D2327; font-size:13px; font-style:normal; font-weight:400; line-height:20px; padding-bottom:20px; padding-top:20px; text-align:center" align="center">
      If you have questions or issues with this payment, please email us at ' . esc_attr(get_option('digages_direct_payments_support_email')) . '
    </div>
    <div width="100%" style="border-bottom: 1px solid #F0F0F1;"></div>
    <div class="footer" style="color:#50575E; font-size:12px; font-style:normal; font-weight:400; padding-top:20px; text-align:center" align="center">
      ' . wp_kses_post(get_option('digages_direct_payments_footer_text')) . '
    </div>
  </div>
</body>
</html>
';
?>