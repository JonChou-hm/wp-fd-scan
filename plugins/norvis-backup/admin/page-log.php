<?php
/**
 * Norvis Backup — Log viewer page.
 *
 * @package NorvisBackup
 */
if ( ! defined( 'ABSPATH' ) ) exit;
if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'Access denied.', 'norvis-backup' ) );

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template scope
$norvis_entries  = Norvis_Log::get_entries( 100 );
$norvis_log_path = Norvis_Log::file_path();
$norvis_log_size = Norvis_Log::file_size();
$norvis_dl_url   = file_exists( $norvis_log_path )
    ? wp_nonce_url( admin_url( 'admin.php?page=norvis-backup&norvis_download=' . rawurlencode( Norvis_Log::FILE ) ), 'norvis_download' )
    : '';
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
?>
<div class="nb-wrap">
  <header class="nb-header">
    <div class="nb-header__brand">
      <svg width="22" height="22" viewBox="0 0 28 28" fill="none"><rect width="28" height="28" rx="7" fill="#6366f1"/><path d="M7 14l4 4 10-10" stroke="#fff" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
      <span>🪵 <strong>Activity Log</strong></span>
    </div>
    <div style="display:flex;gap:8px;align-items:center">
      <?php if ( $norvis_dl_url ) : ?>
      <a href="<?php echo esc_url( $norvis_dl_url ); ?>" class="nb-btn nb-btn--gray nb-btn--sm">⬇️ Download log (<?php echo esc_html( $norvis_log_size ); ?>)</a>
      <?php endif; ?>
      <button class="nb-btn nb-btn--rose nb-btn--sm" id="nb-clear-log">🗑️ Clear log</button>
    </div>
  </header>

  <div class="nb-card" style="padding:14px 20px">
    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
      <span style="font-size:.8rem;font-weight:700;color:var(--nb-gray-500)">Filter:</span>
      <button class="nb-log-filter nb-log-filter--active" data-level="ALL">All</button>
      <button class="nb-log-filter" data-level="ERROR">❌ Errors</button>
      <button class="nb-log-filter" data-level="WARN">⚠️ Warnings</button>
      <button class="nb-log-filter" data-level="INFO">ℹ️ Info</button>
      <button class="nb-log-filter" data-level="DEBUG">🔍 Debug</button>
      <button class="nb-btn nb-btn--sm nb-btn--blue" id="nb-refresh-log" style="margin-left:auto">🔄 Refresh</button>
      <label style="font-size:.8rem;display:flex;align-items:center;gap:5px">
        <input type="checkbox" id="nb-auto-refresh"> Auto-refresh
      </label>
    </div>
  </div>

  <div class="nb-card" id="nb-log-panel">
    <h2 class="nb-card__title">📋 Recent Events <span id="nb-log-count" style="font-size:.78rem;color:var(--nb-gray-400)">(<?php echo absint( count( $norvis_entries ) ); ?> entries)</span></h2>

    <?php if ( empty( $norvis_entries ) ) : ?>
      <p class="nb-empty">No log entries yet. Run a backup or restore to see the trace here.</p>
    <?php else : ?>
    <div class="nb-log-table-wrap">
      <table class="nb-table nb-log-table" id="nb-log-table">
        <thead>
          <tr><th style="width:160px">Date</th><th style="width:80px">Op ID</th><th style="width:90px">Context</th><th style="width:65px">Level</th><th>Message</th></tr>
        </thead>
        <tbody>
          <?php foreach ( $norvis_entries as $norvis_entry ) : ?>
          <tr class="nb-log-row nb-log-row--<?php echo esc_attr( strtolower( $norvis_entry['level'] ) ); ?>">
            <td class="nb-log-ts"><?php echo esc_html( $norvis_entry['ts'] ); ?></td>
            <td><code style="font-size:.7rem"><?php echo esc_html( $norvis_entry['op'] ); ?></code></td>
            <td><code style="font-size:.7rem"><?php echo esc_html( $norvis_entry['ctx'] ); ?></code></td>
            <td><?php
                // wp_kses() used to safely output the badge HTML produced by norvis_render_log_badge().
                // Allowed tags: <span> with class attribute only.
                echo wp_kses(
                    norvis_render_log_badge( $norvis_entry['level'] ),
                    array( 'span' => array( 'class' => true, 'style' => true ) )
                );
            ?></td>
            <td class="nb-log-msg"><?php echo esc_html( $norvis_entry['msg'] ); ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>

  <div class="nb-card">
    <h2 class="nb-card__title">📄 Log file <span style="font-size:.78rem;color:var(--nb-gray-400)"><?php echo esc_html( $norvis_log_path ); ?> (<?php echo esc_html( $norvis_log_size ); ?>)</span></h2>
    <?php if ( ! file_exists( $norvis_log_path ) ) : ?>
      <p class="nb-empty">Log file does not exist yet. It will be created with the first operation.</p>
    <?php else : ?>
    <div style="position:relative">
      <textarea id="nb-log-file" class="nb-log-file" readonly><?php echo esc_textarea( Norvis_Log::tail( 120 ) ); ?></textarea>
      <button class="nb-btn nb-btn--sm nb-btn--gray" id="nb-copy-log" style="position:absolute;top:8px;right:8px">📋 Copy</button>
    </div>
    <?php endif; ?>
  </div>

</div>

<?php
/**
 * Render a colored badge for a log level.
 * Function is prefixed to comply with WordPress naming conventions.
 *
 * @param string $level Log level string.
 * @return string Escaped HTML badge.
 */
function norvis_render_log_badge( $level ) {
    $map = array(
        'ERROR' => array( 'nb-badge--rose', '❌ ERROR' ),
        'WARN'  => array( 'nb-badge--amber', '⚠️ WARN' ),
        'INFO'  => array( 'nb-badge--full', 'ℹ️ INFO' ),
        'DEBUG' => array( 'nb-badge--db', '🔍 DEBUG' ),
    );
    $item = isset( $map[ $level ] ) ? $map[ $level ] : array( 'nb-badge--db', esc_html( $level ) );
    return '<span class="nb-badge ' . esc_attr( $item[0] ) . '" style="font-size:.68rem">' . esc_html( $item[1] ) . '</span>';
}
?>




