<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
?>
<div class="lh-card" style="padding:14px; margin:12px 0; border:1px solid rgba(16,24,40,.06); background:#ffffff;">
  <div style="display:flex; gap:12px; align-items:center; flex-wrap:wrap;">
    <div style="flex:1 1 300px;">
      <h3 style="margin:0 0 6px;">You’re all set</h3>
      <p style="margin:0; color:#475569;">Your license is active. Create a condition or add a goal to personalize your site.</p>
    </div>
    <div style="flex:0 0 auto; display:flex; gap:8px;">
      <a class="button button-primary" href="<?php echo esc_url( $this->plugin_url('add-condition') ); ?>">Create Condition</a>
      <a class="button" href="<?php echo esc_url( $this->plugin_url('add-goal') ); ?>">Create Goal</a>
    </div>
  </div>
</div>


