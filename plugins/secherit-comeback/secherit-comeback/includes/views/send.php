<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
$comeback_row = Comeback_Store::get_customer_by_id( absint( $_GET['customer'] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$comeback_error = sanitize_text_field( wp_unslash( $_GET['error'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$comeback_return = sanitize_key( wp_unslash( $_GET['return'] ?? 'at-risk' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
if ( ! $comeback_row ) {
    echo '<section class="cb-card"><p class="cb-pad">' . esc_html__( 'Customer not found.', 'secherit-comeback' ) . '</p></section>';
    return;
}
$comeback_example = ! empty( $s['coupon_enabled'] ) ? 'COMEBACK-' . strtoupper( substr( md5( $comeback_row->email ), 0, 6 ) ) : '';
$comeback_mail = Comeback_Mailer::compose( $comeback_row, $comeback_example, $s );
$comeback_gap = Comeback_Store::usual_gap( $comeback_row );
?>
<p><a class="cb-link" href="<?php echo esc_url( Comeback_Admin::url( array( 'tab' => $comeback_return ) ) ); ?>">‹ <?php esc_html_e( 'Back', 'secherit-comeback' ); ?></a></p>
<?php if ( $comeback_error ) : ?><div class="cb-notice cb-notice--error" role="alert"><?php echo esc_html( $comeback_error ); ?></div><?php endif; ?>
<div class="cb-grid cb-grid--send">
  <section class="cb-card">
    <div class="cb-card__head"><div><h2><?php echo esc_html( $comeback_row->name ?: $comeback_row->email ); ?></h2><p><?php echo esc_html( $comeback_row->email ); ?></p></div></div>
    <dl class="cb-facts">
      <dt><?php esc_html_e( 'Orders', 'secherit-comeback' ); ?></dt><dd><?php echo esc_html( number_format_i18n( $comeback_row->orders_count ) ); ?></dd>
      <dt><?php esc_html_e( 'Spent', 'secherit-comeback' ); ?></dt><dd><?php echo esc_html( Comeback_Admin::money( $comeback_row->total_spent ) ); ?></dd>
      <dt><?php esc_html_e( 'Usually orders every', 'secherit-comeback' ); ?></dt><dd><?php echo null === $comeback_gap ? '–' : esc_html( sprintf( /* translators: %s: days. */ _n( '%s day', '%s days', (int) round( $comeback_gap ), 'secherit-comeback' ), number_format_i18n( round( $comeback_gap ) ) ) ); ?></dd>
      <dt><?php esc_html_e( 'Last order', 'secherit-comeback' ); ?></dt><dd><?php echo esc_html( Comeback_Admin::date( $comeback_row->last_order ) ); ?>
        <?php $comeback_order = $comeback_row->last_order_id ? wc_get_order( (int) $comeback_row->last_order_id ) : null; if ( $comeback_order ) : ?> · <a href="<?php echo esc_url( $comeback_order->get_edit_order_url() ); ?>" class="cb-order-link"><?php
        /* translators: %d: order number. */
        echo esc_html( sprintf( __( 'Order #%d', 'secherit-comeback' ), (int) $comeback_row->last_order_id ) ); ?></a><?php endif; ?></dd>
      <dt><?php esc_html_e( 'Previous win-back emails', 'secherit-comeback' ); ?></dt><dd><?php echo esc_html( number_format_i18n( $comeback_row->email_count ) ); ?></dd>
    </dl>
    <?php if ( (int) $comeback_row->unsubscribed ) : ?>
      <p class="cb-notice cb-notice--error"><?php esc_html_e( 'This customer has asked not to receive these emails.', 'secherit-comeback' ); ?></p>
    <?php else : ?>
      <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cb-send">
        <?php wp_nonce_field( 'comeback_send' ); ?>
        <input type="hidden" name="action" value="comeback_send"><input type="hidden" name="customer" value="<?php echo esc_attr( $comeback_row->id ); ?>"><input type="hidden" name="return" value="<?php echo esc_attr( $comeback_return ); ?>">
        <?php if ( ! empty( $s['coupon_enabled'] ) ) : ?>
          <p class="cb-muted"><?php
          /* translators: 1: discount, 2: days. */
          echo esc_html( sprintf( __( 'A personal coupon (%1$s, single use, valid for %2$d days, only for this email address) is created when you send.', 'secherit-comeback' ), 'percent' === $s['coupon_type'] ? wc_format_decimal( $s['coupon_amount'], 0 ) . '%' : Comeback_Admin::money( $s['coupon_amount'] ), (int) $s['coupon_days'] ) ); ?></p>
        <?php endif; ?>
        <div class="cb-send__buttons">
          <button type="submit" class="button button-primary button-hero"><?php
          /* translators: %s: customer first name. */
          echo esc_html( sprintf( __( 'Send to %s', 'secherit-comeback' ), Comeback_Mailer::first_name( $comeback_row ) ) ); ?></button>
          <button type="submit" form="cb-test-form" class="button button-hero"><?php esc_html_e( 'Send a test to me', 'secherit-comeback' ); ?></button>
        </div>
        <a class="cb-link" href="<?php echo esc_url( Comeback_Admin::url( array( 'tab' => 'settings' ) ) ); ?>"><?php esc_html_e( 'Edit the email text', 'secherit-comeback' ); ?></a>
      </form>
      <form id="cb-test-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" hidden>
        <?php wp_nonce_field( 'comeback_test' ); ?>
        <input type="hidden" name="action" value="comeback_test"><input type="hidden" name="customer" value="<?php echo esc_attr( $comeback_row->id ); ?>"><input type="hidden" name="return" value="<?php echo esc_attr( $comeback_return ); ?>">
      </form>
      <?php if ( ! Comeback_Admin::has_smtp_plugin() && ! $comeback_row->email_count ) : ?>
        <p class="cb-tip"><?php
        /* translators: %s: the current user's email address. */
        echo esc_html( sprintf( __( 'Tip: send a test to yourself (%s) first. Many websites cannot send email reliably until an SMTP plugin is set up.', 'secherit-comeback' ), wp_get_current_user()->user_email ) ); ?></p>
      <?php endif; ?>
    <?php endif; ?>
  </section>
  <section class="cb-card cb-preview">
    <div class="cb-card__head"><div><h2><?php esc_html_e( 'Preview', 'secherit-comeback' ); ?></h2><p><?php esc_html_e( 'The email is sent with your WooCommerce email design.', 'secherit-comeback' ); ?></p></div></div>
    <div class="cb-mail">
      <div class="cb-mail__subject"><span><?php esc_html_e( 'Subject:', 'secherit-comeback' ); ?></span> <?php echo esc_html( $comeback_mail['subject'] ); ?></div>
      <div class="cb-mail__body"><h3><?php echo esc_html( $comeback_mail['heading'] ); ?></h3><?php echo wp_kses_post( $comeback_mail['html'] ); ?></div>
    </div>
    <?php if ( $comeback_example ) : ?><p class="cb-muted cb-pad"><?php esc_html_e( 'The coupon code in the preview is an example. A new code is created when you send.', 'secherit-comeback' ); ?></p><?php endif; ?>
  </section>
</div>
