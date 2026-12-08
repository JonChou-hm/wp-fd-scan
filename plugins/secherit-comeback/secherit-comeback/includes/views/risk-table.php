<?php
/**
 * Table of at-risk customers with a send button.
 *
 * @var array  $comeback_rows
 * @var string $comeback_return
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
?>
<table class="cb-table">
  <thead><tr>
    <th><?php esc_html_e( 'Customer', 'secherit-comeback' ); ?></th>
    <th><?php esc_html_e( 'Usually orders every', 'secherit-comeback' ); ?></th>
    <th><?php esc_html_e( 'Last order', 'secherit-comeback' ); ?></th>
    <th><?php esc_html_e( 'Spent', 'secherit-comeback' ); ?></th>
    <th class="cb-right"><?php esc_html_e( 'Action', 'secherit-comeback' ); ?></th>
  </tr></thead>
  <tbody>
  <?php foreach ( $comeback_rows as $comeback_row ) :
      $comeback_gap = Comeback_Store::usual_gap( $comeback_row );
      $comeback_days = Comeback_Store::days_since( $comeback_row );
      ?>
    <tr>
      <td><strong><?php echo esc_html( $comeback_row->name ?: $comeback_row->email ); ?></strong><small><?php echo esc_html( $comeback_row->email ); ?></small></td>
      <td><?php
        /* translators: %s: number of days. */
        echo esc_html( sprintf( _n( '%s day', '%s days', (int) round( $comeback_gap ), 'secherit-comeback' ), number_format_i18n( round( $comeback_gap ) ) ) ); ?></td>
      <td><?php
        /* translators: %s: number of days. */
        echo esc_html( sprintf( _n( '%s day ago', '%s days ago', $comeback_days, 'secherit-comeback' ), number_format_i18n( $comeback_days ) ) ); ?>
        <small class="cb-late"><?php
        /* translators: %s: number of days. */
        echo esc_html( sprintf( __( '%s days later than usual', 'secherit-comeback' ), number_format_i18n( max( 0, $comeback_days - (int) round( $comeback_gap ) ) ) ) ); ?></small></td>
      <td><?php echo esc_html( Comeback_Admin::money( $comeback_row->total_spent ) ); ?><small><?php
        /* translators: %s: number of orders. */
        echo esc_html( sprintf( _n( '%s order', '%s orders', (int) $comeback_row->orders_count, 'secherit-comeback' ), number_format_i18n( $comeback_row->orders_count ) ) ); ?></small></td>
      <td class="cb-right">
        <?php if ( (int) $comeback_row->unsubscribed ) : ?>
          <span class="cb-muted"><?php esc_html_e( 'Unsubscribed', 'secherit-comeback' ); ?></span>
        <?php elseif ( $comeback_row->emailed_at && strtotime( $comeback_row->emailed_at . ' UTC' ) > time() - 30 * DAY_IN_SECONDS ) : ?>
          <span class="cb-muted"><?php
          /* translators: %s: date. */
          echo esc_html( sprintf( __( 'Emailed %s', 'secherit-comeback' ), Comeback_Admin::date( $comeback_row->emailed_at ) ) ); ?></span>
        <?php else : ?>
          <a class="button button-primary" href="<?php echo esc_url( Comeback_Admin::url( array( 'tab' => 'send', 'customer' => (int) $comeback_row->id, 'return' => $comeback_return ) ) ); ?>"><?php esc_html_e( 'Win back', 'secherit-comeback' ); ?></a>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
