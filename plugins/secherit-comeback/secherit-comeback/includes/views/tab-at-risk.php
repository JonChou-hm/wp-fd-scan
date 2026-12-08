<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
$comeback_rows = Comeback_Store::in_segment( 'at_risk', 200 );
$comeback_return = 'at-risk';
?>
<section class="cb-card">
  <div class="cb-card__head">
    <div><h2><?php esc_html_e( 'Customers about to stop buying', 'secherit-comeback' ); ?></h2>
    <p><?php esc_html_e( 'Sorted by how much they have spent. Click "Win back" to preview and send a personal email.', 'secherit-comeback' ); ?></p></div>
    <?php if ( $comeback_rows ) : ?>
    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
      <?php wp_nonce_field( 'comeback_export' ); ?><input type="hidden" name="action" value="comeback_export"><input type="hidden" name="segment" value="at_risk">
      <button class="button"><?php esc_html_e( 'Export CSV', 'secherit-comeback' ); ?></button>
    </form>
    <?php endif; ?>
  </div>
  <?php if ( $comeback_rows ) : ?>
    <?php require COMEBACK_DIR . 'includes/views/risk-table.php'; ?>
  <?php else : ?>
    <p class="cb-ok"><?php esc_html_e( 'Nobody is overdue right now. Your repeat customers are ordering on time.', 'secherit-comeback' ); ?></p>
  <?php endif; ?>
</section>
<?php if ( ! class_exists( 'CBPro_Admin' ) ) : ?>
  <p class="cb-muted"><?php esc_html_e( 'Want this to run by itself? Comeback Premium emails at-risk customers automatically, follows up and sends you a weekly report.', 'secherit-comeback' ); ?> <a href="https://secherit.dk/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Learn more', 'secherit-comeback' ); ?></a></p>
<?php endif; ?>
