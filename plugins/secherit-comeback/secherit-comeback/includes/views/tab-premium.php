<?php
/**
 * Read-only preview of Comeback Premium. Static content and sample numbers only:
 * nothing here sends, saves or schedules anything.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
$comeback_url = 'https://secherit.dk/product/secherit-comeback-premium/';
$comeback_autos = array(
    array( __( 'Win-back', 'secherit-comeback' ), __( 'Emails customers automatically when they are overdue compared with their own rhythm.', 'secherit-comeback' ), true ),
    array( __( 'Follow-up', 'secherit-comeback' ), __( 'A friendly reminder if they did not order after the win-back email. Sent once.', 'secherit-comeback' ), true ),
    array( __( 'Thank you for ordering again', 'secherit-comeback' ), __( 'Sent the day after a customer\'s second order. Turns a new customer into a regular.', 'secherit-comeback' ), false ),
    array( __( 'VIP thank-you', 'secherit-comeback' ), __( 'A thank-you to your best customers, at most once a year.', 'secherit-comeback' ), true ),
    array( __( 'Bought once', 'secherit-comeback' ), __( 'A friendly hello to customers who bought once and never came back.', 'secherit-comeback' ), true ),
);
$comeback_sum = Comeback_Store::summary();
$comeback_vip_n = count( Comeback_Store::vips( 1000 ) );
$comeback_would = (int) $comeback_sum['at_risk'] + (int) $comeback_sum['one_time_lapsed'] + $comeback_vip_n;
$comeback_rows = array(
    array( __( 'Win-back', 'secherit-comeback' ), 48, 9, 4320 ),
    array( __( 'Follow-up', 'secherit-comeback' ), 31, 4, 1650 ),
    array( __( 'Thank you for ordering again', 'secherit-comeback' ), 22, 6, 2210 ),
    array( __( 'VIP thank-you', 'secherit-comeback' ), 12, 3, 1980 ),
);
?>
<div class="cb-notice cb-preview-banner"><strong><?php esc_html_e( 'Preview of Comeback Premium.', 'secherit-comeback' ); ?></strong> <?php esc_html_e( 'This is how it looks. Nothing on this page can be changed or sent.', 'secherit-comeback' ); ?> <a href="<?php echo esc_url( $comeback_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Learn more about Premium', 'secherit-comeback' ); ?></a></div>

<?php if ( $comeback_sum['customers'] ) : ?>
<section class="cb-card cb-yourshop">
  <div class="cb-card__head"><div><h2><?php esc_html_e( 'What Premium would do in your shop', 'secherit-comeback' ); ?></h2><p><?php esc_html_e( 'Calculated from your own orders right now. Nothing is sent.', 'secherit-comeback' ); ?></p></div></div>
  <ul class="cb-yourshop__list">
    <li><strong><?php echo esc_html( number_format_i18n( $comeback_sum['at_risk'] ) ); ?></strong><span><?php esc_html_e( 'win-back emails to regular customers who are overdue', 'secherit-comeback' ); ?></span></li>
    <li><strong><?php echo esc_html( number_format_i18n( $comeback_sum['one_time_lapsed'] ) ); ?></strong><span><?php esc_html_e( 'emails to customers who bought once and never came back', 'secherit-comeback' ); ?></span></li>
    <li><strong><?php echo esc_html( number_format_i18n( $comeback_vip_n ) ); ?></strong><span><?php esc_html_e( 'thank-you emails to your best customers', 'secherit-comeback' ); ?></span></li>
  </ul>
  <p class="cb-pad"><?php
    /* translators: 1: number of emails, 2: amount. */
    echo esc_html( Comeback_Admin::sentence( sprintf( __( 'That is %1$s emails, sent automatically within your limits. The overdue customers alone usually order for about %2$s.', 'secherit-comeback' ), number_format_i18n( $comeback_would ), Comeback_Admin::money( $comeback_sum['at_risk_value'] ) ) ) ); ?></p>
</section>
<?php endif; ?>

<section class="cb-card cb-preview">
  <div class="cb-card__head"><div><h2><?php esc_html_e( 'Automations', 'secherit-comeback' ); ?></h2><p><?php esc_html_e( 'Premium checks every hour and sends the right email at the right time, within your daily limit and sending hours.', 'secherit-comeback' ); ?></p></div></div>
  <ul class="cb-preview__list">
    <?php foreach ( $comeback_autos as $comeback_a ) : ?>
      <li><span class="cb-preview__switch<?php echo $comeback_a[2] ? ' is-on' : ''; ?>" aria-hidden="true"></span><div><strong><?php echo esc_html( $comeback_a[0] ); ?></strong><span class="cb-muted"><?php echo esc_html( $comeback_a[1] ); ?></span></div></li>
    <?php endforeach; ?>
  </ul>
  <p class="cb-muted cb-pad"><?php esc_html_e( 'Also included: one-time coupons, A/B testing of subject lines, a live email preview, safety limits (max emails per day, quiet hours, no weekends, excluded customers), a weekly report and a monthly "won back" report by email.', 'secherit-comeback' ); ?></p>
</section>

<section class="cb-card cb-preview">
  <div class="cb-card__head"><div><h2><?php esc_html_e( 'Results', 'secherit-comeback' ); ?></h2><p><?php esc_html_e( 'Example: what came back in 30 days.', 'secherit-comeback' ); ?></p></div></div>
  <table class="cb-table">
    <thead><tr><th><?php esc_html_e( 'Email', 'secherit-comeback' ); ?></th><th><?php esc_html_e( 'Sent', 'secherit-comeback' ); ?></th><th><?php esc_html_e( 'Came back', 'secherit-comeback' ); ?></th><th><?php esc_html_e( 'Revenue', 'secherit-comeback' ); ?></th></tr></thead>
    <tbody>
    <?php foreach ( $comeback_rows as $comeback_r ) : ?>
      <tr><td><strong><?php echo esc_html( $comeback_r[0] ); ?></strong></td><td><?php echo esc_html( number_format_i18n( $comeback_r[1] ) ); ?></td><td><?php echo esc_html( number_format_i18n( $comeback_r[2] ) ); ?></td><td><strong><?php echo wp_kses_post( wc_price( $comeback_r[3] ) ); ?></strong></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>

<p class="cb-save-row"><a class="button button-primary button-large" href="<?php echo esc_url( $comeback_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'See Comeback Premium', 'secherit-comeback' ); ?></a></p>
