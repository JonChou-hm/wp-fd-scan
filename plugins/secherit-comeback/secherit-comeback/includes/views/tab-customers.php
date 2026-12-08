<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
$comeback_segment = sanitize_key( wp_unslash( $_GET['segment'] ?? 'all' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$comeback_filters = array(
    'all' => __( 'All', 'secherit-comeback' ),
    'vip' => __( 'Best customers', 'secherit-comeback' ),
    'active' => Comeback_Admin::segment_label( 'active' ),
    'at_risk' => Comeback_Admin::segment_label( 'at_risk' ),
    'lost' => Comeback_Admin::segment_label( 'lost' ),
    'one_time' => Comeback_Admin::segment_label( 'one_time' ),
    'one_time_lapsed' => Comeback_Admin::segment_label( 'one_time_lapsed' ),
);
if ( ! isset( $comeback_filters[ $comeback_segment ] ) ) { $comeback_segment = 'all'; }
if ( 'vip' === $comeback_segment ) { $comeback_rows = Comeback_Store::vips( 200 ); }
elseif ( 'all' === $comeback_segment ) { $comeback_rows = Comeback_Store::all( 200 ); }
else { $comeback_rows = Comeback_Store::in_segment( $comeback_segment, 200 ); }
?>
<section class="cb-card">
  <div class="cb-card__head">
    <div class="cb-filters">
      <?php foreach ( $comeback_filters as $comeback_key => $comeback_label ) : ?>
        <a class="<?php echo esc_attr( $comeback_key === $comeback_segment ? 'is-active' : '' ); ?>" href="<?php echo esc_url( Comeback_Admin::url( array( 'tab' => 'customers', 'segment' => $comeback_key ) ) ); ?>"><?php echo esc_html( $comeback_label ); ?></a>
      <?php endforeach; ?>
    </div>
    <?php if ( $comeback_rows && 'vip' !== $comeback_segment ) : ?>
    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
      <?php wp_nonce_field( 'comeback_export' ); ?><input type="hidden" name="action" value="comeback_export"><input type="hidden" name="segment" value="<?php echo esc_attr( $comeback_segment ); ?>">
      <button class="button"><?php esc_html_e( 'Export CSV', 'secherit-comeback' ); ?></button>
    </form>
    <?php endif; ?>
  </div>
  <?php if ( $comeback_rows ) : ?>
  <table class="cb-table">
    <thead><tr><th><?php esc_html_e( 'Customer', 'secherit-comeback' ); ?></th><th><?php esc_html_e( 'Status', 'secherit-comeback' ); ?></th><th><?php esc_html_e( 'Orders', 'secherit-comeback' ); ?></th><th><?php esc_html_e( 'Spent', 'secherit-comeback' ); ?></th><th><?php esc_html_e( 'Last order', 'secherit-comeback' ); ?></th><th><?php esc_html_e( 'Win-back', 'secherit-comeback' ); ?></th></tr></thead>
    <tbody>
    <?php foreach ( $comeback_rows as $comeback_row ) : $comeback_seg = Comeback_Store::segment( $comeback_row, $s ); ?>
      <tr>
        <td><strong><?php echo esc_html( $comeback_row->name ?: $comeback_row->email ); ?></strong><small><?php echo esc_html( $comeback_row->email ); ?></small></td>
        <td><span class="cb-pill cb-pill--<?php echo esc_attr( $comeback_seg ); ?>"><?php echo esc_html( Comeback_Admin::segment_label( $comeback_seg ) ); ?></span></td>
        <td><?php echo esc_html( number_format_i18n( $comeback_row->orders_count ) ); ?></td>
        <td><?php echo esc_html( Comeback_Admin::money( $comeback_row->total_spent ) ); ?></td>
        <td><?php echo esc_html( Comeback_Admin::date( $comeback_row->last_order ) ); ?></td>
        <td>
          <?php if ( (int) $comeback_row->unsubscribed ) : ?>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cb-inline">
              <?php wp_nonce_field( 'comeback_resubscribe' ); ?><input type="hidden" name="action" value="comeback_resubscribe"><input type="hidden" name="customer" value="<?php echo esc_attr( $comeback_row->id ); ?>">
              <span class="cb-muted"><?php esc_html_e( 'Unsubscribed', 'secherit-comeback' ); ?></span>
              <button class="button-link" data-cb-confirm="<?php esc_attr_e( 'Only do this if the customer has asked to receive these emails again. Continue?', 'secherit-comeback' ); ?>"><?php esc_html_e( 'Undo', 'secherit-comeback' ); ?></button>
            </form>
          <?php elseif ( $comeback_row->won_back_at ) : ?>
            <span class="cb-pill cb-pill--active"><?php
            /* translators: %s: amount. */
            echo esc_html( sprintf( __( 'Won back · %s', 'secherit-comeback' ), Comeback_Admin::money( $comeback_row->won_back_value ) ) ); ?></span>
          <?php elseif ( $comeback_row->emailed_at ) : ?>
            <span class="cb-muted"><?php
            /* translators: %s: date. */
            echo esc_html( sprintf( __( 'Emailed %s', 'secherit-comeback' ), Comeback_Admin::date( $comeback_row->emailed_at ) ) ); ?></span>
          <?php elseif ( in_array( $comeback_seg, array( 'at_risk', 'lost', 'one_time_lapsed' ), true ) ) : ?>
            <a class="button" href="<?php echo esc_url( Comeback_Admin::url( array( 'tab' => 'send', 'customer' => (int) $comeback_row->id, 'return' => 'customers' ) ) ); ?>"><?php esc_html_e( 'Win back', 'secherit-comeback' ); ?></a>
          <?php else : ?>
            <span class="cb-muted">–</span>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php if ( count( $comeback_rows ) >= 200 ) : ?><p class="cb-muted cb-pad"><?php esc_html_e( 'Showing the first 200. Export CSV to see everyone.', 'secherit-comeback' ); ?></p><?php endif; ?>
  <?php else : ?>
    <p class="cb-muted cb-pad"><?php esc_html_e( 'No customers in this group.', 'secherit-comeback' ); ?></p>
  <?php endif; ?>
</section>
