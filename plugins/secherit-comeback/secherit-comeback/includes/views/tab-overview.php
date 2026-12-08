<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
$comeback_sum = Comeback_Store::summary( true );
$comeback_risk = Comeback_Store::in_segment( 'at_risk', 5 );
$comeback_vips = Comeback_Store::vips( 5 );
?>
<?php if ( ! $comeback_sum['customers'] ) : ?>
  <section class="cb-card cb-empty">
    <h2><?php esc_html_e( 'No paying customers yet', 'secherit-comeback' ); ?></h2>
    <p><?php esc_html_e( 'That is completely normal for a new shop. Here is what happens next:', 'secherit-comeback' ); ?></p>
    <ol class="cb-empty__steps">
      <li><?php esc_html_e( 'When customers pay for orders, Comeback picks them up automatically. You do not have to do anything.', 'secherit-comeback' ); ?></li>
      <li><?php esc_html_e( 'After a customer\'s second order, Comeback knows how often they usually buy.', 'secherit-comeback' ); ?></li>
      <li><?php esc_html_e( 'If they are later than usual, they show up under "At risk", ready for a personal email.', 'secherit-comeback' ); ?></li>
    </ol>
    <p><a class="button" href="<?php echo esc_url( Comeback_Admin::url( array( 'tab' => 'settings' ) ) ); ?>"><?php esc_html_e( 'Prepare your email in the meantime', 'secherit-comeback' ); ?></a></p>
  </section>
<?php else : ?>
  <?php if ( $comeback_sum['at_risk'] ) : ?>
  <section class="cb-value">
    <strong><?php
      /* translators: %s: number of customers. */
      echo esc_html( sprintf( _n( '%s regular customer is about to stop buying.', '%s regular customers are about to stop buying.', $comeback_sum['at_risk'], 'secherit-comeback' ), number_format_i18n( $comeback_sum['at_risk'] ) ) ); ?></strong>
    <span><?php
      /* translators: 1: amount they have spent before, 2: value of their next order. */
      echo esc_html( Comeback_Admin::sentence( sprintf( __( 'Together they have bought for %1$s before. Their next orders are usually worth about %2$s.', 'secherit-comeback' ), Comeback_Admin::money( $comeback_sum['at_risk_spent'] ), Comeback_Admin::money( $comeback_sum['at_risk_value'] ) ) ) ); ?></span>
    <a class="button button-primary" href="<?php echo esc_url( Comeback_Admin::url( array( 'tab' => 'at-risk' ) ) ); ?>"><?php esc_html_e( 'See who they are', 'secherit-comeback' ); ?></a>
  </section>
  <?php endif; ?>
  <section class="cb-kpis">
    <div class="cb-kpi"><span><?php esc_html_e( 'Customers', 'secherit-comeback' ); ?> <span class="cb-info" tabindex="0" role="img" aria-label="<?php esc_attr_e( 'People who have paid for at least one order. Recognised by email address, so guest orders count too.', 'secherit-comeback' ); ?>">i</span></span><strong><?php echo esc_html( number_format_i18n( $comeback_sum['customers'] ) ); ?></strong><small><?php
      /* translators: %s: number of orders. */
      echo esc_html( sprintf( __( '%s paid orders', 'secherit-comeback' ), number_format_i18n( $comeback_sum['orders'] ) ) ); ?></small></div>
    <div class="cb-kpi"><span><?php esc_html_e( 'Buy again', 'secherit-comeback' ); ?> <span class="cb-info" tabindex="0" role="img" aria-label="<?php esc_attr_e( 'Share of customers with more than one paid order.', 'secherit-comeback' ); ?>">i</span></span><strong><?php echo esc_html( $comeback_sum['repeat_rate'] ); ?>%</strong><small><?php
      /* translators: %s: number of customers. */
      echo esc_html( sprintf( __( '%s repeat customers', 'secherit-comeback' ), number_format_i18n( $comeback_sum['repeat'] ) ) ); ?></small></div>
    <div class="cb-kpi"><span><?php esc_html_e( 'Value per customer', 'secherit-comeback' ); ?> <span class="cb-info" tabindex="0" role="img" aria-label="<?php esc_attr_e( 'Average amount a customer has spent in total, after refunds.', 'secherit-comeback' ); ?>">i</span></span><strong><?php echo esc_html( Comeback_Admin::money( $comeback_sum['avg_customer_value'] ) ); ?></strong><small><?php
      /* translators: %s: average order value. */
      echo esc_html( sprintf( __( '%s per order', 'secherit-comeback' ), Comeback_Admin::money( $comeback_sum['avg_order_value'] ) ) ); ?></small></div>
    <div class="cb-kpi cb-kpi--good"><span><?php esc_html_e( 'Won back this month', 'secherit-comeback' ); ?> <span class="cb-info" tabindex="0" role="img" aria-label="<?php esc_attr_e( 'Orders placed this month within 30 days after a win-back email.', 'secherit-comeback' ); ?>">i</span></span><strong><?php echo esc_html( Comeback_Admin::money( $comeback_sum['won_back_month_value'] ) ); ?></strong><small><?php
      /* translators: %s: number of customers. */
      echo esc_html( sprintf( _n( '%s customer came back', '%s customers came back', $comeback_sum['won_back_month'], 'secherit-comeback' ), number_format_i18n( $comeback_sum['won_back_month'] ) ) ); ?></small></div>
  </section>

  <div class="cb-grid">
    <section class="cb-card">
      <div class="cb-card__head">
        <div><h2><?php esc_html_e( 'About to stop buying', 'secherit-comeback' ); ?></h2>
        <p><?php esc_html_e( 'Repeat customers who are well past the time they usually order again.', 'secherit-comeback' ); ?></p></div>
        <a class="cb-link" href="<?php echo esc_url( Comeback_Admin::url( array( 'tab' => 'at-risk' ) ) ); ?>"><?php
          /* translators: %s: number of customers. */
          echo esc_html( sprintf( __( 'See all %s', 'secherit-comeback' ), number_format_i18n( $comeback_sum['at_risk'] ) ) ); ?> ›</a>
      </div>
      <?php if ( $comeback_risk ) : ?>
        <?php $comeback_rows = $comeback_risk; $comeback_return = 'overview'; require COMEBACK_DIR . 'includes/views/risk-table.php'; ?>
      <?php else : ?>
        <p class="cb-ok"><?php esc_html_e( 'Nobody is overdue right now. Your repeat customers are ordering on time.', 'secherit-comeback' ); ?></p>
      <?php endif; ?>
    </section>

    <section class="cb-card">
      <div class="cb-card__head"><div><h2><?php esc_html_e( 'Your customers', 'secherit-comeback' ); ?></h2><p><?php esc_html_e( 'Grouped by how they buy.', 'secherit-comeback' ); ?></p></div></div>
      <ul class="cb-segments">
        <?php
        $comeback_segs = array(
            'active' => __( 'Buy again on their usual rhythm.', 'secherit-comeback' ),
            'at_risk' => __( 'Overdue compared with their usual rhythm.', 'secherit-comeback' ),
            'lost' => __( 'Have not ordered for a very long time.', 'secherit-comeback' ),
            'one_time' => __( 'Ordered once, recently.', 'secherit-comeback' ),
            'one_time_lapsed' => __( 'Ordered once and never came back.', 'secherit-comeback' ),
        );
        foreach ( $comeback_segs as $comeback_seg => $comeback_help ) :
            $comeback_n = (int) $comeback_sum[ $comeback_seg ];
            $comeback_pct = $comeback_sum['customers'] ? round( 100 * $comeback_n / $comeback_sum['customers'] ) : 0;
            ?>
          <li>
            <a href="<?php echo esc_url( Comeback_Admin::url( array( 'tab' => 'customers', 'segment' => $comeback_seg ) ) ); ?>">
              <span class="cb-pill cb-pill--<?php echo esc_attr( $comeback_seg ); ?>"><?php echo esc_html( Comeback_Admin::segment_label( $comeback_seg ) ); ?></span>
              <span class="cb-seg-help"><?php echo esc_html( $comeback_help ); ?></span>
              <strong><?php echo esc_html( number_format_i18n( $comeback_n ) ); ?></strong>
            </a>
            <span class="cb-bar cb-bar--<?php echo esc_attr( $comeback_seg ); ?>"><span style="width:<?php echo esc_attr( $comeback_pct ); ?>%"></span></span>
          </li>
        <?php endforeach; ?>
      </ul>
    </section>
  </div>

  <section class="cb-card">
    <div class="cb-card__head"><div><h2><?php esc_html_e( 'Best customers', 'secherit-comeback' ); ?></h2><p><?php esc_html_e( 'The repeat customers who have spent the most. Worth looking after.', 'secherit-comeback' ); ?></p></div>
      <a class="cb-link" href="<?php echo esc_url( Comeback_Admin::url( array( 'tab' => 'customers', 'segment' => 'vip' ) ) ); ?>"><?php esc_html_e( 'See all', 'secherit-comeback' ); ?> ›</a></div>
    <?php if ( $comeback_vips ) : ?>
      <table class="cb-table"><thead><tr><th><?php esc_html_e( 'Customer', 'secherit-comeback' ); ?></th><th><?php esc_html_e( 'Orders', 'secherit-comeback' ); ?></th><th><?php esc_html_e( 'Spent', 'secherit-comeback' ); ?></th><th><?php esc_html_e( 'Last order', 'secherit-comeback' ); ?></th><th><?php esc_html_e( 'Status', 'secherit-comeback' ); ?></th></tr></thead><tbody>
      <?php foreach ( $comeback_vips as $comeback_row ) : $comeback_seg = Comeback_Store::segment( $comeback_row, $s ); ?>
        <tr><td><strong><?php echo esc_html( $comeback_row->name ?: $comeback_row->email ); ?></strong><small><?php echo esc_html( $comeback_row->email ); ?></small></td>
        <td><?php echo esc_html( number_format_i18n( $comeback_row->orders_count ) ); ?></td>
        <td><?php echo esc_html( Comeback_Admin::money( $comeback_row->total_spent ) ); ?></td>
        <td><?php echo esc_html( Comeback_Admin::date( $comeback_row->last_order ) ); ?></td>
        <td><span class="cb-pill cb-pill--<?php echo esc_attr( $comeback_seg ); ?>"><?php echo esc_html( Comeback_Admin::segment_label( $comeback_seg ) ); ?></span></td></tr>
      <?php endforeach; ?>
      </tbody></table>
    <?php else : ?>
      <p class="cb-muted"><?php esc_html_e( 'Your best customers appear here once someone has ordered twice.', 'secherit-comeback' ); ?></p>
    <?php endif; ?>
  </section>

  <section class="cb-card cb-how">
    <h2><?php esc_html_e( 'How Comeback decides who is at risk', 'secherit-comeback' ); ?></h2>
    <ol>
      <li><?php esc_html_e( 'It learns each customer\'s own rhythm from their orders. Someone who orders every 2 weeks and someone who orders twice a year are treated differently.', 'secherit-comeback' ); ?></li>
      <li><?php
        /* translators: 1: multiplier, 2: minimum number of days. */
        echo esc_html( sprintf( __( 'A customer is "at risk" when they are %1$s times past their usual gap, and never earlier than %2$d days.', 'secherit-comeback' ), wc_format_localized_decimal( $s['risk_factor'] ), (int) $s['min_days'] ) ); ?></li>
      <li><?php esc_html_e( 'You send a personal email, with a one-time coupon if you like. If they order within 30 days, the sale is counted as won back.', 'secherit-comeback' ); ?></li>
    </ol>
  </section>
<?php endif; ?>
