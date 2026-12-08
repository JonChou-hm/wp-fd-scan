<?php
/** @var array $sum */
if ( ! defined( 'ABSPATH' ) ) { exit; }
?>
<div class="cb-widget">
  <?php if ( ! $sum['customers'] ) : ?>
    <p><?php esc_html_e( 'No paying customers yet. Comeback starts working as soon as orders come in.', 'secherit-comeback' ); ?></p>
  <?php else : ?>
    <div class="cb-widget__stats">
      <div><strong class="<?php echo esc_attr( $sum['at_risk'] ? 'cb-warn' : '' ); ?>"><?php echo esc_html( number_format_i18n( $sum['at_risk'] ) ); ?></strong><span><?php esc_html_e( 'At risk', 'secherit-comeback' ); ?></span></div>
      <div><strong><?php echo esc_html( $sum['repeat_rate'] ); ?>%</strong><span><?php esc_html_e( 'Buy again', 'secherit-comeback' ); ?></span></div>
      <div><strong class="cb-good"><?php echo esc_html( Comeback_Admin::money( $sum['won_back_month_value'] ) ); ?></strong><span><?php esc_html_e( 'Won back this month', 'secherit-comeback' ); ?></span></div>
    </div>
    <?php if ( $sum['at_risk'] ) : ?>
      <p><?php
      /* translators: 1: number of customers, 2: amount. */
      echo esc_html( Comeback_Admin::sentence( sprintf( _n( '%1$s repeat customer is overdue. Their usual next order is worth about %2$s.', '%1$s repeat customers are overdue. Their usual next orders are worth about %2$s together.', $sum['at_risk'], 'secherit-comeback' ), number_format_i18n( $sum['at_risk'] ), Comeback_Admin::money( $sum['at_risk_value'] ) ) ) ); ?></p>
    <?php endif; ?>
  <?php endif; ?>
  <p><a class="button button-primary" href="<?php echo esc_url( Comeback_Admin::url( array( 'tab' => $sum['at_risk'] ? 'at-risk' : 'overview' ) ) ); ?>"><?php echo esc_html( $sum['at_risk'] ? __( 'See who to win back', 'secherit-comeback' ) : __( 'Open Comeback', 'secherit-comeback' ) ); ?></a></p>
</div>
