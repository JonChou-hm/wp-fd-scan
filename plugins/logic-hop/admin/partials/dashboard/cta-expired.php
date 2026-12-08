<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
$days_left = $this->logic->check_validity();
?>
<div class="lh-card" style="padding:16px; margin:14px 0; border:1px solid rgba(226,27,36,.25); background: linear-gradient(180deg,#fff7f7,#fff);">
  <div style="display:flex; gap:16px; align-items:center; flex-wrap:wrap;">
    <div style="flex:1 1 320px;">
      <h3 style="margin:0 0 6px; color:#b91c1c;">Your license has expired</h3>
      <?php if ($days_left !== false): ?>
        <p style="margin:0 0 10px; color:#7f1d1d;">Your rules will stop running in <strong><?php echo (int) $days_left; ?></strong> day(s). Renew now to prevent interruptions.</p>
      <?php else: ?>
        <p style="margin:0 0 10px; color:#7f1d1d;">Personalization rules are paused. Renew your license to resume dynamic content.</p>
      <?php endif; ?>
    </div>
    <div style="flex:0 0 auto; display:flex; gap:8px;">
      <a class="button button-primary button-hero" href="https://logichop.com/get-started/?utm_source=plugin&utm_medium=dashboard&utm_campaign=renew" target="_blank">Renew License</a>
      <a class="button" href="<?php echo esc_url( $this->plugin_url('docs') ); ?>" target="_blank">Learn more</a>
    </div>
  </div>
</div>


