<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cb-settings">
  <?php wp_nonce_field( 'comeback_settings' ); ?><input type="hidden" name="action" value="comeback_settings">
  <section class="cb-card">
    <div class="cb-card__head"><div><h2><?php esc_html_e( 'Win-back email', 'secherit-comeback' ); ?></h2>
    <p><?php esc_html_e( 'Write it like you would to a regular customer. Short and personal works best.', 'secherit-comeback' ); ?></p></div></div>
    <div class="cb-fields">
      <label for="cb-subject"><?php esc_html_e( 'Subject', 'secherit-comeback' ); ?></label>
      <input id="cb-subject" type="text" name="subject" value="<?php echo esc_attr( $s['subject'] ); ?>" maxlength="150">
      <label for="cb-heading"><?php esc_html_e( 'Heading in the email', 'secherit-comeback' ); ?></label>
      <input id="cb-heading" type="text" name="heading" value="<?php echo esc_attr( $s['heading'] ); ?>" maxlength="150">
      <label for="cb-body"><?php esc_html_e( 'Message', 'secherit-comeback' ); ?></label>
      <textarea id="cb-body" name="body" rows="10"><?php echo esc_textarea( $s['body'] ); ?></textarea>
      <p class="cb-help"><?php esc_html_e( 'You can use:', 'secherit-comeback' ); ?> <code>{first_name}</code> <code>{store_name}</code> <code>{shop_url}</code> <code>{coupon_code}</code> <code>{coupon_block}</code>. <?php esc_html_e( '{coupon_block} becomes one sentence with the discount and code, or nothing when coupons are off. An unsubscribe link is always added at the bottom.', 'secherit-comeback' ); ?></p>
    </div>
  </section>

  <section class="cb-card">
    <div class="cb-card__head"><div><h2><?php esc_html_e( 'Personal coupon', 'secherit-comeback' ); ?></h2>
    <p><?php esc_html_e( 'A small, time-limited thank you makes customers much more likely to come back.', 'secherit-comeback' ); ?></p></div></div>
    <div class="cb-fields">
      <label class="cb-check"><input type="checkbox" name="coupon_enabled" value="1" <?php checked( ! empty( $s['coupon_enabled'] ) ); ?>> <?php esc_html_e( 'Include a one-time coupon in the email', 'secherit-comeback' ); ?></label>
      <div class="cb-row">
        <div><label for="cb-ctype"><?php esc_html_e( 'Discount type', 'secherit-comeback' ); ?></label>
          <select id="cb-ctype" name="coupon_type"><option value="percent" <?php selected( $s['coupon_type'], 'percent' ); ?>><?php esc_html_e( 'Percentage', 'secherit-comeback' ); ?></option><option value="fixed" <?php selected( $s['coupon_type'], 'fixed' ); ?>><?php esc_html_e( 'Fixed amount', 'secherit-comeback' ); ?></option></select></div>
        <div><label for="cb-camount"><?php esc_html_e( 'Amount', 'secherit-comeback' ); ?></label><input id="cb-camount" type="number" min="0" step="0.01" name="coupon_amount" value="<?php echo esc_attr( $s['coupon_amount'] ); ?>"></div>
        <div><label for="cb-cdays"><?php esc_html_e( 'Valid for (days)', 'secherit-comeback' ); ?></label><input id="cb-cdays" type="number" min="1" max="365" name="coupon_days" value="<?php echo esc_attr( $s['coupon_days'] ); ?>"></div>
      </div>
      <p class="cb-help"><?php esc_html_e( 'Each coupon works once, only for that customer\'s email address, and cannot be combined with other coupons.', 'secherit-comeback' ); ?></p>
    </div>
  </section>

  <section class="cb-card">
    <div class="cb-card__head"><div><h2><?php esc_html_e( 'When is a customer at risk?', 'secherit-comeback' ); ?></h2>
    <p><?php esc_html_e( 'The defaults work for most shops. Change them only if your customers buy very often or very rarely.', 'secherit-comeback' ); ?></p></div></div>
    <div class="cb-fields">
      <div class="cb-row">
        <div><label for="cb-risk"><?php esc_html_e( 'At risk after (x usual gap)', 'secherit-comeback' ); ?></label><input id="cb-risk" type="number" min="1.1" max="5" step="0.1" name="risk_factor" value="<?php echo esc_attr( $s['risk_factor'] ); ?>"></div>
        <div><label for="cb-min"><?php esc_html_e( 'But never before (days)', 'secherit-comeback' ); ?></label><input id="cb-min" type="number" min="7" max="365" name="min_days" value="<?php echo esc_attr( $s['min_days'] ); ?>"></div>
        <div><label for="cb-lostf"><?php esc_html_e( 'Lost after (x usual gap)', 'secherit-comeback' ); ?></label><input id="cb-lostf" type="number" min="2" max="20" step="0.5" name="lost_factor" value="<?php echo esc_attr( $s['lost_factor'] ); ?>"></div>
        <div><label for="cb-lostd"><?php esc_html_e( 'Or after (days)', 'secherit-comeback' ); ?></label><input id="cb-lostd" type="number" min="60" max="1095" name="lost_days" value="<?php echo esc_attr( $s['lost_days'] ); ?>"></div>
        <div><label for="cb-vip"><?php esc_html_e( 'Best customers (top %)', 'secherit-comeback' ); ?></label><input id="cb-vip" type="number" min="1" max="50" name="vip_share" value="<?php echo esc_attr( $s['vip_share'] ); ?>"></div>
      </div>
      <p class="cb-help"><?php esc_html_e( 'Example with the defaults: a customer who orders every 20 days is at risk after 30 days without an order, and lost after 80 days.', 'secherit-comeback' ); ?></p>
    </div>
  </section>
  <p class="cb-save-row"><button type="submit" class="button button-primary button-large"><?php esc_html_e( 'Save settings', 'secherit-comeback' ); ?></button>
  <button type="submit" form="cb-test-form" class="button button-large"><?php esc_html_e( 'Send a test to me', 'secherit-comeback' ); ?></button>
  <span class="cb-muted"><?php esc_html_e( 'Save first, then send a test to see your changes.', 'secherit-comeback' ); ?></span></p>
</form>
<form id="cb-test-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" hidden>
  <?php wp_nonce_field( 'comeback_test' ); ?><input type="hidden" name="action" value="comeback_test"><input type="hidden" name="customer" value="0">
</form>
