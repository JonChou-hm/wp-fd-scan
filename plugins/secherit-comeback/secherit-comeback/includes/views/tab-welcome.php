<?php
/**
 * First-run welcome: reads orders with a live progress bar, shows the first
 * numbers and points to the most valuable customer to win back.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
$comeback_running = 'running' === ( $state['status'] ?? '' );
$comeback_sum = $comeback_running ? null : Comeback_Store::summary( true );
$comeback_top = $comeback_running ? array() : Comeback_Store::in_segment( 'at_risk', 1 );
$comeback_total = Comeback_Admin::total_orders();
?>
<section class="cb-card cb-welcome" data-cb-welcome data-running="<?php echo esc_attr( $comeback_running ? '1' : '0' ); ?>">
  <div class="cb-welcome__intro">
    <h2><?php esc_html_e( 'Welcome to Comeback', 'secherit-comeback' ); ?></h2>
    <p><?php esc_html_e( 'In three short steps you will see who buys from you again, who is about to stop, and how to win them back.', 'secherit-comeback' ); ?></p>
  </div>

  <ol class="cb-steps">
    <li class="cb-step <?php echo esc_attr( $comeback_running ? 'is-current' : 'is-done' ); ?>" data-cb-step="1">
      <span class="cb-step__num">1</span>
      <div class="cb-step__body">
        <h3><?php esc_html_e( 'Reading your orders', 'secherit-comeback' ); ?></h3>
        <p><?php esc_html_e( 'Comeback looks at your paid orders to learn how often each customer usually buys. This happens on your own website.', 'secherit-comeback' ); ?></p>
        <div class="cb-progress" aria-hidden="<?php echo esc_attr( $comeback_running ? 'false' : 'true' ); ?>"><span style="width:<?php echo esc_attr( $comeback_running ? 5 : 100 ); ?>%"></span></div>
        <p class="cb-muted" data-cb-progress-text aria-live="polite"><?php
        echo esc_html( $comeback_running
            ? __( 'Starting…', 'secherit-comeback' )
            /* translators: %s: number of orders. */
            : sprintf( _n( 'Done. %s paid order read.', 'Done. %s paid orders read.', $comeback_total, 'secherit-comeback' ), number_format_i18n( $comeback_total ) ) );
        ?></p>
      </div>
    </li>

    <li class="cb-step <?php echo esc_attr( $comeback_running ? '' : 'is-done' ); ?>" data-cb-step="2">
      <span class="cb-step__num">2</span>
      <div class="cb-step__body">
        <h3><?php esc_html_e( 'Your customers at a glance', 'secherit-comeback' ); ?></h3>
        <div class="cb-mini" data-cb-numbers <?php echo $comeback_running ? 'hidden' : ''; ?>>
          <div><strong data-cb-n="customers"><?php echo esc_html( $comeback_sum ? number_format_i18n( $comeback_sum['customers'] ) : '–' ); ?></strong><span><?php esc_html_e( 'customers', 'secherit-comeback' ); ?></span></div>
          <div><strong data-cb-n="repeat_rate"><?php echo esc_html( $comeback_sum ? $comeback_sum['repeat_rate'] . '%' : '–' ); ?></strong><span><?php esc_html_e( 'buy again', 'secherit-comeback' ); ?></span></div>
          <div><strong data-cb-n="at_risk" class="cb-warn"><?php echo esc_html( $comeback_sum ? number_format_i18n( $comeback_sum['at_risk'] ) : '–' ); ?></strong><span><?php esc_html_e( 'about to stop buying', 'secherit-comeback' ); ?></span></div>
        </div>
        <p class="cb-muted" data-cb-numbers-wait <?php echo $comeback_running ? '' : 'hidden'; ?>><?php esc_html_e( 'Your numbers appear here when step 1 is done.', 'secherit-comeback' ); ?></p>
      </div>
    </li>

    <li class="cb-step <?php echo esc_attr( $comeback_running ? '' : 'is-current' ); ?>" data-cb-step="3">
      <span class="cb-step__num">3</span>
      <div class="cb-step__body">
        <h3><?php esc_html_e( 'Win back your first customer', 'secherit-comeback' ); ?></h3>
        <p><?php esc_html_e( 'Pick a customer, read the preview, send yourself a test, then send it. Nothing is ever sent without your click.', 'secherit-comeback' ); ?></p>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cb-welcome__actions">
          <?php wp_nonce_field( 'comeback_welcome_done' ); ?>
          <input type="hidden" name="action" value="comeback_welcome_done">
          <?php if ( $comeback_top ) : ?>
            <input type="hidden" name="customer" value="<?php echo esc_attr( $comeback_top[0]->id ); ?>">
            <button type="submit" name="to" value="send" class="button button-primary button-hero"><?php
            /* translators: %s: customer name. */
            echo esc_html( sprintf( __( 'Win back %s', 'secherit-comeback' ), Comeback_Mailer::first_name( $comeback_top[0] ) ) ); ?></button>
            <button type="submit" name="to" value="overview" class="button button-hero"><?php esc_html_e( 'Go to the overview', 'secherit-comeback' ); ?></button>
          <?php else : ?>
            <button type="submit" name="to" value="overview" class="button button-primary button-hero" data-cb-finish <?php echo $comeback_running ? 'disabled' : ''; ?>><?php esc_html_e( 'Go to the overview', 'secherit-comeback' ); ?></button>
            <button type="submit" name="to" value="settings" class="button button-hero"><?php esc_html_e( 'Set up the email first', 'secherit-comeback' ); ?></button>
          <?php endif; ?>
        </form>
        <?php if ( ! $comeback_running && ! $comeback_top ) : ?>
          <p class="cb-muted"><?php esc_html_e( 'Nobody is overdue right now, which is good news. Comeback keeps watching and shows customers here as soon as they are late.', 'secherit-comeback' ); ?></p>
        <?php endif; ?>
      </div>
    </li>
  </ol>
</section>
