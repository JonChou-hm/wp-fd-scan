<?php
/**
 * Norvis Backup — Dashboard page.
 *
 * @package NorvisBackup
 */
if ( ! defined( 'ABSPATH' ) ) exit;
if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'Access denied.', 'norvis-backup' ) );

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template-scope variables
$norvis_backups    = Norvis_Helpers::list_backups();
$norvis_total_size = array_sum( array_map( 'filesize', $norvis_backups ) );
$norvis_max        = (int) get_option( 'norvis_max_backups', 5 );
$norvis_count      = count( $norvis_backups );
$norvis_at_limit   = $norvis_count >= $norvis_max;
$norvis_log        = get_option( 'norvis_activity_log', array() );
$norvis_last       = ! empty( $norvis_log ) ? $norvis_log[0] : null;
$norvis_next       = Norvis_Scheduler::next_run_label();
$norvis_sched_on   = get_option( 'norvis_sched_enabled' );
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
?>
<div class="nb-wrap">

  <header class="nb-header">
    <div class="nb-header__brand">
      <svg width="28" height="28" viewBox="0 0 28 28" fill="none"><rect width="28" height="28" rx="7" fill="#6366f1"/><path d="M7 14l4 4 10-10" stroke="#fff" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
      <span>Norvis <strong>Backup</strong></span>
    </div>
    <div class="nb-header__meta">v<?php echo esc_html( NORVIS_VERSION ); ?> &nbsp;·&nbsp; <?php echo esc_html( get_bloginfo( 'name' ) ); ?></div>
  </header>

  <div class="nb-stats">
    <div class="nb-stat nb-stat--indigo">
      <div class="nb-stat__icon">🗃️</div>
      <div><div class="nb-stat__val"><?php echo absint( count( $norvis_backups ) ); ?></div><div class="nb-stat__lbl">Saved Backups</div></div>
    </div>
    <div class="nb-stat nb-stat--emerald">
      <div class="nb-stat__icon">💾</div>
      <div><div class="nb-stat__val"><?php echo esc_html( Norvis_Helpers::size_format( $norvis_total_size ) ); ?></div><div class="nb-stat__lbl">Space Used</div></div>
    </div>
    <div class="nb-stat nb-stat--amber">
      <div class="nb-stat__icon">🕐</div>
      <div><div class="nb-stat__val"><?php echo $norvis_last ? esc_html( gmdate( 'd/m/Y', strtotime( $norvis_last['date'] ) ) ) : 'Never'; ?></div><div class="nb-stat__lbl">Last Backup</div></div>
    </div>
    <div class="nb-stat <?php echo $norvis_sched_on ? 'nb-stat--violet' : 'nb-stat--gray'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- hardcoded CSS class ?>">
      <div class="nb-stat__icon"><?php echo $norvis_sched_on ? '🤖' : '⏸️'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- hardcoded emoji ?></div>
      <div><div class="nb-stat__val"><?php echo $norvis_sched_on ? esc_html( $norvis_next ) : 'Disabled'; ?></div><div class="nb-stat__lbl">Next Auto Backup</div></div>
    </div>
  </div>

  <div class="nb-card">
    <h2 class="nb-card__title">⚡ Quick Actions</h2>

    <?php if ( $norvis_at_limit ) : ?>
    <div class="nb-alert nb-alert--warning" style="display:flex;align-items:center;gap:12px;margin-bottom:14px">
      <span style="font-size:1.3em">⚠️</span>
      <div>
        <strong>Storage limit reached</strong> — You have <?php echo absint( $norvis_count ); ?>/<?php echo absint( $norvis_max ); ?> backups stored.
        Delete one to create a new backup.
      </div>
    </div>
    <?php else : ?>
    <div style="font-size:.78rem;color:var(--nb-gray-400);margin-bottom:12px">
      <?php echo absint( $norvis_count ); ?>/<?php echo absint( $norvis_max ); ?> backups used
    </div>
    <?php endif; ?>

    <div class="nb-actions">
      <button class="nb-btn nb-btn--primary" data-type="full" <?php echo $norvis_at_limit ? 'disabled title="Backup limit reached"' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- hardcoded attribute ?>><span>📦</span> Full Backup</button>
      <button class="nb-btn nb-btn--blue"    data-type="database" <?php echo $norvis_at_limit ? 'disabled title="Backup limit reached"' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- hardcoded attribute ?>><span>🗄️</span> Database Only</button>
      <button class="nb-btn nb-btn--teal"    data-type="files" <?php echo $norvis_at_limit ? 'disabled title="Backup limit reached"' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- hardcoded attribute ?>><span>📁</span> Files Only</button>
      <a href="<?php echo esc_url( admin_url( 'admin.php?page=norvis-backup-restore' ) ); ?>" class="nb-btn nb-btn--rose"><span>♻️</span> Restore</a>
    </div>
    <div class="nb-progress-wrap" id="nb-dash-progress" style="display:none">
      <div class="nb-progress"><div class="nb-progress__bar" id="nb-dash-bar"></div></div>
      <p class="nb-progress__msg" id="nb-dash-msg">Starting…</p>
    </div>
    <div class="nb-alert" id="nb-dash-result" style="display:none"></div>
  </div>

  <div class="nb-two-col">
    <div class="nb-card">
      <h2 class="nb-card__title">ℹ️ Site Information</h2>
      <table class="nb-info-table">
        <tr><td>WordPress</td><td><b>v<?php echo esc_html( get_bloginfo( 'version' ) ); ?></b></td></tr>
        <tr><td>PHP</td><td><b><?php echo esc_html( PHP_VERSION ); ?></b></td></tr>
        <tr><td>Database</td><td><b><?php echo esc_html( DB_NAME ); ?></b></td></tr>
        <tr><td>Tables</td><td><b><?php echo absint( Norvis_DB::get_table_count() ); ?></b></td></tr>
        <tr><td>DB Size</td><td><b><?php echo esc_html( Norvis_DB::get_size_mb() ); ?> MB</b></td></tr>
        <tr><td>ZIP Support</td><td><b><?php $norvis_zs = Norvis_Files::has_zip_support(); echo $norvis_zs ? '✅ ' . esc_html( $norvis_zs ) : '❌ None'; ?></b></td></tr>
        <tr><td>Free Space</td><td><b><?php echo esc_html( round( disk_free_space( NORVIS_BACKUP_DIR ) / 1073741824, 1 ) ); ?> GB</b></td></tr>
      </table>
    </div>
    <div class="nb-card">
      <h2 class="nb-card__title">📋 Recent Activity</h2>
      <?php if ( empty( $norvis_log ) ) : ?>
        <p class="nb-empty">No activity recorded yet.</p>
      <?php else : ?>
        <ul class="nb-log">
          <?php foreach ( array_slice( $norvis_log, 0, 8 ) as $norvis_entry ) : ?>
          <li class="nb-log__item">
            <span class="nb-log__icon"><?php echo 'success' === $norvis_entry['status'] ? '✅' : '❌'; ?></span>
            <span class="nb-log__text"><?php echo esc_html( $norvis_entry['message'] ); ?></span>
            <span class="nb-log__date"><?php echo esc_html( $norvis_entry['date'] ); ?></span>
          </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>
  </div>

</div>

