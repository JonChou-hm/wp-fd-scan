<?php
/**
 * Norvis Backup — Schedule page.
 *
 * @package NorvisBackup
 */
if ( ! defined( 'ABSPATH' ) ) exit;
if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'Access denied.', 'norvis-backup' ) );

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template scope
$norvis_enabled = get_option( 'norvis_sched_enabled', false );
$norvis_type    = get_option( 'norvis_sched_type', 'daily' );
$norvis_time    = get_option( 'norvis_sched_time', '03:00' );
$norvis_what    = get_option( 'norvis_sched_what', 'full' );
$norvis_next    = Norvis_Scheduler::next_run_label();
$norvis_log     = get_option( 'norvis_activity_log', array() );
$norvis_freqs   = array(
    'hourly'    => array( '⏱️', 'Every Hour' ),
    'every_6h'  => array( '🕕', 'Every 6h' ),
    'every_12h' => array( '🕛', 'Every 12h' ),
    'daily'     => array( '📅', 'Daily' ),
    'weekly'    => array( '📆', 'Weekly' ),
    'monthly'   => array( '🗓️', 'Monthly' ),
);
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
?>
<div class="nb-wrap">
  <header class="nb-header">
    <div class="nb-header__brand"><svg width="22" height="22" viewBox="0 0 28 28" fill="none"><rect width="28" height="28" rx="7" fill="#6366f1"/><path d="M7 14l4 4 10-10" stroke="#fff" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg> <span>Automatic <strong>Scheduling</strong></span></div>
  </header>

  <div class="nb-sched-status <?php echo $norvis_enabled ? 'nb-sched-status--on' : 'nb-sched-status--off'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- hardcoded CSS class ?>">
    <span class="nb-sched-status__dot"></span>
    <strong>Auto backup <?php echo $norvis_enabled ? esc_html__( 'ACTIVE', 'norvis-backup' ) : esc_html__( 'DISABLED', 'norvis-backup' ); ?></strong>
    <?php if ( $norvis_enabled ) : ?>&nbsp;·&nbsp; Next: <strong><?php echo esc_html( $norvis_next ); ?></strong><?php endif; ?>
  </div>

  <div class="nb-card">
    <div class="nb-form-group">
      <label class="nb-label">Status</label>
      <div class="nb-toggle-row">
        <label class="nb-toggle"><input type="checkbox" id="nb-sched-on" <?php checked( $norvis_enabled ); ?>><span class="nb-toggle__slider"></span></label>
        <span id="nb-sched-label"><?php echo $norvis_enabled ? esc_html__( 'Enabled', 'norvis-backup' ) : esc_html__( 'Disabled', 'norvis-backup' ); ?></span>
      </div>
    </div>

    <div class="nb-form-group">
      <label class="nb-label">What to back up?</label>
      <div class="nb-type-grid nb-type-grid--sm">
        <?php foreach ( array( 'full' => array( '📦', 'Full' ), 'database' => array( '🗄️', 'DB Only' ), 'files' => array( '📁', 'Files Only' ) ) as $norvis_v => $norvis_opt ) : ?>
        <label class="nb-type-card <?php echo $norvis_what === $norvis_v ? 'nb-type-card--active' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- hardcoded CSS class ?>">
          <input type="radio" name="nb_what" value="<?php echo esc_attr( $norvis_v ); ?>" <?php checked( $norvis_what, $norvis_v ); ?>>
          <div class="nb-type-card__icon"><?php echo esc_html( $norvis_opt[0] ); ?></div>
          <div class="nb-type-card__name"><?php echo esc_html( $norvis_opt[1] ); ?></div>
        </label>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="nb-form-group">
      <label class="nb-label">Frequency</label>
      <div class="nb-type-grid nb-type-grid--sm">
        <?php foreach ( $norvis_freqs as $norvis_fk => $norvis_fv ) : ?>
        <label class="nb-type-card <?php echo $norvis_type === $norvis_fk ? 'nb-type-card--active' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- hardcoded CSS class ?>">
          <input type="radio" name="nb_freq" value="<?php echo esc_attr( $norvis_fk ); ?>" <?php checked( $norvis_type, $norvis_fk ); ?>>
          <div class="nb-type-card__icon"><?php echo esc_html( $norvis_fv[0] ); ?></div>
          <div class="nb-type-card__name"><?php echo esc_html( $norvis_fv[1] ); ?></div>
        </label>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="nb-form-group">
      <label class="nb-label">Execution time</label>
      <input type="time" id="nb-sched-time" class="nb-input nb-input--sm" value="<?php echo esc_attr( $norvis_time ); ?>">
      <p class="nb-hint">Server timezone: <?php echo esc_html( get_option( 'timezone_string' ) ?: 'UTC' ); ?></p>
    </div>

    <button class="nb-btn nb-btn--primary nb-btn--lg" id="nb-save-sched">💾 Save Schedule</button>
    <div class="nb-alert" id="nb-sched-result" style="display:none"></div>
  </div>

  <?php if ( ! empty( $norvis_log ) ) : ?>
  <div class="nb-card">
    <h2 class="nb-card__title">📋 Execution History</h2>
    <table class="nb-table">
      <thead><tr><th>Date</th><th>Source</th><th>Status</th><th>File</th><th>Size</th></tr></thead>
      <tbody>
        <?php foreach ( array_slice( $norvis_log, 0, 25 ) as $norvis_entry ) : ?>
        <tr>
          <td><?php echo esc_html( $norvis_entry['date'] ); ?></td>
          <td><?php
            $norvis_is_auto = ( 'scheduled' === $norvis_entry['type'] );
            echo '<span class="nb-badge nb-badge--' . esc_attr( $norvis_is_auto ? 'full' : 'db' ) . '">' . esc_html( $norvis_is_auto ? '🤖 Auto' : '👤 Manual' ) . '</span>';
          ?></td>
          <td><?php
            if ( 'success' === $norvis_entry['status'] ) {
                echo '<span class="nb-badge nb-badge--full">' . esc_html( '✅ OK' ) . '</span>';
            } else {
                echo '<span class="nb-badge nb-badge--rose">' . esc_html( '❌ Error' ) . '</span>';
            }
          ?></td>
          <td><small><?php echo esc_html( $norvis_entry['message'] ); ?></small></td>
          <td><?php echo $norvis_entry['size'] ? esc_html( Norvis_Helpers::size_format( $norvis_entry['size'] ) ) : '—'; ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>

