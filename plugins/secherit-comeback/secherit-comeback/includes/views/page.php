<?php
/**
 * Comeback admin page.
 *
 * @var string $tab
 * @var array  $tabs
 * @var array  $state
 * @var array  $s
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
$comeback_notice = sanitize_key( wp_unslash( $_GET['notice'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$comeback_notices = array(
    'sent' => __( 'Email sent. If the customer orders within 30 days, it shows up under "Won back".', 'secherit-comeback' ),
    'saved' => __( 'Settings saved.', 'secherit-comeback' ),
    'rebuilt' => __( 'Customer data updated from your orders.', 'secherit-comeback' ),
    'resubscribed' => __( 'The customer can receive win-back emails again.', 'secherit-comeback' ),
    'test' => __( 'Test email sent to you. Check your inbox (and the spam folder, just in case).', 'secherit-comeback' ),
);
$comeback_running = 'running' === ( $state['status'] ?? '' );
?>
<div class="wrap cb-wrap">
  <h1 class="screen-reader-text"><?php esc_html_e( 'Comeback', 'secherit-comeback' ); ?></h1>
  <header class="cb-header">
    <div class="cb-brand">
      <span class="cb-logo" aria-hidden="true"><svg viewBox="0 0 24 24" width="22" height="22"><path fill="#ffffff" d="M12 21s-7.5-4.6-9.6-9.2C.9 8.5 2.7 4.5 6.5 4.5c2.1 0 3.6 1.2 4.5 2.6.9-1.4 2.4-2.6 4.5-2.6 3.8 0 5.6 4 4.1 7.3C19.5 16.4 12 21 12 21z"/></svg></span>
      <div><strong><?php esc_html_e( 'Comeback', 'secherit-comeback' ); ?></strong><span><?php esc_html_e( 'Win back customers for WooCommerce', 'secherit-comeback' ); ?></span></div>
    </div>
    <div class="cb-header__right">
    <?php do_action( 'comeback_header_right' ); ?>
    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
      <?php wp_nonce_field( 'comeback_rebuild' ); ?><input type="hidden" name="action" value="comeback_rebuild">
      <button type="submit" class="button cb-btn-ghost" title="<?php esc_attr_e( 'Read all paid orders again', 'secherit-comeback' ); ?>"><?php esc_html_e( 'Update from orders', 'secherit-comeback' ); ?></button>
    </form>
    </div>
  </header>

  <nav class="cb-tabs" aria-label="<?php esc_attr_e( 'Comeback sections', 'secherit-comeback' ); ?>">
    <?php foreach ( $tabs as $comeback_key => $comeback_label ) : ?>
      <a href="<?php echo esc_url( Comeback_Admin::url( array( 'tab' => $comeback_key ) ) ); ?>" class="<?php echo esc_attr( $tab === $comeback_key ? 'is-active' : '' ); ?>"><?php echo esc_html( $comeback_label ); ?></a>
    <?php endforeach; ?>
  </nav>

  <?php $comeback_page_error = sanitize_text_field( wp_unslash( $_GET['error'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
  <?php if ( $comeback_page_error && 'send' !== $tab ) : ?><div class="cb-notice cb-notice--error" role="alert"><?php echo esc_html( $comeback_page_error ); ?></div><?php endif; ?>
  <?php if ( isset( $comeback_notices[ $comeback_notice ] ) ) : ?>
    <div class="cb-notice cb-notice--ok" role="status"><?php echo esc_html( $comeback_notices[ $comeback_notice ] ); ?></div>
  <?php endif; ?>
  <?php if ( $comeback_running && 'welcome' !== $tab ) : ?>
    <div class="cb-notice" role="status" data-cb-reading>
      <?php
      /* translators: %s: number of orders read so far. */
      echo esc_html( sprintf( __( 'Reading your orders in the background (%s so far). The numbers fill in over the next few minutes.', 'secherit-comeback' ), number_format_i18n( (int) ( $state['done'] ?? 0 ) ) ) );
      ?>
    </div>
  <?php endif; ?>

  <main class="cb-main">
    <?php
    if ( 'send' === $tab ) {
        require COMEBACK_DIR . 'includes/views/send.php';
    } elseif ( has_action( 'comeback_render_tab_' . $tab ) ) {
        /** Lets the Premium add-on render its own tabs. */
        do_action( 'comeback_render_tab_' . $tab, $s );
    } elseif ( ! file_exists( COMEBACK_DIR . 'includes/views/tab-' . $tab . '.php' ) ) {
        require COMEBACK_DIR . 'includes/views/tab-overview.php';
    } else {
        require COMEBACK_DIR . 'includes/views/tab-' . $tab . '.php';
    }
    ?>
  </main>
  <footer class="cb-footer">
    <span><?php esc_html_e( 'All numbers are calculated on your own website from paid WooCommerce orders. Nothing is sent to Secherit.', 'secherit-comeback' ); ?></span>
    <a href="https://wordpress.org/support/plugin/secherit-comeback/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Help & support', 'secherit-comeback' ); ?></a>
  </footer>
</div>
